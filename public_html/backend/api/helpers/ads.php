<?php
// Ad campaign helpers: platforms (many per campaign) and poster expiry

/** Platform ids sent by the client, or null when the request does not touch platforms */
function ad_platform_ids_from(array $data): ?array {
    if (array_key_exists('platform_ids', $data)) $raw = $data['platform_ids'];
    elseif (array_key_exists('platform_id', $data)) $raw = $data['platform_id'];
    else return null;
    if ($raw === null || $raw === '') return [];
    if (is_string($raw)) $raw = $raw === '' ? [] : explode(',', $raw);
    if (!is_array($raw)) $raw = [$raw];
    $ids = [];
    foreach ($raw as $v) {
        if (is_array($v) || !preg_match('/^\d+$/', trim((string)$v))) throw new ValidationError('Choose valid platforms.', ['platform_ids' => 'Choose valid platforms.']);
        $n = (int)$v;
        if ($n > 0 && !in_array($n, $ids, true)) $ids[] = $n;
    }
    if (count($ids) > 20) throw new ValidationError('Choose at most 20 platforms.', ['platform_ids' => 'Choose at most 20 platforms.']);
    return $ids;
}

/** Adds platform_ids, platforms [{id,name}] and platform_name ("Instagram, Facebook") to campaign rows in one query */
function attach_ad_platforms(array $rows): array {
    if (!$rows) return $rows;
    $ids = array_values(array_unique(array_map(fn($r) => (int)$r['id'], $rows)));
    $in = implode(',', array_fill(0, count($ids), '?'));
    $by = [];
    foreach (q_all("SELECT ap.ad_campaign_id cid, p.id, p.name FROM ad_campaign_platforms ap JOIN platforms p ON p.id = ap.platform_id WHERE ap.ad_campaign_id IN ($in) ORDER BY p.name", $ids) as $p) {
        $by[(int)$p['cid']][] = ['id' => (int)$p['id'], 'name' => $p['name']];
    }
    foreach ($rows as &$r) {
        $list = $by[(int)$r['id']] ?? [];
        $r['platforms'] = $list;
        $r['platform_ids'] = array_column($list, 'id');
        $r['platform_name'] = $list ? implode(', ', array_column($list, 'name')) : null;
    }
    return $rows;
}

/**
 * Poster expiry. A poster (ad campaign) is open for new WhatsApp enquiries until the end of its end date
 * in the app time zone (Asia/Kolkata). A poster with no end date stays open (there was no earlier rule).
 */
function poster_is_open(?string $endDate): bool { return $endDate === null || $endDate === '' || $endDate >= today(); }
