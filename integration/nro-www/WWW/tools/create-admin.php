<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require dirname(__DIR__) . '/app/core.php';

try {
    $username = strtolower(trim($argv[1] ?? ''));
    $reset = ($argv[2] ?? '') === '--reset';
    if (!preg_match('/\A[a-z0-9_.-]{3,64}\z/D', $username)) {
        throw new InputError('Dùng create-admin.php TEN_ADMIN [--reset]. Tên gồm chữ, số, dấu chấm, gạch ngang hoặc gạch dưới.');
    }
    $existing = row('SELECT id FROM nro_web_admin WHERE username=?', [$username]);
    if (boolval($existing) !== $reset) {
        throw new InputError($reset ? 'Tài khoản không tồn tại để đặt lại.' : 'Tài khoản này đã tồn tại.');
    }
    fwrite(STDOUT, "Nhap mat khau quan tri (12-72 byte): ");
    $password = rtrim(fgets(STDIN) ?: '', "\r\n");
    fwrite(STDOUT, "Nhap lai mat khau: ");
    $confirmation = rtrim(fgets(STDIN) ?: '', "\r\n");
    if (strlen($password) < 12 || strlen($password) > 72 || str_contains($password, "\0") ||
        !hash_equals($password, $confirmation)) {
        throw new InputError('Mật khẩu cần 12–72 byte và phải trùng ô xác nhận.');
    }
    $hash = password_hash($password, PASSWORD_DEFAULT);
    if ($reset) {
        sql('UPDATE nro_web_admin SET password_hash=? WHERE id=?', [$hash, $existing['id']]);
    } else {
        sql('INSERT INTO nro_web_admin (username, password_hash) VALUES (?, ?)', [$username, $hash]);
    }
    fwrite(STDOUT, "Da luu tai khoan quan tri NRO: $username\n");
} catch (InputError $error) {
    fwrite(STDERR, $error->getMessage() . "\n");
    exit(1);
} catch (Throwable $error) {
    fwrite(STDERR, 'Kiem tra file cau hinh va Database/01-NRO-WWW.sql. Ma loi: ' .
        get_class($error) . ' ' . $error->getCode() . "\n");
    exit(1);
}
