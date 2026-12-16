<?php

return [
    'warning_percent' => (int) env('DISK_WARNING_PERCENT', 80),
    'critical_percent' => (int) env('DISK_CRITICAL_PERCENT', 90),
    'growth_bytes' => (int) env('DB_GROWTH_24H_BYTES', 1073741824),
    'minimum_free_bytes' => (int) env('DISK_MINIMUM_FREE_BYTES', 1073741824),
    'paths' => [
        'Rakendus' => base_path(),
        'Logid' => env('DISK_LOG_PATH', storage_path('logs')),
        'Ajutised failid' => env('DISK_TMP_PATH', sys_get_temp_dir()),
        // Set only to a data directory visible on this host. Managed or remote
        // PostgreSQL disks need their provider's separate filesystem monitor.
        'PostgreSQL' => env('PG_DATA_PATH'),
    ],
];
