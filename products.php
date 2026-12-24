<?php
/*
 * products.php - Finished Products (Finishing & Packing).
 * Finished pieces listed by order: how many pieces, which order they belong to,
 * and whether that order has shipped yet. Read-only: the status follows the
 * order (Completed = To be shipped, Shipped / Delivered = Shipped).
 */
require_once __DIR__ . '/connect.php';
require_once __DIR__ . '/functions.php';
require_page('products');
if ($pdo === null) { exit(e($DB_ERROR)); }

const TYPES = ['Sweater', 'Hoodie', 'Jacket', 'Full Sleeve'];

$typeFilter = in_array($_GET['type'] ?? '', TYPES, true) ? $_GET['type'] : '';
$lines = finished_lines($pdo, $typeFilter);

$toShipOrders = [];
$pcs = ['to_ship' => 0, 'shipped' => 0];
foreach ($lines as $l) {
    if ($l['shipped']) { $pcs['shipped'] += (int)$l['quantity']; }
    else { $pcs['to_ship'] += (int)$l['quantity']; $toShipOrders[$l['order_id']] = true; }
}
$canOpenOrders = in_array('orders', accessible_pages(), true);

$page_title = 'Finished Products'; $active = 'products'; include __DIR__ . '/header.php';
?>
<div class="page-head">
  <div>
    <span class="label">Finishing &amp; Packing</span>
    <h1>Finished Products</h1>
    <p>Finished pieces for each order, and whether they have been shipped yet.</p>
  </div>
</div>

<div class="kpis kpis-3">
  <div class="kpi"><small>Orders to be shipped</small><strong><?= count($toShipOrders) ?></strong></div>
  <div class="kpi low"><small>Pieces to be shipped</small><strong><?= number_format($pcs['to_ship']) ?></strong></div>
  <div class="kpi ok"><small>Pieces shipped</small><strong><?= number_format($pcs['shipped']) ?></strong></div>
</div>

<div class="toolbar">
  <div class="tabs">
    <a href="products.php" class="<?= !$typeFilter ? 'active' : '' ?>">All</a>
    <?php foreach (TYPES as $t): ?><a href="products.php?type=<?= urlencode($t) ?>" class="<?= $typeFilter === $t ? 'active' : '' ?>"><?= e($t) ?></a><?php endforeach; ?>
  </div>
  <span class="grow"></span>
  <input type="search" id="searchBox" placeholder="Search product or order no." data-table="stockTable">
  <select id="statusFilter" data-table="stockTable">
    <option value="">All statuses</option><option value="to-ship">To be shipped</option><option value="shipped">Shipped</option>
  </select>
</div>

<div class="table-wrap">
  <table class="data" id="stockTable">
    <thead><tr><th>Product</th><th class="num-r">Pieces</th><th>Order no.</th><th>Status</th></tr></thead>
    <tbody>
    <?php foreach ($lines as $l): ?>
      <tr data-status="<?= $l['shipped'] ? 'shipped' : 'to-ship' ?>">
        <td class="name"><?= e($l['name']) ?><span class="sub"><?= e($l['sku']) ?> · <?= e($l['product_type']) ?></span></td>
        <td class="num-r"><strong><?= number_format((int)$l['quantity']) ?></strong> pcs</td>
        <td class="name"><?php if ($canOpenOrders): ?><a href="order.php?id=<?= (int)$l['order_id'] ?>"><?= e($l['order_no']) ?></a><?php else: ?><?= e($l['order_no']) ?><?php endif; ?>
          <span class="sub"><?= e($l['buyer_company']) ?></span></td>
        <td><span class="pill <?= $l['shipped'] ? 'ok' : 'low' ?>"><?= $l['shipped'] ? 'Shipped' : 'To be shipped' ?></span></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <?php if (!$lines): ?><div class="empty">No finished orders yet. Orders appear here once they are marked Completed.</div><?php endif; ?>
</div>
<?php include __DIR__ . '/footer.php'; ?>
