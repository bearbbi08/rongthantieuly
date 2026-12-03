<?php
declare(strict_types=1);

function character_record(int $id): ?array
{
    return row('SELECT p.id, p.name, p.gender, p.power_info, p.diamond, p.ruby, p.xu,
            p.is_lock, p.is_online, p.create_time, p.login_time, h.hso_account_id
        FROM rto_player p LEFT JOIN rto_hso_account h ON h.rto_user_id=p.user_id
        WHERE p.id=? AND p.server=?', [$id, game_server_id()]);
}

function character_results(string $search, string $state, int $limit, int $offset = 0): array
{
    $values = [game_server_id()];
    $where = match ($state) {
        'online' => ' AND p.is_online=1',
        'locked' => ' AND p.is_lock=1',
        default => '',
    };
    if ($search !== '') {
        $numeric = ctype_digit($search) && strlen($search) <= 10 ? $search : '0';
        $where .= ' AND (p.name LIKE ? OR p.id=?)';
        array_push($values, '%' . $search . '%', $numeric);
    }
    return rows('SELECT p.id, p.name, p.gender, p.power_info, p.is_lock, p.is_online, p.login_time
        FROM rto_player p WHERE p.server=?' . $where . " ORDER BY p.id DESC LIMIT $limit OFFSET $offset", $values);
}

function set_character_lock(array $admin, bool $locked): void
{
    $id = integer_input($_POST, 'id', 'ID nhân vật', 1, 2147483647);
    transaction(function () use ($admin, $id, $locked): void {
        $player = row('SELECT id, name FROM rto_player WHERE id=? AND server=? FOR UPDATE', [$id, game_server_id()]);
        if (!$player) {
            throw new InputError('Không tìm thấy nhân vật trên máy chủ này.');
        }
        sql('UPDATE rto_player SET is_lock=? WHERE id=? AND server=?', [$locked ? 1 : 0, $id, game_server_id()]);
        audit($admin, $locked ? 'character-lock' : 'character-unlock', '#' . $id . ' ' . $player['name']);
    });
}

function player_badges(array $player): void
{
    $online = (bool)$player['is_online'];
    ?>
<span class="status <?= $online ? 'good' : '' ?>"><?= $online ? 'Online' : 'Offline' ?></span>
<?php if ($player['is_lock']): ?><span class="status bad">Đã khóa</span><?php endif; ?>
<?php
}

function characters_page(): void
{
    $id = value($_GET, 'id');
    if ($id !== '') {
        $player = ctype_digit($id) && strlen($id) <= 10 ? character_record((int)$id) : null;
        if ($player) {
            character_detail($player);
        } else {
            heading('Nhân vật');
            empty_panel('Không tìm thấy nhân vật trên máy chủ này');
        }
        return;
    }

    $search = trim(value($_GET, 'q'));
    $search = strlen($search) <= 80 ? $search : '';
    $state = value($_GET, 'state');
    $page = min(10000, max(1, (int)value($_GET, 'page')));
    $players = character_results($search, $state, 51, ($page - 1) * 50);
    $next = count($players) > 50;
    heading('Quản lý nhân vật', 'Máy chủ ' . game_server_name());
    ?>
<section class="panel">
    <form method="get" action="<?= e(admin_url()) ?>" class="search-form">
        <input type="hidden" name="tab" value="characters">
        <label>Tên hoặc ID nhân vật <input type="search" name="q" value="<?= e($search) ?>" maxlength="20"></label>
        <label>Trạng thái <select name="state">
            <option value="">Tất cả</option>
            <option value="online" <?= $state === 'online' ? 'selected' : '' ?>>Online</option>
            <option value="locked" <?= $state === 'locked' ? 'selected' : '' ?>>Đã khóa</option>
        </select></label>
        <button class="button outline" type="submit">Tìm</button>
    </form>
    <?php if (!$players): empty_panel('Không có nhân vật phù hợp'); else: ?>
    <div class="table-wrap"><table>
        <thead><tr><th>Nhân vật</th><th>Hành tinh</th><th>Sức mạnh</th><th>Trạng thái</th><th>Đăng nhập gần nhất</th><th>Thao tác</th></tr></thead>
        <tbody><?php foreach (array_slice($players, 0, 50) as $player): ?>
            <tr>
                <td><strong><a href="<?= e(admin_url('characters', ['id' => $player['id']])) ?>"><?= e($player['name']) ?></a></strong>
                    <small>#<?= e($player['id']) ?></small></td>
                <td><?= e(planet($player['gender'])) ?></td>
                <td><?= e(number_text(power_value($player['power_info']))) ?></td>
                <td><?php player_badges($player); ?></td>
                <td><?= e(date_text($player['login_time'])) ?></td>
                <td><a class="button outline small" href="<?= e(admin_url('items', ['player' => $player['id']])) ?>">Buff vật phẩm</a></td>
            </tr>
        <?php endforeach; ?></tbody>
    </table></div>
    <?php endif; ?>
    <?php if ($page > 1 || $next): ?>
    <nav class="actions" aria-label="Phân trang nhân vật">
        <?php $query = ['q' => $search, 'state' => $state]; ?>
        <?php if ($page > 1): ?><a class="button outline small" href="<?= e(admin_url('characters', $query + ['page' => $page - 1])) ?>">← Trang trước</a><?php endif; ?>
        <?php if ($next && $page < 10000): ?><a class="button outline small" href="<?= e(admin_url('characters', $query + ['page' => $page + 1])) ?>">Trang sau →</a><?php endif; ?>
    </nav>
    <?php endif; ?>
</section>
<?php
}

function character_detail(array $player): void
{
    $id = $player['id'];
    $locked = (bool)$player['is_lock'];
    $power = json_decode($player['power_info'], true);
    heading($player['name'], game_server_name() . ' · Nhân vật #' . $id . ' · ' . planet($player['gender']));
    ?>
<div class="metrics dashboard-metrics">
    <div><span>Sức mạnh</span><strong><?= e(number_text(power_value($player['power_info']))) ?></strong></div>
    <div><span>Kim cương</span><strong><?= e(number_text($player['diamond'])) ?></strong></div>
    <div><span>Ruby</span><strong><?= e(number_text($player['ruby'])) ?></strong></div>
    <div><span>Xu</span><strong><?= e(number_text($player['xu'])) ?></strong></div>
</div>
<section class="panel">
    <div class="section-title"><h2>Hồ sơ</h2><div><?php player_badges($player); ?></div></div>
    <ul class="entry-list">
        <li><span>Cấp độ</span><strong><?= e($power['level'] ?? '—') ?></strong></li>
        <li><span>ID tài khoản HSO</span><strong><?= e($player['hso_account_id'] ?? 'Chưa liên kết') ?></strong></li>
        <li><span>Tạo nhân vật</span><time><?= e(date_text($player['create_time'])) ?></time></li>
        <li><span>Đăng nhập gần nhất</span><time><?= e(date_text($player['login_time'])) ?></time></li>
    </ul>
</section>
<section class="panel">
    <div class="section-title"><h2>Thao tác nhân vật</h2></div>
    <p class="muted">Khóa nhân vật áp dụng từ lần đăng nhập game tiếp theo.</p>
    <div class="actions">
        <a class="button gold" href="<?= e(admin_url('items', ['player' => $id])) ?>">Buff vật phẩm</a>
        <a class="button outline" href="<?= e(admin_url('trade', ['player'=>$id])) ?>">Lịch sử trao đổi</a>
        <?php if ($player['is_online'] && bridge_available()): ?>
        <form method="post" action="<?= e(admin_url('characters',['id'=>$id])) ?>" data-confirm="Ngắt kết nối nhân vật này?">
            <?php post_action('kick-character'); ?><input type="hidden" name="id" value="<?= e($id) ?>">
            <button type="submit" class="button ghost danger-text">Ngắt kết nối</button>
        </form>
        <?php endif; ?>
        <form method="post" action="<?= e(admin_url('characters', ['id' => $id])) ?>"<?= $locked ? '' : ' data-confirm="Khóa đăng nhập cho nhân vật này?"' ?>>
            <?php post_action($locked ? 'unlock-character' : 'lock-character'); ?>
            <input type="hidden" name="id" value="<?= e($id) ?>">
            <button class="button outline" type="submit"><?= $locked ? 'Mở khóa nhân vật' : 'Khóa nhân vật' ?></button>
        </form>
        <a href="<?= e(admin_url('characters')) ?>">Về danh sách</a>
    </div>
</section>
<?php
}
