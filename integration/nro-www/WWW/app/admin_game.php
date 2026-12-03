<?php
declare(strict_types=1);

function accounts_page(): void
{
    $search = substr(trim(value($_GET, 'q')), 0, 100);
    $conditions = [$server = game_server_id(), $server];
    $where = '';
    if ($search !== '') {
        $where = ' AND (p.name LIKE ? OR h.hso_account_id=? OR u.id=?)';
        $numeric = preg_match('/\A[1-9][0-9]{0,9}\z/D', $search) ? $search : '0';
        array_push($conditions, '%' . $search . '%', $numeric, $numeric);
    }
    $accounts = rows('SELECT h.hso_account_id, u.id, u.is_lock, u.lock_time, p.id AS player_id, p.name, p.gender, p.is_online,
            p.is_lock AS player_locked, p.power_info, p.diamond, p.xu
        FROM rto_hso_account h JOIN rto_user u ON u.id=h.rto_user_id
        LEFT JOIN rto_player p ON p.user_id=u.id AND p.server=?
        WHERE u.server=?' . $where . ' ORDER BY u.id DESC LIMIT 100', $conditions);
    heading('Tài khoản & nhân vật', 'Khóa và mở khóa áp dụng cho lần đăng nhập NRO tiếp theo.');
    ?>
<section class="panel">
    <form method="get" action="<?= e(admin_url()) ?>" class="search-form">
        <input type="hidden" name="tab" value="accounts">
        <label>Tìm tên nhân vật, ID HSO hoặc ID NRO <input type="search" name="q" value="<?= e($search) ?>" maxlength="100"></label>
        <button class="button outline" type="submit">Tìm</button>
        <?php if ($search !== ''): ?><a href="<?= e(admin_url('accounts')) ?>">Xóa bộ lọc</a><?php endif; ?>
    </form>
    <?php if (!$accounts): empty_panel('Chưa tìm thấy tài khoản NRO tương ứng'); else: ?>
    <div class="table-wrap"><table>
        <thead><tr><th>ID HSO / NRO</th><th>Nhân vật</th><th>Sức mạnh</th><th>Kim cương / Xu</th>
            <th>Trạng thái</th><th>Thao tác</th></tr></thead>
        <tbody><?php foreach ($accounts as $record): $locked = account_locked($record); ?>
            <tr><td><strong>HSO #<?= e($record['hso_account_id']) ?></strong><small>NRO #<?= e($record['id']) ?></small></td>
                <td><?php if ($record['player_id']): ?>
                    <strong><a href="<?= e(admin_url('characters', ['id' => $record['player_id']])) ?>"><?= e($record['name']) ?></a></strong>
                    <small><?= e(planet($record['gender'])) ?></small>
                <?php else: ?><strong>Chưa tạo</strong><?php endif; ?></td>
                <td class="num"><?= $record['name'] ? e(number_text(power_value($record['power_info']))) : '—' ?></td>
                <td><?php if ($record['name']): ?><span><?= e(number_text($record['diamond'])) ?> KC</span>
                    <small><?= e(number_text($record['xu'])) ?> xu</small><?php else: ?>—<?php endif; ?></td>
                <td><span class="status <?= $locked ? 'bad' : 'good' ?>"><?= $locked ? 'Khóa tài khoản' : 'Có thể đăng nhập' ?></span>
                    <?php if (!empty($record['player_locked'])): ?><small>Nhân vật bị khóa trong game</small><?php endif; ?></td>
                <td><form method="post" action="<?= e(admin_url('accounts')) ?>" <?= $locked ? '' : 'data-confirm="Khóa đăng nhập NRO cho tài khoản này?"' ?>>
                    <?php post_action($locked ? 'unlock-account' : 'lock-account'); ?>
                    <input type="hidden" name="id" value="<?= e($record['id']) ?>">
                    <button class="button ghost small <?= $locked ? '' : 'danger-text' ?>" type="submit"><?= $locked ? 'Mở khóa' : 'Khóa NRO' ?></button>
                </form></td>
            </tr>
        <?php endforeach; ?></tbody>
    </table></div>
    <?php endif; ?>
</section>
<?php
}

function admin_orders_page(): void
{
    $status = value($_GET, 'state');
    $filter = match ($status) {
        '1' => ' AND status=1',
        '0' => ' AND status=0',
        default => '',
    };
    $orders = rows('SELECT id, user_id, diamond, coin, status, type, create_time FROM rto_order WHERE server=?' .
        $filter . ' ORDER BY id DESC LIMIT 100', [game_server_id()]);
    heading('Giao dịch NRO', 'Lịch sử nhận kim cương và xu theo dữ liệu máy chủ.');
    ?>
<section class="panel">
    <div class="filter-tabs">
        <?php foreach (['' => 'Tất cả', '0' => 'Chờ nhận', '1' => 'Đã nhận'] as $key => $label): ?>
            <a class="button <?= (string)$key === $status ? 'gold' : 'outline' ?> small"
               href="<?= e(admin_url('orders', ['state' => $key])) ?>"><?= e($label) ?></a>
        <?php endforeach; ?>
    </div>
    <?php orders_view($orders, true); ?>
</section>
<?php
}

function reward_fields(string $index, bool $first = false): void
{
    ?>
<div class="reward-row" data-reward-row>
    <label>ID vật phẩm <input type="number" list="item-templates" name="reward[<?= e($index) ?>][id]" min="0" max="2147483647" <?= $first ? 'required' : '' ?>></label>
    <label>Số lượng <input type="number" name="reward[<?= e($index) ?>][count]" min="1" max="30000" value="1" required></label>
    <label>Hạn (ngày) <input type="number" name="reward[<?= e($index) ?>][expiry]" min="0" max="365" value="0" required></label>
    <label class="check"><input type="checkbox" name="reward[<?= e($index) ?>][locked]" value="1" checked>Khóa vật phẩm</label>
    <?php if (!$first): ?><button class="button ghost small" type="button" data-remove-reward>Bỏ dòng</button><?php endif; ?>
</div>
<?php
}

function gift_page(): void
{
    $items = rows('SELECT id, name FROM rto_item_template ORDER BY id');
    $tasks = rows('SELECT id, name FROM rto_task WHERE id>0 ORDER BY id');
    $itemNames = array_column($items, 'name', 'id');
    $gifts = rows('SELECT g.id, g.code, g.expiry_time, g.items, g.expiry_time>NOW() AS is_current,
        (SELECT COUNT(*) FROM rto_gift_code_history h WHERE h.gift_code_id=g.id) AS redemptions
        FROM rto_gift_code g WHERE g.server IN (-1,?) ORDER BY g.id DESC LIMIT 75', [game_server_id()]);
    heading('Giftcode', 'Tạo mã quà, theo dõi lượt nhận và đặt hết hạn trên ' . game_server_name() . '.');
    ?>
<section class="panel">
    <div class="section-title" id="tao-giftcode"><h2>Tạo giftcode</h2></div>
    <form method="post" action="<?= e(admin_url('gifts')) ?>" class="form-stack">
        <?php post_action('create-gift'); ?>
        <div class="form-grid three">
            <label>Mã quà <input name="code" pattern="[A-Za-z0-9]{5,30}" minlength="5" maxlength="30" required></label>
            <label>Hiệu lực (ngày) <input name="days" type="number" min="1" max="365" value="30" required></label>
            <label>Cấp yêu cầu <input name="level" type="number" min="0" max="100" value="0" required></label>
            <label>Nhiệm vụ yêu cầu <input name="task" list="gift-tasks" type="number" min="0" max="1000" value="0" required></label>
            <label>Điểm năng động <input name="active" type="number" min="0" max="100000000" value="0" required></label>
        </div>
        <datalist id="gift-tasks"><option value="0" label="Mặc định"></option>
            <?php foreach ($tasks as $task): ?><option value="<?= e($task['id']) ?>" label="<?= e($task['name']) ?>"></option><?php endforeach; ?>
        </datalist>
        <fieldset class="reward-box">
            <legend>Vật phẩm tặng</legend>
            <datalist id="item-templates"><?php foreach ($items as $item): ?>
                <option value="<?= e($item['id']) ?>"><?= e($item['name']) ?></option>
            <?php endforeach; ?></datalist>
            <div data-rewards><?php reward_fields('0', true); ?></div>
            <template id="reward-template"><?php reward_fields('__N__'); ?></template>
            <button class="button outline small" type="button" data-add-reward>Thêm vật phẩm</button>
            <small class="muted">Hạn 0 ngày dùng hạn mặc định của vật phẩm.</small>
        </fieldset>
        <div class="actions"><button class="button gold" type="submit">Tạo giftcode</button></div>
    </form>
</section>
<section class="panel">
    <div class="section-title"><h2>Danh sách giftcode</h2>
        <?php if (bridge_available()): ?>
            <form method="post" action="<?= e(admin_url('gifts')) ?>"><?php post_action('gift_reload'); ?>
                <button class="button outline small" type="submit">Nạp lại vào game</button></form>
        <?php endif; ?>
    </div>
    <?php if (!$gifts): empty_panel('Chưa có giftcode'); else: ?>
    <div class="table-wrap"><table><thead><tr><th>Mã</th><th>Quà</th><th>Lượt đã nhận</th><th>Hạn dùng</th><th>Trạng thái</th><th>Thao tác</th></tr></thead>
        <tbody><?php foreach ($gifts as $gift): $rewards = json_decode($gift['items'], true); ?>
            <tr><td><strong><?= e($gift['code']) ?></strong></td><td>
                <?php if (is_array($rewards) && $rewards): ?>
                    <details><summary><?= e(count($rewards)) ?> ô quà</summary><ul class="gift-rewards">
                        <?php foreach ($rewards as $reward):
                            if (!is_array($reward) || !is_numeric($reward['id'] ?? null)) { continue; }
                            $itemId = (int)$reward['id'];
                            ?>
                            <li><?= e($itemNames[$itemId] ?? 'Vật phẩm #' . $itemId) ?> ×<?= e(number_text((int)($reward['quantity'] ?? 1))) ?></li>
                        <?php endforeach; ?>
                    </ul></details>
                <?php else: ?>—<?php endif; ?></td>
                <td><?= e($gift['redemptions']) ?></td><td><?= e(date_text($gift['expiry_time'])) ?></td>
                <td><span class="status <?= $gift['is_current'] ? 'good' : '' ?>"><?= $gift['is_current'] ? 'Còn hạn' : 'Hết hạn' ?></span></td>
                <td><?php if ($gift['is_current']): ?>
                    <form method="post" action="<?= e(admin_url('gifts')) ?>" data-confirm="Đặt giftcode này hết hạn?">
                        <?php post_action('expire-gift'); ?><input type="hidden" name="id" value="<?= e($gift['id']) ?>">
                        <button class="button ghost small danger-text" type="submit">Đặt hết hạn</button>
                    </form><?php else: ?>—<?php endif; ?></td></tr>
        <?php endforeach; ?></tbody>
    </table></div>
    <?php endif; ?>
</section>
<?php
}

function ops_page(): void
{
    $state = null;
    $error = '';
    try {
        $state = game_command('status', [], 2500);
    } catch (RemoteServiceError $failure) {
        $error = $failure->getMessage();
    }
    $ready = (bool)($state['running'] ?? false) && !(bool)($state['maintenance'] ?? false);
    heading('Máy chủ ' . game_server_name(), 'Trạng thái và thao tác trực tiếp trên tiến trình Java của NRO.');
    ?>
<?php if ($state): ?>
    <div class="metrics dashboard-metrics">
        <div><span>Tiến trình game</span><strong><?= $state['maintenance'] ? 'Bảo trì' : ($state['running'] ? 'Đang chạy' : 'Đang nạp') ?></strong>
            <?php if ($state['maintenance']): ?><small>Còn <?= e($state['seconds']) ?> giây</small><?php endif; ?></div>
        <div><span>Nhân vật online</span><strong><?= e(number_text($state['players'])) ?></strong></div>
        <div><span>Kết nối client</span><strong><?= e(number_text($state['sessions'])) ?></strong></div>
        <div><span>Heap Java đang dùng</span><strong><?= e(number_text($state['heapMiB'])) ?> <small>MiB</small></strong></div>
    </div>
<?php else: ?>
    <section class="panel">
        <?php empty_panel('Chưa nhận được trạng thái game', $error); ?>
        <div class="actions">
            <a class="button outline small" href="<?= e(admin_url('ops')) ?>">Kiểm tra lại</a>
            <a href="<?= e(admin_url('settings')) ?>">Xem cấu hình kết nối →</a>
        </div>
    </section>
<?php endif; ?>
<div class="admin-grid">
    <section class="panel">
        <div class="section-title"><h2>Thông báo trong game</h2></div>
        <form method="post" action="<?= e(admin_url('ops')) ?>" class="form-stack">
            <?php post_action('announce'); ?>
            <label>Nội dung <textarea name="message" maxlength="480" rows="3" required></textarea></label>
            <div class="actions"><button class="button gold" type="submit" <?= $ready ? '' : 'disabled' ?>>Gửi thông báo</button></div>
        </form>
    </section>
    <section class="panel">
        <div class="section-title"><h2>Dữ liệu máy chủ</h2></div>
        <p class="muted">Lưu dữ liệu game đang chạy hoặc cập nhật giftcode từ database.</p>
        <div class="actions">
            <form method="post" action="<?= e(admin_url('ops')) ?>"><?php post_action('save'); ?>
                <button class="button outline" type="submit" <?= $ready ? '' : 'disabled' ?>>Lưu dữ liệu</button></form>
            <form method="post" action="<?= e(admin_url('ops')) ?>"><?php post_action('gift_reload'); ?>
                <button class="button outline" type="submit" <?= $ready ? '' : 'disabled' ?>>Nạp lại giftcode</button></form>
        </div>
    </section>
    <section class="panel">
        <div class="section-title"><h2>Đếm ngược bảo trì</h2></div>
        <p class="muted">NRO thông báo cho người chơi, lưu dữ liệu rồi dừng tiến trình khi hết giờ.</p>
        <form method="post" action="<?= e(admin_url('ops')) ?>" class="form-stack"
            data-confirm="Bắt đầu đếm ngược bảo trì? Tiến trình NRO sẽ dừng khi hết giờ.">
            <?php post_action('maintenance'); ?>
            <label>Số phút <input type="number" name="minutes" min="1" max="120" value="5" required></label>
            <label>Lý do <textarea name="message" rows="2" maxlength="360" required></textarea></label>
            <div class="actions"><button class="button outline" type="submit" <?= $ready ? '' : 'disabled' ?>>Lên lịch bảo trì</button></div>
        </form>
    </section>
</div>
<?php
}
