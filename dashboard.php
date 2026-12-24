<?php
require_once __DIR__ . '/connect.php';
require_once __DIR__ . '/functions.php';
require_page('dashboard');

if ($pdo === null) { exit(e($DB_ERROR)); }

$pages = accessible_pages();
$area  = $_SESSION['section_area'] ?? null;
$attention = [];   // items needing restock, most urgent first
$kpi = ['items' => 0, 'crit' => 0, 'low' => 0, 'ok' => 0];

/* Raw materials (admin sees all, a raw-material employee sees only their categories) */
if (in_array('materials', $pages, true)) {
    $cats = allowed_categories($pdo);
    $ids  = array_map(fn($c) => (int)$c['id'], $cats) ?: [0];
    $in   = implode(',', $ids);
    $rows = $pdo->query("SELECT m.id, m.name, c.name AS cat, m.quantity AS qty, m.reorder_level AS rl, m.unit
                         FROM raw_materials m JOIN stock_categories c ON c.id = m.category_id
                         WHERE m.category_id IN ($in)")->fetchAll();
    foreach ($rows as $r) {
        [$lbl, $cls] = stock_status((float)$r['qty'], (float)$r['rl']);
        $kpi['items']++; $kpi[$cls]++;
        if ($cls !== 'ok') $attention[] = ['kind' => 'Raw material', 'name' => $r['name'], 'sub' => $r['cat'], 'qty' => fmt_qty($r['qty']) . ' ' . $r['unit'], 'rl' => fmt_qty($r['rl']), 'lbl' => $lbl, 'cls' => $cls, 'ratio' => $r['rl'] > 0 ? $r['qty'] / $r['rl'] : 9, 'href' => 'materials.php'];
    }
}
/* Finished products: pieces by order (Finishing & Packing) */
$fin = ['orders' => [], 'to_ship' => 0, 'shipped' => 0];
$finToShip = [];
if (in_array('products', $pages, true)) {
    foreach (finished_lines($pdo) as $l) {
        if ($l['shipped']) { $fin['shipped'] += (int)$l['quantity']; continue; }
        $fin['to_ship'] += (int)$l['quantity'];
        $fin['orders'][$l['order_id']] = true;
        if (count($finToShip) < 8) $finToShip[] = $l;
    }
}
usort($attention, fn($a, $b) => $a['ratio'] <=> $b['ratio']);
$attention = array_slice($attention, 0, 10);

/* Orders (admin and the Shipping section) */
$ordKpi = ['open' => 0, 'soon' => 0, 'short' => 0];
$dueSoon = [];
if (in_array('orders', $pages, true)) {
    $short = orders_short_on_materials($pdo);
    $ordKpi['short'] = count($short);
    $open = $pdo->query("SELECT id, order_no, buyer_company, status, deadline, shipping_method FROM orders WHERE status <> 'Delivered' ORDER BY deadline ASC")->fetchAll();
    $ordKpi['open'] = count($open);
    foreach ($open as $o) {
        $o['dl'] = days_left($o['deadline']);
        $o['short'] = isset($short[(int)$o['id']]);
        if ($o['status'] !== 'Shipped' && $o['dl'] <= 7) $ordKpi['soon']++;
        if (count($dueSoon) < 6) $dueSoon[] = $o;
    }
}

$page_title = 'Dashboard'; $active = 'dashboard'; include __DIR__ . '/header.php';
?>
<div class="page-head">
  <div>
    <span class="label"><?= e($_SESSION['full_name']) ?></span>
    <h1>Welcome back</h1>
    <?php if (is_admin()): ?><p>A quick look at everything that needs attention. The Admin Stats page has the full picture.</p><?php endif; ?>
  </div>
</div>

<?php if ($kpi['items'] > 0): ?>
<div class="kpis">
  <div class="kpi"><small>Items tracked</small><strong><?= $kpi['items'] ?></strong></div>
  <div class="kpi crit"><small>Restock now</small><strong><?= $kpi['crit'] ?></strong></div>
  <div class="kpi low"><small>Running low</small><strong><?= $kpi['low'] ?></strong></div>
  <div class="kpi ok"><small>In stock</small><strong><?= $kpi['ok'] ?></strong></div>
</div>

<div class="quick" style="--cols:<?= max(1, count($pages) - 1) ?>">
  <?php if (in_array('admin', $pages, true)): ?>
    <a href="admin.php"><span class="label">Admin</span><h3>Admin Stats</h3><p>Totals, alerts and restock forecast.</p></a>
  <?php endif; ?>
  <?php if (in_array('orders', $pages, true)): ?>
    <a href="orders.php"><span class="label">Orders</span><h3>Orders and History</h3><p>Open orders, deadlines and past deliveries.</p></a>
  <?php endif; ?>
  <?php if (in_array('materials', $pages, true)): ?>
    <a href="materials.php"><span class="label">Stock</span><h3>Raw Materials</h3><p>View and update materials and their stock.</p></a>
  <?php endif; ?>
  <?php if (in_array('products', $pages, true)): ?>
    <a href="products.php"><span class="label">Finishing</span><h3>Finished Products</h3><p>Finished pieces by order, shipped or to be shipped.</p></a>
  <?php endif; ?>
</div>

<div class="panel">
  <div class="panel-head"><h2>Needs attention</h2><span class="label"><?= count($attention) ?> shown</span></div>
  <?php if (!$attention): ?>
    <div class="empty">Everything is comfortably in stock.</div>
  <?php else: ?>
  <div class="table-wrap" style="border:0">
    <table class="data">
      <thead><tr><th>Item</th><th>Type</th><th class="num-r">In stock</th><th class="num-r">Reorder level</th><th>Status</th></tr></thead>
      <tbody>
      <?php foreach ($attention as $a): ?>
        <tr>
          <td class="name"><a href="<?= e($a['href']) ?>"><?= e($a['name']) ?></a><span class="sub"><?= e($a['sub']) ?></span></td>
          <td><?= e($a['kind']) ?></td>
          <td class="num-r"><?= e($a['qty']) ?></td>
          <td class="num-r"><?= e($a['rl']) ?></td>
          <td><span class="pill <?= e($a['cls']) ?>"><?= e($a['lbl']) ?></span></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php endif; ?>
</div>
<?php elseif (in_array('products', $pages, true)): ?>
<div class="kpis kpis-3">
  <div class="kpi"><small>Orders to be shipped</small><strong><?= count($fin['orders']) ?></strong></div>
  <div class="kpi low"><small>Pieces to be shipped</small><strong><?= number_format($fin['to_ship']) ?></strong></div>
  <div class="kpi ok"><small>Pieces shipped</small><strong><?= number_format($fin['shipped']) ?></strong></div>
</div>

<div class="quick" style="--cols:1">
  <a href="products.php"><span class="label">Finishing</span><h3>Finished Products</h3><p>Finished pieces by order, shipped or to be shipped.</p></a>
</div>

<div class="panel">
  <div class="panel-head"><h2>To be shipped</h2><a class="label" href="products.php">View all &rarr;</a></div>
  <?php if (!$finToShip): ?>
    <div class="empty">Nothing waiting to be shipped.</div>
  <?php else: ?>
  <div class="table-wrap" style="border:0">
    <table class="data">
      <thead><tr><th>Product</th><th class="num-r">Pieces</th><th>Order no.</th><th>Status</th></tr></thead>
      <tbody>
      <?php foreach ($finToShip as $l): ?>
        <tr>
          <td class="name"><?= e($l['name']) ?><span class="sub"><?= e($l['sku']) ?> · <?= e($l['product_type']) ?></span></td>
          <td class="num-r"><strong><?= number_format((int)$l['quantity']) ?></strong> pcs</td>
          <td class="name"><?= e($l['order_no']) ?><span class="sub"><?= e($l['buyer_company']) ?></span></td>
          <td><span class="pill low">To be shipped</span></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php endif; ?>
</div>
<?php elseif (!in_array('orders', $pages, true)): ?>
<div class="panel"><div class="empty">No stock is assigned to your section yet.</div></div>
<?php endif; ?>

<?php if (in_array('orders', $pages, true)): ?>
<?php if ($kpi['items'] === 0): ?>
<div class="kpis" style="grid-template-columns:repeat(3,1fr)">
  <div class="kpi"><small>Open orders</small><strong><?= $ordKpi['open'] ?></strong></div>
  <div class="kpi low"><small>Due within 7 days</small><strong><?= $ordKpi['soon'] ?></strong></div>
  <div class="kpi crit"><small>Short on materials</small><strong><?= $ordKpi['short'] ?></strong></div>
</div>
<div class="quick" style="--cols:1">
  <a href="orders.php"><span class="label">Orders</span><h3>Orders and History</h3><p>Open orders, deadlines and past deliveries.</p></a>
</div>
<?php endif; ?>
<div class="panel">
  <div class="panel-head"><h2>Orders by deadline</h2><a class="label" href="orders.php">View all &rarr;</a></div>
  <?php if (!$dueSoon): ?><div class="empty">No open orders.</div><?php else: ?>
  <div class="table-wrap" style="border:0">
    <table class="data">
      <thead><tr><th>Order</th><th>Buyer</th><th>Deadline</th><th>Status</th></tr></thead>
      <tbody>
      <?php foreach ($dueSoon as $o): ?>
        <tr>
          <td class="name"><a href="order.php?id=<?= (int)$o['id'] ?>"><?= e($o['order_no']) ?></a><span class="sub"><?= e($o['shipping_method']) ?> freight</span></td>
          <td><?= e($o['buyer_company']) ?></td>
          <td><?= e(date('d M Y', strtotime($o['deadline']))) ?>
            <?php if ($o['status'] !== 'Shipped'): ?><span class="sub" style="font-weight:700;color:<?= $o['dl'] < 0 ? 'var(--crit)' : ($o['dl'] <= 7 ? 'var(--low)' : 'var(--muted)') ?>"><?= $o['dl'] < 0 ? 'Overdue by ' . abs($o['dl']) . ' d' : ($o['dl'] === 0 ? 'Due today' : $o['dl'] . ' d left') ?></span><?php endif; ?></td>
          <td><span class="pill <?= order_pill($o['status']) ?>"><?= e($o['status']) ?></span>
            <?php if ($o['short']): ?> <span class="pill crit">Materials short</span><?php endif; ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php endif; ?>
</div>
<?php endif; ?>
<?php include __DIR__ . '/footer.php'; ?>
