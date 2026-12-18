<?php
require __DIR__ . '/../bootstrap.php';
require_method('POST');
$user = require_auth();
$cur = (string)input('current_password', '');
$new = (string)input('new_password', '');
$hash = q_val('SELECT password_hash FROM users WHERE id = ?', [$user['id']]);
if (!password_verify($cur, $hash)) throw new ValidationError('Current password is incorrect.', ['current_password' => 'Current password is incorrect.']);
check_password($new, 'new_password', 'New password');
if ($new === $cur) throw new ValidationError('Choose a password different from the current one.', ['new_password' => 'Choose a password different from the current one.']);
update('users', $user['id'], ['password_hash' => password_hash($new, PASSWORD_DEFAULT)]);
ok();
