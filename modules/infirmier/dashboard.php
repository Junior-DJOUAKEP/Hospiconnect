<?php
require_once __DIR__ . '/../../includes/config.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/functions.php';
requireAuth();requirePerm('constantes.saisir');
requireModule('triage');
$user = currentUser(); $db = getDB();

$tickets = $db->query("
  SELECT t.id, t.numero_ticket, t.niveau_priorite, t.motif_visite, t.cree_le, t.patient_id, p.nom, p.prenom, p.date_naissance, s.nom_service,
         TIMESTAMPDIFF(MINUTE, t.cree_le, NOW()) wait,
         (SELECT COUNT(*) FROM constantes c WHERE c.ticket_id=t.id) triage_fait,
         (SELECT COUNT(*) FROM antecedents a WHERE a.patient_id=t.patient_id AND a.type='allergie' AND a.actif=1) allergies
  FROM tickets t JOIN patients p ON p.id=t.patient_id JOIN services s ON s.id=t.service_id
  WHERE t.statut_ticket='en_attente' AND DATE(t.cree_le)=CURDATE()
  ORDER BY triage_fait ASC, FIELD(t.niveau_priorite,'urgence','prioritaire','standard'), t.cree_le ASC")->fetchAll();
$aFaire = count(array_filter($tickets, fn($x) => !$x['triage_fait']));

$pageTitle = 'Triage';
require_once INCLUDES_PATH . '/header.php';
?>
<div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
  <div><h4 class="mb-0 fw-bold" style="color:var(--hc-blue-dark)"><i class="bi bi-thermometer-half me-2"></i>Triage infirmier</h4>
  <small class="text-muted"><?= dateFr() ?> — <?= $aFaire ?> patient(s) à prendre en charge</small></div>
</div>
<div class="hc-card"><div class="table-responsive"><table class="table table-hc table-hover mb-0">
<thead><tr><th>Ticket</th><th>Patient</th><th>Service</th><th>Motif</th><th>Attente</th><th>Priorité</th><th>Triage</th><th></th></tr></thead><tbody>
<?php foreach ($tickets as $t): ?><tr>
  <td class="fw-bold"><?= sanitize($t['numero_ticket']) ?></td>
  <td><?= sanitize($t['nom'] . ' ' . $t['prenom']) ?> <small class="text-muted">(<?= ageFromDob($t['date_naissance']) ?>)</small>
      <?php if ($t['allergies']): ?><span class="badge bg-danger"><i class="bi bi-exclamation-triangle-fill"></i> Allergie</span><?php endif; ?></td>
  <td><?= sanitize($t['nom_service']) ?></td><td><?= sanitize($t['motif_visite'] ?? '—') ?></td>
  <td><span class="badge bg-<?= waitBadgeClass((int)$t["wait"]) ?>"><?= (int)$t['wait'] ?> min</span></td>
  <td><?= priorityBadge($t['niveau_priorite']) ?></td>
  <td><?= $t['triage_fait'] ? '<span class="badge bg-success">Fait</span>' : '<span class="badge bg-warning text-dark">À faire</span>' ?></td>
  <td><a class="btn btn-sm btn-hc-primary" href="<?= APP_URL ?>/modules/infirmier/triage.php?ticket_id=<?= $t['id'] ?>"><i class="bi bi-activity me-1"></i><?= $t['triage_fait'] ? 'Refaire' : 'Prendre les constantes' ?></a></td>
</tr><?php endforeach; if (!$tickets): ?><tr><td colspan="8" class="text-center text-muted py-4">Aucun patient en attente de triage</td></tr><?php endif; ?></tbody></table></div></div>
<script>setTimeout(function(){location.reload();}, 30000);</script>
<?php require_once INCLUDES_PATH . '/footer.php'; ?>
