<?php
require __DIR__ . '/../bootstrap.php';
require_method('POST');
$user = require_super();
$rv = q_one('SELECT v.*, r.lead_source, r.lead_id FROM call_reviews v JOIN call_records r ON r.id = v.call_record_id WHERE v.id = ?', [(int)input('id')]);
if (!$rv) throw new HttpError(404, 'This review was already removed.');
q('DELETE FROM call_reviews WHERE id = ?', [$rv['id']]);
ok(['calls' => call_records_for($rv['lead_source'], (int)$rv['lead_id'])]);
