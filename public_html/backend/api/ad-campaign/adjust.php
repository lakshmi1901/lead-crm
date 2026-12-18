<?php
// Plus / minus a counter (leads, views, clicks, sql_count, mql_count, junk_count, amount) without opening the form
require __DIR__ . '/../bootstrap.php';
require_method('POST');
$user = require_auth(AD_ROLES);
$m = load_module(__DIR__);
$id = (int)input('id');
$field = (string)input('field');
if (!in_array($field, AD_COUNTERS, true)) throw new ValidationError('Unknown counter.');
$delta = input('delta');
$set = input('value');
$row = q_one('SELECT * FROM ad_campaigns WHERE id = ?', [$id]);
if (!$row) throw new HttpError(404, 'This campaign no longer exists.');
foreach (['value' => $set, 'delta' => $delta] as $k => $x) {
    if ($x === null || $x === '') continue;
    if (!is_numeric($x) || abs((float)$x) > ($field === 'amount' ? MAX_MONEY : MAX_COUNT)) throw new ValidationError('Enter a valid number.');
}
$cur = $field === 'amount' ? (float)$row[$field] : (int)$row[$field];
if ($set !== null && $set !== '') $new = $field === 'amount' ? (float)$set : (int)$set;
else $new = $cur + ($field === 'amount' ? (float)$delta : (int)$delta);
$new = min($field === 'amount' ? MAX_MONEY : MAX_COUNT, max(0, $new));
$upd = [$field => $new, 'updated_at' => now()];
// A new SQL / MQL / junk lead is also a lead
if (in_array($field, ['sql_count', 'mql_count', 'junk_count'], true)) {
    $sum = ($field === 'sql_count' ? $new : (int)$row['sql_count']) + ($field === 'mql_count' ? $new : (int)$row['mql_count']) + ($field === 'junk_count' ? $new : (int)$row['junk_count']);
    if ($sum > (int)$row['leads']) $upd['leads'] = $sum;
}
update('ad_campaigns', $id, $upd);
ok(['record' => crud_get($m, $id)]);
