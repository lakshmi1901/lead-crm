<?php
// PDO connection; config written by installer
// Settings come from, in order: real environment variables, api/config/.env, api/config/config.php (written by the installer).
// Nothing secret lives in the source code. See .env.example in the project root.
function env_file(): array {
    static $vars = null;
    if ($vars !== null) return $vars;
    $vars = [];
    $file = API_ROOT . '/config/.env';
    if (!is_file($file)) return $vars;
    foreach (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        $line = trim($line);
        if ($line === '' || $line[0] === '#' || !str_contains($line, '=')) continue;
        [$k, $v] = array_map('trim', explode('=', $line, 2));
        if (strlen($v) >= 2 && ($v[0] === '"' || $v[0] === "'") && $v[-1] === $v[0]) $v = substr($v, 1, -1);
        $vars[$k] = $v;
    }
    return $vars;
}
function env(string $key, $default = null) {
    $v = getenv($key);
    if ($v !== false && $v !== '') return $v;
    return env_file()[$key] ?? $default;
}
function app_config(): array {
    static $cfg = null;
    if ($cfg !== null) return $cfg;
    $file = API_ROOT . '/config/config.php';
    $base = is_file($file) ? (require $file) : [];
    if (env('DB_NAME') || env('DB_PATH')) {
        $base = array_merge($base, array_filter([
            'driver' => env('DB_DRIVER', $base['driver'] ?? 'mysql'),
            'host' => env('DB_HOST'), 'port' => env('DB_PORT') !== null ? (int)env('DB_PORT') : null,
            'name' => env('DB_NAME'), 'user' => env('DB_USER'), 'pass' => env('DB_PASS'), 'path' => env('DB_PATH'),
        ], fn($v) => $v !== null));
    }
    if (!$base) throw new HttpError(503, 'The app is not installed yet. Open install/ to set it up.', ['not_installed' => true]);
    $base += ['driver' => 'mysql', 'host' => '127.0.0.1', 'port' => 3306, 'pass' => ''];
    return $cfg = $base;
}
function db(): PDO {
    static $pdo = null;
    if ($pdo) return $pdo;
    $c = app_config();
    $pdo = make_pdo($c);
    return $pdo;
}
function make_pdo(array $c): PDO {
    $opts = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false];
    if (($c['driver'] ?? 'mysql') === 'sqlite') {
        $pdo = new PDO('sqlite:' . $c['path'], null, null, $opts);
        $pdo->exec('PRAGMA journal_mode=WAL');
        return $pdo;
    }
    $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $c['host'], (int)($c['port'] ?? 3306), $c['name']);
    return new PDO($dsn, $c['user'], $c['pass'], $opts);
}
function q(string $sql, array $params = []): PDOStatement {
    $st = db()->prepare($sql);
    $st->execute($params);
    return $st;
}
function q_all(string $sql, array $p = []): array { return q($sql, $p)->fetchAll(); }
function q_one(string $sql, array $p = []): ?array { $r = q($sql, $p)->fetch(); return $r ?: null; }
function q_val(string $sql, array $p = []) { $r = q($sql, $p)->fetchColumn(); return $r === false ? null : $r; }
function insert(string $table, array $row): int {
    $cols = array_keys($row);
    $sql = "INSERT INTO $table (" . implode(',', $cols) . ') VALUES (' . implode(',', array_fill(0, count($cols), '?')) . ')';
    q($sql, array_values($row));
    return (int)db()->lastInsertId();
}
function update(string $table, int $id, array $row): void {
    if (!$row) return;
    $set = implode(',', array_map(fn($c) => "$c = ?", array_keys($row)));
    q("UPDATE $table SET $set WHERE id = ?", array_merge(array_values($row), [$id]));
}
function int_row(array $r, array $keys): array {
    foreach ($keys as $k) if (isset($r[$k]) && $r[$k] !== null) $r[$k] = (int)$r[$k];
    return $r;
}
