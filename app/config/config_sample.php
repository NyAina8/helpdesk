<?php

return [
    'app' => [
        'url' => 'http://localhost:8000',
        'env' => 'development',
        'debug' => true,
        
        'base_url' => '/',
        'timezone' => 'UTC',
    ],
    'database' => [
        
        'driver' => 'sqlite',
        'host' => 'localhost',
        'dbname' => '',
        'user' => '',
        'password' => '',
        'file_path' => 'database/helpdesk.sqlite',
        'charset' => 'utf8mb4',
    ],
    'views' => [
        'cache_path' => null,
    ],
    'session' => [
        'prefix' => 'flight_sess_',
        
        'save_path' => null,
    ],
    'runway' => [
        'index_root' => 'public/index.php',
        'app_root' => 'app/',
    ],
];
