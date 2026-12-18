<?php
// One lead with call records, reviews, visits (and screenshots for WhatsApp)
require __DIR__ . '/../bootstrap.php';
$user = require_auth(LEAD_ROLES);
$m = load_module(__DIR__);
$id = (int)($_GET['id'] ?? 0);
lead_for_user('whatsapp', $id, $user);
$rec = q_one("SELECT {$m['select']} FROM {$m['from']} WHERE e.id = ?", [$id]);
$out = ['record' => $rec, 'calls' => call_records_for('whatsapp', $id),
    'visits' => q_all("SELECT * FROM office_visits WHERE lead_source = 'whatsapp' AND lead_id = ? ORDER BY visit_date DESC, id DESC", [$id])];
if ('whatsapp' === 'whatsapp') $out['screenshots'] = q_all('SELECT s.*, u.name AS uploaded_name FROM whatsapp_screenshots s LEFT JOIN users u ON u.id = s.uploaded_by WHERE s.enquiry_id = ? ORDER BY s.id ASC', [$id]);
ok($out);
