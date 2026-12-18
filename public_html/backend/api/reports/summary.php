<?php
// Lead overview across call + WhatsApp enquiries, and caller performance from reviews
require __DIR__ . '/../bootstrap.php';
$user = require_auth(LEAD_ROLES);
$from = norm_date($_GET['from'] ?? '') ?: date('Y-m-01', strtotime('-5 months'));
$to = norm_date($_GET['to'] ?? '') ?: today();
$own = $user['role'] === 'telecaller' ? ' AND e.assigned_to = ' . (int)$user['id'] : '';
$out = ['from' => $from, 'to' => $to, 'by_source' => [], 'by_type' => [], 'by_status' => [], 'by_course' => [], 'by_month' => [], 'by_day' => [], 'calls_by_day' => []];
foreach (LEAD_TABLES as $src => $t) {
    $w = "e.enquiry_date BETWEEN ? AND ?$own"; $p = [$from, $to];
    $out['by_source'][$src] = (int)q_val("SELECT COUNT(*) FROM $t e WHERE $w", $p);
    foreach (q_all("SELECT lead_type k, COUNT(*) c FROM $t e WHERE $w GROUP BY lead_type", $p) as $r) $out['by_type'][$r['k']] = ($out['by_type'][$r['k']] ?? 0) + (int)$r['c'];
    foreach (q_all("SELECT lead_status k, COUNT(*) c FROM $t e WHERE $w GROUP BY lead_status", $p) as $r) $out['by_status'][$r['k']] = ($out['by_status'][$r['k']] ?? 0) + (int)$r['c'];
    foreach (q_all("SELECT COALESCE(c.name, 'Not set') k, COUNT(*) c FROM $t e LEFT JOIN courses c ON c.id = e.course_id WHERE $w GROUP BY COALESCE(c.name, 'Not set')", $p) as $r) $out['by_course'][$r['k']] = ($out['by_course'][$r['k']] ?? 0) + (int)$r['c'];
    foreach (q_all("SELECT e.enquiry_date d, e.lead_status s FROM $t e WHERE $w", $p) as $r) {
        $mk = substr($r['d'], 0, 7);
        $out['by_month'][$mk][$src] = ($out['by_month'][$mk][$src] ?? 0) + 1;
        if ($r['s'] === 'JOINED') $out['by_month'][$mk]['joined'] = ($out['by_month'][$mk]['joined'] ?? 0) + 1;
        $out['by_day'][$r['d']][$src] = ($out['by_day'][$r['d']][$src] ?? 0) + 1;
    }
}
ksort($out['by_month']); ksort($out['by_day']); arsort($out['by_course']);
$cw = 'r.called_at BETWEEN ? AND ?'; $cp = [$from . ' 00:00:00', $to . ' 23:59:59'];
if ($user['role'] === 'telecaller') { $cw .= ' AND r.caller_user_id = ?'; $cp[] = $user['id']; }
foreach (q_all("SELECT SUBSTR(r.called_at, 1, 10) d, COUNT(DISTINCT r.id) calls, COUNT(DISTINCT v.call_record_id) scored FROM call_records r LEFT JOIN call_reviews v ON v.call_record_id = r.id WHERE $cw GROUP BY SUBSTR(r.called_at, 1, 10) ORDER BY d", $cp) as $r) $out['calls_by_day'][$r['d']] = ['calls' => (int)$r['calls'], 'scored' => (int)$r['scored']];
$out['callers'] = array_map(fn($r) => ['caller_name' => $r['caller_name'], 'calls' => (int)$r['calls'], 'connected' => (int)$r['connected'], 'reviewed' => (int)$r['reviewed'], 'avg_score' => $r['avg_score'] !== null ? round((float)$r['avg_score'], 1) : null],
    q_all("SELECT r.caller_name, COUNT(DISTINCT r.id) calls, COUNT(DISTINCT CASE WHEN r.outcome = 'CONNECTED' THEN r.id END) connected, COUNT(DISTINCT v.call_record_id) reviewed, AVG(v.score) avg_score
        FROM call_records r LEFT JOIN call_reviews v ON v.call_record_id = r.id WHERE $cw GROUP BY r.caller_name ORDER BY COUNT(DISTINCT r.id) DESC", $cp));
ok($out);
