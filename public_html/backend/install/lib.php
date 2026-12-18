<?php
// Shared installer / upgrader logic (web installer, CLI installer used by start.bat, upgrade)
declare(strict_types=1);
date_default_timezone_set('Asia/Kolkata');

function inst_schema_blocks(): array {
    $sql = file_get_contents(__DIR__ . '/schema.sql');
    $sql = preg_replace('/^\s*--.*$/m', '', $sql);
    return array_values(array_filter(array_map('trim', explode(';', $sql))));
}
function inst_sqlite(string $stmt): string {
    $s = preg_replace('/\)\s*ENGINE=.*$/s', ')', $stmt);
    $s = preg_replace('/INT UNSIGNED AUTO_INCREMENT PRIMARY KEY/i', 'INTEGER PRIMARY KEY AUTOINCREMENT', $s);
    $s = preg_replace('/,\s*INDEX\s*\([^)]*\)(\s*,\s*INDEX\s*\([^)]*\))*/i', '', $s);
    $s = preg_replace('/COLLATE\s+\w+/i', '', $s);
    return $s;
}
function inst_columns(PDO $pdo, string $driver, string $table): array {
    if ($driver === 'sqlite') return array_column($pdo->query("PRAGMA table_info($table)")->fetchAll(PDO::FETCH_ASSOC), 'name');
    return array_column($pdo->query("SHOW COLUMNS FROM `$table`")->fetchAll(PDO::FETCH_ASSOC), 'Field');
}
function inst_table_exists(PDO $pdo, string $driver, string $table): bool {
    if ($driver === 'sqlite') return (bool)$pdo->query("SELECT name FROM sqlite_master WHERE type='table' AND name=" . $pdo->quote($table))->fetchColumn();
    return (bool)$pdo->query('SHOW TABLES LIKE ' . $pdo->quote($table))->fetchColumn();
}
/** Create missing tables, then add any missing columns to tables that already existed (upgrade path) */
function inst_run_schema(PDO $pdo, string $driver): array {
    $log = [];
    foreach (inst_schema_blocks() as $stmt) {
        if (!preg_match('/CREATE TABLE IF NOT EXISTS (\w+)/i', $stmt, $m)) continue;
        $table = $m[1];
        $existed = inst_table_exists($pdo, $driver, $table);
        $pdo->exec($driver === 'sqlite' ? inst_sqlite($stmt) : $stmt);
        if (!$existed) { $log[] = "Created table $table"; continue; }
        $have = array_map('strtolower', inst_columns($pdo, $driver, $table));
        $body = substr($stmt, strpos($stmt, '(') + 1);
        foreach (preg_split('/,\s*\n/', $body) as $line) {
            $line = trim($line);
            if (!preg_match('/^(\w+)\s+(.+)$/s', $line, $cm)) continue;
            [$all, $col, $def] = $cm;
            if (in_array(strtoupper($col), ['INDEX', 'PRIMARY', 'UNIQUE', 'KEY', 'FOREIGN', 'CONSTRAINT'], true) || in_array(strtolower($col), $have, true)) continue;
            $def = preg_replace('/\)\s*ENGINE=.*$/s', '', $def);
            $def = preg_replace('/,\s*INDEX.*$/s', '', $def);
            if (stripos($def, 'DEFAULT') === false) $def = preg_replace('/NOT NULL/i', 'NULL', $def);
            $def = preg_replace('/\s+UNIQUE/i', '', $def);
            if (stripos($def, 'AUTO_INCREMENT') !== false) continue;
            $pdo->exec("ALTER TABLE $table ADD COLUMN $col $def");
            $log[] = "Added $table.$col";
        }
    }
    return $log;
}
/** Old data: join_status -> lead_status, sales lead types copied onto enquiries by phone, first admin -> super admin */
function inst_migrate(PDO $pdo, string $driver): array {
    $log = [];
    foreach (['call_enquiries', 'whatsapp_enquiries'] as $t) {
        $cols = array_map('strtolower', inst_columns($pdo, $driver, $t));
        if (in_array('join_status', $cols, true)) {
            $n = $pdo->exec("UPDATE $t SET lead_status = CASE UPPER(join_status) WHEN 'YES' THEN 'JOINED' WHEN 'NO' THEN 'NOT_INTERESTED' WHEN 'WILL LATER' THEN 'FOLLOW_UP' ELSE lead_status END WHERE (lead_status IS NULL OR lead_status = 'NEW') AND join_status IS NOT NULL");
            if ($n) $log[] = "Moved join status to lead status on $n $t rows";
        }
        $pdo->exec("UPDATE $t SET lead_type = 'UNKNOWN' WHERE lead_type IS NULL");
        $pdo->exec("UPDATE $t SET lead_status = 'NEW' WHERE lead_status IS NULL");
    }
    if (inst_table_exists($pdo, $driver, 'lead_qualification')) {
        $cols = array_map('strtolower', inst_columns($pdo, $driver, 'lead_qualification'));
        if (in_array('phone', $cols, true) && in_array('lead_type', $cols, true)) {
            $rows = $pdo->query("SELECT phone, lead_type FROM lead_qualification WHERE lead_type IN ('SQL','MQL','JUNK')")->fetchAll(PDO::FETCH_ASSOC);
            $n = 0;
            foreach ($rows as $r) foreach (['call_enquiries', 'whatsapp_enquiries'] as $t) {
                $st = $pdo->prepare("UPDATE $t SET lead_type = ? WHERE phone = ? AND lead_type = 'UNKNOWN'");
                $st->execute([$r['lead_type'], $r['phone']]); $n += $st->rowCount();
            }
            $log[] = "Copied sales lead types onto $n enquiries (old lead_qualification table kept as a backup, not shown in the app)";
        }
    }
    // Platforms: one per campaign -> many per campaign. Copy the old single platform into the new link table.
    $n = $pdo->exec("INSERT INTO ad_campaign_platforms (ad_campaign_id, platform_id)
        SELECT a.id, a.platform_id FROM ad_campaigns a
        WHERE a.platform_id IS NOT NULL
          AND EXISTS (SELECT 1 FROM platforms p WHERE p.id = a.platform_id)
          AND NOT EXISTS (SELECT 1 FROM ad_campaign_platforms x WHERE x.ad_campaign_id = a.id)");
    if ($n) $log[] = "Linked $n campaigns to their platform in the new multi-platform table";
    // CTA options: first run adds the defaults, and keeps every CTA already used on a campaign as a turned-off option
    if (!(int)$pdo->query('SELECT COUNT(*) FROM cta_options')->fetchColumn()) {
        $now = date('Y-m-d H:i:s'); $i = 0;
        $ins = $pdo->prepare('INSERT INTO cta_options (name, is_active, sort_order, created_at) VALUES (?, ?, ?, ?)');
        $old = $pdo->query("SELECT DISTINCT cta FROM ad_campaigns WHERE cta IS NOT NULL AND cta <> ''")->fetchAll(PDO::FETCH_COLUMN);
        foreach ($old as $name) {
            $chk = $pdo->prepare('SELECT id FROM cta_options WHERE LOWER(name) = LOWER(?)'); $chk->execute([$name]);
            if (!$chk->fetchColumn()) $ins->execute([$name, 0, ++$i, $now]);
        }
        if ($old) $log[] = 'Kept ' . count($old) . ' CTA values already used on campaigns as turned-off options';
    }
    if (!(int)$pdo->query("SELECT COUNT(*) FROM users WHERE role = 'super_admin'")->fetchColumn()) {
        $id = $pdo->query("SELECT MIN(id) FROM users WHERE role = 'admin'")->fetchColumn();
        if ($id) { $pdo->exec("UPDATE users SET role = 'super_admin' WHERE id = " . (int)$id); $log[] = 'First admin is now the super admin'; }
    }
    return $log;
}
function inst_seed(PDO $pdo): void {
    // No sample rows: places, platforms, courses, editors and CTA options are all added by you in Settings.
}
function inst_create_admin(PDO $pdo, string $name, string $email, string $pass): void {
    $email = strtolower(trim($email));
    $st = $pdo->prepare('SELECT id FROM users WHERE LOWER(email) = ?'); $st->execute([$email]);
    if ($id = $st->fetchColumn()) {
        // Same email already there (for example from the SQL import): use the password typed now, so sign-in matches
        $pdo->prepare("UPDATE users SET password_hash = ?, role = 'super_admin', is_active = 1 WHERE id = ?")->execute([password_hash($pass, PASSWORD_DEFAULT), $id]);
        return;
    }
    $pdo->prepare("INSERT INTO users (name, email, password_hash, role, is_active, created_at) VALUES (?, ?, ?, 'super_admin', 1, ?)")
        ->execute([$name, $email, password_hash($pass, PASSWORD_DEFAULT), date('Y-m-d H:i:s')]);
}
function inst_write_config(array $c): void {
    $file = dirname(__DIR__) . '/api/config/config.php';
    $php = "<?php\n// Written by the installer\nreturn " . var_export($c, true) . ";\n";
    if (file_put_contents($file, $php) === false) throw new RuntimeException('Could not write api/config/config.php. Make that folder writable.');
}
function inst_connect(array $c, bool $createDb): PDO {
    $opts = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION];
    if ($c['driver'] === 'sqlite') return new PDO('sqlite:' . $c['path'], null, null, $opts);
    $port = (int)($c['port'] ?? 3306);
    if ($createDb) {
        $root = new PDO("mysql:host={$c['host']};port=$port;charset=utf8mb4", $c['user'], $c['pass'], $opts);
        $root->exec('CREATE DATABASE IF NOT EXISTS `' . str_replace('`', '', $c['name']) . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
    }
    return new PDO("mysql:host={$c['host']};port=$port;dbname={$c['name']};charset=utf8mb4", $c['user'], $c['pass'], $opts);
}
