<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
ini_set('display_errors', '0');

function ask(string $message, string $default = ''): string
{
    echo $message . ': ';
    $value = trim(trim((string)fgets(STDIN)), '"');
    return $value === '' ? $default : $value;
}

function nro_check_target(string $url): array
{
    $parts = parse_url($url);
    $host = strtolower($parts['host'] ?? '');
    $scheme = strtolower($parts['scheme'] ?? '');
    $local = in_array($host, ['localhost', '127.0.0.1', '[::1]'], true);
    if (filter_var($url, FILTER_VALIDATE_URL) === false || !isset($parts['host']) ||
        isset($parts['user']) || isset($parts['pass']) || ($scheme !== 'https' && !($scheme === 'http' && $local)) ||
        !preg_match('~\A((?:/[A-Za-z0-9_.-]+)*)/admin(?:/index\.php|/?)\z~D', $parts['path'] ?? '', $match) ||
        preg_match('~(?:^|/)\.{1,2}(?:/|$)~D', $match[1])) {
        throw new InvalidArgumentException('Dùng URL Admin, ví dụ http://localhost/nro/admin/ hoặc URL HTTPS bạn đang mở.');
    }
    $origin = $scheme . '://' . $host . (isset($parts['port']) ? ':' . $parts['port'] : '');
    return [$origin . $match[1] . '/admin/', $match[1]];
}

function nro_check_get(string $url): array
{
    $status = 0;
    $headers = [];
    $body = '';
    $consume = static function (string $line) use (&$status, &$headers): void {
        if (preg_match('/^HTTP\/\S+\s+(\d{3})\b/i', $line, $match)) {
            $status = (int)$match[1];
            $headers = [];
        } elseif (str_contains($line, ':')) {
            [$name, $value] = explode(':', $line, 2);
            $headers[strtolower(trim($name))] = trim($value);
        }
    };

    if (function_exists('curl_init') && function_exists('curl_exec')) {
        $handle = curl_init($url);
        curl_setopt_array($handle, [
            CURLOPT_FOLLOWLOCATION => false, CURLOPT_PROXY => '', CURLOPT_CONNECTTIMEOUT_MS => 1600,
            CURLOPT_TIMEOUT_MS => 3000, CURLOPT_SSL_VERIFYPEER => true, CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_HTTPHEADER => ['Cache-Control: no-cache'],
            CURLOPT_HEADERFUNCTION => static function ($handle, string $line) use ($consume): int {
                $consume($line);
                return strlen($line);
            },
            CURLOPT_WRITEFUNCTION => static function ($handle, string $chunk) use (&$body): int {
                $body .= substr($chunk, 0, max(0, 8192 - strlen($body)));
                return strlen($chunk);
            },
        ]);
        curl_exec($handle);
        return [$status, $headers, $body];
    }

    $context = stream_context_create([
        'http' => ['method'=>'GET', 'timeout'=>3, 'follow_location'=>0, 'max_redirects'=>0,
            'ignore_errors'=>true, 'header'=>['Cache-Control: no-cache', 'Connection: close']],
        'ssl' => ['verify_peer'=>true, 'verify_peer_name'=>true],
    ]);
    $connection = @fopen($url, 'rb', false, $context);
    if ($connection !== false) {
        foreach (stream_get_meta_data($connection)['wrapper_data'] ?? [] as $line) {
            $consume($line);
        }
        $body = (string)@stream_get_contents($connection, 8192);
        fclose($connection);
    }
    return [$status, $headers, $body];
}

function nro_check_web_roots(string $xampp, string $prefix, string $extra = ''): array
{
    $htdocs = $xampp . '/htdocs';
    $candidates = [$extra, $htdocs . $prefix, $htdocs, ...array_slice(glob($htdocs . '/*', GLOB_ONLYDIR) ?: [], 0, 150)];
    $apacheConf = $xampp . '/apache/conf';
    $configs = [$apacheConf . '/httpd.conf', ...array_slice(glob($apacheConf . '/extra/*.conf') ?: [], 0, 50)];
    foreach ($configs as $path) {
        if (!is_file($path) || ($content = @file_get_contents($path, false, null, 0, 262144)) === false) {
            continue;
        }
        preg_match_all('/^\h*DocumentRoot\h+(?:"([^"\r\n]+)"|(\S+))/mi', $content, $docs, PREG_SET_ORDER);
        foreach ($docs as $line) {
            $dir = $line[1] ?: $line[2];
            $candidates[] = $dir . $prefix;
            $candidates[] = $dir;
        }
        preg_match_all('/^\h*Alias\h+(?:"([^"\r\n]+)"|(\S+))\h+(?:"([^"\r\n]+)"|(\S+))/mi', $content, $aliases, PREG_SET_ORDER);
        foreach ($aliases as $line) {
            $alias = rtrim($line[1] ?: $line[2], '/');
            if (str_starts_with($prefix . '/', $alias . '/')) {
                $candidates[] = ($line[3] ?: $line[4]) . substr($prefix, strlen($alias));
            }
        }
    }
    $roots = [];
    foreach ($candidates as $p) {
        $p = str_replace(['\\', '${SRVROOT}'], ['/', $xampp . '/apache'], $p);
        if ($p === '' || str_starts_with($p, '//') || str_contains($p, '${')) {
            continue;
        }
        $real = realpath($p);
        if ($real === false || !is_file($real . '/admin/index.php') || !is_file($real . '/app/core.php')) {
            continue;
        }
        $core = @file_get_contents($real . '/app/core.php', false, null, 0, 32768);
        if (is_string($core) && str_contains($core, 'NRO_WWW_CONFIG')) {
            $roots[$real] = $real;
        }
    }
    return array_values($roots);
}

function nro_check_locate(string $base, array $candidates): array
{
    $filename = 'nro-kiem-tra-' . bin2hex(random_bytes(8)) . '.txt';
    $tokens = [];
    $files = [];
    try {
        foreach ($candidates as $folder) {
            $path = $folder . '/admin/' . $filename;
            $file = @fopen($path, 'xb');
            if ($file === false) {
                continue;
            }
            $files[] = $path;
            $token = bin2hex(random_bytes(16));
            if (fwrite($file, $token) === strlen($token)) {
                $tokens[$token] = $folder;
            }
            fclose($file);
        }
        [$status, , $body] = $files ? nro_check_get($base . $filename) : [0, [], ''];
        return [$tokens[trim($body)] ?? null, $status, count($files)];
    } finally {
        foreach ($files as $path) {
            @unlink($path);
        }
    }
}

function nro_check_services(string $source, string $web, array &$lines): void
{
    require $source . '/app/core.php';
    require $source . '/app/game.php';
    $default = getenv('NRO_WWW_CONFIG') ?: dirname($web, 2) . DIRECTORY_SEPARATOR . 'nro-www-config.php';
    $configFile = ask('Đường dẫn cấu hình PHP theo Admin NRO (Enter = ' . $default . ')', $default);
    if (!str_ends_with(strtolower($configFile), '.php') || !is_file($configFile)) {
        $lines[] = '[Cấu hình] Chưa tìm thấy tệp PHP. Đối chiếu dòng Cấu hình PHP đang đọc trong Admin.';
        return;
    }
    $lines[] = '[Cấu hình kiểm tra] ' . $configFile;
    putenv('NRO_WWW_CONFIG=' . $configFile);
    ob_start();
    try {
        config();
    } catch (Throwable) {
        $lines[] = '[Cấu hình] PHP CLI không đọc được tệp đã chọn hoặc tệp .connections.php đi kèm.';
        return;
    } finally {
        ob_end_clean();
    }
    try {
        test_hso_connection();
        $lines[] = '[HSO] Mã web và khóa được API HSO chấp nhận.';
    } catch (RemoteServiceError $error) {
        $lines[] = '[HSO] ' . $error->getMessage();
    } catch (Throwable) {
        $lines[] = '[HSO] PHP CLI không thực hiện được phép kiểm tra.';
    }
    try {
        $state = game_command('status', [], 3000);
        $lines[] = '[Java] Đã kết nối. Trạng thái ' . (!empty($state['maintenance']) ? 'Bảo trì' : (!empty($state['running']) ? 'Đang chạy' : 'Đang nạp hoặc dừng')) . '.';
    } catch (RemoteServiceError $error) {
        $lines[] = '[Java] ' . $error->getMessage();
    } catch (Throwable) {
        $lines[] = '[Java] PHP CLI không thực hiện được phép kiểm tra.';
    }
}

function nro_check_installation(string $source, string $xampp, array &$lines): void
{
    $default = 'http://localhost/nro/admin/';
    [$base, $prefix] = nro_check_target(ask('URL Admin NRO đang mở (Enter = ' . $default . ')', $default));
    $lines[] = '[Địa chỉ] ' . $base;
    $lines[] = '[XAMPP] ' . $xampp;
    echo "Đang kiểm tra URL và thư mục web...\n";
    [$status, $headers] = nro_check_get($base . 'index.php?tab=settings&kiemtra=' . bin2hex(random_bytes(4)));
    $version = $headers['x-sparks-nro-connections'] ?? '';
    $lines[] = '[PHP qua HTTP] ' . ($status ? 'HTTP ' . $status : 'chưa có phản hồi') .
        '. Dấu bản PHP ' . ($version === '2' ? 'đã nhận' : 'chưa nhận') . '.';
    if ($status === 0) {
        $lines[] = '[Xử lý] Kiểm tra Apache, cổng và chứng chỉ nếu dùng HTTPS. PHP CLI cần cURL hoặc allow_url_fopen để gửi yêu cầu.';
        return;
    }
    if ($status >= 300 && $status < 400 && $version !== '2') {
        $lines[] = '[Xử lý] URL đang chuyển hướng. Mở Admin trong trình duyệt và chạy lại với địa chỉ sau khi chuyển hướng.';
        return;
    }
    [$web, $markerStatus, $count] = nro_check_locate($base, nro_check_web_roots($xampp, $prefix));
    if ($web === null) {
        $hint = ask('Nếu biết đường dẫn thư mục website NRO, nhập vào đây. Enter để bỏ qua');
        if ($hint !== '') {
            [$web, $markerStatus, $count] = nro_check_locate($base, nro_check_web_roots($xampp, $prefix, $hint));
        }
    }
    if ($web === null) {
        $lines[] = '[Thư mục web] Chưa xác minh. Đã đặt tệp thử ở ' . $count .
            ' thư mục. Phản hồi tệp thử ' . ($markerStatus ? 'HTTP ' . $markerStatus : 'chưa có') . '.';
        $lines[] = '[Xử lý] Đối chiếu DocumentRoot hoặc Alias /nro trên đúng máy Apache phục vụ URL. Dùng lại địa chỉ và đường dẫn vừa xác nhận.';
        return;
    }
    $lines[] = '[Thư mục web đã xác minh] ' . $web;

    $files = ['admin/index.php','app/core.php','app/game.php','app/admin_content.php','app/admin_game.php','tools/connections.php','tools/.htaccess'];
    $mismatch = [];
    foreach ($files as $file) {
        if (!is_file($web . '/' . $file) ||
            hash_file('sha256', $web . '/' . $file) !== hash_file('sha256', $source . '/' . $file)) {
            $mismatch[] = $file;
        }
    }
    $lines[] = '[Tệp trên ổ đĩa] ' . ($mismatch ? 'Khác bản trong gói gồm ' . implode(', ', $mismatch) : 'Các tệp sửa web khớp gói') . '.';
    if ($version !== '2' || $mismatch) {
        $lines[] = '[Xử lý] ' . ($mismatch ? 'Đối chiếu các tệp đã liệt kê và chép tay vào đường dẫn web đã xác minh.' :
            'Tệp trên ổ đĩa đã khớp. Stop/Start đúng Apache rồi mở trực tiếp admin/index.php của địa chỉ trên.');
        return;
    }
    if ($status >= 500) {
        $lines[] = '[Xử lý] Apache đã nạp bản sửa nhưng PHP trả lỗi. Xem nhật ký PHP của Apache để kiểm tra cấu hình và database.';
        return;
    }
    nro_check_services($source, $web, $lines);
}

$source = is_file(__DIR__ . '/WWW/app/game.php') ? __DIR__ . '/WWW' : __DIR__;
$xampp = rtrim(str_replace('\\', '/', $argv[1] ?? 'C:/xampp'), '/');
$lines = ['KẾT QUẢ KIỂM TRA NRO SPARKS'];
try {
    if (!is_file($source . '/admin/index.php') || !is_file($source . '/app/game.php')) {
        throw new RuntimeException('Missing extracted source files');
    }
    nro_check_installation($source, $xampp, $lines);
} catch (InvalidArgumentException $error) {
    $lines[] = '[Địa chỉ] ' . $error->getMessage();
} catch (Throwable) {
    $lines[] = '[Kiểm tra] Chưa hoàn tất. Kiểm tra quyền đọc thư mục XAMPP và phiên bản PHP.';
}
$text = implode(PHP_EOL, $lines) . PHP_EOL;
echo PHP_EOL . $text;
if (@file_put_contents(__DIR__ . '/KET_QUA_NRO.txt', $text) !== false) {
    echo "Đã ghi KET_QUA_NRO.txt cạnh tệp kiểm tra.\n";
}
