<?php

use App\Models\Activity;

/*
 * spatie/laravel-activitylog 4 (the version that runs on PHP 8.3). Each model that
 * uses App\Models\Concerns\Auditable decides what it logs and what it never logs.
 */
return [
    'enabled' => env('ACTIVITYLOG_ENABLED', true),

    // `php artisan activitylog:clean` keeps ten years of history.
    'delete_records_older_than_days' => 3650,

    'default_log_name' => 'audit',

    'default_auth_driver' => null,

    'subject_returns_soft_deleted_models' => false,

    // Append-only: the app's model refuses updates and deletes.
    'activity_model' => Activity::class,

    'table_name' => env('ACTIVITY_LOGGER_TABLE_NAME', 'activity_log'),

    'database_connection' => env('ACTIVITY_LOGGER_DB_CONNECTION'),
];
