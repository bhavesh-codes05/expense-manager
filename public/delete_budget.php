<?php
session_start();
require(__DIR__ . '/../config/db.php');

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

$user_id = $_SESSION['user_id'];

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: monthly_budget.php');
    exit;
}

$month = isset($_POST['month']) ? (int)$_POST['month'] : 0;
$year = isset($_POST['year']) ? (int)$_POST['year'] : 0;

if ($month < 1 || $month > 12 || $year < 2000 || $year > 2100) {
    header('Location: monthly_budget.php');
    exit;
}

$stmt = $conn->prepare('DELETE FROM budgets WHERE user_id = ? AND month = ? AND year = ?');
if ($stmt === false) {
    header('Location: monthly_budget.php?month=' . $month . '&year=' . $year);
    exit;
}

$stmt->bind_param('iii', $user_id, $month, $year);
$stmt->execute();
$affected = $stmt->affected_rows;
$stmt->close();

// Determine safe redirect target
$allowed = ['dashboard.php', 'expenses.php', 'monthly_budget.php'];
$ret = $_POST['return'] ?? '';
$redirect = 'monthly_budget.php?month=' . $month . '&year=' . $year;
if ($ret) {
    $path = parse_url($ret, PHP_URL_PATH) ?: $ret;
    $base = basename($path);
    if (in_array($base, $allowed, true)) {
        if ($base === 'expenses.php') {
            $redirect = 'expenses.php';
        } elseif ($base === 'dashboard.php') {
            $redirect = 'dashboard.php';
        } else {
            $redirect = 'monthly_budget.php?month=' . $month . '&year=' . $year;
        }
    }
}

header('Location: ' . $redirect);
exit;

?>
