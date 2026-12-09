<?php
require_once __DIR__ . '/../../includes/config.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/functions.php';
requireAuth(); requireModule('examens'); requirePerm('examens.voir');
$db = getDB(); $user = currentUser(); $msg = $err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && verifyCsrfToken($_POST['csrf_token'] ?? '')) {
    $a = $_POST['action'] ?? ''; $id = (int)($_POST['id'] ?? 0);
    $s = $db->prepare('SELECT * FROM examens_prescrits WHERE id=?'); $s->execute([$id]); $e = $s->fetch();
    if ($e) {
        if ($a === 'preleve' && can('examens.preleve') && $e['statut'] === 'paye') { $db->prepare("UPDATE examens_prescrits SET statut='preleve' WHERE id=?")->execute([$id]); $msg = 'Prélèvement / réalisation enregistré.'; }
        elseif ($a === 'resultat' && can('examens.resultat') && in_array($e['statut'], ['preleve', 'resultat'], true) && trim($_POST['resultat']) !== '') { $db->prepare("UPDATE examens_prescrits SET statut='resultat', resultat=?, saisi_par=? WHERE id=?")->execute([trim($_POST['resultat']), $user['id'], $id]); $msg = 'Résultat saisi, en attente de validation médicale.'; }
        elseif ($a === 'valider' && can('examens.valider') && $e['statut'] === 'resultat') { $db->prepare("UPDATE examens_prescrits SET statut='valide', valide_par=? WHERE id=?")->execute([$user['id'], $id]); $msg = 'Résultat validé.';
            if (moduleActif('sms')) { $pt = $db->prepare('SELECT * FROM patients WHERE id=?'); $pt->execute([$e['patient_id']]); $pt = $pt->fetch(); if ($pt && $pt['telephone']) sendSms($pt['telephone'], APP_ETABLISSEMENT . ' : vos résultats d\'examen (' . $e['libelle'] . ') sont disponibles.', (int)$pt['id'], 0, 'resultat'); } }
        elseif ($a === 'annuler' && can('examens.prescrire') && $e['statut'] === 'prescrit') { $db->prepare("UPDATE examens_prescrits SET statut='annule' WHERE id=?")->execute([$id]); $msg = 'Prescription annulée.'; }
        auditLog('EXAMEN_' . strtoupper($a), $id, 'examens_prescrits');
    }
}
$f = $_GET['s'] ?? 'actifs'; $q = trim($_GET['q'] ?? '');
$where = $f === 'actifs' ? "e.statut IN ('prescrit','paye','preleve','resultat')" : ($f === 'valide' ? "e.statut='valide'" : '1=1'); $par = [];
if ($q !== '') { $where .= ' AND (p.nom LIKE ? OR p.prenom LIKE ? OR p.ipp LIKE ? OR e.libelle LIKE ?)'; $par = array_fill(0, 4, "%$q%"); }
$st = $db->prepare("SELECT e.*, p.nom, p.prenom, p.ipp, u.nom_complet presc FROM examens_prescrits e JOIN patients p ON p.id=e.patient_id LEFT JOIN users u ON u.id=e.prescripteur_id WHERE $where ORDER BY FIELD(e.statut,'resultat','preleve','paye','prescrit','valide','annule'), e.cree_le DESC LIMIT 200"); $st->execute($par); $rows = $st->fetchAll();
$cnt = $db->query("SELECT statut, COUNT(*) n FROM examens_prescrits GROUP BY statut")->fetchAll(PDO::FETCH_KEY_PAIR);
$lb = ['prescrit' => ['À payer à la caisse', 'danger'], 'paye' => ['Payé — à prélever', 'primary'], 'preleve' => ['Prélevé — résultat attendu', 'info'], 'resultat' => ['Résultat à valider', 'warning'], 'valide' => ['Validé', 'success'], 'annule' => ['Annulé', 'secondary']];
$csrf = generateCsrfToken(); $pageTitle = 'Examens'; require_once INCLUDES_PATH . '/header.php';
?>
<div class="d-flex align-items-center gap-2 mb-3 flex-wrap"><h4 class="mb-0 fw-bold" style="color:var(--hc-blue-dark)"><i class="bi bi-eyedropper me-2"></i>Examens</h4>
<?php foreach (['actifs' => 'En cours', 'valide' => 'Validés', 'tous' => 'Tous'] as $k => $l): ?><a class="btn btn-sm btn-<?= $f === $k ? 'primary' : 'outline-primary' ?>" href="?s=<?= $k ?>"><?= $l ?></a><?php endforeach; ?>
<form class="ms-auto d-flex gap-1"><input type="hidden" name="s" value="<?= sanitize($f) ?>"><input class="form-control form-control-sm" name="q" value="<?= sanitize($q) ?>" placeholder="Patient, examen…"><button class="btn btn-sm btn-hc-primary"><i class="bi bi-search"></i></button></form></div>
<?php if ($msg): ?><div class="alert alert-success py-2"><?= sanitize($msg) ?></div><?php endif; ?>
<div class="hc-card"><div class="table-responsive"><table class="table table-hc table-sm align-middle mb-0"><thead><tr><th>Patient</th><th>Examen</th><th>Prescrit</th><th>Statut</th><th>Action</th></tr></thead><tbody>
<?php foreach ($rows as $e): [$l, $c] = $lb[$e['statut']]; ?><tr><td><strong><?= sanitize($e['nom'] . ' ' . $e['prenom']) ?></strong><br><small class="text-muted"><?= sanitize($e['ipp']) ?></small></td><td><?= sanitize($e['libelle']) ?><?= $e['resultat'] ? '<br><small class="text-muted">' . sanitize($e['resultat']) . '</small>' : '' ?></td><td><small><?= date('d/m/Y H:i', strtotime($e['cree_le'])) ?><br><?= sanitize($e['presc'] ?? '') ?></small></td><td><span class="badge bg-<?= $c ?>"><?= $l ?></span></td>
<td><?php if ($e['statut'] === 'prescrit'): ?><?php if ($e['facture_id']): ?><a class="btn btn-sm btn-outline-danger" href="<?= APP_URL ?>/modules/caisse/facture.php?id=<?= $e['facture_id'] ?>">Facture</a><?php endif; ?>
<?php elseif ($e['statut'] === 'paye' && can('examens.preleve')): ?><form method="POST"><input type="hidden" name="csrf_token" value="<?= $csrf ?>"><input type="hidden" name="action" value="preleve"><input type="hidden" name="id" value="<?= $e['id'] ?>"><button class="btn btn-sm btn-primary">Prélevé</button></form>
<?php elseif (in_array($e['statut'], ['preleve', 'resultat'], true) && can('examens.resultat')): ?><form method="POST" class="d-flex gap-1"><input type="hidden" name="csrf_token" value="<?= $csrf ?>"><input type="hidden" name="action" value="resultat"><input type="hidden" name="id" value="<?= $e['id'] ?>"><input class="form-control form-control-sm" name="resultat" value="<?= sanitize($e['resultat'] ?? '') ?>" placeholder="Résultat" required><button class="btn btn-sm btn-info">OK</button></form>
<?php endif; if ($e['statut'] === 'resultat' && can('examens.valider')): ?><form method="POST" class="mt-1"><input type="hidden" name="csrf_token" value="<?= $csrf ?>"><input type="hidden" name="action" value="valider"><input type="hidden" name="id" value="<?= $e['id'] ?>"><button class="btn btn-sm btn-success">Valider</button></form><?php endif;
if ($e['statut'] === 'valide' && can('documents.imprimer')): ?><a class="btn btn-sm btn-outline-secondary" target="_blank" href="<?= APP_URL ?>/modules/documents/print.php?type=resultats&id=<?= $e['id'] ?>"><i class="bi bi-printer"></i></a><?php endif;
if ($e['statut'] === 'prescrit' && can('examens.prescrire')): ?><form method="POST" class="d-inline"><input type="hidden" name="csrf_token" value="<?= $csrf ?>"><input type="hidden" name="action" value="annuler"><input type="hidden" name="id" value="<?= $e['id'] ?>"><button class="btn btn-sm btn-outline-secondary" onclick="return confirm('Annuler ?')">×</button></form><?php endif; ?></td></tr>
<?php endforeach; if (!$rows) echo '<tr><td colspan="5" class="text-center text-muted py-4">Aucun examen.</td></tr>'; ?></tbody></table></div></div>
<?php require_once INCLUDES_PATH . '/footer.php'; ?>
