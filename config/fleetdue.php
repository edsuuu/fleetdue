<?php

declare(strict_types=1);

return [
    'company' => [
        'name' => env('FLEETDUE_NAME', 'Locadora'),
        'document' => env('FLEETDUE_DOCUMENT', ''),
        'address' => env('FLEETDUE_ADDRESS', ''),
        'phone' => env('FLEETDUE_PHONE', ''),
    ],

    'privacy' => [
        'contact' => env('FLEETDUE_PRIVACY_CONTACT', ''),
    ],

    'late_tolerance_minutes' => (int) env('FLEETDUE_LATE_TOLERANCE_MINUTES', 60),
    'extra_hour_divisor' => (int) env('FLEETDUE_EXTRA_HOUR_DIVISOR', 6),

    'min_inspection_photos' => (int) env('FLEETDUE_MIN_INSPECTION_PHOTOS', 4),
    'max_photos' => (int) env('FLEETDUE_MAX_PHOTOS', 12),
    'max_photo_kb' => (int) env('FLEETDUE_MAX_PHOTO_KB', 8192),
    'photo_max_side' => (int) env('FLEETDUE_PHOTO_MAX_SIDE', 1600),
    'max_photo_megapixels' => (int) env('FLEETDUE_MAX_PHOTO_MEGAPIXELS', 50),

    'retention_years' => (int) env('FLEETDUE_RETENTION_YEARS', 5),
    'fine_admin_fee_cents' => (int) env('FLEETDUE_FINE_ADMIN_FEE_CENTS', 0),
    'timeline_days' => (int) env('FLEETDUE_TIMELINE_DAYS', 14),
];
