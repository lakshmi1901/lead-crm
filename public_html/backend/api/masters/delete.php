<?php
// Only the super admin can delete list items. An item that is in use needs force=1:
// the records that use it keep everything else and just lose this value.
require __DIR__ . '/../bootstrap.php';
require_method('POST');
require_super();
$all = require __DIR__ . '/_masters.php';
$t = (string)input('type');
if (!isset($all[$t])) throw new ValidationError('Unknown list.');
$cfg = $all[$t];
$id = (int)input('id');
$row = q_one("SELECT * FROM $t WHERE id = ?", [$id]);
if (!$row) throw new HttpError(404, 'This item no longer exists.');
$n = master_uses($cfg, $row);
if ($n && !input('force')) throw new ValidationError("This item is used in $n records. Delete it anyway to remove it from those records.");
db()->beginTransaction();
try {
    foreach ($cfg['used_in'] ?? [] as [$tab, $col]) {
        if ($tab === 'ad_campaign_platforms') q("DELETE FROM $tab WHERE $col = ?", [$id]);
        else q("UPDATE $tab SET $col = NULL WHERE $col = ?", [$id]);
    }
    foreach ($cfg['used_by_name'] ?? [] as [$tab, $col]) q("UPDATE $tab SET $col = NULL WHERE $col = ?", [$row['name']]);
    if ($t === 'platforms') q('UPDATE ad_campaigns SET platform_id = NULL WHERE platform_id = ?', [$id]);
    q("DELETE FROM $t WHERE id = ?", [$id]);
    db()->commit();
} catch (Throwable $e) { db()->rollBack(); throw $e; }
ok(['id' => $id, 'cleared' => $n]);
