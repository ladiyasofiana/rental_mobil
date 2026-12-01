<?php
return [
    'host' => getenv('FLEETPASS_DB_HOST') ?: '127.0.0.1',
    'port' => getenv('FLEETPASS_DB_PORT') ?: '3306',
    'database' => getenv('FLEETPASS_DB_NAME') ?: 'fleetpass_enterprise',
    'username' => getenv('FLEETPASS_DB_USER') ?: 'root',
    'password' => getenv('FLEETPASS_DB_PASSWORD') ?: '',
];
