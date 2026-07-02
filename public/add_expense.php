<?php
session_start();
require("../config/db.php");
include("../includes/header.php");

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

$user_id = $_SESSION['user_id'];
$message = "";
$message_type = "";

// Handle form submit
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $category = trim($_POST['category'] ?? '');
    $amount   = filter_var($_POST['amount'] ?? 0, FILTER_VALIDATE_FLOAT);
    $method   = trim($_POST['payment_method'] ?? '');
    $note     = trim($_POST['note'] ?? '');
    $date     = $_POST['expense_date'] ?? date('Y-m-d');

    // Validate date format
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
        $date = date('Y-m-d');
    }

    if ($category === '' || $amount === false || $amount <= 0 || $method === '') {
        $message = "Please fill all required fields correctly.";
        $message_type = "danger";
    } else {
        $stmt = $conn->prepare("INSERT INTO expenses (user_id, category, amount, payment_method, note, expense_date) VALUES (?, ?, ?, ?, ?, ?)");
        if ($stmt === false) {
            $message = "Database error. Please try again.";
            $message_type = "danger";
        } else {
            $stmt->bind_param("isdsss", $user_id, $category, $amount, $method, $note, $date);

            if ($stmt->execute()) {
                // After adding expense, check budgets and create alerts if needed
                $expense_month_year = date('Y-m', strtotime($date));

                // Fetch budget for this user, category and month_year
                $budget_limit = 0.0;
                $stmt_budget = $conn->prepare("SELECT amount_limit FROM budgets WHERE user_id = ? AND category = ? AND month_year = ?");
                if ($stmt_budget !== false) {
                    $stmt_budget->bind_param("iss", $user_id, $category, $expense_month_year);
                    if ($stmt_budget->execute()) {
                        $res_b = $stmt_budget->get_result();
                        if ($res_b && $row_b = $res_b->fetch_assoc()) {
                            $budget_limit = (float)$row_b['amount_limit'];
                        }
                    }
                    $stmt_budget->close();
                }

                if ($budget_limit > 0) {
                    // Total spent in this category and month
                    $total_spent = 0.0;
                    $stmt_total = $conn->prepare(
                        "SELECT SUM(amount) AS total 
                         FROM expenses 
                         WHERE user_id = ? AND category = ? AND DATE_FORMAT(expense_date, '%Y-%m') = ?"
                    );
                    if ($stmt_total !== false) {
                        $stmt_total->bind_param("iss", $user_id, $category, $expense_month_year);
                        if ($stmt_total->execute()) {
                            $res_t = $stmt_total->get_result();
                            if ($res_t && $row_t = $res_t->fetch_assoc()) {
                                $total_spent = (float)($row_t['total'] ?? 0);
                            }
                        }
                        $stmt_total->close();
                    }

                    if ($total_spent > 0) {
                        $ratio = $total_spent / $budget_limit;

                        // Helper to insert alert if not already present
                        $createAlert = function($type, $msg) use ($conn, $user_id, $category, $expense_month_year) {
                            // Check if alert already exists for this user/category/month/type
                            $stmt_check = $conn->prepare(
                                "SELECT id FROM alerts 
                                 WHERE user_id = ? AND category = ? AND month_year = ? AND type = ? LIMIT 1"
                            );
                            if ($stmt_check === false) {
                                return;
                            }
                            $stmt_check->bind_param("isss", $user_id, $category, $expense_month_year, $type);
                            if (!$stmt_check->execute()) {
                                $stmt_check->close();
                                return;
                            }
                            $res_c = $stmt_check->get_result();
                            $exists = $res_c && $res_c->num_rows > 0;
                            $stmt_check->close();

                            if ($exists) {
                                return;
                            }

                            $stmt_ins = $conn->prepare(
                                "INSERT INTO alerts (user_id, category, month_year, type, message) 
                                 VALUES (?, ?, ?, ?, ?)"
                            );
                            if ($stmt_ins === false) {
                                return;
                            }
                            $stmt_ins->bind_param("issss", $user_id, $category, $expense_month_year, $type, $msg);
                            $stmt_ins->execute();
                            $stmt_ins->close();
                        };

                        // 80% alert
                        if ($ratio >= 0.8 && $ratio < 1.0) {
                            $msg = "You have used " . number_format($ratio * 100, 1) . "% of your budget for {$category} in {$expense_month_year}.";
                            $createAlert('80_percent', $msg);
                        }

                        // Over budget alert
                        if ($ratio >= 1.0) {
                            $msg = "You exceeded your budget for {$category} in {$expense_month_year}. Total spent: ₹" . number_format($total_spent, 2);
                            $createAlert('over_budget', $msg);
                        }
                    }
                }

                $_SESSION['success'] = "Expense added successfully!";
                header("Location: add_expense.php");
                exit;
            } else {
                $message = "Failed to add expense: " . $stmt->error;
                $message_type = "danger";
            }
            $stmt->close();
        }
    }
}

// Display success message from session
if (isset($_SESSION['success'])) {
    $message = $_SESSION['success'];
    $message_type = "success";
    unset($_SESSION['success']);
}
?>

<div class="container">
  <div class="row justify-content-center">
    <div class="col-md-6 bg-white p-4 rounded shadow-sm">
      <h3 class="mb-3">Add Expense</h3>

      <?php if ($message): ?>
        <div class="alert alert-<?php echo $message_type; ?> alert-dismissible fade show" role="alert">
          <?php echo htmlspecialchars($message); ?>
          <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
      <?php endif; ?>

      <form method="post">
        <div class="mb-3">
          <label class="form-label">Category *</label>
          <select name="category" class="form-select" required>
            <option value="">Select category</option>
            <option value="Food">Food</option>
            <option value="Bills">Bills</option>
            <option value="Transport">Transport</option>
            <option value="Shopping">Shopping</option>
            <option value="Entertainment">Entertainment</option>
            <option value="Other">Other</option>
          </select>
        </div>

        <div class="mb-3">
          <label class="form-label">Amount *</label>
          <input type="number" step="0.01" name="amount" class="form-control" required>
        </div>

        <div class="mb-3">
          <label class="form-label">Payment Method *</label>
          <select name="payment_method" class="form-select" required>
            <option value="">Select method</option>
            <option value="Cash">Cash</option>
            <option value="UPI">UPI</option>
            <option value="Card">Card</option>
            <option value="Net Banking">Net Banking</option>
          </select>
        </div>

        <div class="mb-3">
          <label class="form-label">Date</label>
          <input type="date" name="expense_date" class="form-control" value="<?php echo date('Y-m-d'); ?>">
        </div>

        <div class="mb-3">
          <label class="form-label">Note (optional)</label>
          <input type="text" name="note" class="form-control">
        </div>

        <button type="submit" class="btn btn-dark w-100">Save Expense</button>

        <div class="mt-3">
          <a href="expenses.php">View all expenses</a> |
          <a href="dashboard.php">Back to dashboard</a>
        </div>
      </form>
    </div>
  </div>
</div>

<?php include("../includes/footer.php"); ?>
