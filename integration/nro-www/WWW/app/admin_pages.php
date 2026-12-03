<?php
declare(strict_types=1);

require __DIR__ . '/admin_content.php';
require __DIR__ . '/admin_game.php';
require __DIR__ . '/admin_characters.php';
require __DIR__ . '/admin_items.php';
require __DIR__ . '/admin_diamond_reclaims.php';
require __DIR__ . '/admin_catalog.php';
require __DIR__ . '/admin_shops.php';

function admin_tabs(): array
{
    return [
        'overview' => 'Tổng quan', 'ops' => 'Máy chủ', 'accounts' => 'Tài khoản HSO',
        'characters' => 'Nhân vật', 'items' => 'Buff vật phẩm', 'gifts' => 'Giftcode',
        'orders' => 'Giao dịch', 'diamond-reclaims' => 'Thu hồi kim cương',
        'coin' => 'Chuyển đổi Coin', 'news' => 'Tin tức & sự kiện',
        'catalog' => 'Dữ liệu game', 'shops' => 'Cửa hàng NPC', 'trade' => 'Trao đổi nhân vật', 'forum' => 'Diễn đàn',
        'downloads' => 'Bản tải game', 'settings' => 'Cài đặt website',
        'audit' => 'Nhật ký thao tác', 'security' => 'Mật khẩu quản trị',
    ];
}

function admin_login_page(): void
{
    document_start('Đăng nhập quản trị', 'admin-login');
    ?>
<main id="content" class="wrap login-wrap subpage">
    <section class="login-panel">
        <?php brand_link(page_url()); ?>
        <?php heading('Quản trị NRO', 'Dùng tài khoản quản trị đã tạo khi cài website.'); ?>
        <?php flash_view(); ?>
        <form action="<?= e(admin_url()) ?>" method="post" class="form-stack">
            <?php post_action('admin-login'); ?>
            <label>Tên quản trị <input name="username" maxlength="64" autocomplete="username" required></label>
            <label>Mật khẩu <input name="password" type="password" maxlength="72" autocomplete="current-password" required></label>
            <button class="button gold" type="submit">Đăng nhập quản trị</button>
        </form>
        <a class="back-link" href="<?= e(page_url()) ?>">← Về website</a>
    </section>
</main>
</body></html>
<?php
}

function admin_header(array $admin, string $tab, array $tabs): void
{
    document_start($tabs[$tab], 'admin-body');
    $groups = [
        'Vận hành' => ['overview', 'ops'],
        'Người chơi' => ['characters', 'items', 'gifts', 'accounts', 'coin', 'orders', 'diamond-reclaims', 'trade'],
        'Thế giới' => ['catalog', 'shops'],
        'Nội dung' => ['news', 'downloads', 'forum', 'settings'],
        'Quản trị' => ['audit', 'security'],
    ];
    ?>
<div class="admin-shell">
    <aside class="sidebar">
        <?php brand_link(admin_url()); ?>
        <button class="menu-toggle" type="button" data-menu="admin-nav" aria-controls="admin-nav" aria-expanded="false">Mục quản trị</button>
        <div class="menu-fold">
            <nav id="admin-nav" aria-label="Mục quản trị">
                <?php foreach ($groups as $group => $links): ?>
                    <div class="nav-group"><span><?= e($group) ?></span>
                    <?php foreach ($links as $link): ?>
                        <a href="<?= e(admin_url($link)) ?>" <?= $tab === $link ? 'aria-current="page"' : '' ?>>
                            <?= e($tabs[$link]) ?></a>
                    <?php endforeach; ?>
                    </div>
                <?php endforeach; ?>
            </nav>
        </div>
    </aside>
    <div class="admin-main">
        <header class="admin-bar">
            <span>Quản trị <?= e(game_server_name()) ?> <span class="slash" aria-hidden="true">/</span> <?= e($tabs[$tab]) ?></span>
            <div class="actions">
                <a href="<?= e(page_url()) ?>">Mở website ↗</a>
                <form method="post" action="<?= e(admin_url($tab)) ?>"><?php post_action('logout'); ?>
                    <button class="button ghost small" type="submit" title="Đăng xuất <?= e($admin['username']) ?>">Đăng xuất</button>
                </form>
            </div>
        </header>
        <main id="content" class="admin-content">
            <?php flash_view(); ?>
<?php
}

function admin_footer(): void
{
    ?></main></div></div></body></html><?php
}

function overview_page(): void
{
    $server = game_server_id();
    $counts = row('SELECT
        (SELECT COUNT(*) FROM rto_hso_account h JOIN rto_user u ON u.id=h.rto_user_id WHERE u.server=?) AS accounts,
        (SELECT COUNT(*) FROM rto_player WHERE server=?) AS players,
        (SELECT COUNT(*) FROM rto_gift_code WHERE server IN (-1,?) AND expiry_time>NOW()) AS gifts,
        (SELECT COUNT(*) FROM rto_order WHERE server=? AND status=0) AS waiting',
        [$server, $server, $server, $server]);
    $counts['grants'] = item_grants_ready() ? row("SELECT COUNT(*) AS count FROM nro_web_item_grant
        WHERE server_id=? AND status IN ('pending','bag_full')", [$server])['count'] : null;
    $state = null;
    if (bridge_available()) {
        try {
            $state = game_command('status');
        } catch (RemoteServiceError) {
            $state = null;
        }
    }
    $counts['online'] = $state['players'] ?? null;
    $serverState = match (true) {
        (bool)($state['maintenance'] ?? false) => 'Đang bảo trì',
        (bool)($state['running'] ?? false) => 'Đang chạy',
        $state !== null => 'Đang khởi động',
        default => 'Chưa nhận trạng thái',
    };
    ?>
<?php heading('Tổng quan vận hành', game_server_name() . ' · ' . $serverState); ?>
<div class="metrics dashboard-metrics overview-metrics">
    <?php foreach (['online' => 'Nhân vật online', 'players' => 'Tổng nhân vật', 'grants' => 'Lệnh buff đang chờ',
        'gifts' => 'Giftcode còn hạn', 'accounts' => 'Tài khoản HSO đã liên kết', 'waiting' => 'Giao dịch chờ nhận'] as $key => $label): ?>
        <div><span><?= e($label) ?></span><strong><?= $counts[$key] === null ? '—' : e(number_text($counts[$key])) ?></strong></div>
    <?php endforeach; ?>
</div>
<section class="panel">
    <div class="section-title"><h2>Thao tác nhanh</h2></div>
    <div class="actions">
        <a class="button gold" href="<?= e(admin_url('items')) ?>">Buff vật phẩm</a>
        <a class="button outline" href="<?= e(admin_url('gifts') . '#tao-giftcode') ?>">Tạo giftcode</a>
        <a class="button outline" href="<?= e(admin_url('characters')) ?>">Tìm nhân vật</a>
        <a class="button outline" href="<?= e(admin_url('ops')) ?>">Trạng thái máy chủ</a>
        <a class="button outline" href="<?= e(admin_url('coin')) ?>">Chuyển đổi Coin</a>
        <a class="button outline" href="<?= e(admin_url('catalog')) ?>">Dữ liệu game</a>
    </div>
</section>
<div class="admin-grid">
    <section class="panel">
        <div class="section-title"><h2>Nhân vật mới</h2><a href="<?= e(admin_url('characters')) ?>">Tra cứu →</a></div>
        <?php
        $players = rows('SELECT id, name, gender, create_time FROM rto_player
            WHERE server=? ORDER BY id DESC LIMIT 6', [$server]);
        if (!$players) {
            empty_panel('Chưa có nhân vật');
        } else {
            ?><ul class="entry-list"><?php foreach ($players as $player): ?>
                <li><span><strong><a href="<?= e(admin_url('characters', ['id' => $player['id']])) ?>"><?= e($player['name']) ?></a></strong>
                    <small><?= e(planet($player['gender'])) ?></small></span>
                    <time><?= e(date_text($player['create_time'])) ?></time></li>
            <?php endforeach; ?></ul><?php
        }
        ?>
    </section>
    <section class="panel">
        <div class="section-title"><h2>Nhật ký gần đây</h2><a href="<?= e(admin_url('audit')) ?>">Xem nhật ký →</a></div>
        <?php audit_view(6); ?>
    </section>
</div>
<?php
}

function audit_view(int $limit): void
{
    $limit = max(1, min(150, $limit));
    $entries = rows("SELECT admin_name, action_code, target, created_at FROM nro_web_audit ORDER BY id DESC LIMIT $limit");
    if (!$entries) {
        empty_panel('Chưa có thao tác được ghi');
        return;
    }
    $labels = [
        'admin-login' => 'Đăng nhập', 'admin-logout' => 'Đăng xuất', 'admin-password' => 'Đổi mật khẩu',
        'post-save' => 'Lưu bài viết', 'download-save' => 'Lưu bản tải', 'settings-save' => 'Lưu website',
        'account-lock' => 'Khóa tài khoản NRO', 'account-unlock' => 'Mở khóa tài khoản NRO',
        'character-lock' => 'Khóa nhân vật', 'character-unlock' => 'Mở khóa nhân vật',
        'item-grant-queued' => 'Xếp lệnh buff', 'item-grant-cancelled' => 'Hủy lệnh buff',
        'coin-rate-save' => 'Lưu tỷ lệ chuyển đổi Coin',
        'diamond-reclaim-queued' => 'Xếp lệnh thu hồi kim cương', 'diamond-reclaim-cancelled' => 'Hủy lệnh thu hồi kim cương',
        'catalog-save' => 'Sửa mẫu game', 'catalog-option-save' => 'Lưu thuộc tính', 'catalog-option-remove' => 'Xóa thuộc tính',
        'shop-save' => 'Lưu giá cửa hàng', 'shop-reset' => 'Bỏ cấu hình cửa hàng', 'forum-remove' => 'Gỡ bài diễn đàn',
        'gift-create-request' => 'Yêu cầu tạo giftcode', 'gift-created' => 'Tạo giftcode',
        'gift-expire-request' => 'Yêu cầu hết hạn giftcode', 'gift-expired' => 'Đặt hết hạn giftcode',
        'game-command' => 'Gửi lệnh game', 'game-confirmed' => 'Game xác nhận lệnh',
    ];
    ?>
<div class="table-wrap">
    <table><thead><tr><th>Thời gian</th><th>Quản trị</th><th>Thao tác</th><th>Đối tượng</th></tr></thead>
    <tbody><?php foreach ($entries as $entry): ?>
        <tr><td><?= e(date_text($entry['created_at'])) ?></td><td><?= e($entry['admin_name']) ?></td>
            <td><?= e($labels[$entry['action_code']] ?? $entry['action_code']) ?></td><td><?= e($entry['target']) ?></td></tr>
    <?php endforeach; ?></tbody></table>
</div>
<?php
}

function audit_page(): void
{
    heading('Nhật ký thao tác', 'Các thay đổi và lệnh đã gửi gần đây trong khu quản trị.');
    ?><section class="panel"><?php audit_view(150); ?></section><?php
}

function security_page(): void
{
    heading('Mật khẩu quản trị');
    ?>
<section class="panel narrow-panel">
    <form method="post" action="<?= e(admin_url('security')) ?>" class="form-stack">
        <?php post_action('change-password'); ?>
        <label>Mật khẩu hiện tại <input type="password" name="current" autocomplete="current-password" maxlength="72" required></label>
        <label>Mật khẩu mới <input type="password" name="password" autocomplete="new-password" minlength="12" maxlength="72" required></label>
        <label>Nhập lại mật khẩu mới <input type="password" name="confirmation" autocomplete="new-password" minlength="12" maxlength="72" required></label>
        <div class="actions"><button type="submit" class="button gold">Đổi mật khẩu</button></div>
    </form>
</section>
<?php
}
