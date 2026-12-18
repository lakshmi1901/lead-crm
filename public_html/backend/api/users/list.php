<?php
require __DIR__ . '/../bootstrap.php';
$user = require_auth();
// Everyone can read names (caller picker, assignee); only admins get emails and stats
$rows = q_all('SELECT id, name, email, phone, role, is_active, created_at FROM users ORDER BY is_active DESC, name ASC');
$stats = [];
if (is_admin($user)) {
    foreach (q_all('SELECT caller_user_id uid, COUNT(*) calls FROM call_records WHERE caller_user_id IS NOT NULL GROUP BY caller_user_id') as $s) $stats[(int)$s['uid']]['calls'] = (int)$s['calls'];
    foreach (['call_enquiries', 'whatsapp_enquiries'] as $t) foreach (q_all("SELECT assigned_to uid, COUNT(*) c FROM $t WHERE assigned_to IS NOT NULL GROUP BY assigned_to") as $s) $stats[(int)$s['uid']]['leads'] = ($stats[(int)$s['uid']]['leads'] ?? 0) + (int)$s['c'];
    foreach (q_all('SELECT r.caller_user_id uid, AVG(v.score) avg FROM call_reviews v JOIN call_records r ON r.id = v.call_record_id WHERE r.caller_user_id IS NOT NULL GROUP BY r.caller_user_id') as $s) $stats[(int)$s['uid']]['avg_score'] = round((float)$s['avg'], 1);
}
foreach ($rows as &$r) {
    $r = int_row($r, ['id', 'is_active']);
    if (!is_admin($user)) { unset($r['email'], $r['phone'], $r['created_at']); }
    else $r['stats'] = $stats[$r['id']] ?? ['calls' => 0, 'leads' => 0];
}
ok(['rows' => $rows]);
