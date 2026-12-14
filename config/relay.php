<?php

return [
    'demo' => env('FOOD_RELAY_DEMO', false),
    'demo_password' => env('FOOD_RELAY_DEMO_PASSWORD'),
    'pickup_timezone' => env('FOOD_RELAY_PICKUP_TIMEZONE', 'Africa/Casablanca'),
    'receipt_window_hours' => filter_var(env('FOOD_RELAY_RECEIPT_WINDOW_HOURS', 24), FILTER_VALIDATE_INT, [
        'options' => ['min_range' => 1, 'max_range' => 720, 'default' => 24],
    ]),
];
