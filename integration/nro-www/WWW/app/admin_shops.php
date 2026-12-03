<?php
declare(strict_types=1);

function npc_shop_names(): array
{
    return [
        'SHOP_BUNMA_OTHER' => 'Bulma · Vật phẩm',
        'SHOP_BUNMA_EQUIP' => 'Bulma · Trang bị',
        'SHOP_AMULET_OTHER' => 'Cửa hàng bùa',
        'SHOP_CLAN' => 'Cửa hàng bang hội',
    ];
}

function shop_currencies(): array
{
    return ['COIN'=>'Xu','COIN_LOCK'=>'Xu khóa','RUBY'=>'Ruby','DIAMOND'=>'Kim cương'];
}

function save_shop_offer(array $admin): void
{
    if (!game_table_available('nro_web_shop_offer')) {
        throw new InputError('Cửa hàng đang chờ cập nhật SQL.');
    }
    $shop = value($_POST, 'shop');
    $currency = value($_POST, 'currency');
    if (!isset(npc_shop_names()[$shop], shop_currencies()[$currency])) {
        throw new InputError('Chọn cửa hàng và đơn vị giá hợp lệ.');
    }
    $id = integer_input($_POST, 'item', 'Mã vật phẩm', 0, 32767);
    $price = integer_input($_POST, 'price', 'Giá bán', 1, 2147483647);
    $enabled = integer_input($_POST, 'enabled', 'Trạng thái', 0, 1);
    if (!row('SELECT id FROM rto_item_template WHERE id=? AND ' . BAG_ITEMS_FILTER, [$id])) {
        throw new InputError('Chọn vật phẩm có thể đưa vào cửa hàng.');
    }
    transaction(function () use ($id,$shop,$currency,$price,$enabled,$admin): void {
        sql('INSERT INTO nro_web_shop_offer (server_id,shop,item_id,currency,price,enabled) VALUES (?,?,?,?,?,?)
            ON DUPLICATE KEY UPDATE price=VALUES(price),enabled=VALUES(enabled)', [game_server_id(),$shop,$id,$currency,$price,$enabled]);
        audit($admin, 'shop-save', npc_shop_names()[$shop] . ' · #' . $id . ' · ' . $price . ' ' . shop_currencies()[$currency]);
    });
}

function reset_shop_offer(array $admin): void
{
    if (!game_table_available('nro_web_shop_offer')) {
        throw new InputError('Cửa hàng đang chờ cập nhật SQL.');
    }
    $id = integer_input($_POST, 'id', 'Mã dòng cấu hình', 1, 4294967295);
    transaction(function () use ($id,$admin): void {
        $deleted = sql('DELETE FROM nro_web_shop_offer WHERE id=? AND server_id=?', [$id,game_server_id()]);
        if ($deleted->rowCount() !== 1) {
            throw new InputError('Dòng cấu hình đã thay đổi.');
        }
        audit($admin, 'shop-reset', '#' . $id);
    });
}

function admin_shops_page(): void
{
    heading('Cửa hàng NPC', 'Thêm món, đổi giá hoặc ẩn món theo cửa hàng. Thay đổi được nạp khi khởi động lại SPARKS.');
    if (!game_table_available('nro_web_shop_offer')) {
        empty_panel('Cần cập nhật SQL', 'Nhập Database/06-NRO-NEW-WEBSITE.sql và cấp quyền web.');
        return;
    }
    $id = filter_var(value($_GET, 'id'), FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]) ?: null;
    $entry = $id === null ? null : row('SELECT id,shop,item_id,currency,price,enabled FROM nro_web_shop_offer
        WHERE id=? AND server_id=?', [$id,game_server_id()]);
    $item = filter_var(value($_GET, 'item'), FILTER_VALIDATE_INT, ['options'=>['min_range'=>0,'max_range'=>32767]]);
    $names = npc_shop_names();
    $coins = shop_currencies();
    $before = filter_var(value($_GET, 'before'), FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]) ?: 4294967296;
    $offers = rows('SELECT o.id,o.shop,o.currency,o.item_id,o.price,o.enabled,t.name FROM nro_web_shop_offer o
        LEFT JOIN rto_item_template t ON t.id=o.item_id WHERE o.server_id=? AND o.id<? ORDER BY o.id DESC LIMIT 51',
        [game_server_id(),$before]);
    $more = count($offers) > 50;
    $offers = array_slice($offers,0,50);
    ?>
<section class="panel">
    <div class="section-title"><h2><?= $entry ? 'Chỉnh cấu hình món' : 'Cấu hình món bán' ?></h2>
        <a href="<?= e(admin_url('catalog',['kind'=>'item'])) ?>">Tra mã vật phẩm →</a></div>
    <form action="<?= e(admin_url('shops', $entry ? ['id'=>$entry['id']] : [])) ?>" method="post" class="form-stack">
        <?php post_action('shop-save'); ?>
        <div class="form-grid">
            <label>Cửa hàng <select name="shop"><?php foreach ($names as $key=>$name): ?>
                <option value="<?= e($key) ?>" <?= ($entry['shop'] ?? '') === $key ? 'selected' : '' ?>><?= e($name) ?></option>
            <?php endforeach; ?></select></label>
            <label>Mã vật phẩm <input name="item" type="number" min="0" max="32767" value="<?= e($entry['item_id'] ?? ($item === false ? '' : $item)) ?>" required></label>
            <label>Đơn vị giá <select name="currency"><?php foreach ($coins as $key=>$label): ?>
                <option value="<?= e($key) ?>" <?= ($entry['currency'] ?? '') === $key ? 'selected' : '' ?>><?= e($label) ?></option>
            <?php endforeach; ?></select></label>
            <label>Giá bán <input name="price" type="number" min="1" max="2147483647" value="<?= e($entry['price'] ?? '') ?>" required></label>
            <label>Hiển thị <select name="enabled"><option value="1">Đang bán</option>
                <option value="0" <?= $entry && !$entry['enabled'] ? 'selected' : '' ?>>Ẩn món</option></select></label>
        </div>
        <div class="actions"><button type="submit" class="button gold">Lưu cấu hình</button>
            <?php if ($entry): ?><a href="<?= e(admin_url('shops')) ?>">Thêm cấu hình →</a><?php endif; ?></div>
    </form>
</section>
<section class="panel">
    <div class="section-title"><h2>Món đã cấu hình</h2></div>
    <?php if (!$offers): empty_panel('Chưa có món được cấu hình'); else: ?>
    <div class="table-wrap"><table>
        <thead><tr><th>Cửa hàng</th><th>Vật phẩm</th><th>Giá</th><th>Trạng thái</th><th>Thao tác</th></tr></thead>
        <tbody><?php foreach ($offers as $offer): ?>
            <tr><td><?= e($names[$offer['shop']] ?? $offer['shop']) ?></td>
                <td>#<?= e($offer['item_id']) ?> · <?= e($offer['name'] ?? '—') ?></td>
                <td><?= e(number_text($offer['price'])) ?> <?= e($coins[$offer['currency']] ?? $offer['currency']) ?></td>
                <td><?= $offer['enabled'] ? 'Đang bán' : 'Ẩn món' ?></td>
                <td><div class="actions">
                    <a class="button outline small" href="<?= e(admin_url('shops',['id'=>$offer['id']])) ?>">Sửa</a>
                    <form action="<?= e(admin_url('shops')) ?>" method="post" data-confirm="Bỏ cấu hình riêng của món này?">
                        <?php post_action('shop-reset'); ?><input type="hidden" name="id" value="<?= e($offer['id']) ?>">
                        <button type="submit" class="button ghost small">Bỏ cấu hình</button>
                    </form>
                </div></td></tr>
        <?php endforeach; ?></tbody>
    </table></div>
    <?php if ($more): ?><a class="button outline small" href="<?= e(admin_url('shops',['before'=>end($offers)['id']])) ?>">Trang tiếp →</a><?php endif; ?>
    <?php endif; ?>
</section>
<?php
}

function kick_character(array $admin): void
{
    $id = integer_input($_POST, 'id', 'Mã nhân vật', 1, 2147483647);
    $player = character_record($id);
    if (!$player || !$player['is_online']) {
        throw new InputError('Nhân vật hiện không online trên máy chủ.');
    }
    audit($admin, 'game-command', 'Ngắt kết nối · #' . $id);
    game_command('kick', ['player_id'=>$id]);
    audit($admin, 'game-confirmed', 'Ngắt kết nối · #' . $id);
}
