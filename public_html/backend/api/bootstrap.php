<?php
// Lead CRM API bootstrap: config, PDO, helpers, JSON errors
declare(strict_types=1);

ini_set('display_errors', '0');
ini_set('log_errors', '1');
error_reporting(E_ALL);

define('APP_ROOT', dirname(__DIR__));
define('API_ROOT', __DIR__);

class ValidationError extends Exception {
    public array $errors;
    public function __construct(string $message, array $errors = []) {
        parent::__construct($message);
        $this->errors = $errors;
    }
}
class HttpError extends Exception {
    public int $status;
    public array $extra;
    public function __construct(int $status, string $message, array $extra = []) {
        parent::__construct($message);
        $this->status = $status;
        $this->extra = $extra;
    }
}

require_once __DIR__ . '/helpers/response.php';
require_once __DIR__ . '/helpers/db.php';

// One time zone for every date rule (today, poster expiry, next call). India by default.
date_default_timezone_set(env('APP_TIMEZONE', 'Asia/Kolkata'));
define('APP_DEBUG', in_array(strtolower((string)env('APP_DEBUG', '')), ['1', 'true', 'yes'], true) || getenv('LEADCRM_TEST'));
// Errors go to api/logs/app.log (blocked from the web), never to the browser. Request bodies are never logged.
$logDir = env('LOG_DIR', API_ROOT . '/logs');
if (is_dir($logDir) || @mkdir($logDir, 0775, true)) { if (is_writable($logDir)) ini_set('error_log', rtrim($logDir, '/\\') . '/app.log'); }
require_once __DIR__ . '/helpers/validate.php';
require_once __DIR__ . '/helpers/auth.php';
require_once __DIR__ . '/helpers/upload.php';
require_once __DIR__ . '/helpers/crud.php';
require_once __DIR__ . '/helpers/leads.php';
require_once __DIR__ . '/helpers/ads.php';

set_exception_handler(function (Throwable $e) {
    if ($e instanceof ValidationError) {
        json_out(['ok' => false, 'error' => $e->getMessage(), 'errors' => $e->errors], 422);
    }
    if ($e instanceof HttpError) {
        json_out(array_merge(['ok' => false, 'error' => $e->getMessage()], $e->extra), $e->status);
    }
    error_log('[lead-crm] ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
    $msg = 'Something went wrong on the server.';
    if (APP_DEBUG) $msg .= ' ' . $e->getMessage();
    json_out(['ok' => false, 'error' => $msg], 500);
});
set_error_handler(function ($no, $str, $file, $line) {
    if (!(error_reporting() & $no)) return false;
    throw new ErrorException($str, 0, $no, $file, $line);
});

header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');
header('Referrer-Policy: same-origin');

// Front end on another address (separate folder, domain or subdomain): list it in APP_ALLOWED_ORIGINS,
// comma separated, e.g. https://crm.example.com. Empty (the default) means the front end is on this same site.
$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
$allowedOrigins = array_filter(array_map(fn($o) => rtrim(trim($o), '/'), explode(',', (string)env('APP_ALLOWED_ORIGINS', ''))));
$originAllowed = $origin !== '' && $origin !== 'null' && in_array(rtrim($origin, '/'), $allowedOrigins, true);
if ($originAllowed) {
    header('Access-Control-Allow-Origin: ' . $origin);
    header('Vary: Origin');
    header('Access-Control-Allow-Headers: Authorization, X-Auth-Token, Content-Type');
    header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
    header('Access-Control-Max-Age: 86400');
}
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS' && PHP_SAPI !== 'cli') {
    http_response_code($originAllowed ? 204 : 403);
    exit;
}

// Cross-site request guard. Sign-in uses a token in the Authorization header (not a cookie), so another site
// cannot ride on a signed-in browser. As an extra layer, a state-changing request from another origin is refused.
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET' && PHP_SAPI !== 'cli' && !$originAllowed) {
    $site = $_SERVER['HTTP_SEC_FETCH_SITE'] ?? '';
    $host = $_SERVER['HTTP_HOST'] ?? '';
    if ($site === 'cross-site' || ($origin !== '' && $origin !== 'null' && parse_url($origin, PHP_URL_HOST) . (parse_url($origin, PHP_URL_PORT) ? ':' . parse_url($origin, PHP_URL_PORT) : '') !== $host)) {
        json_out(['ok' => false, 'error' => 'Request blocked: it came from another website.'], 403);
    }
}
