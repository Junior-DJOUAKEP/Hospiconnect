<?php
require_once __DIR__ . '/../../includes/config.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/functions.php';
if (!isLoggedIn()) redirect(APP_URL . '/index.php');
$db = getDB(); $forced = !empty($_SESSION['must_change']); $error = $ok = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) $error = 'Erreur de sécurité.';
    else {
        $st = $db->prepare('SELECT password FROM users WHERE id=?'); $st->execute([$_SESSION['user_id']]); $hash = $st->fetchColumn();
        $new = $_POST['new'] ?? '';
        if (!password_verify($_POST['old'] ?? '', $hash)) $error = 'Mot de passe actuel incorrect.';
        elseif (strlen($new) < 8) $error = 'Le nouveau mot de passe doit faire au moins 8 caractères.';
        elseif ($new !== ($_POST['new2'] ?? '')) $error = 'La confirmation ne correspond pas.';
        elseif ($new === ($_POST['old'] ?? '')) $error = 'Choisissez un mot de passe différent de l\'ancien.';
        else {
            $db->prepare('UPDATE users SET password=?, must_change_password=0 WHERE id=?')->execute([password_hash($new, PASSWORD_BCRYPT), $_SESSION['user_id']]);
            $_SESSION['must_change'] = 0; auditLog('CHANGEMENT_MDP', (int)$_SESSION['user_id'], 'users');
            redirect(homeForRole($_SESSION['role']));
        }
    }
}
$csrf = generateCsrfToken(); $pageTitle = 'Changer mon mot de passe';
require_once INCLUDES_PATH . '/header.php';
?>
<div class="row justify-content-center"><div class="col-md-5"><div class="hc-card">
<h5 class="fw-bold"><i class="bi bi-key me-2"></i>Changer mon mot de passe</h5>
<?php if ($forced): ?><div class="alert alert-warning py-2 small">Votre mot de passe est provisoire : choisissez-en un nouveau pour continuer.</div><?php endif; ?>
<?php if ($error): ?><div class="alert alert-danger py-2"><?= sanitize($error) ?></div><?php endif; ?>
<form method="POST"><input type="hidden" name="csrf_token" value="<?= $csrf ?>">
<label class="form-label">Mot de passe actuel</label><input type="password" class="form-control mb-2" name="old" required autocomplete="current-password">
<label class="form-label">Nouveau mot de passe (8 caractères min.)</label><input type="password" class="form-control mb-2" name="new" required minlength="8" autocomplete="new-password">
<label class="form-label">Confirmer</label><input type="password" class="form-control mb-3" name="new2" required autocomplete="new-password">
<button class="btn btn-hc-primary w-100">Enregistrer</button></form></div></div></div>
<?php require_once INCLUDES_PATH . '/footer.php'; ?>
