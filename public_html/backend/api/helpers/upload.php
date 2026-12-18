<?php
// Upload helpers: images (screenshots, posters) and call recordings
const IMG_TYPES = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp', IMAGETYPE_GIF => 'gif'];

function uploaded_files(string $field): array {
    if (empty($_FILES[$field])) return [];
    $f = $_FILES[$field];
    if (!is_array($f['name'])) return [$f];
    $out = [];
    foreach ($f['name'] as $i => $n) $out[] = ['name' => $n, 'tmp_name' => $f['tmp_name'][$i], 'error' => $f['error'][$i], 'size' => $f['size'][$i], 'type' => $f['type'][$i]];
    return $out;
}
function upload_error_text(int $code): string {
    return match ($code) {
        UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'The file is larger than the server allows.',
        UPLOAD_ERR_PARTIAL => 'The upload did not finish. Please try again.',
        UPLOAD_ERR_NO_FILE => 'Choose a file to upload.',
        default => 'The file could not be uploaded.',
    };
}
/** Save an image; returns [relative path, width, height] */
function save_image(array $file, string $dir, string $prefix, int $maxBytes = 8388608, int $maxSide = 1800): array {
    if ($file['error'] !== UPLOAD_ERR_OK) throw new ValidationError(upload_error_text((int)$file['error']));
    if ($file['size'] > $maxBytes) throw new ValidationError('Image must be ' . round($maxBytes / 1048576) . ' MB or smaller.');
    $info = @getimagesize($file['tmp_name']);
    if (!$info || !isset(IMG_TYPES[$info[2]])) throw new ValidationError('Only JPG, PNG, WEBP or GIF images are allowed.');
    $ext = IMG_TYPES[$info[2]];
    [$w, $h] = $info;
    $abs = APP_ROOT . '/uploads/' . $dir;
    if (!is_dir($abs)) mkdir($abs, 0775, true);
    $name = $prefix . '-' . bin2hex(random_bytes(6)) . '.' . $ext;
    $dest = "$abs/$name";
    $done = false;
    if ($ext !== 'gif' && function_exists('imagecreatefromstring') && max($w, $h) > $maxSide) {
        $src = @imagecreatefromstring(file_get_contents($file['tmp_name']));
        if ($src) {
            $r = $maxSide / max($w, $h);
            $nw = (int)round($w * $r); $nh = (int)round($h * $r);
            $dst = imagecreatetruecolor($nw, $nh);
            imagealphablending($dst, false); imagesavealpha($dst, true);
            imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);
            $done = match ($ext) { 'png' => imagepng($dst, $dest, 6), 'webp' => imagewebp($dst, $dest, 82), default => imagejpeg($dst, $dest, 84) };
            imagedestroy($src); imagedestroy($dst);
            $w = $nw; $h = $nh;
        }
    }
    if (!$done && !move_uploaded_file($file['tmp_name'], $dest) && !copy($file['tmp_name'], $dest)) throw new HttpError(500, 'Could not save the image.');
    return ["uploads/$dir/$name", $w, $h];
}
function save_audio(array $file, string $prefix): string {
    if ($file['error'] !== UPLOAD_ERR_OK) throw new ValidationError(upload_error_text((int)$file['error']));
    if ($file['size'] > 31457280) throw new ValidationError('Recording must be 30 MB or smaller.');
    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    $allowed = ['mp3', 'm4a', 'aac', 'wav', 'ogg', 'oga', 'opus', 'amr', 'webm', '3gp'];
    if (!in_array($ext, $allowed, true)) throw new ValidationError('Upload an audio file: MP3, M4A, AAC, WAV, OGG, OPUS, AMR or WEBM.');
    $mime = function_exists('mime_content_type') ? (string)@mime_content_type($file['tmp_name']) : '';
    if ($mime && !preg_match('#^(audio|video)/|application/octet-stream#', $mime)) throw new ValidationError('That file does not look like an audio recording.');
    $abs = APP_ROOT . '/uploads/recordings';
    if (!is_dir($abs)) mkdir($abs, 0775, true);
    $name = $prefix . '-' . bin2hex(random_bytes(6)) . '.' . $ext;
    if (!move_uploaded_file($file['tmp_name'], "$abs/$name") && !copy($file['tmp_name'], "$abs/$name")) throw new HttpError(500, 'Could not save the recording.');
    return "uploads/recordings/$name";
}
function remove_upload(?string $rel): void {
    if (!$rel || !str_starts_with($rel, 'uploads/') || str_contains($rel, '..')) return;
    $abs = APP_ROOT . '/' . $rel;
    if (is_file($abs)) @unlink($abs);
}
