<?php
declare(strict_types=1);

function admin_login(): void
{
    $name = strtolower(trim(value($_POST, 'username')));
    $password = value($_POST, 'password');
    if (!attempt('admin-ip', request_ip(), 40) ||
        !attempt('admin-name', substr($name, 0, 64), 10)) {
        throw new InputError('Đã thử nhiều lần. Vui lòng đợi khoảng 10 phút rồi thử lại.');
    }
    if (!preg_match('/\A[a-z0-9_.-]{3,64}\z/D', $name) || $password === '' || strlen($password) > 72 ||
        str_contains($password, "\0")) {
        throw new InputError('Tên hoặc mật khẩu quản trị chưa đúng.');
    }
    $admin = row('SELECT id, username, password_hash FROM nro_web_admin WHERE username=? AND enabled=1', [$name]);
    $dummy = '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2uheWG/igi.';
    $valid = password_verify($password, $admin['password_hash'] ?? $dummy);
    if (!$valid || !$admin) {
        throw new InputError('Tên hoặc mật khẩu quản trị chưa đúng.');
    }
    transaction(function () use ($admin): void {
        sql('UPDATE nro_web_admin SET last_login=NOW() WHERE id=?', [$admin['id']]);
        audit($admin, 'admin-login', (string)$admin['id']);
    });
    session_regenerate_id(true);
    unset($_SESSION['csrf']);
    $_SESSION['admin'] = ['id' => $admin['id'], 'version' => hash('sha256', $admin['password_hash']),
        'expires' => time() + 2700];
}

function change_admin_password(array $admin): void
{
    $old = value($_POST, 'current');
    $new = value($_POST, 'password');
    if (!password_verify($old, $admin['password_hash'])) {
        throw new InputError('Mật khẩu quản trị hiện tại chưa đúng.');
    }
    if (strlen($new) < 12 || strlen($new) > 72 || str_contains($new, "\0") ||
        !hash_equals($new, value($_POST, 'confirmation'))) {
        throw new InputError('Mật khẩu mới cần 12–72 byte và hai ô xác nhận phải giống nhau.');
    }
    $hash = password_hash($new, PASSWORD_DEFAULT);
    transaction(function () use ($admin, $hash): void {
        if (sql('UPDATE nro_web_admin SET password_hash=? WHERE id=? AND password_hash=?',
                [$hash, $admin['id'], $admin['password_hash']])->rowCount() !== 1) {
            throw new InputError('Phiên quản trị đã đổi. Hãy đăng nhập lại.');
        }
        audit($admin, 'admin-password', (string)$admin['id']);
    });
    session_regenerate_id(true);
    unset($_SESSION['csrf']);
    $_SESSION['admin']['version'] = hash('sha256', $hash);
}

function save_news(array $admin): void
{
    $id = optional_id($_POST);
    $category = value($_POST, 'category');
    if (!isset(categories()[$category])) {
        throw new InputError('Danh mục tin chưa hợp lệ.');
    }
    $fields = [
        text_input($_POST, 'title', 'Tiêu đề', 180), text_input($_POST, 'summary', 'Tóm tắt', 280),
        text_input($_POST, 'content', 'Nội dung', 25000), $category, value($_POST, 'published') === '1' ? 1 : 0,
    ];
    transaction(function () use ($admin, $id, $fields): void {
        if ($id === null) {
            sql('INSERT INTO nro_web_posts (title, summary, content, category, published, slug) VALUES (?, ?, ?, ?, ?, ?)',
                [...$fields, 'tin-' . bin2hex(random_bytes(8))]);
            $id = db()->lastInsertId();
        } else {
            sql('UPDATE nro_web_posts SET title=?, summary=?, content=?, category=?, published=? WHERE id=?',
                [...$fields, $id]);
        }
        audit($admin, 'post-save', (string)$id);
    });
}

function save_download(array $admin): void
{
    $id = optional_id($_POST);
    $platform = value($_POST, 'platform');
    $link = external_url(trim(value($_POST, 'link')));
    if (!isset(platforms()[$platform]) || !$link) {
        throw new InputError('Chọn nền tảng và nhập một liên kết HTTP hoặc HTTPS hợp lệ.');
    }
    $fields = [$platform, text_input($_POST, 'label', 'Tên bản tải', 120),
        text_input($_POST, 'version', 'Phiên bản', 40, false), $link,
        text_input($_POST, 'guidance', 'Ghi chú', 300, false), value($_POST, 'published') === '1' ? 1 : 0];
    transaction(function () use ($admin, $id, $fields): void {
        if ($id === null) {
            sql('INSERT INTO nro_web_downloads (platform, label, version, link, guidance, published) VALUES (?, ?, ?, ?, ?, ?)',
                $fields);
            $id = db()->lastInsertId();
        } else {
            sql('UPDATE nro_web_downloads SET platform=?, label=?, version=?, link=?, guidance=?, published=? WHERE id=?',
                [...$fields, $id]);
        }
        audit($admin, 'download-save', (string)$id);
    });
}

function save_site(array $admin): void
{
    $support = text_input($_POST, 'support', 'Địa chỉ hỗ trợ', 1000, false);
    if ($support !== '' && !external_url($support)) {
        throw new InputError('Địa chỉ hỗ trợ cần là URL HTTP hoặc HTTPS.');
    }
    $fields = [
        'title' => text_input($_POST, 'title', 'Tên website', 100),
        'intro' => text_input($_POST, 'intro', 'Giới thiệu', 250),
        'support' => $support,
        'maintenance' => value($_POST, 'maintenance') === '1' ? '1' : '0',
        'maintenance_text' => text_input($_POST, 'maintenance_text', 'Thông báo bảo trì', 300),
    ];
    transaction(function () use ($admin, $fields): void {
        foreach ($fields as $key => $setting) {
            sql('INSERT INTO nro_web_settings (setting_key, setting_value) VALUES (?, ?)
                ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value)', [$key, $setting]);
        }
        audit($admin, 'settings-save', 'website');
    });
}

function set_account_lock(array $admin, bool $lock): void
{
    $id = integer_input($_POST, 'id', 'ID tài khoản NRO', 1, 2147483647);
    transaction(function () use ($admin, $lock, $id): void {
        $account = row('SELECT u.id FROM rto_user u JOIN rto_hso_account h ON h.rto_user_id=u.id
            WHERE u.id=? AND u.server=? FOR UPDATE', [$id, game_server_id()]);
        if (!$account) {
            throw new InputError('Tài khoản NRO đã liên kết không tồn tại ở máy chủ này.');
        }
        sql('UPDATE rto_user SET is_lock=?, lock_time=NULL WHERE id=?', [$lock ? 1 : 0, $id]);
        audit($admin, $lock ? 'account-lock' : 'account-unlock', (string)$id);
    });
}

function create_gift(array $admin): string
{
    $code = strtolower(trim(value($_POST, 'code')));
    if (!preg_match('/\A[a-z0-9]{5,30}\z/D', $code)) {
        throw new InputError('Giftcode phải dài 5–30 ký tự, chỉ gồm chữ và số.');
    }
    $days = integer_input($_POST, 'days', 'Số ngày hiệu lực', 1, 365);
    $level = integer_input($_POST, 'level', 'Cấp yêu cầu', 0, 100);
    $task = integer_input($_POST, 'task', 'Nhiệm vụ yêu cầu', 0, 1000);
    if ($task > 0 && !row('SELECT id FROM rto_task WHERE id=?', [$task])) {
        throw new InputError('Chọn ID nhiệm vụ có trong NRO hoặc để 0.');
    }
    $active = integer_input($_POST, 'active', 'Điểm năng động', 0, 100000000);
    $rewards = $_POST['reward'] ?? [];
    if (!is_array($rewards) || count($rewards) > 8) {
        throw new InputError('Mỗi mã có tối đa 8 dòng vật phẩm.');
    }
    $items = [];
    foreach ($rewards as $reward) {
        if (!is_array($reward) || value($reward, 'id') === '') {
            continue;
        }
        $id = integer_input($reward, 'id', 'ID vật phẩm', 0, 2147483647);
        $item = row('SELECT is_up, max_quantity FROM rto_item_template WHERE id=?', [$id]);
        if (!$item) {
            throw new InputError('Không tìm thấy ID vật phẩm ' . $id . ' trong NRO.');
        }
        $quantity = integer_input($reward, 'count', 'Số lượng', 1, 30000);
        $expiry = integer_input($reward, 'expiry', 'Hạn vật phẩm', 0, 365);
        $stack = $item['is_up'] ? max(1, (int)$item['max_quantity']) : 1;
        if ($quantity > $stack * (8 - count($items))) {
            throw new InputError('Mỗi giftcode có tối đa 8 ô quà. Trang bị rời chiếm một ô mỗi món.');
        }
        $locked = value($reward, 'locked') === '1';
        for ($remaining = $quantity; $remaining > 0; $remaining -= $stack) {
            $items[] = ['id' => $id, 'quantity' => min($remaining, $stack), 'expiry' => $expiry,
                'is_lock' => $locked, 'options' => [], 'is_default' => true, 'is_max' => false];
        }
    }
    if (!$items) {
        throw new InputError('Thêm ít nhất một vật phẩm cho giftcode.');
    }
    audit($admin, 'gift-create-request', $code);
    // The original table uses MyISAM and manually allocated IDs. Allocate and insert in one statement.
    $saved = sql('INSERT INTO rto_gift_code (id, code, items, level_require, task_require, active_point_require, expiry_time, server)
        SELECT COALESCE(MAX(id),0)+1, ?, ?, ?, ?, ?, DATE_ADD(NOW(), INTERVAL ? DAY), ?
        FROM rto_gift_code HAVING COALESCE(SUM(LOWER(code)=?),0)=0',
        [$code, json_encode($items, JSON_THROW_ON_ERROR), $level, $task, $active, $days, game_server_id(), $code]);
    if ($saved->rowCount() !== 1) {
        throw new InputError('Giftcode này đã tồn tại trong NRO.');
    }
    audit($admin, 'gift-created', $code);
    return refresh_gifts('Đã tạo giftcode ' . $code . '.');
}

function expire_gift(array $admin): string
{
    $id = integer_input($_POST, 'id', 'ID giftcode', 0, 2147483647);
    audit($admin, 'gift-expire-request', (string)$id);
    if (sql('UPDATE rto_gift_code SET expiry_time=NOW() WHERE id=? AND server IN (-1,?)
        AND expiry_time>NOW()', [$id, game_server_id()])->rowCount() !== 1) {
        throw new InputError('Giftcode đã hết hạn hoặc không thuộc máy chủ này.');
    }
    audit($admin, 'gift-expired', (string)$id);
    return refresh_gifts('Đã đặt hết hạn giftcode.');
}

function refresh_gifts(string $message): string
{
    try {
        game_command('gift_reload');
        return $message . ' Game đã nạp danh sách mới.';
    } catch (RemoteServiceError) {
        return $message . ' Bấm Nạp lại vào game khi Máy chủ sẵn sàng.';
    }
}

function run_game_action(array $admin, string $action): void
{
    $arguments = match ($action) {
        'announce' => ['message' => text_input($_POST, 'message', 'Thông báo', 480)],
        'maintenance' => [
            'message' => text_input($_POST, 'message', 'Lý do bảo trì', 360),
            'minutes' => integer_input($_POST, 'minutes', 'Số phút', 1, 120),
        ],
        default => [],
    };
    audit($admin, 'game-command', $action);
    game_command($action, $arguments);
    audit($admin, 'game-confirmed', $action);
}
