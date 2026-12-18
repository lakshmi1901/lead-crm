<?php
// Token auth + roles
const ROLES = ['super_admin', 'admin', 'telecaller', 'marketing'];
const TOKEN_DAYS = 7;

function request_token(): ?string {
    $h = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
    if (preg_match('/Bearer\s+(\S+)/i', $h, $m)) return $m[1];
    if (!empty($_SERVER['HTTP_X_AUTH_TOKEN'])) return $_SERVER['HTTP_X_AUTH_TOKEN'];
    return $_GET['token'] ?? null;
}
function current_user(): ?array {
    static $u = false;
    if ($u !== false) return $u;
    $t = request_token();
    if (!$t) return $u = null;
    $row = q_one('SELECT u.id, u.name, u.email, u.phone, u.role, u.is_active FROM user_tokens t JOIN users u ON u.id = t.user_id WHERE t.token_hash = ? AND t.expires_at > ?', [hash('sha256', $t), now()]);
    if (!$row || !(int)$row['is_active']) return $u = null;
    return $u = int_row($row, ['id', 'is_active']);
}
function require_auth(array $roles = []): array {
    $u = current_user();
    if (!$u) throw new HttpError(401, 'Please sign in again.');
    if ($roles && !in_array($u['role'], $roles, true) && $u['role'] !== 'super_admin') throw new HttpError(403, 'You do not have access to this.');
    return $u;
}
/** Deleting anything is for the super admin only */
function require_super(): array {
    $u = require_auth(['super_admin']);
    if ($u['role'] !== 'super_admin') throw new HttpError(403, 'Only the super admin can delete.');
    return $u;
}
function is_admin(array $u): bool { return in_array($u['role'], ['super_admin', 'admin'], true); }
function issue_token(int $userId): string {
    $t = bin2hex(random_bytes(32));
    insert('user_tokens', ['user_id' => $userId, 'token_hash' => hash('sha256', $t), 'expires_at' => date('Y-m-d H:i:s', time() + TOKEN_DAYS * 86400), 'created_at' => now()]);
    return $t;
}
const LEAD_ROLES = ['admin', 'telecaller'];
const AD_ROLES = ['admin', 'marketing'];
