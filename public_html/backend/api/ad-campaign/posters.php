<?php
// Poster gallery: every campaign with how many WhatsApp leads came through it, split by type and status.
// is_open tells the WhatsApp enquiry form whether the poster can still be picked (end date today or later, IST).
require __DIR__ . '/../bootstrap.php';
$user = require_auth(['admin', 'marketing', 'telecaller']);
$rows = q_all("SELECT a.id, a.title, a.image_path, a.start_date, a.end_date, a.cta, a.amount, pl.name AS place_name, c.name AS course_name,
    COUNT(w.id) AS lead_count,
    SUM(CASE WHEN w.lead_type = 'SQL' THEN 1 ELSE 0 END) AS sql_leads,
    SUM(CASE WHEN w.lead_type = 'MQL' THEN 1 ELSE 0 END) AS mql_leads,
    SUM(CASE WHEN w.lead_type = 'JUNK' THEN 1 ELSE 0 END) AS junk_leads,
    SUM(CASE WHEN w.lead_status = 'JOINED' THEN 1 ELSE 0 END) AS joined_leads
    FROM ad_campaigns a LEFT JOIN places pl ON pl.id = a.place_id LEFT JOIN courses c ON c.id = a.course_id
    LEFT JOIN whatsapp_enquiries w ON w.ad_campaign_id = a.id
    GROUP BY a.id, a.title, a.image_path, a.start_date, a.end_date, a.cta, a.amount, pl.name, c.name
    ORDER BY a.start_date DESC, a.id DESC");
foreach ($rows as &$r) {
    $r = int_row($r, ['id', 'lead_count', 'sql_leads', 'mql_leads', 'junk_leads', 'joined_leads']);
    $r['is_open'] = poster_is_open($r['end_date']);
}
unset($r);
$rows = attach_ad_platforms($rows);
if (!empty($_GET['open'])) $rows = array_values(array_filter($rows, fn($r) => $r['is_open']));
ok(['rows' => $rows, 'today' => today()]);
