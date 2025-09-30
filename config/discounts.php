<?php

return [
    /*
    |--------------------------------------------------------------------------
    | User Model
    |--------------------------------------------------------------------------
    |
    | The user model class that will be used for discount assignments.
    | This should be the fully qualified class name of your user model.
    |
    */
    'user_model' => env('DISCOUNT_USER_MODEL', 'App\Models\User'),

    /*
    |--------------------------------------------------------------------------
    | Stacking Configuration
    |--------------------------------------------------------------------------
    |
    | Configuration for how discounts stack when multiple discounts are applied.
    |
    */
    'stacking' => [
        /*
        |--------------------------------------------------------------------------
        | Stacking Order
        |--------------------------------------------------------------------------
        |
        | The order in which discounts are applied. Options:
        | - 'priority' - Apply discounts by priority (highest first)
        | - 'value' - Apply discounts by value (highest first)
        | - 'percentage_first' - Apply percentage discounts first, then fixed
        | - 'fixed_first' - Apply fixed discounts first, then percentage
        |
        */
        'order' => env('DISCOUNT_STACKING_ORDER', 'priority'),

        /*
        |--------------------------------------------------------------------------
        | Maximum Percentage Cap
        |--------------------------------------------------------------------------
        |
        | The maximum percentage discount that can be applied across all discounts.
        | This prevents excessive discounting. Set to null for no cap.
        |
        */
        'max_percentage_cap' => env('DISCOUNT_MAX_PERCENTAGE_CAP', 50.0),

        /*
        |--------------------------------------------------------------------------
        | Rounding Configuration
        |--------------------------------------------------------------------------
        |
        | How to round discount amounts. Options:
        | - 'up' - Always round up
        | - 'down' - Always round down
        | - 'nearest' - Round to nearest cent
        | - 'none' - No rounding
        |
        */
        'rounding' => env('DISCOUNT_ROUNDING', 'nearest'),

        /*
        |--------------------------------------------------------------------------
        | Rounding Precision
        |--------------------------------------------------------------------------
        |
        | The number of decimal places to round to.
        |
        */
        'rounding_precision' => env('DISCOUNT_ROUNDING_PRECISION', 2),
    ],

    /*
    |--------------------------------------------------------------------------
    | Concurrency Configuration
    |--------------------------------------------------------------------------
    |
    | Configuration for handling concurrent discount applications.
    |
    */
    'concurrency' => [
        /*
        |--------------------------------------------------------------------------
        | Lock Timeout
        |--------------------------------------------------------------------------
        |
        | The maximum time (in seconds) to wait for a lock when applying discounts.
        |
        */
        'lock_timeout' => env('DISCOUNT_LOCK_TIMEOUT', 30),

        /*
        |--------------------------------------------------------------------------
        | Retry Attempts
        |--------------------------------------------------------------------------
        |
        | The number of times to retry a discount application if it fails due to
        | concurrency issues.
        |
        */
        'retry_attempts' => env('DISCOUNT_RETRY_ATTEMPTS', 3),
    ],

    /*
    |--------------------------------------------------------------------------
    | Audit Configuration
    |--------------------------------------------------------------------------
    |
    | Configuration for discount audit logging.
    |
    */
    'audit' => [
        /*
        |--------------------------------------------------------------------------
        | Enable Auditing
        |--------------------------------------------------------------------------
        |
        | Whether to enable audit logging for discount operations.
        |
        */
        'enabled' => env('DISCOUNT_AUDIT_ENABLED', true),

        /*
        |--------------------------------------------------------------------------
        | Audit Retention
        |--------------------------------------------------------------------------
        |
        | How long to keep audit records (in days). Set to null for indefinite.
        |
        */
        'retention_days' => env('DISCOUNT_AUDIT_RETENTION_DAYS', 365),
    ],

    /*
    |--------------------------------------------------------------------------
    | Cache Configuration
    |--------------------------------------------------------------------------
    |
    | Configuration for caching discount data.
    |
    */
    'cache' => [
        /*
        |--------------------------------------------------------------------------
        | Cache Enabled
        |--------------------------------------------------------------------------
        |
        | Whether to enable caching for discount lookups.
        |
        */
        'enabled' => env('DISCOUNT_CACHE_ENABLED', true),

        /*
        |--------------------------------------------------------------------------
        | Cache TTL
        |--------------------------------------------------------------------------
        |
        | The time-to-live for cached discount data (in minutes).
        |
        */
        'ttl' => env('DISCOUNT_CACHE_TTL', 60),

        /*
        |--------------------------------------------------------------------------
        | Cache Prefix
        |--------------------------------------------------------------------------
        |
        | The prefix for cache keys.
        |
        */
        'prefix' => env('DISCOUNT_CACHE_PREFIX', 'discounts'),
    ],
];
