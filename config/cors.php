<?php

return [
    'paths' => ['api/*'],
    'allowed_methods' => ['*'],
    'allowed_origins' => ['https://10.10.6.15:3001'],
    'allowed_headers' => ['Content-Type', 'Authorization', 'Accept', 'Origin'],
    'exposed_headers' => [],
    'max_age' => 0,
    'supports_credentials' => false,  // ← JWT ဆိုရင် false
];
