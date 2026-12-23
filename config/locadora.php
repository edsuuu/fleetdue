<?php

declare(strict_types=1);

return [
    'company' => [
        'name' => env('LOCADORA_NAME', 'Locadora'),
        'document' => env('LOCADORA_DOCUMENT', ''),
        'address' => env('LOCADORA_ADDRESS', ''),
        'phone' => env('LOCADORA_PHONE', ''),
    ],

    'privacy' => [
        'contact' => env('LOCADORA_PRIVACY_CONTACT', ''),
    ],

    'late_tolerance_minutes' => (int) env('LOCADORA_LATE_TOLERANCE_MINUTES', 60),
    'extra_hour_divisor' => (int) env('LOCADORA_EXTRA_HOUR_DIVISOR', 6),

    'min_inspection_photos' => (int) env('LOCADORA_MIN_INSPECTION_PHOTOS', 4),
    'max_photos' => (int) env('LOCADORA_MAX_PHOTOS', 12),
    'max_photo_kb' => (int) env('LOCADORA_MAX_PHOTO_KB', 8192),
    'photo_max_side' => (int) env('LOCADORA_PHOTO_MAX_SIDE', 1600),
    'max_photo_megapixels' => (int) env('LOCADORA_MAX_PHOTO_MEGAPIXELS', 50),

    'retention_years' => (int) env('LOCADORA_RETENTION_YEARS', 5),
    'fine_admin_fee_cents' => (int) env('LOCADORA_FINE_ADMIN_FEE_CENTS', 0),
    'timeline_days' => (int) env('LOCADORA_TIMELINE_DAYS', 14),
];
