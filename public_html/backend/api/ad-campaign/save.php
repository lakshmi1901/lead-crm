<?php
require __DIR__ . '/../bootstrap.php';
require_method('POST');
$user = require_auth(AD_ROLES);
crud_save(load_module(__DIR__), $user);
