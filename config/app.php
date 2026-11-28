<?php
declare(strict_types=1);

return [
    'name'             => 'Bolaman Plastic Collection Management System',
    'short_name'       => 'Bolaman PCMS',
    'version'          => '1.0.0',
    'timezone'         => getenv('APP_TIMEZONE') ?: 'Africa/Accra',
    'default_currency' => getenv('APP_CURRENCY') ?: 'GHS',
    'env'              => getenv('APP_ENV') ?: 'development',
    'debug'            => (getenv('APP_DEBUG') ?: '1') === '1',
    'base_path'        => dirname(__DIR__),
    'backup_path'      => dirname(__DIR__) . DIRECTORY_SEPARATOR . 'database' . DIRECTORY_SEPARATOR . 'backups',
    'session_name'     => 'BOLAMAN_PCMS_SESS',
    'session_lifetime' => 7200,
];
