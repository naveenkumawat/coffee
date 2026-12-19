<?php

use App\Support\Http\SpaAllowedOrigins;

$allowedOrigins = SpaAllowedOrigins::cors();

return [
    'paths' => ['api/*', 'sanctum/csrf-cookie'],
    'allowed_methods' => ['GET', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS'],
    'allowed_origins' => $allowedOrigins,
    'allowed_origins_patterns' => [],
    'allowed_headers' => ['Content-Type', 'X-Requested-With', 'X-CSRF-TOKEN', 'X-XSRF-TOKEN', 'Accept', 'Authorization', 'Origin'],
    'exposed_headers' => ['X-CSRF-TOKEN'],
    'max_age' => 0,
    'supports_credentials' => true,
];
