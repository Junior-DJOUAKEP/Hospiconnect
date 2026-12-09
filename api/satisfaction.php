<?php
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';
header('Content-Type: application/json');
$in = json_decode(file_get_contents('php://input'), true) ?? [];
$tok = preg_replace('/[^a-f0-9]/', '', $in['t'] ?? ''); $note = (int)($in['note'] ?? 0);
if ($tok === '' || $note < 1 || $note > 5 || !moduleActif('satisfaction')) { http_response_code(400); echo json_encode(['error' => 'invalide']); exit; }
$db = getDB();
$st = $db->prepare("SELECT id FROM tickets WHERE token_suivi=? AND statut_ticket='termine'"); $st->execute([$tok]); $id = $st->fetchColumn();
if (!$id) { http_response_code(404); echo json_encode(['error' => 'introuvable']); exit; }
$db->prepare('INSERT IGNORE INTO satisfaction (ticket_id,note,commentaire) VALUES (?,?,?)')->execute([$id, $note, mb_substr(trim($in['commentaire'] ?? ''), 0, 500) ?: null]);
echo json_encode(['success' => true]);
