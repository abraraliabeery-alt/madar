<?php

return [
    // Queue used for outgoing webhook deliveries
    'webhook_queue' => env('INTEGRATION_WEBHOOK_QUEUE', 'default'),

    // Days to keep the API request log
    'request_log_days' => (int) env('INTEGRATION_REQUEST_LOG_DAYS', 90),
];
