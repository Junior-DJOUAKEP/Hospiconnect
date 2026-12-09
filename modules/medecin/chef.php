<?php
require_once __DIR__ . '/../../includes/config.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/functions.php';
requireAuth(['medecin_chef']);
$db = getDB(); $user = currentUser();
$n = fn($sql, $p = []) => (function () use ($db, $sql, $p) { $s = $db->prepare($sql); $s->execute($p); return (int)$s->fetchColumn(); })();
$kp = [
 ['Patients en attente', $n("SELECT COUNT(*) FROM tickets WHERE statut_ticket='en_attente' AND DATE(cree_le)=CURDATE()"), 'people', 'warning'],
 ['Consultations du jour', $n('SELECT COUNT(*) FROM consultations WHERE DATE(cree_le)=CURDATE()'), 'journal-medical', 'primary'],
 ['Hospitalisés', $n("SELECT COUNT(*) FROM hospitalisations WHERE statut IN ('en_cours','sortie_proposee')"), 'hospital', 'danger'],
 ['Sorties à valider', $n("SELECT COUNT(*) FROM hospitalisations WHERE statut='sortie_proposee'"), 'box-arrow-right', 'info'],
 ['Résultats à valider', $n("SELECT COUNT(*) FROM examens_prescrits WHERE statut='resultat'"), 'clipboard2-check', 'success'],
];
$meds = $db->query("SELECT u.id, u.nom_complet, s.nom_service, u.actif,
  (SELECT COUNT(*) FROM consultations c WHERE c.medecin_id=u.id AND DATE(c.cree_le)=CURDATE()) auj,
  (SELECT COUNT(*) FROM consultations c WHERE c.medecin_id=u.id AND c.cree_le>=DATE_SUB(CURDATE(), INTERVAL 30 DAY)) mois,
  (SELECT COUNT(*) FROM hospitalisations h WHERE h.medecin_id=u.id AND h.statut IN ('en_cours','sortie_proposee')) hosp,
  (SELECT MAX(derniere_connexion) FROM users x WHERE x.id=u.id) conn
  FROM users u LEFT JOIN services s ON s.id=u.service_id WHERE u.role IN ('medecin','medecin_chef') ORDER BY u.nom_complet")->fetchAll();
$inf = $db->query("SELECT u.nom_complet, u.actif, u.derniere_connexion, (SELECT COUNT(*) FROM constantes c WHERE c.saisi_par=u.id AND DATE(c.cree_le)=CURDATE()) cst FROM users u WHERE u.role='infirmier' ORDER BY u.nom_complet")->fetchAll();
$sorties = $db->query("SELECT h.id, p.nom, p.prenom, h.type_sortie FROM hospitalisations h JOIN patients p ON p.id=h.patient_id WHERE h.statut='sortie_proposee'")->fetchAll();
$pageTitle = 'Supervision médicale'; require_once INCLUDES_PATH . '/header.php';
?>
<div class="d-flex align-items-center gap-2 mb-3 flex-wrap"><h4 class="mb-0 fw-bold" style="color:var(--hc-blue-dark)"><i class="bi bi-clipboard2-data me-2"></i>Supervision médicale</h4><small class="text-muted">Dr <?= sanitize($user['nom_complet'] ?: $user['login']) ?></small>
<div class="ms-auto d-flex gap-1"><a class="btn btn-sm btn-outline-primary" href="<?= APP_URL ?>/modules/admin/users.php"><i class="bi bi-people me-1"></i>Équipe &amp; mots de passe</a><a class="btn btn-sm btn-outline-primary" href="<?= APP_URL ?>/modules/admin/permissions.php"><i class="bi bi-ui-checks me-1"></i>Permissions</a><a class="btn btn-sm btn-hc-primary" href="<?= APP_URL ?>/modules/medecin/dashboard.php"><i class="bi bi-heart-pulse me-1"></i>File d'attente</a></div></div>
<div class="row g-2 mb-3"><?php foreach ($kp as [$l, $v, $ic, $c]): ?><div class="col-6 col-md"><div class="hc-card py-2 text-center"><i class="bi bi-<?= $ic ?> text-<?= $c ?> fs-4"></i><div class="fs-3 fw-bold"><?= $v ?></div><small class="text-muted"><?= $l ?></small></div></div><?php endforeach; ?></div>
<?php if ($sorties): ?><div class="alert alert-info py-2"><strong>Sorties proposées en attente de validation :</strong> <?php foreach ($sorties as $s): ?><a class="badge bg-info text-decoration-none" href="<?= APP_URL ?>/modules/hospit/sejour.php?id=<?= $s['id'] ?>"><?= sanitize($s['nom'] . ' ' . $s['prenom']) ?></a> <?php endforeach; ?></div><?php endif; ?>
<div class="row g-3"><div class="col-lg-7"><div class="hc-card"><h6 class="fw-bold">Médecins</h6><div class="table-responsive"><table class="table table-hc table-sm align-middle mb-0"><thead><tr><th>Médecin</th><th>Service</th><th class="text-center">Aujourd'hui</th><th class="text-center">30 jours</th><th class="text-center">Hospitalisés</th></tr></thead><tbody>
<?php foreach ($meds as $m): ?><tr class="<?= $m['actif'] ? '' : 'opacity-50' ?>"><td><?= sanitize($m['nom_complet']) ?></td><td><small><?= sanitize($m['nom_service'] ?? '—') ?></small></td><td class="text-center"><span class="badge bg-primary"><?= $m['auj'] ?></span></td><td class="text-center"><?= $m['mois'] ?></td><td class="text-center"><?= $m['hosp'] ?></td></tr><?php endforeach; if (!$meds) echo '<tr><td colspan="5" class="text-muted text-center">Aucun médecin.</td></tr>'; ?></tbody></table></div></div></div>
<div class="col-lg-5"><div class="hc-card"><h6 class="fw-bold">Infirmiers</h6><?php foreach ($inf as $i): ?><div class="d-flex justify-content-between border-bottom py-1 small <?= $i['actif'] ? '' : 'opacity-50' ?>"><span><?= sanitize($i['nom_complet']) ?></span><span><span class="badge bg-warning text-dark"><?= $i['cst'] ?> prises</span></span></div><?php endforeach; if (!$inf) echo '<p class="text-muted small mb-0">Aucun infirmier.</p>'; ?></div></div></div>
<?php require_once INCLUDES_PATH . '/footer.php'; ?>
