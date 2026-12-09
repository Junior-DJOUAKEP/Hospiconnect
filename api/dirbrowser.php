<?php
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';
header('Content-Type: application/json; charset=utf-8');
if (!isLoggedIn() || !isAdminRole()) { http_response_code(403); echo '{"error":"forbidden"}'; exit; }
if ($_SERVER['REQUEST_METHOD'] === 'POST') { // créer un sous-dossier
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) { http_response_code(403); echo '{"error":"csrf"}'; exit; }
    $p = $_POST['path'] ?? ''; $n = preg_replace('/[^\w\-. ]/u', '', trim($_POST['name'] ?? ''));
    if ($n === '' || !is_dir($p) || !@mkdir($p . DIRECTORY_SEPARATOR . $n, 0775)) { echo '{"error":"Création impossible"}'; exit; }
    $_GET['path'] = $p . DIRECTORY_SEPARATOR . $n;
}
echo json_encode(listDirs($_GET['path'] ?? ''), JSON_UNESCAPED_UNICODE);
