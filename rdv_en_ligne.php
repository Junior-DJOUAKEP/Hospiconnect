<?php
/** Prise de rendez-vous en ligne (publique) — la demande doit être confirmée par le secrétariat */
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/functions.php';
$db = getDB();
if (!moduleActif('rdv')) { http_response_code(404); exit('Service indisponible'); }
$services = $db->query('SELECT id, nom_service FROM services WHERE actif=1 ORDER BY nom_service')->fetchAll();
$ok = false; $err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nom = trim($_POST['nom'] ?? ''); $tel = trim($_POST['tel'] ?? ''); $sid = (int)($_POST['service_id'] ?? 0); $d = str_replace('T', ' ', $_POST['date_rdv'] ?? '');
    $recent = $db->prepare("SELECT COUNT(*) FROM rendez_vous WHERE source='en_ligne' AND tel_demande=? AND cree_le > NOW() - INTERVAL 1 HOUR"); $recent->execute([$tel]);
    if (!empty($_POST['website'])) { $err = 'Erreur.'; }                                   // anti-robot (champ piège)
    elseif (strlen($nom) < 3 || strlen(preg_replace('/\D/', '', $tel)) < 8 || !$sid || !strtotime($d) || strtotime($d) < time()) $err = 'Vérifiez le nom, le téléphone, le service et une date future.';
    elseif ($recent->fetchColumn() >= 3) $err = 'Trop de demandes récentes, réessayez plus tard.';
    else {
        $db->prepare("INSERT INTO rendez_vous (nom_demande,tel_demande,service_id,date_rdv,motif,statut,source) VALUES (?,?,?,?,?,'demande','en_ligne')")
           ->execute([mb_substr($nom, 0, 150), mb_substr($tel, 0, 30), $sid, $d, mb_substr(trim($_POST['motif'] ?? ''), 0, 255) ?: null]);
        $ok = true;
    }
}
?><!DOCTYPE html><html lang="fr"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Prendre rendez-vous — <?= APP_ETABLISSEMENT ?></title>
<link rel="stylesheet" href="<?= APP_URL ?>/assets/vendor/bootstrap.min.css"><style>body{background:linear-gradient(160deg,#1A3A5C,#2d6a9f);min-height:100vh}.c{max-width:460px;margin:24px auto;border-radius:18px}</style></head><body class="px-3">
<div class="c card shadow border-0 p-4"><div class="text-center mb-3"><img src="<?= logoUrl() ?>" height="56" alt=""><h5 class="fw-bold mt-2"><?= APP_ETABLISSEMENT ?></h5><div class="text-muted">Demande de rendez-vous</div></div>
<?php if ($ok): ?><div class="alert alert-success">Votre demande est enregistrée. Le secrétariat vous contactera pour la confirmer.</div>
<?php else: ?><?php if ($err): ?><div class="alert alert-danger py-2"><?= sanitize($err) ?></div><?php endif; ?>
<form method="POST"><input type="text" name="website" style="display:none" tabindex="-1" autocomplete="off">
<div class="mb-2"><label class="form-label">Nom complet</label><input class="form-control" name="nom" required></div>
<div class="mb-2"><label class="form-label">Téléphone</label><input type="tel" class="form-control" name="tel" placeholder="6XX XXX XXX" required></div>
<div class="mb-2"><label class="form-label">Service</label><select class="form-select" name="service_id" required><?php foreach ($services as $s): ?><option value="<?= $s['id'] ?>"><?= sanitize($s['nom_service']) ?></option><?php endforeach; ?></select></div>
<div class="mb-2"><label class="form-label">Date et heure souhaitées</label><input type="datetime-local" class="form-control" name="date_rdv" required></div>
<div class="mb-3"><label class="form-label">Motif</label><input class="form-control" name="motif"></div>
<button class="btn btn-primary w-100">Envoyer ma demande</button></form><?php endif; ?></div></body></html>
