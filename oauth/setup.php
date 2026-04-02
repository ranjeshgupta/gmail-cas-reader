<?php
require_once __DIR__ . '/../src/bootstrap.php';
use VRO\GmailAuth;
$auth = new GmailAuth();
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Gmail OAuth Setup</title>
<link href="https://fonts.googleapis.com/css2?family=Geist+Mono:wght@400;600&family=Geist:wght@400;500&display=swap" rel="stylesheet">
<style>
  :root{--bg:#060810;--bg2:#0d1117;--line:#1c2333;--text:#d1daf0;--muted:#4a576e;--accent:#4f8ef7;--green:#22c55e;--amber:#f59e0b;--mono:'Geist Mono',monospace;--sans:'Geist',sans-serif;}
  *{box-sizing:border-box;margin:0;padding:0;}
  body{background:var(--bg);color:var(--text);font-family:var(--sans);display:flex;align-items:center;justify-content:center;min-height:100vh;padding:24px;}
  .card{background:var(--bg2);border:1px solid var(--line);border-radius:8px;padding:36px;max-width:500px;width:100%;}
  .pill{background:var(--accent);color:#fff;border-radius:4px;font-family:var(--mono);font-size:11px;font-weight:600;padding:2px 8px;display:inline-block;margin-bottom:20px;}
  h1{font-size:20px;font-weight:500;margin-bottom:6px;}
  p{color:var(--muted);font-size:13px;margin-bottom:24px;}
  .steps{list-style:none;counter-reset:s;margin-bottom:24px;}
  .steps li{counter-increment:s;display:flex;gap:12px;padding:11px 0;border-bottom:1px solid var(--line);font-size:13px;}
  .steps li:last-child{border:none;}
  .steps li::before{content:counter(s);min-width:22px;height:22px;background:rgba(79,142,247,.12);color:var(--accent);border-radius:50%;display:flex;align-items:center;justify-content:center;font-family:var(--mono);font-size:11px;font-weight:600;flex-shrink:0;}
  code{background:rgba(79,142,247,.1);border-radius:3px;padding:1px 6px;font-family:var(--mono);font-size:12px;color:var(--accent);word-break:break-all;}
  .btn{display:flex;align-items:center;justify-content:center;gap:8px;padding:11px 20px;border-radius:6px;font-family:var(--mono);font-size:12px;font-weight:600;text-decoration:none;margin-top:8px;}
  .btn-primary{background:var(--accent);color:#fff;border:none;}
  .btn-ghost{background:transparent;color:var(--muted);border:1px solid var(--line);}
  .ok{background:rgba(34,197,94,.07);border:1px solid rgba(34,197,94,.2);border-radius:6px;padding:12px;color:var(--green);font-size:13px;margin-bottom:18px;}
</style>
</head>
<body>
<div class="card">
  <div class="pill">VRO / CAS POC</div>
  <h1>Gmail OAuth2 Setup</h1>
  <p>One-time setup to authorize Gmail read access.</p>

  <?php if ($auth->isAuthenticated()): ?>
  <div class="ok">✓ Already authenticated. Re-authorize below to rotate credentials.</div>
  <?php endif; ?>

  <ol class="steps">
    <li>Open <strong>console.cloud.google.com</strong> → APIs &amp; Services → Credentials</li>
    <li>Create <strong>OAuth 2.0 Client ID</strong> (Web Application)</li>
    <li>Add Authorized Redirect URI:<br><code><?= htmlspecialchars(rtrim($_ENV['APP_URL'] ?? 'http://localhost:8080', '/') . '/oauth/callback.php') ?></code></li>
    <li>Enable the <strong>Gmail API</strong> for the project</li>
    <li>Fill <code>GMAIL_CLIENT_ID</code> &amp; <code>GMAIL_CLIENT_SECRET</code> in <code>.env</code></li>
    <li>Click below to authorize</li>
  </ol>

  <a href="<?= htmlspecialchars($auth->getAuthUrl()) ?>" class="btn btn-primary">→ Authorize Gmail Access</a>
  <a href="../public/index.php" class="btn btn-ghost">← Back to Dashboard</a>
</div>
</body>
</html>
