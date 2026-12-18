<?php
require __DIR__ . '/../bootstrap.php';
require_method('POST');
$user = require_super();
$r = q_one('SELECT * FROM call_records WHERE id = ?', [(int)input('id')]);
if (!$r) throw new HttpError(404, 'This call record no longer exists.');
remove_upload($r['recording_path']);
q('DELETE FROM call_reviews WHERE call_record_id = ?', [$r['id']]);
q('DELETE FROM call_records WHERE id = ?', [$r['id']]);
ok(['id' => (int)$r['id']]);
