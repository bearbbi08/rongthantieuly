<?php
declare(strict_types=1);

const DIAMOND_RECLAIM_CHANNELS = [0, 1, 2, 5];

function diamond_reclaims_ready(): bool
{
    try {
        sql('SELECT id,status,processed_at FROM nro_web_diamond_reclaim LIMIT 0');
        return sql("SELECT ENGINE FROM information_schema.TABLES
            WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='nro_web_diamond_reclaim'")->fetchColumn() === 'InnoDB';
    } catch (PDOException $error) {
        if (!in_array((int)($error->errorInfo[1] ?? 0), [1142, 1146], true)) {
            throw $error;
        }
        return false;
    }
}

function diamond_reclaimable_order(array $order): bool
{
    return successful_order($order) && (int)$order['diamond'] > 0
        && in_array((int)$order['type'], DIAMOND_RECLAIM_CHANNELS, true);
}

function diamond_reclaim_orders(?int $id, string $search): array
{
    $filter = '';
    $params = [game_server_id()];
    if ($id !== null) {
        $filter = ' AND o.id=?';
        $params[] = $id;
    } elseif ($search !== '') {
        $filter = " AND (o.id=? OR p.name LIKE ? ESCAPE '!')";
        $params[] = filter_var($search, FILTER_VALIDATE_INT) ?: 0;
        $params[] = '%' . strtr($search, ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
    }
    $channels = implode(',', DIAMOND_RECLAIM_CHANNELS);
    return rows("SELECT o.id,o.type,o.diamond,o.create_time,o.user_id,
            p.id AS player_id,p.name AS player_name,p.diamond AS balance,
            COALESCE((SELECT SUM(r.amount) FROM nro_web_diamond_reclaim r
                WHERE r.order_id=o.id AND r.status='applied'),0) AS reclaimed,
            COALESCE((SELECT SUM(r.amount) FROM nro_web_diamond_reclaim r
                WHERE r.order_id=o.id AND r.status='pending'),0) AS pending
        FROM rto_order o
        JOIN rto_player p ON p.user_id=o.user_id AND p.server=o.server
        WHERE o.server=? AND o.status=1 AND o.diamond>0 AND o.type IN ($channels)
            AND (o.type<>5 OR EXISTS (SELECT 1 FROM nro_web_coin_exchange x
                WHERE x.id=o.order_id AND x.player_id=p.id AND x.rto_user_id=o.user_id
                    AND x.server_id=o.server AND x.diamonds=o.diamond AND x.delivered_at IS NOT NULL))" .
        $filter . ' ORDER BY o.id DESC LIMIT 40', $params);
}

function diamond_reclaim_limit(array $order): int
{
    return max(0, (int)$order['diamond'] - (int)$order['reclaimed'] - (int)$order['pending']);
}

function queue_diamond_reclaim(array $admin): void
{
    if (!diamond_reclaims_ready()) {
        throw new InputError('Nhập 05-NRO-DIAMOND-RECLAIMS.sql trước khi thu hồi kim cương.');
    }
    $orderId = integer_input($_POST, 'order_id', 'Mã đơn nạp', 1, PHP_INT_MAX);
    $amount = integer_input($_POST, 'amount', 'Số kim cương thu hồi', 1, 2147483647);
    $reason = text_input($_POST, 'reason', 'Lý do thu hồi', 255);
    $requestKey = value($_POST, 'request_key');
    if (!preg_match('/\A[a-f0-9]{32}\z/D', $requestKey)) {
        throw new InputError('Mở lại biểu mẫu để tạo lệnh thu hồi.');
    }
    $server = game_server_id();
    // Requests for one order share a lock. Settlement preserves or releases the reserved amount.
    $lock = hash('sha256', 'nro-diamond-reclaim:' . config()['db']['name'] . ':' . $server . ':' . $orderId);
    if ((int)sql('SELECT GET_LOCK(?, 5)', [$lock])->fetchColumn() !== 1) {
        throw new InputError('Đơn nạp đang được xử lý. Hãy thử lại sau.');
    }
    try {
        transaction(function () use ($admin, $orderId, $amount, $reason, $requestKey, $server): void {
            $existing = row('SELECT order_id,amount,reason,server_id,admin_id
                FROM nro_web_diamond_reclaim WHERE request_key=?', [$requestKey]);
            if ($existing) {
                if ((int)$existing['order_id'] !== $orderId || (int)$existing['amount'] !== $amount
                    || $existing['reason'] !== $reason || (int)$existing['server_id'] !== $server
                    || (int)$existing['admin_id'] !== (int)$admin['id']) {
                    throw new InputError('Mã yêu cầu đã dùng. Mở lại đơn nạp để tạo yêu cầu mới.');
                }
                return;
            }
            $order = diamond_reclaim_orders($orderId, '')[0] ?? null;
            if (!$order) {
                throw new InputError('Không tìm thấy đơn nạp kim cương đã giao và nhân vật tương ứng.');
            }
            if ($amount > diamond_reclaim_limit($order)) {
                throw new InputError('Số kim cương yêu cầu vượt phần còn lại của đơn nạp.');
            }
            sql('INSERT INTO nro_web_diamond_reclaim
                (request_key,server_id,order_id,player_id,user_id,player_name,amount,reason,admin_id,admin_name)
                VALUES (?,?,?,?,?,?,?,?,?,?)',
                [$requestKey,$server,$orderId,$order['player_id'],$order['user_id'],$order['player_name'],
                    $amount,$reason,$admin['id'],$admin['username']]);
            audit($admin, 'diamond-reclaim-queued', '#' . db()->lastInsertId() . ' · Đơn #' . $orderId
                . ' · ' . $amount . ' KC · ' . $order['player_name']);
        });
    } finally {
        sql('SELECT RELEASE_LOCK(?)', [$lock])->closeCursor();
    }
}

function cancel_diamond_reclaim(array $admin): void
{
    if (!diamond_reclaims_ready()) {
        throw new InputError('Bảng thu hồi kim cương chưa sẵn sàng.');
    }
    $id = integer_input($_POST, 'id', 'Mã lệnh thu hồi', 1, PHP_INT_MAX);
    transaction(function () use ($id, $admin): void {
        $changed = sql("UPDATE nro_web_diamond_reclaim SET status='cancelled',processed_at=CURRENT_TIMESTAMP
            WHERE id=? AND server_id=? AND status='pending'", [$id,game_server_id()]);
        if ($changed->rowCount() !== 1) {
            throw new InputError('Chỉ hủy được lệnh đang chờ.');
        }
        audit($admin, 'diamond-reclaim-cancelled', '#' . $id);
    });
}

function diamond_reclaims_page(): void
{
    heading('Thu hồi kim cương', 'Trừ số dư kim cương theo đơn nạp đã giao khi nhân vật đăng nhập lại.');
    if (!diamond_reclaims_ready()) {
        empty_panel('Cần cập nhật SQL', 'Nhập 05-NRO-DIAMOND-RECLAIMS.sql vào database NRO và cấp quyền bảng mới cho tài khoản web.');
        return;
    }
    $id = filter_var(value($_GET, 'order'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: null;
    $search = trim(value($_GET, 'q'));
    if (strlen($search) > 80 || preg_match('//u', $search) !== 1) {
        $search = '';
    }
    $orders = diamond_reclaim_orders($id, $search);
    if ($id !== null && $orders) {
        diamond_reclaim_form($orders[0]);
    } else {
        ?>
<section class="panel">
    <div class="section-title"><h2>Đơn nạp đã giao</h2><a href="<?= e(admin_url('orders')) ?>">Giao dịch NRO →</a></div>
    <form method="get" action="<?= e(admin_url()) ?>" class="search-form">
        <input type="hidden" name="tab" value="diamond-reclaims">
        <label>Tên nhân vật hoặc mã đơn <input type="search" name="q" maxlength="32" value="<?= e($search) ?>"></label>
        <button class="button outline" type="submit">Tìm đơn</button>
    </form>
    <?php if (!$orders): ?>
        <?php empty_panel('Không tìm thấy đơn nạp phù hợp'); ?>
    <?php else: ?>
        <div class="table-wrap"><table>
            <thead><tr><th>Đơn</th><th>Nhân vật</th><th>Kênh nạp</th><th class="num">Đã nạp</th>
                <th class="num">Đã thu hồi</th><th class="num">Đang chờ</th><th>Chi tiết</th></tr></thead>
            <tbody><?php foreach ($orders as $order): ?>
                <tr><td>#<?= e($order['id']) ?><small><?= e(date_text($order['create_time'])) ?></small></td>
                    <td><?= e($order['player_name']) ?></td><td><?= e(order_type($order['type'])) ?></td>
                    <td class="num"><?= e(number_text($order['diamond'])) ?></td>
                    <td class="num"><?= e(number_text($order['reclaimed'])) ?></td>
                    <td class="num"><?= e(number_text($order['pending'])) ?></td>
                    <td><a class="button outline small" href="<?= e(admin_url('diamond-reclaims', ['order'=>$order['id']])) ?>">Xem đơn</a></td></tr>
            <?php endforeach; ?></tbody>
        </table></div>
    <?php endif; ?>
</section>
<?php
    }
    diamond_reclaim_history($id);
}

function diamond_reclaim_form(array $order): void
{
    $id = $order['id'];
    $maximum = diamond_reclaim_limit($order);
    ?>
<section class="panel">
    <div class="section-title"><h2>Đơn #<?= e($id) ?> · <?= e($order['player_name']) ?></h2>
        <a href="<?= e(admin_url('diamond-reclaims')) ?>">Danh sách đơn →</a></div>
    <p><?= e(order_type($order['type'])) ?> · <?= e(date_text($order['create_time'])) ?> · Nhân vật #<?= e($order['player_id']) ?></p>
    <div class="metrics">
        <div><span>Kim cương đã nạp</span><strong><?= e(number_text($order['diamond'])) ?></strong></div>
        <div><span>Kim cương đã thu hồi</span><strong><?= e(number_text($order['reclaimed'])) ?></strong></div>
        <div><span>Kim cương đang chờ thu hồi</span><strong><?= e(number_text($order['pending'])) ?></strong></div>
        <div><span>Số dư lần lưu gần nhất</span><strong><?= e(number_text($order['balance'])) ?></strong></div>
    </div>
    <?php if ($maximum > 0): ?>
    <form method="post" action="<?= e(admin_url('diamond-reclaims', ['order'=>$id])) ?>" class="form-stack"
          data-confirm="<?= e('Xác nhận xếp lệnh thu hồi từ đơn #' . $id . ' của ' . $order['player_name'] . '?') ?>">
        <?php post_action('queue-diamond-reclaim'); ?>
        <input type="hidden" name="order_id" value="<?= e($id) ?>">
        <input type="hidden" name="request_key" value="<?= e(bin2hex(random_bytes(16))) ?>">
        <div class="form-grid">
            <label>Số kim cương thu hồi
                <input type="number" name="amount" min="1" max="<?= e($maximum) ?>" step="1" required>
                <small>Tối đa theo đơn <?= e(number_text($maximum)) ?> kim cương</small>
            </label>
            <label>Lý do thu hồi <input type="text" name="reason" maxlength="255" required></label>
        </div>
        <p class="muted">Game kiểm tra số dư thực tế khi nhân vật đăng nhập lại.</p>
        <div class="actions"><button type="submit" class="button gold">Xếp lệnh thu hồi</button></div>
    </form>
    <?php else: ?><p>Toàn bộ kim cương của đơn này đã được thu hồi hoặc đang chờ xử lý.</p><?php endif; ?>
</section>
<?php
}

function diamond_reclaim_history(?int $id): void
{
    $query = 'SELECT id,order_id,player_name,amount,reason,admin_name,status,balance_before,balance_after,created_at,processed_at
        FROM nro_web_diamond_reclaim WHERE server_id=?';
    $params = [game_server_id()];
    if ($id !== null) {
        $query .= ' AND order_id=?';
        $params[] = $id;
    }
    $history = rows($query . ' ORDER BY id DESC LIMIT 60', $params);
    $labels = [
        'pending' => ['Chờ xử lý', 'warn'], 'applied' => ['Đã thu hồi', 'good'],
        'insufficient' => ['Thiếu số dư', 'bad'], 'invalid_order' => ['Đơn không còn hợp lệ', 'bad'],
        'cancelled' => ['Đã hủy', 'warn'],
    ];
    ?>
<section class="panel">
    <div class="section-title"><h2>Lịch sử thu hồi</h2></div>
    <?php if (!$history): empty_panel('Chưa có lệnh thu hồi'); else: ?>
    <div class="table-wrap"><table>
        <thead><tr><th>Lệnh / đơn</th><th>Nhân vật</th><th class="num">Kim cương</th><th>Số dư trước / sau</th>
            <th>Quản trị / lý do</th><th>Trạng thái</th><th>Thao tác</th></tr></thead>
        <tbody><?php foreach ($history as $entry): ?>
            <?php [$label,$style] = $labels[$entry['status']]; ?>
            <tr><td>#<?= e($entry['id']) ?><small><a href="<?= e(admin_url('diamond-reclaims', ['order'=>$entry['order_id']])) ?>">
                Đơn #<?= e($entry['order_id']) ?></a></small></td>
                <td><?= e($entry['player_name']) ?></td><td class="num"><?= e(number_text($entry['amount'])) ?></td>
                <td><?= $entry['balance_before'] === null ? '—'
                    : e(number_text($entry['balance_before']) . ' → ' . number_text($entry['balance_after'])) ?></td>
                <td><?= e($entry['admin_name']) ?><small><?= e($entry['reason']) ?></small></td>
                <td><span class="status <?= e($style) ?>"><?= e($label) ?></span>
                    <small><?= e(date_text($entry['processed_at'] ?? $entry['created_at'])) ?></small></td>
                <td><?php if ($entry['status'] === 'pending'): ?>
                    <form method="post" action="<?= e(admin_url('diamond-reclaims', $id === null ? [] : ['order'=>$id])) ?>"
                          data-confirm="Hủy lệnh thu hồi đang chờ?">
                        <?php post_action('cancel-diamond-reclaim'); ?>
                        <input type="hidden" name="id" value="<?= e($entry['id']) ?>">
                        <button class="button ghost small danger-text" type="submit">Hủy lệnh</button>
                    </form>
                <?php endif; ?></td></tr>
        <?php endforeach; ?></tbody>
    </table></div>
    <?php endif; ?>
</section>
<?php
}
