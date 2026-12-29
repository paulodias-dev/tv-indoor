<?php

return [
    'frontend_url' => env('FRONTEND_URL', 'http://localhost:5173'),
    'access_timezone' => env('ACCESS_TIMEZONE', 'UTC'),
    'mercadopago_api_url' => env('MERCADOPAGO_API_URL', 'https://api.mercadopago.com'),
    'mercadopago_webhook_url' => env('MERCADOPAGO_WEBHOOK_URL', env('APP_URL', 'http://localhost:8000').'/api/v1/webhooks/mercadopago'),
];
