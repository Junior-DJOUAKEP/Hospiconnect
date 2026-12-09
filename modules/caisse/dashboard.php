<?php
require_once __DIR__ . '/../../includes/config.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/functions.php';
requireAuth();requirePerm('caisse.gerer');
requireModule('facturation');
$user = currentUser(); $db = getDB();

// Facture manuelle (patient + actes cochés)
$err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && verifyCsrfToken($_POST['csrf_token'] ?? '') && ($_POST['action'] ?? '') === 'nouvelle') {
    $pid = (int)($_POST['patient_id'] ?? 0);
    $lignes = [];
    foreach ($db->query('SELECT * FROM tarifs WHERE actif=1') as $tr) {
        $q = (int)($_POST['qte'][$tr['id']] ?? 0);
        if ($q > 0) $lignes[] = [$tr['libelle'], $q, $tr['prix']];
    }
    if (!$pid || !$lignes) $err = 'Choisissez un patient et au moins un acte.';
    else redirect(APP_URL . '/modules/caisse/facture.php?id=' . creerFacture($pid, $lignes));
}

$kpi = $db->query("SELECT
   (SELECT COALESCE(SUM(montant),0) FROM paiements WHERE DATE(cree_le)=CURDATE()) encaisse_jour,
   (SELECT COUNT(*) FROM factures WHERE statut IN ('impayee','partielle')) nb_impayees,
   (SELECT COALESCE(SUM(total-montant_paye),0) FROM factures WHERE statut IN ('impayee','partielle')) reste")->fetch();
$modes = $db->query("SELECT mode, SUM(montant) m FROM paiements WHERE DATE(cree_le)=CURDATE() GROUP BY mode")->fetchAll(PDO::FETCH_KEY_PAIR);
$factures = $db->query("SELECT f.*, p.nom, p.prenom FROM factures f JOIN patients p ON p.id=f.patient_id WHERE f.statut IN ('impayee','partielle') ORDER BY f.cree_le ASC LIMIT 50")->fetchAll();
$tarifs = $db->query('SELECT * FROM tarifs WHERE actif=1 ORDER BY libelle')->fetchAll();
$patients = $db->query("SELECT id, nom, prenom, ipp FROM patients ORDER BY nom, prenom LIMIT 500")->fetchAll();
$csrf = generateCsrfToken();
$pageTitle = 'Caisse';
require_once INCLUDES_PATH . '/header.php';
$modeLbl = ['especes'=>'Espèces','orange_money'=>'Orange Money','mtn_momo'=>'MTN MoMo','carte'=>'Carte','autre'=>'Autre'];
?>
<div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
  <div><h4 class="mb-0 fw-bold" style="color:var(--hc-blue-dark)"><i class="bi bi-cash-coin me-2"></i>Caisse</h4><small class="text-muted"><?= dateFr() ?></small></div>
  <button class="btn btn-hc-primary" data-bs-toggle="collapse" data-bs-target="#nouv"><i class="bi bi-plus-circle me-1"></i>Nouvelle facture</button>
</div>
<?php if ($err): ?><div class="alert alert-danger"><?= sanitize($err) ?></div><?php endif; ?>
<div class="row g-3 mb-4">
  <div class="col-6 col-xl-3"><div class="hc-stat"><div class="stat-icon" style="background:#d1fae5;color:#065f46"><i class="bi bi-cash-stack"></i></div><div><div class="stat-val text-success"><?= money($kpi['encaisse_jour']) ?></div><div class="stat-lbl">Encaissé aujourd'hui</div></div></div></div>
  <div class="col-6 col-xl-3"><div class="hc-stat"><div class="stat-icon" style="background:#fee2e2;color:#991b1b"><i class="bi bi-receipt"></i></div><div><div class="stat-val text-danger"><?= (int)$kpi['nb_impayees'] ?></div><div class="stat-lbl">Factures à encaisser</div></div></div></div>
  <div class="col-6 col-xl-3"><div class="hc-stat"><div class="stat-icon" style="background:#fef9c3;color:#854d0e"><i class="bi bi-hourglass-split"></i></div><div><div class="stat-val text-warning"><?= money($kpi['reste']) ?></div><div class="stat-lbl">Reste à percevoir</div></div></div></div>
  <div class="col-6 col-xl-3"><div class="hc-stat"><div class="stat-icon" style="background:#dbeafe;color:#1A3A5C"><i class="bi bi-phone"></i></div><div><div class="stat-val text-primary"><?= money(($modes['orange_money'] ?? 0) + ($modes['mtn_momo'] ?? 0)) ?></div><div class="stat-lbl">Dont Mobile Money</div></div></div></div>
</div>

<div class="collapse mb-4" id="nouv"><form method="POST" class="hc-card"><input type="hidden" name="csrf_token" value="<?= $csrf ?>"><input type="hidden" name="action" value="nouvelle">
  <div class="row g-3"><div class="col-md-6"><label class="form-label">Patient</label><select class="form-select" name="patient_id" required><option value="">— Choisir —</option>
    <?php foreach ($patients as $p): ?><option value="<?= $p['id'] ?>"><?= sanitize($p['nom'] . ' ' . $p['prenom'] . ' (' . $p['ipp'] . ')') ?></option><?php endforeach; ?></select></div>
  <div class="col-12"><div class="row g-2"><?php foreach ($tarifs as $tr): ?><div class="col-md-4"><div class="input-group input-group-sm"><span class="input-group-text flex-grow-1 text-start"><?= sanitize($tr['libelle']) ?> · <?= money($tr['prix']) ?></span><input type="number" min="0" value="0" class="form-control" style="max-width:70px" name="qte[<?= $tr['id'] ?>]"></div></div><?php endforeach; ?></div></div>
  <div class="col-12"><button class="btn btn-success">Créer la facture</button></div></div></form></div>

<div class="hc-card"><div class="hc-card-header"><div class="icon"><i class="bi bi-receipt"></i></div><h5>Factures à encaisser</h5></div>
<div class="table-responsive"><table class="table table-hc table-hover mb-0"><thead><tr><th>N°</th><th>Patient</th><th>Date</th><th>Total</th><th>Payé</th><th>Reste</th><th>Statut</th><th></th></tr></thead><tbody>
<?php foreach ($factures as $f): ?><tr><td><?= sanitize($f['numero']) ?></td><td><?= sanitize($f['nom'] . ' ' . $f['prenom']) ?></td><td><?= date('d/m H:i', strtotime($f['cree_le'])) ?></td>
<td><?= money($f['total']) ?></td><td><?= money($f['montant_paye']) ?></td><td class="fw-bold"><?= money($f['total'] - $f['montant_paye']) ?></td><td><?= statutFactureBadge($f['statut']) ?></td>
<td><a class="btn btn-sm btn-success" href="<?= APP_URL ?>/modules/caisse/facture.php?id=<?= $f['id'] ?>"><i class="bi bi-cash"></i> Encaisser</a></td></tr>
<?php endforeach; if (!$factures): ?><tr><td colspan="8" class="text-center text-muted py-4">Tout est encaissé 🎉</td></tr><?php endif; ?></tbody></table></div></div>
<?php require_once INCLUDES_PATH . '/footer.php'; ?>
