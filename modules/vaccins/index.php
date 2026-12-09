<?php
require_once __DIR__ . '/../../includes/config.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/functions.php';
requireAuth(); requireModule('vaccins'); requirePerm('vaccins.voir');
$db = getDB(); $user = currentUser(); $msg = $err = '';
$pid = (int)($_GET['patient_id'] ?? $_POST['patient_id'] ?? 0); $q = trim($_GET['q'] ?? '');
$vacs = $db->query('SELECT * FROM vaccins_catalogue WHERE actif=1 ORDER BY nom')->fetchAll();
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $pid && can('vaccins.administrer') && verifyCsrfToken($_POST['csrf_token'] ?? '')) {
    $s = $db->prepare('SELECT * FROM vaccins_catalogue WHERE id=?'); $s->execute([(int)$_POST['vaccin_id']]); $v = $s->fetch();
    $date = $_POST['date_vaccin'] ?: date('Y-m-d');
    if ($v) {
        $n = $db->prepare('SELECT COALESCE(MAX(dose_num),0)+1 FROM vaccinations WHERE patient_id=? AND vaccin_id=?'); $n->execute([$pid, $v['id']]); $dose = (int)$n->fetchColumn();
        $next = ($dose < $v['nb_doses'] && $v['intervalle_jours'] > 0) ? date('Y-m-d', strtotime("$date +{$v['intervalle_jours']} days")) : null;
        $fid = null; if (moduleActif('facturation') && !empty($_POST['facturer']) && $v['prix'] > 0) $fid = creerFacture($pid, [[$v['nom'] . ' (dose ' . $dose . ')', 1, (int)$v['prix']]]);
        $db->prepare('INSERT INTO vaccinations (patient_id,vaccin_id,dose_num,date_vaccin,lot,injecteur_id,prochaine_dose,facture_id) VALUES (?,?,?,?,?,?,?,?)')->execute([$pid, $v['id'], $dose, $date, trim($_POST['lot'] ?? '') ?: null, $user['id'], $next, $fid]);
        $db->prepare('UPDATE vaccinations SET prochaine_dose=NULL WHERE patient_id=? AND vaccin_id=? AND dose_num<?')->execute([$pid, $v['id'], $dose]);
        auditLog('VACCINATION', (int)$db->lastInsertId(), 'vaccinations', ['vaccin' => $v['nom'], 'dose' => $dose]);
        $msg = "Dose $dose de « {$v['nom']} » enregistrée" . ($next ? ' — prochaine dose le ' . date('d/m/Y', strtotime($next)) : '') . ($fid ? '. Facture créée (à régler à la caisse).' : '.');
    }
}
$p = null; $carnet = [];
if ($pid) { $s = $db->prepare('SELECT * FROM patients WHERE id=?'); $s->execute([$pid]); $p = $s->fetch();
  $s = $db->prepare('SELECT vc.*, v.nom, v.nb_doses, u.nom_complet FROM vaccinations vc JOIN vaccins_catalogue v ON v.id=vc.vaccin_id LEFT JOIN users u ON u.id=vc.injecteur_id WHERE vc.patient_id=? ORDER BY vc.date_vaccin DESC, vc.id DESC'); $s->execute([$pid]); $carnet = $s->fetchAll(); }
$res = []; if ($q !== '') { $s = $db->prepare('SELECT id,nom,prenom,ipp FROM patients WHERE nom LIKE ? OR prenom LIKE ? OR ipp LIKE ? ORDER BY nom LIMIT 10'); $s->execute(["%$q%", "%$q%", "%$q%"]); $res = $s->fetchAll(); }
$rappels = $db->query("SELECT vc.*, p.nom, p.prenom, p.telephone, v.nom vnom FROM vaccinations vc JOIN patients p ON p.id=vc.patient_id JOIN vaccins_catalogue v ON v.id=vc.vaccin_id WHERE vc.prochaine_dose IS NOT NULL AND vc.prochaine_dose <= DATE_ADD(CURDATE(), INTERVAL 30 DAY) ORDER BY vc.prochaine_dose LIMIT 50")->fetchAll();
$csrf = generateCsrfToken(); $pageTitle = 'Vaccins'; require_once INCLUDES_PATH . '/header.php';
?>
<div class="d-flex align-items-center gap-2 mb-3 flex-wrap"><h4 class="mb-0 fw-bold" style="color:var(--hc-blue-dark)"><i class="bi bi-shield-plus me-2"></i>Vaccination</h4>
<form class="ms-auto d-flex gap-1"><input class="form-control form-control-sm" name="q" value="<?= sanitize($q) ?>" placeholder="Rechercher un patient…"><button class="btn btn-sm btn-hc-primary"><i class="bi bi-search"></i></button></form></div>
<?php if ($msg): ?><div class="alert alert-success py-2"><?= sanitize($msg) ?></div><?php endif; ?>
<?php if ($res): ?><div class="hc-card mb-3"><?php foreach ($res as $r): ?><div class="d-flex justify-content-between border-bottom py-1"><span><?= sanitize($r['nom'] . ' ' . $r['prenom']) ?> <small class="text-muted"><?= sanitize($r['ipp']) ?></small></span><a class="btn btn-sm btn-hc-primary" href="?patient_id=<?= $r['id'] ?>">Carnet</a></div><?php endforeach; ?></div><?php endif; ?>
<div class="row g-3"><?php if ($p): ?><div class="col-lg-7"><div class="hc-card"><div class="d-flex justify-content-between"><h5 class="fw-bold"><?= sanitize($p['nom'] . ' ' . $p['prenom']) ?> <small class="text-muted"><?= ageFromDob($p['date_naissance']) ?></small></h5><?php if (can('documents.imprimer')): ?><a class="btn btn-sm btn-outline-secondary" target="_blank" href="<?= APP_URL ?>/modules/documents/print.php?type=carnet_vaccins&id=<?= $pid ?>"><i class="bi bi-printer me-1"></i>Imprimer le carnet</a><?php endif; ?></div>
<table class="table table-sm"><thead><tr><th>Date</th><th>Vaccin</th><th>Dose</th><th>Lot</th><th>Prochaine</th></tr></thead><?php foreach ($carnet as $c): ?><tr><td><?= date('d/m/Y', strtotime($c['date_vaccin'])) ?></td><td><?= sanitize($c['nom']) ?></td><td><?= $c['dose_num'] ?>/<?= $c['nb_doses'] ?></td><td><?= sanitize($c['lot'] ?? '') ?></td><td><?= $c['prochaine_dose'] ? date('d/m/Y', strtotime($c['prochaine_dose'])) : '—' ?></td></tr><?php endforeach; if (!$carnet) echo '<tr><td colspan="5" class="text-muted">Aucune vaccination enregistrée.</td></tr>'; ?></table>
<?php if (can('vaccins.administrer')): ?><hr><h6 class="fw-bold">Enregistrer une vaccination</h6><?php if (!$vacs): ?><div class="alert alert-warning py-1 small">Aucun vaccin au catalogue (Gestion → Examens &amp; vaccins).</div><?php else: ?><form method="POST" class="row g-2"><input type="hidden" name="csrf_token" value="<?= $csrf ?>"><input type="hidden" name="patient_id" value="<?= $pid ?>">
<div class="col-md-5"><select class="form-select form-select-sm" name="vaccin_id" required><?php foreach ($vacs as $v): ?><option value="<?= $v['id'] ?>"><?= sanitize($v['nom']) ?> (<?= money($v['prix']) ?>)</option><?php endforeach; ?></select></div><div class="col-md-3"><input type="date" class="form-control form-control-sm" name="date_vaccin" value="<?= date('Y-m-d') ?>"></div><div class="col-md-4"><input class="form-control form-control-sm" name="lot" placeholder="N° de lot"></div>
<?php if (moduleActif('facturation')): ?><div class="col-12"><label class="small"><input type="checkbox" name="facturer" value="1" checked> Créer la facture (à encaisser à la caisse)</label></div><?php endif; ?><div class="col-12"><button class="btn btn-hc-primary btn-sm">Enregistrer la dose</button></div></form><?php endif; endif; ?></div></div><?php endif; ?>
<div class="col-lg-<?= $p ? 5 : 12 ?>"><div class="hc-card"><h6 class="fw-bold"><i class="bi bi-bell me-1"></i>Rappels à venir (30 jours) <span class="badge bg-warning text-dark"><?= count($rappels) ?></span></h6>
<?php foreach ($rappels as $r): $late = $r['prochaine_dose'] < date('Y-m-d'); ?><div class="d-flex justify-content-between border-bottom py-1 small"><span><a href="?patient_id=<?= $r['patient_id'] ?>"><?= sanitize($r['nom'] . ' ' . $r['prenom']) ?></a> — <?= sanitize($r['vnom']) ?> (dose <?= $r['dose_num'] + 1 ?>)</span><span class="badge bg-<?= $late ? 'danger' : 'warning text-dark' ?>"><?= date('d/m/Y', strtotime($r['prochaine_dose'])) ?></span></div><?php endforeach; if (!$rappels) echo '<p class="text-muted small mb-0">Aucun rappel.</p>'; ?></div></div></div>
<?php require_once INCLUDES_PATH . '/footer.php'; ?>
