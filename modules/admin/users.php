<?php
require_once __DIR__ . '/../../includes/config.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/functions.php';

requireAuth(['admin', 'superadmin', 'medecin_chef']);
$db   = getDB();
$me   = currentUser();
$isAdm = isAdminRole();
$error = $success = $tempInfo = '';

function genTempPassword(): string {
    $c = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    $p = ''; for ($i = 0; $i < 9; $i++) $p .= $c[random_int(0, strlen($c) - 1)];
    return $p;
}
function loadUser(PDO $db, int $id): ?array {
    $s = $db->prepare('SELECT * FROM users WHERE id=?'); $s->execute([$id]); return $s->fetch() ?: null;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) { $error = 'Erreur de sécurité. Rechargez la page.'; }
    else {
        $a = $_POST['action'] ?? '';
        $target = isset($_POST['user_id']) ? loadUser($db, (int)$_POST['user_id']) : null;

        if ($a === 'create') {
            if (!$isAdm) { $error = 'Seuls les administrateurs peuvent créer des comptes.'; }
            else {
                $login = trim($_POST['login'] ?? ''); $nom = trim($_POST['nom_complet'] ?? ''); $role = $_POST['role'] ?? '';
                $pwd = $_POST['password'] ?? ''; $email = trim($_POST['email'] ?? '') ?: null; $sid = ($_POST['service_id'] ?? '') ?: null;
                $allowed = array_keys(HC_ROLES); if ($me['role'] !== 'superadmin') $allowed = array_diff($allowed, ['superadmin']);
                if (strlen($login) < 3 || $nom === '' || !in_array($role, $allowed, true)) $error = 'Login (≥3 car.), nom et rôle valides requis.';
                elseif ($email && !filter_var($email, FILTER_VALIDATE_EMAIL)) $error = 'Email invalide.';
                else {
                    $auto = ($pwd === ''); if ($auto) $pwd = genTempPassword();
                    if (strlen($pwd) < 6) $error = 'Mot de passe : 6 caractères minimum.';
                    else try {
                        $db->prepare('INSERT INTO users (login,password,role,nom_complet,email,service_id,must_change_password) VALUES (?,?,?,?,?,?,1)')
                           ->execute([$login, password_hash($pwd, PASSWORD_BCRYPT), $role, $nom, $email, $sid]);
                        auditLog('CREATION_UTILISATEUR', (int)$db->lastInsertId(), 'users', ['login' => $login, 'role' => $role]);
                        $tempInfo = ['login' => $login, 'pwd' => $pwd, 'why' => 'Compte créé'];
                        $success = "Compte « $login » créé. Communiquez-lui ce mot de passe provisoire (changement obligatoire à la première connexion).";
                    } catch (PDOException $e) { $error = str_contains($e->getMessage(), 'Duplicate') ? "Le login « $login » existe déjà." : $e->getMessage(); }
                }
            }
        }
        elseif ($a === 'edit' && $target && canManageUser($target, 'edit')) {
            $nom = trim($_POST['nom_complet'] ?? ''); $email = trim($_POST['email'] ?? '') ?: null; $sid = ($_POST['service_id'] ?? '') ?: null;
            $role = $_POST['role'] ?? $target['role'];
            $allowed = $isAdm ? array_keys(HC_ROLES) : ['medecin', 'infirmier'];
            if ($me['role'] !== 'superadmin') $allowed = array_diff($allowed, ['superadmin']);
            if ($target['role'] === 'superadmin' && $me['role'] !== 'superadmin') $role = $target['role'];
            if (!in_array($role, $allowed, true)) $role = $target['role'];
            if ($nom === '' || ($email && !filter_var($email, FILTER_VALIDATE_EMAIL))) $error = 'Nom obligatoire et email valide.';
            else {
                $db->prepare('UPDATE users SET nom_complet=?, email=?, service_id=?, role=? WHERE id=?')->execute([$nom, $email, $sid, $role, $target['id']]);
                auditLog('MODIF_UTILISATEUR', (int)$target['id'], 'users', ['role' => $role]);
                $success = 'Compte mis à jour.';
            }
        }
        elseif ($a === 'toggle' && $target && canManageUser($target, 'toggle')) {
            if ($target['id'] == $me['id']) $error = 'Vous ne pouvez pas désactiver votre propre compte.';
            else {
                $nv = $target['actif'] ? 0 : 1;
                $db->prepare('UPDATE users SET actif=? WHERE id=?')->execute([$nv, $target['id']]);
                auditLog('TOGGLE_UTILISATEUR', (int)$target['id'], 'users', ['actif' => $nv]);
                $success = 'Compte ' . ($nv ? 'activé' : 'désactivé') . '.';
            }
        }
        elseif ($a === 'reset' && $target && canManageUser($target, 'reset')) {
            $pwd = genTempPassword();
            $db->prepare('UPDATE users SET password=?, must_change_password=1, tentatives_echec=0, bloque_jusqu=NULL WHERE id=?')
               ->execute([password_hash($pwd, PASSWORD_BCRYPT), $target['id']]);
            auditLog('RESET_MDP', (int)$target['id'], 'users', ['par' => $me['login']]);
            $tempInfo = ['login' => $target['login'], 'pwd' => $pwd, 'why' => 'Mot de passe réinitialisé'];
            $success = "Mot de passe de « {$target['login']} » réinitialisé. Il devra le changer à sa prochaine connexion.";
        }
        elseif ($a === 'delete' && $target && canManageUser($target, 'delete')) {
            $db->prepare('DELETE FROM users WHERE id=?')->execute([$target['id']]);
            auditLog('SUPPRESSION_UTILISATEUR', (int)$target['id'], 'users', ['login' => $target['login']]);
            $success = "Compte « {$target['login']} » supprimé.";
        }
        elseif ($a !== '') { $error = 'Action non autorisée pour votre profil.'; }
    }
}

$services = $db->query('SELECT id, nom_service FROM services WHERE actif=1 ORDER BY nom_service')->fetchAll();
$users = $db->query('SELECT u.*, s.nom_service FROM users u LEFT JOIN services s ON s.id=u.service_id ORDER BY FIELD(u.role,"superadmin","admin","medecin_chef","medecin","infirmier","secretaire"), u.nom_complet')->fetchAll();
$csrf = generateCsrfToken();
$pageTitle = 'Utilisateurs';
require_once INCLUDES_PATH . '/header.php';
?>
<div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
  <h4 class="mb-0 fw-bold" style="color:var(--hc-blue-dark)"><i class="bi bi-people me-2"></i><?= $isAdm ? 'Utilisateurs' : 'Mon équipe' ?></h4>
  <div class="d-flex gap-2">
    <a class="btn btn-outline-primary btn-sm" href="<?= APP_URL ?>/modules/admin/permissions.php"><i class="bi bi-ui-checks me-1"></i>Permissions</a>
    <?php if ($isAdm): ?><button class="btn btn-hc-primary btn-sm" data-bs-toggle="modal" data-bs-target="#mCreate"><i class="bi bi-person-plus me-1"></i>Nouveau compte</button><?php endif; ?>
  </div>
</div>
<?php if ($error): ?><div class="alert alert-danger"><?= sanitize($error) ?></div><?php endif; ?>
<?php if ($success): ?><div class="alert alert-success"><?= sanitize($success) ?>
  <?php if ($tempInfo): ?><div class="mt-2 p-2 bg-white border rounded text-dark">Identifiant : <strong><?= sanitize($tempInfo['login']) ?></strong> · Mot de passe provisoire : <code class="fs-5 user-select-all"><?= sanitize($tempInfo['pwd']) ?></code>
  <div class="small text-muted">Affiché une seule fois — notez-le avant de quitter cette page.</div></div><?php endif; ?></div><?php endif; ?>
<?php if (!$isAdm): ?><div class="alert alert-info py-2 small">En tant que médecin chef, vous pouvez modifier les comptes des médecins et infirmiers, réinitialiser un mot de passe (médecin, infirmier, secrétaire), mais ni créer ni supprimer de compte.</div><?php endif; ?>

<div class="hc-card"><div class="table-responsive"><table class="table table-hc table-hover align-middle mb-0">
<thead><tr><th>Nom</th><th>Login</th><th>Profil</th><th>Service</th><th>Dernière connexion</th><th>Statut</th><th class="text-end">Actions</th></tr></thead><tbody>
<?php foreach ($users as $u): $ce = canManageUser($u, 'edit'); $cr = canManageUser($u, 'reset'); $ct = canManageUser($u, 'toggle'); $cd = canManageUser($u, 'delete'); ?>
<tr class="<?= $u['actif'] ? '' : 'opacity-50' ?>">
  <td class="fw-semibold"><?= sanitize($u['nom_complet'] ?: '—') ?><br><small class="text-muted"><?= sanitize($u['email'] ?? '') ?></small></td>
  <td><code><?= sanitize($u['login']) ?></code></td><td><?= roleBadge($u['role']) ?></td><td><small><?= sanitize($u['nom_service'] ?? '—') ?></small></td>
  <td><small><?= $u['derniere_connexion'] ? date('d/m/Y H:i', strtotime($u['derniere_connexion'])) : 'jamais' ?></small></td>
  <td><?= $u['actif'] ? '<span class="badge bg-success">Actif</span>' : '<span class="badge bg-secondary">Désactivé</span>' ?><?= $u['must_change_password'] ? ' <span class="badge bg-warning text-dark" title="Doit changer son mot de passe">mdp provisoire</span>' : '' ?></td>
  <td class="text-end"><div class="d-inline-flex gap-1 flex-wrap justify-content-end">
    <?php if ($ce): ?><button class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#mEdit" data-u='<?= sanitize(json_encode(['id'=>$u['id'],'nom'=>$u['nom_complet'],'email'=>$u['email'],'role'=>$u['role'],'service'=>$u['service_id']])) ?>' onclick="fillEdit(this)" title="Modifier"><i class="bi bi-pencil"></i></button><?php endif; ?>
    <?php foreach ([['reset',$cr,'warning','key','Réinitialiser le mot de passe',"Réinitialiser le mot de passe de {$u['login']} ?"],['toggle',$ct && $u['id'] != $me['id'],'secondary',$u['actif']?'pause-circle':'play-circle',$u['actif']?'Désactiver':'Activer',($u['actif']?'Désactiver':'Activer')." le compte {$u['login']} ?"],['delete',$cd,'danger','trash','Supprimer',"SUPPRIMER définitivement {$u['login']} ?"]] as [$act,$ok,$col,$ic,$tt,$cf]): if (!$ok) continue; ?>
    <form method="POST" onsubmit="return confirm(<?= sanitize(json_encode($cf)) ?>)"><input type="hidden" name="csrf_token" value="<?= $csrf ?>"><input type="hidden" name="action" value="<?= $act ?>"><input type="hidden" name="user_id" value="<?= $u['id'] ?>"><button class="btn btn-sm btn-outline-<?= $col ?>" title="<?= $tt ?>"><i class="bi bi-<?= $ic ?>"></i></button></form>
    <?php endforeach; ?></div></td></tr>
<?php endforeach; ?></tbody></table></div></div>

<?php function roleOptions(array $keys, ?string $sel = null): string { $o = ''; foreach ($keys as $k) $o .= '<option value="' . $k . '"' . ($k === $sel ? ' selected' : '') . '>' . sanitize(roleLabel($k)) . '</option>'; return $o; } ?>
<?php if ($isAdm): ?>
<div class="modal fade" id="mCreate" tabindex="-1"><div class="modal-dialog"><form method="POST" class="modal-content"><input type="hidden" name="csrf_token" value="<?= $csrf ?>"><input type="hidden" name="action" value="create">
<div class="modal-header"><h5 class="modal-title">Nouveau compte</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div><div class="modal-body row g-2">
<div class="col-md-6"><label class="form-label">Nom complet *</label><input class="form-control" name="nom_complet" required></div>
<div class="col-md-6"><label class="form-label">Login *</label><input class="form-control" name="login" required minlength="3" autocomplete="off"></div>
<div class="col-md-6"><label class="form-label">Profil *</label><select class="form-select" name="role" required><option value="">— Choisir —</option><?= roleOptions($me['role'] === 'superadmin' ? array_keys(HC_ROLES) : array_diff(array_keys(HC_ROLES), ['superadmin'])) ?></select></div>
<div class="col-md-6"><label class="form-label">Service</label><select class="form-select" name="service_id"><option value="">— Aucun —</option><?php foreach ($services as $s): ?><option value="<?= $s['id'] ?>"><?= sanitize($s['nom_service']) ?></option><?php endforeach; ?></select></div>
<div class="col-md-6"><label class="form-label">Email</label><input type="email" class="form-control" name="email"></div>
<div class="col-md-6"><label class="form-label">Mot de passe provisoire</label><input class="form-control" name="password" placeholder="vide = généré automatiquement" autocomplete="new-password"></div>
<div class="col-12 form-text">L'utilisateur devra changer ce mot de passe à sa première connexion.</div></div>
<div class="modal-footer"><button class="btn btn-hc-primary">Créer le compte</button></div></form></div></div>
<?php endif; ?>
<div class="modal fade" id="mEdit" tabindex="-1"><div class="modal-dialog"><form method="POST" class="modal-content"><input type="hidden" name="csrf_token" value="<?= $csrf ?>"><input type="hidden" name="action" value="edit"><input type="hidden" name="user_id" id="e-id">
<div class="modal-header"><h5 class="modal-title">Modifier le compte</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div><div class="modal-body row g-2">
<div class="col-12"><label class="form-label">Nom complet</label><input class="form-control" name="nom_complet" id="e-nom" required></div>
<div class="col-md-6"><label class="form-label">Profil</label><select class="form-select" name="role" id="e-role"><?= roleOptions($isAdm ? ($me['role'] === 'superadmin' ? array_keys(HC_ROLES) : array_diff(array_keys(HC_ROLES), ['superadmin'])) : ['medecin', 'infirmier']) ?></select></div>
<div class="col-md-6"><label class="form-label">Service</label><select class="form-select" name="service_id" id="e-service"><option value="">— Aucun —</option><?php foreach ($services as $s): ?><option value="<?= $s['id'] ?>"><?= sanitize($s['nom_service']) ?></option><?php endforeach; ?></select></div>
<div class="col-12"><label class="form-label">Email</label><input type="email" class="form-control" name="email" id="e-email"></div></div>
<div class="modal-footer"><button class="btn btn-hc-primary">Enregistrer</button></div></form></div></div>
<script>
function fillEdit(b){var u=JSON.parse(b.dataset.u);document.getElementById('e-id').value=u.id;document.getElementById('e-nom').value=u.nom||'';document.getElementById('e-email').value=u.email||'';
 var r=document.getElementById('e-role');r.value=u.role;document.getElementById('e-service').value=u.service||'';}
</script>
<?php require_once INCLUDES_PATH . '/footer.php'; ?>
