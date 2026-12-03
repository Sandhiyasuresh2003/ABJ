<?php

return [
    // Single-company installation. Add a tenant key and scope before multi-company use.
    'country_code' => '91',
    'max_upload_kb' => 5120,
    'max_rows' => 5000,
    'max_columns' => 64,
    'max_uncompressed_bytes' => 32 * 1024 * 1024,
    'preview_hours' => 24,
    'permissions' => [
        'admin' => ['create', 'import', 'assign', 'status', 'edit', 'followup', 'site_visit', 'book', 'mobile', 'export', 'history'],
        'team_leader' => ['status', 'edit', 'site_visit_task', 'mobile', 'book'],
        'owner' => ['site_visit', 'book', 'mobile', 'import', 'export', 'history', 'edit_contact'],
        'employee' => ['create', 'edit', 'followup', 'site_visit_task_request', 'mobile', 'export', 'status'],
    ],
];
