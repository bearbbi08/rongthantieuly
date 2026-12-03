<?php
declare(strict_types=1);

function public_game_status(string $action): ?array
{
    try {
        return bridge_available() ? game_command($action, [], 1500) : null;
    } catch (RemoteServiceError $error) {
        return null;
    }
}

function server_portal(?array $member): void
{
    $state = public_game_status('status');
    $status = match (true) {
        !empty($state['maintenance']) => 'Bảo trì',
        !empty($state['running']) => 'Đang hoạt động',
        default => 'Chưa có tín hiệu từ máy chủ',
    };
    ?>
<div class="portal-page">
    <div class="wrap subpage">
        <?php heading('Cổng máy chủ ' . game_server_name()); ?>
        <div class="portal-grid">
            <div class="portal-column">
                <article class="portal-card">
                    <img src="<?= e(site_url('assets/sparks/guide.webp')) ?>" width="120" height="120" alt="">
                    <h2>Tài khoản HSO</h2>
                    <a class="button gold" href="<?= e(page_url($member ? 'account' : 'login')) ?>"><?= $member ? 'Xem nhân vật' : 'Đăng nhập' ?></a>
                    <?php if (!$member && hso_link('registration')): ?><a href="<?= e(hso_link('registration')) ?>">Đăng ký tài khoản</a><?php endif; ?>
                    <?php if ($passwordPage = hso_site_page('pages/doimatkhau.php')): ?>
                        <a href="<?= e($passwordPage) ?>">Đổi mật khẩu trên HSO</a>
                    <?php endif; ?>
                </article>
                <article class="portal-card">
                    <img src="<?= e(site_url('assets/sparks/download.webp')) ?>" width="120" height="74" alt="" loading="lazy">
                    <h2>Tải game</h2>
                    <a class="button outline" href="<?= e(page_url('downloads')) ?>">Chọn phiên bản →</a>
                </article>
            </div>
            <div class="portal-center">
                <div class="dragon-orbit" aria-hidden="true">
                    <?php for ($i = 0; $i < 7; $i++): ?>
                        <img class="orbit-ball ball-<?= $i ?>" src="<?= e(site_url('assets/sparks/' . (112 + $i) . '.png')) ?>" width="64" height="64" alt="">
                    <?php endfor; ?>
                    <img class="orbit-world" src="<?= e(site_url('assets/sparks/server.webp')) ?>" width="1920" height="1080" alt="">
                </div>
                <div class="portal-status">
                    <strong><?= e(game_server_name()) ?></strong>
                    <span><i class="<?= !empty($state['running']) && empty($state['maintenance']) ? 'online' : '' ?>"></i><?= e($status) ?></span>
                    <?php if (!empty($state['running'])): ?><small><?= e(number_text($state['players'] ?? 0)) ?> người chơi online</small><?php endif; ?>
                </div>
                <div class="actions">
                    <a class="button gold" href="<?= e(page_url('coin')) ?>">Ví Coin HSO</a>
                    <?php if ($support = external_url(site_settings()['support'] ?? '')): ?>
                        <a class="button outline" href="<?= e($support) ?>">Hỗ trợ</a>
                    <?php endif; ?>
                </div>
            </div>
            <div class="portal-column">
                <article class="portal-card">
                    <img src="<?= e(site_url('assets/sparks/2754.png')) ?>" width="56" height="60" alt="">
                    <h2>Tra cứu Boss</h2>
                    <a class="button outline" href="<?= e(page_url('bosses')) ?>">Xem Boss →</a>
                </article>
                <article class="portal-card">
                    <img src="<?= e(site_url('assets/sparks/118.png')) ?>" width="56" height="56" alt="">
                    <h2>Cộng đồng</h2>
                    <a class="button outline" href="<?= e(page_url('forum')) ?>">Mở diễn đàn →</a>
                    <a href="<?= e(page_url('rules')) ?>">Nội quy máy chủ</a>
                </article>
            </div>
        </div>
    </div>
</div>
<?php
}

function bosses_page(): void
{
    $snapshot = public_game_status('bosses');
    ?>
<div class="wrap subpage">
    <?php heading('Boss đang hoạt động', game_server_name()); ?>
    <div class="actions page-actions">
        <a class="button outline" href="<?= e(page_url('bosses')) ?>">Làm mới</a>
        <a href="<?= e(page_url('server')) ?>">← Cổng máy chủ</a>
    </div>
    <?php if ($snapshot === null || empty($snapshot['running'])): ?>
        <?php empty_panel('Chưa kết nối được danh sách Boss', 'Danh sách cập nhật khi game chạy và cầu nối web đã kết nối.'); ?>
    <?php elseif (!$snapshot['bosses']): ?>
        <?php empty_panel('Chưa có Boss xuất hiện'); ?>
    <?php else: ?>
        <div class="portal-boss-grid">
        <?php foreach ($snapshot['bosses'] as $boss): ?>
            <article class="panel portal-boss">
                <img src="<?= e(site_url('assets/sparks/2754.png')) ?>" width="40" height="42" alt="">
                <div>
                    <h2><?= e($boss['name']) ?></h2>
                    <p><?= e($boss['map']) ?> · Khu <?= e($boss['zone']) ?></p>
                    <p class="muted">HP <?= e(number_text($boss['hp'])) ?> / <?= e(number_text($boss['maxHp'])) ?></p>
                </div>
            </article>
        <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>
<?php
}

function rules_page(): void
{
    ?>
<div class="wrap subpage article-page">
    <article class="article">
        <h1>Nội quy <?= e(game_server_name()) ?></h1>
        <div class="article-content">
            <h2>Tài khoản</h2>
            <p>Giữ riêng mật khẩu và thông tin khôi phục tài khoản HSO. Khi cần hỗ trợ, cung cấp tên nhân vật và mã giao dịch liên quan.</p>
            <h2>Chơi công bằng</h2>
            <p>Chơi đúng luật, tôn trọng người chơi khác và báo lỗi cho quản trị viên. Cấm mạo danh, lừa đảo, phá hoại và lợi dụng lỗi để lấy tài nguyên.</p>
            <h2>Trao đổi trên diễn đàn</h2>
            <p>Đăng đúng chủ đề. Giữ thông tin cá nhân, thông tin thanh toán và nội dung nhạy cảm ngoài bài đăng công khai.</p>
        </div>
    </article>
</div>
<?php
}

function privacy_page(): void
{
    ?>
<div class="wrap subpage article-page">
    <article class="article">
        <h1>Quyền riêng tư</h1>
        <div class="article-content">
            <h2>Tài khoản và phiên đăng nhập</h2>
            <p>NRO dùng tài khoản HSO để xác thực và liên kết nhân vật. Website dùng cookie phiên để duy trì đăng nhập và xác nhận biểu mẫu.</p>
            <h2>Nhân vật, ví Coin và cộng đồng</h2>
            <p>Website hiển thị dữ liệu nhân vật, lịch sử nhận kim cương và yêu cầu đổi Coin phục vụ tài khoản của bạn. Tên nhân vật và chỉ số xếp hạng xuất hiện trên bảng xếp hạng. Bài đăng và lượt thích nằm trong diễn đàn. Chọn Ẩn tên để ẩn tên hiển thị của bài đăng với người đọc.</p>
            <h2>Liên hệ</h2>
            <p>Dùng liên kết Hỗ trợ ở cổng máy chủ để hỏi về tài khoản hoặc các bài đăng của bạn.</p>
        </div>
    </article>
</div>
<?php
}
