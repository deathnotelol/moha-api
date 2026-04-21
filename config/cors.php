<?php

return [
    'paths' => ['api/*'],
    'allowed_methods' => ['*'],
    'allowed_origins' => ['https://192.168.110.15:3000'],
    'allowed_headers' => ['Content-Type', 'Authorization', 'Accept', 'Origin'],
    'exposed_headers' => [],
    'max_age' => 0,
    'supports_credentials' => false,  // ← JWT ဆိုရင် false
];
