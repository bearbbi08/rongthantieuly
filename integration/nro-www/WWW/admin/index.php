<?php
declare(strict_types=1);
header('X-Sparks-Coin-Web: nro-2');
header('X-Sparks-NRO-Connections: 2');
define('NRO_ADMIN', true);
require dirname(__DIR__) . '/app/bootstrap.php';
require dirname(__DIR__) . '/app/admin_actions.php';
require dirname(__DIR__) . '/app/coin_exchange.php';
require dirname(__DIR__) . '/app/forum.php';
require dirname(__DIR__) . '/app/admin_pages.php';

require_protected_transport();
$admin = active_admin();
$tab = value($_GET, 'tab') ?: 'overview';
$tabs = admin_tabs();
if (!isset($tabs[$tab])) {
    $tab = 'overview';
}
if (is_post()) {
    check_csrf();
    $action = value($_POST, 'action');
    if (!$admin) {
        if ($action !== 'admin-login') {
            stop_page(403, 'Cần đăng nhập quản trị', 'Đăng nhập quản trị NRO trước khi thực hiện thao tác.');
        }
        try {
            admin_login();
        } catch (InputError $error) {
            flash($error->getMessage(), 'error');
        }
        redirect_to(admin_url());
    }
    if ($action === 'logout') {
        audit($admin, 'admin-logout', (string)$admin['id']);
        unset($_SESSION['admin'], $_SESSION['csrf']);
        session_regenerate_id(true);
        redirect_to(admin_url());
    }
    try {
        $message = match ($action) {
            'save-news' => save_news($admin) ?? 'Đã lưu bài viết.',
            'save-download' => save_download($admin) ?? 'Đã lưu liên kết tải.',
            'save-site' => save_site($admin) ?? 'Đã lưu cài đặt website.',
            'check-hso-connection' => test_hso_connection() ?? 'Đã kết nối API HSO. Mã game và khóa đã được HSO chấp nhận.',
            'lock-account' => set_account_lock($admin, true) ?? 'Đã khóa đăng nhập NRO từ lần vào game tiếp theo.',
            'unlock-account' => set_account_lock($admin, false) ?? 'Đã mở khóa tài khoản NRO.',
            'lock-character' => set_character_lock($admin, true) ?? 'Đã khóa nhân vật từ lần đăng nhập tiếp theo.',
            'unlock-character' => set_character_lock($admin, false) ?? 'Đã mở khóa nhân vật.',
            'queue-item' => queue_item_grant($admin) ?? 'Đã ghi nhận lệnh buff. Nhân vật nhận quà khi đăng nhập lại và túi đủ chỗ.',
            'cancel-item' => cancel_item_grant($admin) ?? 'Đã hủy lệnh buff.',
            'queue-diamond-reclaim' => queue_diamond_reclaim($admin) ?? 'Lệnh thu hồi đang chờ nhân vật đăng nhập lại.',
            'cancel-diamond-reclaim' => cancel_diamond_reclaim($admin) ?? 'Đã hủy lệnh thu hồi.',
            'moderate-forum' => moderate_forum($admin) ?? 'Đã gỡ bài khỏi diễn đàn.',
            'catalog-save' => catalog_save($admin) ?? 'Đã lưu dữ liệu. Khởi động lại game để áp dụng.',
            'catalog-option-save' => catalog_item_option($admin, false) ?? 'Đã lưu thuộc tính mặc định.',
            'catalog-option-remove' => catalog_item_option($admin, true) ?? 'Đã xóa thuộc tính mặc định.',
            'shop-save' => save_shop_offer($admin) ?? 'Đã lưu cấu hình cửa hàng.',
            'shop-reset' => reset_shop_offer($admin) ?? 'Đã bỏ cấu hình riêng.',
            'kick-character' => kick_character($admin) ?? 'Đã gửi lệnh ngắt kết nối nhân vật.',
            'create-gift' => create_gift($admin),
            'expire-gift' => expire_gift($admin),
            'save-coin-rate' => save_coin_rate($admin) ?? 'Đã lưu tỷ lệ chuyển đổi Coin HSO.',
            'gift_reload', 'announce', 'save', 'maintenance' =>
                run_game_action($admin, $action) ?? 'Máy chủ đã xác nhận thao tác.',
            'change-password' => change_admin_password($admin) ?? 'Đã đổi mật khẩu quản trị.',
            default => throw new InputError('Thao tác không hợp lệ.'),
        };
        flash($message);
    } catch (InputError | RemoteServiceError $error) {
        flash($error->getMessage(), 'error');
    }
    $query = match ($tab) {
        'characters' => ['id' => value($_GET, 'id')],
        'items' => ['player' => value($_GET, 'player')],
        'diamond-reclaims' => ['order' => value($_GET, 'order')],
        'catalog' => ['kind'=>value($_GET, 'kind'), 'id'=>value($_GET, 'id')],
        'shops' => ['id'=>value($_GET, 'id')],
        default => [],
    };
    redirect_to(admin_url($tab, $query));
}
if (!$admin) {
    admin_login_page();
    exit;
}
admin_header($admin, $tab, $tabs);
match ($tab) {
    'overview' => overview_page(),
    'accounts' => accounts_page(),
    'characters' => characters_page(),
    'items' => items_page(),
    'gifts' => gift_page(),
    'orders' => admin_orders_page(),
    'diamond-reclaims' => diamond_reclaims_page(),
    'forum' => admin_forum_page(),
    'catalog' => admin_catalog_page(),
    'shops' => admin_shops_page(),
    'trade' => admin_trade_page(),
    'coin' => admin_coin_exchange_page(),
    'ops' => ops_page(),
    'news' => admin_news_page(),
    'downloads' => admin_downloads_page(),
    'settings' => settings_page(),
    'audit' => audit_page(),
    'security' => security_page(),
};
admin_footer();
