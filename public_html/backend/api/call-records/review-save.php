<?php
// Each member has one review per call record: score 0-10 + text. Saving again updates it.
require __DIR__ . '/../bootstrap.php';
require_method('POST');
$user = require_auth(LEAD_ROLES);
$r = q_one('SELECT * FROM call_records WHERE id = ?', [(int)input('call_record_id')]);
if (!$r) throw new HttpError(404, 'This call record no longer exists.');
lead_for_user($r['lead_source'], (int)$r['lead_id'], $user);
$score = input('score');
if ($score === null || $score === '' || !preg_match('/^\d{1,2}$/', (string)$score) || (int)$score > 10) throw new ValidationError('Give a score from 0 to 10.', ['score' => 'Give a score from 0 to 10.']);
$text = trim((string)input('review', ''));
if (mb_strlen($text) > LIMITS['notes']) throw new ValidationError('Review is too long (max ' . LIMITS['notes'] . ' characters).', ['review' => 'Review is too long (max ' . LIMITS['notes'] . ' characters).']);
$existing = q_one('SELECT id FROM call_reviews WHERE call_record_id = ? AND user_id = ?', [$r['id'], $user['id']]);
if ($existing) update('call_reviews', (int)$existing['id'], ['score' => (int)$score, 'review' => $text ?: null, 'reviewer_name' => $user['name'], 'updated_at' => now()]);
else insert('call_reviews', ['call_record_id' => $r['id'], 'user_id' => $user['id'], 'reviewer_name' => $user['name'], 'score' => (int)$score, 'review' => $text ?: null, 'created_at' => now(), 'updated_at' => now()]);
$calls = call_records_for($r['lead_source'], (int)$r['lead_id']);
ok(['call' => array_values(array_filter($calls, fn($c) => $c['id'] === (int)$r['id']))[0], 'calls' => $calls]);
