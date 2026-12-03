<?php
declare(strict_types=1);

function forum_ready(): bool
{
    return game_table_available('nro_web_forum_post') && game_table_available('nro_web_forum_like');
}

function forum_post_action(array $member, string $action): void
{
    if (!forum_ready()) {
        throw new InputError('Diễn đàn đang chờ cài đặt.');
    }
    if (!in_array($action, ['forum-create', 'forum-edit', 'forum-remove', 'forum-like', 'forum-unlike'], true)) {
        throw new InputError('Thao tác diễn đàn không hợp lệ.');
    }
    if (!attempt('forum', (string)$member['id'], 60)) {
        throw new InputError('Bạn thao tác quá nhanh. Hãy thử lại sau.');
    }
    $server = game_server_id();
    $hsoId = $member['id'];
    if ($action === 'forum-create') {
        $parent = optional_id($_POST, 'parent');
        $body = text_input($_POST, 'body', 'Nội dung', 2000);
        $anonymous = value($_POST, 'anonymous') === '1' ? 1 : 0;
        transaction(function () use ($parent, $body, $anonymous, $member, $server, $hsoId): void {
            if ($parent !== null && !row('SELECT id FROM nro_web_forum_post WHERE server_id=? AND id=?
                    AND parent_id IS NULL AND removed_at IS NULL FOR UPDATE', [$server,$parent])) {
                throw new InputError('Chủ đề này hiện không nhận trả lời.');
            }
            sql('INSERT INTO nro_web_forum_post (server_id,parent_id,author_hso_id,author_name,anonymous,body)
                VALUES (?,?,?,?,?,?)', [$server,$parent,$hsoId,$member['username'],$anonymous,$body]);
        });
        flash($parent ? 'Đã gửi trả lời.' : 'Đã đăng bài.');
        return;
    }
    $id = integer_input($_POST, 'id', 'Mã bài', 1, PHP_INT_MAX);
    if ($action === 'forum-like') {
        sql('INSERT IGNORE INTO nro_web_forum_like (post_id,hso_id)
            SELECT id,? FROM nro_web_forum_post WHERE id=? AND server_id=? AND removed_at IS NULL', [$hsoId,$id,$server]);
        return;
    }
    if ($action === 'forum-unlike') {
        sql('DELETE l FROM nro_web_forum_like l JOIN nro_web_forum_post p ON p.id=l.post_id
            WHERE l.post_id=? AND l.hso_id=? AND p.server_id=?', [$id,$hsoId,$server]);
        return;
    }
    if ($action === 'forum-edit') {
        $body = text_input($_POST, 'body', 'Nội dung', 2000);
        $anonymous = value($_POST, 'anonymous') === '1' ? 1 : 0;
        $updated = sql('UPDATE nro_web_forum_post SET body=?,anonymous=?,edited_at=NOW()
            WHERE id=? AND server_id=? AND author_hso_id=? AND removed_at IS NULL', [$body,$anonymous,$id,$server,$hsoId]);
    } else {
        $updated = sql("UPDATE nro_web_forum_post SET body='',removed_at=NOW()
            WHERE id=? AND server_id=? AND author_hso_id=? AND removed_at IS NULL", [$id,$server,$hsoId]);
    }
    if ($updated->rowCount() === 0) {
        $post = row('SELECT removed_at FROM nro_web_forum_post WHERE id=? AND server_id=? AND author_hso_id=?',
            [$id,$server,$hsoId]);
        if ($post === null || ($action === 'forum-edit' && $post['removed_at'] !== null)) {
            throw new InputError('Bài này hiện không thể chỉnh sửa hoặc xóa.');
        }
    }
    flash($action === 'forum-edit' ? 'Đã lưu bài.' : 'Đã xóa bài.');
}

function forum_projection(): string
{
    return "p.id,p.parent_id,p.author_hso_id,p.author_name,p.anonymous,p.body,p.created_at,p.edited_at,p.removed_at,
        (SELECT COUNT(*) FROM nro_web_forum_like l WHERE l.post_id=p.id) AS likes,
        EXISTS(SELECT 1 FROM nro_web_forum_like l WHERE l.post_id=p.id AND l.hso_id=?) AS liked";
}

function forum_page(?array $member): void
{
    $thread = filter_var(value($_GET, 'thread'), FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]) ?: null;
    $before = filter_var(value($_GET, 'before'), FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]) ?: null;
    ?>
<div class="wrap subpage">
    <?php heading('Diễn đàn cộng đồng', 'Thảo luận, góp ý và theo dõi tin từ quản trị ' . game_server_name() . '.'); ?>
    <?php flash_view(); ?>
    <?php if (!forum_ready()): ?>
        <?php empty_panel('Diễn đàn đang chờ cài đặt'); ?>
    <?php else:
        $where = 'p.server_id=? AND p.parent_id IS NULL AND (p.removed_at IS NULL
            OR EXISTS(SELECT 1 FROM nro_web_forum_post child WHERE child.parent_id=p.id AND child.removed_at IS NULL))';
        $user = $member['id'] ?? '0';
        $args = [$user,game_server_id()];
        if ($thread !== null) {
            $where .= ' AND p.id=?';
            $args[] = $thread;
        } elseif ($before !== null) {
            $where .= ' AND p.id<?';
            $args[] = $before;
        }
        $posts = rows('SELECT ' . forum_projection() . ' FROM nro_web_forum_post p WHERE ' . $where . ' ORDER BY p.id DESC LIMIT 21', $args);
        $hasMore = count($posts) > 20;
        $posts = array_slice($posts, 0, 20);
        $children = [];
        if ($posts) {
            $ids = array_column($posts, 'id');
            $marks = implode(',', array_fill(0, count($ids), '?'));
            foreach (rows('SELECT ' . forum_projection() . ' FROM nro_web_forum_post p
                WHERE p.server_id=? AND p.removed_at IS NULL AND p.parent_id IN (' . $marks . ') ORDER BY p.id DESC LIMIT 150',
                [$user,game_server_id(),...$ids]) as $reply) {
                $children[$reply['parent_id']][] = $reply;
            }
        }
        $queries = $thread === null ? [] : ['thread'=>$thread];
        ?>
    <div class="forum-layout">
        <section class="panel">
            <div class="section-title"><h2><?= $thread === null ? 'Thảo luận' : 'Chủ đề' ?></h2>
                <?php if ($thread !== null || $before !== null): ?><a href="<?= e(page_url('forum')) ?>">Bài mới nhất →</a><?php endif; ?></div>
            <?php if ($thread === null && $member): ?>
                <?php forum_compose('forum-create', 'Đăng bài', []); ?>
            <?php elseif (!$member): ?>
                <div class="actions page-actions"><a class="button gold" href="<?= e(page_url('login', ['to'=>'forum'])) ?>">Đăng nhập để tham gia</a></div>
            <?php endif; ?>
            <?php if (!$posts): empty_panel('Chưa có bài để hiển thị'); endif; ?>
            <?php foreach ($posts as $post): ?>
                <?php forum_entry($post, $member, $queries, $thread === null, array_reverse($children[$post['id']] ?? [])); ?>
            <?php endforeach; ?>
            <?php if ($hasMore): ?><a class="button outline small" href="<?= e(page_url('forum', ['before'=>end($posts)['id']])) ?>">Bài cũ hơn →</a><?php endif; ?>
        </section>
        <aside class="panel forum-promo">
            <img src="<?= e(site_url('assets/sparks/community.webp')) ?>" width="728" height="305" alt="" loading="lazy">
            <div class="section-title"><h2>Tin từ quản trị</h2><a href="<?= e(page_url('rules')) ?>">Nội quy</a></div>
            <?php public_news_list(public_posts(3)); ?>
        </aside>
    </div>
    <?php endif; ?>
</div>
<?php
}

function forum_entry(array $post, ?array $member, array $queries, bool $showThread, array $replies = []): void
{
    $id = $post['id'];
    $visible = $post['removed_at'] === null;
    $author = $post['anonymous'] ? 'Người chơi ẩn tên' : $post['author_name'];
    ?>
<article class="forum-post" id="bai-<?= e($id) ?>">
    <?php if ($visible): ?>
    <div class="forum-meta"><strong><?= e($author) ?></strong><time><?= e(date_text($post['created_at'])) ?></time>
        <?php if ($post['edited_at']): ?><small>Đã sửa</small><?php endif; ?></div>
    <p class="forum-copy"><?= e($post['body']) ?></p>
    <div class="actions">
        <?php if ($member): ?>
        <form method="post" action="<?= e(page_url('forum', $queries)) ?>">
            <?php post_action($post['liked'] ? 'forum-unlike' : 'forum-like'); ?>
            <input type="hidden" name="id" value="<?= e($id) ?>">
            <button class="button ghost small" type="submit" aria-pressed="<?= $post['liked'] ? 'true' : 'false' ?>"><?= $post['liked'] ? 'Bỏ thích' : 'Thích' ?> · <?= e($post['likes']) ?></button>
        </form>
        <?php else: ?><small><?= e($post['likes']) ?> lượt thích</small><?php endif; ?>
        <?php if ($showThread): ?><a href="<?= e(page_url('forum', ['thread'=>$id])) ?>">Mở chủ đề →</a><?php endif; ?>
        <?php if ($member && (string)$member['id'] === (string)$post['author_hso_id']): ?>
        <form method="post" action="<?= e(page_url('forum', $queries)) ?>" data-confirm="Xóa bài đăng này?">
            <?php post_action('forum-remove'); ?><input type="hidden" name="id" value="<?= e($id) ?>">
            <button class="button ghost small danger-text" type="submit">Xóa</button>
        </form>
        <?php endif; ?>
    </div>
    <?php if ($member && (string)$member['id'] === (string)$post['author_hso_id']): ?>
        <details><summary>Sửa bài</summary><?php forum_compose('forum-edit', 'Lưu bài', $queries, $post); ?></details>
    <?php endif; ?>
    <?php if ($member && $post['parent_id'] === null): ?>
        <details><summary>Trả lời</summary><?php forum_compose('forum-create', 'Gửi trả lời', $queries, null, $id); ?></details>
    <?php endif; ?>
    <?php else: ?><p class="muted">Bài đã được xóa.</p><?php endif; ?>
    <?php if ($replies): ?>
        <div class="forum-replies">
            <?php foreach ($replies as $reply) { forum_entry($reply, $member, $queries, false); } ?>
        </div>
    <?php endif; ?>
</article>
<?php
}

function forum_compose(string $action, string $label, array $queries, ?array $post = null, int|string|null $parent = null): void
{
    ?>
<form method="post" action="<?= e(page_url('forum', $queries)) ?>" class="form-stack catalog-edit">
    <?php post_action($action); ?>
    <?php if ($post): ?><input type="hidden" name="id" value="<?= e($post['id']) ?>"><?php endif; ?>
    <?php if ($parent !== null): ?><input type="hidden" name="parent" value="<?= e($parent) ?>"><?php endif; ?>
    <label>Nội dung <textarea name="body" maxlength="2000" rows="3" required><?= e($post['body'] ?? '') ?></textarea></label>
    <div class="actions page-actions">
        <label class="check"><input type="checkbox" name="anonymous" value="1" <?= !empty($post['anonymous']) ? 'checked' : '' ?>> Ẩn tên</label>
        <button type="submit" class="button gold small"><?= e($label) ?></button>
    </div>
</form>
<?php
}

function moderate_forum(array $admin): void
{
    if (!forum_ready()) {
        throw new InputError('Chưa cài đặt diễn đàn.');
    }
    $id = integer_input($_POST, 'id', 'Mã bài', 1, PHP_INT_MAX);
    transaction(function () use ($admin, $id): void {
        $changed = sql("UPDATE nro_web_forum_post SET body='',removed_at=NOW()
            WHERE id=? AND server_id=? AND removed_at IS NULL", [$id,game_server_id()]);
        if ($changed->rowCount() !== 1) {
            throw new InputError('Bài cần kiểm duyệt không còn hiển thị.');
        }
        audit($admin, 'forum-remove', '#' . $id);
    });
}

function admin_forum_page(): void
{
    heading('Kiểm duyệt diễn đàn', 'Quản lý bài đăng và trả lời trên cổng máy chủ.');
    if (!forum_ready()) {
        empty_panel('Cần cập nhật SQL', 'Nhập Database/06-NRO-NEW-WEBSITE.sql rồi cấp quyền web.');
        return;
    }
    $data = rows('SELECT id,parent_id,author_name,anonymous,body,created_at FROM nro_web_forum_post
        WHERE server_id=? AND removed_at IS NULL ORDER BY id DESC LIMIT 70', [game_server_id()]);
    ?>
<section class="panel">
    <div class="section-title"><h2>Bài gần đây</h2><a href="<?= e(page_url('forum')) ?>">Mở diễn đàn →</a></div>
    <?php if (!$data): empty_panel('Chưa có bài'); endif; ?>
    <?php foreach ($data as $post): ?>
        <article class="forum-post">
            <div class="forum-meta"><strong>#<?= e($post['id']) ?> · <?= e($post['author_name']) ?></strong>
                <time><?= e(date_text($post['created_at'])) ?></time><?php if ($post['anonymous']): ?><small>Ẩn tên với người đọc</small><?php endif; ?></div>
            <p class="forum-copy"><?= e($post['body']) ?></p>
            <div class="actions">
                <a href="<?= e(page_url('forum', ['thread'=>$post['parent_id'] ?? $post['id']])) ?>">Xem chủ đề</a>
                <form method="post" action="<?= e(admin_url('forum')) ?>" data-confirm="Xóa bài này khỏi diễn đàn?">
                    <?php post_action('moderate-forum'); ?><input type="hidden" name="id" value="<?= e($post['id']) ?>">
                    <button type="submit" class="button ghost small danger-text">Gỡ bài</button>
                </form>
            </div>
        </article>
    <?php endforeach; ?>
</section>
<?php
}
