<?php
require __DIR__ . '/../bootstrap.php';
$user = require_super();
crud_delete(load_module(__DIR__), $user);
