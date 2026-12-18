<?php
require __DIR__ . '/../bootstrap.php';
$user = require_auth(LEAD_ROLES);
crud_export_csv(load_module(__DIR__), $user, 'whatsapp-enquiry');
