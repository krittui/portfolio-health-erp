<?php
// Defaults = local MAMP. On a host, create config.local.php (see config.local.example.php);
// it is git-ignored so real passwords never reach GitHub.
$defaults = [
    'db_host' => getenv('DB_HOST') ?: '127.0.0.1',
    'db_port' => getenv('DB_PORT') ?: '3307',
    'db_name' => getenv('DB_NAME') ?: 'health_erp',
    'db_user' => getenv('DB_USER') ?: 'root',
    'db_pass' => getenv('DB_PASS') ?: 'root',
    'debug'   => (getenv('APP_DEBUG') ?: '1') === '1',
];
$local = __DIR__ . '/config.local.php';
return array_merge($defaults, is_file($local) ? require $local : []);
