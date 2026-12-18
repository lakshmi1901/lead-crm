<?php
require __DIR__ . '/../bootstrap.php';
require_method('POST');
$user = require_super();
$m = load_module(__DIR__);
$id = (int)input('id');
$row = q_one('SELECT * FROM ad_campaigns WHERE id = ?', [$id]);
if (!$row) throw new HttpError(404, 'This campaign no longer exists.');
remove_upload($row['image_path']);
update('ad_campaigns', $id, ['image_path' => null, 'updated_at' => now()]);
ok(['record' => crud_get($m, $id)]);
