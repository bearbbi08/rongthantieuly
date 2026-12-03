<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require dirname(__DIR__) . '/app/core.php';
require dirname(__DIR__) . '/app/game.php';

function java_property_pattern(string $key): string
{
    return '/^[ \t]*' . preg_quote($key, '/') . '(?:[ \t]*[=:][ \t]*|[ \t]+)([^\r\n]*)/m';
}

function java_property(string $source, string $key): ?string
{
    preg_match_all(java_property_pattern($key), $source, $matches);
    return $matches[1] === [] ? null : trim(end($matches[1]));
}

function read_properties(string $path): string
{
    if (!is_file($path) || ($source = file_get_contents($path)) === false) {
        throw new InputError('Thieu tep cau hinh Java: ' . $path . '. Chay CopyNro va kiem tra -GameRoot.');
    }
    return $source;
}

function inside_directory(string $path, string $directory): bool
{
    $base = realpath($directory);
    $file = realpath($path);
    if ($base === false || $file === false) {
        return false;
    }
    $base = rtrim(str_replace('\\', '/', $base), '/') . '/';
    $file = str_replace('\\', '/', $file);
    return PHP_OS_FAMILY === 'Windows' ? strncasecmp($file, $base, strlen($base)) === 0 : str_starts_with($file, $base);
}

function save_connection_file(string $target, string $contents, string $permissionsFrom): void
{
    $temp = tempnam(dirname($target), '.nro-connection-');
    if ($temp === false) {
        throw new InputError('Khong tao duoc tep tam trong ' . dirname($target));
    }
    try {
        if (file_put_contents($temp, $contents) !== strlen($contents)) {
            throw new InputError('Khong ghi day du tep tam.');
        }
        if (PHP_OS_FAMILY !== 'Windows') {
            $owner = fileowner($permissionsFrom);
            $group = filegroup($permissionsFrom);
            $mode = fileperms($permissionsFrom);
            if ($owner === false || $group === false || $mode === false ||
                ($owner !== fileowner($temp) && !chown($temp, $owner)) ||
                ($group !== filegroup($temp) && !chgrp($temp, $group)) || !chmod($temp, $mode & 0777)) {
                throw new InputError('Khong dong bo duoc quyen tep. Chay voi quyen quan ly tep cau hinh.');
            }
        }
        if (!rename($temp, $target)) {
            throw new InputError('Khong thay duoc tep ' . $target);
        }
    } finally {
        if (is_file($temp)) {
            unlink($temp);
        }
    }
}

function apply_connections(array $options): void
{
    $activePath = config_path();
    $connectionPath = connection_config_path();
    $locations = [dirname(__DIR__), (string)($options['document-root'] ?? '')];
    foreach ($locations as $root) {
        if ($root !== '' && (inside_directory($activePath, $root) || inside_directory($connectionPath, $root))) {
            throw new InputError('Dat cau hinh PHP o ngoai web root truoc khi luu khoa ket noi.');
        }
    }
    if (!is_file($activePath)) {
        throw new InputError('Khong tim thay cau hinh PHP: ' . $activePath);
    }
    $lock = fopen($connectionPath . '.lock', 'c');
    if ($lock === false) {
        throw new InputError('Khong the tao khoa ghi cau hinh trong ' . dirname($activePath));
    }
    try {
        if (!flock($lock, LOCK_EX | LOCK_NB)) {
            throw new InputError('Dang co lenh cau hinh ket noi khac. Chay lai sau khi lenh do ket thuc.');
        }
        sync_connection_settings($options, $activePath, $connectionPath);
    } finally {
        fclose($lock);
    }
}

function sync_connection_settings(array $options, string $activePath, string $connectionPath): void
{
    $app = config();
    $settings = connection_config();
    $saved = $settings;
    $server = rtrim((string)($options['server'] ?? ''), '/\\');
    if ($server === '' || !is_dir($server)) {
        throw new InputError('Chi dinh thu muc server NRO bang --server. Vi du .../RONGTHANONLINE-FULL/server.');
    }
    $path = $server . '/nro-web-ops/web-ops.properties';
    $java = read_properties($path);
    $game = read_properties($server . '/nro-hso/config.properties');
    $javaPort = java_property($java, 'server.port') ?? java_property($game, 'server.port') ?? '707';
    $port = bridge_port(getenv('SERVER_PORT') ?: $javaPort);
    if ($port === null) {
        throw new InputError('server.port cua Java chua hop le. Dien cong so, mac dinh 707.');
    }

    $javaKey = java_property($java, 'nro.www.key');
    if (str_contains($javaKey ?? '', '${')) {
        throw new InputError('nro.www.key dang lay tu bien Spring. Dong bo game.ops_key bang khoa thuc te cua Java.');
    }
    $webKey = $app['game']['ops_key'] ?? null;
    $opsKey = connection_key_valid($javaKey) ? $javaKey
        : (connection_key_valid($webKey) ? $webKey : bin2hex(random_bytes(32)));
    if (($app['game']['ops_port'] ?? null) !== $port || $webKey !== $opsKey) {
        $settings['game'] = ['ops_port'=>$port, 'ops_key'=>$opsKey];
    }

    $newKey = isset($options['hso-key-stdin']);
    if ($newKey || isset($options['hso-url']) || isset($options['hso-code'])) {
        $hso = $app['hso'] ?? [];
        $url = (string)($options['hso-url'] ?? (($hso['endpoint'] ?? '') ?: ($options['default-hso-url'] ?? '')));
        $code = (string)($options['hso-code'] ?? (($hso['code'] ?? '') ?: 'nro-web'));
        $key = $newKey ? trim((string)fgets(STDIN, 512)) : ($hso['key'] ?? null);
        if (!hso_auth_url_valid($url)) {
            throw new InputError('URL dang nhap HSO can ket thuc bang /api/game-auth.php va dung HTTPS hoac loopback.');
        }
        if (!hso_auth_code_valid($code) || !connection_key_valid($key)) {
            throw new InputError('Kiem tra ma game web va khoa HSO gom 64 ky tu hex thuong.');
        }
        if ($url !== ($hso['endpoint'] ?? null) || $code !== ($hso['code'] ?? null) || $key !== ($hso['key'] ?? null)) {
            $settings['hso'] = ['endpoint'=>$url, 'code'=>$code, 'key'=>$key];
        }
    }

    $updates = [];
    if ($javaKey !== $opsKey) {
        $lineBreak = str_contains($java, "\r\n") ? "\r\n" : "\n";
        $javaBody = rtrim(preg_replace(java_property_pattern('nro.www.key'), '', $java), "\r\n");
        $updates[$path] = [($javaBody === '' ? '' : $javaBody . $lineBreak) . 'nro.www.key=' . $opsKey . $lineBreak, $path];
    }
    if ($settings !== $saved) {
        $updates[$connectionPath] = ["<?php\ndeclare(strict_types=1);\n\nreturn " . var_export($settings, true) . ";\n", $activePath];
    }
    if ($updates) {
        $backup = (string)($options['backup-dir'] ?? (dirname($activePath) . '/nro-connection-backups/' .
            date('Ymd-His') . '-' . bin2hex(random_bytes(4))));
        if (!is_dir($backup) && !mkdir($backup, 0700, true)) {
            throw new InputError('Khong tao duoc thu muc sao luu rieng.');
        }
        foreach (array_keys($updates) as $file) {
            if (is_file($file)) {
                $copy = $backup . '/' . basename($file);
                if (!copy($file, $copy) || (PHP_OS_FAMILY !== 'Windows' && !chmod($copy, 0600))) {
                    throw new InputError('Khong sao luu duoc tep truoc khi cap nhat.');
                }
            }
        }
        foreach ($updates as $file => [$contents, $permissionFile]) {
            save_connection_file($file, $contents, $permissionFile);
        }
        echo "Da luu ket noi. Cong Java: $port\n";
        if ($javaKey !== $opsKey) {
            echo "Khoi dong lai NRO bang run.bat tren Windows hoac dich vu nro tren Ubuntu de Java nap khoa.\n";
        }
    } else {
        echo "Cau hinh ket noi da trung khop o cap tep.\n";
    }
    echo "PHP: $activePath\n";
    if (is_file($connectionPath)) {
        echo "Tep ket noi rieng: $connectionPath\n";
    }
    echo "Chay CheckConnections sau khi Apache va Java san sang.\n";
}

function check_connections(): int
{
    echo 'PHP dang doc: ' . config_path() . "\n";
    echo 'php.ini CLI: ' . (php_ini_loaded_file() ?: '(mac dinh)') . "\n";
    $healthy = true;
    try {
        test_hso_connection();
        echo "[OK] HSO da chap nhan ma game web va khoa.\n";
    } catch (RemoteServiceError $error) {
        echo '[HSO] ' . $error->getMessage() . "\n";
        $healthy = false;
    }
    try {
        $state = game_command('status', [], 3000);
        $label = !empty($state['maintenance']) ? 'Bao tri' : (!empty($state['running']) ? 'Dang chay' : 'Dang nap hoac da dung');
        echo "[OK] Cau noi Java. Trang thai: $label\n";
    } catch (RemoteServiceError $error) {
        echo '[Java] ' . $error->getMessage() . "\n";
        $healthy = false;
    }
    return $healthy ? 0 : 2;
}

try {
    $options = getopt('', ['apply', 'server:', 'config:', 'document-root:', 'backup-dir:',
        'hso-key-stdin', 'hso-url:', 'hso-code:', 'default-hso-url:']);
    if (isset($options['config'])) {
        putenv('NRO_WWW_CONFIG=' . $options['config']);
    }
    if (isset($options['apply'])) {
        apply_connections($options);
        exit;
    }
    exit(check_connections());
} catch (InputError $error) {
    fwrite(STDERR, $error->getMessage() . "\n");
    exit(1);
} catch (Throwable $error) {
    fwrite(STDERR, 'Kiem tra quyen va cu phap cua cau hinh NRO: ' . config_path() . "\n");
    exit(1);
}
