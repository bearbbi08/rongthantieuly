<?php
declare(strict_types=1);

return [
    // null detects /nro or the web root from the route.
    'base_path' => null,
    'db' => [
        'host' => '127.0.0.1',
        'port' => 3306,
        'name' => 'rto',
        'user' => 'nro_web',
        'password' => 'THAY_MAT_KHAU_DB_WEB_NRO',
    ],
    'hso' => [
        'endpoint' => 'http://127.0.0.1/hso/api/game-auth.php',
        'registration' => 'https://hso.example.com/hso/pages/dangky.php',
        'home' => 'https://hso.example.com/hso/',
        'code' => 'nro-web',
        'key' => '',
        'wallet_endpoint' => 'http://127.0.0.1/hso/api/game-wallet.php',
        'wallet_key' => '', // A separate key issued in HSO for code nro-coin.
        'coin_topup' => 'http://127.0.0.1/hso/napatm.php',
    ],
    'game' => [
        'server_id' => 1,
        'server_name' => 'SPARKS',
        'ops_port' => 707,
        'ops_key' => '',
    ],
    // Add only IPs of proxies you operate that overwrite X-Forwarded-Proto.
    'trusted_proxies' => [],
];
