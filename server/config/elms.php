<?php

return [
    // Address of the Nuxt website, without a trailing slash.
    'frontend_url' => rtrim(env('FRONTEND_URL', 'http://localhost:3000'), '/'),

    // Address of the student portal, which has its own domain. Null means there is only the website above.
    'portal_url' => rtrim((string) env('PORTAL_URL'), '/') ?: null,

    // Dates are stored in UTC. This is the time zone people mean when they type one.
    'timezone' => env('SCHOOL_TIMEZONE', 'Asia/Manila'),

    // Keep upload_max_filesize and post_max_size in php.ini at or above this.
    'max_upload_mb' => (int) env('MAX_UPLOAD_MB', 35),

    // All uploads of one person together. Admins have no limit.
    'max_storage_mb' => (int) env('MAX_STORAGE_MB', 1024),

    'upload_extensions' => [
        'pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'odt', 'ods', 'odp', 'txt', 'csv',
        'jpg', 'jpeg', 'png', 'gif', 'webp', 'mp3', 'm4a', 'wav', 'mp4', 'mov', 'webm', 'zip',
    ],

    // Turn on once the Microsoft log in is set up and tried out: super admins then can't use a password anymore.
    // Ask for a second step (MFA) in Microsoft Entra itself. Turning this off again lets the password work.
    'super_admins_use_microsoft' => (bool) env('SUPER_ADMINS_USE_MICROSOFT', false),

    // Password of the "admin" account made by the seeder. Empty means a random one.
    'seed_admin_password' => env('SEED_ADMIN_PASSWORD'),
];
