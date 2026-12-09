<?php
require_once __DIR__ . '/../../includes/config.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/functions.php';
requireAuth(['admin', 'superadmin', 'medecin_chef']);
$db = getDB(); $edit = editableRoles(); $msg = '';
$cols = ['medecin_chef', 'medecin', 'infirmier', 'secretaire'];
$catalog = permCatalog();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && verifyCsrfToken($_POST['csrf_token'] ?? '')) {
    $a = $_POST['action'] ?? '';
    if ($a === 'save') {
        foreach ($edit as $r) {
            $db->prepare('DELETE FROM permissions WHERE role=?')->execute([$r]);
            $ins = $db->prepare('INSERT INTO permissions (role, perm) VALUES (?,?)');
            foreach ($catalog as $k => $_) if (!empty($_POST['p'][$r][$k])) $ins->execute([$r, $k]);
        }
        auditLog('MODIF_PERMISSIONS', null, 'permissions', ['roles' => $edit]); $msg = 'Permissions enregistrées.';
    } elseif ($a === 'defaut' && in_array($_POST['role'] ?? '', $edit, true)) {
        $r = $_POST['role']; $db->prepare('DELETE FROM permissions WHERE role=?')->execute([$r]);
        $ins = $db->prepare('INSERT INTO permissions (role, perm) VALUES (?,?)'); foreach (defaultPerms($r) as $p) $ins->execute([$r, $p]);
        auditLog('PERMISSIONS_DEFAUT', null, 'permissions', ['role' => $r]); $msg = 'Valeurs par défaut rétablies pour « ' . roleLabel($r) . ' ».';
    }
}
$has = [];
foreach ($db->query('SELECT role, perm FROM permissions') as $r) $has[$r['role']][$r['perm']] = true;
$csrf = generateCsrfToken(); $pageTitle = 'Permissions';
require_once INCLUDES_PATH . '/header.php';
?>
<div class="d-flex align-items-center gap-2 mb-3 flex-wrap"><h4 class="mb-0 fw-bold" style="color:var(--hc-blue-dark)"><i class="bi bi-ui-checks me-2"></i>Matrice des permissions</h4></div>
<?php if ($msg): ?><div class="alert alert-success py-2"><?= sanitize($msg) ?></div><?php endif; ?>
<div class="alert alert-info py-2 small">Cochez ce que chaque profil a le droit de faire. Les <strong>administrateurs</strong> ont tous les droits (non modifiable).
<?= $isAdm = isAdminRole() ? '' : 'En tant que médecin chef, vous pouvez régler les profils <strong>Médecin</strong> et <strong>Infirmier</strong> uniquement.' ?></div>
<form method="POST"><input type="hidden" name="csrf_token" value="<?= $csrf ?>"><input type="hidden" name="action" value="save">
<div class="hc-card"><div class="table-responsive"><table class="table table-hc table-sm align-middle mb-0">
<thead><tr><th>Droit</th><?php foreach ($cols as $c): ?><th class="text-center"><?= sanitize(roleLabel($c)) ?><?php if (in_array($c, $edit, true)): ?><br>
<button class="btn btn-link btn-sm p-0" style="font-size:11px" name="action" value="defaut" onclick="this.form.insertAdjacentHTML('beforeend','<input type=hidden name=role value=<?= $c ?>>');return confirm('Rétablir les valeurs par défaut ?')">par défaut</button><?php endif; ?></th><?php endforeach; ?>
<th class="text-center text-muted">Admin</th></tr></thead><tbody>
<?php $g = ''; foreach ($catalog as $k => [$grp, $lbl]): if ($grp !== $g): $g = $grp; ?><tr class="table-light"><td colspan="6" class="fw-bold small text-uppercase"><?= sanitize($g) ?></td></tr><?php endif; ?>
<tr><td><?= sanitize($lbl) ?></td>
<?php foreach ($cols as $c): $ed = in_array($c, $edit, true); ?><td class="text-center"><input type="checkbox" class="form-check-input" name="p[<?= $c ?>][<?= $k ?>]" value="1" <?= !empty($has[$c][$k]) ? 'checked' : '' ?> <?= $ed ? '' : 'disabled' ?>></td><?php endforeach; ?>
<td class="text-center text-success"><i class="bi bi-check-lg"></i></td></tr>
<?php endforeach; ?></tbody></table></div></div>
<?php if ($edit): ?><button class="btn btn-hc-primary mt-3"><i class="bi bi-save me-1"></i>Enregistrer les permissions</button><?php endif; ?>
</form>
<?php require_once INCLUDES_PATH . '/footer.php'; ?>
