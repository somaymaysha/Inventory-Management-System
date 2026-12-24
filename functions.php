<?php
/*
 * functions.php - helpers shared by every page:
 *   sessions and login checks, page access per role, stock status rules,
 *   flash messages, and the order flow with its automatic stock updates.
 * Pages load it with:  require_once __DIR__ . '/functions.php';
 */
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

function is_logged_in(): bool {
    return isset($_SESSION['user_id']);
}

function is_admin(): bool {
    return ($_SESSION['role'] ?? '') === 'admin';
}

/* Call at the top of any page that needs a signed-in user. */
function require_login(): void {
    if (!is_logged_in()) {
        header('Location: index.php#login');
        exit;
    }
}

/* Call at the top of admin-only pages. */
function require_admin(): void {
    require_login();
    if (!is_admin()) {
        header('Location: dashboard.php');
        exit;
    }
}

function csrf_token(): string {
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function e(?string $s): string {
    return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
}


/* ---- Stock status thresholds -------------------------------------
 * quantity <= reorder level          -> "Restock now"  (red)
 * quantity <= reorder level x 1.5    -> "Running low"  (amber)
 * otherwise                          -> "In stock"     (green)
 * Change LOW_FACTOR to make the warning earlier or later.            */
const LOW_FACTOR = 1.5;

function stock_status(float $qty, float $reorder): array {
    if ($qty <= $reorder)              return ['Restock now', 'crit'];
    if ($qty <= $reorder * LOW_FACTOR) return ['Running low', 'low'];
    return ['In stock', 'ok'];
}

/* Width of the little bar under the quantity (0-100) */
function stock_pct(float $qty, float $reorder): int {
    $max = max($reorder * 2.5, 1);
    return (int)min(100, round($qty / $max * 100));
}

function fmt_qty($n): string {
    $s = number_format((float)$n, 2, '.', ',');
    return rtrim(rtrim($s, '0'), '.');
}

/* ---- Who can open which page ------------------------------------- */
function accessible_pages(): array {
    if (is_admin()) {
        return ['dashboard', 'admin', 'materials', 'products', 'orders'];
    }
    switch ($_SESSION['section_area'] ?? '') {
        case 'raw_materials':     return ['dashboard', 'materials'];
        case 'finished_products': return ['dashboard', 'products'];
        default:                  return ['dashboard', 'orders'];   // shipping section
    }
}

function require_page(string $page): void {
    require_login();
    if (!in_array($page, accessible_pages(), true)) {
        flash_set('error', 'Your section does not have access to that page.');
        header('Location: dashboard.php');
        exit;
    }
}

/* Raw material categories the signed-in user may manage (admin = all) */
function allowed_categories(PDO $pdo): array {
    if (is_admin()) {
        return $pdo->query('SELECT id, name FROM stock_categories ORDER BY id')->fetchAll();
    }
    $st = $pdo->prepare('SELECT id, name FROM stock_categories WHERE section_id = ? ORDER BY id');
    $st->execute([(int)($_SESSION['section_id'] ?? 0)]);
    return $st->fetchAll();
}

/* ---- Flash messages (shown once after a redirect) ---------------- */
function flash_set(string $type, string $msg): void {
    $_SESSION['flash'] = ['type' => $type, 'msg' => $msg];
}
function flash_get(): ?array {
    $f = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return $f;
}

/* ---- History log (feeds the history page later) ------------------ */
function log_history(PDO $pdo, string $type, int $itemId, float $delta, string $reason, ?int $orderId = null): void {
    $st = $pdo->prepare(
        'INSERT INTO stock_history (item_type, item_id, change_qty, reason, order_id, user_id, created_at)
         VALUES (?, ?, ?, ?, ?, ?, ?)'
    );
    $st->execute([$type, $itemId, $delta, $reason, $orderId, $_SESSION['user_id'], date('Y-m-d H:i:s')]);
}

/* Check the CSRF token on every POST */
function check_csrf(): void {
    if (!hash_equals($_SESSION['csrf'] ?? '', $_POST['csrf'] ?? '')) {
        flash_set('error', 'Your session expired. Please try again.');
        header('Location: ' . basename($_SERVER['SCRIPT_NAME']));
        exit;
    }
}


const ORDER_FLOW = ['Placed', 'In Production', 'Completed', 'Shipped', 'Delivered'];

const DEFAULT_ROUTE = [
    'Sea' => 'Gazipur (private road) > Chattogram Port > by sea',
    'Air' => 'Gazipur (private road) > Hazrat Shahjalal Intl Airport > by air',
];

/* Colour class for an order status pill */
function order_pill(string $status): string {
    return ['Placed' => 'neutral', 'In Production' => 'low', 'Completed' => 'info', 'Shipped' => 'violet', 'Delivered' => 'ok'][$status] ?? 'neutral';
}

/* Days until the deadline (negative = overdue) */
function days_left(string $deadline): int {
    return (int)floor((strtotime($deadline) - strtotime(date('Y-m-d'))) / 86400);
}

function next_order_no(PDO $pdo): string {
    $y  = date('Y');
    $st = $pdo->prepare('SELECT order_no FROM orders WHERE order_no LIKE ?');
    $st->execute(["CK-$y-%"]);
    $max = 0;
    foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $n) { $max = max($max, (int)substr($n, 8)); }
    return sprintf('CK-%s-%04d', $y, $max + 1);
}

function get_order(PDO $pdo, int $id): ?array {
    if ($id <= 0) return null;
    $st = $pdo->prepare('SELECT * FROM orders WHERE id = ?');
    $st->execute([$id]);
    return $st->fetch() ?: null;
}

/* Products on an order, with how many are in the finished-goods warehouse */
function order_items(PDO $pdo, int $orderId): array {
    $st = $pdo->prepare('SELECT oi.id, oi.product_id, oi.quantity, p.sku, p.name, p.product_type, p.quantity_in_stock AS stock
                         FROM order_items oi JOIN products p ON p.id = oi.product_id
                         WHERE oi.order_id = ? ORDER BY oi.id');
    $st->execute([$orderId]);
    return $st->fetchAll();
}

/*
 * Finished pieces, one row per product line on a finished order.
 * Only orders that are made appear: "Completed" = To be shipped,
 * "Shipped" or "Delivered" = Shipped. Not-yet-shipped rows come first.
 * $type limits the list to one product type (Sweater, Hoodie, ...).
 */
function finished_lines(PDO $pdo, string $type = ''): array {
    $sql = "SELECT oi.id, oi.quantity, p.name, p.sku, p.product_type,
                   o.id AS order_id, o.order_no, o.buyer_company, o.deadline, o.status AS order_status
            FROM order_items oi
            JOIN orders o   ON o.id = oi.order_id
            JOIN products p ON p.id = oi.product_id
            WHERE o.status IN ('Completed', 'Shipped', 'Delivered')" . ($type !== '' ? ' AND p.product_type = ?' : '') . "
            ORDER BY (o.status = 'Completed') DESC, o.deadline ASC, o.order_no, oi.id";
    $st = $pdo->prepare($sql);
    $st->execute($type !== '' ? [$type] : []);
    $rows = $st->fetchAll();
    foreach ($rows as &$r) { $r['shipped'] = $r['order_status'] !== 'Completed'; }
    unset($r);
    return $rows;
}

/* Raw materials an order needs (product recipe x quantity) vs what is in stock */
function order_material_needs(PDO $pdo, int $orderId): array {
    $st = $pdo->prepare('SELECT m.id, m.name, m.unit, m.quantity AS stock, m.reorder_level AS rl,
                                SUM(pm.qty_per_unit * oi.quantity) AS need
                         FROM order_items oi
                         JOIN product_materials pm ON pm.product_id = oi.product_id
                         JOIN raw_materials m ON m.id = pm.material_id
                         WHERE oi.order_id = ?
                         GROUP BY m.id, m.name, m.unit, m.quantity, m.reorder_level
                         ORDER BY m.name');
    $st->execute([$orderId]);
    return $st->fetchAll();
}

/* Order ids (still "Placed") whose materials are not all in stock */
function orders_short_on_materials(PDO $pdo): array {
    $rows = $pdo->query("SELECT oi.order_id, m.quantity AS stock, SUM(pm.qty_per_unit * oi.quantity) AS need
                         FROM order_items oi
                         JOIN orders o ON o.id = oi.order_id AND o.status = 'Placed'
                         JOIN product_materials pm ON pm.product_id = oi.product_id
                         JOIN raw_materials m ON m.id = pm.material_id
                         GROUP BY oi.order_id, m.id, m.quantity")->fetchAll();
    $short = [];
    foreach ($rows as $r) { if ((float)$r['need'] > (float)$r['stock']) $short[(int)$r['order_id']] = true; }
    return $short;
}

/*
 * Move an order one step forward and update stock automatically:
 *   Placed        -> In Production : raw materials are used up
 *   In Production -> Completed     : finished products are added to stock
 *   Completed     -> Shipped       : finished products leave stock, shipment goes in transit
 *   Shipped       -> Delivered     : shipment marked delivered
 * Returns [success, message].
 */
function advance_order(PDO $pdo, int $id): array {
    $o = get_order($pdo, $id);
    if (!$o) return [false, 'That order no longer exists.'];
    $i = array_search($o['status'], ORDER_FLOW, true);
    if ($i === false || $i >= count(ORDER_FLOW) - 1) return [false, 'This order is already delivered.'];
    $next = ORDER_FLOW[$i + 1];
    $now  = date('Y-m-d H:i:s');
    $items = order_items($pdo, $id);
    if (!$items) return [false, 'Add at least one product to the order first.'];

    $pdo->beginTransaction();
    try {
        if ($next === 'In Production') {
            $needs = order_material_needs($pdo, $id);
            $short = [];
            foreach ($needs as $n) {
                if ((float)$n['need'] > (float)$n['stock']) {
                    $short[] = $n['name'] . ' (short by ' . fmt_qty((float)$n['need'] - (float)$n['stock']) . ' ' . $n['unit'] . ')';
                }
            }
            if ($short) { $pdo->rollBack(); return [false, 'Not enough raw material to start production: ' . implode(', ', $short) . '.']; }
            foreach ($needs as $n) {
                $pdo->prepare('UPDATE raw_materials SET quantity = quantity - ?, last_updated = ? WHERE id = ?')->execute([$n['need'], $now, $n['id']]);
                log_history($pdo, 'raw_material', (int)$n['id'], -(float)$n['need'], 'Used in production', $id);
            }
        } elseif ($next === 'Completed') {
            foreach ($items as $it) {
                $pdo->prepare('UPDATE products SET quantity_in_stock = quantity_in_stock + ?, last_updated = ? WHERE id = ?')->execute([$it['quantity'], $now, $it['product_id']]);
                log_history($pdo, 'product', (int)$it['product_id'], (float)$it['quantity'], 'Production completed', $id);
            }
            $pdo->prepare("UPDATE shipments SET status = 'Ready for Dispatch' WHERE order_id = ?")->execute([$id]);
        } elseif ($next === 'Shipped') {
            // Several lines can use the same product, so total them first
            $byProduct = [];
            foreach ($items as $it) { $byProduct[$it['product_id']] = ($byProduct[$it['product_id']] ?? 0) + (int)$it['quantity']; }
            foreach ($byProduct as $pid => $qty) {
                $st = $pdo->prepare('SELECT name, quantity_in_stock FROM products WHERE id = ?');
                $st->execute([$pid]);
                $p = $st->fetch();
                if (!$p || (int)$p['quantity_in_stock'] < $qty) { $pdo->rollBack(); return [false, 'Not enough finished stock of ' . ($p['name'] ?? 'a product') . ' to ship this order.']; }
            }
            foreach ($byProduct as $pid => $qty) {
                $pdo->prepare('UPDATE products SET quantity_in_stock = quantity_in_stock - ?, last_updated = ? WHERE id = ?')->execute([$qty, $now, $pid]);
                log_history($pdo, 'product', (int)$pid, -(float)$qty, 'Order shipped', $id);
            }
            $ref = 'CKT-' . date('ymd') . '-' . str_pad((string)$id, 3, '0', STR_PAD_LEFT);
            $pdo->prepare("UPDATE shipments SET status = 'In Transit', ship_date = ?, tracking_ref = COALESCE(tracking_ref, ?) WHERE order_id = ?")->execute([date('Y-m-d'), $ref, $id]);
        } elseif ($next === 'Delivered') {
            $pdo->prepare("UPDATE shipments SET status = 'Delivered', ship_date = COALESCE(ship_date, ?) WHERE order_id = ?")->execute([date('Y-m-d'), $id]);
        }
        $pdo->prepare('UPDATE orders SET status = ? WHERE id = ?')->execute([$next, $id]);
        $pdo->commit();
    } catch (Throwable $t) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        return [false, 'The database refused that change. Nothing was updated.'];
    }
    $notes = [
        'In Production' => 'Raw materials were deducted from stock.',
        'Completed'     => 'Finished products were added to stock.',
        'Shipped'       => 'Finished products were taken out of stock and the shipment is in transit.',
        'Delivered'     => 'Shipment marked as delivered.',
    ];
    return [true, $o['order_no'] . ' is now "' . $next . '". ' . $notes[$next]];
}

/* What the next step will do, shown on the button's confirm box */
function next_step_note(string $status): string {
    return [
        'Placed'        => 'Starting production will use up the raw materials for this order.',
        'In Production' => 'Completing the order will add the finished products to stock.',
        'Completed'     => 'Shipping the order will take the finished products out of stock.',
        'Shipped'       => 'This marks the shipment as delivered.',
    ][$status] ?? '';
}
