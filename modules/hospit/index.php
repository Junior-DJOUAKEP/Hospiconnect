<?php
require_once __DIR__ . '/../../includes/config.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/functions.php';
requireAuth(); requireModule('hospitalisation'); requirePerm('hospit.voir');
$db = getDB();
$base = "SELECT h.*, p.nom, p.prenom, p.ipp, c.numero chambre, u.nom_complet medecin FROM hospitalisations h JOIN patients p ON p.id=h.patient_id LEFT JOIN chambres c ON c.id=h.chambre_id LEFT JOIN users u ON u.id=h.medecin_id";
$demandes = $db->query("$base WHERE h.statut='demandee' ORDER BY h.cree_le")->fetchAll();
$encours = $db->query("$base WHERE h.statut IN ('en_cours','sortie_proposee') ORDER BY h.date_entree")->fetchAll();
$sorties = $db->query("$base WHERE h.statut='sortie_validee' AND h.date_sortie >= DATE_SUB(NOW(), INTERVAL 30 DAY) ORDER BY h.date_sortie DESC LIMIT 50")->fetchAll();
$lits = $db->query("SELECT COALESCE(SUM(nb_lits),0) FROM chambres WHERE actif=1")->fetchColumn();
$occ = count($encours); $q = trim($_GET['q'] ?? ''); $res = [];
if ($q !== '' && can('hospit.admettre')) { $s = $db->prepare('SELECT id,nom,prenom,ipp FROM patients WHERE nom LIKE ? OR prenom LIKE ? OR ipp LIKE ? ORDER BY nom LIMIT 10'); $s->execute(["%$q%", "%$q%", "%$q%"]); $res = $s->fetchAll(); }
$pageTitle = 'Hospitalisation'; require_once INCLUDES_PATH . '/header.php';
$lbl = ['en_cours' => ['En cours', 'primary'], 'sortie_proposee' => ['Sortie proposée', 'warning'], 'sortie_validee' => ['Sortie validée', 'success'], 'demandee' => ['À admettre', 'danger']];
function hRows(array $rows, array $lbl) { foreach ($rows as $h): [$l, $c] = $lbl[$h['statut']]; ?>
<tr><td><strong><?= sanitize($h['nom'] . ' ' . $h['prenom']) ?></strong><br><small class="text-muted"><?= sanitize($h['ipp']) ?></small></td><td><?= sanitize($h['chambre'] ?? '—') ?></td><td><small><?= $h['date_entree'] ? date('d/m/Y H:i', strtotime($h['date_entree'])) : '—' ?></small></td>
<td><small><?= sanitize($h['motif'] ?? '') ?></small></td><td><small><?= sanitize($h['medecin'] ?? '') ?></small></td><td><span class="badge bg-<?= $c ?>"><?= $l ?></span></td><td class="text-end"><a class="btn btn-sm btn-outline-primary" href="<?= $h['statut'] === 'demandee' ? 'admission.php?id=' : 'sejour.php?id=' ?><?= $h['id'] ?>"><?= $h['statut'] === 'demandee' ? 'Admettre' : 'Ouvrir' ?></a></td></tr>
<?php endforeach; if (!$rows) echo '<tr><td colspan="7" class="text-center text-muted py-3">Aucun.</td></tr>'; } ?>
<div class="d-flex align-items-center gap-2 mb-3 flex-wrap"><h4 class="mb-0 fw-bold" style="color:var(--hc-blue-dark)"><i class="bi bi-hospital me-2"></i>Hospitalisation</h4>
<span class="badge bg-secondary">Lits occupés : <?= $occ ?> / <?= (int)$lits ?></span><?php if (can('hospit.admettre')): ?>
<form class="ms-auto d-flex gap-1"><input class="form-control form-control-sm" name="q" value="<?= sanitize($q) ?>" placeholder="Admettre un patient : nom, IPP…"><button class="btn btn-sm btn-hc-primary"><i class="bi bi-search"></i></button></form><?php endif; ?></div>
<?php if ($res): ?><div class="hc-card mb-3"><?php foreach ($res as $r): ?><div class="d-flex justify-content-between border-bottom py-1"><span><?= sanitize($r['nom'] . ' ' . $r['prenom']) ?> <small class="text-muted"><?= sanitize($r['ipp']) ?></small></span><a class="btn btn-sm btn-hc-primary" href="admission.php?patient_id=<?= $r['id'] ?>">Admettre</a></div><?php endforeach; ?></div><?php elseif ($q !== ''): ?><div class="alert alert-warning py-2">Aucun patient trouvé. Enregistrez-le d'abord à l'accueil.</div><?php endif; ?>
<?php foreach ([['À admettre (décision médicale en attente)', $demandes, 'danger'], ['Patients hospitalisés', $encours, 'primary'], ['Sorties des 30 derniers jours', $sorties, 'success']] as [$t, $rows, $c]): ?>
<div class="hc-card mb-3"><h6 class="fw-bold text-<?= $c ?>"><?= $t ?> <span class="badge bg-<?= $c ?>"><?= count($rows) ?></span></h6><div class="table-responsive"><table class="table table-hc table-sm align-middle mb-0"><thead><tr><th>Patient</th><th>Chambre</th><th>Entrée</th><th>Motif</th><th>Médecin</th><th>Statut</th><th></th></tr></thead><tbody><?php hRows($rows, $lbl); ?></tbody></table></div></div>
<?php endforeach; require_once INCLUDES_PATH . '/footer.php'; ?>
