<?php
require_once __DIR__ . '/../../includes/config.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/functions.php';
requireAuth();requirePerm('tarifs.gerer');
$db = getDB(); $msg = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && verifyCsrfToken($_POST['csrf_token'] ?? '')) {
    $a = $_POST['action'] ?? '';
    if ($a === 'ajouter' && trim($_POST['libelle'] ?? '') !== '') {
        $db->prepare('INSERT INTO tarifs (libelle,prix,service_id) VALUES (?,?,?)')->execute([trim($_POST['libelle']), max(0, (int)$_POST['prix']), ($_POST['service_id'] ?? '') ?: null]);
        auditLog('TARIF_AJOUT', (int)$db->lastInsertId(), 'tarifs'); $msg = 'Tarif ajouté.';
    } elseif ($a === 'maj') {
        $db->prepare('UPDATE tarifs SET prix=? WHERE id=?')->execute([max(0, (int)$_POST['prix']), (int)$_POST['id']]); auditLog('TARIF_MAJ', (int)$_POST['id'], 'tarifs'); $msg = 'Prix mis à jour.';
    } elseif ($a === 'toggle') { $db->prepare('UPDATE tarifs SET actif=1-actif WHERE id=?')->execute([(int)$_POST['id']]); }
}
$tarifs = $db->query('SELECT t.*, s.nom_service FROM tarifs t LEFT JOIN services s ON s.id=t.service_id ORDER BY t.actif DESC, t.libelle')->fetchAll();
$services = $db->query('SELECT id, nom_service FROM services WHERE actif=1')->fetchAll();
$csrf = generateCsrfToken(); $pageTitle = 'Tarifs';
require_once INCLUDES_PATH . '/header.php';
?>
<div class="d-flex align-items-center gap-2 mb-3"><a href="dashboard.php" class="btn btn-sm btn-outline-secondary"><i class="bi bi-arrow-left"></i></a><h4 class="mb-0 fw-bold" style="color:var(--hc-blue-dark)"><i class="bi bi-tags me-2"></i>Tarifs des actes</h4></div>
<?php if ($msg): ?><div class="alert alert-success py-2"><?= sanitize($msg) ?></div><?php endif; ?>
<div class="row g-3"><div class="col-lg-8"><div class="hc-card"><table class="table table-hc mb-0 align-middle"><thead><tr><th>Acte</th><th>Service</th><th>Prix (<?= sanitize(getParam('devise', 'FCFA')) ?>)</th><th></th></tr></thead><tbody>
<?php foreach ($tarifs as $t): ?><tr class="<?= $t['actif'] ? '' : 'opacity-50' ?>"><td><?= sanitize($t['libelle']) ?></td><td><small><?= sanitize($t['nom_service'] ?? 'Tous') ?></small></td>
<td><form method="POST" class="d-flex gap-1"><input type="hidden" name="csrf_token" value="<?= $csrf ?>"><input type="hidden" name="action" value="maj"><input type="hidden" name="id" value="<?= $t['id'] ?>"><input type="number" name="prix" value="<?= $t['prix'] ?>" class="form-control form-control-sm" style="width:110px"><button class="btn btn-sm btn-outline-primary">OK</button></form></td>
<td><form method="POST"><input type="hidden" name="csrf_token" value="<?= $csrf ?>"><input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?= $t['id'] ?>"><button class="btn btn-sm btn-outline-secondary"><?= $t['actif'] ? 'Désactiver' : 'Activer' ?></button></form></td></tr><?php endforeach; ?></tbody></table></div></div>
<div class="col-lg-4"><div class="hc-card"><div class="hc-card-header"><div class="icon"><i class="bi bi-plus-circle"></i></div><h5>Nouvel acte</h5></div><form method="POST"><input type="hidden" name="csrf_token" value="<?= $csrf ?>"><input type="hidden" name="action" value="ajouter">
<input class="form-control form-control-sm mb-2" name="libelle" placeholder="Libellé" required><input type="number" class="form-control form-control-sm mb-2" name="prix" placeholder="Prix" required>
<select class="form-select form-select-sm mb-2" name="service_id"><option value="">Tous les services</option><?php foreach ($services as $s): ?><option value="<?= $s['id'] ?>"><?= sanitize($s['nom_service']) ?></option><?php endforeach; ?></select><button class="btn btn-hc-primary btn-sm w-100">Ajouter</button></form></div></div></div>
<?php require_once INCLUDES_PATH . '/footer.php'; ?>
