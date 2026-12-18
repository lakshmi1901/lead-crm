<?php
require __DIR__ . '/../bootstrap.php';
require_method('POST');
$ip = $_SERVER['REMOTE_ADDR'] ?? 'cli';
$recent = (int)q_val('SELECT COUNT(*) FROM login_attempts WHERE ip = ? AND attempted_at > ?', [$ip, date('Y-m-d H:i:s', time() - 900)]);
if ($recent >= 10) throw new HttpError(429, 'Too many attempts. Please wait 15 minutes and try again.');
$email = strtolower(trim((string)input('email', '')));
$pass = (string)input('password', '');
if ($email === '' || $pass === '') throw new ValidationError('Enter your email and password.', array_filter(['email' => $email === '' ? 'Enter your email.' : null, 'password' => $pass === '' ? 'Enter your password.' : null]));
if (strlen($email) > 190 || strlen($pass) > 200) throw new HttpError(401, 'Email or password is incorrect.');
$u = q_one('SELECT * FROM users WHERE LOWER(email) = ?', [$email]);
if (!$u || !password_verify($pass, $u['password_hash'])) {
    insert('login_attempts', ['ip' => $ip, 'attempted_at' => now()]);
    throw new HttpError(401, 'Email or password is incorrect.');
}
if (!(int)$u['is_active']) throw new HttpError(403, 'Your account is turned off. Ask an admin to turn it on.');
q('DELETE FROM login_attempts WHERE ip = ?', [$ip]);
q('DELETE FROM user_tokens WHERE expires_at < ?', [now()]);
$token = issue_token((int)$u['id']);
ok(['token' => $token, 'user' => ['id' => (int)$u['id'], 'name' => $u['name'], 'email' => $u['email'], 'phone' => $u['phone'], 'role' => $u['role']]]);
