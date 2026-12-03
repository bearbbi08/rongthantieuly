<?php
declare(strict_types=1);

const NRO_POWER_WEB_RELEASE = 2;

function server_power_actions(): array
{
    return ['start' => 'Bật game', 'stop' => 'Tắt game', 'restart' => 'Khởi động lại'];
}

function server_power_config(): array
{
    $path = preg_replace('/\.php$/i', '', config_path()) . '.power.php';
    if (!is_file($path) || !is_readable($path)) {
        throw new RemoteServiceError('Chưa cấu hình bộ điều khiển. Đặt nro-www-config.power.php cạnh cấu hình web NRO.');
    }
    try {
        $settings = require $path;
    } catch (Throwable $error) {
        throw new RemoteServiceError('Kiểm tra cú pháp tệp cấu hình bộ điều khiển.', 0, $error);
    }
    $port = is_array($settings) ? bridge_port($settings['port'] ?? null) : null;
    if ($port === null || !connection_key_valid($settings['key'] ?? null)) {
        throw new RemoteServiceError('Kiểm tra cổng và khóa 64 ký tự trong cấu hình bộ điều khiển.');
    }
    $opsPort = bridge_port(config()['game']['ops_port'] ?? null);
    if ($opsPort === null || $port === $opsPort) {
        throw new RemoteServiceError('Cổng điều khiển phải riêng và game.ops_port phải trùng server.port của NRO.');
    }
    return ['port' => $port, 'key' => $settings['key'], 'ops_port' => $opsPort];
}

function server_power_message(string $error): string
{
    return match ($error) {
        'auth' => 'Khóa điều khiển web chưa khớp với nro-power.properties.',
        'wrong_instance' => 'Cổng game.ops_port của web chưa trùng với cổng vận hành của game được điều khiển.',
        'stale' => 'Trạng thái máy chủ đã đổi. Tải lại Tổng quan trước khi gửi lệnh.',
        'state' => 'Lệnh không phù hợp với trạng thái hiện tại của máy chủ.',
        'external' => 'Cổng game đang được dùng hoặc Java đang chạy ngoài bộ điều khiển. Hãy dừng phiên cũ bằng quy trình lưu dữ liệu của nó.',
        'config_changed' => 'Cấu hình Java đã đổi. Tải lại bộ điều khiển sau khi xử lý phiên game hiện tại.',
        'missing_files' => 'Thiếu tệp để chạy NRO. Xem tên tệp trong log/nro-power.log.',
        'bridge_check' => 'Kiểm tra bộ JAR và tệp tương thích NRO. Xem log/nro-power-game.log.',
        'start_timeout' => 'Game chưa báo sẵn sàng sau thời gian chờ. Xem log/nro-power-game.log.',
        'start_failed' => 'Java đã thoát khi khởi động. Xem log/nro-power-game.log.',
        'ops_unavailable' => 'Cầu nối vận hành Java chưa sẵn sàng. Chưa gửi lệnh tắt.',
        'stop_unconfirmed' => 'Chưa xác nhận được lệnh bảo trì. Kiểm tra trạng thái hiện tại trước khi gửi lại.',
        'stop_timeout' => 'Game vẫn chưa thoát sau khi bảo trì. Kiểm tra nhật ký Java.',
        'unexpected_exit', 'game_exited' => 'Tiến trình Java đã thoát. Kiểm tra log/nro-power-game.log.',
        '' => '',
        default => 'Bộ điều khiển chưa hoàn tất lệnh. Kiểm tra trạng thái và log/nro-power.log.',
    };
}

function server_power_request(string $command, array $details = []): array
{
    $config = server_power_config();
    $endpoint = 'http://127.0.0.1:' . $config['port'] . '/v1/' . $command;
    try {
        [$status, $reply] = json_request($endpoint, [], [
            'X-NRO-Control-Key: ' . $config['key'],
            'X-NRO-Control-Ops-Port: ' . $config['ops_port'],
            ...$details,
        ], 3300);
    } catch (RemoteServiceError $error) {
        throw new RemoteServiceError('Chưa nhận được phản hồi từ bộ điều khiển NRO. Kiểm tra NroPower trên máy chạy game.', 0, $error);
    }
    if ($status === 401) {
        throw new RemoteServiceError(server_power_message('auth'));
    }
    if (!in_array($status, [200, 202], true) || ($reply['ok'] ?? false) !== true) {
        $error = value($reply, 'error');
        throw new RemoteServiceError(server_power_message($error === '' ? 'operation_failed' : $error));
    }
    if (($reply['version'] ?? null) !== 1 || ($reply['ops_port'] ?? null) !== $config['ops_port']) {
        throw new RemoteServiceError(server_power_message('wrong_instance'));
    }
    if (!preg_match('/\A[a-f0-9]{32}\z/D', value($reply, 'revision'))
        || !in_array(value($reply, 'state'), ['stopped', 'starting', 'running', 'stopping', 'restarting', 'unready', 'external', 'failed'], true)
        || !in_array(value($reply, 'result'), ['idle', 'pending', 'done', 'failed'], true)) {
        throw new RemoteServiceError('Bộ điều khiển trả trạng thái chưa hợp lệ.');
    }
    return $reply;
}

function server_power_command(array $admin): string
{
    $command = value($_POST, 'command');
    $revision = value($_POST, 'revision');
    $request = value($_POST, 'request_id');
    $actions = server_power_actions();
    if (!isset($actions[$command]) || !preg_match('/\A[a-f0-9]{32}\z/D', $revision)
        || !preg_match('/\A[a-f0-9]{32}\z/D', $request)) {
        throw new InputError('Lệnh điều khiển máy chủ chưa hợp lệ. Tải lại Tổng quan.');
    }
    $target = $actions[$command] . ' #' . $request;
    audit($admin, 'power-request', $target);
    $reply = server_power_request($command, ['X-NRO-Control-Revision: ' . $revision, 'X-NRO-Control-Request: ' . $request]);
    if (($reply['request'] ?? '') !== $request) {
        throw new RemoteServiceError('Chưa đối chiếu được mã lệnh. Kiểm tra trạng thái trước khi gửi lại.');
    }
    audit($admin, 'power-accepted', $target);
    return 'Đã chuyển lệnh ' . $actions[$command] . ' đến bộ điều khiển.';
}

function server_power_status_response(): never
{
    header('Content-Type: application/json; charset=utf-8');
    session_write_close();
    try {
        $reply = server_power_request('status');
        echo json_encode([
            'pending' => $reply['result'] === 'pending',
            'web_build' => NRO_POWER_WEB_RELEASE,
            'controller_build' => server_power_controller_build($reply),
        ], JSON_THROW_ON_ERROR);
    } catch (RemoteServiceError $error) {
        http_response_code(503);
        echo json_encode([
            'pending' => null,
            'web_build' => NRO_POWER_WEB_RELEASE,
            'controller_build' => null,
        ], JSON_THROW_ON_ERROR);
    }
    exit;
}

function server_power_overview(): array
{
    try {
        return ['reply' => server_power_request('status'), 'error' => ''];
    } catch (RemoteServiceError $error) {
        return ['reply' => [], 'error' => $error->getMessage()];
    }
}

function server_power_controller_build(array $reply): ?int
{
    if ($reply === []) {
        return null;
    }
    $build = $reply['build'] ?? 1;
    return is_int($build) && $build > 0 ? $build : null;
}

function server_power_block_details(array $reply): array
{
    if (($reply['external_control'] ?? false) === true) {
        return [
            'Có thể chuyển phiên NRO sang NroPower',
            'Cầu nối Java đã xác thực. Bấm Khởi động lại để game lưu dữ liệu và chuyển sang NroPower.',
        ];
    }
    $block = $reply['block'] ?? null;
    if (!is_array($block)) {
        return ['NroPower đang dùng bản cũ', 'Chép nro-power.jar mới để xem lý do nút bị khóa.'];
    }
    $address = value($block, 'address');
    $port = (int) ($block['port'] ?? 0);
    $endpoint = $address . ':' . $port;
    $pid = (int) ($block['pid'] ?? 0);
    return match (value($block, 'reason')) {
        'game_port' => [
            'Cổng game chưa mở được',
            "NroPower chưa mở được TCP $endpoint. Kiểm tra tiến trình đang giữ cổng trên máy Windows.",
        ],
        'ops_port' => [
            'Cổng vận hành Java chưa mở được',
            "NroPower chưa mở được TCP $endpoint. Kiểm tra tiến trình đang giữ cổng vận hành trên máy Windows.",
        ],
        'owner_running' => [
            'Tiến trình Java từ phiên trước',
            "NroPower đang theo dõi PID $pid. Kiểm tra PID và cầu nối vận hành của phiên Java này.",
        ],
        'owner_file' => [
            'Tệp theo dõi Java chưa đọc được',
            'Kiểm tra server\NroPower\game-owner.txt và xác nhận phiên Java cũ đã thoát trước khi chuyển tệp này vào thư mục sao lưu.',
        ],
        'probe_failed' => [
            'Chưa kiểm tra được cổng',
            "Kiểm tra địa chỉ và cổng $endpoint trên máy chạy NRO. Xem log/nro-power.log.",
        ],
        default => ['Cần kiểm tra máy chạy NRO', server_power_message('external')],
    };
}

function server_power_panel(?array $power = null): void
{
    $power ??= server_power_overview();
    $reply = $power['reply'];
    $message = $power['error'];
    $state = value($reply, 'state');
    $result = value($reply, 'result');
    $build = server_power_controller_build($reply);
    $externalControl = $state === 'external' && ($reply['external_control'] ?? false) === true;
    $canStop = $state === 'running' || $externalControl;
    $actions = server_power_actions();
    $label = match ($state) {
        'starting' => 'Đang bật game',
        'running' => 'Đang chạy',
        'stopping' => 'Đang bảo trì để tắt',
        'restarting' => 'Đang khởi động lại',
        'stopped' => 'Đã tắt',
        'unready' => 'Java đang chạy, chờ phản hồi',
        'failed' => 'Lệnh gần đây gặp lỗi',
        default => 'Chưa kết nối bộ điều khiển',
    };
    if ($state === 'external') {
        [$label, $message] = server_power_block_details($reply);
        if ($result === 'failed') {
            $message = trim(server_power_message(value($reply, 'detail')) . ' ' . $message);
        }
    } elseif ($result === 'failed') {
        $message = server_power_message(value($reply, 'detail'));
    } elseif ($result === 'done') {
        $command = value($reply, 'action');
        $message = isset($actions[$command]) ? 'Đã hoàn tất lệnh ' . $actions[$command] . '.' : '';
    }
    ?>
<div class="server-power" id="dieu-khien-server"
     <?= $result === 'pending' ? 'data-power-watch="' . e(admin_url('overview', ['power-status' => '1'])) . '"' : '' ?>>
    <div class="server-power-heading">
        <div>
            <h3>Điều khiển server game</h3>
            <small class="muted">Bản web <?= NRO_POWER_WEB_RELEASE ?> ·
                <?= $build === null ? 'NroPower chưa kết nối' : 'NroPower build ' . e($build) ?>
            </small>
        </div>
        <span class="operator-status<?= $canStop ? ' is-ready' : '' ?>">
            <span class="status-orb<?= $canStop ? ' online' : '' ?>" aria-hidden="true"></span>
            <?= e($label) ?>
        </span>
    </div>
    <?php if ($message !== ''): ?><p class="muted"><?= e($message) ?></p><?php endif; ?>
    <div class="actions">
        <?php foreach ($actions as $command => $name):
            $enabled = $command === 'start' ? in_array($state, ['stopped', 'failed'], true) : $canStop;
            $confirm = match ($command) {
                'stop' => 'Tắt SPARKS? Game sẽ thông báo, đếm ngược một phút và lưu dữ liệu.',
                'restart' => $externalControl
                    ? 'Chuyển SPARKS sang NroPower? Game sẽ bảo trì, lưu dữ liệu rồi khởi động lại.'
                    : 'Khởi động lại SPARKS? Người chơi sẽ tạm ngắt kết nối trong lúc bảo trì.',
                default => 'Bật máy chủ game SPARKS?',
            };
        ?>
        <form method="post" action="<?= e(admin_url('overview')) ?>" data-confirm="<?= e($confirm) ?>">
            <?php post_action('server-power'); ?>
            <input type="hidden" name="command" value="<?= e($command) ?>">
            <input type="hidden" name="revision" value="<?= e(value($reply, 'revision')) ?>">
            <input type="hidden" name="request_id" value="<?= e($enabled ? bin2hex(random_bytes(16)) : '') ?>">
            <button class="button <?= $command === 'start' ? 'gold' : 'outline' ?>" type="submit" <?= $enabled ? '' : 'disabled' ?>>
                <?= e($name) ?>
            </button>
        </form>
        <?php endforeach; ?>
    </div>
    <?php if ($result === 'pending'): ?>
        <p class="muted" role="status" data-power-note>Bộ điều khiển đang xử lý. Trang tự cập nhật khi lệnh hoàn tất.</p>
    <?php endif; ?>
</div>
<?php
}
