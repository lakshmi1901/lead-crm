<?php
// Generic list / save / delete / export / import driven by api/<module>/_module.php
function load_module(string $dir): array { return require $dir . '/_module.php'; }
/** Apply the module's per-row and whole-list mappers (e.g. attach the platforms of each campaign) */
function crud_map(array $m, array $rows): array {
    if (!empty($m['map_row'])) $rows = array_map($m['map_row'], $rows);
    if (!empty($m['map_rows'])) $rows = ($m['map_rows'])($rows);
    return $rows;
}
/** One record in the same shape as the list */
function crud_get(array $m, int $id): ?array {
    $rec = q_one("SELECT {$m['select']} FROM {$m['from']} WHERE {$m['alias']}.id = ?", [$id]);
    return $rec ? crud_map($m, [$rec])[0] : null;
}

function crud_where(array $m, array $user, array $params): array {
    $a = $m['alias'];
    $w = ['1=1']; $p = [];
    if (!empty($m['owner_field']) && $user['role'] === 'telecaller') { $w[] = "$a.{$m['owner_field']} = ?"; $p[] = $user['id']; }
    $qv = trim((string)($params['q'] ?? ''));
    if ($qv !== '' && !empty($m['search'])) {
        $parts = [];
        foreach ($m['search'] as $col) { $parts[] = "$col LIKE ?"; $p[] = '%' . $qv . '%'; }
        $digits = preg_replace('/\D+/', '', $qv);
        if (strlen($digits) >= 3 && !empty($m['phone_col'])) { $parts[] = "{$m['phone_col']} LIKE ?"; $p[] = '%' . $digits . '%'; }
        $w[] = '(' . implode(' OR ', $parts) . ')';
    }
    foreach ($m['filters'] ?? [] as $key => $col) {
        $v = $params[$key] ?? '';
        if ($v === '' || $v === null) continue;
        if (is_array($col)) { // ['sql' => 'EXISTS (... = ?)', 'none' => 'NOT EXISTS (...)']
            if ($v === 'none') { $w[] = $col['none']; continue; }
            $w[] = $col['sql']; $p[] = $v; continue;
        }
        if ($v === 'none') { $w[] = "$col IS NULL"; continue; }
        $w[] = "$col = ?"; $p[] = $v;
    }
    if (!empty($m['date_col'])) {
        if (!empty($params['from'])) { $w[] = "{$m['date_col']} >= ?"; $p[] = norm_date($params['from']); }
        if (!empty($params['to'])) { $w[] = "{$m['date_col']} <= ?"; $p[] = norm_date($params['to']); }
    }
    if (!empty($m['next_col']) && !empty($params['due'])) { $w[] = "{$m['next_col']} IS NOT NULL AND {$m['next_col']} <= ?"; $p[] = today(); }
    return [implode(' AND ', $w), $p];
}

function crud_list(array $m, array $user, array $extra = []): void {
    $params = $_GET;
    [$where, $p] = crud_where($m, $user, $params);
    $per = max(1, min(200, (int)($params['per_page'] ?? 50)));
    $page = max(1, (int)($params['page'] ?? 1));
    $total = (int)q_val("SELECT COUNT(*) FROM {$m['from']} WHERE $where", $p);
    $rows = q_all("SELECT {$m['select']} FROM {$m['from']} WHERE $where ORDER BY {$m['order']} LIMIT $per OFFSET " . (($page - 1) * $per), $p);
    $rows = crud_map($m, $rows);
    $out = ['rows' => $rows, 'total' => $total, 'page' => $page, 'per_page' => $per];
    foreach ($m['count_by'] ?? [] as $key => $col) {
        $counts = [];
        foreach (q_all("SELECT $col k, COUNT(*) c FROM {$m['from']} WHERE $where GROUP BY $col", $p) as $r) $counts[$r['k'] ?? 'none'] = (int)$r['c'];
        $out['counts'][$key] = $counts;
    }
    ok(array_merge($out, $extra));
}

function crud_save(array $m, array $user, ?array $data = null, bool $returnId = false) {
    $data = $data ?? body();
    $id = (int)($data['id'] ?? 0);
    $existing = null;
    if ($id) {
        $existing = q_one("SELECT * FROM {$m['table']} WHERE id = ?", [$id]);
        if (!$existing) throw new HttpError(404, 'This record no longer exists.');
        if (!empty($m['owner_field']) && $user['role'] === 'telecaller' && (int)$existing[$m['owner_field']] !== $user['id']) throw new HttpError(403, 'This lead is assigned to someone else.');
    }
    $row = clean_fields($m['fields'], $data, (bool)$id && !empty($data['_partial']), $existing);
    if (!empty($m['owner_field']) && $user['role'] === 'telecaller') {
        $row[$m['owner_field']] = $existing ? (int)$existing[$m['owner_field']] : $user['id'];
    }
    if (!empty($m['before_save'])) $row = ($m['before_save'])($row, $existing, $user, $data);
    if (!empty($m['dup_check']) && empty($data['force']) && !empty($row['phone'])) {
        $changed = !$existing || $existing['phone'] !== $row['phone'];
        if ($changed) {
            $d = find_duplicates($row['phone'], $m['source'], $id ?: null);
            if ($d) throw new HttpError(409, 'This phone number already exists.', ['duplicates' => $d]);
        }
    }
    $row['updated_at'] = now();
    $own = !db()->inTransaction();
    if ($own) db()->beginTransaction();
    try {
        if ($existing) update($m['table'], $id, $row);
        else { $row['created_at'] = now(); $row['created_by'] = $user['id']; $id = insert($m['table'], $row); }
        if (!empty($m['after_save'])) ($m['after_save'])($id, $data, $existing, $user);
        if ($own) db()->commit();
    } catch (Throwable $e) { if ($own) db()->rollBack(); throw $e; }
    if ($returnId) return $id;
    ok(['record' => crud_get($m, $id), 'id' => $id]);
}

function crud_delete(array $m, array $user): void {
    require_method('POST');
    $id = (int)input('id');
    $row = q_one("SELECT * FROM {$m['table']} WHERE id = ?", [$id]);
    if (!$row) throw new HttpError(404, 'This record no longer exists.');
    if (!empty($m['owner_field']) && $user['role'] === 'telecaller' && (int)$row[$m['owner_field']] !== $user['id']) throw new HttpError(403, 'This lead is assigned to someone else.');
    if (!empty($m['before_delete'])) ($m['before_delete'])($row);
    q("DELETE FROM {$m['table']} WHERE id = ?", [$id]);
    ok(['id' => $id]);
}

function csv_cell($v): string {
    $v = (string)($v ?? '');
    if ($v !== '' && in_array($v[0], ['=', '+', '-', '@'], true) && !is_numeric($v)) $v = "'" . $v; // formula injection guard
    return '"' . str_replace('"', '""', $v) . '"';
}
function crud_export_csv(array $m, array $user, string $filename): void {
    [$where, $p] = crud_where($m, $user, $_GET);
    $rows = crud_map($m, q_all("SELECT {$m['select']} FROM {$m['from']} WHERE $where ORDER BY {$m['order']}", $p));
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '-' . today() . '.csv"');
    echo "\xEF\xBB\xBF";
    echo implode(',', array_map('csv_cell', array_keys($m['export']))) . "\r\n";
    foreach ($rows as $r) {
        $line = [];
        foreach ($m['export'] as $key) $line[] = csv_cell(is_callable($key) ? $key($r) : ($r[$key] ?? ''));
        echo implode(',', $line) . "\r\n";
    }
    exit;
}

function master_id(string $table, ?string $name, bool $create = true): ?int {
    $name = squish((string)$name);
    if ($name === '') return null;
    $all = require API_ROOT . '/masters/_masters.php';
    if (isset($all[$table]) && mb_strlen($name) > $all[$table]['max']) throw new ValidationError("\"$name\" is longer than {$all[$table]['max']} characters.");
    $id = q_val("SELECT id FROM $table WHERE LOWER(name) = LOWER(?)", [$name]);
    if ($id) return (int)$id;
    if (!$create) return null;
    return insert($table, ['name' => $name]);
}

function crud_handle_import(array $m, array $user): void {
    require_method('POST');
    $files = uploaded_files('file');
    if (!$files) throw new ValidationError('Choose a CSV file to import.');
    $fh = fopen($files[0]['tmp_name'], 'r');
    $head = fgetcsv($fh);
    if (!$head) throw new ValidationError('The CSV file is empty.');
    $head[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string)$head[0]);
    $norm = fn($s) => preg_replace('/[^a-z0-9]/', '', strtolower((string)$s));
    $map = [];
    foreach ($head as $i => $h) {
        foreach ($m['import'] as $field => $aliases) {
            foreach ((array)$aliases as $al) if ($norm($al) === $norm($h)) { $map[$i] = $field; break 2; }
        }
    }
    if (!in_array('phone', $map, true)) throw new ValidationError('The CSV needs a phone number column.');
    lenient_phone(true); // sheets often have +91, spaces or dashes
    $added = 0; $skipped = []; $line = 1;
    db()->beginTransaction();
    try {
        while (($cells = fgetcsv($fh)) !== false) {
            $line++;
            if (!array_filter($cells, fn($c) => trim((string)$c) !== '')) continue;
            $d = [];
            foreach ($map as $i => $field) $d[$field] = $cells[$i] ?? null;
            try {
                foreach ($m['import_lookups'] ?? [] as $field => $table) {
                    if (array_key_exists($field, $d)) { $d[$field . '_id'] = master_id($table, $d[$field]); unset($d[$field]); }
                }
                if (!empty($m['import_transform'])) $d = ($m['import_transform'])($d);
                $d['force'] = !empty($_POST['allow_duplicates']);
                $phone = norm_phone($d['phone'] ?? '');
                if (empty($_POST['allow_duplicates']) && $phone && find_duplicates($phone, $m['source'], null)) { $skipped[] = "Row $line: duplicate phone"; continue; }
                crud_save($m, $user, $d, true);
                $added++;
            } catch (ValidationError $e) { $skipped[] = "Row $line: " . $e->getMessage(); }
        }
        db()->commit();
    } catch (Throwable $e) { db()->rollBack(); throw $e; }
    ok(['added' => $added, 'skipped' => count($skipped), 'messages' => array_slice($skipped, 0, 50)]);
}

/** How many records use a master list item */
function master_uses(array $cfg, array $item): int {
    $n = 0;
    foreach ($cfg['used_in'] ?? [] as [$tab, $col]) $n += (int)q_val("SELECT COUNT(*) FROM $tab WHERE $col = ?", [$item['id']]);
    foreach ($cfg['used_by_name'] ?? [] as [$tab, $col]) $n += (int)q_val("SELECT COUNT(*) FROM $tab WHERE $col = ?", [$item['name']]);
    return $n;
}
