<?php
// Overall report grouped by place / platform / editor / cta / course
require __DIR__ . '/../bootstrap.php';
$user = require_auth(AD_ROLES);
$groups = ['place' => ['pl.name', 'places pl ON pl.id = a.place_id'], 'platform' => ['pf.name', 'ad_campaign_platforms ap ON ap.ad_campaign_id = a.id LEFT JOIN platforms pf ON pf.id = ap.platform_id'], 'editor' => ['ed.name', 'editors ed ON ed.id = a.editor_id'], 'course' => ['c.name', 'courses c ON c.id = a.course_id'], 'cta' => ['a.cta', null]];
$by = $_GET['by'] ?? 'place';
if (!isset($groups[$by])) $by = 'place';
[$col, $join] = $groups[$by];
$w = '1=1'; $p = [];
if (!empty($_GET['from'])) { $w .= ' AND a.start_date >= ?'; $p[] = norm_date($_GET['from']); }
if (!empty($_GET['to'])) { $w .= ' AND a.start_date <= ?'; $p[] = norm_date($_GET['to']); }
$rows = q_all("SELECT COALESCE($col, 'Not set') AS label, COUNT(*) campaigns, SUM(a.amount) amount, SUM(a.views) views, SUM(a.clicks) clicks, SUM(a.leads) leads, SUM(a.sql_count) sql_count, SUM(a.mql_count) mql_count, SUM(a.junk_count) junk_count
    FROM ad_campaigns a " . ($join ? "LEFT JOIN $join" : '') . " WHERE $w GROUP BY COALESCE($col, 'Not set') ORDER BY SUM(a.leads) DESC", $p);
foreach ($rows as &$r) {
    foreach (['campaigns', 'views', 'clicks', 'leads', 'sql_count', 'mql_count', 'junk_count'] as $k) $r[$k] = (int)$r[$k];
    $r['amount'] = (float)$r['amount'];
    $r['cpl'] = $r['leads'] ? round($r['amount'] / $r['leads'], 2) : null;
    $r['sql_rate'] = $r['leads'] ? round($r['sql_count'] * 100 / $r['leads'], 1) : null;
}
// Totals straight from campaigns, so a campaign on two platforms is not counted twice in the total
$t = q_one("SELECT COUNT(*) campaigns, COALESCE(SUM(a.amount),0) amount, COALESCE(SUM(a.views),0) views, COALESCE(SUM(a.clicks),0) clicks, COALESCE(SUM(a.leads),0) leads, COALESCE(SUM(a.sql_count),0) sql_count, COALESCE(SUM(a.mql_count),0) mql_count, COALESCE(SUM(a.junk_count),0) junk_count FROM ad_campaigns a WHERE $w", $p);
foreach ($t as $k => $v) $t[$k] = $k === 'amount' ? (float)$v : (int)$v;
ok(['by' => $by, 'rows' => $rows, 'totals' => $t, 'multi_count' => $by === 'platform']);
