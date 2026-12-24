<?php
require_once __DIR__ . '/connect.php';
require_once __DIR__ . '/functions.php';
require_page('orders');
if ($pdo === null) { exit(e($DB_ERROR)); }

$products = $pdo->query('SELECT id, sku, name FROM products ORDER BY sku')->fetchAll();

/* ---- Create / delete ---- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $action = $_POST['action'] ?? '';
    try {
        if ($action === 'create') {
            $buyer   = trim($_POST['buyer_company'] ?? '');
            $country = trim($_POST['buyer_country'] ?? '');
            $odate   = $_POST['order_date'] ?? '';
            $dead    = $_POST['deadline'] ?? '';
            $method  = ($_POST['shipping_method'] ?? '') === 'Air' ? 'Air' : 'Sea';
            $valid   = fn($d) => (bool)preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) && strtotime($d) !== false;
            if ($buyer === '' || !$valid($odate) || !$valid($dead)) throw new RuntimeException('Please fill in the buyer, order date and deadline.');
            if (strtotime($dead) < strtotime($odate)) throw new RuntimeException('The deadline cannot be before the order date.');

            // Collect product lines (same product twice is merged)
            $lines = [];
            foreach (($_POST['product_id'] ?? []) as $k => $pid) {
                $pid = (int)$pid; $qty = (int)($_POST['qty'][$k] ?? 0);
                if ($pid > 0 && $qty > 0) $lines[$pid] = ($lines[$pid] ?? 0) + $qty;
            }
            if (!$lines) throw new RuntimeException('Add at least one product with a quantity.');
            $ids = array_column($products, 'id');
            foreach (array_keys($lines) as $pid) if (!in_array($pid, array_map('intval', $ids), true)) throw new RuntimeException('Unknown product selected.');

            $pdo->beginTransaction();
            $no = next_order_no($pdo);
            $pdo->prepare("INSERT INTO orders (order_no, buyer_company, buyer_country, order_date, deadline, shipping_method, status, created_by) VALUES (?,?,?,?,?,?, 'Placed', ?)")
                ->execute([$no, $buyer, $country, $odate, $dead, $method, $_SESSION['user_id']]);
            $oid = (int)$pdo->lastInsertId();
            foreach ($lines as $pid => $qty) $pdo->prepare('INSERT INTO order_items (order_id, product_id, quantity) VALUES (?,?,?)')->execute([$oid, $pid, $qty]);
            $pdo->prepare("INSERT INTO shipments (order_id, route, transport_method, status) VALUES (?,?,?, 'Pending')")->execute([$oid, DEFAULT_ROUTE[$method], $method]);
            $pdo->commit();
            flash_set('ok', "Order $no created.");
            header('Location: order.php?id=' . $oid);
            exit;
        } elseif ($action === 'delete') {
            $o = get_order($pdo, (int)($_POST['id'] ?? 0));
            if (!$o) throw new RuntimeException('That order no longer exists.');
            if ($o['status'] !== 'Placed') throw new RuntimeException('Only orders that have not started production can be deleted.');
            $pdo->prepare('DELETE FROM orders WHERE id = ?')->execute([$o['id']]);
            flash_set('ok', 'Deleted order ' . $o['order_no'] . '.');
        }
    } catch (PDOException $ex) {   // must come before RuntimeException (PDOException extends it)
        if ($pdo->inTransaction()) $pdo->rollBack();
        flash_set('error', 'The database refused that change.');
    } catch (RuntimeException $ex) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        flash_set('error', $ex->getMessage());
    }
    header('Location: orders.php');
    exit;
}

/* ---- List: Current / History / All ---- */
$tab   = in_array($_GET['tab'] ?? '', ['current', 'history', 'all'], true) ? $_GET['tab'] : 'current';
$range = in_array($_GET['range'] ?? '', ['3', '6'], true) ? (int)$_GET['range'] : 0;
$where = []; $args = [];
if ($tab === 'current') $where[] = "o.status <> 'Delivered'";
if ($tab === 'history') $where[] = "o.status = 'Delivered'";
if ($range && $tab !== 'current') { $where[] = 'o.order_date >= ?'; $args[] = date('Y-m-d', strtotime("-$range months")); }
$sql = "SELECT o.*,
          (SELECT COALESCE(SUM(quantity),0) FROM order_items WHERE order_id = o.id) AS pcs,
          (SELECT COUNT(*) FROM order_items WHERE order_id = o.id) AS line_count,
          (SELECT status FROM shipments WHERE order_id = o.id LIMIT 1) AS ship_status
        FROM orders o" . ($where ? ' WHERE ' . implode(' AND ', $where) : '') .
       ($tab === 'current' ? ' ORDER BY o.deadline ASC' : ' ORDER BY o.order_date DESC, o.id DESC');
$st = $pdo->prepare($sql); $st->execute($args);
$orders = $st->fetchAll();
$short  = orders_short_on_materials($pdo);

$k = ['open' => 0, 'short' => 0, 'soon' => 0, 'done' => 0];
foreach ($pdo->query('SELECT id, status, deadline FROM orders')->fetchAll() as $r) {
    if ($r['status'] === 'Delivered') { $k['done']++; continue; }
    $k['open']++;
    if (in_array($r['status'], ['Placed', 'In Production', 'Completed'], true) && days_left($r['deadline']) <= 7) $k['soon']++;
}
$k['short'] = count($short);

$page_title = 'Orders'; $active = 'orders'; include __DIR__ . '/header.php';
?>
<div class="page-head">
  <div>
    <span class="label">Orders</span>
    <h1>Orders and History</h1>
    <p>Every order from placement to delivery. Delivered orders move into the history.</p>
  </div>
  <button class="btn btn-primary" type="button" data-open="orderDialog">+ New order</button>
</div>

<div class="kpis">
  <div class="kpi"><small>Open orders</small><strong><?= $k['open'] ?></strong></div>
  <div class="kpi crit"><small>Short on materials</small><strong><?= $k['short'] ?></strong></div>
  <div class="kpi low"><small>Due within 7 days</small><strong><?= $k['soon'] ?></strong></div>
  <div class="kpi ok"><small>Delivered (history)</small><strong><?= $k['done'] ?></strong></div>
</div>

<div class="toolbar">
  <div class="tabs">
    <a href="orders.php" class="<?= $tab === 'current' ? 'active' : '' ?>">Current</a>
    <a href="orders.php?tab=history" class="<?= $tab === 'history' ? 'active' : '' ?>">History</a>
    <a href="orders.php?tab=all" class="<?= $tab === 'all' ? 'active' : '' ?>">All</a>
  </div>
  <?php if ($tab !== 'current'): ?>
  <form method="get" style="margin:0">
    <input type="hidden" name="tab" value="<?= e($tab) ?>">
    <select name="range" onchange="this.form.submit()">
      <option value="0" <?= !$range ? 'selected' : '' ?>>All time</option>
      <option value="3" <?= $range === 3 ? 'selected' : '' ?>>Last 3 months</option>
      <option value="6" <?= $range === 6 ? 'selected' : '' ?>>Last 6 months</option>
    </select>
  </form>
  <?php endif; ?>
  <span class="grow"></span>
  <input type="search" id="searchBox" placeholder="Search order or buyer">
  <select id="statusFilter">
    <option value="">All statuses</option>
    <?php foreach (ORDER_FLOW as $s): ?><option value="<?= e($s) ?>"><?= e($s) ?></option><?php endforeach; ?>
  </select>
</div>

<div class="table-wrap">
  <table class="data" id="stockTable">
    <thead><tr><th>Order</th><th>Buyer</th><th class="num-r">Products</th><th>Deadline</th><th>Ship by</th><th>Status</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($orders as $o):
        $open = in_array($o['status'], ['Placed', 'In Production', 'Completed'], true);
        $dl = days_left($o['deadline']); ?>
      <tr data-status="<?= e($o['status']) ?>">
        <td class="name"><a href="order.php?id=<?= (int)$o['id'] ?>"><?= e($o['order_no']) ?></a><span class="sub">Placed <?= e(date('d M Y', strtotime($o['order_date']))) ?></span></td>
        <td><?= e($o['buyer_company']) ?><span class="sub"><?= e($o['buyer_country']) ?></span></td>
        <td class="num-r"><?= number_format((int)$o['pcs']) ?> pcs<span class="sub"><?= (int)$o["line_count"] ?> product<?= (int)$o["line_count"] === 1 ? '' : 's' ?></span></td>
        <td><?= e(date('d M Y', strtotime($o['deadline']))) ?>
          <?php if ($open): ?><span class="sub" style="color:<?= $dl < 0 ? 'var(--crit)' : ($dl <= 7 ? 'var(--low)' : 'var(--muted)') ?>;font-weight:700"><?= $dl < 0 ? 'Overdue by ' . abs($dl) . ' d' : ($dl === 0 ? 'Due today' : $dl . ' d left') ?></span><?php endif; ?></td>
        <td><?= e($o['shipping_method']) ?><span class="sub"><?= e($o['ship_status']) ?></span></td>
        <td><span class="pill <?= order_pill($o['status']) ?>"><?= e($o['status']) ?></span>
          <?php if (isset($short[(int)$o['id']])): ?><br><span class="pill crit" style="margin-top:6px" title="Not enough raw material in stock for this order">Materials short</span><?php endif; ?></td>
        <td><div class="actions">
          <a class="btn btn-outline btn-sm" href="order.php?id=<?= (int)$o['id'] ?>">Open</a>
          <?php if ($o['status'] === 'Placed'): ?>
          <form method="post" data-confirm="Delete order <?= e($o['order_no']) ?>? This cannot be undone." style="margin:0">
            <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$o['id'] ?>">
            <button class="btn btn-danger btn-sm" type="submit">Delete</button>
          </form>
          <?php endif; ?>
        </div></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <?php if (!$orders): ?><div class="empty">No orders here.</div><?php endif; ?>
</div>

<dialog id="orderDialog">
  <div class="dlg-head"><h3>New order</h3><button class="dlg-x" type="button" data-close aria-label="Close">&times;</button></div>
  <form method="post" class="dlg-body">
    <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
    <input type="hidden" name="action" value="create">
    <div><label>Buyer company</label><input name="buyer_company" required maxlength="100"></div>
    <div><label>Buyer country</label><input name="buyer_country" maxlength="50"></div>
    <div><label>Order date</label><input type="date" name="order_date" value="<?= date('Y-m-d') ?>" required></div>
    <div><label>Deadline</label><input type="date" name="deadline" value="<?= date('Y-m-d', strtotime('+60 days')) ?>" required></div>
    <div class="full"><label>Shipping method</label>
      <select name="shipping_method"><option value="Sea">Sea (standard)</option><option value="Air">Air (express)</option></select></div>
    <p class="dlg-note">Products ordered (more can be added after the order is created):</p>
    <?php for ($i = 0; $i < 3; $i++): ?>
      <div><label>Product <?= $i + 1 ?></label>
        <select name="product_id[]"><option value="0">None</option>
          <?php foreach ($products as $p): ?><option value="<?= (int)$p['id'] ?>"><?= e($p['sku']) ?> · <?= e($p['name']) ?></option><?php endforeach; ?>
        </select></div>
      <div><label>Quantity (pcs)</label><input type="number" name="qty[]" min="1" step="1" placeholder="e.g. 1000"></div>
    <?php endfor; ?>
    <div class="dlg-foot"><button class="btn btn-outline" type="button" data-close>Cancel</button><button class="btn btn-primary" type="submit">Create order</button></div>
  </form>
</dialog>
<?php include __DIR__ . '/footer.php'; ?>
