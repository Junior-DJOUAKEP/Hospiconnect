<?php
require_once __DIR__ . '/../../includes/config.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/functions.php';
requireAuth(['admin', 'superadmin']); requireModule('hospitalisation');
$db = getDB(); $msg = $err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && verifyCsrfToken($_POST['csrf_token'] ?? '')) {
    $a = $_POST['action'] ?? ''; $id = (int)($_POST['id'] ?? 0);
    try {
        if ($a === 'cat_add' && trim($_POST['nom']) !== '') { $db->prepare('INSERT INTO categories_chambre (nom,prix_nuit) VALUES (?,?)')->execute([trim($_POST['nom']), max(0, (int)$_POST['prix'])]); $msg = 'Catégorie ajoutée.'; }
        elseif ($a === 'cat_save') { $db->prepare('UPDATE categories_chambre SET nom=?, prix_nuit=?, actif=? WHERE id=?')->execute([trim($_POST['nom']), max(0, (int)$_POST['prix']), isset($_POST['actif']) ? 1 : 0, $id]); $msg = 'Catégorie mise à jour.'; }
        elseif ($a === 'ch_add' && trim($_POST['numero']) !== '') { $db->prepare('INSERT INTO chambres (numero,categorie_id,nb_lits) VALUES (?,?,?)')->execute([trim($_POST['numero']), (int)$_POST['categorie_id'], max(1, (int)$_POST['nb_lits'])]); $msg = 'Chambre ajoutée.'; }
        elseif ($a === 'ch_save') { $db->prepare('UPDATE chambres SET numero=?, categorie_id=?, nb_lits=?, actif=? WHERE id=?')->execute([trim($_POST['numero']), (int)$_POST['categorie_id'], max(1, (int)$_POST['nb_lits']), isset($_POST['actif']) ? 1 : 0, $id]); $msg = 'Chambre mise à jour.'; }
        auditLog('MODIF_CHAMBRES', $id ?: null, 'chambres', ['a' => $a]);
    } catch (PDOException $e) { $err = str_contains($e->getMessage(), 'Duplicate') ? 'Ce numéro de chambre existe déjà.' : $e->getMessage(); }
}
$cats = $db->query('SELECT * FROM categories_chambre ORDER BY prix_nuit')->fetchAll();
$ch = $db->query("SELECT c.*, (SELECT COUNT(*) FROM hospitalisations h WHERE h.chambre_id=c.id AND h.statut IN ('en_cours','sortie_proposee')) occ FROM chambres c ORDER BY numero")->fetchAll();
$csrf = generateCsrfToken(); $pageTitle = 'Chambres'; require_once INCLUDES_PATH . '/header.php';
$h = '<input type="hidden" name="csrf_token" value="' . $csrf . '">';
$opts = fn($sel) => implode('', array_map(fn($c) => '<option value="' . $c['id'] . '"' . ($c['id'] == $sel ? ' selected' : '') . '>' . sanitize($c['nom']) . ' (' . money($c['prix_nuit']) . ')</option>', $cats));
?>
<h4 class="fw-bold mb-3" style="color:var(--hc-blue-dark)"><i class="bi bi-door-closed me-2"></i>Chambres et tarifs d'hospitalisation</h4>
<?php if ($msg): ?><div class="alert alert-success py-2"><?= sanitize($msg) ?></div><?php endif; ?><?php if ($err): ?><div class="alert alert-danger py-2"><?= sanitize($err) ?></div><?php endif; ?>
<div class="row g-3"><div class="col-lg-5"><div class="hc-card"><h6 class="fw-bold">1. Catégories (prix par nuit)</h6>
<form method="POST" class="row g-1 mb-3"><?= $h ?><input type="hidden" name="action" value="cat_add"><div class="col-6"><input class="form-control form-control-sm" name="nom" placeholder="ex. VIP, Standard" required></div><div class="col-4"><input type="number" min="0" class="form-control form-control-sm" name="prix" placeholder="Prix/nuit" required></div><div class="col-2"><button class="btn btn-sm btn-hc-primary w-100">+</button></div></form>
<table class="table table-sm align-middle"><?php foreach ($cats as $c): ?><tr><form method="POST"><?= $h ?><input type="hidden" name="action" value="cat_save"><input type="hidden" name="id" value="<?= $c['id'] ?>"><td><input class="form-control form-control-sm" name="nom" value="<?= sanitize($c['nom']) ?>"></td><td style="width:110px"><input type="number" min="0" class="form-control form-control-sm" name="prix" value="<?= $c['prix_nuit'] ?>"></td><td><input type="checkbox" class="form-check-input" name="actif" <?= $c['actif'] ? 'checked' : '' ?>></td><td><button class="btn btn-sm btn-outline-success"><i class="bi bi-check"></i></button></td></form></tr><?php endforeach; if (!$cats) echo '<tr><td class="text-muted">Créez d\'abord une catégorie.</td></tr>'; ?></table></div></div>
<div class="col-lg-7"><div class="hc-card"><h6 class="fw-bold">2. Chambres</h6>
<?php if ($cats): ?><form method="POST" class="row g-1 mb-3"><?= $h ?><input type="hidden" name="action" value="ch_add"><div class="col-3"><input class="form-control form-control-sm" name="numero" placeholder="N°" required></div><div class="col-5"><select name="categorie_id" class="form-select form-select-sm"><?= $opts(0) ?></select></div><div class="col-2"><input type="number" min="1" class="form-control form-control-sm" name="nb_lits" value="1" title="Lits"></div><div class="col-2"><button class="btn btn-sm btn-hc-primary w-100">+</button></div></form><?php endif; ?>
<table class="table table-sm align-middle"><thead><tr><th>N°</th><th>Catégorie</th><th>Lits</th><th>Occupés</th><th></th><th></th></tr></thead><?php foreach ($ch as $c): ?><tr><form method="POST"><?= $h ?><input type="hidden" name="action" value="ch_save"><input type="hidden" name="id" value="<?= $c['id'] ?>"><td style="width:90px"><input class="form-control form-control-sm" name="numero" value="<?= sanitize($c['numero']) ?>"></td><td><select name="categorie_id" class="form-select form-select-sm"><?= $opts($c['categorie_id']) ?></select></td><td style="width:70px"><input type="number" min="1" class="form-control form-control-sm" name="nb_lits" value="<?= $c['nb_lits'] ?>"></td><td><span class="badge bg-<?= $c['occ'] >= $c['nb_lits'] ? 'danger' : 'success' ?>"><?= $c['occ'] ?>/<?= $c['nb_lits'] ?></span></td><td><input type="checkbox" class="form-check-input" name="actif" <?= $c['actif'] ? 'checked' : '' ?>></td><td><button class="btn btn-sm btn-outline-success"><i class="bi bi-check"></i></button></td></form></tr><?php endforeach; if (!$ch) echo '<tr><td colspan="6" class="text-muted">Aucune chambre.</td></tr>'; ?></table></div></div></div>
<?php require_once INCLUDES_PATH . '/footer.php'; ?>
