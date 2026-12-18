<?php
require __DIR__ . '/../bootstrap.php';
$user = require_auth();
ok(['user' => $user, 'enums' => ['lead_types' => LEAD_TYPES, 'lead_statuses' => LEAD_STATUSES, 'call_outcomes' => CALL_OUTCOMES, 'visit_statuses' => VISIT_STATUSES]]);
