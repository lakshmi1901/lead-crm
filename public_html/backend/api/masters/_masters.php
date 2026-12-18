<?php
// Master lists, their name limits, and where each one is used.
// used_in: [table, column] matched by id; used_by_name: [table, column] matched by the item's name (CTA is stored as text).
return [
    'courses' => ['label' => 'Course', 'max' => 100, 'used_in' => [['call_enquiries', 'course_id'], ['whatsapp_enquiries', 'course_id'], ['ad_campaigns', 'course_id']]],
    'places' => ['label' => 'Place', 'max' => 60, 'used_in' => [['call_enquiries', 'place_id'], ['whatsapp_enquiries', 'place_id'], ['ad_campaigns', 'place_id']]],
    'platforms' => ['label' => 'Platform', 'max' => 50, 'used_in' => [['ad_campaign_platforms', 'platform_id']]],
    'editors' => ['label' => 'Editor name', 'max' => 50, 'person' => true, 'used_in' => [['ad_campaigns', 'editor_id']]],
    'cta_options' => ['label' => 'CTA', 'max' => 40, 'has_active' => true, 'used_in' => [], 'used_by_name' => [['ad_campaigns', 'cta']]],
];
