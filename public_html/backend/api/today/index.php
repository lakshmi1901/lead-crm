<?php
// Calls to make (due today or overdue) from both lead tables + office visits for a day
require __DIR__ . '/../bootstrap.php';
$user = require_auth(LEAD_ROLES);
$day = norm_date($_GET['date'] ?? '') ?: today();
$calls = [];
foreach (LEAD_TABLES as $src => $t) {
    $w = 'e.next_call_date IS NOT NULL AND e.next_call_date <= ?'; $p = [$day];
    if ($user['role'] === 'telecaller') { $w .= ' AND e.assigned_to = ?'; $p[] = $user['id']; }
    $rows = q_all("SELECT e.id, e.name, e.phone, e.next_call_date, e.lead_type, e.lead_status, e.remarks, c.name AS course_name, u.name AS assigned_name,
        (SELECT COUNT(*) FROM call_records r WHERE r.lead_source = '$src' AND r.lead_id = e.id) AS call_count
        FROM $t e LEFT JOIN courses c ON c.id = e.course_id LEFT JOIN users u ON u.id = e.assigned_to WHERE $w", $p);
    foreach ($rows as $r) { $r['source'] = $src; $r['overdue'] = $r['next_call_date'] < $day; $calls[] = $r; }
}
usort($calls, fn($a, $b) => [$a['next_call_date'], $a['id']] <=> [$b['next_call_date'], $b['id']]);
$visits = [];
foreach (q_all('SELECT * FROM office_visits WHERE visit_date = ? ORDER BY visit_time IS NULL, visit_time, id', [$day]) as $v) {
    $t = LEAD_TABLES[$v['lead_source']] ?? null;
    if (!$t) continue;
    $lead = q_one("SELECT id, name, phone, assigned_to, lead_status FROM $t WHERE id = ?", [$v['lead_id']]);
    if (!$lead) continue;
    if ($user['role'] === 'telecaller' && (int)$lead['assigned_to'] !== $user['id']) continue;
    $v['lead'] = $lead; $visits[] = $v;
}
ok(['date' => $day, 'calls' => $calls, 'visits' => $visits]);
