<?php
require __DIR__ . '/../bootstrap.php';
$user = require_auth(AD_ROLES);
$m = load_module(__DIR__);
[$where, $p] = crud_where($m, $user, $_GET);
$totals = q_one("SELECT COUNT(*) campaigns, COALESCE(SUM(a.amount),0) amount, COALESCE(SUM(a.views),0) views, COALESCE(SUM(a.clicks),0) clicks, COALESCE(SUM(a.leads),0) leads, COALESCE(SUM(a.sql_count),0) sql_count, COALESCE(SUM(a.mql_count),0) mql_count, COALESCE(SUM(a.junk_count),0) junk_count FROM {$m['from']} WHERE $where", $p);
foreach ($totals as $k => $v) $totals[$k] = $v + 0;
crud_list($m, $user, ['totals' => $totals]);
