<?php
/**
 * HospiConnect - Header commun (inclus dans toutes les pages)
 * $pageTitle doit être défini avant l'inclusion
 */
$pageTitle = $pageTitle ?? 'HospiConnect';
$user = currentUser();
try { maintenanceQuotidienne(); } catch (Throwable $e) {}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="csrf-token" content="<?= generateCsrfToken() ?>">
  <meta name="polling-interval" content="<?= POLLING_INTERVAL ?>">
  <meta name="app-url" content="<?= APP_URL ?>">
  <title><?= sanitize($pageTitle) ?> — <?= APP_ETABLISSEMENT ?></title>
  <link rel="stylesheet" href="<?= APP_URL ?>/assets/vendor/bootstrap.min.css">
  <link rel="stylesheet" href="<?= APP_URL ?>/assets/vendor/bootstrap-icons.css">
  <link rel="stylesheet" href="<?= APP_URL ?>/assets/css/hospiconnect.css">
  <link rel="manifest" href="<?= APP_URL ?>/manifest.json">
  <meta name="theme-color" content="#1A3A5C">
  <script>try{var t=localStorage.getItem('hc-theme');if(t)document.documentElement.setAttribute('data-bs-theme',t);}catch(e){}</script>
</head>
<body>

<nav class="navbar navbar-expand-lg navbar-dark hc-navbar">
  <div class="container-fluid px-4">
    <a class="navbar-brand d-flex align-items-center gap-2" href="<?= APP_URL ?>/index.php">
      <img src="<?= logoUrl() ?>" alt="Logo" height="38" class="rounded-circle border border-2 border-white">
      <div class="lh-1">
        <div class="fw-bold fs-6"><?= APP_ETABLISSEMENT ?></div>
        <div class="text-white-50" style="font-size:11px"><?= APP_NAME ?> v<?= APP_VERSION ?></div>
      </div>
    </a>

    <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navMain">
      <span class="navbar-toggler-icon"></span>
    </button>

    <div class="collapse navbar-collapse" id="navMain">
      <ul class="navbar-nav me-auto flex-wrap">
        <?php
        $role = $user['role'];
        $uri  = $_SERVER['REQUEST_URI'];
        $isAdm = isAdminRole($role);
        $L = []; // [chemin, icône, libellé, visible]
        if ($isAdm)                    $L[] = ['admin/dashboard', 'speedometer2', 'Tableau de bord', true];
        if ($role === 'medecin_chef')  $L[] = ['medecin/chef', 'clipboard2-data', 'Supervision', true];
        if (!$isAdm && can('accueil.gerer'))   $L[] = ['secretariat/dashboard', 'clipboard2-pulse', 'Accueil', true];
        if (!$isAdm && can('file.appeler'))    $L[] = ['medecin/dashboard', 'heart-pulse', "File d'attente", true];
        if ($role === 'infirmier')             $L[] = ['infirmier/dashboard', 'thermometer-half', 'Soins', moduleActif('triage')];
        $L[] = ['secretariat/patient_search', 'folder2-open', 'Dossiers', can('dossier.voir')];
        $L[] = ['hospit/index', 'hospital', 'Hospitalisation', can('hospit.voir') && moduleActif('hospitalisation')];
        $L[] = ['examens/index', 'eyedropper', 'Examens', can('examens.voir') && moduleActif('examens')];
        $L[] = ['vaccins/index', 'shield-plus', 'Vaccins', can('vaccins.voir') && moduleActif('vaccins')];
        $L[] = ['rdv/index', 'calendar-check', 'Rendez-vous', can('rdv.gerer') && moduleActif('rdv')];
        $L[] = ['caisse/dashboard', 'cash-coin', 'Caisse', can('caisse.gerer') && moduleActif('facturation')];
        $L[] = ['pharmacie/index', 'capsule', 'Pharmacie', can('pharmacie.gerer') && moduleActif('pharmacie')];
        if (!$isAdm) {
            $L[] = ['admin/stats', 'bar-chart', 'Statistiques', can('stats.voir')];
            $L[] = ['admin/finances', 'graph-up-arrow', 'Finances', can('finances.voir') && moduleActif('facturation')];
        }
        if ($role === 'medecin_chef') $L[] = ['admin/users', 'people', 'Équipe', true];
        foreach ($L as [$path, $icon, $label, $on]): if (!$on) continue; ?>
        <li class="nav-item">
          <a class="nav-link <?= strpos($uri, '/' . $path . '.php') !== false ? 'active' : '' ?>" href="<?= APP_URL ?>/modules/<?= $path ?>.php">
            <i class="bi bi-<?= $icon ?> me-1"></i><?= $label ?>
          </a>
        </li>
        <?php endforeach; ?>
        <?php if ($isAdm): ?>
        <li class="nav-item dropdown">
          <a class="nav-link dropdown-toggle <?= strpos($uri, '/admin/') !== false && strpos($uri, 'dashboard') === false ? 'active' : '' ?>" href="#" data-bs-toggle="dropdown"><i class="bi bi-gear me-1"></i>Gestion</a>
          <ul class="dropdown-menu">
            <li><a class="dropdown-item" href="<?= APP_URL ?>/modules/admin/stats.php"><i class="bi bi-bar-chart me-2"></i>Statistiques</a></li>
            <li><a class="dropdown-item" href="<?= APP_URL ?>/modules/admin/finances.php"><i class="bi bi-graph-up-arrow me-2"></i>Finances</a></li>
            <li><hr class="dropdown-divider"></li>
            <li><a class="dropdown-item" href="<?= APP_URL ?>/modules/admin/users.php"><i class="bi bi-people me-2"></i>Utilisateurs</a></li>
            <li><a class="dropdown-item" href="<?= APP_URL ?>/modules/admin/permissions.php"><i class="bi bi-ui-checks me-2"></i>Permissions</a></li>
            <li><a class="dropdown-item" href="<?= APP_URL ?>/modules/admin/services.php"><i class="bi bi-diagram-3 me-2"></i>Services</a></li>
            <li><a class="dropdown-item" href="<?= APP_URL ?>/modules/admin/tarifs.php"><i class="bi bi-tags me-2"></i>Tarifs</a></li>
            <li><a class="dropdown-item" href="<?= APP_URL ?>/modules/hospit/chambres.php"><i class="bi bi-door-closed me-2"></i>Chambres</a></li>
            <li><a class="dropdown-item" href="<?= APP_URL ?>/modules/admin/catalogues.php"><i class="bi bi-journal-medical me-2"></i>Examens &amp; vaccins</a></li>
            <li><hr class="dropdown-divider"></li>
            <li><a class="dropdown-item" href="<?= APP_URL ?>/modules/admin/parametres.php"><i class="bi bi-sliders me-2"></i>Paramètres</a></li>
            <li><a class="dropdown-item" href="<?= APP_URL ?>/modules/admin/sauvegardes.php"><i class="bi bi-database-down me-2"></i>Sauvegardes</a></li>
            <?php if ($role === 'superadmin'): ?>
            <li><a class="dropdown-item text-danger" href="<?= APP_URL ?>/modules/admin/logs.php"><i class="bi bi-journal-text me-2"></i>Journal d'audit</a></li>
            <?php endif; ?>
          </ul>
        </li>
        <?php endif; ?>

        <li class="nav-item">
          <a class="nav-link" href="<?= APP_URL ?>/modules/affichage/salle.php" target="_blank">
            <i class="bi bi-display me-1"></i>Écran salle
          </a>
        </li>
      </ul>

      <div class="d-flex align-items-center gap-3">
        <div class="text-white-50 small d-none d-lg-block">
          <i class="bi bi-clock me-1"></i><span id="hc-clock"></span>
        </div>
        <button class="btn btn-sm btn-outline-light" id="theme-toggle" title="Mode sombre / clair" type="button">
          <i class="bi bi-moon-stars"></i>
        </button>
        <div class="dropdown">
          <button class="btn btn-sm btn-outline-light dropdown-toggle" data-bs-toggle="dropdown">
            <i class="bi bi-person-circle me-1"></i><?= sanitize($user['nom_complet'] ?: $user['login']) ?>
            <span class="badge bg-primary ms-1" style="font-size:10px"><?= sanitize(roleLabel($user['role'])) ?></span>
          </button>
          <ul class="dropdown-menu dropdown-menu-end">
            <li><span class="dropdown-item-text text-muted small"><?= sanitize($user['login']) ?></span></li>
            <li><hr class="dropdown-divider"></li>
            <li><a class="dropdown-item" href="<?= APP_URL ?>/modules/auth/change_password.php"><i class="bi bi-key me-1"></i>Changer mon mot de passe</a></li>
            <li><a class="dropdown-item text-danger" href="<?= APP_URL ?>/modules/auth/logout.php">
              <i class="bi bi-box-arrow-right me-1"></i>Déconnexion
            </a></li>
          </ul>
        </div>
      </div>
    </div>
  </div>
</nav>

<script>window.HC_BASE=<?= json_encode(APP_URL) ?>;window.HC_CSRF=<?= json_encode(generateCsrfToken()) ?>;</script>
<script src="<?= APP_URL ?>/assets/js/hospiconnect.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
  var b = document.getElementById('theme-toggle');
  if (!b) return;
  b.addEventListener('click', function () {
    var cur = document.documentElement.getAttribute('data-bs-theme') === 'dark' ? 'light' : 'dark';
    document.documentElement.setAttribute('data-bs-theme', cur);
    try { localStorage.setItem('hc-theme', cur); } catch (e) {}
  });
});
</script>

<div class="hc-content container-fluid px-4 py-3">
