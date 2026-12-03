<?php
declare(strict_types=1);

function catalog_sections(): array
{
    return [
        'item' => ['Vật phẩm', 'rto_item_template', [
            'name'=>['Tên',255], 'description'=>['Mô tả',255],
            'level_require'=>['Cấp yêu cầu',0,2147483647], 'max_quantity'=>['Số lượng tối đa',1,2147483647],
            'is_up'=>['Cho phép nâng cấp',0,1],
        ], ['type'=>'Loại','gender'=>'Hành tinh','icon_id'=>'Mã ảnh']],
        'map' => ['Bản đồ', 'rto_map_template', [
            'name'=>['Tên bản đồ',30], 'min_zone'=>['Số khu tối thiểu',1,127],
            'max_zone'=>['Số khu tối đa',1,127], 'max_player'=>['Số người mỗi khu',1,32767],
        ], ['type'=>'Loại bản đồ','planet'=>'Hành tinh']],
        'monster' => ['Quái', 'rto_monster_template', [
            'name'=>['Tên quái',255], 'hp'=>['HP',1,PHP_INT_MAX], 'level'=>['Cấp',0,32767],
            'damage'=>['Sát thương',0,2147483647],
        ], ['type_move'=>'Di chuyển']],
        'boss' => ['Boss', 'rto_boss_template', [
            'name'=>['Tên Boss',255], 'hp'=>['HP',1,PHP_INT_MAX], 'level'=>['Cấp',0,32767],
            'damage'=>['Sát thương',0,2147483647], 'is_auto_respawn'=>['Tự hồi sinh',0,1],
        ], []],
        'intrinsic' => ['Nội tại', 'rto_intrinsic_template', [
            'name'=>['Tên nội tại',255], 'min'=>['Chỉ số thấp nhất',0,2147483647],
            'max'=>['Chỉ số cao nhất',0,2147483647], 'price_coin'=>['Giá xu',0,2147483647],
            'price_diamond'=>['Giá kim cương',0,2147483647],
        ], ['gender'=>'Hành tinh','skill_template_id'=>'Mã kỹ năng','icon'=>'Mã ảnh']],
        'level' => ['Mốc cấp', 'rto_level', [], ['name'=>'Tên','power'=>'Sức mạnh tối thiểu']],
    ];
}

function catalog_tab(string $value): string
{
    return array_key_exists($value, catalog_sections()) ? $value : 'item';
}

function catalog_columns(array $fields, array $extra): string
{
    return implode(',', array_map(static fn(string $column): string => '`' . $column . '`',
        array_unique(['id','name',...array_keys($fields),...array_keys($extra)])));
}

function catalog_save(array $admin): void
{
    $kind = value($_POST, 'kind');
    if (!isset(catalog_sections()[$kind])) {
        throw new InputError('Chọn đúng loại dữ liệu.');
    }
    [$title,$table,$fields] = catalog_sections()[$kind];
    if (!$fields || !game_table_available($table)) {
        throw new InputError('Mục dữ liệu này đang ở chế độ tra cứu.');
    }
    $id = integer_input($_POST, 'id', 'Mã bản ghi', 0, 2147483647);
    $params = [];
    foreach ($fields as $column => $rule) {
        if (count($rule) > 2) {
            $params[$column] = integer_input($_POST, $column, $rule[0], $rule[1], $rule[2]);
            continue;
        }
        $text = text_input($_POST, $column, $rule[0], $rule[1] * 4, $column !== 'description');
        if (preg_match('/\A.{0,' . $rule[1] . '}\z/us', $text) !== 1) {
            throw new InputError($rule[0] . ' dài quá ' . $rule[1] . ' ký tự.');
        }
        $params[$column] = $text;
    }
    if (($kind === 'map' && $params['min_zone'] > $params['max_zone'])
        || ($kind === 'intrinsic' && $params['min'] > $params['max'])) {
        throw new InputError('Giá trị thấp nhất cần nhỏ hơn hoặc bằng giá trị cao nhất.');
    }
    $assignments = implode(',', array_map(static fn(string $column): string => '`' . $column . '`=?', array_keys($fields)));
    transaction(function () use ($id,$table,$title,$assignments,$params,$admin): void {
        if (!row("SELECT id FROM $table WHERE id=? FOR UPDATE", [$id])) {
            throw new InputError('Bản ghi đã thay đổi.');
        }
        audit($admin, 'catalog-save', $title . ' #' . $id);
        sql("UPDATE $table SET $assignments WHERE id=?", [...array_values($params),$id]);
    });
}

function catalog_item_option(array $admin, bool $remove): void
{
    $item = integer_input($_POST, 'id', 'Mã vật phẩm', 0, 2147483647);
    $id = value($_POST, 'option_row') === '' ? null
        : integer_input($_POST, 'option_row', 'Mã tùy chọn', 1, 2147483647);
    $option = $remove ? null : integer_input($_POST, 'option_id', 'Mã thuộc tính', 0, 32767);
    $param = $remove ? null : integer_input($_POST, 'param', 'Giá trị', -2147483648, 2147483647);
    transaction(function () use ($item,$id,$option,$param,$remove,$admin): void {
        if (!row('SELECT id FROM rto_item_template WHERE id=? FOR UPDATE', [$item])) {
            throw new InputError('Không tìm thấy vật phẩm.');
        }
        if ($id !== null && !row('SELECT id FROM rto_item_option WHERE id=? AND template_id=? FOR UPDATE', [$id,$item])) {
            throw new InputError('Tùy chọn đã thay đổi.');
        }
        if ($remove) {
            if ($id === null) {
                throw new InputError('Chọn thuộc tính cần xóa.');
            }
            sql('DELETE FROM rto_item_option WHERE id=? AND template_id=?', [$id,$item]);
        } elseif (!row('SELECT id FROM rto_item_option_template WHERE id=?', [$option])) {
            throw new InputError('Chọn mã thuộc tính có trong game.');
        } elseif ($id === null) {
            if (row('SELECT id FROM rto_item_option WHERE template_id=? AND option_id=?', [$item,$option])) {
                throw new InputError('Vật phẩm đã có thuộc tính này. Hãy sửa dòng hiện có.');
            }
            sql('INSERT INTO rto_item_option (template_id,option_id,param) VALUES (?,?,?)', [$item,$option,$param]);
        } else {
            sql('UPDATE rto_item_option SET option_id=?,param=? WHERE id=? AND template_id=?', [$option,$param,$id,$item]);
        }
        audit($admin, $remove ? 'catalog-option-remove' : 'catalog-option-save', 'Vật phẩm #' . $item . ' · #' . ($id ?? $option));
    });
}

function admin_catalog_page(): void
{
    $catalog = catalog_sections();
    $kind = catalog_tab(value($_GET, 'kind'));
    [$title,$table,$fields,$extra] = $catalog[$kind];
    heading('Dữ liệu game', 'Cấu hình mẫu game có hiệu lực khi khởi động lại NRO.');
    ?>
<nav class="filter-tabs" aria-label="Danh mục dữ liệu">
    <?php foreach ($catalog as $type => $section): ?>
        <a class="button <?= $type === $kind ? 'gold' : 'outline' ?> small" href="<?= e(admin_url('catalog', ['kind'=>$type])) ?>"
            <?= $type === $kind ? 'aria-current="page"' : '' ?>><?= e($section[0]) ?></a>
    <?php endforeach; ?>
</nav>
<?php
    if (!game_table_available($table)) {
        empty_panel('Chưa đọc được dữ liệu', 'Kiểm tra quyền SQL của website theo hướng dẫn.');
        return;
    }
    $columns = catalog_columns($fields, $extra);
    $rawId = value($_GET, 'id');
    $candidate = filter_var($rawId, FILTER_VALIDATE_INT, ['options'=>['min_range'=>0,'max_range'=>2147483647]]);
    $record = $candidate === false ? null : row("SELECT $columns FROM $table WHERE id=?", [$candidate]);
    $search = trim(value($_GET, 'q'));
    if (strlen($search) > 100 || preg_match('//u', $search) !== 1) {
        $search = '';
    }
    if ($record) {
        catalog_record_form($kind, $record, $fields, $extra);
        if ($kind === 'item' && game_table_available('rto_item_option') && game_table_available('rto_item_option_template')) {
            catalog_item_options($record);
        }
        if ($kind === 'map') {
            catalog_map_contents((int)$record['id']);
        }
        return;
    }
    $after = filter_var(value($_GET, 'after'), FILTER_VALIDATE_INT);
    $where = 'id>?';
    $args = [$after === false ? -1 : $after];
    if ($search !== '') {
        $where .= " AND (id=? OR name LIKE ? ESCAPE '!')";
        $args[] = filter_var($search, FILTER_VALIDATE_INT) === false ? -1 : (int)$search;
        $args[] = '%' . strtr($search, ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
    }
    $list = rows("SELECT $columns FROM $table WHERE $where ORDER BY id LIMIT 51", $args);
    $more = count($list) > 50;
    $list = array_slice($list, 0, 50);
    ?>
<section class="panel">
    <div class="section-title"><h2><?= e($title) ?></h2></div>
    <form method="get" action="<?= e(admin_url()) ?>" class="search-form">
        <input type="hidden" name="tab" value="catalog"><input type="hidden" name="kind" value="<?= e($kind) ?>">
        <label>Tên hoặc mã <input type="search" name="q" value="<?= e($search) ?>" maxlength="80"></label>
        <button class="button outline" type="submit">Tìm</button>
    </form>
    <?php if (!$list): empty_panel('Chưa có kết quả'); else: ?>
    <div class="table-wrap"><table>
        <thead><tr><th>Mã</th><th>Tên</th><?php foreach ($extra as $column=>$label): if ($column === 'name') continue; ?><th><?= e($label) ?></th><?php endforeach; ?><th>Thao tác</th></tr></thead>
        <tbody><?php foreach ($list as $entry): ?>
            <tr><td><?= e($entry['id']) ?></td><td><?= e($entry['name']) ?></td>
                <?php foreach ($extra as $column=>$label): if ($column === 'name') continue; ?><td><?= e($entry[$column]) ?></td><?php endforeach; ?>
                <td><a class="button outline small" href="<?= e(admin_url('catalog', ['kind'=>$kind,'id'=>$entry['id']])) ?>">Mở</a></td></tr>
        <?php endforeach; ?></tbody>
    </table></div>
    <?php if ($more): ?><a class="button outline small" href="<?= e(admin_url('catalog', ['kind'=>$kind,'q'=>$search,'after'=>end($list)['id']])) ?>">Trang tiếp →</a><?php endif; ?>
    <?php endif; ?>
</section>
<?php
}

function catalog_record_form(string $kind, array $record, array $fields, array $extra): void
{
    ?>
<section class="panel">
    <div class="section-title"><h2>#<?= e($record['id']) ?> · <?= e($record['name']) ?></h2>
        <a href="<?= e(admin_url('catalog',['kind'=>$kind])) ?>">Danh sách →</a></div>
    <?php if ($extra): ?><dl class="details-list"><?php foreach ($extra as $column=>$label): ?>
        <div><dt><?= e($label) ?></dt><dd><?= e($record[$column]) ?></dd></div>
    <?php endforeach; ?></dl><?php endif; ?>
    <?php if ($fields): ?>
    <form class="form-stack" method="post" action="<?= e(admin_url('catalog',['kind'=>$kind,'id'=>$record['id']])) ?>" data-confirm="Lưu thay đổi dữ liệu này?">
        <?php post_action('catalog-save'); ?>
        <input type="hidden" name="kind" value="<?= e($kind) ?>">
        <input type="hidden" name="id" value="<?= e($record['id']) ?>">
        <div class="form-grid">
        <?php foreach ($fields as $column=>$rule): ?>
            <label><?= e($rule[0]) ?>
            <?php if (count($rule) === 2): ?>
                <input name="<?= e($column) ?>" value="<?= e($record[$column]) ?>" maxlength="<?= e($rule[1]) ?>" <?= $column === 'description' ? '' : 'required' ?>>
            <?php elseif ($rule[1] === 0 && $rule[2] === 1): ?>
                <select name="<?= e($column) ?>"><option value="1" <?= (int)$record[$column] === 1 ? 'selected' : '' ?>>Có</option>
                    <option value="0" <?= (int)$record[$column] === 0 ? 'selected' : '' ?>>Không</option></select>
            <?php else: ?>
                <input name="<?= e($column) ?>" type="<?= $rule[2] > 9007199254740991 ? 'text' : 'number' ?>" inputmode="numeric"
                    min="<?= e($rule[1]) ?>" max="<?= e($rule[2]) ?>" step="1" value="<?= e($record[$column]) ?>" required>
            <?php endif; ?>
            </label>
        <?php endforeach; ?>
        </div>
        <div class="actions"><button type="submit" class="button gold">Lưu cấu hình</button></div>
    </form>
    <?php endif; ?>
</section>
<?php
}

function catalog_item_options(array $item): void
{
    $params = rows('SELECT o.id,o.option_id,o.param,t.name AS option_name FROM rto_item_option o
        JOIN rto_item_option_template t ON t.id=o.option_id WHERE o.template_id=? ORDER BY o.id', [$item['id']]);
    $templates = rows('SELECT id,name FROM rto_item_option_template ORDER BY id');
    $page = admin_url('catalog', ['kind'=>'item','id'=>$item['id']]);
    ?>
<section class="panel">
    <div class="section-title"><h2>Thuộc tính mặc định</h2></div>
    <p class="muted">Ký hiệu # trong tên thuộc tính là vị trí hiển thị giá trị. Tên có % hiển thị theo phần trăm.</p>
    <datalist id="item-option-index"><?php foreach ($templates as $template): ?>
        <option value="<?= e($template['id']) ?>" label="<?= e($template['name']) ?>"></option>
    <?php endforeach; ?></datalist>
    <?php foreach ($params as $entry): ?>
        <details class="catalog-details">
            <summary>#<?= e($entry['option_id']) ?> · <?= e(str_replace('#',(string)$entry['param'],$entry['option_name'])) ?></summary>
            <?php catalog_option_form($page, $item['id'], $entry); ?>
            <form method="post" action="<?= e($page) ?>" data-confirm="Xóa thuộc tính mặc định này?">
                <?php post_action('catalog-option-remove'); ?>
                <input type="hidden" name="id" value="<?= e($item['id']) ?>"><input type="hidden" name="option_row" value="<?= e($entry['id']) ?>">
                <button class="button ghost small danger-text" type="submit">Xóa thuộc tính</button>
            </form>
        </details>
    <?php endforeach; ?>
    <details class="catalog-details"><summary>Thêm thuộc tính có sẵn</summary><?php catalog_option_form($page, $item['id']); ?></details>
</section>
<?php
}

function catalog_option_form(string $page, int|string $id, ?array $entry = null): void
{
    ?>
<form class="form-stack catalog-edit" method="post" action="<?= e($page) ?>" data-option-form>
    <?php post_action('catalog-option-save'); ?>
    <input type="hidden" name="id" value="<?= e($id) ?>">
    <?php if ($entry): ?><input type="hidden" name="option_row" value="<?= e($entry['id']) ?>"><?php endif; ?>
    <div class="form-grid">
        <label>Mã thuộc tính <input name="option_id" list="item-option-index" inputmode="numeric" value="<?= e($entry['option_id'] ?? '') ?>" required></label>
        <label>Giá trị <input name="param" type="number" min="-2147483648" max="2147483647" value="<?= e($entry['param'] ?? '') ?>" required></label>
    </div>
    <output class="muted" aria-live="polite" data-option-preview></output>
    <div class="actions page-actions"><button class="button gold small" type="submit">Lưu thuộc tính</button></div>
</form>
<?php
}

function catalog_map_contents(int $id): void
{
    if (!game_table_available('rto_map_monster') || !game_table_available('rto_map_npc')) {
        return;
    }
    $monsters = rows('SELECT t.id,t.name,COUNT(*) AS total FROM rto_map_monster m JOIN rto_monster_template t ON t.id=m.monster_id
        WHERE m.map_id=? GROUP BY t.id,t.name ORDER BY t.id', [$id]);
    $npcs = rows('SELECT t.id,t.name,m.x,m.y FROM rto_map_npc m JOIN rto_npc_template t ON t.id=m.npc_id
        WHERE m.map_id=? ORDER BY m.id', [$id]);
    ?>
<div class="admin-grid">
    <section class="panel"><div class="section-title"><h2>Quái trên bản đồ</h2></div>
        <?php if (!$monsters): empty_panel('Chưa có quái'); endif; ?>
        <ul class="entry-list"><?php foreach ($monsters as $m): ?>
            <li><a href="<?= e(admin_url('catalog',['kind'=>'monster','id'=>$m['id']])) ?>"><?= e($m['name']) ?></a><span>×<?= e($m['total']) ?></span></li>
        <?php endforeach; ?></ul>
    </section>
    <section class="panel"><div class="section-title"><h2>NPC</h2></div>
        <?php if (!$npcs): empty_panel('Chưa có NPC'); endif; ?>
        <ul class="entry-list"><?php foreach ($npcs as $npc): ?>
            <li><span><?= e($npc['name']) ?></span><small><?= e($npc['x']) ?>, <?= e($npc['y']) ?></small></li>
        <?php endforeach; ?></ul>
    </section>
</div>
<?php
}

function admin_trade_page(): void
{
    heading('Giao dịch giữa nhân vật', 'Tra cứu lịch sử trao đổi trong game.');
    if (!game_table_available('rto_history_trade')) {
        empty_panel('Chưa đọc được lịch sử giao dịch', 'Kiểm tra quyền SQL theo hướng dẫn.');
        return;
    }
    $id = filter_var(value($_GET, 'player'), FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]) ?: null;
    $before = filter_var(value($_GET, 'before'), FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]) ?: null;
    $filter = 'h.server=?';
    $params = [game_server_id()];
    if ($id !== null) {
        $filter .= ' AND (h.player_id=? OR h.target_id=?)';
        array_push($params,$id,$id);
    }
    if ($before !== null) {
        $filter .= ' AND h.id<?';
        $params[] = $before;
    }
    $list = rows('SELECT h.id,h.player_id,p.name,h.target_id,h.target_name,h.type,h.item_receive,h.item_send,
        h.xu_receive,h.xu_send,h.map_id,h.zone_id,h.create_time FROM rto_history_trade h
        LEFT JOIN rto_player p ON p.id=h.player_id AND p.server=h.server WHERE ' . $filter . ' ORDER BY h.id DESC LIMIT 26', $params);
    $more = count($list)>25;
    $list = array_slice($list,0,25);
    ?>
<section class="panel">
    <form class="search-form" method="get" action="<?= e(admin_url()) ?>">
        <input type="hidden" name="tab" value="trade">
        <label>ID nhân vật <input type="number" name="player" min="1" value="<?= e($id ?? '') ?>"></label>
        <button class="button outline" type="submit">Tìm giao dịch</button>
    </form>
    <?php if (!$list): empty_panel('Chưa có giao dịch phù hợp'); else: ?>
    <div class="table-wrap"><table>
        <thead><tr><th>Giao dịch</th><th>Nhân vật</th><th>Đối tác</th><th>Xu gửi / nhận</th><th>Vật phẩm</th></tr></thead>
        <tbody><?php foreach ($list as $entry): ?>
            <tr><td>#<?= e($entry['id']) ?> · <?= e($entry['type']) ?><small><?= e(date_text($entry['create_time'])) ?></small></td>
                <td><?= e($entry['name'] ?? '#' . $entry['player_id']) ?></td><td><?= e($entry['target_name']) ?></td>
                <td><?= e(number_text($entry['xu_send'])) ?> / <?= e(number_text($entry['xu_receive'])) ?></td>
                <td><details class="catalog-details"><summary>Xem dữ liệu</summary>
                    <small>Bản đồ #<?= e($entry['map_id']) ?> · Khu <?= e($entry['zone_id']) ?></small>
                    <small>Vật phẩm gửi</small><pre><?= e($entry['item_send']) ?></pre>
                    <small>Vật phẩm nhận</small><pre><?= e($entry['item_receive']) ?></pre>
                </details></td></tr>
        <?php endforeach; ?></tbody>
    </table></div>
    <?php if ($more): ?><a class="button outline small" href="<?= e(admin_url('trade',['player'=>$id,'before'=>end($list)['id']])) ?>">Giao dịch cũ hơn →</a><?php endif; ?>
    <?php endif; ?>
</section>
<?php
}
