<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Technical settings
    |--------------------------------------------------------------------------
    |
    | These describe our own infrastructure and apply to all merchants alike.
    | What is agreed with a merchant (rate limits, how late usage may arrive)
    | is stored on the merchant: see App\Billing\MerchantSettings.
    |
    */

    'usage' => [
        'future_tolerance_minutes' => 5,
        'max_units_per_event' => 1_000_000_000,
    ],

    'invoicing' => [
        'safety_margin_minutes' => 5,
        'cycles_per_job' => (int) env('BILLING_CYCLES_PER_JOB', 100),
    ],

    'aggregation' => [
        'customers_per_job' => (int) env('AGGREGATION_CUSTOMERS_PER_JOB', 500),
        'rows_per_upsert' => 1000,
    ],

    /*
    |--------------------------------------------------------------------------
    | Caching
    |--------------------------------------------------------------------------
    |
    | TTLs in seconds. They act as a safety net: model observers and the billing
    | services clear the affected keys on every write. Redis is recommended as CACHE_STORE in production.
    |
    */

    'cache' => [
        'plan_version_ttl' => 86_400, // the price of a version never changes
        'plan_ttl' => 3_600,
        'merchant_ttl' => 3_600,
        'customer_ttl' => 600,
        'api_key_ttl' => 60, // a revoked key must stop working soon, whatever happens
        'dashboard_ttl' => 60,
    ],

    'dashboard' => [
        'top_customers' => 5,
        'trend_days' => 30,
        'churn_drop_percent' => 50,
        'churn_list_limit' => 50,
    ],

    // Currencies with two decimal places only; amounts are stored in minor units.
    'currencies' => ['INR', 'USD', 'EUR', 'GBP'],
];
