<?php
declare(strict_types=1);

final class RemoteServiceError extends RuntimeException {}

function site_settings(): array
{
    static $settings;
    return $settings ??= array_column(
        rows('SELECT setting_key, setting_value FROM nro_web_settings'), 'setting_value', 'setting_key'
    );
}

function game_server_id(): int
{
    return (int)(config()['game']['server_id'] ?? 1);
}

function game_server_name(): string
{
    $name = trim((string)(config()['game']['server_name'] ?? ''));
    return $name === '' ? 'SPARKS' : $name;
}

function hso_link(string $name): string
{
    return external_url((string)(config()['hso'][$name] ?? ''));
}

function hso_site_page(string $path): string
{
    $home = hso_link('home');
    if ($home === '') {
        return '';
    }
    $base = preg_replace('~[?#].*$~', '', $home);
    $base = preg_replace('~/index\.php/?$~', '', $base);
    return external_url(rtrim($base, '/') . '/' . $path);
}

function connection_key_valid(mixed $key): bool
{
    return is_string($key) && preg_match('/\A[a-f0-9]{64}\z/D', $key) === 1;
}

function hso_auth_url_valid(string $endpoint): bool
{
    $parts = parse_url($endpoint);
    $https = strtolower($parts['scheme'] ?? '') === 'https';
    $loopback = in_array(strtolower($parts['host'] ?? ''), ['127.0.0.1', 'localhost', '[::1]'], true);
    return external_url($endpoint) !== '' && ($https || $loopback) &&
        !isset($parts['query']) && !isset($parts['fragment']) &&
        str_ends_with($parts['path'] ?? '', '/api/game-auth.php');
}

function hso_auth_code_valid(string $code): bool
{
    return $code !== 'nro-coin' && preg_match('/\A[a-z0-9][a-z0-9_-]{1,39}\z/D', $code) === 1;
}

function json_transport(string $endpoint): string
{
    if (function_exists('curl_init') && function_exists('curl_exec')) {
        return 'cURL';
    }
    $scheme = strtolower((string)parse_url($endpoint, PHP_URL_SCHEME));
    return filter_var(ini_get('allow_url_fopen'), FILTER_VALIDATE_BOOLEAN)
        && in_array($scheme, ['http', 'https'], true) && in_array($scheme, stream_get_wrappers(), true)
        ? 'PHP stream' : '';
}

function hso_configuration_issues(): array
{
    $hso = config()['hso'] ?? [];
    $endpoint = (string)($hso['endpoint'] ?? '');
    $issues = [];
    if (!hso_auth_url_valid($endpoint)) {
        $issues[] = 'Kiểm tra hso.endpoint. Dùng URL kết thúc bằng /api/game-auth.php, qua loopback hoặc HTTPS.';
    } elseif (json_transport($endpoint) === '') {
        $issues[] = 'PHP cần extension=curl hoặc allow_url_fopen=On để gọi HSO.';
    }
    if (!hso_auth_code_valid((string)($hso['code'] ?? ''))) {
        $issues[] = 'Kiểm tra hso.code. Mã mặc định để đăng nhập web là nro-web.';
    }
    if (!connection_key_valid($hso['key'] ?? null)) {
        $issues[] = 'Thiếu khóa hso.key gồm 64 ký tự hex. Lấy khóa của mã nro-web trong Admin HSO.';
    }
    return $issues;
}

function hso_available(): bool
{
    return hso_configuration_issues() === [];
}

function json_request(string $endpoint, array $request, array $headers, int $timeoutMs = 7000): array
{
    $transport = json_transport($endpoint);
    $headers = ['Accept: application/json', 'Content-Type: application/json', ...$headers];
    $payload = json_encode($request, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    [$status, $body] = match ($transport) {
        'cURL' => curl_json_post($endpoint, $payload, $headers, $timeoutMs),
        'PHP stream' => stream_json_post($endpoint, $payload, $headers, $timeoutMs),
        default => throw new RemoteServiceError('Bật extension=curl hoặc allow_url_fopen=On trong PHP.'),
    };
    $json = json_decode($body, true, 12);
    return [$status, is_array($json) ? $json : []];
}

function stream_json_post(string $endpoint, string $payload, array $headers, int $timeoutMs): array
{
    $context = stream_context_create([
        'http' => [
            'method' => 'POST',
            'header' => [...$headers, 'Connection: close'],
            'content' => $payload,
            'timeout' => $timeoutMs / 1000,
            'follow_location' => 0,
            'max_redirects' => 0,
            'ignore_errors' => true,
        ],
        'ssl' => ['verify_peer' => true, 'verify_peer_name' => true, 'allow_self_signed' => false],
    ]);
    $stream = @fopen($endpoint, 'rb', false, $context);
    if ($stream === false) {
        throw new RemoteServiceError('Không mở được kết nối. Kiểm tra dịch vụ đích và chứng chỉ nếu dùng HTTPS.');
    }
    try {
        $body = @stream_get_contents($stream, 32769);
        $metadata = stream_get_meta_data($stream);
        if ($body === false || strlen($body) > 32768 || !empty($metadata['timed_out'])) {
            throw new RemoteServiceError('Chưa đọc được phản hồi đầy đủ từ dịch vụ.');
        }
        $status = 0;
        foreach ($metadata['wrapper_data'] ?? [] as $line) {
            if (preg_match('/\AHTTP\/\S+\s+(\d{3})\b/', $line, $parts)) {
                $status = (int)$parts[1];
            }
        }
        return [$status, $body];
    } finally {
        fclose($stream);
    }
}

function curl_json_post(string $endpoint, string $payload, array $headers, int $timeoutMs): array
{
    $handle = curl_init($endpoint);
    if ($handle === false) {
        throw new RemoteServiceError('Không mở được kết nối.');
    }
    $body = '';
    try {
        curl_setopt_array($handle, [
            CURLOPT_POST => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_CONNECTTIMEOUT_MS => 1800,
            CURLOPT_TIMEOUT_MS => $timeoutMs,
            CURLOPT_PROXY => '',
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_POSTFIELDS => $payload,
            CURLOPT_WRITEFUNCTION => static function ($connection, string $chunk) use (&$body): int {
                if (strlen($body) + strlen($chunk) > 32768) {
                    return 0;
                }
                $body .= $chunk;
                return strlen($chunk);
            },
        ]);
        if (curl_exec($handle) === false) {
            throw new RemoteServiceError('Kết nối hết thời gian chờ hoặc dịch vụ chưa sẵn sàng.');
        }
        $status = (int)curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
    } finally {
        unset($handle);
    }
    return [$status, $body];
}

function test_hso_connection(): void
{
    if ($issues = hso_configuration_issues()) {
        throw new RemoteServiceError(implode(' ', $issues));
    }
    $hso = config()['hso'];
    [$status, $reply] = json_request($hso['endpoint'], ['check' => true], [
        'X-HSONTC-Game: ' . $hso['code'],
        'X-HSONTC-Key: ' . $hso['key'],
    ], 3500);
    // HSO validates the game key before it checks that the login fields are present.
    if ($status === 400 && ($reply['error'] ?? '') === 'invalid_request') {
        return;
    }
    throw new RemoteServiceError(match (true) {
        $status === 401 && ($reply['error'] ?? '') === 'invalid_game' =>
            'HSO từ chối mã game hoặc khóa. Mở Admin HSO → Tài khoản liên game, kiểm tra mã đang bật và khóa đúng mã.',
        $status === 403 && ($reply['error'] ?? '') === 'https_required' =>
            'HSO yêu cầu HTTPS hoặc HTTP trên 127.0.0.1. Kiểm tra địa chỉ và cấu hình proxy của HSO.',
        $status === 403 => 'Apache từ chối truy cập game-auth.php. Kiểm tra quyền trong api/.htaccess của HSO.',
        $status === 404 => 'Thiếu game-auth.php tại địa chỉ đã cấu hình. Kiểm tra cổng Apache và thư mục HSO.',
        $status === 429 => 'HSO đang giới hạn số yêu cầu. Thử lại sau.',
        $status === 503 => 'API HSO chưa sẵn sàng. Kiểm tra bảng web_game_auth_clients và nhật ký PHP HSO.',
        default => 'API đăng nhập HSO trả phản hồi ngoài dự kiến (HTTP ' . $status . '). Kiểm tra đường dẫn và cổng Apache.',
    });
}

function hso_login(string $username, string $password): ?array
{
    if (!hso_available()) {
        throw new RemoteServiceError('Đăng nhập web HSO đang chờ quản trị viên cấu hình.');
    }
    if ($username === '' || strlen($username) > 50 || $password === '' || strlen($password) > 255 ||
        str_contains($password, "\0") || preg_match('//u', $username . $password) !== 1) {
        return null;
    }
    $hso = config()['hso'];
    [$status, $reply] = json_request($hso['endpoint'], ['username' => $username, 'password' => $password, 'wallet_session' => true], [
        'X-HSONTC-Game: ' . $hso['code'],
        'X-HSONTC-Key: ' . $hso['key'],
    ]);
    if ($status === 401 && ($reply['error'] ?? '') === 'invalid_credentials') {
        return null;
    }
    if ($status === 401 && ($reply['error'] ?? '') === 'invalid_game') {
        throw new RemoteServiceError('Kết nối đăng nhập NRO chưa được HSO cho phép. Báo admin kiểm tra mã nro-web và khóa đăng nhập.');
    }
    if ($status === 403 && ($reply['error'] ?? '') === 'https_required') {
        throw new RemoteServiceError('API đăng nhập HSO yêu cầu HTTPS hoặc kết nối localhost.');
    }
    if ($status === 429) {
        throw new RemoteServiceError('Bạn đã thử nhiều lần. Vui lòng đợi rồi thử lại.');
    }
    $id = $reply['account_id'] ?? '';
    $name = $reply['username'] ?? '';
    if ($status === 200 && is_string($id) && preg_match('/\A[1-9][0-9]{0,9}\z/D', $id) &&
        is_string($name) && $name !== '' && strlen($name) <= 80) {
        $proof = $reply['wallet_proof'] ?? '';
        $identity = ['id' => $id, 'username' => $name];
        if (is_string($proof) && preg_match('/\A[a-f0-9]{64}\z/D', $proof)) {
            $identity['wallet_proof'] = $proof;
            $identity['wallet_code'] = $hso['code'];
        }
        return $identity;
    }
    throw new RemoteServiceError('Chưa thể xác thực qua HSO. Vui lòng thử lại sau.');
}

function bridge_port(mixed $value): ?int
{
    if (!(is_int($value) || is_string($value)) || !preg_match('/\A[0-9]{1,5}\z/D', (string)$value)) {
        return null;
    }
    $port = (int)$value;
    return $port > 0 && $port <= 65535 ? $port : null;
}

function bridge_configuration_issues(): array
{
    $game = config()['game'] ?? [];
    $port = bridge_port($game['ops_port'] ?? null);
    $issues = [];
    if ($port === null) {
        $issues[] = 'Đặt game.ops_port trùng server.port của Java NRO, mặc định là 707.';
    } elseif (json_transport('http://127.0.0.1:' . $port) === '') {
        $issues[] = 'PHP cần extension=curl hoặc allow_url_fopen=On để gọi cầu nối Java.';
    }
    if (!connection_key_valid($game['ops_key'] ?? null)) {
        $issues[] = 'Thiếu khóa game.ops_key gồm 64 ký tự hex. Đồng bộ khóa với nro.www.key trong web-ops.properties.';
    }
    return $issues;
}

function bridge_available(): bool
{
    return bridge_configuration_issues() === [];
}

function game_command(string $action, array $arguments = [], int $timeout = 10000): array
{
    if ($issues = bridge_configuration_issues()) {
        throw new RemoteServiceError(implode(' ', $issues));
    }
    $game = config()['game'];
    $loopback = '127.0.0.1:' . (int)$game['ops_port'];
    try {
        [$status, $reply] = json_request('http://' . $loopback . '/internal/nro-www',
            ['action' => $action] + $arguments, ['X-NRO-Ops-Key: ' . $game['ops_key']], $timeout);
    } catch (RemoteServiceError $error) {
        throw new RemoteServiceError('Chưa nhận được phản hồi từ Java tại ' . $loopback .
            '. Kiểm tra tiến trình NRO, launcher và server.port trước khi thử lại.', 0, $error);
    }
    if ($status !== 200 || ($reply['ok'] ?? null) !== true) {
        throw new RemoteServiceError(match ($status) {
            401 => 'Khóa vận hành web và server NRO chưa trùng nhau.',
            404 => 'Server NRO đang chạy bằng launcher chưa nạp cầu nối WWW.',
            409 => 'Server NRO đang bảo trì hoặc chưa sẵn sàng cho thao tác này.',
            default => 'Server NRO chưa xác nhận thao tác. Kiểm tra trạng thái trước khi gửi lại.',
        });
    }
    return $reply;
}

function ranking(int $limit, string $metric = 'power'): array
{
    $limit = max(1, min(100, $limit));
    $power = match ($metric) {
        'diamond' => 'p.diamond',
        'ruby' => 'p.ruby',
        'xu' => 'p.xu',
        default => "CAST(IFNULL(JSON_UNQUOTE(JSON_EXTRACT(IF(JSON_VALID(p.power_info), p.power_info, '{}'), '$.power')), '0') AS DECIMAL(20,0))",
    };
    return rows("SELECT p.name, p.gender, $power AS power
        FROM rto_player p
        JOIN rto_hso_account h ON h.rto_user_id=p.user_id
        JOIN rto_user u ON u.id=p.user_id
        WHERE p.server=? AND p.is_lock=0 AND u.is_lock=0
          AND (u.lock_time IS NULL OR u.lock_time<=NOW())
        ORDER BY power DESC, p.id ASC LIMIT $limit", [game_server_id()]);
}

function member_profile(string $hsoId): ?array
{
    return row('SELECT u.id AS user_id, u.is_lock, u.lock_time, p.id AS player_id, p.name, p.gender,
            p.power_info, p.diamond, p.ruby, p.xu, p.create_time, p.is_lock AS player_locked
        FROM rto_hso_account h JOIN rto_user u ON u.id=h.rto_user_id
        LEFT JOIN rto_player p ON p.user_id=u.id AND p.server=?
        WHERE h.hso_account_id=?', [game_server_id(), $hsoId]);
}

function power_value(?string $powerInfo): string
{
    $power = json_decode($powerInfo ?? '{}', true, 10, JSON_BIGINT_AS_STRING)['power'] ?? 0;
    return is_int($power) || is_string($power) ? (string)$power : '0';
}

function planet(int|string|null $gender): string
{
    return match ((string)$gender) {
        '0' => 'Trái Đất',
        '1' => 'Namek',
        '2' => 'Saiyan',
        default => '—',
    };
}

function account_locked(array $account): bool
{
    return (int)$account['is_lock'] !== 0 ||
        (!empty($account['lock_time']) && strtotime($account['lock_time']) > time());
}

function categories(): array
{
    return ['notice' => 'Thông báo', 'event' => 'Sự kiện', 'guide' => 'Hướng dẫn'];
}

function platforms(): array
{
    return ['windows' => 'Windows', 'android' => 'Android', 'ios' => 'iOS', 'java' => 'Java / JAR', 'other' => 'Khác'];
}

function order_type(int|string $type): string
{
    return match ((int)$type) {
        0 => 'Thẻ',
        1, 4 => 'ATM',
        2 => 'MoMo',
        3 => 'Quà',
        5 => 'Coin HSO',
        default => 'Khác',
    };
}

function successful_order(array $data): bool
{
    return (int)$data['status'] === 1;
}
