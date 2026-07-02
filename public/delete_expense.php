<?php
session_start();
require(__DIR__ . '/../config/db.php');

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

$user_id = $_SESSION['user_id'];

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: expenses.php');
    exit;
}

$id = isset($_POST['id']) ? (int)$_POST['id'] : 0;
$month = isset($_POST['month']) ? trim($_POST['month']) : '';

if ($id <= 0) {
    header('Location: expenses.php' . ($month ? '?month=' . urlencode($month) : ''));
    exit;
}

$stmt = $conn->prepare('DELETE FROM expenses WHERE id = ? AND user_id = ?');
if ($stmt === false) {
    header('Location: expenses.php' . ($month ? '?month=' . urlencode($month) : ''));
    exit;
}

$stmt->bind_param('ii', $id, $user_id);
$stmt->execute();
$affected = $stmt->affected_rows;
$stmt->close();

// Redirect back to expenses for the selected month (if provided) so charts/pages reload
// Determine safe redirect target
$allowed = ['dashboard.php', 'expenses.php', 'monthly_budget.php'];
$ret = $_POST['return'] ?? '';
$redirect = 'expenses.php';
if ($ret) {
    $path = parse_url($ret, PHP_URL_PATH) ?: $ret;
    $base = basename($path);
    if (in_array($base, $allowed, true)) {
        // If returning to expenses or monthly_budget, preserve month/year when possible
        if ($base === 'expenses.php' && $month) {
            $redirect = 'expenses.php?month=' . urlencode($month);
        } elseif ($base === 'monthly_budget.php' && isset($_POST['year'])) {
            $redirect = 'monthly_budget.php?month=' . urlencode($month) . '&year=' . urlencode((int)$_POST['year']);
        } else {
            $redirect = $base;
        }
    }
} else {
    if ($month) {
        $redirect = 'expenses.php?month=' . urlencode($month);
    }
}

header('Location: ' . $redirect);
exit;

?>
