<?php
// Add or edit a call record. Multipart: optional "recording" audio file.
// Also updates the lead: status, type, next call date, (WhatsApp) date of call + response, optional office visit.
require __DIR__ . '/../bootstrap.php';
require_method('POST');
$user = require_auth(LEAD_ROLES);
$d = body();
$source = (string)($d['source'] ?? '');
$table = lead_table($source);
$leadId = (int)($d['lead_id'] ?? 0);
$lead = lead_for_user($source, $leadId, $user);
$id = (int)($d['id'] ?? 0);
$old = $id ? q_one('SELECT * FROM call_records WHERE id = ? AND lead_source = ? AND lead_id = ?', [$id, $source, $leadId]) : null;
if ($id && !$old) throw new HttpError(404, 'This call record no longer exists.');

$calledAt = trim((string)($d['called_at'] ?? ''));
if ($calledAt === '') $calledAt = now();
else {
    $ts = preg_match('/^\d{4}-\d{2}-\d{2}[T ]\d{2}:\d{2}(:\d{2})?$/', $calledAt) ? strtotime(str_replace('T', ' ', $calledAt)) : false;
    if (!$ts || date('Y', $ts) < 2000) throw new ValidationError('Date and time of the call is not valid.', ['called_at' => 'Date and time of the call is not valid.']);
    if ($ts > time() + 86400) throw new ValidationError('The call cannot be in the future.', ['called_at' => 'The call cannot be in the future.']);
    $calledAt = date('Y-m-d H:i:s', $ts);
}
$rec = clean_fields([
    'caller_name' => ['type' => 'name', 'max' => LIMITS['person_name'], 'required' => true, 'label' => 'Caller name'],
    'caller_user_id' => ['type' => 'fk', 'ref' => 'users', 'label' => 'Caller'],
    'outcome' => ['type' => 'enum', 'options' => CALL_OUTCOMES, 'label' => 'Call outcome'],
    'duration_sec' => ['type' => 'int', 'max' => 14400, 'label' => 'Duration'],
    'notes' => ['type' => 'text', 'max' => LIMITS['notes'], 'label' => 'Notes'],
], $d, false, $old);
$rec['called_at'] = $calledAt;

$leadUpd = clean_fields([
    'lead_status' => ['type' => 'enum', 'options' => LEAD_STATUSES, 'label' => 'Lead status'],
    'lead_type' => ['type' => 'enum', 'options' => LEAD_TYPES, 'label' => 'Lead type'],
    'next_call_date' => ['type' => 'date', 'label' => 'Next call date'],
], $d, true);
foreach (['lead_status', 'lead_type'] as $k) if (array_key_exists($k, $leadUpd) && $leadUpd[$k] === null) unset($leadUpd[$k]);

$visit = null;
if (!empty($d['visit_date'])) {
    $vd = norm_date($d['visit_date']);
    if (!$vd) throw new ValidationError('Visit date is not valid.', ['visit_date' => 'Visit date is not valid.']);
    $vt = trim((string)($d['visit_time'] ?? ''));
    if ($vt !== '' && !preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $vt)) throw new ValidationError('Visit time is not valid.', ['visit_time' => 'Visit time is not valid.']);
    $vt = $vt === '' ? null : $vt;
    $visit = ['visit_date' => $vd, 'visit_time' => $vt];
    $leadUpd['lead_status'] = $leadUpd['lead_status'] ?? 'VISIT_SCHEDULED';
}

$files = uploaded_files('recording');
$recordingPath = null;
if ($files && $files[0]['error'] !== UPLOAD_ERR_NO_FILE) $recordingPath = save_audio($files[0], $source . '-' . $leadId);

db()->beginTransaction();
try {
    if ($recordingPath) { if ($old) remove_upload($old['recording_path']); $rec['recording_path'] = $recordingPath; }
    elseif (!empty($d['remove_recording']) && $old) { remove_upload($old['recording_path']); $rec['recording_path'] = null; }
    if ($old) update('call_records', $id, $rec);
    else $id = insert('call_records', array_merge($rec, ['lead_source' => $source, 'lead_id' => $leadId, 'created_by' => $user['id'], 'created_at' => now()]));

    $merged = array_merge($lead, $leadUpd);
    $leadUpd = apply_lead_rules(array_merge($leadUpd, ['lead_status' => $merged['lead_status'], 'lead_type' => $merged['lead_type']]));
    if ($source === 'whatsapp' && !$old) {
        $leadUpd['date_of_call'] = substr($calledAt, 0, 10);
        $labels = ['CONNECTED' => 'Connected', 'NO_ANSWER' => 'No answer', 'BUSY' => 'Busy', 'SWITCHED_OFF' => 'Switched off', 'CALL_BACK' => 'Call back', 'WRONG_NUMBER' => 'Wrong number'];
        $resp = trim(($labels[$rec['outcome']] ?? '') . ($rec['notes'] ? ' - ' . $rec['notes'] : ''), ' -');
        if ($resp !== '') $leadUpd['call_response'] = mb_substr($resp, 0, 255);
    }
    $leadUpd['updated_at'] = now();
    update($table, $leadId, $leadUpd);
    if ($visit) insert('office_visits', array_merge($visit, ['lead_source' => $source, 'lead_id' => $leadId, 'status' => 'SCHEDULED', 'created_by' => $user['id'], 'created_at' => now(), 'updated_at' => now()]));
    db()->commit();
} catch (Throwable $e) { db()->rollBack(); if ($recordingPath) remove_upload($recordingPath); throw $e; }

$all = call_records_for($source, $leadId);
$one = array_values(array_filter($all, fn($r) => $r['id'] === $id))[0] ?? null;
ok(['call' => $one, 'calls' => $all]);
