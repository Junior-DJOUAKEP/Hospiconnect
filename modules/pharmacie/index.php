<?php
require_once __DIR__ . '/../../includes/config.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/functions.php';
requireAuth();requirePerm('pharmacie.gerer');
requireModule('pharmacie');
$user = currentUser(); $db = getDB(); $msg = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && verifyCsrfToken($_POST['csrf_token'] ?? '')) {
    $a = $_POST['action'] ?? '';
    if ($a === 'ajouter' && trim($_POST['nom'] ?? '') !== '') {
        $db->prepare('INSERT IGNORE INTO medicaments (nom,stock,seuil_alerte,prix) VALUES (?,?,?,?)')->execute([trim($_POST['nom']), max(0, (int)$_POST['stock']), max(0, (int)$_POST['seuil']), max(0, (int)$_POST['prix'])]);
        $msg = 'Médicament ajouté.';
    } elseif ($a === 'mouvement') {
        $id = (int)$_POST['id']; $q = (int)$_POST['quantite']; $sens = $_POST['sens'] === 'sortie' ? -1 : 1;
        if ($q > 0) {
            $cur = $db->prepare('SELECT stock FROM medicaments WHERE id=?'); $cur->execute([$id]); $cur = $cur->fetchColumn();
            if ($sens < 0 && $q > $cur) $msg = 'Stock insuffisant.';
            else {
                $db->prepare('UPDATE medicaments SET stock=stock+? WHERE id=?')->execute([$sens * $q, $id]);
                $db->prepare('INSERT INTO mouvements_stock (medicament_id,quantite,motif,user_id) VALUES (?,?,?,?)')->execute([$id, $sens * $q, trim($_POST['motif'] ?? '') ?: ($sens > 0 ? 'Entrée' : 'Dispensation'), $user['id']]);
                auditLog('MOUVEMENT_STOCK', $id, 'medicaments', ['q' => $sens * $q]);
                $msg = 'Mouvement enregistré.';
            }
        }
    }
}
$meds = $db->query('SELECT * FROM medicaments WHERE actif=1 ORDER BY (stock<=seuil_alerte) DESC, nom')->fetchAll();
$mvts = $db->query('SELECT m.*, d.nom, u.nom_complet FROM mouvements_stock m JOIN medicaments d ON d.id=m.medicament_id LEFT JOIN users u ON u.id=m.user_id ORDER BY m.cree_le DESC LIMIT 12')->fetchAll();
$nbBas = count(array_filter($meds, fn($m) => $m['stock'] <= $m['seuil_alerte']));
$csrf = generateCsrfToken();
$pageTitle = 'Pharmacie';
require_once INCLUDES_PATH . '/header.php';
?>
<h4 class="fw-bold mb-3" style="color:var(--hc-blue-dark)"><i class="bi bi-capsule me-2"></i>Pharmacie & stock</h4>
<?php if ($msg): ?><div class="alert alert-info py-2"><?= sanitize($msg) ?></div><?php endif; ?>
<?php if ($nbBas): ?><div class="alert alert-danger py-2"><i class="bi bi-exclamation-triangle-fill me-1"></i><strong><?= $nbBas ?></strong> médicament(s) sous le seuil d'alerte.</div><?php endif; ?>
<div class="row g-3"><div class="col-lg-8"><div class="hc-card"><div class="table-responsive"><table class="table table-hc table-hover mb-0 align-middle"><thead><tr><th>Médicament</th><th>Stock</th><th>Seuil</th><th>Prix</th><th>Mouvement</th></tr></thead><tbody>
<?php foreach ($meds as $m): $bas = $m['stock'] <= $m['seuil_alerte']; ?><tr class="<?= $bas ? 'table-danger' : '' ?>"><td class="fw-semibold"><?= sanitize($m['nom']) ?> <?= $bas ? '<span class="badge bg-danger">Rupture proche</span>' : '' ?></td><td class="fw-bold"><?= $m['stock'] ?></td><td><?= $m['seuil_alerte'] ?></td><td><?= money($m['prix']) ?></td>
<td><form method="POST" class="d-flex gap-1"><input type="hidden" name="csrf_token" value="<?= $csrf ?>"><input type="hidden" name="action" value="mouvement"><input type="hidden" name="id" value="<?= $m['id'] ?>">
<input type="number" min="1" name="quantite" class="form-control form-control-sm" style="width:80px" required><select name="sens" class="form-select form-select-sm" style="width:auto"><option value="sortie">Sortie</option><option value="entree">Entrée</option></select><button class="btn btn-sm btn-outline-primary">OK</button></form></td></tr>
<?php endforeach; ?></tbody></table></div></div></div>
<div class="col-lg-4"><div class="hc-card mb-3"><div class="hc-card-header"><div class="icon"><i class="bi bi-plus-circle"></i></div><h5>Nouveau médicament</h5></div>
<form method="POST"><input type="hidden" name="csrf_token" value="<?= $csrf ?>"><input type="hidden" name="action" value="ajouter"><input class="form-control form-control-sm mb-2" name="nom" placeholder="Nom (dosage)" required>
<div class="row g-2 mb-2"><div class="col-4"><input type="number" class="form-control form-control-sm" name="stock" placeholder="Stock" value="0"></div><div class="col-4"><input type="number" class="form-control form-control-sm" name="seuil" placeholder="Seuil" value="10"></div><div class="col-4"><input type="number" class="form-control form-control-sm" name="prix" placeholder="Prix" value="0"></div></div>
<button class="btn btn-hc-primary btn-sm w-100">Ajouter</button></form></div>
<div class="hc-card"><div class="hc-card-header"><div class="icon"><i class="bi bi-clock-history"></i></div><h5>Derniers mouvements</h5></div>
<?php foreach ($mvts as $v): ?><div class="small border-bottom py-1"><strong><?= sanitize($v['nom']) ?></strong> <span class="badge bg-<?= $v['quantite'] > 0 ? 'success' : 'secondary' ?>"><?= ($v['quantite'] > 0 ? '+' : '') . $v['quantite'] ?></span><div class="text-muted"><?= date('d/m H:i', strtotime($v['cree_le'])) ?> · <?= sanitize($v['nom_complet'] ?? '') ?></div></div><?php endforeach; ?></div></div></div>
<?php require_once INCLUDES_PATH . '/footer.php'; ?>
