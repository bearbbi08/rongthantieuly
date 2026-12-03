<?php
declare(strict_types=1);

function public_posts(int $limit): array
{
    $limit = max(1, min(60, $limit));
    return rows("SELECT slug, title, category, summary, updated_at FROM nro_web_posts
        WHERE published=1 ORDER BY updated_at DESC, id DESC LIMIT $limit");
}

function public_news_list(array $stories): void
{
    if (!$stories) {
        empty_panel('Chưa có tin đã đăng');
        return;
    }
    ?><div class="story-list">
    <?php foreach ($stories as $story): ?>
        <article class="story">
            <div class="story-meta">
                <span><?= e(categories()[$story['category']] ?? 'Tin tức') ?></span>
                <time><?= e(date_text($story['updated_at'])) ?></time>
            </div>
            <h3><a href="<?= e(page_url('post', ['slug' => $story['slug']])) ?>"><?= e($story['title']) ?></a></h3>
            <p><?= e($story['summary']) ?></p>
        </article>
    <?php endforeach; ?>
    </div><?php
}

function home_page(array $settings, ?array $member): void
{
    ?>
<section class="hero sparks-hero">
    <img class="hero-art" src="<?= e(site_url('assets/sparks/hero.webp')) ?>" width="800" height="457" alt="" fetchpriority="high">
    <div class="hero-gridlines" aria-hidden="true"></div>
    <div class="hero-inner wrap">
        <div class="hero-copy">
            <p class="hero-kicker"><i aria-hidden="true"></i> <?= e($settings['title'] ?? 'Rồng Thần Online') ?> · <?= e(game_server_name()) ?></p>
            <h1>Đánh thức<br><span>sức mạnh</span></h1>
            <p><?= e($settings['intro']) ?></p>
            <div class="actions">
                <a class="button gold" href="<?= e(page_url('server')) ?>">Vào máy chủ <span aria-hidden="true">→</span></a>
                <a class="button outline" href="<?= e(page_url('downloads')) ?>">Tải game <span aria-hidden="true">↓</span></a>
            </div>
            <?php if (!$member && hso_link('registration')): ?>
                <a class="hero-register" href="<?= e(hso_link('registration')) ?>">Đăng ký tài khoản HSO <span aria-hidden="true">→</span></a>
            <?php endif; ?>
        </div>
    </div>
</section>
<section class="wrap home-server" aria-labelledby="home-server-heading">
    <div class="section-title"><h2 id="home-server-heading">Máy chủ <?= e(game_server_name()) ?></h2>
        <a href="<?= e(page_url('server')) ?>">Mở cổng máy chủ →</a></div>
    <div class="home-server-grid">
        <a href="<?= e(page_url('server')) ?>" class="server-feature">
            <img src="<?= e(site_url('assets/sparks/server.webp')) ?>" width="1920" height="1080" alt="" loading="lazy">
            <span><strong><?= e(game_server_name()) ?></strong><small>Vào máy chủ →</small></span>
        </a>
        <div class="server-shortcuts">
            <a href="<?= e(page_url($member ? 'account' : 'login')) ?>"><img src="<?= e(site_url('assets/sparks/112.png')) ?>" alt="" width="34" height="34"><span><?= $member ? 'Nhân vật của bạn' : 'Đăng nhập HSO' ?></span><span aria-hidden="true">→</span></a>
            <a href="<?= e(page_url('bosses')) ?>"><img src="<?= e(site_url('assets/sparks/2754.png')) ?>" alt="" width="34" height="34"><span>Boss đang hoạt động</span><span aria-hidden="true">→</span></a>
            <a href="<?= e(page_url('forum')) ?>"><img src="<?= e(site_url('assets/sparks/118.png')) ?>" alt="" width="34" height="34"><span>Diễn đàn cộng đồng</span><span aria-hidden="true">→</span></a>
        </div>
    </div>
</section>
<div class="wrap home-grid">
    <section aria-labelledby="home-news">
        <div class="section-title"><h2 id="home-news">Tin tức & sự kiện</h2>
            <a href="<?= e(page_url('news')) ?>">Xem tất cả <span aria-hidden="true">→</span></a></div>
        <?php public_news_list(public_posts(3)); ?>
    </section>
    <section aria-labelledby="home-ranking">
        <div class="section-title"><h2 id="home-ranking">Bảng sức mạnh</h2>
            <a href="<?= e(page_url('ranking')) ?>">Xem hạng <span aria-hidden="true">→</span></a></div>
        <div class="rank-panel"><?php rank_view(ranking(5)); ?></div>
    </section>
</div>
<?php
}

function news_page(): void
{
    ?><div class="wrap subpage">
    <?php heading('Tin tức & sự kiện', 'Thông báo máy chủ, lịch sự kiện và hướng dẫn chơi.'); ?>
    <?php public_news_list(public_posts(60)); ?>
    </div><?php
}

function article_page(array $article): void
{
    ?>
<div class="wrap subpage article-page">
    <a class="back-link" href="<?= e(page_url('news')) ?>">← Tin tức & sự kiện</a>
    <article class="article">
        <div class="story-meta"><span><?= e(categories()[$article['category']] ?? 'Tin tức') ?></span>
            <time><?= e(date_text($article['updated_at'])) ?></time></div>
        <h1><?= e($article['title']) ?></h1>
        <p class="article-intro"><?= e($article['summary']) ?></p>
        <div class="article-content"><?= nl2br(e($article['content'])) ?></div>
    </article>
</div>
<?php
}

function ranking_page(): void
{
    $metrics = ['power' => 'Sức mạnh', 'xu' => 'Xu', 'ruby' => 'Ruby', 'diamond' => 'Kim cương'];
    $icons = ['power'=>'2754.png','xu'=>'930.png','ruby'=>'7743.png','diamond'=>'932.png'];
    $metric = value($_GET, 'by') ?: 'power';
    if (!isset($metrics[$metric])) {
        $metric = 'power';
    }
    ?><div class="wrap subpage">
    <?php heading('Bảng xếp hạng', 'Nhân vật trên ' . game_server_name()); ?>
    <nav class="filter-tabs" aria-label="Tiêu chí xếp hạng">
        <?php foreach ($metrics as $key => $label): ?>
            <a class="button small <?= $key === $metric ? 'gold' : 'outline' ?>" href="<?= e(page_url('ranking', ['by'=>$key])) ?>"
                <?= $key === $metric ? 'aria-current="page"' : '' ?>><img src="<?= e(site_url('assets/sparks/' . $icons[$key])) ?>" width="18" height="18" alt=""><?= e($label) ?></a>
        <?php endforeach; ?>
    </nav>
    <section class="rank-panel"><?php rank_view(ranking(100, $metric), $metrics[$metric]); ?></section>
    </div><?php
}

function downloads_page(): void
{
    $downloads = rows('SELECT platform, label, version, link, guidance FROM nro_web_downloads
        WHERE published=1 ORDER BY platform, updated_at DESC, id DESC');
    ?>
<div class="wrap subpage">
    <?php heading('Tải game', 'Máy chủ Rồng Thần Online ' . game_server_name()); ?>
    <?php if (!$downloads): ?>
        <?php empty_panel('Chưa có bản client được công bố', 'Bản tải sẽ xuất hiện tại đây sau khi quản trị viên thêm liên kết.'); ?>
    <?php else: ?>
        <div class="download-grid">
        <?php foreach ($downloads as $download):
            $link = external_url($download['link']);
            if (!$link) { continue; }
            ?>
            <article class="download-card">
                <span class="kicker"><?= e(platforms()[$download['platform']] ?? 'Client') ?></span>
                <h2><?= e($download['label']) ?></h2>
                <?php if ($download['version']): ?><p class="version">Phiên bản <?= e($download['version']) ?></p><?php endif; ?>
                <?php if ($download['guidance']): ?><p><?= e($download['guidance']) ?></p><?php endif; ?>
                <a class="button gold" href="<?= e($link) ?>" rel="noopener noreferrer">Tải xuống <span aria-hidden="true">↓</span></a>
            </article>
        <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>
<?php
}

function login_page(): void
{
    ?>
<div class="wrap subpage login-wrap">
    <section class="login-panel">
        <?php heading('Đăng nhập', 'Dùng tài khoản game HSO để xem nhân vật và giao dịch NRO.'); ?>
        <?php flash_view(); ?>
        <?php if (hso_available()): ?>
            <form method="post" action="<?= e(page_url('login')) ?>" class="form-stack">
                <?php post_action('login'); ?>
                <label>Tài khoản HSO <input name="username" autocomplete="username" maxlength="50" required></label>
                <label>Mật khẩu <input type="password" name="password" autocomplete="current-password" maxlength="255" required></label>
                <button class="button gold" type="submit">Đăng nhập HSO</button>
            </form>
        <?php else: ?>
            <?php empty_panel('Chưa bật đăng nhập trên web NRO', 'Bạn có thể quản lý tài khoản trên website HSO.'); ?>
        <?php endif; ?>
        <div class="login-links">
            <?php if (hso_link('registration')): ?><a href="<?= e(hso_link('registration')) ?>">Đăng ký trên HSO</a><?php endif; ?>
            <?php if ($passwordPage = hso_site_page('pages/doimatkhau.php')): ?>
                <a href="<?= e($passwordPage) ?>">Đổi mật khẩu tại HSO</a>
            <?php endif; ?>
        </div>
    </section>
</div>
<?php
}

function account_page(array $member): void
{
    $profile = member_profile($member['id']);
    ?>
<div class="wrap subpage">
    <div class="split-title">
        <?php heading('Tài khoản NRO', 'Đã xác thực HSO với tên ' . $member['username'] . '.'); ?>
        <div class="actions">
            <a class="button gold" href="<?= e(page_url('coin')) ?>">Ví Coin HSO</a>
            <form method="post" action="<?= e(page_url('account')) ?>"><?php post_action('logout'); ?>
                <button class="button outline" type="submit">Đăng xuất</button></form>
        </div>
    </div>
    <?php if (!$profile || !$profile['player_id']): ?>
        <section class="panel">
            <?php empty_panel('Bạn chưa tạo nhân vật NRO', 'Mở client Rồng Thần Online, đăng nhập HSO và tạo nhân vật trong game.'); ?>
            <a class="button gold" href="<?= e(page_url('downloads')) ?>">Xem bản tải</a>
        </section>
    <?php else: ?>
        <section class="panel">
            <div class="section-title"><h2><?= e($profile['name']) ?></h2><span class="kicker"><?= e(planet($profile['gender'])) ?></span></div>
            <?php if (account_locked($profile) || (int)$profile['player_locked']): ?><div class="flash error">Quyền chơi NRO đang bị khóa.</div><?php endif; ?>
            <div class="metrics">
                <div><span>Sức mạnh</span><strong><?= e(number_text(power_value($profile['power_info']))) ?></strong></div>
                <div><span>Kim cương</span><strong><?= e(number_text($profile['diamond'])) ?></strong></div>
                <div><span>Ruby</span><strong><?= e(number_text($profile['ruby'])) ?></strong></div>
                <div><span>Xu</span><strong><?= e(number_text($profile['xu'])) ?></strong></div>
            </div>
        </section>
        <section class="panel">
            <div class="section-title"><h2>Lịch sử giao dịch NRO</h2></div>
            <?php orders_view(rows('SELECT id, diamond, coin, status, type, create_time FROM rto_order
                WHERE server=? AND user_id=? ORDER BY id DESC LIMIT 50', [game_server_id(), $profile['user_id']])); ?>
        </section>
    <?php endif; ?>
</div>
<?php
}

function missing_page(): void
{
    ?><div class="wrap subpage"><?php heading('Không tìm thấy trang'); ?>
    <a class="button outline" href="<?= e(page_url()) ?>">Về trang chủ</a></div><?php
}
