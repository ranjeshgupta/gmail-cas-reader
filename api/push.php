<?php
// POST /api/push.php — Push one email or all pending to Redis
require_once __DIR__ . '/../src/bootstrap.php';
use VRO\Storage;

header('Content-Type: application/json');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); echo json_encode(['error' => 'POST only']); exit; }

$body = json_decode(file_get_contents('php://input'), true) ?? [];

try {
    $storage = new Storage();

    // Push single by DB id
    if (!empty($body['id'])) {
        $ok = $storage->repushById((int)$body['id']);
        echo json_encode(['success' => $ok]);
        exit;
    }

    // Push all pending
    if (!empty($body['all_pending'])) {
        $pending = $storage->listEmails(['pushed' => '0']);
        foreach ($pending as $email) {
            $storage->pushToRedis($email);
        }
        echo json_encode(['success' => true, 'pushed' => count($pending)]);
        exit;
    }

    echo json_encode(['success' => false, 'error' => 'Provide id or all_pending']);

} catch (\Throwable $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
