<?php
require __DIR__ . '/../bootstrap.php';
require_auth();
$out = [];
foreach (require __DIR__ . '/_masters.php' as $t => $cfg) {
    $active = !empty($cfg['has_active']);
    $rows = q_all($active ? "SELECT id, name, is_active FROM $t ORDER BY sort_order, id" : "SELECT id, name FROM $t ORDER BY name");
    foreach ($rows as &$r) {
        $r['id'] = (int)$r['id'];
        if ($active) $r['is_active'] = (int)$r['is_active'];
        $r['uses'] = master_uses($cfg, $r);
    }
    unset($r);
    $out[$t] = $rows;
}
ok(['masters' => $out]);
