<?php
require_once __DIR__ . '/connect.php';
require_once __DIR__ . '/functions.php';
require_page('materials');
if ($pdo === null) { exit(e($DB_ERROR)); }

$cats   = allowed_categories($pdo);
$catIds = array_map(fn($c) => (int)$c['id'], $cats);
$suppliers = $pdo->query('SELECT id, name, supplier_type FROM suppliers ORDER BY name')->fetchAll();

/* Stock changes in the Edit dialog: value => [direction, history reason] */
const ADJUST = [
    'receive'   => [ 1, 'Received from supplier'],
    'use'       => [-1, 'Used in production'],
    'fix_plus'  => [ 1, 'Stock adjustment'],
    'fix_minus' => [-1, 'Stock adjustment'],
];

/* The item must exist AND belong to a category this user may manage */
function owned_item(PDO $pdo, int $id, array $catIds): ?array {
    if ($id <= 0 || !$catIds) return null;
    $st = $pdo->prepare('SELECT * FROM raw_materials WHERE id = ?');
    $st->execute([$id]);
    $r = $st->fetch();
    return ($r && in_array((int)$r['category_id'], $catIds, true)) ? $r : null;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $action = $_POST['action'] ?? '';
    $id     = (int)($_POST['id'] ?? 0);
    try {
        if ($action === 'add' || $action === 'update') {
            $name   = trim($_POST['name'] ?? '');
            $catId  = (int)($_POST['category_id'] ?? 0);
            $unit   = trim($_POST['unit'] ?? '');
            $qty    = (float)($_POST['quantity'] ?? 0);
            $rl     = (float)($_POST['reorder_level'] ?? 0);
            $price  = (float)($_POST['unit_price'] ?? 0);
            $source = ($_POST['source'] ?? '') === 'Imported' ? 'Imported' : 'Local';
            $supId  = (int)($_POST['supplier_id'] ?? 0) ?: null;
            if ($name === '' || $unit === '' || !in_array($catId, $catIds, true)) throw new RuntimeException('Please fill in the name, category and unit.');
            if ($qty < 0 || $rl < 0 || $price < 0) throw new RuntimeException('Numbers cannot be negative.');

            if ($action === 'add') {
                if (!is_admin()) throw new RuntimeException('Only the admin can add new materials.');
                $pdo->beginTransaction();
                $st = $pdo->prepare('INSERT INTO raw_materials (name, category_id, unit, quantity, reorder_level, unit_price, source, supplier_id) VALUES (?,?,?,?,?,?,?,?)');
                $st->execute([$name, $catId, $unit, $qty, $rl, $price, $source, $supId]);
                if ($qty > 0) log_history($pdo, 'raw_material', (int)$pdo->lastInsertId(), $qty, 'Initial stock');
                $pdo->commit();
                flash_set('ok', "Added \"$name\".");
            } else {
                $old = owned_item($pdo, $id, $catIds);
                if (!$old) throw new RuntimeException('You cannot edit that item.');
                // Optional stock change, chosen in the same dialog
                $kind  = $_POST['kind'] ?? '';
                $amt   = (float)($_POST['amount'] ?? 0);
                $delta = 0.0;
                if ($kind !== '') {
                    if (!isset(ADJUST[$kind]) || $amt <= 0) throw new RuntimeException('Enter the amount for the stock change.');
                    [$dir, $reason] = ADJUST[$kind];
                    $delta = $dir * $amt;
                    if ((float)$old['quantity'] + $delta < 0) throw new RuntimeException('Not enough stock to remove that amount.');
                }
                $now = date('Y-m-d H:i:s');
                $pdo->beginTransaction();
                $st = $pdo->prepare('UPDATE raw_materials SET name=?, category_id=?, unit=?, quantity = quantity + ?, reorder_level=?, unit_price=?, source=?, supplier_id=?, last_updated=? WHERE id=?');
                $st->execute([$name, $catId, $unit, $delta, $rl, $price, $source, $supId, $now, $id]);
                if ($delta != 0) log_history($pdo, 'raw_material', $id, $delta, $reason);
                $pdo->commit();
                flash_set('ok', "Updated \"$name\"." . ($delta != 0 ? ' ' . ($delta > 0 ? 'Added ' : 'Removed ') . fmt_qty($amt) . ' ' . $unit . '.' : ''));
            }
        } elseif ($action === 'delete') {
            $item = owned_item($pdo, $id, $catIds);
            if (!$item) throw new RuntimeException('You cannot delete that item.');
            $pdo->prepare('DELETE FROM raw_materials WHERE id = ?')->execute([$id]);
            flash_set('ok', 'Deleted "' . $item['name'] . '".');
        }
    } catch (PDOException $ex) {   // must come before RuntimeException (PDOException extends it)
        if ($pdo->inTransaction()) $pdo->rollBack();
        flash_set('error', 'The database refused that change. The item may still be in use.');
    } catch (RuntimeException $ex) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        flash_set('error', $ex->getMessage());
    }
    header('Location: materials.php' . (isset($_GET['cat']) ? '?cat=' . (int)$_GET['cat'] : ''));
    exit;
}

/* ---- List ---- */
$catFilter = (int)($_GET['cat'] ?? 0);
$useIds = ($catFilter && in_array($catFilter, $catIds, true)) ? [$catFilter] : $catIds;
$items = [];
if ($useIds) {
    $in = implode(',', array_map('intval', $useIds));
    $items = $pdo->query("SELECT m.*, c.name AS cat_name, s.name AS sup_name
                          FROM raw_materials m
                          JOIN stock_categories c ON c.id = m.category_id
                          LEFT JOIN suppliers s ON s.id = m.supplier_id
                          WHERE m.category_id IN ($in)
                          ORDER BY (m.quantity / NULLIF(m.reorder_level,0)) ASC, m.name")->fetchAll();
}
$count = ['crit' => 0, 'low' => 0, 'ok' => 0];
foreach ($items as &$it) {
    [$it['_lbl'], $it['_cls']] = stock_status((float)$it['quantity'], (float)$it['reorder_level']);
    $count[$it['_cls']]++;
}
unset($it);

$page_title = 'Raw Materials'; $active = 'materials'; include __DIR__ . '/header.php';
?>
<div class="page-head">
  <div>
    <span class="label">Stock</span>
    <h1>Raw Materials</h1>
    <p>Current stock of <?= e(implode(', ', array_map('strtolower', array_column($cats, 'name')))) ?>.</p>
  </div>
  <?php if (is_admin()): ?><button class="btn btn-primary" type="button" data-open="itemDialog" data-mode="add">+ Add material</button><?php endif; ?>
</div>

<div class="kpis">
  <div class="kpi"><small>Items</small><strong><?= count($items) ?></strong></div>
  <div class="kpi crit"><small>Restock now</small><strong><?= $count['crit'] ?></strong></div>
  <div class="kpi low"><small>Running low</small><strong><?= $count['low'] ?></strong></div>
  <div class="kpi ok"><small>In stock</small><strong><?= $count['ok'] ?></strong></div>
</div>

<div class="toolbar">
  <?php if (count($cats) > 1): ?>
  <div class="tabs">
    <a href="materials.php" class="<?= !$catFilter ? 'active' : '' ?>">All</a>
    <?php foreach ($cats as $c): ?>
      <a href="materials.php?cat=<?= (int)$c['id'] ?>" class="<?= $catFilter === (int)$c['id'] ? 'active' : '' ?>"><?= e($c['name']) ?></a>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>
  <span class="grow"></span>
  <input type="search" id="searchBox" placeholder="Search materials" data-table="stockTable">
  <select id="statusFilter" data-table="stockTable">
    <option value="">All statuses</option><option value="crit">Restock now</option><option value="low">Running low</option><option value="ok">In stock</option>
  </select>
</div>

<div class="table-wrap">
  <table class="data" id="stockTable">
    <thead><tr><th>Material</th><th>Stock</th><th class="num-r">Reorder at</th><th>Status</th><th class="num-r">Price (BDT)</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($items as $it):
        $json = e(json_encode(['id' => (int)$it['id'], 'name' => $it['name'], 'category_id' => (int)$it['category_id'], 'unit' => $it['unit'], 'quantity' => (float)$it['quantity'], 'reorder_level' => (float)$it['reorder_level'], 'unit_price' => (float)$it['unit_price'], 'source' => $it['source'], 'supplier_id' => (int)$it['supplier_id']])); ?>
      <tr data-status="<?= e($it['_cls']) ?>">
        <td class="name"><?= e($it['name']) ?><span class="sub"><?= e($it['cat_name']) ?> · <?= e($it['source']) ?><?= $it['sup_name'] ? ' · ' . e($it['sup_name']) : '' ?></span></td>
        <td><strong><?= fmt_qty($it['quantity']) ?></strong> <?= e($it['unit']) ?>
          <div class="bar <?= e($it['_cls']) ?>"><i style="width:<?= stock_pct((float)$it['quantity'], (float)$it['reorder_level']) ?>%"></i></div></td>
        <td class="num-r"><?= fmt_qty($it['reorder_level']) ?> <?= e($it['unit']) ?></td>
        <td><span class="pill <?= e($it['_cls']) ?>"><?= e($it['_lbl']) ?></span></td>
        <td class="num-r"><?= fmt_qty($it['unit_price']) ?></td>
        <td><div class="actions">
          <button class="btn btn-outline btn-sm" type="button" data-open="itemDialog" data-mode="edit" data-item="<?= $json ?>">Edit</button>
          <form method="post" data-confirm="Delete <?= e($it["name"]) ?>? It will also be removed from the product material lists. This cannot be undone." style="margin:0">
            <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$it['id'] ?>">
            <button class="btn btn-danger btn-sm" type="submit">Delete</button>
          </form>
        </div></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <?php if (!$items): ?><div class="empty">No materials in this list yet.</div><?php endif; ?>
</div>

<!-- Add (admin) / Edit dialog: Edit also takes stock changes -->
<dialog id="itemDialog">
  <div class="dlg-head"><h3 data-title>Add material</h3><button class="dlg-x" type="button" data-close aria-label="Close">&times;</button></div>
  <form method="post" class="dlg-body">
    <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
    <input type="hidden" name="action" value="add">
    <input type="hidden" name="id" value="">
    <div class="dlg-stock" data-only="edit">
      <p class="dlg-note" data-summary></p>
      <div><label>Stock change</label>
        <select name="kind">
          <option value="">No change</option>
          <option value="receive">Received from supplier (+)</option>
          <option value="use">Used in production (&minus;)</option>
          <option value="fix_plus">Correction, add (+)</option>
          <option value="fix_minus">Correction, remove (&minus;)</option>
        </select></div>
      <div><label>Amount <span data-unit></span></label><input name="amount" type="number" step="0.01" min="0.01" placeholder="0"></div>
    </div>
    <div class="full"><label>Name</label><input name="name" required maxlength="100"></div>
    <div><label>Category</label>
      <select name="category_id" required>
        <?php foreach ($cats as $c): ?><option value="<?= (int)$c['id'] ?>"><?= e($c['name']) ?></option><?php endforeach; ?>
      </select></div>
    <div><label>Unit</label><input name="unit" required maxlength="15" placeholder="kg, pcs, m, L, cone"></div>
    <div data-only="add"><label>Quantity in stock</label><input name="quantity" type="number" step="0.01" min="0" value="0" required></div>
    <div><label>Reorder level</label><input name="reorder_level" type="number" step="0.01" min="0" value="0" required></div>
    <div><label>Unit price (BDT)</label><input name="unit_price" type="number" step="0.01" min="0" value="0" required></div>
    <div><label>Source</label><select name="source"><option>Local</option><option>Imported</option></select></div>
    <div class="full"><label>Supplier</label>
      <select name="supplier_id"><option value="0">No supplier</option>
        <?php foreach ($suppliers as $s): ?><option value="<?= (int)$s['id'] ?>"><?= e($s['name']) ?> (<?= e($s['supplier_type']) ?>)</option><?php endforeach; ?>
      </select></div>
    <div class="dlg-foot"><button class="btn btn-outline" type="button" data-close>Cancel</button><button class="btn btn-primary" type="submit">Save</button></div>
  </form>
</dialog>

<?php include __DIR__ . '/footer.php'; ?>
