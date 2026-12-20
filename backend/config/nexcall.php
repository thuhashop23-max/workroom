<?php

return [
    'organization_name' => env('NEXCALL_ORGANIZATION_NAME', 'NovoNex'),
    'support_number' => env('NEXCALL_SUPPORT_NUMBER', '01700000000'),
    'timezone' => env('APP_TIMEZONE', 'Asia/Dhaka'),
    'default_calling_window' => [
        'start' => env('NEXCALL_CALLING_WINDOW_START', '09:00'),
        'end' => env('NEXCALL_CALLING_WINDOW_END', '21:00'),
    ],
    'currency' => env('NEXCALL_CURRENCY', 'BDT'),
    'retention_days' => (int) env('NEXCALL_RETENTION_DAYS', 365),
    'allowed_audio_extensions' => ['mp3', 'wav'],
    'max_audio_size_mb' => 5,
    'max_audio_duration_seconds' => 120,
    'supported_template_variables' => [
        'student_name',
        'course_name',
        'university',
        'batch',
        'campaign_name',
        'organization_name',
        'event_date',
        'support_number',
    ],
];
