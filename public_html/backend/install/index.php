<?php
// Web installer + upgrader. Delete the install folder after setup on a live server.
require __DIR__ . '/lib.php';
$root = dirname(__DIR__);
$cfgFile = "$root/api/config/config.php";
$installed = is_file($cfgFile);
$checks = [
    'PHP 8.0 or newer' => version_compare(PHP_VERSION, '8.0.0', '>='),
    'PDO MySQL extension' => extension_loaded('pdo_mysql'),
    'api/config is writable' => is_writable("$root/api/config"),
    'uploads folder is writable' => is_writable("$root/uploads"),
    'GD (image resize, optional)' => function_exists('imagecreatefromstring'),
];
$msg = null; $err = null; $log = [];
// CSRF token for the install / upgrade form
session_name('leadcrm_install');
session_start(['cookie_httponly' => true, 'cookie_samesite' => 'Strict']);
if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(16));
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (!hash_equals($_SESSION['csrf'], (string)($_POST['csrf'] ?? ''))) throw new RuntimeException('The form expired. Reload the page and try again.');
        if ($installed) {
            $c = require $cfgFile;
            $pdo = inst_connect($c, false);
            $log = array_merge(inst_run_schema($pdo, $c['driver']), inst_migrate($pdo, $c['driver']));
            $msg = $log ? 'Database upgraded.' : 'Database is already up to date.';
        } else {
            $c = ['driver' => ($_POST['driver'] ?? 'mysql') === 'sqlite' ? 'sqlite' : 'mysql'];
            if ($c['driver'] === 'sqlite') $c['path'] = "$root/api/config/lead-crm.sqlite";
            else $c += ['host' => trim($_POST['host'] ?: '127.0.0.1'), 'port' => (int)($_POST['port'] ?: 3306), 'user' => trim($_POST['user'] ?? ''), 'pass' => (string)($_POST['pass'] ?? ''), 'name' => trim($_POST['name'] ?: 'lead_crm')];
            $email = strtolower(trim($_POST['admin_email'] ?? ''));
            $pass = (string)($_POST['admin_pass'] ?? '');
            $aname = trim(preg_replace('/\s+/u', ' ', (string)($_POST['admin_name'] ?? '')));
            if ($c['driver'] === 'mysql' && ($c['port'] < 1 || $c['port'] > 65535)) throw new RuntimeException('Port must be a number from 1 to 65535.');
            if ($aname !== '' && (mb_strlen($aname) > 50 || !preg_match("/^[\\p{L}\\p{M}][\\p{L}\\p{M}\\s.'’\\-]*$/u", $aname))) throw new RuntimeException('Admin name: up to 50 letters, spaces, dots, apostrophes or hyphens.');
            if (strlen($email) > 100 || !filter_var($email, FILTER_VALIDATE_EMAIL)) throw new RuntimeException('Enter a valid admin email (up to 100 characters).');
            if (strlen($pass) < 6 || strlen($pass) > 72 || trim($pass) === '') throw new RuntimeException('Admin password must be 6 to 72 characters.');
            $pdo = inst_connect($c, !empty($_POST['create_db']) || $c['driver'] === 'sqlite');
            inst_run_schema($pdo, $c['driver']);
            inst_migrate($pdo, $c['driver']);
            inst_seed($pdo);
            inst_create_admin($pdo, $aname ?: 'Super admin', $email, $pass);
            inst_write_config($c);
            $installed = true;
            $msg = 'Installed. You can sign in now.';
        }
    } catch (Throwable $e) { $err = $e->getMessage(); }
}
$h = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES);
?><!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex">
<title>Install Lead CRM</title>
<style>
:root{color-scheme:light dark;--bg:#f5f5f7;--card:#fff;--ink:#1d1d1f;--mut:#6e6e73;--line:rgba(0,0,0,.1);--acc:#0066cc}
@media (prefers-color-scheme:dark){:root{--bg:#000;--card:#1c1c1e;--ink:#f5f5f7;--mut:#a1a1a6;--line:rgba(255,255,255,.14);--acc:#2997ff}}
*{box-sizing:border-box}body{margin:0;font:16px/1.5 -apple-system,BlinkMacSystemFont,"SF Pro Text","Segoe UI",system-ui,sans-serif;background:var(--bg);color:var(--ink);display:grid;place-items:center;min-height:100vh;padding:24px}
main{width:100%;max-width:520px;background:var(--card);border-radius:22px;padding:32px;box-shadow:0 1px 2px rgba(0,0,0,.04),0 12px 40px rgba(0,0,0,.08)}
h1{font-size:28px;letter-spacing:-.02em;margin:0 0 4px}p{color:var(--mut);margin:0 0 20px}
label{display:block;font-size:13px;font-weight:600;margin:14px 0 6px}input,select{width:100%;height:44px;border:1px solid var(--line);border-radius:12px;padding:0 12px;font:inherit;background:transparent;color:inherit}
.row{display:grid;grid-template-columns:2fr 1fr;gap:12px}button{margin-top:22px;width:100%;height:48px;border:0;border-radius:14px;background:var(--acc);color:#fff;font:600 16px/1 inherit;cursor:pointer}
ul{list-style:none;padding:0;margin:0 0 8px}li{display:flex;justify-content:space-between;padding:6px 0;border-bottom:1px solid var(--line);font-size:14px}
.ok{color:#1f8a4c}.no{color:#c2352b}.msg{padding:12px 14px;border-radius:12px;margin:12px 0;font-size:14px}.good{background:rgba(31,138,76,.12)}.bad{background:rgba(194,53,43,.12)}
a{color:var(--acc);font-weight:600}h2{font-size:15px;margin:22px 0 0}.chk{display:flex;gap:8px;align-items:center;margin-top:12px;font-size:14px}.chk input{width:auto;height:auto}
.pw{position:relative}.pw input{padding-right:48px}.pw .eye{position:absolute;right:4px;top:50%;transform:translateY(-50%);margin:0;width:38px;height:38px;border-radius:10px;background:transparent;color:var(--mut);display:grid;place-items:center;font:inherit}
.pw .eye:hover{color:var(--ink);background:var(--line)}.pw .eye:focus-visible{outline:2px solid var(--acc);outline-offset:1px}.pw .eye svg{width:18px;height:18px}.pw .eye[aria-pressed=true]{color:var(--acc)}
.pw input::-ms-reveal{display:none}
</style></head><body><main>
<h1><?= $installed ? 'Lead CRM' : 'Install Lead CRM' ?></h1>
<p><?= $installed ? 'The app is installed. Run the upgrade after you copy new files over an older version.' : 'Connect your MySQL database and create the super admin.' ?></p>
<ul><?php foreach ($checks as $k => $v): ?><li><span><?= $h($k) ?></span><span class="<?= $v ? 'ok' : 'no' ?>"><?= $v ? 'Ready' : 'Missing' ?></span></li><?php endforeach ?></ul>
<?php if ($msg): ?><div class="msg good"><?= $h($msg) ?><?php if ($log): ?><br><?= implode('<br>', array_map($h, $log)) ?><?php endif ?> <a href="../">Open the app</a></div><?php endif ?>
<?php if ($err): ?><div class="msg bad"><?= $h($err) ?></div><?php endif ?>
<form method="post"><input type="hidden" name="csrf" value="<?= $h($_SESSION['csrf']) ?>">
<?php if ($installed): ?>
  <button type="submit">Run upgrade</button>
<?php else: ?>
  <input type="hidden" name="driver" value="mysql">
  <h2>Database</h2>
  <div class="row"><div><label for="host">Host</label><input id="host" name="host" value="127.0.0.1"></div><div><label for="port">Port</label><input id="port" name="port" value="3306" inputmode="numeric" maxlength="5" pattern="[0-9]{1,5}"></div></div>
  <label for="name">Database name</label><input id="name" name="name" value="lead_crm">
  <div class="row"><div><label for="user">User</label><input id="user" name="user" value="root" autocomplete="off"></div><div><label for="pass">Password</label><div class="pw"><input id="pass" name="pass" type="password" autocomplete="off" maxlength="200"><button type="button" class="eye" aria-controls="pass" aria-pressed="false" aria-label="Show password"></button></div></div></div>
  <label class="chk"><input type="checkbox" name="create_db" value="1" checked> Create the database if it does not exist</label>
  <h2>Super admin</h2>
  <label for="an">Name</label><input id="an" name="admin_name" value="Super admin" maxlength="50">
  <label for="ae">Email</label><input id="ae" name="admin_email" type="email" maxlength="100" required>
  <label for="ap">Password</label><div class="pw"><input id="ap" name="admin_pass" type="password" minlength="6" maxlength="72" autocomplete="new-password" required><button type="button" class="eye" aria-controls="ap" aria-pressed="false" aria-label="Show password"></button></div>
  <button type="submit">Install</button>
<?php endif ?>
</form></main>
<script>
// Show / hide password. Hidden by default; the button is type="button" so it never submits the form.
(function () {
  var eye = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/></svg>';
  var off = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9.9 4.2A10 10 0 0 1 12 4c6.5 0 10 8 10 8a17 17 0 0 1-2.2 3.2M6.6 6.6A17 17 0 0 0 2 12s3.5 8 10 8a9.7 9.7 0 0 0 5.4-1.6"/><path d="M2 2l20 20"/><path d="M9.9 9.9a3 3 0 0 0 4.2 4.2"/></svg>';
  document.querySelectorAll('.pw .eye').forEach(function (b) {
    var input = document.getElementById(b.getAttribute('aria-controls'));
    b.innerHTML = eye;
    b.addEventListener('click', function () {
      var show = input.type === 'password';
      input.type = show ? 'text' : 'password';
      b.setAttribute('aria-pressed', show ? 'true' : 'false');
      b.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
      b.innerHTML = show ? off : eye;
    });
  });
})();
</script></body></html>
