<?php

return [
    'env' => $_ENV['APP_ENV'] ?? 'development',
    'url' => $_ENV['APP_URL'] ?? '',
    'frontend_url' => $_ENV['FRONTEND_URL'] ?? '',
];
