<?php
declare(strict_types=1);
require __DIR__ . '/app/bootstrap.php';
require __DIR__ . '/app/public_pages.php';
require __DIR__ . '/app/coin_exchange.php';
require __DIR__ . '/app/portal.php';
require __DIR__ . '/app/forum.php';

$page = value($_GET, 'p') ?: 'home';
$labels = [
    'home' => '', 'news' => 'Tin tức & sự kiện', 'post' => 'Tin tức',
    'ranking' => 'Bảng xếp hạng', 'downloads' => 'Tải game',
    'login' => 'Đăng nhập', 'account' => 'Tài khoản NRO', 'coin' => 'Ví Coin HSO',
    'server' => 'Cổng máy chủ', 'bosses' => 'Tra cứu Boss', 'forum' => 'Cộng đồng',
    'rules' => 'Nội quy', 'privacy' => 'Quyền riêng tư',
];

if (in_array($page, ['login', 'account', 'coin'], true)) {
    require_protected_transport();
}
if ($page === 'login' && value($_GET, 'to') === 'forum') {
    $_SESSION['login_destination'] = 'forum';
}
if (is_post()) {
    check_csrf();
    $action = value($_POST, 'action');
    if ($page === 'forum') {
        require_protected_transport();
        $member = member();
        if (!$member) {
            $_SESSION['login_destination'] = 'forum';
            redirect_to(page_url('login'));
        }
        try {
            forum_post_action($member, $action);
        } catch (InputError $error) {
            flash($error->getMessage(), 'error');
        }
        $thread = filter_var(value($_GET, 'thread'), FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
        redirect_to(page_url('forum', $thread === false ? [] : ['thread'=>$thread]));
    }
    if ($page === 'account' && $action === 'logout') {
        unset($_SESSION['member'], $_SESSION['coin_pending']);
        session_regenerate_id(true);
        unset($_SESSION['csrf']);
        redirect_to(page_url());
    }
    if ($page === 'coin' && in_array($action, ['exchange', 'topup'], true)) {
        $member = member();
        if (!$member) {
            $_SESSION['login_destination'] = 'coin';
            redirect_to(page_url('login'));
        }
        try {
            if ($action === 'topup') {
                $id = submit_coin_topup($member);
                flash('Đã tạo phiếu nạp. Nội dung chuyển khoản là HSO ' . $id . '.');
            } else {
                $receipt = submit_coin_exchange($member);
                flash('Lệnh #' . $receipt['id'] . ' đã ghi nhận ' . number_text($receipt['diamonds'])
                    . ' kim cương. Đăng nhập lại SPARKS để nhận và cộng vào mốc nạp.');
            }
        } catch (InputError | RemoteServiceError $error) {
            flash($error->getMessage(), 'error');
        }
        redirect_to(page_url('coin'));
    }
    if ($page !== 'login' || $action !== 'login') {
        stop_page(405, 'Thao tác không hợp lệ', 'Quay lại trang chủ rồi thử lại.');
    }
    $username = trim(value($_POST, 'username'));
    try {
        if (!attempt('member-ip', request_ip(), 180)) {
            throw new InputError('Bạn đã thử nhiều lần. Vui lòng đợi rồi thử lại.');
        }
        $identity = hso_login($username, value($_POST, 'password'));
        if (!$identity) {
            throw new InputError('Tên tài khoản hoặc mật khẩu HSO chưa đúng.');
        }
        session_regenerate_id(true);
        unset($_SESSION['csrf']);
        unset($_SESSION['coin_pending']);
        $_SESSION['member'] = $identity + ['expires' => time() + 28800];
        $pendingPage = $_SESSION['login_destination'] ?? '';
        $destination = in_array($pendingPage, ['coin','forum'], true) ? $pendingPage : 'account';
        unset($_SESSION['login_destination']);
        redirect_to(page_url($destination));
    } catch (InputError | RemoteServiceError $error) {
        flash($error->getMessage(), 'error');
        redirect_to(page_url('login'));
    }
}

$member = member();
if (in_array($page, ['account', 'coin'], true) && !$member) {
    if ($page === 'coin') {
        $_SESSION['login_destination'] = 'coin';
    }
    redirect_to(page_url('login'));
}
if ($page === 'login' && $member) {
    redirect_to(page_url(value($_GET, 'to') === 'forum' ? 'forum' : 'account'));
}

$article = null;
if ($page === 'post') {
    $slug = value($_GET, 'slug');
    $article = preg_match('/\A[a-z0-9-]{3,80}\z/D', $slug)
        ? row('SELECT title, summary, content, category, updated_at FROM nro_web_posts WHERE slug=? AND published=1', [$slug])
        : null;
}
if (!array_key_exists($page, $labels) || ($page === 'post' && !$article)) {
    http_response_code(404);
    $page = 'not-found';
}

public_header($page, $article['title'] ?? ($labels[$page] ?? 'Không tìm thấy trang'));
$settings = site_settings();
if (($settings['maintenance'] ?? '0') === '1') {
    ?><div class="announcement" role="status"><div class="wrap"><strong>Bảo trì</strong>
        <span><?= e($settings['maintenance_text']) ?></span></div></div><?php
}
match ($page) {
    'home' => home_page($settings, $member),
    'server' => server_portal($member),
    'bosses' => bosses_page(),
    'forum' => forum_page($member),
    'rules' => rules_page(),
    'privacy' => privacy_page(),
    'news' => news_page(),
    'post' => article_page($article),
    'ranking' => ranking_page(),
    'downloads' => downloads_page(),
    'login' => login_page(),
    'account' => account_page($member),
    'coin' => coin_exchange_page($member),
    default => missing_page(),
};
public_footer();
