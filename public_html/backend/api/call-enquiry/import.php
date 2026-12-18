<?php
require __DIR__ . '/../bootstrap.php';
$user = require_auth(['admin']);
crud_handle_import(load_module(__DIR__), $user);
