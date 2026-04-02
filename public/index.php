<?php
require_once __DIR__ . '/../src/bootstrap.php';
use VRO\{GmailAuth, Storage};

// Step 1: resolve account from GET or POST
$account = strtolower(trim($_GET['account'] ?? $_POST['account'] ?? ''));

// If account submitted via POST form, redirect to GET (PRG pattern)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $account) {
    header('Location: index.php?account=' . urlencode($account));
    exit;
}

$auth         = $account ? new GmailAuth($account) : null;
$isAuthed     = $auth && $auth->isAuthenticated();
$authUrl      = $auth ? $auth->getAuthUrl() : null;

$storage      = null;
$storageError = null;
if ($isAuthed) {
    try { $storage = new Storage(); } catch (\Throwable $e) { $storageError = $e->getMessage(); }
}

$stats   = $storage ? $storage->getStats()   : [];
$sources = $storage ? $storage->getSources() : [];

// Filters from GET
$filters = [
    'source' => $_GET['source'] ?? '',
    'pushed' => $_GET['pushed'] ?? '',
    'q'      => $_GET['q']      ?? '',
];
$emails = $storage ? $storage->listEmails(array_filter($filters)) : [];

function fmtSize(int $bytes): string {
    return match(true) {
        $bytes <= 0      => '—',
        $bytes < 1024    => $bytes . ' B',
        $bytes < 1048576 => round($bytes / 1024, 1) . ' KB',
        default          => round($bytes / 1048576, 2) . ' MB',
    };
}
function srcClass(string $s): string {
    return match($s) { 'CAMS' => 'cams', 'KFinTech' => 'kft', 'NSDL' => 'nsdl', 'CDSL' => 'cdsl', default => 'unk' };
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>CAS Email Inbox — Value Research POC</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Geist+Mono:wght@400;500;600&family=Geist:wght@300;400;500;600&display=swap" rel="stylesheet">
<style>
*, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }

:root {
  --bg:       #060810;
  --bg1:      #0d1117;
  --bg2:      #161b27;
  --line:     #1c2333;
  --line2:    #252e42;
  --text:     #d1daf0;
  --muted:    #4a576e;
  --muted2:   #6b7c9a;
  --accent:   #4f8ef7;
  --green:    #22c55e;
  --amber:    #f59e0b;
  --red:      #f87171;
  --purple:   #a78bfa;
  --teal:     #2dd4bf;
  --mono:     'Geist Mono', monospace;
  --sans:     'Geist', sans-serif;
  --r:        6px;
}

body {
  background: var(--bg);
  color: var(--text);
  font-family: var(--sans);
  font-size: 14px;
  line-height: 1.5;
  min-height: 100vh;
}

body::before {
  content: '';
  position: fixed; inset: 0; z-index: 0;
  background-image: radial-gradient(circle, rgba(255,255,255,.04) 1px, transparent 1px);
  background-size: 28px 28px;
  pointer-events: none;
}
.z1 { position: relative; z-index: 1; }

.shell { max-width: 1340px; margin: 0 auto; padding: 0 20px; }

header {
  position: sticky; top: 0; z-index: 50;
  background: rgba(6,8,16,.9); backdrop-filter: blur(12px);
  border-bottom: 1px solid var(--line);
}
.hdr { display: flex; align-items: center; justify-content: space-between; height: 52px; }
.brand { display: flex; align-items: center; gap: 10px; }
.brand-pill {
  background: var(--accent); color: #fff; border-radius: 4px;
  font-family: var(--mono); font-size: 11px; font-weight: 600;
  padding: 2px 8px; letter-spacing: .04em;
}
.brand-name { font-family: var(--mono); font-size: 13px; color: var(--muted2); }
.hdr-right { display: flex; align-items: center; gap: 10px; }

.banner {
  display: flex; align-items: center; justify-content: space-between;
  padding: 10px 16px; border-radius: var(--r); margin: 18px 0;
  font-size: 13px;
}
.banner-ok   { background: rgba(34,197,94,.07); border: 1px solid rgba(34,197,94,.2); color: var(--green); }
.banner-warn { background: rgba(245,158,11,.07); border: 1px solid rgba(245,158,11,.2); color: var(--amber); }
.banner-err  { background: rgba(248,113,113,.07); border: 1px solid rgba(248,113,113,.2); color: var(--red); }

.stats { display: grid; grid-template-columns: repeat(4, 1fr); gap: 10px; margin-bottom: 20px; }
.stat {
  background: var(--bg2); border: 1px solid var(--line);
  border-radius: var(--r); padding: 14px 18px;
}
.stat-l { font-family: var(--mono); font-size: 10px; text-transform: uppercase; letter-spacing: .1em; color: var(--muted); margin-bottom: 8px; }
.stat-v { font-family: var(--mono); font-size: 26px; font-weight: 600; }
.stat-v.blue   { color: var(--accent); }
.stat-v.green  { color: var(--green); }
.stat-v.amber  { color: var(--amber); }
.stat-v.muted  { color: var(--muted2); }

.controls {
  display: flex; align-items: center; gap: 8px;
  flex-wrap: wrap; margin-bottom: 16px;
}
.inp, .sel {
  background: var(--bg2); border: 1px solid var(--line2);
  border-radius: var(--r); color: var(--text);
  padding: 8px 12px; font-family: var(--mono); font-size: 12px;
  outline: none; transition: border-color .15s;
}
.inp:focus, .sel:focus { border-color: var(--accent); }
.inp { width: 220px; }
.sel option { background: var(--bg2); }
.spacer { flex: 1; }

.btn {
  display: inline-flex; align-items: center; gap: 6px;
  padding: 8px 16px; border-radius: var(--r);
  font-family: var(--mono); font-size: 12px; font-weight: 500;
  border: 1px solid; cursor: pointer; text-decoration: none;
  transition: all .15s; white-space: nowrap;
}
.btn-primary { background: var(--accent); color: #fff; border-color: var(--accent); }
.btn-primary:hover { background: #6ba3f9; }
.btn-primary:disabled { opacity: .4; cursor: not-allowed; }
.btn-ghost  { background: transparent; color: var(--muted2); border-color: var(--line2); }
.btn-ghost:hover { border-color: var(--accent); color: var(--accent); }
.btn-sm { padding: 5px 10px; font-size: 11px; }
.btn-push { background: rgba(34,197,94,.08); color: var(--green); border-color: rgba(34,197,94,.25); }
.btn-push:hover { background: rgba(34,197,94,.15); }
.btn-push:disabled { opacity: .35; cursor: not-allowed; }

.table-wrap {
  background: var(--bg1); border: 1px solid var(--line);
  border-radius: var(--r); overflow: hidden;
}
.table-header {
  display: flex; align-items: center; justify-content: space-between;
  padding: 12px 18px; border-bottom: 1px solid var(--line);
}
.table-title { font-family: var(--mono); font-size: 11px; text-transform: uppercase; letter-spacing: .08em; color: var(--muted); }
table { width: 100%; border-collapse: collapse; }
th {
  text-align: left; font-family: var(--mono); font-size: 10px;
  text-transform: uppercase; letter-spacing: .08em; color: var(--muted);
  padding: 10px 16px; border-bottom: 1px solid var(--line);
  white-space: nowrap; font-weight: 500;
}
td { padding: 10px 16px; border-bottom: 1px solid rgba(28,35,51,.8); vertical-align: middle; }
tr:last-child td { border-bottom: none; }
tr:hover td { background: rgba(255,255,255,.012); }

.mono { font-family: var(--mono); }
.text-muted { color: var(--muted2); }
.text-sm { font-size: 12px; }
.trunc { max-width: 280px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }

.src {
  display: inline-block; padding: 2px 8px; border-radius: 3px;
  font-family: var(--mono); font-size: 10px; font-weight: 500; letter-spacing: .03em;
}
.src.cams { background: rgba(79,142,247,.12); color: #7aaff9; }
.src.kft  { background: rgba(167,139,250,.12); color: #b8a4fb; }
.src.nsdl { background: rgba(45,212,191,.12);  color: #5ed8c8; }
.src.cdsl { background: rgba(245,158,11,.12);  color: #fbbf24; }
.src.unk  { background: rgba(74,87,110,.12);   color: var(--muted2); }

.pushed-yes { color: var(--green); font-family: var(--mono); font-size: 11px; }
.pushed-no  { color: var(--muted); font-family: var(--mono); font-size: 11px; }

.att {
  display: inline-flex; align-items: center; gap: 5px;
  background: rgba(255,255,255,.04); border: 1px solid var(--line2);
  border-radius: 4px; padding: 3px 8px;
  font-family: var(--mono); font-size: 11px; color: var(--muted2);
  max-width: 220px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;
}
.att-icon { font-size: 13px; }

#toast {
  position: fixed; bottom: 20px; right: 20px; z-index: 999;
  background: var(--bg2); border: 1px solid var(--line2);
  border-radius: var(--r); padding: 12px 18px;
  display: none; align-items: center; gap: 10px;
  font-family: var(--mono); font-size: 12px;
  box-shadow: 0 8px 24px rgba(0,0,0,.6);
}
.spin { width: 13px; height: 13px; border: 2px solid var(--line2); border-top-color: var(--accent); border-radius: 50%; animation: spin .5s linear infinite; }
@keyframes spin { to { transform: rotate(360deg); } }

#result-box {
  background: var(--bg2); border: 1px solid var(--line);
  border-radius: var(--r); padding: 14px 16px; margin-bottom: 16px;
  font-family: var(--mono); font-size: 12px; line-height: 1.8;
  display: none;
}
.r-ok  { color: var(--green); }
.r-err { color: var(--red); }

.empty { text-align: center; padding: 60px 20px; color: var(--muted); font-family: var(--mono); font-size: 13px; }
.empty-icon { font-size: 28px; margin-bottom: 10px; opacity: .4; }

@media(max-width:900px) { .stats { grid-template-columns: repeat(2,1fr); } }
</style>
</head>
<body>
<div class="z1">

<header>
  <div class="shell hdr">
    <div class="brand">
      <div class="brand-pill">VRO</div>
      <span class="brand-name">CAS Email Ingestion — POC</span>
    </div>
    <div class="hdr-right">
      <?php if ($account): ?>
        <span style="font-family:var(--mono);font-size:11px;color:var(--muted2)"><?= htmlspecialchars($account) ?></span>
        <?php if ($isAuthed): ?>
          <span style="font-family:var(--mono);font-size:11px;color:var(--green)">● authorized</span>
        <?php else: ?>
          <span style="font-family:var(--mono);font-size:11px;color:var(--amber)">● not authorized</span>
        <?php endif; ?>
        <a href="index.php" class="btn btn-ghost btn-sm">✕ change</a>
      <?php endif; ?>
    </div>
  </div>
</header>

<main class="shell" style="padding-top:20px">

  <?php if (!$account): ?>
  <!-- Step 1: no account entered yet -->
  <div style="display:flex;align-items:center;justify-content:center;min-height:60vh;">
    <div style="background:var(--bg2);border:1px solid var(--line);border-radius:8px;padding:40px;max-width:420px;width:100%;text-align:center;">
      <div style="font-family:var(--mono);font-size:11px;text-transform:uppercase;letter-spacing:.1em;color:var(--muted);margin-bottom:16px;">Step 1 of 2</div>
      <h2 style="font-size:18px;font-weight:500;margin-bottom:8px;">Enter Gmail Account</h2>
      <p style="font-size:13px;color:var(--muted2);margin-bottom:24px;">Enter the Gmail address to fetch CAS emails from.</p>
      <form method="POST" action="index.php" style="display:flex;flex-direction:column;gap:12px;">
        <input type="email" name="account" class="inp" style="width:100%;text-align:center;" placeholder="you@gmail.com" required autofocus>
        <button type="submit" class="btn btn-primary" style="justify-content:center;">Continue →</button>
      </form>
    </div>
  </div>
  <?php elseif (!$isAuthed): ?>
  <!-- Step 2: account known but not authorized -->
  <div style="display:flex;align-items:center;justify-content:center;min-height:60vh;">
    <div style="background:var(--bg2);border:1px solid var(--line);border-radius:8px;padding:40px;max-width:420px;width:100%;text-align:center;">
      <div style="font-family:var(--mono);font-size:11px;text-transform:uppercase;letter-spacing:.1em;color:var(--muted);margin-bottom:16px;">Step 2 of 2</div>
      <h2 style="font-size:18px;font-weight:500;margin-bottom:8px;">Authorize Gmail Access</h2>
      <p style="font-size:13px;color:var(--muted2);margin-bottom:6px;">
        <span style="font-family:var(--mono);color:var(--accent);"><?= htmlspecialchars($account) ?></span>
      </p>
      <p style="font-size:13px;color:var(--muted2);margin-bottom:24px;">has not been authorized yet. Click below to grant read-only Gmail access.</p>
      <a href="<?= htmlspecialchars($authUrl) ?>" class="btn btn-primary" style="justify-content:center;display:flex;">→ Authorize with Google</a>
      <a href="index.php" class="btn btn-ghost" style="justify-content:center;display:flex;margin-top:8px;">← Use a different account</a>
    </div>
  </div>
  <?php else: ?>
  <!-- Authorized: show dashboard -->
  <?php if ($storageError): ?>
  <div class="banner banner-err">✕ Redis Error: <?= htmlspecialchars($storageError) ?> — Check Redis is running and REDIS_HOST/REDIS_PORT in <code style="background:rgba(0,0,0,.3);padding:1px 6px;border-radius:3px">.env</code></div>
  <?php endif; ?>

  <div class="stats">
    <div class="stat">
      <div class="stat-l">Total Emails</div>
      <div class="stat-v blue"><?= $stats['total'] ?? 0 ?></div>
    </div>
    <div class="stat">
      <div class="stat-l">Pushed to Redis</div>
      <div class="stat-v green"><?= $stats['pushed'] ?? 0 ?></div>
    </div>
    <div class="stat">
      <div class="stat-l">Pending Push</div>
      <div class="stat-v amber"><?= max(0, ($stats['total'] ?? 0) - ($stats['pushed'] ?? 0)) ?></div>
    </div>
    <div class="stat">
      <div class="stat-l">Redis Queue Depth</div>
      <div class="stat-v muted" id="stat-queue"><?= $stats['queue_depth'] ?? 0 ?></div>
    </div>
  </div>

  <div id="result-box"></div>

  <div class="controls">
    <form method="GET" style="display:contents">
      <input type="text" class="inp" name="q" value="<?= htmlspecialchars($filters['q']) ?>" placeholder="Search subject / from…">
      <select class="sel" name="source" onchange="this.form.submit()">
        <option value="">All Sources</option>
        <?php foreach ($sources as $src): ?>
        <option value="<?= htmlspecialchars($src) ?>" <?= $filters['source'] === $src ? 'selected' : '' ?>><?= htmlspecialchars($src) ?></option>
        <?php endforeach; ?>
      </select>
      <select class="sel" name="pushed" onchange="this.form.submit()">
        <option value="">All Status</option>
        <option value="0" <?= $filters['pushed'] === '0' ? 'selected' : '' ?>>Not Pushed</option>
        <option value="1" <?= $filters['pushed'] === '1' ? 'selected' : '' ?>>Pushed</option>
      </select>
      <button type="submit" class="btn btn-ghost btn-sm">Filter</button>
      <?php if (array_filter($filters)): ?>
      <a href="index.php" class="btn btn-ghost btn-sm">✕ Clear</a>
      <?php endif; ?>
    </form>

    <div class="spacer"></div>

    <select class="sel" id="fetchDays">
      <option value="7">Last 7 days</option>
      <option value="14">Last 14 days</option>
      <option value="30" selected>Last 30 days</option>
      <option value="90">Last 90 days</option>
      <option value="120">Last 120 days</option>
      <option value="150">Last 150 days</option>
      <option value="180">Last 180 days</option>
      <option value="365">Last 365 days</option>
    </select>
    <button class="btn btn-primary" id="fetchBtn" onclick="triggerFetch()" <?= !$auth->isAuthenticated() || $storageError ? 'disabled' : '' ?>>
      ↓ Fetch Emails
    </button>
    <button class="btn btn-push btn-sm" onclick="pushAllPending()" title="Push all un-pushed emails to Redis">
      ↑ Push All Pending
    </button>
  </div>

  <div class="table-wrap">
    <div class="table-header">
      <span class="table-title"><?= count($emails) ?> email<?= count($emails) !== 1 ? 's' : '' ?></span>
      <span style="font-family:var(--mono);font-size:11px;color:var(--muted)">Queue key: <?= htmlspecialchars($_ENV['REDIS_QUEUE_KEY'] ?? 'portfolio:cas:queue') ?></span>
    </div>

    <?php if (empty($emails)): ?>
    <div class="empty">
      <div class="empty-icon">📭</div>
      No emails yet. Click <strong>Fetch Emails</strong> to pull from Gmail.
    </div>
    <?php else: ?>
    <div style="overflow-x:auto">
    <table>
      <thead>
        <tr>
          <th>#</th>
          <th>Source</th>
          <th>From</th>
          <th>Subject</th>
          <th>Attachment</th>
          <th>Size</th>
          <th>Date</th>
          <th>Redis</th>
          <th></th>
        </tr>
      </thead>
      <tbody id="emailRows">
      <?php foreach ($emails as $i => $row): ?>
        <tr id="row-<?= $row['id'] ?>">
          <td class="mono text-muted text-sm"><?= $i + 1 ?></td>
          <td><span class="src <?= srcClass($row['source']) ?>"><?= htmlspecialchars($row['source']) ?></span></td>
          <td class="mono text-sm trunc" title="<?= htmlspecialchars($row['from_email']) ?>" style="max-width:180px"><?= htmlspecialchars($row['from_email']) ?></td>
          <td class="trunc" title="<?= htmlspecialchars($row['subject']) ?>"><?= htmlspecialchars($row['subject']) ?></td>
          <td>
            <?php if ($row['attachment_name']): ?>
            <span class="att" title="<?= htmlspecialchars($row['attachment_name']) ?>">
              <span class="att-icon">📎</span><?= htmlspecialchars($row['attachment_name']) ?>
            </span>
            <?php else: ?>
            <span class="text-muted mono text-sm">—</span>
            <?php endif; ?>
          </td>
          <td class="mono text-sm text-muted"><?= fmtSize((int)$row['attachment_size']) ?></td>
          <td class="mono text-sm text-muted" style="white-space:nowrap"><?= $row['email_date'] ? date('d M Y', strtotime($row['email_date'])) : '—' ?></td>
          <td>
            <?php if ($row['redis_pushed']): ?>
            <span class="pushed-yes">✓ pushed</span>
            <?php else: ?>
            <span class="pushed-no">–</span>
            <?php endif; ?>
          </td>
          <td>
            <?php if (!$row['redis_pushed']): ?>
            <button class="btn btn-push btn-sm" onclick="pushOne(<?= $row['id'] ?>, this)" title="Push to Redis queue">↑</button>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
    </div>
    <?php endif; ?>
  </div>

  <?php endif; // end isAuthed ?>

</main>
</div>

<div id="toast"><div class="spin"></div><span id="toast-msg">Fetching…</span></div>

<script>
function showToast(msg) {
  document.getElementById('toast-msg').textContent = msg;
  document.getElementById('toast').style.display = 'flex';
}
function hideToast() { document.getElementById('toast').style.display = 'none'; }

function showResult(isOk, msg) {
  const b    = document.getElementById('result-box');
  const span = document.createElement('span');
  span.className   = isOk ? 'r-ok' : 'r-err';
  span.textContent = msg;
  b.replaceChildren(span);
  b.style.display = 'block';
}

function triggerFetch() {
  const btn  = document.getElementById('fetchBtn');
  const days = document.getElementById('fetchDays').value;
  btn.disabled = true;
  showToast('Fetching emails from Gmail…');

  fetch('../api/fetch.php', {
    method: 'POST',
    headers: {'Content-Type': 'application/json'},
    body: JSON.stringify({ days: parseInt(days), account: <?= json_encode($account) ?> })
  })
  .then(r => r.json())
  .then(d => {
    hideToast();
    btn.disabled = false;
    if (d.success) {
      showResult(true, `✓ Done — new: ${d.new_count}, duplicate: ${d.skip_count}, pushed to Redis: ${d.push_count}`);
      setTimeout(() => location.reload(), 1200);
    } else {
      showResult(false, `✕ ${d.error}`);
    }
  })
  .catch(e => { hideToast(); btn.disabled = false; showResult(false, `✕ ${e.message}`); });
}

function pushOne(id, btn) {
  btn.disabled = true;
  fetch('../api/push.php', {
    method: 'POST',
    headers: {'Content-Type': 'application/json'},
    body: JSON.stringify({ id })
  })
  .then(r => r.json())
  .then(d => {
    if (d.success) {
      const td = btn.closest('td');
      const pushed = document.createElement('span');
      pushed.className   = 'pushed-yes';
      pushed.textContent = '✓ pushed';
      td.previousElementSibling.replaceChildren(pushed);
      td.replaceChildren();
      document.getElementById('stat-queue').textContent =
        parseInt(document.getElementById('stat-queue').textContent) + 1;
    } else {
      btn.disabled = false;
      alert('Push failed: ' + d.error);
    }
  });
}

function pushAllPending() {
  if (!confirm('Push all un-pushed emails to Redis queue?')) return;
  showToast('Pushing to Redis…');
  fetch('../api/push.php', {
    method: 'POST',
    headers: {'Content-Type': 'application/json'},
    body: JSON.stringify({ all_pending: true })
  })
  .then(r => r.json())
  .then(d => {
    hideToast();
    if (d.success) {
      showResult(true, `✓ Pushed ${d.pushed} email(s) to Redis queue.`);
      setTimeout(() => location.reload(), 1000);
    } else {
      showResult(false, `✕ ${d.error}`);
    }
  })
  .catch(e => { hideToast(); showResult(false, `✕ ${e.message}`); });
}
</script>
</body>
</html>
