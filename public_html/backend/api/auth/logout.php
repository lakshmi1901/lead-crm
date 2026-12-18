<?php
require __DIR__ . '/../bootstrap.php';
$t = request_token();
if ($t) q('DELETE FROM user_tokens WHERE token_hash = ?', [hash('sha256', $t)]);
ok();
