<?php
// Add or rename an item; CTA options can also be turned on or off
require __DIR__ . '/../bootstrap.php';
require_method('POST');
require_auth(['admin', 'marketing']);
$all = require __DIR__ . '/_masters.php';
$t = (string)input('type');
if (!isset($all[$t])) throw new ValidationError('Unknown list.');
$cfg = $all[$t];
$id = (int)input('id', 0);
$old = $id ? q_one("SELECT * FROM $t WHERE id = ?", [$id]) : null;
if ($id && !$old) throw new HttpError(404, 'This item no longer exists.');
$row = [];
if (!$old || input('name') !== null) {
    $row = clean_fields(['name' => ['type' => !empty($cfg['person']) ? 'name' : 'string', 'max' => $cfg['max'], 'required' => true, 'label' => $cfg['label']]], ['name' => input('name')], false, $old);
    if (q_val("SELECT id FROM $t WHERE LOWER(name) = LOWER(?) AND id <> ?", [$row['name'], $id])) throw new ValidationError('This name is already in the list.', ['name' => 'This name is already in the list.']);
}
if (!empty($cfg['has_active']) && input('is_active') !== null) $row['is_active'] = (int)(bool)input('is_active');
db()->beginTransaction();
try {
    if ($old) {
        if ($row) update($t, $id, $row);
        // CTA is stored on campaigns as text: a rename carries over so reports stay together
        if (isset($row['name']) && $row['name'] !== $old['name']) foreach ($cfg['used_by_name'] ?? [] as [$tab, $col]) q("UPDATE $tab SET $col = ? WHERE $col = ?", [$row['name'], $old['name']]);
    } else {
        if (!empty($cfg['has_active'])) $row += ['is_active' => 1, 'sort_order' => (int)q_val("SELECT COALESCE(MAX(sort_order), 0) + 1 FROM $t"), 'created_at' => now()];
        $id = insert($t, $row);
    }
    db()->commit();
} catch (Throwable $e) { db()->rollBack(); throw $e; }
$item = q_one("SELECT * FROM $t WHERE id = ?", [$id]);
ok(['item' => ['id' => $id, 'name' => $item['name'], 'is_active' => isset($item['is_active']) ? (int)$item['is_active'] : null]]);
