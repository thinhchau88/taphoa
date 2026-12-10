<?php

/*
|--------------------------------------------------------------------------
| Notification delivery
|--------------------------------------------------------------------------
| Operational (non-secret) tuning for the Notification module. Credentials live in the
| environment (config/services.php); recipients, switches and ZNS template ids live in the
| `settings` table (group "notification").
*/

return [

    // Queue job: attempts and back-off (seconds) between attempts.
    'tries' => 5,
    'backoff' => [30, 120, 600, 1800],

    // `notifications:retry-failed` re-queues retryable FAILED logs up to this many times in total.
    'max_total_retries' => 8,
    // ... and PENDING logs older than this many minutes (a lost queue job).
    'stuck_after_minutes' => 15,

    'zalo' => [
        // ZNS send path on `services.zalo.api_base`. UNVERIFIED against the current official docs; see docs/zalo-integration.md.
        'send_path' => '/message/template',
        'refresh_path' => '/v4/oa/access_token',

        // Provider error codes treated as "access token invalid or expired": refresh once, then retry.
        'token_error_codes' => [-124, -216],
        // Provider error codes worth retrying later (rate limit / temporary). UNVERIFIED: leave empty until confirmed.
        'retryable_error_codes' => [],

        /*
        | template_data parameter names of each approved ZNS template. ZNS rejects parameters that
        | the template does not define, so list EXACTLY the parameter names registered in the Zalo
        | template. Available values: order_code, customer_name, customer_phone, amount, status,
        | payment_method, date, reason, store_name.
        */
        'params' => [
            'order_paid' => ['order_code', 'customer_name', 'amount', 'date'],
            'order_status' => ['order_code', 'customer_name', 'status', 'date'],
            'payment' => ['order_code', 'customer_name', 'amount', 'payment_method', 'date'],
        ],
    ],

];
