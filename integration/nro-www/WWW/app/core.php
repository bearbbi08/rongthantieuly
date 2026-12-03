<?php
declare(strict_types=1);

final class InputError extends RuntimeException {}

function config_path(): string
{
    return getenv('NRO_WWW_CONFIG') ?: (PHP_OS_FAMILY === 'Windows'
        ? dirname(__DIR__, 3) . '/nro-www-config.php'
        : '/etc/nro-www/config.php');
}

function connection_config_path(): string
{
    return preg_replace('/\.php$/i', '', config_path()) . '.connections.php';
}

function connection_config(): array
{
    $path = connection_config_path();
    if (!is_file($path)) {
        return [];
    }
    $config = require $path;
    if (!is_array($config)) {
        throw new RuntimeException('Invalid NRO connection configuration');
    }
    return $config;
}

function config(): array
{
    static $config;
    if (isset($config)) {
        return $config;
    }
    $path = config_path();
    if (!is_file($path) || !is_readable($path)) {
        throw new RuntimeException('Missing NRO WWW configuration');
    }
    $config = require $path;
    if (!is_array($config)) {
        throw new RuntimeException('Invalid NRO WWW configuration');
    }
    $connections = connection_config();
    foreach (['hso' => ['endpoint','code','key'], 'game' => ['ops_port','ops_key']] as $group => $keys) {
        if (!empty($connections[$group]) && is_array($connections[$group])) {
            $config[$group] = array_replace($config[$group] ?? [],
                array_intersect_key($connections[$group], array_flip($keys)));
        }
    }
    return $config;
}

function db(): PDO
{
    static $pdo;
    if (isset($pdo)) {
        return $pdo;
    }
    $config = config()['db'];
    if (!preg_match('/\A[\w.-]+\z/D', (string)$config['host']) ||
        !preg_match('/\A[a-z0-9_]+\z/iD', (string)$config['name'])) {
        throw new RuntimeException('Invalid database endpoint');
    }
    $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
        $config['host'], $config['port'], $config['name']);
    $pdo = new PDO($dsn, $config['user'], $config['password'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_EMULATE_PREPARES => false,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    $pdo->exec("SET time_zone = '+07:00'");
    return $pdo;
}

function sql(string $statement, array $values = []): PDOStatement
{
    $query = db()->prepare($statement);
    $query->execute($values);
    return $query;
}

function rows(string $statement, array $values = []): array
{
    return sql($statement, $values)->fetchAll();
}

function row(string $statement, array $values = []): ?array
{
    return sql($statement, $values)->fetch() ?: null;
}

function transaction(callable $work): void
{
    db()->beginTransaction();
    try {
        $work();
        db()->commit();
    } catch (Throwable $error) {
        if (db()->inTransaction()) {
            db()->rollBack();
        }
        throw $error;
    }
}

function game_table_available(string $table): bool
{
    static $tables = [];
    if (!array_key_exists($table, $tables)) {
        $tables[$table] = (bool)sql('SELECT 1 FROM information_schema.TABLES
            WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?', [$table])->fetchColumn();
    }
    return $tables[$table];
}

function e(mixed $value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function value(array $input, string $field): string
{
    return is_string($input[$field] ?? null) ? $input[$field] : '';
}

function text_input(array $input, string $field, string $label, int $limit, bool $required = true): string
{
    $payload = trim(value($input, $field));
    if (($required && $payload === '') || strlen($payload) > $limit || preg_match('//u', $payload) !== 1) {
        throw new InputError($label . ' chưa hợp lệ hoặc vượt quá giới hạn.');
    }
    return $payload;
}

function integer_input(array $input, string $field, string $label, int $min, int $max): int
{
    $number = filter_var(value($input, $field), FILTER_VALIDATE_INT, [
        'options' => ['min_range' => $min, 'max_range' => $max],
    ]);
    if ($number === false) {
        throw new InputError($label . " phải từ $min đến $max.");
    }
    return $number;
}

function optional_id(array $input, string $field = 'id'): ?int
{
    if (value($input, $field) === '') {
        return null;
    }
    return integer_input($input, $field, 'Mã bản ghi', 1, PHP_INT_MAX);
}

function external_url(string $url): string
{
    if (strlen($url) > 2048 || filter_var($url, FILTER_VALIDATE_URL) === false) {
        return '';
    }
    $parts = parse_url($url);
    if (!in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true) ||
        empty($parts['host']) || isset($parts['user']) || isset($parts['pass'])) {
        return '';
    }
    return $url;
}

function base_path(): string
{
    $path = config()['base_path'] ?? null;
    if ($path === null) {
        $path = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/index.php'));
        if (defined('NRO_ADMIN') && str_ends_with($path, '/admin')) {
            $path = substr($path, 0, -6);
        }
    }
    $path = rtrim($path, '/');
    return preg_match('~\A(?:/[a-zA-Z0-9_-][a-zA-Z0-9_.-]*)*\z~D', $path) ? $path : '';
}

function site_url(string $path = ''): string
{
    return base_path() . '/' . ltrim($path, '/');
}

function page_url(string $page = '', array $query = []): string
{
    if ($page !== '') {
        $query = ['p' => $page] + $query;
    }
    return site_url() . ($query ? '?' . http_build_query($query) : '');
}

function admin_url(string $tab = '', array $query = []): string
{
    if ($tab !== '') {
        $query = ['tab' => $tab] + $query;
    }
    return site_url('admin/') . ($query ? '?' . http_build_query($query) : '');
}

function redirect_to(string $url): never
{
    header('Location: ' . $url, true, 303);
    exit;
}

function is_post(): bool
{
    return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
}

function request_ip(): string
{
    return (string)($_SERVER['REMOTE_ADDR'] ?? '');
}

function apache_peer_ip(): string
{
    $ip = $_SERVER['NRO_CONNECTION_IP'] ?? $_SERVER['REDIRECT_NRO_CONNECTION_IP'] ?? '';
    return is_string($ip) && filter_var($ip, FILTER_VALIDATE_IP) !== false ? $ip : '';
}

function secure_request(): bool
{
    if (in_array(strtolower((string)($_SERVER['HTTPS'] ?? '')), ['on', '1'], true)) {
        return true;
    }
    $peer = apache_peer_ip();
    $proxies = config()['trusted_proxies'] ?? [];
    return $peer !== '' && is_array($proxies) && in_array($peer, $proxies, true)
        && strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
}

function local_http(): bool
{
    $peer = apache_peer_ip();
    $loopback = ['127.0.0.1', '::1', '::ffff:127.0.0.1'];
    return in_array(request_ip(), $loopback, true) && ($peer === '' || in_array($peer, $loopback, true)) &&
        preg_match('/\A(?:localhost|127\.0\.0\.1|\[::1\])(?::\d+)?\z/iD',
            (string)($_SERVER['HTTP_HOST'] ?? '')) === 1 &&
        !isset($_SERVER['HTTP_CF_CONNECTING_IP']) && !isset($_SERVER['HTTP_X_FORWARDED_FOR']) &&
        !isset($_SERVER['HTTP_FORWARDED']) && !isset($_SERVER['HTTP_X_FORWARDED_PROTO']) &&
        !isset($_SERVER['HTTP_X_FORWARDED_HOST']);
}

function require_protected_transport(): void
{
    if (!secure_request() && !local_http()) {
        stop_page(403, 'Kết nối cần HTTPS', 'Mở địa chỉ HTTPS, hoặc thử trực tiếp trên máy chủ bằng localhost.');
    }
}

function session_open(): void
{
    ini_set('session.use_strict_mode', '1');
    session_name('NROWWW');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => site_url(),
        'secure' => secure_request(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

function csrf_field(): void
{
    $token = $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
    echo '<input type="hidden" name="csrf" value="' . e($token) . '">';
}

function check_csrf(): void
{
    $token = $_SESSION['csrf'] ?? '';
    if ($token === '' || !hash_equals($token, value($_POST, 'csrf'))) {
        stop_page(403, 'Phiên đã hết hạn', 'Tải lại trang rồi thử lại thao tác.');
    }
}

function flash(string $message, string $type = 'success'): void
{
    $_SESSION['flash'] = [$type, $message];
}

function flash_view(): void
{
    if (isset($_SESSION['flash'])) {
        [$type, $message] = $_SESSION['flash'];
        unset($_SESSION['flash']);
        echo '<div class="flash ' . e($type) . '" role="status">' . e($message) . '</div>';
    }
}

function attempt(string $scope, string $subject, int $limit): bool
{
    $bucket = hash('sha256', $scope . '|' . $subject);
    sql('INSERT INTO nro_web_rate (bucket, attempts, expires_at)
            VALUES (?, 1, DATE_ADD(NOW(), INTERVAL 10 MINUTE))
         ON DUPLICATE KEY UPDATE attempts=IF(expires_at<=NOW(),1,LEAST(attempts+1,5000)),
            expires_at=IF(expires_at<=NOW(),VALUES(expires_at),expires_at)', [$bucket]);
    if (random_int(1, 64) === 1) {
        sql('DELETE FROM nro_web_rate WHERE expires_at < DATE_SUB(NOW(), INTERVAL 1 DAY) LIMIT 250');
    }
    return (int)row('SELECT attempts FROM nro_web_rate WHERE bucket=?', [$bucket])['attempts'] <= $limit;
}

function member(): ?array
{
    $entry = $_SESSION['member'] ?? null;
    if ($entry === null || (int)$entry['expires'] < time()) {
        unset($_SESSION['member']);
        return null;
    }
    return $entry;
}

function active_admin(): ?array
{
    $auth = $_SESSION['admin'] ?? null;
    if ($auth !== null && (int)$auth['expires'] >= time()) {
        $admin = row('SELECT id, username, password_hash, last_login
            FROM nro_web_admin WHERE id=? AND enabled=1', [$auth['id']]);
        if ($admin && hash_equals($auth['version'], hash('sha256', $admin['password_hash']))) {
            $_SESSION['admin']['expires'] = time() + 2700;
            return $admin;
        }
    }
    unset($_SESSION['admin']);
    return null;
}

function audit(array $admin, string $action, string $target): void
{
    sql('INSERT INTO nro_web_audit (admin_id, admin_name, action_code, target) VALUES (?, ?, ?, ?)',
        [$admin['id'], $admin['username'], $action, $target]);
}

function number_text(int|float|string|null $amount): string
{
    $text = (string)($amount ?? '0');
    return preg_replace('/\B(?=(\d{3})+(?!\d))/', '.', $text) ?? $text;
}

function date_text(?string $date): string
{
    return $date ? date('d/m/Y H:i', strtotime($date)) : '—';
}

function stop_page(int $status, string $title, string $message): never
{
    http_response_code($status);
    echo '<!doctype html><html lang="vi"><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>' .
        e($title) . '</title><main><h1>' . e($title) . '</h1><p>' . e($message) . '</p></main></html>';
    exit;
}
