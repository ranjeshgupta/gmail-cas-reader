<?php
// POST /api/fetch.php — Fetch emails from Gmail, store in CSV, push to Redis
require_once __DIR__ . '/../src/bootstrap.php';
use VRO\{GmailAuth, EmailFetcher, Storage};

header('Content-Type: application/json');
set_time_limit(120);
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); echo json_encode(['error' => 'POST only']); exit; }

$body    = json_decode(file_get_contents('php://input'), true) ?? [];
$days    = max(1, min(365, (int)($body['days'] ?? 30)));
$account = trim($body['account'] ?? '');

try {
    $gmail   = (new GmailAuth($account))->getService();
    $fetcher = new EmailFetcher($gmail);
    $storage = new Storage();

    $emails   = $fetcher->fetch($days);
    $newCount = $skipCount = $pushCount = 0;

    foreach ($emails as $email) {
        $isNew = $storage->upsertEmail($email);
        if ($isNew) {
            $newCount++;
            $storage->pushToRedis($email);
            $pushCount++;
        } else {
            $skipCount++;
        }
    }

    echo json_encode([
        'success'    => true,
        'new_count'  => $newCount,
        'skip_count' => $skipCount,
        'push_count' => $pushCount,
        'total'      => count($emails),
    ]);

} catch (\Throwable $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
