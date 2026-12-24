<?php
require_once __DIR__ . '/connect.php';
require_once __DIR__ . '/functions.php';
require_admin();
if ($pdo === null) { exit(e($DB_ERROR)); }

/* ------------------------------------------------------------------
 * Small helpers for this page
 * ------------------------------------------------------------------ */
function money_short(float $n): string {
    if ($n >= 1e9) return round($n / 1e9, 2) . 'B';
    if ($n >= 1e6) return round($n / 1e6, 2) . 'M';
    if ($n >= 1e3) return round($n / 1e3, 1) . 'K';
    return (string)round($n);
}

/* Grouped bar chart as inline SVG (no libraries, works offline) */
function svg_bars(array $labels, array $series, int $h = 260, int $w = 720): string {
    $pl = 40; $pr = 10; $pt = 14; $pb = 34;
    $max = 1;
    foreach ($series as $s) foreach ($s['values'] as $v) $max = max($max, $v);
    $step = max(1, (int)ceil($max / 4)); $top = $step * 4;
    $n = count($labels); $gw = ($w - $pl - $pr) / max($n, 1);
    $bw = min(26, ($gw - 8) / count($series));
    $o = "<svg class=\"chart\" viewBox=\"0 0 $w $h\" role=\"img\" preserveAspectRatio=\"xMidYMid meet\">";
    for ($i = 0; $i <= 4; $i++) {
        $y = $pt + ($h - $pt - $pb) * (1 - $i / 4);
        $o .= "<line class=\"grid\" x1=\"$pl\" x2=\"" . ($w - $pr) . "\" y1=\"$y\" y2=\"$y\"/><text x=\"" . ($pl - 8) . "\" y=\"" . ($y + 4) . "\" text-anchor=\"end\">" . ($step * $i) . "</text>";
    }
    foreach ($labels as $i => $lab) {
        $cx = $pl + $gw * $i + $gw / 2;
        foreach ($series as $k => $s) {
            $v = $s['values'][$i] ?? 0;
            $bh = ($h - $pt - $pb) * ($v / $top);
            $x = $cx - ($bw * count($series)) / 2 + $k * $bw;
            $y = $h - $pb - $bh;
            $o .= "<rect class=\"{$s['class']}\" x=\"" . round($x, 1) . "\" y=\"" . round($y, 1) . "\" width=\"" . round($bw - 2, 1) . "\" height=\"" . round($bh, 1) . "\"><title>" . e($s['name'] . ': ' . $v) . "</title></rect>";
        }
        $o .= "<text x=\"" . round($cx, 1) . "\" y=\"" . ($h - 12) . "\" text-anchor=\"middle\">" . e($lab) . "</text>";
    }
    return $o . '</svg>';
}

$weeks = in_array((int)($_GET['weeks'] ?? 12), [4, 8, 12], true) ? (int)($_GET['weeks'] ?? 12) : 12;
$today = date('Y-m-d');

/* ------------------------------------------------------------------
 * 1. Headline numbers
 * ------------------------------------------------------------------ */
$rawValue  = (float)$pdo->query('SELECT COALESCE(SUM(quantity * unit_price),0) FROM raw_materials')->fetchColumn();
$prodValue = (float)$pdo->query('SELECT COALESCE(SUM(quantity_in_stock * unit_price),0) FROM products')->fetchColumn();
$rawCount  = (int)$pdo->query('SELECT COUNT(*) FROM raw_materials')->fetchColumn();
$prodCount = (int)$pdo->query('SELECT COUNT(*) FROM products')->fetchColumn();

$critRaw = $lowRaw = 0;
foreach ($pdo->query('SELECT quantity, reorder_level FROM raw_materials')->fetchAll() as $r) {
    $c = stock_status((float)$r['quantity'], (float)$r['reorder_level'])[1];
    if ($c === 'crit') $critRaw++; elseif ($c === 'low') $lowRaw++;
}

$orders = $pdo->query('SELECT id, status, order_date, deadline, shipping_method FROM orders')->fetchAll();
$byStatus = array_fill_keys(ORDER_FLOW, 0);
$openOrders = $overdue = $dueSoon = 0;
foreach ($orders as $o) {
    $byStatus[$o['status']]++;
    if ($o['status'] === 'Delivered') continue;
    $openOrders++;
    if (in_array($o['status'], ['Placed', 'In Production', 'Completed'], true)) {
        $d = days_left($o['deadline']);
        if ($d < 0) $overdue++; elseif ($d <= 7) $dueSoon++;
    }
}
$shortOrders = count(orders_short_on_materials($pdo));

/* ------------------------------------------------------------------
 * 2. Stock movement: how many stock-in and stock-out entries per week
 * ------------------------------------------------------------------ */
$mon = strtotime('monday this week');
$labels = []; $in = []; $out = []; $start = [];
for ($i = $weeks - 1; $i >= 0; $i--) {
    $t = strtotime("-$i weeks", $mon);
    $start[] = $t; $labels[] = date('d M', $t); $in[] = 0; $out[] = 0;
}
$from = date('Y-m-d 00:00:00', $start[0]);
$st = $pdo->prepare('SELECT change_qty, created_at FROM stock_history WHERE created_at >= ?');
$st->execute([$from]);
$movIn = $movOut = 0;
foreach ($st->fetchAll() as $h) {
    $t = strtotime($h['created_at']);
    for ($i = $weeks - 1; $i >= 0; $i--) {
        if ($t >= $start[$i]) {
            if ((float)$h['change_qty'] >= 0) { $in[$i]++; $movIn++; } else { $out[$i]++; $movOut++; }
            break;
        }
    }
}

/* ------------------------------------------------------------------
 * 3. Raw material value by category
 * ------------------------------------------------------------------ */
$cats = $pdo->query('SELECT c.name, COUNT(m.id) AS items, COALESCE(SUM(m.quantity * m.unit_price),0) AS total_value
                     FROM stock_categories c LEFT JOIN raw_materials m ON m.category_id = c.id
                     GROUP BY c.id, c.name ORDER BY total_value DESC')->fetchAll();
$maxCat = max(array_map(fn($c) => (float)$c['total_value'], $cats) ?: [1]);

/* ------------------------------------------------------------------
 * 4. Restock list: low materials plus what open (Placed) orders will use
 * ------------------------------------------------------------------ */
$demand = [];
foreach ($pdo->query("SELECT pm.material_id, SUM(pm.qty_per_unit * oi.quantity) AS need
                      FROM order_items oi
                      JOIN orders o ON o.id = oi.order_id AND o.status = 'Placed'
                      JOIN product_materials pm ON pm.product_id = oi.product_id
                      GROUP BY pm.material_id")->fetchAll() as $r) $demand[(int)$r['material_id']] = (float)$r['need'];

$restock = [];
foreach ($pdo->query('SELECT m.id, m.name, m.unit, m.quantity, m.reorder_level, c.name AS cat
                      FROM raw_materials m JOIN stock_categories c ON c.id = m.category_id')->fetchAll() as $m) {
    $stock = (float)$m['quantity']; $rl = (float)$m['reorder_level']; $need = $demand[(int)$m['id']] ?? 0.0;
    $left = $stock - $need;
    if ($left < 0)                          { $cls = 'crit'; $lbl = 'Short for orders'; $rank = 0; }
    elseif ($stock <= $rl)                  { $cls = 'crit'; $lbl = 'Restock now';      $rank = 1; }
    elseif ($left <= $rl)                   { $cls = 'low';  $lbl = 'Low after orders'; $rank = 2; }
    elseif ($stock <= $rl * LOW_FACTOR)     { $cls = 'low';  $lbl = 'Running low';      $rank = 3; }
    else continue;
    $suggest = max(0.0, $need + $rl * LOW_FACTOR - $stock);
    $restock[] = $m + ['need' => $need, 'cls' => $cls, 'lbl' => $lbl, 'rank' => $rank, 'suggest' => (int)ceil($suggest)];
}
usort($restock, fn($a, $b) => [$a['rank'], $a['name']] <=> [$b['rank'], $b['name']]);
$restockTotal = count($restock);
$restock = array_slice($restock, 0, 12);

/* ------------------------------------------------------------------
 * 5. Orders per month (last 4 months) and recent activity
 * ------------------------------------------------------------------ */
$mLabels = []; $mCounts = [];
for ($i = 3; $i >= 0; $i--) { $k = date('Y-m', strtotime("first day of -$i months")); $mLabels[$k] = date('M Y', strtotime($k . '-01')); $mCounts[$k] = 0; }
foreach ($orders as $o) { $k = substr($o['order_date'], 0, 7); if (isset($mCounts[$k])) $mCounts[$k]++; }

$activity = $pdo->query("SELECT h.change_qty, h.reason, h.created_at, h.item_type, h.order_id, u.full_name,
                                rm.name AS rname, rm.unit AS runit, p.name AS pname, o.order_no
                         FROM stock_history h
                         LEFT JOIN users u ON u.id = h.user_id
                         LEFT JOIN raw_materials rm ON h.item_type = 'raw_material' AND rm.id = h.item_id
                         LEFT JOIN products p ON h.item_type = 'product' AND p.id = h.item_id
                         LEFT JOIN orders o ON o.id = h.order_id
                         ORDER BY h.created_at DESC, h.id DESC LIMIT 8")->fetchAll();

$page_title = 'Admin Stats'; $active = 'admin'; include __DIR__ . '/header.php';
?>
<div class="page-head">
  <div>
    <span class="label">Admin</span>
    <h1>Stats Overview</h1>
    <p>Stock, orders and alerts across every section, <?= e(date('l, d F Y')) ?>.</p>
  </div>
  <a class="btn btn-primary" href="orders.php">+ Manage orders</a>
</div>

<div class="kpis kpis-5">
  <div class="kpi"><small>Raw material value</small><strong><?= money_short($rawValue) ?></strong><span class="muted kpi-sub">BDT &middot; <?= $rawCount ?> materials</span></div>
  <div class="kpi"><small>Finished goods value</small><strong><?= money_short($prodValue) ?></strong><span class="muted kpi-sub">USD &middot; <?= $prodCount ?> products</span></div>
  <div class="kpi crit"><small>Restock now</small><strong><?= $critRaw ?></strong><span class="muted kpi-sub">raw materials</span></div>
  <div class="kpi low"><small>Running low</small><strong><?= $lowRaw ?></strong><span class="muted kpi-sub">raw materials</span></div>
  <div class="kpi"><small>Open orders</small><strong><?= $openOrders ?></strong><span class="muted kpi-sub"><?= $byStatus['Delivered'] ?> delivered so far</span></div>
</div>

<div class="grid-3">
  <div class="panel span-2">
    <div class="panel-head">
      <h2>Stock movement</h2>
      <form method="get" style="margin:0"><select class="field" name="weeks" onchange="this.form.submit()">
        <?php foreach ([4, 8, 12] as $w): ?><option value="<?= $w ?>" <?= $weeks === $w ? 'selected' : '' ?>>Last <?= $w ?> weeks</option><?php endforeach; ?>
      </select></form>
    </div>
    <div class="chart-wrap">
      <?= svg_bars($labels, [['name' => 'Stock in', 'class' => 'bar-in', 'values' => $in], ['name' => 'Stock out', 'class' => 'bar-out', 'values' => $out]]) ?>
      <div class="legend"><span><i class="sw-in"></i>Stock in (<?= $movIn ?>)</span><span><i class="sw-out"></i>Stock out (<?= $movOut ?>)</span><span class="muted">Entries per week, raw materials and products together</span></div>
    </div>
  </div>

  <div class="panel">
    <div class="panel-head"><h2>Alerts</h2><span class="label">Live</span></div>
    <ul class="alerts">
      <li class="crit"><a href="materials.php"><strong><?= $critRaw ?></strong><span>Raw materials to restock now</span></a></li>
      <li class="crit"><a href="orders.php"><strong><?= $shortOrders ?></strong><span>New orders short on materials</span></a></li>
      <li class="crit"><a href="orders.php"><strong><?= $overdue ?></strong><span>Orders past their deadline</span></a></li>
      <li class="low"><a href="orders.php"><strong><?= $dueSoon ?></strong><span>Orders due within 7 days</span></a></li>
      <li class="low"><a href="materials.php"><strong><?= $lowRaw ?></strong><span>Raw materials running low</span></a></li>
    </ul>
  </div>
</div>

<div class="panel">
  <div class="panel-head">
    <h2>Restock list</h2>
    <span class="label"><?= $restockTotal ?> item<?= $restockTotal === 1 ? '' : 's' ?> need attention</span>
  </div>
  <?php if (!$restock): ?><div class="empty">Every raw material is comfortably in stock for the open orders.</div><?php else: ?>
  <div class="table-wrap" style="border:0">
    <table class="data">
      <thead><tr><th>Material</th><th class="num-r">In stock</th><th class="num-r">Reorder at</th><th class="num-r">Needed by new orders</th><th class="num-r">Suggested order</th><th>Indicator</th></tr></thead>
      <tbody>
      <?php foreach ($restock as $m): ?>
        <tr>
          <td class="name"><?= e($m['name']) ?><span class="sub"><?= e($m['cat']) ?></span></td>
          <td class="num-r"><?= fmt_qty($m['quantity']) ?> <?= e($m['unit']) ?></td>
          <td class="num-r"><?= fmt_qty($m['reorder_level']) ?> <?= e($m['unit']) ?></td>
          <td class="num-r"><?= $m['need'] > 0 ? fmt_qty($m['need']) . ' ' . e($m['unit']) : '<span class="muted">None</span>' ?></td>
          <td class="num-r"><strong><?= $m['suggest'] > 0 ? number_format($m['suggest']) . ' ' . e($m['unit']) : '-' ?></strong></td>
          <td><span class="pill <?= e($m['cls']) ?>"><?= e($m['lbl']) ?></span></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <p class="panel-note">"Needed by new orders" adds up every order that has not started production. "Suggested order" covers that demand and brings the material back above its reorder level. <a href="materials.php" style="text-decoration:underline">Open raw materials</a></p>
  <?php endif; ?>
</div>

<div class="grid-3">
  <div class="panel">
    <div class="panel-head"><h2>Value by category</h2><span class="label">BDT</span></div>
    <div class="share">
      <?php foreach ($cats as $c): $pct = $maxCat > 0 ? round($c['total_value'] / $maxCat * 100) : 0; ?>
        <div class="share-row">
          <div class="share-top"><span><?= e($c['name']) ?></span><strong><?= money_short((float)$c['total_value']) ?></strong></div>
          <div class="bar ok" style="margin:0"><i style="width:<?= $pct ?>%;background:var(--lav)"></i></div>
        </div>
      <?php endforeach; ?>
    </div>
  </div>

  <div class="panel">
    <div class="panel-head"><h2>Orders by status</h2><span class="label"><?= count($orders) ?> total</span></div>
    <div class="seg">
      <?php $cols = ['Placed' => '#8f7f9c', 'In Production' => '#e6ac55', 'Completed' => '#8db4ec', 'Shipped' => '#b7a8f2', 'Delivered' => '#86c9a0'];
      foreach ($byStatus as $s => $n): if ($n === 0) continue; ?>
        <i style="flex:<?= $n ?>;background:<?= $cols[$s] ?>" title="<?= e($s . ': ' . $n) ?>"></i>
      <?php endforeach; ?>
    </div>
    <ul class="status-list">
      <?php foreach ($byStatus as $s => $n): ?><li><span><i style="background:<?= $cols[$s] ?>"></i><?= e($s) ?></span><strong><?= $n ?></strong></li><?php endforeach; ?>
    </ul>
    <div class="chart-wrap" style="padding-top:0">
      <div class="label" style="margin:10px 0 0">Orders placed per month</div>
      <?= svg_bars(array_values($mLabels), [['name' => 'Orders', 'class' => 'bar-in', 'values' => array_values($mCounts)]], 200, 340) ?>
    </div>
  </div>

  <div class="panel">
    <div class="panel-head"><h2>Recent activity</h2><span class="label">Latest 8</span></div>
    <?php if (!$activity): ?><div class="empty">No stock changes yet.</div><?php endif; ?>
    <ul class="feed">
      <?php foreach ($activity as $a):
          $name = $a['item_type'] === 'product' ? $a['pname'] : $a['rname'];
          $unit = $a['item_type'] === 'product' ? 'pcs' : $a['runit']; $d = (float)$a['change_qty']; ?>
        <li>
          <span class="dot <?= $d >= 0 ? 'up' : 'down' ?>"></span>
          <div><strong><?= e($name ?? 'Deleted item') ?></strong>
            <span class="sub"><?= e($a['reason']) ?><?= $a['order_no'] ? ' &middot; ' . e($a['order_no']) : '' ?></span>
            <span class="sub"><?= e($a['full_name'] ?? 'System') ?> &middot; <?= e(date('d M, H:i', strtotime($a['created_at']))) ?></span></div>
          <em class="<?= $d >= 0 ? 'up' : 'down' ?>"><?= $d >= 0 ? '+' : '-' ?><?= fmt_qty(abs($d)) ?> <?= e($unit) ?></em>
        </li>
      <?php endforeach; ?>
    </ul>
  </div>
</div>
<?php include __DIR__ . '/footer.php'; ?>
