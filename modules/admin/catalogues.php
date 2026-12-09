<?php
require_once __DIR__ . '/../../includes/config.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/functions.php';
requireAuth(['admin', 'superadmin']);
$db = getDB(); $msg = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && verifyCsrfToken($_POST['csrf_token'] ?? '')) {
    $a = $_POST['action'] ?? ''; $id = (int)($_POST['id'] ?? 0);
    if ($a === 'ex_add' && trim($_POST['libelle']) !== '') {
        $cat = in_array($_POST['categorie'], ['laboratoire', 'imagerie', 'autre'], true) ? $_POST['categorie'] : 'laboratoire';
        $db->prepare('INSERT INTO examens_catalogue (libelle,categorie,prix) VALUES (?,?,?)')->execute([trim($_POST['libelle']), $cat, max(0, (int)$_POST['prix'])]); $msg = 'Examen ajouté.';
    } elseif ($a === 'ex_save') { $db->prepare('UPDATE examens_catalogue SET libelle=?, prix=?, actif=? WHERE id=?')->execute([trim($_POST['libelle']), max(0, (int)$_POST['prix']), isset($_POST['actif']) ? 1 : 0, $id]); $msg = 'Examen mis à jour.'; }
    elseif ($a === 'vx_add' && trim($_POST['nom']) !== '') {
        $db->prepare('INSERT INTO vaccins_catalogue (nom,nb_doses,intervalle_jours,prix) VALUES (?,?,?,?)')->execute([trim($_POST['nom']), max(1, (int)$_POST['nb_doses']), max(0, (int)$_POST['intervalle']), max(0, (int)$_POST['prix'])]); $msg = 'Vaccin ajouté.';
    } elseif ($a === 'vx_save') { $db->prepare('UPDATE vaccins_catalogue SET nom=?, nb_doses=?, intervalle_jours=?, prix=?, actif=? WHERE id=?')->execute([trim($_POST['nom']), max(1, (int)$_POST['nb_doses']), max(0, (int)$_POST['intervalle']), max(0, (int)$_POST['prix']), isset($_POST['actif']) ? 1 : 0, $id]); $msg = 'Vaccin mis à jour.'; }
    auditLog('MODIF_CATALOGUE', $id ?: null, 'catalogues', ['a' => $a]);
}
$ex = $db->query('SELECT * FROM examens_catalogue ORDER BY categorie, libelle')->fetchAll();
$vx = $db->query('SELECT * FROM vaccins_catalogue ORDER BY nom')->fetchAll();
$csrf = generateCsrfToken(); $pageTitle = 'Catalogues';
require_once INCLUDES_PATH . '/header.php';
$h = '<input type="hidden" name="csrf_token" value="' . $csrf . '">';
?>
<h4 class="fw-bold mb-3" style="color:var(--hc-blue-dark)"><i class="bi bi-journal-medical me-2"></i>Catalogues : examens et vaccins</h4>
<?php if ($msg): ?><div class="alert alert-success py-2"><?= sanitize($msg) ?></div><?php endif; ?>
<div class="row g-3"><div class="col-lg-6"><div class="hc-card"><h6 class="fw-bold">Examens (laboratoire, imagerie…)</h6>
<form method="POST" class="row g-1 mb-3"><?= $h ?><input type="hidden" name="action" value="ex_add"><div class="col-5"><input class="form-control form-control-sm" name="libelle" placeholder="Libellé" required></div><div class="col-3"><select name="categorie" class="form-select form-select-sm"><option value="laboratoire">Labo</option><option value="imagerie">Imagerie</option><option value="autre">Autre</option></select></div><div class="col-2"><input type="number" min="0" class="form-control form-control-sm" name="prix" placeholder="Prix" required></div><div class="col-2"><button class="btn btn-sm btn-hc-primary w-100">+</button></div></form>
<table class="table table-sm align-middle"><?php foreach ($ex as $e): ?><tr><form method="POST"><?= $h ?><input type="hidden" name="action" value="ex_save"><input type="hidden" name="id" value="<?= $e['id'] ?>"><td><input class="form-control form-control-sm" name="libelle" value="<?= sanitize($e['libelle']) ?>"><small class="text-muted"><?= $e['categorie'] ?></small></td><td style="width:100px"><input type="number" min="0" class="form-control form-control-sm" name="prix" value="<?= $e['prix'] ?>"></td><td><input type="checkbox" class="form-check-input" name="actif" <?= $e['actif'] ? 'checked' : '' ?> title="Actif"></td><td><button class="btn btn-sm btn-outline-success"><i class="bi bi-check"></i></button></td></form></tr><?php endforeach; if (!$ex) echo '<tr><td class="text-muted">Aucun examen. Ajoutez-en ci-dessus.</td></tr>'; ?></table></div></div>
<div class="col-lg-6"><div class="hc-card"><h6 class="fw-bold">Vaccins</h6>
<form method="POST" class="row g-1 mb-3"><?= $h ?><input type="hidden" name="action" value="vx_add"><div class="col-4"><input class="form-control form-control-sm" name="nom" placeholder="Nom" required></div><div class="col-2"><input type="number" min="1" class="form-control form-control-sm" name="nb_doses" value="1" title="Nombre de doses"></div><div class="col-2"><input type="number" min="0" class="form-control form-control-sm" name="intervalle" value="0" title="Jours entre doses"></div><div class="col-2"><input type="number" min="0" class="form-control form-control-sm" name="prix" placeholder="Prix" required></div><div class="col-2"><button class="btn btn-sm btn-hc-primary w-100">+</button></div></form>
<table class="table table-sm align-middle"><thead><tr><th>Nom</th><th>Doses</th><th>Jours</th><th>Prix</th><th></th><th></th></tr></thead><?php foreach ($vx as $v): ?><tr><form method="POST"><?= $h ?><input type="hidden" name="action" value="vx_save"><input type="hidden" name="id" value="<?= $v['id'] ?>"><td><input class="form-control form-control-sm" name="nom" value="<?= sanitize($v['nom']) ?>"></td><td style="width:60px"><input type="number" min="1" class="form-control form-control-sm" name="nb_doses" value="<?= $v['nb_doses'] ?>"></td><td style="width:70px"><input type="number" min="0" class="form-control form-control-sm" name="intervalle" value="<?= $v['intervalle_jours'] ?>"></td><td style="width:90px"><input type="number" min="0" class="form-control form-control-sm" name="prix" value="<?= $v['prix'] ?>"></td><td><input type="checkbox" class="form-check-input" name="actif" <?= $v['actif'] ? 'checked' : '' ?>></td><td><button class="btn btn-sm btn-outline-success"><i class="bi bi-check"></i></button></td></form></tr><?php endforeach; if (!$vx) echo '<tr><td colspan="6" class="text-muted">Aucun vaccin.</td></tr>'; ?></table>
<div class="form-text">« Jours » = délai entre deux doses (rappel automatique).</div></div></div></div>
<?php require_once INCLUDES_PATH . '/footer.php'; ?>
