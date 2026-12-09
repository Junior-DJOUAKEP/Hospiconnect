<?php
require_once __DIR__ . '/../../includes/config.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/functions.php';
requireAuth(['admin', 'superadmin']);
$st = getDB()->prepare('SELECT * FROM sauvegardes WHERE id=?'); $st->execute([(int)($_GET['id'] ?? 0)]); $b = $st->fetch();
if (!$b || !is_file($b['fichier'])) { http_response_code(404); exit('Fichier introuvable.'); }
if ($b['type'] === 'logs_pdf' && ($_SESSION['role'] ?? '') !== 'superadmin') { http_response_code(403); exit('Réservé au super administrateur.'); }
auditLog('TELECHARGEMENT_SAUVEGARDE', (int)$b['id'], 'sauvegardes');
$pdf = str_ends_with($b['fichier'], '.pdf');
header('Content-Type: ' . ($pdf ? 'application/pdf' : 'application/octet-stream'));
header('Content-Disposition: attachment; filename="' . basename($b['fichier']) . '"');
header('Content-Length: ' . filesize($b['fichier']));
readfile($b['fichier']);
