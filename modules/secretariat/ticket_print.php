<?php
require_once __DIR__ . '/../../includes/config.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/functions.php';
requireAuth(['secretaire','admin','superadmin']);
$db = getDB();
$st = $db->prepare('SELECT t.*, p.nom, p.prenom, s.nom_service, s.salle_defaut FROM tickets t JOIN patients p ON p.id=t.patient_id JOIN services s ON s.id=t.service_id WHERE t.id=?');
$st->execute([(int)($_GET['id'] ?? 0)]); $t = $st->fetch();
if (!$t) { http_response_code(404); exit('Ticket introuvable'); }
if (!$t['token_suivi']) { $t['token_suivi'] = newToken(); $db->prepare('UPDATE tickets SET token_suivi=? WHERE id=?')->execute([$t['token_suivi'], $t['id']]); }
$est = positionEtAttente($t);
$url = suiviUrl($t['token_suivi']);
?><!DOCTYPE html><html lang="fr"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Ticket <?= sanitize($t['numero_ticket']) ?></title>
<link rel="stylesheet" href="<?= APP_URL ?>/assets/vendor/bootstrap.min.css">
<script src="<?= APP_URL ?>/assets/vendor/qrcode.min.js"></script>
<style>body{background:#eee}.ticket{width:300px;margin:20px auto;background:#fff;padding:18px;text-align:center;font-family:monospace;border:1px dashed #999}
.num{font-size:3rem;font-weight:800;letter-spacing:2px}@media print{body{background:#fff}.noprint{display:none}.ticket{border:0;margin:0}}</style></head><body>
<div class="ticket">
  <img src="<?= logoUrl() ?>" height="56" alt=""><div class="fw-bold mt-1"><?= APP_ETABLISSEMENT ?></div><hr>
  <div><?= sanitize($t['nom_service']) ?></div>
  <div class="num"><?= sanitize($t['numero_ticket']) ?></div>
  <div><?= sanitize($t['nom'] . ' ' . $t['prenom']) ?></div>
  <div class="small text-uppercase"><?= sanitize($t['niveau_priorite']) ?> · <?= date('d/m/Y H:i', strtotime($t['cree_le'])) ?></div>
  <div class="mt-2">Position : <strong><?= $est['position'] ?></strong> — attente ~<strong><?= $est['minutes'] ?> min</strong></div>
  <div id="qr" class="d-flex justify-content-center my-3"></div>
  <div class="small">Scannez pour suivre votre tour<br>depuis votre téléphone</div>
</div>
<div class="text-center noprint"><button class="btn btn-primary" onclick="window.print()"><i class="bi bi-printer"></i> Imprimer</button></div>
<script>new QRCode(document.getElementById('qr'),{text:<?= json_encode($url) ?>,width:150,height:150});</script>
</body></html>
