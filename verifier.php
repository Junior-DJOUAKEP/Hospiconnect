<?php
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/functions.php';
$code = strtoupper(trim($_GET['code'] ?? '')); $doc = null;
if ($code !== '' && preg_match('/^[A-Z0-9]{6,12}$/', $code)) { $s = getDB()->prepare('SELECT d.*, p.nom, p.prenom FROM documents_emis d LEFT JOIN patients p ON p.id=d.patient_id WHERE d.code_verif=?'); $s->execute([$code]); $doc = $s->fetch(); }
$names = ['facture' => 'Facture', 'facture_sejour' => 'Facture de séjour', 'ordonnance' => 'Ordonnance', 'certificat' => 'Certificat médical', 'compte_rendu' => "Compte rendu d'hospitalisation", 'resultats' => "Résultats d'examens", 'carnet' => 'Carnet de vaccination', 'convocation' => 'Convocation'];
?><!DOCTYPE html><html lang="fr"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Vérification de document</title>
<link rel="stylesheet" href="<?= APP_URL ?>/assets/vendor/bootstrap.min.css"></head><body class="bg-light"><div class="container py-5" style="max-width:520px">
<div class="card shadow-sm"><div class="card-body"><h4 class="mb-3"><?= sanitize(APP_ETABLISSEMENT) ?></h4><h6 class="text-muted">Vérification d'authenticité d'un document</h6>
<form class="d-flex gap-2 my-3"><input class="form-control" name="code" value="<?= sanitize($code) ?>" placeholder="Code de vérification" maxlength="12"><button class="btn btn-primary">Vérifier</button></form>
<?php if ($doc): ?><div class="alert alert-success"><strong>✔ Document authentique</strong><br>Type : <?= sanitize($names[$doc['type']] ?? $doc['type']) ?><br>N° : <?= sanitize($doc['numero']) ?><br>Émis le : <?= date('d/m/Y', strtotime($doc['emis_le'])) ?><br>Patient : <?= $doc['nom'] ? sanitize(mb_substr($doc['nom'], 0, 1) . '. ' . mb_substr($doc['prenom'], 0, 1) . '.') : '—' ?><br>Impressions : <?= (int)$doc['nb_impressions'] ?></div>
<?php elseif ($code !== ''): ?><div class="alert alert-danger"><strong>✘ Code inconnu.</strong> Ce document n'a pas été émis par cet établissement.</div><?php endif; ?></div></div></div></body></html>
