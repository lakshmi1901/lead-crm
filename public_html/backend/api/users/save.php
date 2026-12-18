<?php
require __DIR__ . '/../bootstrap.php';
require_method('POST');
$me = require_auth(['admin']);
$d = body();
$id = (int)($d['id'] ?? 0);
$old = $id ? q_one('SELECT * FROM users WHERE id = ?', [$id]) : null;
if ($id && !$old) throw new HttpError(404, 'This member no longer exists.');
if ($old && $old['role'] === 'super_admin' && $me['role'] !== 'super_admin') throw new HttpError(403, 'Only the super admin can change this account.');
$row = clean_fields([
    'name' => ['type' => 'name', 'max' => LIMITS['person_name'], 'required' => true, 'label' => 'Name'],
    'email' => ['type' => 'email', 'max' => LIMITS['email'], 'required' => true, 'label' => 'Email'],
    'phone' => ['type' => 'phone', 'label' => 'Phone'],
    'role' => ['type' => 'string', 'max' => 20, 'required' => true, 'label' => 'Role'],
], $d, false, $old);
$row['role'] = strtolower($row['role']);
if (!in_array($row['role'], ROLES, true)) throw new ValidationError('Choose a role.', ['role' => 'Choose a role.']);
if ($row['role'] === 'super_admin' && $me['role'] !== 'super_admin') throw new ValidationError('Only the super admin can create another super admin.', ['role' => 'Only the super admin can create another super admin.']);
if ($old && (int)$old['id'] === $me['id'] && $row['role'] !== $old['role']) throw new ValidationError('You cannot change your own role.', ['role' => 'You cannot change your own role.']);
$dup = q_val('SELECT id FROM users WHERE LOWER(email) = ? AND id <> ?', [$row['email'], $id]);
if ($dup) throw new ValidationError('Another member already uses this email.', ['email' => 'Another member already uses this email.']);
$row['is_active'] = array_key_exists('is_active', $d) ? (int)(bool)$d['is_active'] : ($old ? (int)$old['is_active'] : 1);
if ($old && (int)$old['id'] === $me['id']) $row['is_active'] = 1;
$pass = (string)($d['password'] ?? '');
if (!$old || $pass !== '') { check_password($pass); $row['password_hash'] = password_hash($pass, PASSWORD_DEFAULT); }
if ($old) { update('users', $id, $row); if (!$row['is_active']) q('DELETE FROM user_tokens WHERE user_id = ?', [$id]); }
else { $row['created_at'] = now(); $id = insert('users', $row); }
ok(['id' => $id]);
