<?php
// config/webhook.php

return [
    /*
    |--------------------------------------------------------------------------
    | Webhook Configuration
    |--------------------------------------------------------------------------
    */

    'timeout' => env('WEBHOOK_TIMEOUT', 30), // seconds
    'max_retries' => env('WEBHOOK_RETRY_ATTEMPTS', 3),
    'backoff_strategy' => 'exponential', // linear or exponential

    /*
    |--------------------------------------------------------------------------
    | Supported Event Types
    |--------------------------------------------------------------------------
    */
    'supported_events' => [
        'delivered',
        'collected',
        'failed'
    ],

    /*
    |--------------------------------------------------------------------------
    | Status Mapping
    |--------------------------------------------------------------------------
    */
    'status_mapping' => [
        'delivered_statuses' => ['Delivered', 'Completed'],
        'collected_statuses' => ['Picked', 'Collected', 'Verified'],
        'failed_statuses' => ['Failed', 'Returned', 'Cancelled', 'Lost']
    ],

    /*
    |--------------------------------------------------------------------------
    | Webhook Security
    |--------------------------------------------------------------------------
    */
    'headers' => [
        'User-Agent' => 'Simba-Logistics-API/1.0',
        'Content-Type' => 'application/json',
        'X-Webhook-Source' => 'simba-logistics'
    ]
];
