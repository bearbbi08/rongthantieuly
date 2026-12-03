<?php
declare(strict_types=1);

require_once __DIR__ . '/core.php';
require_once __DIR__ . '/game.php';
require_once __DIR__ . '/view.php';

date_default_timezone_set('Asia/Ho_Chi_Minh');
ini_set('display_errors', '0');
ini_set('log_errors', '1');
set_exception_handler(static function (Throwable $error): void {
    error_log('[NRO WWW] ' . get_class($error) . ' code ' . $error->getCode());
    stop_page(503, 'Rồng Thần Online', 'Chưa thể mở website. Kiểm tra cấu hình NRO WWW và nhật ký Apache/PHP.');
});
config();
header('Content-Type: text/html; charset=UTF-8');
header("Content-Security-Policy: default-src 'self'; img-src 'self'; style-src 'self'; script-src 'self'; object-src 'none'; base-uri 'none'; form-action 'self'; frame-ancestors 'none'");
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
header('Cache-Control: no-store');
session_open();
