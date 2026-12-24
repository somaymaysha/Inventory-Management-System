<?php
require_once __DIR__ . '/connect.php';
require_once __DIR__ . '/functions.php';

// Already signed in: go straight to the system
if (is_logged_in()) {
    header('Location: ' . (is_admin() ? 'admin.php' : 'dashboard.php'));
    exit;
}

$sections = [];
if ($pdo !== null) {
    $sections = $pdo->query('SELECT id, name FROM sections ORDER BY id')->fetchAll();
}
$error = $_SESSION['login_error'] ?? null;
unset($_SESSION['login_error']);
?>
<?php $page_mode = 'login'; $page_title = 'Sign in'; include __DIR__ . '/header.php'; ?>

  <div class="utility">
    <div class="utility-inner">
      <div><span>Crown Knitwear Ltd.</span><span>Gazipur, Bangladesh</span></div>
      <div><span>Sweater Division</span><span>Staff access only</span></div>
    </div>
  </div>

  <div class="photo" aria-hidden="true"></div>

  <main class="login-main hero">
    <div class="hero-copy">
      <h1><span>Crown Knitwear<br>Inventory Management System</span></h1>
      <p class="lead">Sign in with your section to see current stock, orders and shipments.</p>
    </div>

    <div class="login-card" id="login">
      <h2>Sign in</h2>
      <p class="sub">Choose your section, then enter your details.</p>

      <?php if ($DB_ERROR): ?><div class="alert alert-error"><?= e($DB_ERROR) ?></div><?php endif; ?>
      <?php if ($error): ?><div class="alert alert-error" role="alert"><?= e($error) ?></div><?php endif; ?>

      <form action="login.php" method="post" autocomplete="off">
        <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">

        <label for="section">Section</label>
        <div class="select-wrap">
          <select id="section" name="section" required>
            <option value="" disabled selected>Select your section</option>
            <option value="admin">Admin (all sections)</option>
            <?php foreach ($sections as $s): ?>
              <option value="<?= (int)$s['id'] ?>"><?= e($s['name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>

        <label for="username">Username</label>
        <input id="username" name="username" type="text" placeholder="Your username" required>

        <label for="password">Password</label>
        <div class="pw-wrap">
          <input id="password" name="password" type="password" placeholder="Your password" required>
          <button type="button" class="pw-toggle" id="pwToggle" aria-label="Show password">Show</button>
        </div>

        <button class="btn btn-primary btn-block" type="submit">Sign in &rarr;</button>
      </form>

      <p class="hint">Demo: <code>admin</code> / <code>admin123</code>, or <code>knitting</code> / <code>staff123</code> (Knitting section).</p>
    </div>
  </main>

  <footer class="login-foot">
    <div class="foot-meta"><span>&copy; 2026 Crown Knitwear Ltd.</span></div>
  </footer>

  <?php include __DIR__ . '/footer.php'; ?>
