<?php
require_once __DIR__ . '/../src/bootstrap.php';
use VRO\GmailAuth;

$error = $_GET['error'] ?? '';
$code  = $_GET['code']  ?? '';

if ($error) {
    $msg = 'Access denied: ' . htmlspecialchars($error);
} elseif (!$code) {
    $msg = 'No code returned.';
} else {
    try {
        $auth    = new GmailAuth();
        $email   = $auth->exchangeCode($code);
        header('Location: ../public/index.php?account=' . urlencode($email));
        exit;
    } catch (\Throwable $e) {
        $msg = $e->getMessage();
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>OAuth Callback</title>
<link href="https://fonts.googleapis.com/css2?family=Geist+Mono:wght@400;600&family=Geist:wght@400;500&display=swap" rel="stylesheet">
<style>
  :root{--bg:#060810;--bg2:#0d1117;--line:#1c2333;--text:#d1daf0;--muted:#4a576e;--accent:#4f8ef7;--red:#f87171;--mono:'Geist Mono',monospace;--sans:'Geist',sans-serif;}
  *{box-sizing:border-box;margin:0;padding:0;}
  body{background:var(--bg);color:var(--text);font-family:var(--sans);display:flex;align-items:center;justify-content:center;min-height:100vh;padding:24px;}
  .card{background:var(--bg2);border:1px solid var(--line);border-radius:8px;padding:36px;max-width:540px;width:100%;}
  .icon{font-size:32px;margin-bottom:12px;}
  h1{font-size:20px;font-weight:500;margin-bottom:16px;}
  .err{background:rgba(248,113,113,.07);border:1px solid rgba(248,113,113,.2);border-radius:6px;padding:12px;color:var(--red);font-size:13px;margin-bottom:16px;}
  .btn{display:inline-flex;align-items:center;justify-content:center;padding:10px 20px;border-radius:6px;font-family:var(--mono);font-size:12px;font-weight:600;text-decoration:none;margin-top:4px;}
  .btn-primary{background:var(--accent);color:#fff;}
</style>
</head>
<body>
<div class="card">
  <div class="icon">✕</div>
  <h1>Authorization failed</h1>
  <div class="err"><?= $msg ?? 'Unknown error.' ?></div>
  <a href="../public/index.php" class="btn btn-primary">← Back</a>
</div>
</body>
</html>
