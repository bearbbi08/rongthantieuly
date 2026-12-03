<?php
declare(strict_types=1);

function document_start(string $title, string $class = ''): void
{
    $brand = site_settings()['title'] ?? 'Rồng Thần Online';
    ?><!doctype html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="dark">
    <title><?= $title ? e($title) . ' · ' : '' ?><?= e($brand) ?></title>
    <link rel="preload" href="<?= e(site_url('assets/fonts/noto-sans-regular.woff2')) ?>" as="font" type="font/woff2" crossorigin>
    <link rel="icon" href="<?= e(site_url('assets/sparks/icon-goku-vegeta-beerus.jpg')) ?>" type="image/jpeg">
    <link rel="stylesheet" href="<?= e(site_url('assets/site.css?v=4')) ?>">
    <link rel="stylesheet" href="<?= e(site_url('assets/sparks.css?v=3')) ?>">
    <script src="<?= e(site_url('assets/site.js?v=4')) ?>" defer></script>
</head>
<body class="<?= e($class) ?>">
<a class="skip-link" href="#content">Đến nội dung</a>
<?php
}

function brand_link(string $path): void
{
    ?><a class="brand" href="<?= e($path) ?>">
        <img class="brand-icon" src="<?= e(site_url('assets/sparks/icon-goku-vegeta-beerus.jpg')) ?>" width="40" height="40" alt="">
        <span><strong><?= e(game_server_name()) ?></strong><small><?= e(site_settings()['title'] ?? 'Rồng Thần Online') ?></small></span>
    </a><?php
}

function public_header(string $page, string $title): void
{
    document_start($title);
    $nav = ['home' => 'Trang chủ', 'server' => 'Máy chủ', 'news' => 'Tin tức', 'ranking' => 'Xếp hạng',
        'forum' => 'Cộng đồng', 'downloads' => 'Tải game', 'coin' => 'Ví Coin'];
    ?>
<header class="site-header">
    <div class="site-header-inner">
        <?php brand_link(page_url()); ?>
        <button class="menu-toggle" type="button" data-menu="public-nav" aria-controls="public-nav" aria-expanded="false">Menu</button>
        <div class="menu-fold">
            <nav class="site-nav" id="public-nav" aria-label="Điều hướng chính">
                <?php foreach ($nav as $link => $label): ?>
                    <a href="<?= e(page_url($link === 'home' ? '' : $link)) ?>"
                        <?= $page === $link || ($page === 'post' && $link === 'news') ? 'aria-current="page"' : '' ?>><?= e($label) ?></a>
                <?php endforeach; ?>
            </nav>
        </div>
        <a class="button outline header-account" href="<?= e(page_url(member() ? 'account' : 'login')) ?>">
            <?= member() ? 'Tài khoản' : 'Đăng nhập' ?>
        </a>
    </div>
</header>
<main id="content">
<?php
}

function public_footer(): void
{
    $support = external_url(site_settings()['support'] ?? '');
    ?>
</main>
<footer class="site-footer">
    <div class="wrap footer-inner">
        <?php brand_link(page_url()); ?>
        <nav aria-label="Liên kết cuối trang">
            <?php if (hso_link('home')): ?><a href="<?= e(hso_link('home')) ?>">Website HSO</a><?php endif; ?>
            <?php if ($support): ?><a href="<?= e($support) ?>">Hỗ trợ</a><?php endif; ?>
            <a href="<?= e(page_url('rules')) ?>">Nội quy</a>
            <a href="<?= e(page_url('privacy')) ?>">Quyền riêng tư</a>
            <a href="<?= e(admin_url()) ?>">Quản trị</a>
        </nav>
    </div>
</footer>
</body>
</html>
<?php
}

function heading(string $title, string $description = ''): void
{
    ?><div class="page-title"><h1><?= e($title) ?></h1>
        <?php if ($description !== ''): ?><p><?= e($description) ?></p><?php endif; ?>
    </div><?php
}

function empty_panel(string $title, string $detail = ''): void
{
    ?><div class="empty"><strong><?= e($title) ?></strong>
        <?php if ($detail !== ''): ?><p><?= e($detail) ?></p><?php endif; ?>
    </div><?php
}

function post_action(string $action): void
{
    csrf_field();
    echo '<input type="hidden" name="action" value="' . e($action) . '">';
}

function rank_view(array $ranks, string $column = 'Sức mạnh'): void
{
    if (!$ranks) {
        empty_panel('Chưa có thứ hạng', 'Nhân vật sẽ xuất hiện sau khi người chơi liên kết và vào NRO.');
        return;
    }
    ?>
<div class="table-wrap">
    <table class="rank-table">
        <thead><tr><th>Hạng</th><th>Nhân vật</th><th>Hành tinh</th><th class="num"><?= e($column) ?></th></tr></thead>
        <tbody>
        <?php foreach ($ranks as $index => $rank): ?>
            <tr>
                <td><span class="rank-number <?= $index === 0 ? 'first' : '' ?>"><?= $index + 1 ?></span></td>
                <td><strong><?= e($rank['name']) ?></strong></td>
                <td><span class="planet-row"><?php $avatar = ['earth', 'namek', 'saiyan'][(int)$rank['gender']] ?? null; ?>
                    <?php if ($avatar): ?><img src="<?= e(site_url('assets/sparks/' . $avatar . '.webp')) ?>" width="28" height="28" alt="" loading="lazy"><?php endif; ?>
                    <?= e(planet($rank['gender'])) ?></span></td>
                <td class="num"><?= e(number_text($rank['power'])) ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php
}

function orders_view(array $orders, bool $admin = false): void
{
    if (!$orders) {
        empty_panel('Chưa có giao dịch NRO');
        return;
    }
    ?>
<div class="table-wrap">
    <table>
        <thead><tr><th>Mã</th><?php if ($admin): ?><th>Tài khoản NRO</th><?php endif; ?>
            <th>Thời gian</th><th>Kênh</th><th class="num">Kim cương</th><th class="num">Xu</th><th>Trạng thái</th>
            <?php if ($admin): ?><th>Thao tác</th><?php endif; ?></tr></thead>
        <tbody>
        <?php foreach ($orders as $order): ?>
            <tr>
                <td>#<?= e($order['id']) ?></td>
                <?php if ($admin): ?><td>#<?= e($order['user_id']) ?></td><?php endif; ?>
                <td><?= e(date_text($order['create_time'])) ?></td>
                <td><?= e(order_type($order['type'])) ?></td>
                <td class="num"><?= e(number_text($order['diamond'])) ?></td>
                <td class="num"><?= e(number_text($order['coin'])) ?></td>
                <td><span class="status <?= successful_order($order) ? 'good' : 'warn' ?>">
                    <?= successful_order($order) ? 'Đã nhận' : 'Chờ nhận' ?></span></td>
                <?php if ($admin): ?><td><?php if (diamond_reclaimable_order($order)): ?>
                    <a class="button outline small" href="<?= e(admin_url('diamond-reclaims', ['order'=>$order['id']])) ?>">Thu hồi</a>
                <?php endif; ?></td><?php endif; ?>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php
}
