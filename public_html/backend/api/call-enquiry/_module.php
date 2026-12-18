<?php
// Call enquiry module settings
return [
    'module' => 'call-enquiry', 'source' => 'call', 'table' => 'call_enquiries', 'alias' => 'e',
    'owner_field' => 'assigned_to', 'dup_check' => true, 'next_col' => 'e.next_call_date', 'date_col' => 'e.enquiry_date',
    'phone_col' => 'e.phone',
    'select' => "e.*, c.name AS course_name, p.name AS place_name, u.name AS assigned_name,
        (SELECT COUNT(*) FROM call_records r WHERE r.lead_source = 'call' AND r.lead_id = e.id) AS call_count,
        (SELECT MAX(called_at) FROM call_records r WHERE r.lead_source = 'call' AND r.lead_id = e.id) AS last_called_at",
    'from' => 'call_enquiries e LEFT JOIN courses c ON c.id = e.course_id LEFT JOIN places p ON p.id = e.place_id LEFT JOIN users u ON u.id = e.assigned_to',
    'order' => 'e.enquiry_date DESC, e.id DESC',
    'search' => ['e.name', 'e.phone', 'e.alt_phone', 'e.remarks', 'e.source'],
    'filters' => ['lead_type' => 'e.lead_type', 'lead_status' => 'e.lead_status', 'course_id' => 'e.course_id', 'place_id' => 'e.place_id', 'assigned_to' => 'e.assigned_to'],
    'count_by' => ['lead_type' => 'e.lead_type', 'lead_status' => 'e.lead_status'],
    'fields' => [
        'enquiry_date' => ['type' => 'date', 'label' => 'Enquiry date'],
        'name' => ['type' => 'name', 'max' => LIMITS['person_name'], 'label' => 'Name'],
        'phone' => ['type' => 'phone', 'required' => true, 'label' => 'Phone'],
        'alt_phone' => ['type' => 'phone', 'label' => 'Alternate phone'],
        'course_id' => ['type' => 'fk', 'ref' => 'courses', 'label' => 'Course'],
        'place_id' => ['type' => 'fk', 'ref' => 'places', 'label' => 'Place'],
        'source' => ['type' => 'string', 'max' => LIMITS['short'], 'label' => 'Source'],
        'lead_type' => ['type' => 'enum', 'options' => LEAD_TYPES, 'default' => 'UNKNOWN', 'label' => 'Lead type'],
        'lead_status' => ['type' => 'enum', 'options' => LEAD_STATUSES, 'default' => 'NEW', 'label' => 'Lead status'],
        'assigned_to' => ['type' => 'fk', 'ref' => 'users', 'label' => 'Assigned to'],
        'next_call_date' => ['type' => 'date', 'label' => 'Next call date'],
        'remarks' => ['type' => 'text', 'max' => LIMITS['notes'], 'label' => 'Remarks'],
    ],
    'before_save' => function (array $row, ?array $old, array $user) {
        if (empty($row['enquiry_date']) && !$old) $row['enquiry_date'] = today();
        return apply_lead_rules($row, $old);
    },
    'before_delete' => function (array $row) { delete_lead_children('call', (int)$row['id']); },
    'export' => ['Date' => 'enquiry_date', 'Name' => 'name', 'Phone' => 'phone', 'Alternate phone' => 'alt_phone', 'Course' => 'course_name', 'Place' => 'place_name', 'Source' => 'source', 'Lead type' => 'lead_type', 'Lead status' => 'lead_status', 'Assigned to' => 'assigned_name', 'Next call date' => 'next_call_date', 'Calls' => 'call_count', 'Remarks' => 'remarks'],
    'import' => ['enquiry_date' => ['date', 'enquiry date'], 'name' => ['name', 'student name', 'customer name'], 'phone' => ['phone', 'phone number', 'mobile', 'mobile number', 'contact'], 'alt_phone' => ['alternate phone', 'alt phone', 'whatsapp number'], 'course' => ['course', 'course name'], 'place' => ['place', 'location', 'city', 'area'], 'source' => ['source'], 'lead_type' => ['lead type', 'type', 'lead'], 'lead_status' => ['lead status', 'status', 'join status'], 'next_call_date' => ['next call date', 'next call', 'follow up date'], 'remarks' => ['remarks', 'remark', 'notes', 'comments']],
    'import_lookups' => ['course' => 'courses', 'place' => 'places'],
    'import_transform' => 'import_lead_transform',
];
