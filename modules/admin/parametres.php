<?php
require_once __DIR__ . '/../../includes/config.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/functions.php';
requireAuth(['admin', 'superadmin']);
$db = getDB(); $msg = $err = '';

// [clé, libellé, type, défaut, aide]
$tabs = [
 'etab' => ['Établissement', 'building', [
   ['etablissement', "Nom de l'établissement", 'text', 'Ma Clinique', ''],
   ['etab_adresse', 'Adresse', 'text', '', 'Imprimée en en-tête des documents'],
   ['etab_tel', 'Téléphone', 'text', '', ''],
   ['etab_email', 'Email', 'text', '', ''],
   ['etab_ville', 'Ville (documents)', 'text', 'Douala', ''],
   ['devise', 'Devise', 'text', 'FCFA', ''],
   ['timezone', 'Fuseau horaire', 'text', 'Africa/Douala', 'ex. Africa/Douala'],
   ['signataire_direction', 'Direction / signataire factures', 'text', '', 'Optionnel'],
 ]],
 'secu' => ['Sécurité', 'shield-lock', [
   ['session_minutes', "Durée d'inactivité avant déconnexion (min)", 'number', '30', ''],
   ['max_login_attempts', 'Tentatives de connexion avant blocage', 'number', '5', ''],
   ['lockout_minutes', 'Durée du blocage (min)', 'number', '15', ''],
 ]],
 'file' => ['File d\'attente', 'people', [
   ['wait_alert_minutes', "Alerte d'attente (min)", 'number', '45', ''],
   ['max_queue_alert', 'Alerte file saturée (nb patients)', 'number', '20', ''],
   ['polling_seconds', 'Rafraîchissement automatique (s)', 'number', '15', ''],
 ]],
 'mail' => ['Email', 'envelope', [
   ['smtp_host', 'Serveur SMTP', 'text', 'smtp.gmail.com', ''],
   ['smtp_port', 'Port', 'number', '587', ''],
   ['smtp_user', 'Utilisateur', 'text', '', ''],
   ['smtp_pass', 'Mot de passe', 'password', '', 'Laisser vide pour ne pas modifier'],
   ['smtp_from', 'Adresse expéditeur', 'text', '', ''],
   ['smtp_from_name', 'Nom expéditeur', 'text', '', ''],
 ]],
 'sms' => ['SMS / WhatsApp', 'chat-dots', [
   ['sms_provider', 'Fournisseur', 'select:log=Simulation (journal seulement),http=Passerelle HTTP', 'log', ''],
   ['sms_api_url', 'URL passerelle', 'text', '', 'Variables : {to} {msg} {key}'],
   ['sms_api_user', 'Utilisateur API', 'text', '', ''],
   ['sms_api_key', 'Clé API', 'password', '', 'Laisser vide pour ne pas modifier'],
   ['sms_sender', 'Nom expéditeur', 'text', 'Clinique', ''],
 ]],
 'mod' => ['Modules', 'toggles', [
   ['mod_triage', 'Triage / constantes', 'bool', '1', ''], ['mod_facturation', 'Caisse / facturation', 'bool', '1', ''],
   ['mod_rdv', 'Rendez-vous', 'bool', '1', ''], ['mod_sms', 'SMS / WhatsApp', 'bool', '1', ''],
   ['mod_satisfaction', 'Satisfaction', 'bool', '1', ''], ['mod_pharmacie', 'Pharmacie', 'bool', '1', ''],
   ['mod_hospitalisation', 'Hospitalisation', 'bool', '1', ''], ['mod_examens', 'Examens', 'bool', '1', ''],
   ['mod_vaccins', 'Vaccins', 'bool', '1', ''],
 ]],
 'sys' => ['Journaux & sauvegardes', 'hdd', [
   ['logs_retention_days', 'Conserver les journaux (jours)', 'number', '30', 'Au-delà : archivés en PDF puis supprimés automatiquement'],
   ['logs_backup_dir', 'Dossier des archives PDF des journaux', 'folder', '', 'Vide = dossier protégé par défaut (storage/archives_logs)'],
   ['backup_auto', 'Sauvegarde automatique quotidienne', 'bool', '1', ''],
   ['backup_keep', 'Nombre de sauvegardes automatiques conservées', 'number', '14', ''],
   ['backup_dir', 'Dossier des sauvegardes de la base', 'folder', '', 'Vide = dossier protégé par défaut (storage/backups)'],
 ]],
];
$tab = $_GET['tab'] ?? 'etab'; if (!isset($tabs[$tab])) $tab = 'etab';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) $err = 'Erreur de sécurité.';
    else {
        $tab = $_POST['tab'] ?? $tab; if (!isset($tabs[$tab])) $tab = 'etab';
        foreach ($tabs[$tab][2] as [$k, $l, $t, $d]) {
            $v = $_POST[$k] ?? '';
            if ($t === 'bool') $v = isset($_POST[$k]) ? '1' : '0';
            elseif ($t === 'password' && $v === '') continue;
            elseif ($t === 'number') $v = (string)max(0, (int)$v);
            elseif ($t === 'folder' && $v !== '' && (!is_dir($v) || !is_writable($v))) { $err = "Dossier inaccessible en écriture : $v"; continue; }
            elseif ($t === 'text' && $k === 'timezone' && !in_array($v, timezone_identifiers_list(), true)) { $err = 'Fuseau horaire invalide.'; continue; }
            else $v = trim($v);
            setParam($k, $v);
        }
        if ($tab === 'etab' && !empty($_FILES['logo']['name']) && $_FILES['logo']['error'] === UPLOAD_ERR_OK) {
            $ext = strtolower(pathinfo($_FILES['logo']['name'], PATHINFO_EXTENSION));
            if (!in_array($ext, ['png', 'jpg', 'jpeg', 'svg', 'webp'], true) || $_FILES['logo']['size'] > 2e6) $err = 'Logo : png/jpg/svg/webp, 2 Mo max.';
            else { $dir = ASSETS_PATH . '/img'; @mkdir($dir, 0775, true); $f = 'logo_' . time() . '.' . $ext;
                   if (move_uploaded_file($_FILES['logo']['tmp_name'], "$dir/$f")) setParam('logo_file', $f); }
        }
        if (!empty($_POST['logo_suppr'])) setParam('logo_file', '');
        auditLog('MODIF_PARAMETRES', null, 'parametres', ['onglet' => $tab]);
        if (!$err) { $_SESSION['flash_ok'] = 'Paramètres enregistrés.'; redirect(APP_URL . '/modules/admin/parametres.php?tab=' . $tab); }
    }
}
$msg = $_SESSION['flash_ok'] ?? ''; unset($_SESSION['flash_ok']);
$GLOBALS['HC_PARAMS'] = _hc_load_params();
$csrf = generateCsrfToken(); $pageTitle = 'Paramètres';
require_once INCLUDES_PATH . '/header.php';
?>
<h4 class="fw-bold mb-3" style="color:var(--hc-blue-dark)"><i class="bi bi-gear me-2"></i>Paramètres du système</h4>
<?php if ($msg): ?><div class="alert alert-success py-2"><?= sanitize($msg) ?></div><?php endif; ?>
<?php if ($err): ?><div class="alert alert-danger py-2"><?= sanitize($err) ?></div><?php endif; ?>
<ul class="nav nav-pills mb-3 flex-wrap gap-1"><?php foreach ($tabs as $k => [$lbl, $ic]): ?>
<li class="nav-item"><a class="nav-link <?= $k === $tab ? 'active' : '' ?>" href="?tab=<?= $k ?>"><i class="bi bi-<?= $ic ?> me-1"></i><?= sanitize($lbl) ?></a></li><?php endforeach; ?></ul>
<form method="POST" enctype="multipart/form-data" class="hc-card"><input type="hidden" name="csrf_token" value="<?= $csrf ?>"><input type="hidden" name="tab" value="<?= $tab ?>">
<div class="row g-3">
<?php foreach ($tabs[$tab][2] as [$k, $l, $t, $d, $help]): $val = getParam($k, $d); ?>
<div class="col-md-6"><label class="form-label fw-semibold" for="f-<?= $k ?>"><?= sanitize($l) ?></label>
<?php if ($t === 'bool'): ?><div class="form-check form-switch"><input class="form-check-input" type="checkbox" role="switch" id="f-<?= $k ?>" name="<?= $k ?>" <?= $val === '1' ? 'checked' : '' ?>></div>
<?php elseif (str_starts_with($t, 'select:')): ?><select class="form-select" name="<?= $k ?>" id="f-<?= $k ?>"><?php foreach (explode(',', substr($t, 7)) as $o): [$ov, $ol] = explode('=', $o); ?><option value="<?= $ov ?>" <?= $val === $ov ? 'selected' : '' ?>><?= sanitize($ol) ?></option><?php endforeach; ?></select>
<?php elseif ($t === 'folder'): ?><div class="input-group"><input class="form-control" id="f-<?= $k ?>" name="<?= $k ?>" value="<?= sanitize($val) ?>" readonly placeholder="Dossier par défaut"><button type="button" class="btn btn-outline-primary hc-browse" data-target="f-<?= $k ?>"><i class="bi bi-folder2-open me-1"></i>Parcourir</button><button type="button" class="btn btn-outline-secondary" onclick="document.getElementById('f-<?= $k ?>').value=''" title="Revenir au défaut"><i class="bi bi-x"></i></button></div>
<?php else: ?><input class="form-control" id="f-<?= $k ?>" name="<?= $k ?>" type="<?= $t ?>" value="<?= $t === 'password' ? '' : sanitize($val) ?>" <?= $t === 'password' ? 'autocomplete="new-password" placeholder="' . ($val !== '' ? '•••••••• (défini)' : '') . '"' : '' ?>><?php endif; ?>
<?php if ($help): ?><div class="form-text"><?= sanitize($help) ?></div><?php endif; ?></div>
<?php endforeach; ?>
<?php if ($tab === 'etab'): $lg = getParam('logo_file', ''); ?>
<div class="col-md-6"><label class="form-label fw-semibold">Logo</label><?php if ($lg): ?><div class="mb-2"><img src="<?= sanitize(logoUrl()) ?>" height="48" alt=""> <label class="ms-2 small"><input type="checkbox" name="logo_suppr" value="1"> supprimer</label></div><?php endif; ?><input type="file" class="form-control" name="logo" accept="image/*"></div>
<div class="col-12"><div class="form-text">Adresse du site (APP_URL) : <code><?= sanitize(APP_URL) ?></code> — à modifier uniquement dans <code>includes/config.php</code> (sécurité).</div></div>
<?php endif; ?>
</div><button class="btn btn-hc-primary mt-3"><i class="bi bi-save me-1"></i>Enregistrer</button>
<?php if ($tab === 'sys'): ?><a href="sauvegardes.php" class="btn btn-outline-primary mt-3 ms-2">Aller aux sauvegardes</a><?php endif; ?>
</form>
<?php require_once INCLUDES_PATH . '/footer.php'; ?>
