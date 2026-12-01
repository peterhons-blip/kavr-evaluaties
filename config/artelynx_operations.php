<?php
return [
    'enabled' => (bool) env('ARTELYNX_PERFORMANCE_ENABLED', false),
    'slow_ms' => (int) env('ARTELYNX_PERFORMANCE_SLOW_MS', 500),
    'sample_percent' => (int) env('ARTELYNX_PERFORMANCE_SAMPLE_PERCENT', 10),
    'status_directory' => env('ARTELYNX_STATUS_DIRECTORY', 'C:\\Artelynx-Status'),
    'backup_interval_hours' => (int) env('ARTELYNX_BACKUP_INTERVAL_HOURS', 24),
    'backup_max_age_hours' => (int) env('ARTELYNX_BACKUP_MAX_AGE_HOURS', 26),
];
