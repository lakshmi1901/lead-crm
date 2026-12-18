<?php
// Shared lead rules for call + WhatsApp enquiries
const LEAD_TYPES = ['SQL', 'MQL', 'JUNK', 'UNKNOWN'];
const LEAD_STATUSES = ['NEW', 'CONTACTED', 'INTERESTED', 'FOLLOW_UP', 'VISIT_SCHEDULED', 'JOINED', 'NOT_INTERESTED'];
const CLOSED_STATUSES = ['JOINED', 'NOT_INTERESTED'];
const CALL_OUTCOMES = ['CONNECTED', 'NO_ANSWER', 'BUSY', 'SWITCHED_OFF', 'CALL_BACK', 'WRONG_NUMBER'];
const VISIT_STATUSES = ['SCHEDULED', 'VISITED', 'NOT_VISITED', 'RESCHEDULED'];
const LEAD_TABLES = ['call' => 'call_enquiries', 'whatsapp' => 'whatsapp_enquiries'];

function lead_table(string $source): string {
    if (!isset(LEAD_TABLES[$source])) throw new ValidationError('Unknown lead source.');
    return LEAD_TABLES[$source];
}
/** Closed lead (joined / not interested / junk) never keeps a next call date. $old: the stored row on an update,
 *  so a quick change of only the status or only the type still sees the whole lead. */
function apply_lead_rules(array $row, ?array $old = null): array {
    $status = array_key_exists('lead_status', $row) ? $row['lead_status'] : ($old['lead_status'] ?? '');
    $type = array_key_exists('lead_type', $row) ? $row['lead_type'] : ($old['lead_type'] ?? '');
    if (in_array($status, CLOSED_STATUSES, true) || $type === 'JUNK') $row['next_call_date'] = null;
    return $row;
}
/** Fetch a lead the user is allowed to see */
function lead_for_user(string $source, int $id, array $user): array {
    $t = lead_table($source);
    $row = q_one("SELECT * FROM $t WHERE id = ?", [$id]);
    if (!$row) throw new HttpError(404, 'This lead no longer exists.');
    if ($user['role'] === 'telecaller' && (int)$row['assigned_to'] !== $user['id']) throw new HttpError(403, 'This lead is assigned to someone else.');
    if ($user['role'] === 'marketing') throw new HttpError(403, 'You do not have access to this.');
    return $row;
}
/** Same phone in any lead table (except this record) */
function find_duplicates(string $phone, string $source, ?int $id): array {
    $out = [];
    foreach (LEAD_TABLES as $src => $t) {
        $rows = q_all("SELECT id, name, enquiry_date FROM $t WHERE phone = ?" . ($src === $source && $id ? ' AND id <> ' . (int)$id : ''), [$phone]);
        foreach ($rows as $r) $out[] = ['source' => $src, 'id' => (int)$r['id'], 'name' => $r['name'], 'enquiry_date' => $r['enquiry_date']];
    }
    return $out;
}
function call_records_for(string $source, int $leadId): array {
    $recs = q_all('SELECT * FROM call_records WHERE lead_source = ? AND lead_id = ? ORDER BY called_at DESC, id DESC', [$source, $leadId]);
    if (!$recs) return [];
    $ids = array_map(fn($r) => (int)$r['id'], $recs);
    $in = implode(',', $ids);
    $reviews = q_all("SELECT * FROM call_reviews WHERE call_record_id IN ($in) ORDER BY created_at ASC");
    $by = [];
    foreach ($reviews as $rv) $by[(int)$rv['call_record_id']][] = int_row($rv, ['id', 'call_record_id', 'user_id', 'score']);
    foreach ($recs as &$r) {
        $r = int_row($r, ['id', 'lead_id', 'caller_user_id', 'duration_sec', 'created_by']);
        $r['reviews'] = $by[$r['id']] ?? [];
        $n = count($r['reviews']);
        $r['avg_score'] = $n ? round(array_sum(array_column($r['reviews'], 'score')) / $n, 1) : null;
    }
    return $recs;
}

function delete_lead_children(string $source, int $id): void {
    foreach (q_all('SELECT id, recording_path FROM call_records WHERE lead_source = ? AND lead_id = ?', [$source, $id]) as $r) {
        remove_upload($r['recording_path']);
        q('DELETE FROM call_reviews WHERE call_record_id = ?', [$r['id']]);
    }
    q('DELETE FROM call_records WHERE lead_source = ? AND lead_id = ?', [$source, $id]);
    q('DELETE FROM office_visits WHERE lead_source = ? AND lead_id = ?', [$source, $id]);
}
/** Map sheet words (yes / will later / sql ...) to our enums */
function import_lead_transform(array $d): array {
    $s = strtoupper(trim((string)($d['lead_status'] ?? '')));
    $map = ['YES' => 'JOINED', 'JOINED' => 'JOINED', 'NO' => 'NOT_INTERESTED', 'NOT INTERESTED' => 'NOT_INTERESTED', 'WILL LATER' => 'FOLLOW_UP', 'FOLLOW UP' => 'FOLLOW_UP', 'FOLLOW-UP' => 'FOLLOW_UP', 'PENDING' => 'NEW', 'NEW' => 'NEW', 'CONTACTED' => 'CONTACTED', 'INTERESTED' => 'INTERESTED', 'VISIT' => 'VISIT_SCHEDULED', 'VISIT SCHEDULED' => 'VISIT_SCHEDULED'];
    $d['lead_status'] = $map[$s] ?? ($s === '' ? null : 'NEW');
    $t = strtoupper(trim((string)($d['lead_type'] ?? '')));
    $d['lead_type'] = in_array($t, LEAD_TYPES, true) ? $t : null;
    return $d;
}
