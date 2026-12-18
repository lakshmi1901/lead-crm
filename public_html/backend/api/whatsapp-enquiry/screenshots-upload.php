<?php
// Upload any number of WhatsApp chat screenshots for one enquiry (field: files[])
require __DIR__ . '/../bootstrap.php';
require_method('POST');
$user = require_auth(LEAD_ROLES);
$id = (int)($_POST['id'] ?? 0);
lead_for_user('whatsapp', $id, $user);
$files = uploaded_files('files');
if (!$files) throw new ValidationError('Choose at least one screenshot.');
$saved = []; $errors = [];
foreach ($files as $f) {
    try {
        [$path, $w, $h] = save_image($f, 'screens', 'wa-' . $id);
        $sid = insert('whatsapp_screenshots', ['enquiry_id' => $id, 'file_path' => $path, 'width' => $w, 'height' => $h, 'uploaded_by' => $user['id'], 'created_at' => now()]);
        $saved[] = ['id' => $sid, 'enquiry_id' => $id, 'file_path' => $path, 'width' => $w, 'height' => $h, 'uploaded_by' => $user['id'], 'uploaded_name' => $user['name'], 'created_at' => now()];
    } catch (ValidationError $e) { $errors[] = $f['name'] . ': ' . $e->getMessage(); }
}
if (!$saved && $errors) throw new ValidationError($errors[0]);
q('UPDATE whatsapp_enquiries SET updated_at = ? WHERE id = ?', [now(), $id]);
ok(['screenshots' => $saved, 'errors' => $errors]);
