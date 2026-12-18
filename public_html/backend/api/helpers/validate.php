<?php
// Field validation + normalisation (server side mirror of frontend/src/lib/validate.js)

// Length limits used across the app. Keep in step with frontend/src/lib/validate.js and install/schema.sql.
const LIMITS = [
    'person_name' => 50,     // lead name, member name, caller name, poster editor
    'org_name' => 100,       // course / institution / campaign name
    'short' => 60,           // place, source, platform
    'cta' => 40,
    'email' => 100,
    'address' => 250,
    'notes' => 1000,         // remarks, notes, reviews
    'password_min' => 6,
    'password_max' => 72,    // bcrypt only uses the first 72 bytes
];
const MAX_COUNT = 1000000000;        // views, clicks, leads
const MAX_MONEY = 9999999999.99;     // DECIMAL(12,2)

/** When true, phone numbers from CSV imports may contain +91, spaces and dashes */
function lenient_phone(?bool $set = null): bool {
    static $on = false;
    if ($set !== null) $on = $set;
    return $on;
}
function norm_phone($v): ?string {
    $d = preg_replace('/\D+/', '', (string)$v);
    if ($d === '') return null;
    if (strlen($d) === 12 && str_starts_with($d, '91')) $d = substr($d, 2);
    if (strlen($d) === 11 && $d[0] === '0') $d = substr($d, 1);
    return $d;
}
function valid_phone(?string $d): bool { return $d !== null && preg_match('/^[6-9]\d{9}$/', $d) === 1; }
/** Letters in any script (Tamil included), marks, spaces, dots for initials, apostrophes and hyphens */
function valid_person_name(string $v): bool { return preg_match("/^[\\p{L}\\p{M}][\\p{L}\\p{M}\\s.'’\\-]*$/u", $v) === 1; }
function norm_date($v): ?string {
    $v = trim((string)$v);
    if ($v === '') return null;
    if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $v, $m)) return checkdate((int)$m[2], (int)$m[3], (int)$m[1]) ? $v : null;
    if (preg_match('#^(\d{1,2})[/.-](\d{1,2})[/.-](\d{2,4})$#', $v, $m)) {
        $y = strlen($m[3]) === 2 ? '20' . $m[3] : $m[3];
        if (checkdate((int)$m[2], (int)$m[1], (int)$y)) return sprintf('%04d-%02d-%02d', $y, $m[2], $m[1]);
        return null;
    }
    $t = strtotime($v);
    return $t ? date('Y-m-d', $t) : null;
}
/** Collapse runs of spaces inside single-line text (keeps Tamil and other scripts intact) */
function squish(string $v): string { return trim(preg_replace('/[ \t\x{00A0}]+/u', ' ', $v)); }

/**
 * Clean $data using a field map: name => [type, required, max, min, options, label, ref]
 * Types: string, name (person), text, phone, email, url, int, money, date, enum, fk
 * $existing: the stored row on update. A stored value that is longer than today's limit is accepted
 * unchanged (old data is never cut), but any new value must fit.
 */
function clean_fields(array $fields, array $data, bool $partial = false, ?array $existing = null): array {
    $out = []; $errors = [];
    foreach ($fields as $name => $f) {
        if ($partial && !array_key_exists($name, $data)) continue;
        $label = $f['label'] ?? ucfirst(str_replace('_', ' ', $name));
        $v = $data[$name] ?? null;
        if (is_array($v)) { $errors[$name] = "$label has an invalid value."; continue; }
        if (is_bool($v)) $v = $v ? '1' : '0';
        if ($v !== null && !is_string($v)) $v = (string)$v;
        if (is_string($v)) $v = trim($v);
        if ($v === '') $v = null;
        $type = $f['type'] ?? 'string';
        $unchanged = $existing !== null && array_key_exists($name, $existing) && $v !== null && (string)$existing[$name] === $v;
        switch ($type) {
            case 'phone':
                if ($v !== null) {
                    if (!lenient_phone() && !preg_match('/^\d+$/', $v)) { $errors[$name] = "$label can only have digits 0-9."; break; }
                    $v = lenient_phone() ? norm_phone($v) : $v;
                    if ($v !== null && strlen($v) !== 10) $errors[$name] = "$label must be exactly 10 digits.";
                    elseif ($v !== null && !valid_phone($v)) $errors[$name] = "$label must be a valid Indian mobile number starting with 6, 7, 8 or 9.";
                }
                break;
            case 'int': case 'fk':
                if ($v !== null) {
                    if (!preg_match('/^\d+$/', $v)) { $errors[$name] = $type === 'fk' ? "Choose a valid $label." : "$label must be a whole number, 0 or more."; break; }
                    $v = (int)$v;
                    $max = $f['max'] ?? ($type === 'int' ? MAX_COUNT : PHP_INT_MAX);
                    if ($v > $max) $errors[$name] = "$label cannot be more than " . number_format($max) . '.';
                    if (isset($f['min']) && $v < $f['min']) $errors[$name] = "$label must be at least {$f['min']}.";
                    if ($type === 'fk' && $v === 0) $v = null;
                    if ($type === 'fk' && $v !== null && !empty($f['ref']) && !q_val("SELECT id FROM {$f['ref']} WHERE id = ?", [$v])) $errors[$name] = "The selected $label no longer exists.";
                }
                break;
            case 'money':
                if ($v !== null) {
                    $v = str_replace([',', '₹', ' '], '', $v);
                    if (!preg_match('/^\d+(\.\d{1,2})?$/', $v)) $errors[$name] = "$label must be an amount like 1500 or 1500.50.";
                    elseif ((float)$v > ($f['max'] ?? MAX_MONEY)) $errors[$name] = "$label is too large.";
                    else $v = round((float)$v, 2);
                }
                break;
            case 'date':
                if ($v !== null) {
                    $d = norm_date($v);
                    if (!$d) $errors[$name] = "$label is not a valid date.";
                    elseif ($d < '2000-01-01' || $d > '2100-12-31') $errors[$name] = "$label must be between 2000 and 2100.";
                    $v = $d;
                }
                break;
            case 'enum':
                if ($v !== null) {
                    $v = strtoupper($v);
                    if (!in_array($v, $f['options'], true)) $errors[$name] = "$label has an unknown value.";
                }
                if ($v === null && isset($f['default'])) $v = $f['default'];
                break;
            case 'email':
                if ($v !== null) {
                    $v = strtolower($v);
                    $max = $f['max'] ?? LIMITS['email'];
                    if (mb_strlen($v) > $max && !$unchanged) $errors[$name] = "$label is too long (max $max characters).";
                    elseif (!filter_var($v, FILTER_VALIDATE_EMAIL)) $errors[$name] = "Enter a valid email address.";
                }
                break;
            case 'url':
                if ($v !== null) {
                    if (!preg_match('#^https?://#i', $v) || !filter_var($v, FILTER_VALIDATE_URL)) $errors[$name] = "$label must be a web address starting with http:// or https://.";
                    elseif (mb_strlen($v) > ($f['max'] ?? 255)) $errors[$name] = "$label is too long.";
                }
                break;
            case 'name': case 'text': case 'string': default:
                if ($v !== null) {
                    if ($type !== 'text') $v = squish($v);
                    if (preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $v)) { $errors[$name] = "$label has characters that are not allowed."; break; }
                    $max = $f['max'] ?? ($type === 'text' ? LIMITS['notes'] : ($type === 'name' ? LIMITS['person_name'] : 255));
                    if (mb_strlen($v) > $max && !$unchanged) $errors[$name] = "$label is too long (max $max characters).";
                    elseif ($type === 'name' && !$unchanged && !valid_person_name($v)) $errors[$name] = "$label can only have letters, spaces, dots, apostrophes and hyphens.";
                    elseif (isset($f['min']) && mb_strlen($v) < $f['min']) $errors[$name] = "$label must be at least {$f['min']} characters.";
                }
        }
        if (!empty($f['required']) && ($v === null || $v === '') && !isset($errors[$name])) $errors[$name] = "$label is required.";
        $out[$name] = $v;
    }
    if ($errors) throw new ValidationError(reset($errors), $errors);
    return $out;
}
/** Password rules shared by sign-up, member edit, change and reset */
function check_password(string $p, string $field = 'password', string $label = 'Password'): void {
    if (strlen($p) < LIMITS['password_min']) throw new ValidationError("$label must be at least " . LIMITS['password_min'] . ' characters.', [$field => "$label must be at least " . LIMITS['password_min'] . ' characters.']);
    if (strlen($p) > LIMITS['password_max']) throw new ValidationError("$label must be " . LIMITS['password_max'] . ' characters or fewer.', [$field => "$label must be " . LIMITS['password_max'] . ' characters or fewer.']);
    if (trim($p) === '') throw new ValidationError("$label cannot be only spaces.", [$field => "$label cannot be only spaces."]);
}
