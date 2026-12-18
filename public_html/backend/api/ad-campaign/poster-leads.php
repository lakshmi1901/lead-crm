<?php
// Leads that came from one poster
require __DIR__ . '/../bootstrap.php';
$user = require_auth(['admin', 'marketing', 'telecaller']);
$id = (int)($_GET['id'] ?? 0);
$m = load_module(__DIR__);
$ad = crud_get($m, $id);
if (!$ad) throw new HttpError(404, 'This poster no longer exists.');
$w = 'w.ad_campaign_id = ?'; $p = [$id];
if ($user['role'] === 'telecaller') { $w .= ' AND w.assigned_to = ?'; $p[] = $user['id']; }
$leads = q_all("SELECT w.id, w.enquiry_date, w.name, w.phone, w.lead_type, w.lead_status, w.next_call_date, w.call_response, c.name AS course_name, pl.name AS place_name, u.name AS assigned_name,
    (SELECT COUNT(*) FROM call_records r WHERE r.lead_source = 'whatsapp' AND r.lead_id = w.id) AS call_count
    FROM whatsapp_enquiries w LEFT JOIN courses c ON c.id = w.course_id LEFT JOIN places pl ON pl.id = w.place_id LEFT JOIN users u ON u.id = w.assigned_to
    WHERE $w ORDER BY w.enquiry_date DESC, w.id DESC", $p);
$ad['is_open'] = poster_is_open($ad['end_date']);
ok(['poster' => $ad, 'leads' => $leads]);
