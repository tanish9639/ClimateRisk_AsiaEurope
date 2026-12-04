<?php

return [
    'ml_service_url' => env('ML_SERVICE_URL', 'http://127.0.0.1:8001'),
    'frontend_origin' => env('FRONTEND_ORIGIN', 'http://127.0.0.1:4173'),
    'token_ttl_days' => (int) env('API_TOKEN_TTL_DAYS', 7),
];
