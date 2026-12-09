<?php
/**
 * Générateur PDF minimal (texte, sans dépendance) — utilisé pour l'archivage des journaux.
 * Polices standard Helvetica / Courier, encodage Windows-1252 (accents français OK).
 */
class SimplePdf {
    private array $pages = [];
    private string $cur = '';
    private float $w, $h, $y, $margin = 28;
    private int $size = 8; private string $font = 'F2'; private float $lead;
    private string $title;
    private string $footer;

    public function __construct(string $title = '', bool $landscape = true, string $footer = '') {
        [$this->w, $this->h] = $landscape ? [842, 595] : [595, 842];
        $this->title = $title; $this->footer = $footer;
        $this->lead = 10.5;
        $this->newPage();
    }
    private function enc(string $s): string {
        $c = @iconv('UTF-8', 'windows-1252//TRANSLIT//IGNORE', $s);
        $c = $c === false ? preg_replace('/[^\x20-\x7E]/', '?', $s) : $c;
        return str_replace(['\\', '(', ')', "\r"], ['\\\\', '\\(', '\\)', ''], $c);
    }
    private function newPage(): void {
        if ($this->cur !== '') $this->closePage();
        $this->cur = ''; $this->y = $this->h - $this->margin;
        if ($this->title !== '') {
            $this->raw('F1', 12, $this->margin, $this->y, $this->title); $this->y -= 16;
        }
    }
    private function closePage(): void {
        $n = count($this->pages) + 1;
        $f = $this->footer . '   Page ' . $n;
        $this->cur .= sprintf("BT /F2 7 Tf %.2f %.2f Td (%s) Tj ET\n", $this->margin, 14, $this->enc($f));
        $this->pages[] = $this->cur;
    }
    private function raw(string $font, int $size, float $x, float $y, string $t): void {
        $this->cur .= sprintf("BT /%s %d Tf %.2f %.2f Td (%s) Tj ET\n", $font, $size, $x, $y, $this->enc($t));
    }
    public function font(string $f, int $size): void {
        $this->font = ['helvetica' => 'F1', 'courier' => 'F2'][$f] ?? 'F2'; $this->size = $size; $this->lead = $size + 2.5;
    }
    /** Ajoute une ligne (déjà découpée) avec saut de page automatique */
    public function line(string $t): void {
        if ($this->y < $this->margin + 20) $this->newPage();
        $this->raw($this->font, $this->size, $this->margin, $this->y, $t);
        $this->y -= $this->lead;
    }
    /** Nombre de caractères Courier par ligne */
    public function maxChars(): int { return (int)floor(($this->w - 2 * $this->margin) / ($this->size * 0.6)); }
    public function output(): string {
        $this->closePage();
        $objs = []; $n = count($this->pages);
        $objs[1] = '<< /Type /Catalog /Pages 2 0 R >>';
        $kids = []; for ($i = 0; $i < $n; $i++) $kids[] = (5 + $i * 2) . ' 0 R';
        $objs[2] = '<< /Type /Pages /Kids [' . implode(' ', $kids) . "] /Count $n >>";
        $objs[3] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>';
        $objs[4] = '<< /Type /Font /Subtype /Type1 /BaseFont /Courier /Encoding /WinAnsiEncoding >>';
        foreach ($this->pages as $i => $content) {
            $po = 5 + $i * 2; $co = $po + 1;
            $objs[$po] = sprintf('<< /Type /Page /Parent 2 0 R /MediaBox [0 0 %d %d] /Contents %d 0 R /Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> >>', $this->w, $this->h, $co);
            $objs[$co] = '<< /Length ' . strlen($content) . " >>\nstream\n" . $content . "endstream";
        }
        $out = "%PDF-1.4\n"; $off = [];
        ksort($objs);
        foreach ($objs as $id => $body) { $off[$id] = strlen($out); $out .= "$id 0 obj\n$body\nendobj\n"; }
        $xref = strlen($out); $cnt = count($objs) + 1;
        $out .= "xref\n0 $cnt\n0000000000 65535 f \n";
        foreach ($off as $o) $out .= sprintf("%010d 00000 n \n", $o);
        $out .= "trailer\n<< /Size $cnt /Root 1 0 R >>\nstartxref\n$xref\n%%EOF";
        return $out;
    }
}

/** PDF du journal d'audit pour une liste de lignes */
function logsToPdf(array $rows, string $titre): string {
    $pdf = new SimplePdf($titre, true, APP_ETABLISSEMENT . ' — Journal d\'audit — généré le ' . date('d/m/Y H:i'));
    $pdf->font('courier', 7);
    $max = $pdf->maxChars();
    $pdf->line(sprintf('%-16s %-14s %-26s %-12s %-6s %-15s %s', 'DATE', 'UTILISATEUR', 'ACTION', 'TABLE', 'ID', 'IP', 'DETAILS'));
    $pdf->line(str_repeat('-', $max));
    foreach ($rows as $r) {
        $l = sprintf('%-16s %-14s %-26s %-12s %-6s %-15s %s',
            date('d/m/Y H:i', strtotime($r['cree_le'])), mb_substr($r['login'] ?? 'système', 0, 14), mb_substr($r['action'], 0, 26),
            mb_substr($r['table_cible'] ?? '', 0, 12), $r['entite_id'] ?? '', $r['ip_address'] ?? '', $r['details'] ?? '');
        foreach (str_split(preg_replace('/\s+/', ' ', $l), $max) as $part) $pdf->line($part);
    }
    return $pdf->output();
}
