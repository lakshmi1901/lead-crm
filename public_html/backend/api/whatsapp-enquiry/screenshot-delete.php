<?php
require __DIR__ . '/../bootstrap.php';
require_method('POST');
$user = require_super();
$s = q_one('SELECT * FROM whatsapp_screenshots WHERE id = ?', [(int)input('id')]);
if (!$s) throw new HttpError(404, 'This screenshot was already removed.');
remove_upload($s['file_path']);
q('DELETE FROM whatsapp_screenshots WHERE id = ?', [$s['id']]);
ok(['id' => (int)$s['id']]);
