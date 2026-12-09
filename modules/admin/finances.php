<?php
require_once __DIR__ . '/../../includes/config.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/functions.php';
requireAuth();requirePerm('finances.voir');
requireModule('facturation');
$db = getDB();
$du = preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['du'] ?? '') ? $_GET['du'] : date('Y-m-01');
$au = preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['au'] ?? '') ? $_GET['au'] : date('Y-m-d');

$q = function (string $sql) use ($db, $du, $au) { $s = $db->prepare($sql); $s->execute([$du, $au]); return $s->fetchAll(); };
$parJour = $q("SELECT DATE(cree_le) j, SUM(montant) m FROM paiements WHERE DATE(cree_le) BETWEEN ? AND ? GROUP BY j ORDER BY j");
$parMode = $q("SELECT mode, SUM(montant) m, COUNT(*) n FROM paiements WHERE DATE(cree_le) BETWEEN ? AND ? GROUP BY mode ORDER BY m DESC");
$parService = $q("SELECT COALESCE(s.nom_service,'Divers') nom, SUM(f.total) facture, SUM(f.montant_paye) paye FROM factures f LEFT JOIN services s ON s.id=f.service_id WHERE DATE(f.cree_le) BETWEEN ? AND ? AND f.statut<>'annulee' GROUP BY nom ORDER BY paye DESC");
$parMedecin = $q("SELECT COALESCE(u.nom_complet,'—') nom, COUNT(*) n, SUM(f.total) facture, SUM(f.montant_paye) paye FROM factures f LEFT JOIN users u ON u.id=f.medecin_id WHERE DATE(f.cree_le) BETWEEN ? AND ? AND f.statut<>'annulee' GROUP BY nom ORDER BY paye DESC");
$tot = array_sum(array_column($parJour, 'm'));
$reste = (int)$db->query("SELECT COALESCE(SUM(total-montant_paye),0) FROM factures WHERE statut IN ('impayee','partielle')")->fetchColumn();
$modeLbl = ['especes'=>'Espèces','orange_money'=>'Orange Money','mtn_momo'=>'MTN MoMo','carte'=>'Carte','autre'=>'Autre'];

if (isset($_GET['csv'])) {
    header('Content-Type: text/csv; charset=UTF-8'); header('Content-Disposition: attachment; filename="finances_' . $du . '_' . $au . '.csv"');
    echo "\xEF\xBB\xBF"; $o = fopen('php://output', 'w');
    fputcsv($o, ['Jour', 'Encaissé'], ';'); foreach ($parJour as $r) fputcsv($o, [$r['j'], $r['m']], ';');
    fputcsv($o, [], ';'); fputcsv($o, ['Service', 'Facturé', 'Encaissé'], ';'); foreach ($parService as $r) fputcsv($o, [$r['nom'], $r['facture'], $r['paye']], ';');
    fputcsv($o, [], ';'); fputcsv($o, ['Médecin', 'Factures', 'Facturé', 'Encaissé'], ';'); foreach ($parMedecin as $r) fputcsv($o, [$r['nom'], $r['n'], $r['facture'], $r['paye']], ';');
    exit;
}
$pageTitle = 'Finances';
require_once INCLUDES_PATH . '/header.php';
?>
<div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
  <h4 class="mb-0 fw-bold" style="color:var(--hc-blue-dark)"><i class="bi bi-graph-up-arrow me-2"></i>Rapport financier</h4>
  <form class="d-flex gap-2 align-items-center" method="GET"><input type="date" class="form-control form-control-sm" name="du" value="<?= $du ?>"><span>→</span><input type="date" class="form-control form-control-sm" name="au" value="<?= $au ?>">
  <button class="btn btn-sm btn-primary">Filtrer</button><a class="btn btn-sm btn-outline-success" href="?du=<?= $du ?>&au=<?= $au ?>&csv=1"><i class="bi bi-download"></i> CSV</a></form>
</div>
<div class="row g-3 mb-3">
  <div class="col-md-4"><div class="hc-stat"><div class="stat-icon" style="background:#d1fae5;color:#065f46"><i class="bi bi-cash-stack"></i></div><div><div class="stat-val text-success"><?= money($tot) ?></div><div class="stat-lbl">Encaissé sur la période</div></div></div></div>
  <div class="col-md-4"><div class="hc-stat"><div class="stat-icon" style="background:#fee2e2;color:#991b1b"><i class="bi bi-hourglass-split"></i></div><div><div class="stat-val text-danger"><?= money($reste) ?></div><div class="stat-lbl">Impayés en cours</div></div></div></div>
  <div class="col-md-4"><div class="hc-stat"><div class="stat-icon" style="background:#dbeafe;color:#1A3A5C"><i class="bi bi-calendar3"></i></div><div><div class="stat-val text-primary"><?= count($parJour) ? money($tot / count($parJour)) : '—' ?></div><div class="stat-lbl">Moyenne / jour d'activité</div></div></div></div>
</div>
<div class="row g-3">
  <div class="col-lg-7"><div class="hc-card"><div class="hc-card-header"><div class="icon"><i class="bi bi-bar-chart"></i></div><h5>Recettes par jour</h5></div><canvas id="ch" height="110"></canvas></div></div>
  <div class="col-lg-5"><div class="hc-card h-100"><div class="hc-card-header"><div class="icon"><i class="bi bi-phone"></i></div><h5>Par mode de paiement</h5></div>
    <?php foreach ($parMode as $r): ?><div class="d-flex justify-content-between border-bottom py-2"><span><?= $modeLbl[$r['mode']] ?> <small class="text-muted">(<?= $r['n'] ?>)</small></span><strong><?= money($r['m']) ?></strong></div><?php endforeach; if (!$parMode): ?><p class="text-muted">Aucun paiement.</p><?php endif; ?></div></div>
  <div class="col-lg-6"><div class="hc-card"><div class="hc-card-header"><div class="icon"><i class="bi bi-hospital"></i></div><h5>Par service</h5></div><table class="table table-hc table-sm mb-0"><thead><tr><th>Service</th><th class="text-end">Facturé</th><th class="text-end">Encaissé</th></tr></thead><tbody>
    <?php foreach ($parService as $r): ?><tr><td><?= sanitize($r['nom']) ?></td><td class="text-end"><?= money($r['facture']) ?></td><td class="text-end fw-bold"><?= money($r['paye']) ?></td></tr><?php endforeach; ?></tbody></table></div></div>
  <div class="col-lg-6"><div class="hc-card"><div class="hc-card-header"><div class="icon"><i class="bi bi-person-badge"></i></div><h5>Par médecin</h5></div><table class="table table-hc table-sm mb-0"><thead><tr><th>Médecin</th><th class="text-end">Fact.</th><th class="text-end">Facturé</th><th class="text-end">Encaissé</th></tr></thead><tbody>
    <?php foreach ($parMedecin as $r): ?><tr><td><?= sanitize($r['nom']) ?></td><td class="text-end"><?= $r['n'] ?></td><td class="text-end"><?= money($r['facture']) ?></td><td class="text-end fw-bold"><?= money($r['paye']) ?></td></tr><?php endforeach; ?></tbody></table></div></div>
</div>
<script src="<?= APP_URL ?>/assets/vendor/chart.umd.js"></script>
<script>new Chart(document.getElementById('ch'),{type:'bar',data:{labels:<?= json_encode(array_map(fn($r) => date('d/m', strtotime($r['j'])), $parJour)) ?>,datasets:[{label:'Encaissé',data:<?= json_encode(array_map(fn($r) => (int)$r['m'], $parJour)) ?>,backgroundColor:'#2d6a9f'}]},options:{plugins:{legend:{display:false}}}});</script>
<?php require_once INCLUDES_PATH . '/footer.php'; ?>
