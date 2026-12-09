<?php
require_once __DIR__ . '/../../includes/config.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/functions.php';
requireAuth(['admin', 'superadmin']);
$db = getDB(); $msg = $err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) $err = 'Erreur de sécurité.';
    else try {
        $a = $_POST['action'] ?? '';
        if ($a === 'backup') { $f = backupNow('base_manuelle'); auditLog('SAUVEGARDE', null, 'sauvegardes', ['f' => basename($f)]); $msg = 'Sauvegarde créée : ' . $f; }
        elseif ($a === 'dir') {
            $d = trim($_POST['backup_dir'] ?? '');
            if ($d !== '' && (!is_dir($d) || !is_writable($d))) $err = 'Dossier inaccessible en écriture.';
            else { setParam('backup_dir', $d); $msg = 'Dossier de sauvegarde enregistré.'; }
        }
        elseif ($a === 'restore') {
            if (trim($_POST['confirm'] ?? '') !== 'RESTAURER') throw new RuntimeException('Tapez RESTAURER pour confirmer.');
            $file = '';
            if (!empty($_FILES['sqlfile']['tmp_name']) && $_FILES['sqlfile']['error'] === UPLOAD_ERR_OK) $file = $_FILES['sqlfile']['tmp_name'];
            elseif (!empty($_POST['id'])) { $s = $db->prepare("SELECT fichier FROM sauvegardes WHERE id=? AND type<>'logs_pdf'"); $s->execute([(int)$_POST['id']]); $file = (string)$s->fetchColumn(); }
            if ($file === '' || !is_file($file)) throw new RuntimeException('Aucun fichier de sauvegarde sélectionné.');
            $n = restoreFromFile($file);
            try { auditLog('RESTAURATION', null, 'sauvegardes', ['instructions' => $n]); } catch (Throwable $e) {}
            $msg = "Restauration terminée ($n instructions). Une sauvegarde de sécurité a été créée avant.";
        }
    } catch (Throwable $e) { $err = $e->getMessage(); }
}
$list = $db->query("SELECT s.*, u.login FROM sauvegardes s LEFT JOIN users u ON u.id=s.cree_par WHERE s.type<>'logs_pdf' ORDER BY s.id DESC LIMIT 100")->fetchAll();
$csrf = generateCsrfToken(); $pageTitle = 'Sauvegardes';
require_once INCLUDES_PATH . '/header.php';
$labels = ['base_manuelle' => ['Manuelle', 'primary'], 'base_auto' => ['Automatique', 'success'], 'avant_restauration' => ['Avant restauration', 'warning']];
?>
<h4 class="fw-bold mb-3" style="color:var(--hc-blue-dark)"><i class="bi bi-database-down me-2"></i>Sauvegardes et restauration</h4>
<?php if ($msg): ?><div class="alert alert-success py-2"><?= sanitize($msg) ?></div><?php endif; ?>
<?php if ($err): ?><div class="alert alert-danger py-2"><?= sanitize($err) ?></div><?php endif; ?>
<div class="row g-3 mb-3">
 <div class="col-lg-6"><div class="hc-card h-100"><h6 class="fw-bold">Sauvegarder maintenant</h6>
  <form method="POST" class="mb-3"><input type="hidden" name="csrf_token" value="<?= $csrf ?>"><input type="hidden" name="action" value="backup"><button class="btn btn-hc-primary"><i class="bi bi-cloud-arrow-down me-1"></i>Créer une sauvegarde de la base</button></form>
  <form method="POST"><input type="hidden" name="csrf_token" value="<?= $csrf ?>"><input type="hidden" name="action" value="dir"><label class="form-label small fw-semibold">Dossier de destination</label>
   <div class="input-group"><input class="form-control" id="bdir" name="backup_dir" value="<?= sanitize(getParam('backup_dir', '')) ?>" readonly placeholder="Dossier protégé par défaut (storage/backups)"><button type="button" class="btn btn-outline-primary hc-browse" data-target="bdir"><i class="bi bi-folder2-open me-1"></i>Parcourir</button><button class="btn btn-outline-success">Enregistrer</button></div></form>
  <div class="form-text mt-2">Sauvegarde automatique : <?= getParam('backup_auto', '1') === '1' ? 'activée (1×/jour, ' . (int)getParam('backup_keep', '14') . ' conservées)' : 'désactivée' ?> — réglable dans <a href="parametres.php?tab=sys">Paramètres</a>.</div></div></div>
 <div class="col-lg-6"><div class="hc-card h-100 border-danger"><h6 class="fw-bold text-danger"><i class="bi bi-exclamation-triangle me-1"></i>Restaurer</h6>
  <p class="small text-muted mb-2">Remplace TOUTES les données actuelles. Une sauvegarde de sécurité est créée automatiquement avant.</p>
  <form method="POST" enctype="multipart/form-data"><input type="hidden" name="csrf_token" value="<?= $csrf ?>"><input type="hidden" name="action" value="restore">
   <input type="file" name="sqlfile" accept=".sql" class="form-control form-control-sm mb-2"><div class="small text-muted mb-2">…ou cliquez « Restaurer » sur une ligne de la liste ci-dessous.</div>
   <input type="hidden" name="id" id="rid"><div id="rsel" class="small fw-semibold mb-2"></div>
   <input class="form-control form-control-sm mb-2" name="confirm" placeholder="Tapez RESTAURER pour confirmer" autocomplete="off">
   <button class="btn btn-danger btn-sm" onclick="return confirm('Remplacer toutes les données actuelles ?')">Restaurer</button></form></div></div>
</div>
<div class="hc-card"><div class="table-responsive"><table class="table table-hc align-middle mb-0"><thead><tr><th>Date</th><th>Type</th><th>Fichier</th><th>Taille</th><th>Par</th><th class="text-end"></th></tr></thead><tbody>
<?php foreach ($list as $b): $ex = is_file($b['fichier']); [$l, $c] = $labels[$b['type']] ?? [$b['type'], 'secondary']; ?>
<tr><td><?= date('d/m/Y H:i', strtotime($b['cree_le'])) ?></td><td><span class="badge bg-<?= $c ?>"><?= $l ?></span></td><td><small class="text-break"><?= sanitize($b['fichier']) ?></small><?= $ex ? '' : ' <span class="badge bg-secondary">fichier absent</span>' ?></td><td><?= round($b['taille'] / 1024) ?> Ko</td><td><?= sanitize($b['login'] ?? 'auto') ?></td>
<td class="text-end text-nowrap"><?php if ($ex): ?><a class="btn btn-sm btn-outline-primary" href="telecharger.php?id=<?= $b['id'] ?>" title="Télécharger"><i class="bi bi-download"></i></a>
<button type="button" class="btn btn-sm btn-outline-danger" onclick="document.getElementById('rid').value=<?= $b['id'] ?>;document.getElementById('rsel').textContent='Sélection : <?= date('d/m/Y H:i', strtotime($b['cree_le'])) ?>';"><i class="bi bi-arrow-counterclockwise"></i> Restaurer</button><?php endif; ?></td></tr>
<?php endforeach; if (!$list): ?><tr><td colspan="6" class="text-center text-muted py-4">Aucune sauvegarde pour l'instant.</td></tr><?php endif; ?></tbody></table></div></div>
<?php require_once INCLUDES_PATH . '/footer.php'; ?>
