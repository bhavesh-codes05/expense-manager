<?php
session_start();
require("../config/db.php");
include("../includes/header.php");

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

$user_id = $_SESSION['user_id'];

$filter_month = $_GET['month'] ?? date('Y-m');
$start = $filter_month . "-01";
// Get last day of the month properly
$end = date("Y-m-t", strtotime($start));

$sql = "SELECT * FROM expenses 
        WHERE user_id = ? AND expense_date BETWEEN ? AND ?
        ORDER BY expense_date DESC, id DESC";

$stmt = $conn->prepare($sql);
if ($stmt === false) {
    die("Database error: " . $conn->error);
}
$stmt->bind_param("iss", $user_id, $start, $end);
if (!$stmt->execute()) {
    die("Database error: " . $stmt->error);
}
$result = $stmt->get_result();

// total for month
$total = 0;
$rows = [];
while ($row = $result->fetch_assoc()) {
    $rows[] = $row;
    $total += $row['amount'];
}
$stmt->close();
?>

<div class="container">
  <div class="d-flex justify-content-between align-items-center mb-3">
    <h3>Expenses</h3>
    <a href="add_expense.php" class="btn btn-dark btn-sm">+ Add Expense</a>
  </div>

  <form class="row g-2 mb-3" method="get">
    <div class="col-auto">
      <label class="col-form-label">Month:</label>
    </div>
    <div class="col-auto">
      <input type="month" name="month" class="form-control" value="<?php echo htmlspecialchars($filter_month); ?>">
    </div>
    <div class="col-auto">
      <button class="btn btn-outline-dark">Filter</button>
    </div>
  </form>

  <div class="mb-2">
    <strong>Total this month:</strong> ₹<?php echo number_format($total, 2); ?>
  </div>

  <div class="table-responsive bg-white rounded shadow-sm">
    <table class="table table-striped mb-0">
      <thead class="table-light">
        <tr>
          <th>Date</th>
          <th>Category</th>
          <th>Amount</th>
          <th>Method</th>
          <th>Note</th>
          <th>Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php if (count($rows) === 0): ?>
          <tr><td colspan="5" class="text-center text-muted">No expenses found.</td></tr>
        <?php else: ?>
          <?php foreach ($rows as $e): ?>
            <tr>
              <td><?php echo htmlspecialchars($e['expense_date']); ?></td>
              <td><?php echo htmlspecialchars($e['category']); ?></td>
              <td>₹<?php echo number_format($e['amount'], 2); ?></td>
              <td><?php echo htmlspecialchars($e['payment_method']); ?></td>
              <td><?php echo htmlspecialchars($e['note']); ?></td>
              <td>
                <form method="POST" action="delete_expense.php" onsubmit="return confirm('Delete this expense?');" style="display:inline">
                  <input type="hidden" name="id" value="<?php echo (int)$e['id']; ?>">
                  <input type="hidden" name="month" value="<?php echo htmlspecialchars($filter_month); ?>">
                  <button type="submit" class="btn btn-sm btn-danger">Delete</button>
                </form>
              </td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>

  <a href="dashboard.php" class="btn btn-link mt-3">Back to dashboard</a>
</div>

<?php include("../includes/footer.php"); ?>

