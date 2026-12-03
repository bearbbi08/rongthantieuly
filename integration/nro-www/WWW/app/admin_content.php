<?php
declare(strict_types=1);

function admin_news_page(): void
{
    $id = filter_var(value($_GET, 'edit'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: null;
    $post = $id === null ? null : row('SELECT id, title, summary, content, category, published FROM nro_web_posts WHERE id=?', [$id]);
    $posts = rows('SELECT id, slug, title, category, published, updated_at FROM nro_web_posts ORDER BY id DESC LIMIT 100');
    heading('Tin tức & sự kiện', 'Tạo thông báo, bài sự kiện hoặc hướng dẫn cho người chơi.');
    ?>
<section class="panel">
    <div class="section-title"><h2><?= $post ? 'Sửa bài viết' : 'Bài viết mới' ?></h2>
        <?php if ($post): ?><a href="<?= e(admin_url('news')) ?>">Tạo bài khác</a><?php endif; ?></div>
    <form method="post" action="<?= e(admin_url('news')) ?>" class="form-stack">
        <?php post_action('save-news'); ?>
        <?php if ($post): ?><input type="hidden" name="id" value="<?= e($post['id']) ?>"><?php endif; ?>
        <div class="form-grid">
            <label>Tiêu đề <input name="title" required maxlength="180" value="<?= e($post['title'] ?? '') ?>"></label>
            <label>Danh mục <select name="category"><?php foreach (categories() as $code => $label): ?>
                <option value="<?= e($code) ?>" <?= ($post['category'] ?? '') === $code ? 'selected' : '' ?>><?= e($label) ?></option>
            <?php endforeach; ?></select></label>
        </div>
        <label>Tóm tắt <input name="summary" required maxlength="280" value="<?= e($post['summary'] ?? '') ?>"></label>
        <label>Nội dung <textarea name="content" rows="6" maxlength="25000" required><?= e($post['content'] ?? '') ?></textarea></label>
        <div class="actions">
            <label class="check"><input type="checkbox" name="published" value="1" <?= !empty($post['published']) ? 'checked' : '' ?>>Công bố</label>
            <button class="button gold" type="submit">Lưu bài viết</button>
        </div>
    </form>
</section>
<section class="panel">
    <div class="section-title"><h2>Danh sách bài viết</h2></div>
    <div class="table-wrap">
        <table><thead><tr><th>Tiêu đề</th><th>Danh mục</th><th>Cập nhật</th><th>Trạng thái</th><th>Thao tác</th></tr></thead>
        <tbody><?php foreach ($posts as $entry): ?>
            <tr><td><strong><?= e($entry['title']) ?></strong></td>
                <td><?= e(categories()[$entry['category']] ?? 'Tin tức') ?></td>
                <td><?= e(date_text($entry['updated_at'])) ?></td>
                <td><span class="status <?= $entry['published'] ? 'good' : '' ?>"><?= $entry['published'] ? 'Đã đăng' : 'Bản nháp' ?></span></td>
                <td><a href="<?= e(admin_url('news', ['edit' => $entry['id']])) ?>">Sửa</a>
                    <?php if ($entry['published']): ?><a href="<?= e(page_url('post', ['slug' => $entry['slug']])) ?>">Xem</a><?php endif; ?></td></tr>
        <?php endforeach; ?></tbody></table>
    </div>
</section>
<?php
}

function admin_downloads_page(): void
{
    $id = filter_var(value($_GET, 'edit'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: null;
    $download = $id === null ? null : row('SELECT id, platform, label, version, link, guidance, published
        FROM nro_web_downloads WHERE id=?', [$id]);
    $downloads = rows('SELECT id, label, platform, version, published FROM nro_web_downloads ORDER BY id DESC LIMIT 100');
    heading('Bản tải game', 'Đăng liên kết client cho từng nền tảng.');
    ?>
<section class="panel">
    <div class="section-title"><h2><?= $download ? 'Sửa bản tải' : 'Thêm bản tải' ?></h2>
        <?php if ($download): ?><a href="<?= e(admin_url('downloads')) ?>">Thêm bản khác</a><?php endif; ?></div>
    <form method="post" action="<?= e(admin_url('downloads')) ?>" class="form-stack">
        <?php post_action('save-download'); ?>
        <?php if ($download): ?><input type="hidden" name="id" value="<?= e($download['id']) ?>"><?php endif; ?>
        <div class="form-grid three">
            <label>Nền tảng <select name="platform"><?php foreach (platforms() as $code => $label): ?>
                <option value="<?= e($code) ?>" <?= ($download['platform'] ?? '') === $code ? 'selected' : '' ?>><?= e($label) ?></option>
            <?php endforeach; ?></select></label>
            <label>Tên bản tải <input name="label" maxlength="120" required value="<?= e($download['label'] ?? '') ?>"></label>
            <label>Phiên bản <input name="version" maxlength="40" value="<?= e($download['version'] ?? '') ?>"></label>
        </div>
        <label>Liên kết tải (HTTP hoặc HTTPS) <input type="url" name="link" maxlength="2048" required value="<?= e($download['link'] ?? '') ?>"></label>
        <label>Ghi chú cài đặt <textarea name="guidance" rows="2" maxlength="300"><?= e($download['guidance'] ?? '') ?></textarea></label>
        <div class="actions">
            <label class="check"><input type="checkbox" name="published" value="1" <?= !empty($download['published']) ? 'checked' : '' ?>>Công bố</label>
            <button class="button gold" type="submit">Lưu bản tải</button>
        </div>
    </form>
</section>
<section class="panel">
    <div class="section-title"><h2>Danh sách bản tải</h2></div>
    <?php if (!$downloads): empty_panel('Chưa có bản tải'); else: ?>
    <div class="table-wrap"><table><thead><tr><th>Tên</th><th>Nền tảng</th><th>Phiên bản</th><th>Trạng thái</th><th>Thao tác</th></tr></thead>
        <tbody><?php foreach ($downloads as $entry): ?>
            <tr><td><strong><?= e($entry['label']) ?></strong></td><td><?= e(platforms()[$entry['platform']] ?? 'Khác') ?></td>
                <td><?= e($entry['version'] ?: '—') ?></td><td><?= $entry['published'] ? 'Đã đăng' : 'Bản nháp' ?></td>
                <td><a href="<?= e(admin_url('downloads', ['edit' => $entry['id']])) ?>">Sửa</a></td></tr>
        <?php endforeach; ?></tbody></table></div>
    <?php endif; ?>
</section>
<?php
}

function settings_page(): void
{
    $settings = site_settings();
    $app = config();
    $hsoIssues = hso_configuration_issues();
    $opsIssues = bridge_configuration_issues();
    $hsoEndpoint = (string)($app['hso']['endpoint'] ?? '');
    heading('Cài đặt website');
    ?>
<div class="admin-grid">
    <section class="panel">
        <div class="section-title"><h2>Hiển thị</h2></div>
        <form method="post" action="<?= e(admin_url('settings')) ?>" class="form-stack">
            <?php post_action('save-site'); ?>
            <label>Tên website <input name="title" maxlength="100" value="<?= e($settings['title']) ?>" required></label>
            <label>Giới thiệu trang chủ <textarea name="intro" rows="3" maxlength="250" required><?= e($settings['intro']) ?></textarea></label>
            <label>Địa chỉ hỗ trợ <input type="url" name="support" maxlength="1000" value="<?= e($settings['support']) ?>"></label>
            <label>Thông báo bảo trì <textarea name="maintenance_text" rows="2" maxlength="300" required><?= e($settings['maintenance_text']) ?></textarea></label>
            <label class="check"><input type="checkbox" name="maintenance" value="1" <?= $settings['maintenance'] === '1' ? 'checked' : '' ?>>
                Hiện thông báo bảo trì trên website</label>
            <div class="actions"><button class="button gold" type="submit">Lưu cài đặt</button></div>
        </form>
    </section>
    <section class="panel">
        <div class="section-title"><h2>Kết nối</h2></div>
        <dl class="details-list">
            <div><dt>SQL NRO</dt><dd><?= e($app['db']['host'] . ':' . $app['db']['port'] . '/' . $app['db']['name']) ?></dd></div>
            <div><dt>Đăng nhập HSO</dt><dd><?= $hsoIssues ? 'Cần cấu hình' : 'Sẵn sàng kiểm tra' ?></dd></div>
            <div><dt>Mã game web</dt><dd><?= e($app['hso']['code'] ?? 'nro-web') ?></dd></div>
            <?php if (hso_auth_url_valid($hsoEndpoint)): ?>
                <div><dt>API đăng nhập HSO</dt><dd><code><?= e($hsoEndpoint) ?></code></dd></div>
            <?php endif; ?>
            <div><dt>Cầu nối vận hành</dt><dd><?= $opsIssues ? 'Cần cấu hình' : '127.0.0.1:' . e($app['game']['ops_port']) ?></dd></div>
            <div><dt>Thư mục website đang chạy</dt><dd><code><?= e(dirname(__DIR__)) ?></code></dd></div>
            <div><dt>Cấu hình PHP đang đọc</dt><dd><code><?= e(config_path()) ?></code></dd></div>
            <?php if (is_file(connection_config_path())): ?>
                <div><dt>Tệp kết nối riêng</dt><dd><code><?= e(connection_config_path()) ?></code></dd></div>
            <?php endif; ?>
        </dl>
        <?php if ($issues = [...$hsoIssues, ...$opsIssues]): ?>
            <ul><?php foreach ($issues as $issue): ?><li><?= e($issue) ?></li><?php endforeach; ?></ul>
            <p class="muted">Trên Windows XAMPP, dùng bước <strong>Sửa kết nối HSO và Java</strong> trong hướng dẫn để lưu khóa và kiểm tra cấu hình.</p>
        <?php endif; ?>
        <div class="actions">
            <?php if (!$hsoIssues): ?>
                <form method="post" action="<?= e(admin_url('settings')) ?>">
                    <?php post_action('check-hso-connection'); ?>
                    <button class="button outline small" type="submit">Kiểm tra đăng nhập HSO</button>
                </form>
            <?php endif; ?>
            <?php if ($hsoAdmin = hso_site_page('admin/shared-accounts.php')): ?>
                <a href="<?= e($hsoAdmin) ?>">Tài khoản liên game HSO ↗</a>
            <?php endif; ?>
            <a href="<?= e(admin_url('ops')) ?>">Kiểm tra máy chủ →</a>
        </div>
    </section>
</div>
<?php
}
