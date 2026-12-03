<?php
declare(strict_types=1);

const BAG_ITEMS_FILTER = 'type NOT IN (15,16,22,668) AND id NOT IN (660,661,668)';

function item_grants_ready(): bool
{
    static $ready;
    if ($ready === null) {
        try {
            sql('SELECT id FROM nro_web_item_grant LIMIT 0');
            $ready = true;
        } catch (PDOException $error) {
            if (!in_array((int)($error->errorInfo[1] ?? 0), [1142, 1146], true)) {
                throw $error;
            }
            $ready = false;
        }
    }
    return $ready;
}

function queue_item_grant(array $admin): void
{
    if (!item_grants_ready()) {
        throw new InputError('Cần nhập 01-NRO-WWW.sql và cấp quyền SQL cho mục Buff vật phẩm.');
    }
    $playerId = integer_input($_POST, 'player_id', 'ID nhân vật', 1, 2147483647);
    $itemId = integer_input($_POST, 'item_id', 'ID vật phẩm', 0, 2147483647);
    $quantity = integer_input($_POST, 'quantity', 'Số lượng', 1, 30000);
    $expiry = integer_input($_POST, 'expiry', 'Hạn vật phẩm', 0, 365);
    $key = value($_POST, 'request_key');
    if (!preg_match('/\A[a-f0-9]{32}\z/D', $key)) {
        throw new InputError('Mở lại biểu mẫu buff vật phẩm để tạo lệnh mới.');
    }
    $player = character_record($playerId);
    if (!$player) {
        throw new InputError('Không tìm thấy nhân vật trên máy chủ này.');
    }
    $item = row('SELECT id FROM rto_item_template WHERE id=? AND ' . BAG_ITEMS_FILTER, [$itemId]);
    if (!$item) {
        throw new InputError('Chọn vật phẩm có thể đưa vào hành trang NRO.');
    }
    $locked = (int)(value($_POST, 'locked') === '1');
    $maxStats = (int)(value($_POST, 'max_stats') === '1');
    $fields = [$key, game_server_id(), $playerId, $itemId, $quantity, $expiry, $locked, $maxStats, $admin['id']];
    $target = sprintf('%s (#%d) · x%d vật phẩm #%d', $player['name'], $playerId, $quantity, $itemId);
    try {
        transaction(function () use ($admin, $target, $fields): void {
            sql('INSERT INTO nro_web_item_grant
                (request_key, server_id, player_id, item_id, quantity, expiry_days, item_locked, max_stats, admin_id)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)', $fields);
            $grantId = db()->lastInsertId();
            audit($admin, 'item-grant-queued', '#' . $grantId . ' · ' . $target);
        });
    } catch (PDOException $error) {
        if ((int)($error->errorInfo[1] ?? 0) === 1062 && row('SELECT id FROM nro_web_item_grant
            WHERE request_key=? AND admin_id=? AND server_id=?', [$key, $admin['id'], game_server_id()])) {
            return;
        }
        throw $error;
    }
}

function cancel_item_grant(array $admin): void
{
    if (!item_grants_ready()) {
        throw new InputError('Mục Buff vật phẩm chưa được khởi tạo trong SQL.');
    }
    $id = integer_input($_POST, 'id', 'ID lệnh buff', 1, PHP_INT_MAX);
    transaction(function () use ($admin, $id): void {
        $changed = sql("UPDATE nro_web_item_grant SET status='cancelled' WHERE id=? AND server_id=?
            AND status IN ('pending','bag_full')", [$id, game_server_id()]);
        if ($changed->rowCount() !== 1) {
            throw new InputError('Lệnh này đã được xử lý hoặc đã hủy.');
        }
        audit($admin, 'item-grant-cancelled', '#' . $id);
    });
}

function items_page(): void
{
    heading('Buff vật phẩm', 'Cấp vào hành trang khi nhân vật đăng nhập lại. Lệnh tiếp tục chờ nếu túi đầy.');
    if (!item_grants_ready()) {
        empty_panel('Cần nâng cấp bảng buff vật phẩm', 'Nhập 01-NRO-WWW.sql và cấp các quyền mới trong 02-USER-WEB.example.sql.');
        return;
    }

    $id = value($_GET, 'player');
    $player = ctype_digit($id) && strlen($id) <= 10 ? character_record((int)$id) : null;
    $search = trim(value($_GET, 'q'));
    $search = strlen($search) <= 80 ? $search : '';
    if ($player) {
        grant_item_form($player);
    } else {
        $players = character_results($search, '', 20);
        ?>
<section class="panel">
    <div class="section-title"><h2>Chọn người nhận</h2></div>
    <form method="get" action="<?= e(admin_url()) ?>" class="search-form">
        <input name="tab" value="items" type="hidden">
        <label>Tên hoặc ID nhân vật <input name="q" type="search" maxlength="20" value="<?= e($search) ?>"></label>
        <button class="button outline" type="submit">Tìm</button>
    </form>
    <?php if (!$players): empty_panel('Không có nhân vật phù hợp'); else: ?>
    <ul class="entry-list">
        <?php foreach ($players as $candidate): ?>
            <li><span><strong><?= e($candidate['name']) ?></strong><small>#<?= e($candidate['id']) ?></small></span>
                <a class="button outline small" href="<?= e(admin_url('items', ['player' => $candidate['id']])) ?>">Chọn</a></li>
        <?php endforeach; ?>
    </ul>
    <?php endif; ?>
</section>
<?php
    }
    item_grant_history($player ? (int)$player['id'] : null);
}

function grant_item_form(array $player): void
{
    $items = rows('SELECT id, name FROM rto_item_template WHERE ' . BAG_ITEMS_FILTER . ' ORDER BY name, id');
    $id = $player['id'];
    ?>
<section class="panel">
    <div class="section-title"><h2>Cấp cho <?= e($player['name']) ?> <small>#<?= e($id) ?></small></h2>
        <a href="<?= e(admin_url('items')) ?>">Đổi người nhận</a></div>
    <form method="post" action="<?= e(admin_url('items', ['player' => $id])) ?>" class="form-stack"
          data-confirm="<?= e('Xác nhận đưa vật phẩm vào hàng chờ của ' . $player['name'] . '?') ?>">
        <?php post_action('queue-item'); ?>
        <input type="hidden" name="player_id" value="<?= e($id) ?>">
        <input type="hidden" name="request_key" value="<?= e(bin2hex(random_bytes(16))) ?>">
        <div class="form-grid three">
            <label>Vật phẩm <input name="item_id" list="grant-items" inputmode="numeric" pattern="[0-9]+" maxlength="10"
                    placeholder="Tìm theo tên hoặc ID" autocomplete="off" required></label>
            <label>Số lượng <input name="quantity" type="number" min="1" max="30000" value="1" required></label>
            <label>Hạn (ngày) <input name="expiry" type="number" min="0" max="365" value="0" required></label>
        </div>
        <datalist id="grant-items"><?php foreach ($items as $item): ?>
            <option value="<?= e($item['id']) ?>" label="<?= e($item['name']) ?>"></option>
        <?php endforeach; ?></datalist>
        <small class="muted">Hạn 0 ngày dùng hạn mặc định. Vật phẩm rời chiếm một ô cho mỗi món.</small>
        <div class="actions">
            <label class="check"><input name="locked" type="checkbox" value="1" checked>Khóa vật phẩm</label>
            <label class="check"><input name="max_stats" type="checkbox" value="1">Chỉ số tối đa theo game</label>
        </div>
        <div class="actions"><button class="button gold" type="submit">Đưa vào hàng chờ</button>
            <a href="<?= e(admin_url('characters', ['id' => $id])) ?>">Hồ sơ nhân vật</a></div>
    </form>
</section>
<?php
}

function item_grant_history(?int $playerId): void
{
    $values = [game_server_id()];
    $filter = '';
    if ($playerId !== null) {
        $filter = ' AND g.player_id=?';
        $values[] = $playerId;
    }
    $grants = rows('SELECT g.id, g.player_id, g.item_id, g.quantity, g.status, g.created_at, g.delivered_at,
            p.name AS player_name, t.name AS item_name, a.username AS admin_name
        FROM nro_web_item_grant g LEFT JOIN rto_player p ON p.id=g.player_id AND p.server=g.server_id
        LEFT JOIN rto_item_template t ON t.id=g.item_id LEFT JOIN nro_web_admin a ON a.id=g.admin_id
        WHERE g.server_id=?' . $filter . ' ORDER BY g.id DESC LIMIT 50', $values);
    $statusLabels = ['pending' => 'Chờ đăng nhập', 'bag_full' => 'Chờ chỗ trống',
        'delivered' => 'Đã giao', 'invalid' => 'Vật phẩm hoặc sức chứa không hợp lệ', 'cancelled' => 'Đã hủy'];
    ?>
<section class="panel">
    <div class="section-title"><h2>Lệnh buff gần đây</h2></div>
    <?php if (!$grants): empty_panel('Chưa có lệnh buff'); else: ?>
    <div class="table-wrap"><table>
        <thead><tr><th>Lệnh</th><th>Nhân vật</th><th>Vật phẩm</th><th>Trạng thái</th><th>Quản trị</th><th>Thao tác</th></tr></thead>
        <tbody><?php foreach ($grants as $grant):
            $status = $grant['status'];
            $canCancel = in_array($status, ['pending', 'bag_full'], true);
            $color = match ($status) {'delivered' => 'good', 'invalid' => 'bad', 'bag_full' => 'warn', default => ''};
            ?>
            <tr><td><strong>#<?= e($grant['id']) ?></strong><small><?= e(date_text($grant['created_at'])) ?></small></td>
                <td><?= e($grant['player_name'] ?? 'Nhân vật') ?><small>#<?= e($grant['player_id']) ?></small></td>
                <td><?= e($grant['item_name'] ?? 'Vật phẩm #' . $grant['item_id']) ?><small>×<?= e(number_text($grant['quantity'])) ?></small></td>
                <td><span class="status <?= e($color) ?>"><?= e($statusLabels[$status] ?? $status) ?></span>
                    <?php if ($grant['delivered_at']): ?><small><?= e(date_text($grant['delivered_at'])) ?></small><?php endif; ?></td>
                <td><?= e($grant['admin_name'] ?? '—') ?></td>
                <td><?php if ($canCancel): ?>
                    <form method="post" action="<?= e(admin_url('items', $playerId ? ['player' => $playerId] : [])) ?>"
                          data-confirm="Hủy lệnh buff này?">
                        <?php post_action('cancel-item'); ?>
                        <input name="id" type="hidden" value="<?= e($grant['id']) ?>">
                        <button class="button ghost small danger-text" type="submit">Hủy lệnh</button>
                    </form>
                <?php else: ?>—<?php endif; ?></td>
            </tr>
        <?php endforeach; ?></tbody>
    </table></div>
    <?php endif; ?>
</section>
<?php
}
