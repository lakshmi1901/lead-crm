<?php
require __DIR__ . '/../bootstrap.php';
require_method('POST');
$user = require_auth(AD_ROLES);
$m = load_module(__DIR__);
$id = (int)($_POST['id'] ?? 0);
$row = q_one('SELECT * FROM ad_campaigns WHERE id = ?', [$id]);
if (!$row) throw new HttpError(404, 'This campaign no longer exists.');
$files = uploaded_files('image');
if (!$files) throw new ValidationError('Choose a poster image.');
[$path] = save_image($files[0], 'ads', 'ad-' . $id, 5242880, 1600);
remove_upload($row['image_path']);
update('ad_campaigns', $id, ['image_path' => $path, 'updated_at' => now()]);
ok(['record' => crud_get($m, $id)]);
