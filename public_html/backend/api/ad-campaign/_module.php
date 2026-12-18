<?php
// Ad campaign module settings. CPL and conversion are computed in SQL.
// A campaign can run on several platforms (ad_campaign_platforms). ad_campaigns.platform_id keeps the first one
// so older reports and exports still have a value.
if (!defined('AD_COUNTERS')) define('AD_COUNTERS', ['leads', 'views', 'clicks', 'sql_count', 'mql_count', 'junk_count', 'amount']);
return [
    'module' => 'ad-campaign', 'source' => 'ad', 'table' => 'ad_campaigns', 'alias' => 'a', 'date_col' => 'a.start_date',
    'select' => "a.*, pl.name AS place_name, ed.name AS editor_name, c.name AS course_name,
        CASE WHEN a.leads > 0 THEN ROUND(a.amount / a.leads, 2) ELSE NULL END AS cpl,
        CASE WHEN a.leads > 0 THEN ROUND(a.sql_count * 100.0 / a.leads, 1) ELSE NULL END AS sql_rate,
        CASE WHEN a.clicks > 0 THEN ROUND(a.leads * 100.0 / a.clicks, 1) ELSE NULL END AS conversion,
        (SELECT COUNT(*) FROM whatsapp_enquiries w WHERE w.ad_campaign_id = a.id) AS linked_leads",
    'from' => 'ad_campaigns a LEFT JOIN places pl ON pl.id = a.place_id LEFT JOIN editors ed ON ed.id = a.editor_id LEFT JOIN courses c ON c.id = a.course_id',
    'order' => 'a.start_date DESC, a.id DESC',
    'search' => ['a.title', 'a.cta', 'a.notes'],
    'filters' => [
        'place_id' => 'a.place_id', 'editor_id' => 'a.editor_id', 'course_id' => 'a.course_id',
        'platform_id' => ['sql' => 'EXISTS (SELECT 1 FROM ad_campaign_platforms ap WHERE ap.ad_campaign_id = a.id AND ap.platform_id = ?)', 'none' => 'NOT EXISTS (SELECT 1 FROM ad_campaign_platforms ap WHERE ap.ad_campaign_id = a.id)'],
    ],
    'fields' => [
        'title' => ['type' => 'string', 'max' => LIMITS['org_name'], 'required' => true, 'label' => 'Campaign name'],
        'place_id' => ['type' => 'fk', 'ref' => 'places', 'label' => 'Place'],
        'editor_id' => ['type' => 'fk', 'ref' => 'editors', 'label' => 'Editor'],
        'course_id' => ['type' => 'fk', 'ref' => 'courses', 'label' => 'Course'],
        'cta' => ['type' => 'string', 'max' => 60, 'label' => 'CTA'],
        'start_date' => ['type' => 'date', 'label' => 'Start date'], 'end_date' => ['type' => 'date', 'label' => 'End date'],
        'amount' => ['type' => 'money', 'label' => 'Amount'],
        'views' => ['type' => 'int', 'label' => 'Views'], 'clicks' => ['type' => 'int', 'label' => 'Clicks'], 'leads' => ['type' => 'int', 'label' => 'Leads'],
        'sql_count' => ['type' => 'int', 'label' => 'SQL'], 'mql_count' => ['type' => 'int', 'label' => 'MQL'], 'junk_count' => ['type' => 'int', 'label' => 'Junk'],
        'notes' => ['type' => 'text', 'max' => LIMITS['notes'], 'label' => 'Notes'],
    ],
    'before_save' => function (array $row, ?array $old, array $user, array $data = []) {
        foreach (AD_COUNTERS as $k) if (array_key_exists($k, $row) && $row[$k] === null) $row[$k] = 0;
        $start = array_key_exists('start_date', $row) ? $row['start_date'] : ($old['start_date'] ?? null);
        $end = array_key_exists('end_date', $row) ? $row['end_date'] : ($old['end_date'] ?? null);
        if ($start && $end && $end < $start) throw new ValidationError('End date cannot be before the start date.', ['end_date' => 'End date cannot be before the start date.']);
        if (isset($row['leads']) && ($row['sql_count'] ?? 0) + ($row['mql_count'] ?? 0) + ($row['junk_count'] ?? 0) > $row['leads']) $row['leads'] = ($row['sql_count'] ?? 0) + ($row['mql_count'] ?? 0) + ($row['junk_count'] ?? 0);
        // CTA must be an active option from Settings. A campaign may keep the value it already had (old or turned-off option).
        if (array_key_exists('cta', $row) && $row['cta'] !== null) {
            $keep = $old && $old['cta'] === $row['cta'];
            $opt = q_val('SELECT name FROM cta_options WHERE LOWER(name) = LOWER(?) AND is_active = 1', [$row['cta']]);
            if ($opt) $row['cta'] = $opt;
            elseif (!$keep) throw new ValidationError('Choose a CTA from the list.', ['cta' => 'Choose a CTA from the list.']);
        }
        // Platforms: array of ids (platform_ids). Older clients may still send a single platform_id.
        $ids = ad_platform_ids_from($data);
        if ($ids !== null) {
            foreach ($ids as $pid) if (!q_val('SELECT id FROM platforms WHERE id = ?', [$pid])) throw new ValidationError('A selected platform no longer exists. Reload and try again.', ['platform_ids' => 'A selected platform no longer exists.']);
            $row['platform_id'] = $ids[0] ?? null;
        }
        return $row;
    },
    'after_save' => function (int $id, array $data) {
        $ids = ad_platform_ids_from($data);
        if ($ids === null) return;
        q('DELETE FROM ad_campaign_platforms WHERE ad_campaign_id = ?', [$id]);
        foreach ($ids as $pid) insert('ad_campaign_platforms', ['ad_campaign_id' => $id, 'platform_id' => $pid]);
    },
    'map_rows' => 'attach_ad_platforms',
    'before_delete' => function (array $row) {
        remove_upload($row['image_path']);
        q('UPDATE whatsapp_enquiries SET ad_campaign_id = NULL WHERE ad_campaign_id = ?', [$row['id']]);
        q('DELETE FROM ad_campaign_platforms WHERE ad_campaign_id = ?', [$row['id']]);
    },
    'export' => ['Campaign' => 'title', 'Place' => 'place_name', 'Platforms' => 'platform_name', 'Editor' => 'editor_name', 'Course' => 'course_name', 'CTA' => 'cta', 'Start' => 'start_date', 'End' => 'end_date', 'Amount' => 'amount', 'Views' => 'views', 'Clicks' => 'clicks', 'Leads' => 'leads', 'SQL' => 'sql_count', 'MQL' => 'mql_count', 'Junk' => 'junk_count', 'CPL' => 'cpl', 'Conversion %' => 'conversion', 'Linked WhatsApp leads' => 'linked_leads', 'Notes' => 'notes'],
];
