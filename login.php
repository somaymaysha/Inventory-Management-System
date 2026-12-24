<?php
require_once __DIR__ . '/connect.php';
require_once __DIR__ . '/functions.php';

function back_with_error(string $msg): void {
    $_SESSION['login_error'] = $msg;
    header('Location: index.php#login');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: index.php');
    exit;
}
if (!hash_equals($_SESSION['csrf'] ?? '', $_POST['csrf'] ?? '')) {
    back_with_error('Your session expired. Please try again.');
}
if ($pdo === null) {
    back_with_error($DB_ERROR);
}

$sectionChoice = $_POST['section'] ?? '';
$username      = trim($_POST['username'] ?? '');
$password      = $_POST['password'] ?? '';

if ($sectionChoice === '' || $username === '' || $password === '') {
    back_with_error('Please choose your section and enter your username and password.');
}

$stmt = $pdo->prepare(
    'SELECT u.id, u.full_name, u.password_hash, u.role, u.section_id, s.name AS section_name, s.area AS section_area
     FROM users u LEFT JOIN sections s ON s.id = u.section_id
     WHERE u.username = ?'
);
$stmt->execute([$username]);
$user = $stmt->fetch();

$ok = $user && password_verify($password, $user['password_hash']);

if ($ok) {
    if ($sectionChoice === 'admin') {
        // "Admin" option: only admin accounts may use it
        $ok = ($user['role'] === 'admin');
    } else {
        // A section option: the employee must belong to exactly that section
        $ok = ($user['role'] === 'employee' && (int)$user['section_id'] === (int)$sectionChoice);
    }
}

if (!$ok) {
    // One generic message so nobody can guess which part was wrong
    back_with_error('Incorrect section, username or password.');
}

session_regenerate_id(true);
$_SESSION['user_id']      = (int)$user['id'];
$_SESSION['full_name']    = $user['full_name'];
$_SESSION['role']         = $user['role'];
$_SESSION['section_id']   = $user['section_id'] !== null ? (int)$user['section_id'] : null;
$_SESSION['section_name'] = $user['section_name'] ?? 'All sections';
$_SESSION['section_area'] = $user['section_area'] ?? null;
unset($_SESSION['login_error']);

header('Location: ' . ($user['role'] === 'admin' ? 'admin.php' : 'dashboard.php'));
exit;
