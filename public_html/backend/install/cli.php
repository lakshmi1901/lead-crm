<?php
// CLI installer / upgrader used by start.bat
// php install/cli.php --host=127.0.0.1 --port=3306 --user=root --pass= --name=lead_crm --admin-email=... --admin-pass=... [--driver=sqlite --path=...]
require __DIR__ . '/lib.php';
$o = getopt('', ['driver::', 'path::', 'host::', 'port::', 'user::', 'pass::', 'name::', 'admin-name::', 'admin-email::', 'admin-pass::']);
$cfgFile = dirname(__DIR__) . '/api/config/config.php';
try {
    if (is_file($cfgFile)) {
        $c = require $cfgFile;
        $pdo = inst_connect($c, false);
        $log = array_merge(inst_run_schema($pdo, $c['driver']), inst_migrate($pdo, $c['driver']));
        echo $log ? "Upgraded database:\n  - " . implode("\n  - ", $log) . "\n" : "Database is up to date.\n";
        exit(0);
    }
    $c = ['driver' => $o['driver'] ?? 'mysql'];
    if ($c['driver'] === 'sqlite') $c['path'] = $o['path'] ?? (dirname(__DIR__) . '/api/config/lead-crm.sqlite');
    else $c += ['host' => $o['host'] ?? '127.0.0.1', 'port' => (int)($o['port'] ?? 3306), 'user' => $o['user'] ?? 'root', 'pass' => $o['pass'] ?? '', 'name' => $o['name'] ?? 'lead_crm'];
    $pdo = inst_connect($c, true);
    inst_run_schema($pdo, $c['driver']);
    inst_migrate($pdo, $c['driver']);
    inst_seed($pdo);
    inst_create_admin($pdo, $o['admin-name'] ?? 'Super admin', $o['admin-email'] ?? 'admin@vebbox.in', $o['admin-pass'] ?? 'admin123');
    inst_write_config($c);
    echo "Installed. Sign in with " . ($o['admin-email'] ?? 'admin@vebbox.in') . "\n";
} catch (Throwable $e) {
    fwrite(STDERR, 'Install failed: ' . $e->getMessage() . "\n");
    exit(1);
}
