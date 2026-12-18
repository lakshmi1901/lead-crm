<?php
// Only the super admin can delete members. Their leads become unassigned; call records and reviews keep the name.
require __DIR__ . '/../bootstrap.php';
require_method('POST');
$me = require_auth(['super_admin']);
if ($me['role'] !== 'super_admin') throw new HttpError(403, 'Only the super admin can delete members.');
$id = (int)input('id');
if ($id === $me['id']) throw new ValidationError('You cannot delete your own account.');
$u = q_one('SELECT * FROM users WHERE id = ?', [$id]);
if (!$u) throw new HttpError(404, 'This member was already deleted.');
$reassign = (int)input('reassign_to', 0) ?: null;
if ($reassign && !q_val('SELECT id FROM users WHERE id = ? AND id <> ?', [$reassign, $id])) $reassign = null;
db()->beginTransaction();
try {
    foreach (LEAD_TABLES as $t) q("UPDATE $t SET assigned_to = ? WHERE assigned_to = ?", [$reassign, $id]);
    q('UPDATE call_records SET caller_user_id = NULL WHERE caller_user_id = ?', [$id]);
    q('UPDATE call_reviews SET user_id = NULL WHERE user_id = ?', [$id]);
    q('DELETE FROM user_tokens WHERE user_id = ?', [$id]);
    q('DELETE FROM users WHERE id = ?', [$id]);
    db()->commit();
} catch (Throwable $e) { db()->rollBack(); throw $e; }
ok(['id' => $id]);
