<?php

return [
    'whatsapp' => [
        'webhook_url' => env('WHATSAPP_WEBHOOK_URL', ''),
        'api_token' => env('WHATSAPP_API_TOKEN', ''),
    ],

    'notifications' => [
        'mail_enabled' => env('FLEET_MAIL_NOTIFICATIONS_ENABLED', false),
    ],
];
