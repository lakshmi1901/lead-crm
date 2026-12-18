<?php
// WhatsApp enquiry module settings
return [
    'module' => 'whatsapp-enquiry', 'source' => 'whatsapp', 'table' => 'whatsapp_enquiries', 'alias' => 'e',
    'owner_field' => 'assigned_to', 'dup_check' => true, 'next_col' => 'e.next_call_date', 'date_col' => 'e.enquiry_date',
    'phone_col' => 'e.phone',
    'select' => "e.*, c.name AS course_name, p.name AS place_name, u.name AS assigned_name, a.title AS poster_title, a.image_path AS poster_image,
        (SELECT COUNT(*) FROM call_records r WHERE r.lead_source = 'whatsapp' AND r.lead_id = e.id) AS call_count,
        (SELECT COUNT(*) FROM whatsapp_screenshots s WHERE s.enquiry_id = e.id) AS screenshot_count,
        (SELECT MAX(called_at) FROM call_records r WHERE r.lead_source = 'whatsapp' AND r.lead_id = e.id) AS last_called_at",
    'from' => 'whatsapp_enquiries e LEFT JOIN courses c ON c.id = e.course_id LEFT JOIN places p ON p.id = e.place_id LEFT JOIN users u ON u.id = e.assigned_to LEFT JOIN ad_campaigns a ON a.id = e.ad_campaign_id',
    'order' => 'e.enquiry_date DESC, e.id DESC',
    'search' => ['e.name', 'e.phone', 'e.remarks', 'e.call_response', 'a.title'],
    'filters' => ['lead_type' => 'e.lead_type', 'lead_status' => 'e.lead_status', 'course_id' => 'e.course_id', 'place_id' => 'e.place_id', 'assigned_to' => 'e.assigned_to', 'ad_campaign_id' => 'e.ad_campaign_id'],
    'count_by' => ['lead_type' => 'e.lead_type', 'lead_status' => 'e.lead_status'],
    'fields' => [
        'enquiry_date' => ['type' => 'date', 'label' => 'Enquiry date'],
        'name' => ['type' => 'name', 'max' => LIMITS['person_name'], 'label' => 'Name'],
        'phone' => ['type' => 'phone', 'required' => true, 'label' => 'Phone'],
        'course_id' => ['type' => 'fk', 'ref' => 'courses', 'label' => 'Course'],
        'place_id' => ['type' => 'fk', 'ref' => 'places', 'label' => 'Place'],
        'ad_campaign_id' => ['type' => 'fk', 'ref' => 'ad_campaigns', 'label' => 'Poster'],
        'lead_type' => ['type' => 'enum', 'options' => LEAD_TYPES, 'default' => 'UNKNOWN', 'label' => 'Lead type'],
        'lead_status' => ['type' => 'enum', 'options' => LEAD_STATUSES, 'default' => 'NEW', 'label' => 'Lead status'],
        'assigned_to' => ['type' => 'fk', 'ref' => 'users', 'label' => 'Assigned to'],
        'next_call_date' => ['type' => 'date', 'label' => 'Next call date'],
        'date_of_call' => ['type' => 'date', 'label' => 'Date of call'],
        'call_response' => ['type' => 'string', 'max' => 255, 'label' => 'Call response'],
        'remarks' => ['type' => 'text', 'max' => LIMITS['notes'], 'label' => 'Remarks'],
    ],
    'before_save' => function (array $row, ?array $old, array $user) {
        if (empty($row['enquiry_date']) && !$old) $row['enquiry_date'] = today();
        // Expired posters cannot be picked for a new link. A lead that is already linked keeps its poster.
        if (!empty($row['ad_campaign_id']) && (!$old || (int)$old['ad_campaign_id'] !== (int)$row['ad_campaign_id'])) {
            $end = q_val('SELECT end_date FROM ad_campaigns WHERE id = ?', [$row['ad_campaign_id']]);
            if (!poster_is_open($end)) throw new ValidationError('This poster ended on ' . date('j M Y', strtotime($end)) . '. Pick a running poster.', ['ad_campaign_id' => 'This poster has ended. Pick a running poster.']);
        }
        return apply_lead_rules($row, $old);
    },
    'before_delete' => function (array $row) {
        foreach (q_all('SELECT file_path FROM whatsapp_screenshots WHERE enquiry_id = ?', [$row['id']]) as $s) remove_upload($s['file_path']);
        q('DELETE FROM whatsapp_screenshots WHERE enquiry_id = ?', [$row['id']]);
        delete_lead_children('whatsapp', (int)$row['id']);
    },
    'export' => ['Date' => 'enquiry_date', 'Name' => 'name', 'Phone' => 'phone', 'Course' => 'course_name', 'Place' => 'place_name', 'Poster' => 'poster_title', 'Lead type' => 'lead_type', 'Lead status' => 'lead_status', 'Assigned to' => 'assigned_name', 'Date of call' => 'date_of_call', 'Call response' => 'call_response', 'Next call date' => 'next_call_date', 'Calls' => 'call_count', 'Screenshots' => 'screenshot_count', 'Remarks' => 'remarks'],
    'import' => ['enquiry_date' => ['date', 'enquiry date'], 'name' => ['name', 'student name', 'customer name'], 'phone' => ['phone', 'phone number', 'mobile', 'mobile number', 'whatsapp number', 'contact'], 'course' => ['course', 'course name'], 'place' => ['place', 'location', 'city', 'area'], 'lead_type' => ['lead type', 'type', 'lead'], 'lead_status' => ['lead status', 'status'], 'date_of_call' => ['date of call', 'called on'], 'call_response' => ['call response', 'response'], 'next_call_date' => ['next call date', 'next call', 'follow up date'], 'remarks' => ['remarks', 'remark', 'notes', 'comments']],
    'import_lookups' => ['course' => 'courses', 'place' => 'places'],
    'import_transform' => 'import_lead_transform',
];
