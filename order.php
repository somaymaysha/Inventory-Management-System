<?php
require_once __DIR__ . '/connect.php';
require_once __DIR__ . '/functions.php';
require_page('orders');
if ($pdo === null) { exit(e($DB_ERROR)); }

$id = (int)($_GET['id'] ?? 0);
$order = get_order($pdo, $id);
if (!$order) { flash_set('error', 'That order does not exist.'); header('Location: orders.php'); exit; }
$back = 'order.php?id=' . $id;

$products = $pdo->query('SELECT id, sku, name FROM products ORDER BY sku')->fetchAll();
$validDate = fn($d) => (bool)preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) && strtotime($d) !== false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $action = $_POST['action'] ?? '';
    try {
        switch ($action) {
            case 'advance':
                [$ok, $msg] = advance_order($pdo, $id);
                flash_set($ok ? 'ok' : 'error', $msg);
                break;

            case 'update_order':
                $buyer = trim($_POST['buyer_company'] ?? ''); $country = trim($_POST['buyer_country'] ?? ''); $dead = $_POST['deadline'] ?? '';
                if ($buyer === '' || !$validDate($dead)) throw new RuntimeException('Please fill in the buyer and a valid deadline.');
                $pdo->prepare('UPDATE orders SET buyer_company=?, buyer_country=?, deadline=? WHERE id=?')->execute([$buyer, $country, $dead, $id]);
                flash_set('ok', 'Order details updated.');
                break;

            case 'update_shipping':
                $method = ($_POST['shipping_method'] ?? '') === 'Air' ? 'Air' : 'Sea';
                $route = trim($_POST['route'] ?? ''); $track = trim($_POST['tracking_ref'] ?? ''); $sdate = $_POST['ship_date'] ?? '';
                $sstat = $_POST['ship_status'] ?? '';
                if ($route === '') throw new RuntimeException('Please enter the transport route.');
                if ($sdate !== '' && !$validDate($sdate)) throw new RuntimeException('Invalid ship date.');
                if (!in_array($sstat, ['Pending', 'Ready for Dispatch', 'In Transit', 'Delivered'], true)) throw new RuntimeException('Invalid shipping status.');
                $pdo->beginTransaction();
                $pdo->prepare('UPDATE orders SET shipping_method=? WHERE id=?')->execute([$method, $id]);
                $has = $pdo->prepare('SELECT COUNT(*) FROM shipments WHERE order_id=?'); $has->execute([$id]);
                if ((int)$has->fetchColumn() > 0) {
                    $pdo->prepare('UPDATE shipments SET route=?, transport_method=?, ship_date=?, status=?, tracking_ref=? WHERE order_id=?')
                        ->execute([$route, $method, $sdate ?: null, $sstat, $track ?: null, $id]);
                } else {
                    $pdo->prepare('INSERT INTO shipments (order_id, route, transport_method, ship_date, status, tracking_ref) VALUES (?,?,?,?,?,?)')
                        ->execute([$id, $route, $method, $sdate ?: null, $sstat, $track ?: null]);
                }
                $pdo->commit();
                flash_set('ok', 'Shipping details updated.');
                break;

            case 'add_item':
                if ($order['status'] !== 'Placed') throw new RuntimeException('Products can only be changed before production starts.');
                $pid = (int)($_POST['product_id'] ?? 0); $qty = (int)($_POST['qty'] ?? 0);
                if ($pid <= 0 || $qty <= 0) throw new RuntimeException('Choose a product and a quantity.');
                $ex = $pdo->prepare('SELECT id FROM order_items WHERE order_id=? AND product_id=?'); $ex->execute([$id, $pid]);
                if ($row = $ex->fetch()) $pdo->prepare('UPDATE order_items SET quantity = quantity + ? WHERE id=?')->execute([$qty, $row['id']]);
                else $pdo->prepare('INSERT INTO order_items (order_id, product_id, quantity) VALUES (?,?,?)')->execute([$id, $pid, $qty]);
                flash_set('ok', 'Product added to the order.');
                break;

            case 'remove_item':
                if ($order['status'] !== 'Placed') throw new RuntimeException('Products can only be changed before production starts.');
                $pdo->prepare('DELETE FROM order_items WHERE id=? AND order_id=?')->execute([(int)($_POST['item_id'] ?? 0), $id]);
                flash_set('ok', 'Product removed from the order.');
                break;

            case 'add_comment':
                $text = trim($_POST['comment'] ?? '');
                if ($text === '') throw new RuntimeException('Write a comment first.');
                if (mb_strlen($text) > 1000) throw new RuntimeException('Comments can be up to 1000 characters.');
                $pdo->prepare('INSERT INTO order_comments (order_id, user_id, comment, created_at) VALUES (?,?,?,?)')->execute([$id, $_SESSION['user_id'], $text, date('Y-m-d H:i:s')]);
                flash_set('ok', 'Comment added.');
                break;

            case 'delete_comment':
                $cid = (int)($_POST['comment_id'] ?? 0);
                $c = $pdo->prepare('SELECT user_id FROM order_comments WHERE id=? AND order_id=?'); $c->execute([$cid, $id]);
                $row = $c->fetch();
                if (!$row || (!is_admin() && (int)$row['user_id'] !== (int)$_SESSION['user_id'])) throw new RuntimeException('You can only delete your own comments.');
                $pdo->prepare('DELETE FROM order_comments WHERE id=?')->execute([$cid]);
                flash_set('ok', 'Comment deleted.');
                break;
        }
    } catch (PDOException $ex) {   // must come before RuntimeException (PDOException extends it)
        if ($pdo->inTransaction()) $pdo->rollBack();
        flash_set('error', 'The database refused that change.');
    } catch (RuntimeException $ex) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        flash_set('error', $ex->getMessage());
    }
    header('Location: ' . $back);
    exit;
}

/* ---- Load everything for display ---- */
$items = order_items($pdo, $id);
$needs = order_material_needs($pdo, $id);
$st = $pdo->prepare('SELECT * FROM shipments WHERE order_id = ? LIMIT 1'); $st->execute([$id]); $ship = $st->fetch() ?: null;
$st = $pdo->prepare('SELECT c.*, u.full_name, s.name AS section_name FROM order_comments c LEFT JOIN users u ON u.id = c.user_id LEFT JOIN sections s ON s.id = u.section_id WHERE c.order_id = ? ORDER BY c.created_at, c.id');
$st->execute([$id]); $comments = $st->fetchAll();

$status   = $order['status'];
$stepIdx  = array_search($status, ORDER_FLOW, true);
$nextStep = $stepIdx < count(ORDER_FLOW) - 1 ? ORDER_FLOW[$stepIdx + 1] : null;
$placed   = $status === 'Placed';
$totalPcs = array_sum(array_map(fn($i) => (int)$i['quantity'], $items));
$dl       = days_left($order['deadline']);
$shortCnt = 0;
foreach ($needs as $n) if ((float)$n['need'] > (float)$n['stock']) $shortCnt++;

$page_title = 'Order ' . $order['order_no']; $active = 'orders'; include __DIR__ . '/header.php';
?>
<div class="page-head">
  <div>
    <a class="label" href="orders.php">&larr; All orders</a>
    <h1><?= e($order['order_no']) ?> <span class="pill <?= order_pill($status) ?>" style="vertical-align:middle;font-family:var(--sans)"><?= e($status) ?></span></h1>
    <p><?= e($order['buyer_company']) ?><?= $order['buyer_country'] ? ', ' . e($order['buyer_country']) : '' ?></p>
  </div>
  <div class="actions" style="flex-wrap:wrap">
    <button class="btn btn-outline" type="button" data-open="editOrderDialog" data-item="<?= e(json_encode(['buyer_company' => $order['buyer_company'], 'buyer_country' => $order['buyer_country'], 'deadline' => $order['deadline']])) ?>">Edit details</button>
    <?php if ($nextStep): ?>
    <form method="post" data-confirm="Move <?= e($order['order_no']) ?> to &quot;<?= e($nextStep) ?>&quot;? <?= e(next_step_note($status)) ?>" style="margin:0">
      <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="advance">
      <button class="btn btn-primary" type="submit">Move to <?= e($nextStep) ?> &rarr;</button>
    </form>
    <?php endif; ?>
  </div>
</div>

<ol class="stepper">
  <?php foreach (ORDER_FLOW as $i => $s): ?>
    <li class="<?= $i < $stepIdx ? 'done' : ($i === $stepIdx ? 'now' : '') ?>"><span><?= $i + 1 ?></span><?= e($s) ?></li>
  <?php endforeach; ?>
</ol>

<div class="kpis">
  <div class="kpi"><small>Total pieces</small><strong><?= number_format($totalPcs) ?></strong></div>
  <div class="kpi"><small>Ordered</small><strong style="font-size:30px"><?= e(date('d M Y', strtotime($order['order_date']))) ?></strong></div>
  <div class="kpi <?= $status === 'Delivered' ? 'ok' : ($dl < 0 ? 'crit' : ($dl <= 7 ? 'low' : '')) ?>"><small>Deadline</small><strong style="font-size:30px"><?= e(date('d M Y', strtotime($order['deadline']))) ?></strong>
    <?php if ($status !== 'Delivered' && $status !== 'Shipped'): ?><span class="muted" style="font-size:13px"><?= $dl < 0 ? 'Overdue by ' . abs($dl) . ' days' : ($dl === 0 ? 'Due today' : $dl . ' days left') ?></span><?php endif; ?></div>
  <div class="kpi"><small>Shipping</small><strong style="font-size:30px"><?= e($order['shipping_method']) ?></strong><span class="muted" style="font-size:13px"><?= $order['shipping_method'] === 'Air' ? 'Express' : 'Standard' ?></span></div>
</div>

<div class="panel">
  <div class="panel-head"><h2>Required products</h2><span class="label"><?= count($items) ?> line<?= count($items) === 1 ? '' : 's' ?></span></div>
  <div class="table-wrap" style="border:0">
    <table class="data">
      <thead><tr><th>Product</th><th class="num-r">Ordered</th><th class="num-r">Finished stock</th><th>Availability</th><?php if ($placed): ?><th></th><?php endif; ?></tr></thead>
      <tbody>
      <?php foreach ($items as $it):
          $enough = (int)$it['stock'] >= (int)$it['quantity']; ?>
        <tr>
          <td class="name"><?= e($it['name']) ?><span class="sub"><?= e($it['sku']) ?> · <?= e($it['product_type']) ?></span></td>
          <td class="num-r"><?= number_format((int)$it['quantity']) ?> pcs</td>
          <td class="num-r"><?= number_format((int)$it['stock']) ?> pcs</td>
          <td><?php if (in_array($status, ['Shipped', 'Delivered'], true)): ?><span class="pill ok">Shipped</span>
              <?php elseif ($enough): ?><span class="pill ok">In stock</span>
              <?php else: ?><span class="pill low">To be made: <?= number_format((int)$it['quantity'] - (int)$it['stock']) ?> pcs</span><?php endif; ?></td>
          <?php if ($placed): ?><td><div class="actions">
            <form method="post" data-confirm="Remove this product from the order?" style="margin:0">
              <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="remove_item"><input type="hidden" name="item_id" value="<?= (int)$it['id'] ?>">
              <button class="btn btn-danger btn-sm" type="submit">Remove</button></form></div></td><?php endif; ?>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
    <?php if (!$items): ?><div class="empty">No products on this order yet.</div><?php endif; ?>
  </div>
  <?php if ($placed): ?>
  <form method="post" class="inline-form">
    <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="add_item">
    <select name="product_id" required><option value="">Add a product</option>
      <?php foreach ($products as $p): ?><option value="<?= (int)$p['id'] ?>"><?= e($p['sku']) ?> · <?= e($p['name']) ?></option><?php endforeach; ?></select>
    <input type="number" name="qty" min="1" step="1" placeholder="Quantity (pcs)" required>
    <button class="btn btn-primary btn-sm" type="submit">Add</button>
  </form>
  <?php endif; ?>
</div>

<div class="panel">
  <div class="panel-head">
    <h2>Required raw materials</h2>
    <?php if ($placed): ?><span class="pill <?= $shortCnt ? 'crit' : 'ok' ?>"><?= $shortCnt ? $shortCnt . ' short' : 'All in stock' ?></span>
    <?php else: ?><span class="label">Already used for this order</span><?php endif; ?>
  </div>
  <div class="table-wrap" style="border:0">
    <table class="data">
      <thead><tr><th>Material</th><th class="num-r">Needed</th><?php if ($placed): ?><th class="num-r">In stock</th><th class="num-r">Left after</th><th>Check</th><?php endif; ?></tr></thead>
      <tbody>
      <?php foreach ($needs as $n):
          $left = (float)$n['stock'] - (float)$n['need'];
          if ($left < 0) { $cls = 'crit'; $lbl = 'Short by ' . fmt_qty(-$left) . ' ' . $n['unit']; }
          elseif ($left <= (float)$n['rl']) { $cls = 'low'; $lbl = 'Enough, but low after'; }
          else { $cls = 'ok'; $lbl = 'Enough'; } ?>
        <tr>
          <td class="name"><?= e($n['name']) ?></td>
          <td class="num-r"><?= fmt_qty($n['need']) ?> <?= e($n['unit']) ?></td>
          <?php if ($placed): ?>
          <td class="num-r"><?= fmt_qty($n['stock']) ?> <?= e($n['unit']) ?></td>
          <td class="num-r"><?= $left < 0 ? '0' : fmt_qty($left) ?> <?= e($n['unit']) ?></td>
          <td><span class="pill <?= $cls ?>"><?= e($lbl) ?></span></td>
          <?php endif; ?>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
    <?php if (!$needs): ?><div class="empty">No materials are linked to the products on this order.</div><?php endif; ?>
  </div>
  <?php if ($placed && $needs): ?><p class="panel-note">Starting production uses these materials up automatically. It is blocked while any material is short.</p><?php endif; ?>
</div>

<div class="panel">
  <div class="panel-head"><h2>Shipping</h2>
    <button class="btn btn-outline btn-sm" type="button" data-open="shipDialog" data-item="<?= e(json_encode(['shipping_method' => $order['shipping_method'], 'route' => $ship['route'] ?? DEFAULT_ROUTE[$order['shipping_method']], 'ship_date' => $ship['ship_date'] ?? '', 'ship_status' => $ship['status'] ?? 'Pending', 'tracking_ref' => $ship['tracking_ref'] ?? ''])) ?>">Edit shipping</button></div>
  <dl class="facts">
    <div><dt>Route</dt><dd><?= e($ship['route'] ?? DEFAULT_ROUTE[$order['shipping_method']]) ?></dd></div>
    <div><dt>Transport</dt><dd><?= e($order['shipping_method']) ?></dd></div>
    <div><dt>Status</dt><dd><span class="pill <?= ['Pending' => 'neutral', 'Ready for Dispatch' => 'info', 'In Transit' => 'violet', 'Delivered' => 'ok'][$ship['status'] ?? 'Pending'] ?>"><?= e($ship['status'] ?? 'Pending') ?></span></dd></div>
    <div><dt>Ship date</dt><dd><?= !empty($ship['ship_date']) ? e(date('d M Y', strtotime($ship['ship_date']))) : 'Not shipped yet' ?></dd></div>
    <div><dt>Tracking</dt><dd><?= e($ship['tracking_ref'] ?? '') ?: 'None yet' ?></dd></div>
  </dl>
</div>

<div class="panel">
  <div class="panel-head"><h2>Comments</h2><span class="label"><?= count($comments) ?></span></div>
  <?php if (!$comments): ?><div class="empty">No comments yet. Use this space for special requests and notes on this order.</div><?php endif; ?>
  <?php foreach ($comments as $c): ?>
    <div class="comment">
      <div class="comment-head"><strong><?= e($c['full_name'] ?? 'Unknown user') ?></strong>
        <span><?= e($c['section_name'] ?? (($c['full_name'] ?? '') === '' ? '' : 'Admin')) ?> · <?= e(date('d M Y, H:i', strtotime($c['created_at']))) ?></span>
        <?php if (is_admin() || (int)$c['user_id'] === (int)$_SESSION['user_id']): ?>
        <form method="post" data-confirm="Delete this comment?" style="margin:0 0 0 auto">
          <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="delete_comment"><input type="hidden" name="comment_id" value="<?= (int)$c['id'] ?>">
          <button class="link-btn" type="submit">Delete</button></form>
        <?php endif; ?></div>
      <p><?= nl2br(e($c['comment'])) ?></p>
    </div>
  <?php endforeach; ?>
  <form method="post" class="comment-form">
    <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="add_comment">
    <textarea name="comment" rows="3" maxlength="1000" placeholder="Add a comment, for example a custom request from the buyer" required></textarea>
    <button class="btn btn-primary btn-sm" type="submit">Post comment</button>
  </form>
</div>

<dialog id="editOrderDialog">
  <div class="dlg-head"><h3>Edit order details</h3><button class="dlg-x" type="button" data-close aria-label="Close">&times;</button></div>
  <form method="post" class="dlg-body">
    <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="update_order">
    <div><label>Buyer company</label><input name="buyer_company" required maxlength="100"></div>
    <div><label>Buyer country</label><input name="buyer_country" maxlength="50"></div>
    <div class="full"><label>Deadline</label><input type="date" name="deadline" required></div>
    <div class="dlg-foot"><button class="btn btn-outline" type="button" data-close>Cancel</button><button class="btn btn-primary" type="submit">Save</button></div>
  </form>
</dialog>

<dialog id="shipDialog">
  <div class="dlg-head"><h3>Edit shipping</h3><button class="dlg-x" type="button" data-close aria-label="Close">&times;</button></div>
  <form method="post" class="dlg-body">
    <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="update_shipping">
    <div><label>Transport</label><select name="shipping_method"><option value="Sea">Sea</option><option value="Air">Air</option></select></div>
    <div><label>Shipping status</label><select name="ship_status"><?php foreach (['Pending', 'Ready for Dispatch', 'In Transit', 'Delivered'] as $s): ?><option><?= e($s) ?></option><?php endforeach; ?></select></div>
    <div class="full"><label>Route</label><input name="route" required maxlength="150"></div>
    <div><label>Ship date</label><input type="date" name="ship_date"></div>
    <div><label>Tracking reference</label><input name="tracking_ref" maxlength="40"></div>
    <p class="dlg-note">Moving the order forward updates the shipping status for you. Use this form only to correct details.</p>
    <div class="dlg-foot"><button class="btn btn-outline" type="button" data-close>Cancel</button><button class="btn btn-primary" type="submit">Save</button></div>
  </form>
</dialog>
<?php include __DIR__ . '/footer.php'; ?>
