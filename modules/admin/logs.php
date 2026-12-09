<?php
require_once __DIR__ . '/../../includes/config.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/functions.php';

requireAuth(['superadmin']); // SEUL le super administrateur voit les journaux
$db = getDB(); $msg = $err = '';

$d1 = $_GET['d1'] ?? date('Y-m-d', strtotime('-7 days')); $d2 = $_GET['d2'] ?? date('Y-m-d');
$fu = (int)($_GET['user_id'] ?? 0); $fa = trim($_GET['action'] ?? ''); $q = trim($_GET['q'] ?? '');
$page = max(1, (int)($_GET['p'] ?? 1)); $per = 50;
$where = ['DATE(l.cree_le) BETWEEN ? AND ?']; $par = [$d1, $d2];
if ($fu) { $where[] = 'l.user_id=?'; $par[] = $fu; }
if ($fa !== '') { $where[] = 'l.action LIKE ?'; $par[] = "%$fa%"; }
if ($q !== '') { $where[] = '(l.details LIKE ? OR l.ip_address LIKE ?)'; $par[] = "%$q%"; $par[] = "%$q%"; }
$W = implode(' AND ', $where);
$sel = "SELECT l.*, u.login, u.nom_complet FROM audit_logs l LEFT JOIN users u ON u.id=l.user_id WHERE $W ORDER BY l.cree_le DESC, l.id DESC";

if (isset($_GET['export'])) {
    $st = $db->prepare($sel . ' LIMIT 20000'); $st->execute($par); $rows = $st->fetchAll();
    auditLog('EXPORT_JOURNAL', null, 'audit_logs', ['format' => $_GET['export'], 'n' => count($rows)]);
    if ($_GET['export'] === 'pdf') {
        header('Content-Type: application/pdf'); header('Content-Disposition: attachment; filename="journal_' . $d1 . '_' . $d2 . '.pdf"');
        echo logsToPdf($rows, "Journal d'audit du $d1 au $d2 (" . count($rows) . ' événements)'); exit;
    }
    header('Content-Type: text/csv; charset=utf-8'); header('Content-Disposition: attachment; filename="journal_' . $d1 . '_' . $d2 . '.csv"');
    echo "\xEF\xBB\xBF"; $o = fopen('php://output', 'w'); fputcsv($o, ['Date', 'Utilisateur', 'Action', 'Table', 'ID', 'IP', 'Détails'], ';');
    foreach ($rows as $r) fputcsv($o, [$r['cree_le'], $r['login'] ?? 'système', $r['action'], $r['table_cible'], $r['entite_id'], $r['ip_address'], $r['details']], ';'); exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && verifyCsrfToken($_POST['csrf_token'] ?? '')) {
    try {
        if (($_POST['action2'] ?? '') === 'retention') {
            $n = max(1, (int)$_POST['days']); setParam('logs_retention_days', (string)$n); auditLog('MODIF_RETENTION_LOGS', null, 'parametres', ['jours' => $n]); $msg = "Rétention : $n jours.";
        } elseif (($_POST['action2'] ?? '') === 'dir') {
            $d = trim($_POST['logs_backup_dir'] ?? '');
            if ($d !== '' && (!is_dir($d) || !is_writable($d))) $err = 'Dossier inaccessible en écriture.'; else { setParam('logs_backup_dir', $d); $msg = 'Dossier des archives enregistré.'; }
        } elseif (($_POST['action2'] ?? '') === 'archive') {
            $r = archiveLogs((int)getParam('logs_retention_days', '30'), true);
            $msg = $r['n'] ? "{$r['n']} événements archivés en PDF : {$r['file']}" : 'Rien à archiver (aucun journal plus ancien que la limite).';
        }
    } catch (Throwable $e) { $err = $e->getMessage(); }
}

$tot = $db->prepare("SELECT COUNT(*) FROM audit_logs l WHERE $W"); $tot->execute($par); $totalRows = (int)$tot->fetchColumn();
$printMode = isset($_GET['print']);
$st = $db->prepare($sel . ($printMode ? ' LIMIT 2000' : " LIMIT $per OFFSET " . (($page - 1) * $per))); $st->execute($par); $logs = $st->fetchAll();
$users = $db->query('SELECT id, login, nom_complet FROM users ORDER BY nom_complet')->fetchAll();
$archives = $db->query("SELECT * FROM sauvegardes WHERE type='logs_pdf' ORDER BY id DESC LIMIT 30")->fetchAll();
$qs = http_build_query(['d1' => $d1, 'd2' => $d2, 'user_id' => $fu ?: '', 'action' => $fa, 'q' => $q]);
$col = ['CONNEXION_SUCCES' => 'success', 'CONNEXION_ECHEC' => 'warning', 'CONNEXION_ECHEC_BLOCAGE' => 'danger', 'DECONNEXION' => 'secondary', 'RESET_MDP' => 'warning', 'MODIF_PERMISSIONS' => 'danger', 'RESTAURATION' => 'danger'];

if ($printMode): ?><!DOCTYPE html><html lang="fr"><head><meta charset="utf-8"><title>Journal d'audit</title>
<style>@page{size:A4 landscape;margin:10mm}body{font:10px Arial;color:#000}h2{margin:0}table{width:100%;border-collapse:collapse}td,th{border:1px solid #999;padding:2px 4px;text-align:left;vertical-align:top}th{background:#eee}</style></head>
<body onload="window.print()"><h2><?= sanitize(APP_ETABLISSEMENT) ?> — Journal d'audit</h2><p>Période : <?= sanitize($d1) ?> au <?= sanitize($d2) ?> — <?= $totalRows ?> événements (imprimé le <?= date('d/m/Y H:i') ?>)</p>
<table><tr><th>Date</th><th>Utilisateur</th><th>Action</th><th>Table/ID</th><th>IP</th><th>Détails</th></tr>
<?php foreach ($logs as $l): ?><tr><td><?= date('d/m/Y H:i:s', strtotime($l['cree_le'])) ?></td><td><?= sanitize($l['login'] ?? 'système') ?></td><td><?= sanitize($l['action']) ?></td><td><?= sanitize(($l['table_cible'] ?? '') . ' ' . ($l['entite_id'] ?? '')) ?></td><td><?= sanitize($l['ip_address'] ?? '') ?></td><td><?= sanitize($l['details'] ?? '') ?></td></tr><?php endforeach; ?></table></body></html>
<?php exit; endif;

$csrf = generateCsrfToken(); $pageTitle = "Journal d'audit";
require_once INCLUDES_PATH . '/header.php';
?>
<div class="d-flex align-items-center gap-2 mb-3 flex-wrap">
  <h4 class="mb-0 fw-bold text-danger"><i class="bi bi-journal-text me-2"></i>Journal d'audit</h4>
  <span class="badge bg-secondary"><?= number_format($totalRows) ?> entrées</span><span class="badge bg-danger">Super administrateur uniquement</span>
  <div class="ms-auto d-flex gap-1"><a class="btn btn-sm btn-outline-secondary" target="_blank" href="?<?= $qs ?>&print=1"><i class="bi bi-printer me-1"></i>Imprimer</a>
  <a class="btn btn-sm btn-outline-danger" href="?<?= $qs ?>&export=pdf"><i class="bi bi-file-pdf me-1"></i>PDF</a><a class="btn btn-sm btn-outline-success" href="?<?= $qs ?>&export=csv"><i class="bi bi-filetype-csv me-1"></i>CSV</a></div>
</div>
<?php if ($msg): ?><div class="alert alert-success py-2 text-break"><?= sanitize($msg) ?></div><?php endif; ?><?php if ($err): ?><div class="alert alert-danger py-2"><?= sanitize($err) ?></div><?php endif; ?>
<div class="hc-card mb-3"><form method="GET" class="row g-2 align-items-end">
  <div class="col-md-2"><label class="form-label">Du</label><input type="date" class="form-control" name="d1" value="<?= sanitize($d1) ?>"></div>
  <div class="col-md-2"><label class="form-label">Au</label><input type="date" class="form-control" name="d2" value="<?= sanitize($d2) ?>"></div>
  <div class="col-md-3"><label class="form-label">Utilisateur</label><select class="form-select" name="user_id"><option value="">Tous</option><?php foreach ($users as $u): ?><option value="<?= $u['id'] ?>" <?= $fu == $u['id'] ? 'selected' : '' ?>><?= sanitize($u['login']) ?></option><?php endforeach; ?></select></div>
  <div class="col-md-2"><label class="form-label">Action</label><input class="form-control" name="action" value="<?= sanitize($fa) ?>" placeholder="ex. RESET"></div>
  <div class="col-md-2"><label class="form-label">Texte / IP</label><input class="form-control" name="q" value="<?= sanitize($q) ?>"></div>
  <div class="col-md-1"><button class="btn btn-hc-primary w-100"><i class="bi bi-search"></i></button></div></form></div>
<div class="hc-card mb-3"><div class="table-responsive"><table class="table table-hc table-sm align-middle mb-0"><thead><tr><th>Date</th><th>Utilisateur</th><th>Action</th><th>Cible</th><th>IP</th><th>Détails</th></tr></thead><tbody>
<?php foreach ($logs as $l): ?><tr><td class="text-nowrap"><small><?= date('d/m/Y H:i:s', strtotime($l['cree_le'])) ?></small></td><td><?= sanitize($l['login'] ?? 'système') ?></td><td><span class="badge bg-<?= $col[$l['action']] ?? 'secondary' ?>"><?= sanitize($l['action']) ?></span></td><td><small><?= sanitize(($l['table_cible'] ?? '') . ' ' . ($l['entite_id'] ?? '')) ?></small></td><td><small><?= sanitize($l['ip_address'] ?? '') ?></small></td><td><small class="text-break"><?= sanitize($l['details'] ?? '') ?></small></td></tr>
<?php endforeach; if (!$logs): ?><tr><td colspan="6" class="text-center text-muted py-4">Aucun événement sur cette période.</td></tr><?php endif; ?></tbody></table></div>
<?php $pages = (int)ceil($totalRows / $per); if ($pages > 1): ?><nav class="mt-2"><ul class="pagination pagination-sm mb-0"><?php for ($i = max(1, $page - 3); $i <= min($pages, $page + 3); $i++): ?><li class="page-item <?= $i == $page ? 'active' : '' ?>"><a class="page-link" href="?<?= $qs ?>&p=<?= $i ?>"><?= $i ?></a></li><?php endfor; ?></ul></nav><?php endif; ?></div>

<div class="row g-3"><div class="col-lg-6"><div class="hc-card h-100"><h6 class="fw-bold"><i class="bi bi-archive me-1"></i>Archivage automatique en PDF</h6>
 <p class="small text-muted">Chaque jour, les journaux plus anciens que la limite sont <strong>sauvegardés en PDF</strong> dans le dossier choisi, puis supprimés.</p>
 <form method="POST" class="d-flex gap-2 mb-2"><input type="hidden" name="csrf_token" value="<?= $csrf ?>"><input type="hidden" name="action2" value="retention"><div class="input-group input-group-sm"><span class="input-group-text">Conserver</span><input type="number" min="1" class="form-control" name="days" value="<?= (int)getParam('logs_retention_days', '30') ?>"><span class="input-group-text">jours</span><button class="btn btn-outline-success">OK</button></div></form>
 <form method="POST" class="mb-2"><input type="hidden" name="csrf_token" value="<?= $csrf ?>"><input type="hidden" name="action2" value="dir"><div class="input-group input-group-sm"><input class="form-control" id="ldir" name="logs_backup_dir" readonly value="<?= sanitize(getParam('logs_backup_dir', '')) ?>" placeholder="Dossier par défaut (storage/archives_logs)"><button type="button" class="btn btn-outline-primary hc-browse" data-target="ldir"><i class="bi bi-folder2-open me-1"></i>Parcourir</button><button class="btn btn-outline-success">Enregistrer</button></div></form>
 <form method="POST" onsubmit="return confirm('Archiver et supprimer maintenant les journaux trop anciens ?')"><input type="hidden" name="csrf_token" value="<?= $csrf ?>"><input type="hidden" name="action2" value="archive"><button class="btn btn-sm btn-outline-danger">Archiver maintenant</button></form></div></div>
<div class="col-lg-6"><div class="hc-card h-100"><h6 class="fw-bold"><i class="bi bi-file-earmark-pdf me-1"></i>Archives PDF</h6><div class="list-group list-group-flush">
<?php foreach ($archives as $a): ?><div class="list-group-item d-flex justify-content-between align-items-center px-0"><small class="text-break"><?= sanitize(basename($a['fichier'])) ?><br><span class="text-muted"><?= date('d/m/Y H:i', strtotime($a['cree_le'])) ?> · <?= round($a['taille'] / 1024) ?> Ko</span></small>
<?php if (is_file($a['fichier'])): ?><a class="btn btn-sm btn-outline-primary" href="telecharger.php?id=<?= $a['id'] ?>"><i class="bi bi-download"></i></a><?php endif; ?></div>
<?php endforeach; if (!$archives) echo '<div class="text-muted small">Aucune archive pour le moment.</div>'; ?></div></div></div></div>
<?php require_once INCLUDES_PATH . '/footer.php'; ?>
