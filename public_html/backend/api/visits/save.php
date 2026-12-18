<?php
// Create / reschedule / set status of an office visit. VISITED + joined marks the lead as joined.
require __DIR__ . '/../bootstrap.php';
require_method('POST');
$user = require_auth(LEAD_ROLES);
$d = body();
$id = (int)($d['id'] ?? 0);
if ($id) {
    $v = q_one('SELECT * FROM office_visits WHERE id = ?', [$id]);
    if (!$v) throw new HttpError(404, 'This visit no longer exists.');
    $source = $v['lead_source']; $leadId = (int)$v['lead_id'];
} else { $source = (string)($d['source'] ?? ''); $leadId = (int)($d['lead_id'] ?? 0); }
$table = lead_table($source);
lead_for_user($source, $leadId, $user);
$row = clean_fields([
    'visit_date' => ['type' => 'date', 'required' => !$id, 'label' => 'Visit date'],
    'visit_time' => ['type' => 'string', 'max' => 5, 'label' => 'Visit time'],
    'status' => ['type' => 'enum', 'options' => VISIT_STATUSES, 'default' => 'SCHEDULED', 'label' => 'Visit status'],
    'notes' => ['type' => 'text', 'max' => LIMITS['notes'], 'label' => 'Notes'],
], $d, (bool)$id, $id ? $v : null);
if (!empty($row['visit_time']) && !preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $row['visit_time'])) throw new ValidationError('Visit time is not valid.', ['visit_time' => 'Visit time is not valid.']);
$row['updated_at'] = now();
if ($id) update('office_visits', $id, $row);
else $id = insert('office_visits', array_merge($row, ['lead_source' => $source, 'lead_id' => $leadId, 'created_by' => $user['id'], 'created_at' => now()]));
if (($row['status'] ?? '') === 'VISITED' && !empty($d['joined'])) q("UPDATE $table SET lead_status = 'JOINED', next_call_date = NULL, updated_at = ? WHERE id = ?", [now(), $leadId]);
elseif (!$id || ($row['status'] ?? '') === 'SCHEDULED') q("UPDATE $table SET lead_status = 'VISIT_SCHEDULED', updated_at = ? WHERE id = ? AND lead_status NOT IN ('JOINED','NOT_INTERESTED')", [now(), $leadId]);
ok(['visit' => q_one('SELECT * FROM office_visits WHERE id = ?', [$id])]);
