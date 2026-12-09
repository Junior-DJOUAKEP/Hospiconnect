<?php
/**
 * HospiConnect v3.0 — Sauvegardes, restauration, archivage des journaux, maintenance quotidienne
 */

const BACKUP_MAGIC = '-- HospiConnect backup';
const BACKUP_SEP   = "\n-- @@\n";

function storageDir(string $sub): string {
    $d = STORAGE_PATH . '/' . $sub;
    if (!is_dir($d)) @mkdir($d, 0775, true);
    return $d;
}

/** Dossier de destination configuré (sinon dossier par défaut protégé) */
function destDir(string $paramKey, string $defaultSub): string {
    $d = trim(getParam($paramKey, ''));
    if ($d !== '' && is_dir($d) && is_writable($d)) return rtrim($d, '/\\');
    return storageDir($defaultSub);
}

/** Écrit un dump SQL complet dans $file. Retourne le nombre de tables. */
function dumpDatabase(string $file): int {
    $db = getDB();
    $fh = fopen($file, 'wb');
    if (!$fh) throw new RuntimeException("Impossible d'écrire : $file");
    fwrite($fh, BACKUP_MAGIC . ' v' . APP_VERSION . ' — ' . date('Y-m-d H:i:s') . BACKUP_SEP);
    fwrite($fh, "SET NAMES utf8mb4" . BACKUP_SEP . "SET FOREIGN_KEY_CHECKS=0" . BACKUP_SEP);
    $tables = $db->query("SHOW FULL TABLES WHERE Table_type='BASE TABLE'")->fetchAll(PDO::FETCH_COLUMN);
    foreach ($tables as $t) {
        $create = $db->query("SHOW CREATE TABLE `$t`")->fetch(PDO::FETCH_NUM)[1];
        fwrite($fh, "DROP TABLE IF EXISTS `$t`" . BACKUP_SEP . $create . BACKUP_SEP);
        $st = $db->query("SELECT * FROM `$t`");
        $batch = [];
        while ($row = $st->fetch(PDO::FETCH_NUM)) {
            $vals = array_map(fn($v) => $v === null ? 'NULL' : $db->quote((string)$v), $row);
            $batch[] = '(' . implode(',', $vals) . ')';
            if (count($batch) >= 100) { fwrite($fh, "INSERT INTO `$t` VALUES " . implode(',', $batch) . BACKUP_SEP); $batch = []; }
        }
        if ($batch) fwrite($fh, "INSERT INTO `$t` VALUES " . implode(',', $batch) . BACKUP_SEP);
    }
    fwrite($fh, "SET FOREIGN_KEY_CHECKS=1" . BACKUP_SEP);
    fclose($fh);
    return count($tables);
}

function registerBackup(string $type, string $file, ?int $userId = null): void {
    try {
        getDB()->prepare('INSERT INTO sauvegardes (type,fichier,taille,cree_par) VALUES (?,?,?,?)')
               ->execute([$type, $file, (int)@filesize($file), $userId ?? ($_SESSION['user_id'] ?? null)]);
    } catch (Throwable $e) {}
}

/** Sauvegarde de la base dans le dossier configuré. Retourne le chemin du fichier. */
function backupNow(string $type = 'base_manuelle'): string {
    $dir = destDir('backup_dir', 'backups');
    $file = $dir . DIRECTORY_SEPARATOR . 'hospiconnect_' . date('Y-m-d_His') . '.sql';
    dumpDatabase($file);
    registerBackup($type, $file);
    return $file;
}

/** Restaure un fichier .sql produit par dumpDatabase(). Retourne le nombre d'instructions. */
function restoreFromFile(string $file): int {
    $content = file_get_contents($file);
    if ($content === false || !str_starts_with($content, BACKUP_MAGIC)) {
        throw new RuntimeException("Ce fichier n'est pas une sauvegarde HospiConnect valide.");
    }
    backupNow('avant_restauration'); // filet de sécurité
    $db = getDB();
    $n = 0;
    foreach (explode(BACKUP_SEP, $content) as $stmt) {
        $stmt = trim($stmt);
        if ($stmt === '' || str_starts_with($stmt, '-- HospiConnect')) continue;
        $db->exec($stmt); $n++;
    }
    return $n;
}

/** Liste les sous-dossiers d'un chemin (sélecteur de dossier cliquable) */
function listDirs(string $path): array {
    $roots = [];
    if (DIRECTORY_SEPARATOR === '\\') { foreach (range('A', 'Z') as $l) if (@is_dir($l . ':\\')) $roots[] = $l . ':\\'; }
    else $roots = ['/'];
    if ($path === '' || !@is_dir($path)) $path = ROOT_PATH;
    $real = realpath($path) ?: $path;
    $dirs = [];
    foreach (@scandir($real) ?: [] as $e) {
        if ($e === '.' || $e === '..' || $e[0] === '.') continue;
        $full = $real . DIRECTORY_SEPARATOR . $e;
        if (@is_dir($full)) $dirs[] = ['name' => $e, 'path' => $full, 'writable' => @is_writable($full)];
    }
    usort($dirs, fn($a, $b) => strcasecmp($a['name'], $b['name']));
    $parent = dirname($real);
    return ['path' => $real, 'parent' => ($parent !== $real ? $parent : null), 'dirs' => $dirs, 'writable' => @is_writable($real), 'roots' => $roots, 'home' => ROOT_PATH];
}

/** Archive en PDF les journaux plus anciens que N jours, puis les supprime (seulement si le PDF est bien écrit). */
function archiveLogs(?int $days = null, bool $deleteAfter = true): array {
    $db = getDB();
    $days = $days ?? max(1, (int)getParam('logs_retention_days', '30'));
    $limit = date('Y-m-d H:i:s', strtotime("-$days days"));
    $st = $db->prepare('SELECT l.*, u.login FROM audit_logs l LEFT JOIN users u ON u.id=l.user_id WHERE l.cree_le < ? ORDER BY l.id ASC LIMIT 50000');
    $st->execute([$limit]);
    $rows = $st->fetchAll();
    if (!$rows) return ['n' => 0, 'file' => null];
    $d1 = date('Y-m-d', strtotime($rows[0]['cree_le'])); $d2 = date('Y-m-d', strtotime(end($rows)['cree_le']));
    $dir = destDir('logs_backup_dir', 'archives_logs');
    $file = $dir . DIRECTORY_SEPARATOR . "journal_{$d1}_au_{$d2}.pdf";
    if (is_file($file)) $file = $dir . DIRECTORY_SEPARATOR . "journal_{$d1}_au_{$d2}_" . date('His') . '.pdf';
    $pdf = logsToPdf($rows, "Journal d'audit du $d1 au $d2 (" . count($rows) . ' événements)');
    if (@file_put_contents($file, $pdf) === false || filesize($file) < 200) throw new RuntimeException("Écriture du PDF impossible : $file");
    registerBackup('logs_pdf', $file);
    if ($deleteAfter) {
        $lastId = (int)end($rows)['id'];
        $db->prepare('DELETE FROM audit_logs WHERE id <= ? AND cree_le < ?')->execute([$lastId, $limit]);
    }
    return ['n' => count($rows), 'file' => $file];
}

/** Tâches automatiques, au plus une fois par jour (déclenchées par la première page ouverte) */
function maintenanceQuotidienne(): void {
    $today = date('Y-m-d');
    if (getParam('maintenance_date') === $today) return;
    setParam('maintenance_date', $today); // verrou : une seule exécution par jour
    $db = getDB();
    $msgs = [];
    try { // 1. Archivage + purge des journaux
        $r = archiveLogs();
        if ($r['n']) { $msgs[] = $r['n'] . ' événements archivés'; auditLog('MAINT_ARCHIVE_LOGS', null, 'audit_logs', ['n' => $r['n'], 'fichier' => basename($r['file'])]); }
        setParam('logs_archive_erreur', '');
    } catch (Throwable $e) { setParam('logs_archive_erreur', $e->getMessage()); error_log('[HospiConnect] archive logs : ' . $e->getMessage()); }
    try { // 2. Sauvegarde automatique de la base
        if (getParam('backup_auto', '1') === '1') {
            $f = backupNow('base_auto'); setParam('backup_erreur', '');
            $keep = max(1, (int)getParam('backup_keep', '14'));
            $old = $db->query("SELECT id, fichier FROM sauvegardes WHERE type='base_auto' ORDER BY id DESC LIMIT 1000 OFFSET $keep")->fetchAll();
            foreach ($old as $o) { @unlink($o['fichier']); $db->prepare('DELETE FROM sauvegardes WHERE id=?')->execute([$o['id']]); }
        }
    } catch (Throwable $e) { setParam('backup_erreur', $e->getMessage()); error_log('[HospiConnect] backup auto : ' . $e->getMessage()); }
    try { // 3. Rappels de vaccins (dans 3 jours) et de rendez-vous (demain)
        if (moduleActif('sms')) {
            $q = $db->query("SELECT v.id, p.id pid, p.prenom, p.telephone, c.nom, v.prochaine_dose FROM vaccinations v JOIN patients p ON p.id=v.patient_id JOIN vaccins_catalogue c ON c.id=v.vaccin_id
                             WHERE v.rappel_envoye=0 AND v.prochaine_dose IS NOT NULL AND v.prochaine_dose <= CURDATE() + INTERVAL 3 DAY AND v.prochaine_dose >= CURDATE() AND p.telephone IS NOT NULL");
            foreach ($q->fetchAll() as $v) {
                sendSms($v['telephone'], APP_ETABLISSEMENT . ": rappel {$v['prenom']}, dose de {$v['nom']} prévue le " . date('d/m/Y', strtotime($v['prochaine_dose'])) . '.', (int)$v['pid'], 0, 'vaccin');
                $db->prepare('UPDATE vaccinations SET rappel_envoye=1 WHERE id=?')->execute([$v['id']]);
            }
            $q = $db->query("SELECT r.id, p.id pid, p.prenom, p.telephone, r.date_rdv FROM rendez_vous r JOIN patients p ON p.id=r.patient_id
                             WHERE r.rappel_envoye=0 AND r.statut IN ('prevu','confirme') AND DATE(r.date_rdv)=CURDATE() + INTERVAL 1 DAY AND p.telephone IS NOT NULL");
            foreach ($q->fetchAll() as $r) {
                sendSms($r['telephone'], APP_ETABLISSEMENT . ": rappel {$r['prenom']}, rendez-vous demain à " . date('H:i', strtotime($r['date_rdv'])) . '.', (int)$r['pid'], 0, 'rdv');
                $db->prepare('UPDATE rendez_vous SET rappel_envoye=1 WHERE id=?')->execute([$r['id']]);
            }
        }
    } catch (Throwable $e) { error_log('[HospiConnect] rappels : ' . $e->getMessage()); }
}
