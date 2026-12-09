<?php
/** Page publique de suivi de ticket (QR code / lien SMS) — aucune authentification */
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/functions.php';

$tok = preg_replace('/[^a-f0-9]/', '', $_GET['t'] ?? '');
$db = getDB();
$t = null;
if ($tok !== '') {
    $st = $db->prepare('SELECT t.*, p.prenom, s.nom_service FROM tickets t JOIN patients p ON p.id=t.patient_id JOIN services s ON s.id=t.service_id WHERE t.token_suivi=?');
    $st->execute([$tok]); $t = $st->fetch();
}
$json = isset($_GET['json']);
$data = null;
if ($t) {
    $est = positionEtAttente($t);
    $data = ['numero' => $t['numero_ticket'], 'statut' => $t['statut_ticket'], 'service' => $t['nom_service'], 'salle' => $t['salle_appelee'],
             'position' => $t['statut_ticket'] === 'en_attente' ? $est['position'] : 0, 'minutes' => $t['statut_ticket'] === 'en_attente' ? $est['minutes'] : 0,
             'examen' => $t['statut_examen']];
    if ($json) { header('Content-Type: application/json'); echo json_encode($data); exit; }
}
?><!DOCTYPE html><html lang="fr"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Suivi de ticket — <?= APP_ETABLISSEMENT ?></title>
<link rel="stylesheet" href="<?= APP_URL ?>/assets/vendor/bootstrap.min.css">
<link rel="stylesheet" href="<?= APP_URL ?>/assets/vendor/bootstrap-icons.css"><link rel="manifest" href="<?= APP_URL ?>/manifest.json"><meta name="theme-color" content="#1A3A5C">
<style>body{background:linear-gradient(160deg,#1A3A5C,#2d6a9f);min-height:100vh}.cardx{max-width:420px;margin:24px auto;border-radius:18px}.big{font-size:3.4rem;font-weight:800;line-height:1}
.stars button{font-size:2rem;background:none;border:0;color:#ccc}.stars button.on{color:#f5b301}</style></head><body class="px-3">
<div class="cardx card shadow border-0 p-4 text-center">
<img src="<?= logoUrl() ?>" height="56" class="mx-auto mb-2" alt="">
<div class="fw-bold"><?= APP_ETABLISSEMENT ?></div>
<?php if (!$t): ?>
  <div class="alert alert-warning mt-3 mb-0">Lien de suivi invalide ou expiré.</div>
<?php else: ?>
  <div class="text-muted mt-2">Bonjour <?= sanitize($t['prenom']) ?>, votre ticket</div>
  <div class="big text-primary my-2"><?= sanitize($t['numero_ticket']) ?></div>
  <div class="text-muted small mb-3"><?= sanitize($t['nom_service']) ?></div>
  <div id="etat">
  <?php if ($t['statut_ticket'] === 'en_attente'): ?>
    <div class="alert alert-info mb-2">Il reste <strong><?= max(0, $est['position'] - 1) ?></strong> patient(s) avant vous</div>
    <div class="fs-5">Attente estimée : <strong>~<?= $est['minutes'] ?> min</strong></div>
  <?php elseif (in_array($t['statut_ticket'], ['appele','reappele'])): ?>
    <div class="alert alert-success fs-5 mb-0"><i class="bi bi-megaphone"></i> C'est votre tour ! Présentez-vous<?= $t['salle_appelee'] ? ' : <strong>' . sanitize($t['salle_appelee']) . '</strong>' : '' ?></div>
  <?php elseif ($t['statut_ticket'] === 'termine'): ?>
    <div class="alert alert-secondary mb-0">Consultation terminée. Merci de votre visite.</div>
  <?php else: ?>
    <div class="alert alert-warning mb-0">Vous avez été marqué absent. Rapprochez-vous de l'accueil.</div>
  <?php endif; ?>
  </div>
  <?php if ($t['statut_examen'] === 'pret'): ?><div class="alert alert-success mt-3 mb-0"><i class="bi bi-file-medical"></i> Vos résultats d'examens sont prêts.</div><?php endif; ?>

  <?php if ($t['statut_ticket'] === 'termine' && moduleActif('satisfaction')):
      $sat = $db->prepare('SELECT note FROM satisfaction WHERE ticket_id=?'); $sat->execute([$t['id']]); $dejaNote = $sat->fetchColumn(); ?>
    <hr><div id="sat">
    <?php if ($dejaNote): ?><div class="text-success">Merci pour votre avis (<?= (int)$dejaNote ?>/5) !</div>
    <?php else: ?>
      <div class="mb-1">Comment s'est passée votre visite ?</div>
      <div class="stars" id="stars"><?php for ($i = 1; $i <= 5; $i++): ?><button type="button" data-n="<?= $i ?>">★</button><?php endfor; ?></div>
      <textarea id="comm" class="form-control form-control-sm my-2" rows="2" placeholder="Un commentaire ? (facultatif)"></textarea>
      <button id="envoyer" class="btn btn-primary btn-sm" disabled>Envoyer mon avis</button>
    <?php endif; ?></div>
  <?php endif; ?>
  <div class="text-muted small mt-3">Cette page se met à jour automatiquement.</div>
<?php endif; ?>
</div>
<script>
<?php if ($t): ?>
var note=0;
document.querySelectorAll('#stars button').forEach(function(b){b.onclick=function(){note=+b.dataset.n;document.querySelectorAll('#stars button').forEach(function(x){x.classList.toggle('on',+x.dataset.n<=note)});document.getElementById('envoyer').disabled=false;};});
var env=document.getElementById('envoyer');
if(env)env.onclick=function(){fetch('<?= APP_URL ?>/api/satisfaction.php',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({t:'<?= $tok ?>',note:note,commentaire:document.getElementById('comm').value})}).then(function(r){return r.json()}).then(function(){document.getElementById('sat').innerHTML='<div class="text-success">Merci pour votre avis !</div>';});};
<?php if (in_array($t['statut_ticket'], ['en_attente','appele','reappele'])): ?>
setTimeout(function(){location.reload();}, 20000);
<?php endif; endif; ?>
</script></body></html>
