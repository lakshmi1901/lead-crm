<?php
// Delete one office visit (super admin only). The lead itself stays.
require __DIR__ . '/../bootstrap.php';
require_method('POST');
require_super();
$v = q_one('SELECT * FROM office_visits WHERE id = ?', [(int)input('id')]);
if (!$v) throw new HttpError(404, 'This visit was already deleted.');
q('DELETE FROM office_visits WHERE id = ?', [$v['id']]);
ok(['id' => (int)$v['id']]);
