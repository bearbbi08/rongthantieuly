<?php
declare(strict_types=1);

const HSO_COIN_LIMIT = 2000000000000000;
const NRO_DIAMOND_LIMIT = 2147483647;
const NRO_COIN_RATE_VERSION_LIMIT = 4294967295;

function coin_exchange_ready(): bool
{
    if (PHP_INT_SIZE < 8) {
        return false;
    }
    try {
        sql('SELECT server_id FROM nro_web_coin_rate LIMIT 0');
        sql('SELECT id FROM nro_web_coin_exchange LIMIT 0');
        return true;
    } catch (PDOException $error) {
        if (in_array((int)($error->errorInfo[1] ?? 0), [1142, 1146], true)) {
            return false;
        }
        throw $error;
    }
}

function hso_wallet_request(array $member, string $action, array $fields = []): array
{
    $config = config()['hso'];
    $url = hso_link('wallet_endpoint');
    if ($url === '' && hso_available()) {
        $url = substr($config['endpoint'], 0, -strlen('game-auth.php')) . 'game-wallet.php';
    }
    $parts = parse_url($url);
    $key = $config['wallet_key'] ?? '';
    $local = in_array($parts['host'] ?? '', ['127.0.0.1', 'localhost', '[::1]'], true);
    if (!hso_available() || !$url || (!$local && strtolower($parts['scheme'] ?? '') !== 'https')
        || !str_ends_with($parts['path'] ?? '', '/api/game-wallet.php') || isset($parts['query']) || isset($parts['fragment'])
        || !is_string($key) || !preg_match('/\A[a-f0-9]{64}\z/D', $key)) {
        throw new InputError('Chuyển đổi Coin đang chờ admin cấu hình khóa ví HSO.');
    }
    if (!hash_equals((string)($member['wallet_code'] ?? ''), (string)$config['code'])
        || empty($member['wallet_proof'])) {
        throw new InputError('Hãy đăng xuất và đăng nhập lại bằng tài khoản HSO để xác minh ví Coin.');
    }
    [$status, $reply] = json_request($url, [
        'action' => $action, 'account_id' => $member['id'], 'username' => $member['username'],
        'login_code' => $config['code'], 'proof' => $member['wallet_proof'], 'server_id' => game_server_id(),
    ] + $fields, ['X-HSONTC-Key: ' . $key]);
    if ($status === 200 && ($reply['ok'] ?? false) === true && is_array($reply['data'] ?? null)) {
        return $reply['data'];
    }
    if ($status === 401 && ($reply['error'] ?? '') === 'invalid_key') {
        throw new InputError('Khóa ví cần khớp mã nro-coin trong Admin HSO.');
    }
    if (in_array($status, [400,401,403,409], true) && is_string($reply['message'] ?? null)) {
        throw new InputError(substr($reply['message'], 0, 500));
    }
    if ($status === 403 && ($reply['error'] ?? '') === 'https_required') {
        throw new InputError('URL ví HSO cần dùng HTTPS hoặc kết nối localhost.');
    }
    if ($status === 429 || ($status === 503 && is_string($reply['message'] ?? null))) {
        throw new RemoteServiceError(substr($reply['message'] ?? 'Hãy đợi rồi kiểm tra lại giao dịch.', 0, 500));
    }
    throw new RemoteServiceError('Chưa nhận được xác nhận từ ví HSO. Hãy kiểm tra lịch sử trước khi tạo yêu cầu khác.');
}

function submit_coin_exchange(array $member): array
{
    if (!coin_exchange_ready()) {
        throw new InputError('Trang chuyển đổi đang chờ admin cập nhật cơ sở dữ liệu.');
    }
    $key = value($_POST, 'request_key');
    if (!preg_match('/\A[a-f0-9]{32}\z/D', $key)) {
        throw new InputError('Hãy tải lại biểu mẫu chuyển đổi.');
    }
    $fields = ['request_key' => $key,
        'packs' => integer_input($_POST, 'packs', 'Số lượt đổi', 1, NRO_DIAMOND_LIMIT),
        'version' => integer_input($_POST, 'version', 'Phiên bản tỷ lệ', 1, NRO_COIN_RATE_VERSION_LIMIT)];
    $previous = $_SESSION['coin_pending'] ?? null;
    if ($previous && $previous !== $fields) {
        throw new InputError('Kiểm tra lệnh trước đó trước khi tạo lệnh mới.');
    }
    $_SESSION['coin_pending'] = $fields;
    try {
        $receipt = hso_wallet_request($member, 'exchange', $fields);
        if (!is_numeric($receipt['id'] ?? null) || !is_numeric($receipt['diamonds'] ?? null)) {
            throw new RemoteServiceError('Định dạng xác nhận từ HSO chưa hợp lệ. Hãy kiểm tra lịch sử và thử lại cùng mã.');
        }
    } catch (InputError $error) {
        unset($_SESSION['coin_pending']);
        throw $error;
    }
    unset($_SESSION['coin_pending']);
    return $receipt;
}

function submit_coin_topup(array $member): string
{
    $key = value($_POST, 'request_key');
    if (!preg_match('/\A[a-f0-9]{32}\z/D', $key)) {
        throw new InputError('Hãy tải lại biểu mẫu nạp Coin.');
    }
    $amount = integer_input($_POST, 'vnd', 'Số tiền nạp (VND)', 1, HSO_COIN_LIMIT);
    $receipt = hso_wallet_request($member, 'topup', ['request_key' => $key, 'vnd' => $amount]);
    $id = $receipt['id'] ?? '';
    if (!is_string($id) || !preg_match('/\A[1-9][0-9]{0,19}\z/D', $id)) {
        throw new RemoteServiceError('Chưa xác nhận được phiếu nạp. Kiểm tra lịch sử nạp Coin.');
    }
    return $id;
}

function coin_exchange_page(array $member): void
{
    $ready = coin_exchange_ready();
    $quote = null;
    $pending = $_SESSION['coin_pending'] ?? null;
    $message = '';
    $history = [];
    if ($ready) {
        if ($pending && row('SELECT id FROM nro_web_coin_exchange WHERE request_key=? AND hso_account_id=? AND account_user=? AND server_id=?',
            [$pending['request_key'], $member['id'], $member['username'], game_server_id()])) {
            unset($_SESSION['coin_pending']);
            $pending = null;
        }
        $history = rows('SELECT id,player_name,hso_account_id,account_user,coins_spent,diamonds,created_at,delivered_at
            FROM nro_web_coin_exchange WHERE server_id=? AND hso_account_id=? AND account_user=? ORDER BY id DESC LIMIT 40',
            [game_server_id(), $member['id'], $member['username']]);
        try {
            $quote = hso_wallet_request($member, 'quote');
        } catch (InputError | RemoteServiceError $error) {
            $message = $error->getMessage();
        }
    }
    $topup = hso_link('coin_topup') ?: (hso_link('home') ? external_url(rtrim(hso_link('home'), '/') . '/napatm.php') : '');
    $topupInfo = null;
    $topupMessage = '';
    try {
        $topupInfo = hso_wallet_request($member, 'topups');
    } catch (InputError | RemoteServiceError $error) {
        $topupMessage = $error->getMessage();
    }
    ?>
<div class="wrap subpage">
    <?php heading('Ví Coin HSO', 'Nạp Coin và đổi kim cương ' . game_server_name() . ' cho ' . $member['username'] . '.'); ?>
    <?php flash_view(); ?>
    <section class="panel">
        <?php if (!$ready): ?>
            <?php empty_panel('Chuyển đổi đang chờ cấu hình', 'Admin cần cập nhật bảng tỷ lệ và lịch sử chuyển đổi.'); ?>
        <?php else: ?>
            <div class="section-title"><h2>Đổi Coin lấy kim cương</h2>
                <a href="#nap-coin">Nạp Coin HSO ↓</a>
            </div>
            <?php if ($quote): ?>
                <p>Số dư <strong><?= e(number_text($quote['balance'])) ?> Coin</strong></p>
                <?php if ($quote['player']): ?><p>Nhân vật nhận <strong><?= e($quote['player']) ?></strong></p><?php endif; ?>
                <?php if ($quote['version'] > 0): ?>
                    <p>Mỗi lượt <strong><?= e(number_text($quote['coins_per_pack'])) ?> Coin</strong> đổi
                        <strong><?= e(number_text($quote['diamonds_per_pack'])) ?> kim cương</strong>.</p>
                <?php endif; ?>
            <?php elseif ($message): ?><p class="muted"><?= e($message) ?></p><?php endif; ?>
            <?php if ($pending): ?>
                <p>Đang đối chiếu lệnh <?= e($pending['packs']) ?> lượt. Gửi lại cùng mã để nhận trạng thái giao dịch.</p>
                <form method="post" action="<?= e(page_url('coin')) ?>" class="form-stack">
                    <?php post_action('exchange'); ?>
                    <?php foreach ($pending as $field => $value): ?><input type="hidden" name="<?= e($field) ?>" value="<?= e($value) ?>"><?php endforeach; ?>
                    <div class="actions"><button class="button gold" type="submit">Kiểm tra và gửi lại cùng mã</button></div>
                </form>
            <?php elseif ($quote && $quote['max_packs'] > 0): ?>
                <form method="post" action="<?= e(page_url('coin')) ?>" class="form-stack narrow-panel"
                      data-confirm="Trừ Coin HSO để đổi kim cương theo tỷ lệ đang hiển thị?"
                      data-coin-per-pack="<?= e($quote['coins_per_pack']) ?>" data-diamond-per-pack="<?= e($quote['diamonds_per_pack']) ?>">
                    <?php post_action('exchange'); ?>
                    <input type="hidden" name="request_key" value="<?= e(bin2hex(random_bytes(16))) ?>">
                    <input type="hidden" name="version" value="<?= e($quote['version']) ?>">
                    <label>Số lượt đổi <input type="number" name="packs" min="1" max="<?= e($quote['max_packs']) ?>" value="1" step="1" required></label>
                    <output data-coin-total aria-live="polite"></output>
                    <div class="actions"><button class="button gold" type="submit">Xác nhận đổi Coin</button></div>
                    <small>Khi bạn đăng nhập lại SPARKS, kim cương được cộng vào số dư và ghi vào mốc nạp trong game.</small>
                </form>
            <?php elseif ($quote && $quote['reason']): ?><p class="muted"><?= e($quote['reason']) ?></p><?php endif; ?>
        <?php endif; ?>
    </section>
    <section class="panel">
        <div class="section-title"><h2>Lịch sử chuyển đổi</h2></div>
        <?php coin_history_table($history); ?>
    </section>
    <?php coin_topup_panel($topupInfo, $topupMessage, $topup); ?>
</div>
<script src="<?= e(site_url('assets/coin-preview.js')) ?>" defer></script>
<?php
}

function coin_topup_panel(?array $info, string $message, string $hsoLink): void
{
    $bank = $info['bank'] ?? null;
    $history = $info['history'] ?? [];
    $statuses = ['pending' => 'Chờ đối soát', 'approved' => 'Đã cộng Coin', 'rejected' => 'Từ chối'];
    ?>
<section class="panel" id="nap-coin">
    <div class="section-title"><h2>Nạp Coin HSO</h2>
        <?php if ($hsoLink): ?><a href="<?= e($hsoLink) ?>">Mở ví trên HSO →</a><?php endif; ?>
    </div>
    <?php if ($info === null): ?>
        <p><?= e($message) ?></p>
    <?php elseif ($bank): ?>
        <p><?= e($bank['name']) ?> · <strong><?= e($bank['account']) ?></strong> · <?= e($bank['owner']) ?></p>
        <?php if (!empty($info['can_create'])): ?>
            <p>Tạo phiếu trước khi chuyển khoản. HSO sẽ cộng Coin sau khi admin đối chiếu sao kê.</p>
            <form method="post" action="<?= e(page_url('coin')) ?>" class="form-stack narrow-panel">
                <?php post_action('topup'); ?>
                <input type="hidden" name="request_key" value="<?= e(bin2hex(random_bytes(16))) ?>">
                <label>Số tiền chuyển (VND) <input type="number" name="vnd" min="1" max="<?= HSO_COIN_LIMIT ?>" step="1" required></label>
                <div class="actions"><button class="button gold" type="submit">Tạo phiếu nạp Coin</button></div>
            </form>
        <?php else: ?><p>Phiếu nạp đang chờ admin HSO thiết lập.</p><?php endif; ?>
    <?php else: ?><p>Admin HSO chưa thiết lập tài khoản nhận chuyển khoản.</p><?php endif; ?>
    <?php if ($history): ?>
        <div class="table-wrap"><table>
            <thead><tr><th>Nội dung chuyển khoản</th><th>Số tiền</th><th>Coin đã cộng</th><th>Trạng thái</th></tr></thead>
            <tbody><?php foreach ($history as $item): ?>
                <tr><td><strong>HSO <?= e($item['id']) ?></strong><br><small><?= e(date_text($item['created_at'])) ?></small></td>
                    <td><?= e(number_text($item['vnd_amount'])) ?> VND</td>
                    <td><?= $item['coins'] === null ? '—' : e(number_text($item['coins'])) ?></td>
                    <td><?= e($statuses[$item['status']] ?? 'Chờ đối soát') ?></td></tr>
            <?php endforeach; ?></tbody>
        </table></div>
    <?php endif; ?>
</section>
<?php
}

function save_coin_rate(array $admin): void
{
    if (!coin_exchange_ready()) {
        throw new InputError('Nhập Database/01-NRO-WWW.sql và cấp quyền cho tài khoản SQL của NRO.');
    }
    $coin = integer_input($_POST, 'coins', 'Coin mỗi lượt', 1, HSO_COIN_LIMIT);
    $diamond = integer_input($_POST, 'diamonds', 'Kim cương mỗi lượt', 1, NRO_DIAMOND_LIMIT);
    $enabled = value($_POST, 'enabled') === '1' ? 1 : 0;
    transaction(function () use ($admin, $coin, $diamond, $enabled): void {
        sql('INSERT INTO nro_web_coin_rate (server_id,coin_per_pack,diamond_per_pack,enabled) VALUES (?,?,?,?)
            ON DUPLICATE KEY UPDATE coin_per_pack=VALUES(coin_per_pack),diamond_per_pack=VALUES(diamond_per_pack),
            enabled=VALUES(enabled),version=version+1', [game_server_id(),$coin,$diamond,$enabled]);
        audit($admin, 'coin-rate-save', $coin . ' Coin → ' . $diamond . ' KC · ' . ($enabled ? 'Bật' : 'Tạm dừng'));
    });
}

function admin_coin_exchange_page(): void
{
    heading('Chuyển đổi Coin', 'Đặt tỷ lệ Coin HSO sang kim cương cho ' . game_server_name() . '.');
    if (PHP_INT_SIZE < 8) {
        empty_panel('Cần PHP 64-bit', 'Chuyển đổi Coin dùng PHP 64-bit để xử lý số dư lớn.');
        return;
    }
    if (!coin_exchange_ready()) {
        empty_panel('Cần nâng cấp SQL', 'Nhập Database/01-NRO-WWW.sql vào rto và cấp các quyền trong 02-USER-WEB.example.sql cho tài khoản SQL của PHP NRO.');
        return;
    }
    $rate = row('SELECT coin_per_pack,diamond_per_pack,enabled,updated_at FROM nro_web_coin_rate WHERE server_id=?', [game_server_id()]);
    $history = rows('SELECT id,hso_account_id,account_user,player_name,coins_spent,diamonds,created_at,delivered_at
        FROM nro_web_coin_exchange WHERE server_id=? ORDER BY id DESC LIMIT 60', [game_server_id()]);
    ?>
<section class="panel">
    <div class="section-title"><h2>Tỷ lệ mỗi lượt</h2>
        <span class="status <?= !empty($rate['enabled']) ? 'good' : 'warn' ?>"><?= !empty($rate['enabled']) ? 'Đang bật' : 'Tạm dừng' ?></span>
    </div>
    <p>Cả hai website dùng tỷ lệ này. Khi nhân vật đăng nhập lại SPARKS, game giao kim cương và ghi nhận lượt nạp.</p>
    <?php if ($adjustCoin = hso_site_page('admin/coins.php')): ?>
        <div class="actions page-actions">
            <a class="button outline small" href="<?= e($adjustCoin) ?>">Nạp và chỉnh Coin tại HSO ↗</a>
            <a class="button outline small" href="<?= e(hso_site_page('admin/coin-topups.php')) ?>">Đối soát phiếu nạp tại HSO ↗</a>
        </div>
    <?php endif; ?>
    <form method="post" action="<?= e(admin_url('coin')) ?>" class="form-stack" data-confirm="Lưu tỷ lệ chuyển đổi Coin HSO?">
        <?php post_action('save-coin-rate'); ?>
        <div class="form-grid">
            <label>Coin HSO bị trừ <input name="coins" type="number" min="1" max="<?= HSO_COIN_LIMIT ?>" value="<?= e($rate['coin_per_pack'] ?? 1000) ?>" required></label>
            <label>Kim cương NRO nhận <input name="diamonds" type="number" min="1" max="<?= NRO_DIAMOND_LIMIT ?>" value="<?= e($rate['diamond_per_pack'] ?? 1) ?>" required></label>
        </div>
        <label class="check"><input type="checkbox" name="enabled" value="1" <?= !empty($rate['enabled']) ? 'checked' : '' ?>> Cho phép người chơi chuyển đổi</label>
        <div class="actions"><button class="button gold" type="submit">Lưu tỷ lệ</button>
            <?php if ($rate): ?><small>Cập nhật <?= e(date_text($rate['updated_at'])) ?></small><?php endif; ?>
        </div>
    </form>
</section>
<section class="panel">
    <div class="section-title"><h2>Giao dịch đổi Coin gần đây</h2></div>
    <?php coin_history_table($history, true); ?>
</section>
<?php
}

function coin_history_table(array $history, bool $admin = false): void
{
    if (!$history) {
        empty_panel('Chưa có lịch sử chuyển đổi');
        return;
    }
    ?>
<div class="table-wrap"><table>
    <thead><tr><th>Lệnh</th><?php if ($admin): ?><th>Tài khoản HSO</th><?php endif; ?><th>Nhân vật</th>
        <th>Coin đã trừ</th><th>Kim cương</th><th>Trạng thái</th></tr></thead>
    <tbody><?php foreach ($history as $item): ?>
        <tr><td>#<?= e($item['id']) ?><small><?= e(date_text($item['created_at'])) ?></small></td>
            <?php if ($admin): ?><td><?= e($item['account_user']) ?><small>HSO #<?= e($item['hso_account_id']) ?></small></td><?php endif; ?>
            <td><?= e($item['player_name']) ?></td><td><?= e(number_text($item['coins_spent'])) ?></td>
            <td><?= e(number_text($item['diamonds'])) ?></td>
            <td><span class="status <?= $item['delivered_at'] ? 'good' : 'warn' ?>"><?= $item['delivered_at'] ? 'Đã giao' : 'Chờ giao' ?></span>
                <?php if ($item['delivered_at']): ?><small><?= e(date_text($item['delivered_at'])) ?></small><?php endif; ?></td></tr>
    <?php endforeach; ?></tbody>
</table></div>
<?php
}
