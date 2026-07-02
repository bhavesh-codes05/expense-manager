<?php
session_start();
require("../config/db.php");
include("../includes/header.php");

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

$user_id = $_SESSION['user_id'];
$message = '';
$message_type = '';

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $month = (int)($_POST['month'] ?? 0);
    $year = (int)($_POST['year'] ?? 0);
    $budget_amount = filter_var($_POST['budget_amount'] ?? 0, FILTER_VALIDATE_FLOAT);

    // Validate inputs
    if ($month < 1 || $month > 12) {
        $message = "Invalid month selected.";
        $message_type = "danger";
    } elseif ($year < 2000 || $year > 2100) {
        $message = "Invalid year selected.";
        $message_type = "danger";
    } elseif ($budget_amount === false || $budget_amount <= 0) {
        $message = "Budget amount must be a positive number.";
        $message_type = "danger";
    } else {
        // Check if budget exists
        $stmt_check = $conn->prepare("SELECT id FROM budgets WHERE user_id = ? AND month = ? AND year = ?");
        if ($stmt_check === false) {
            $message = "Database error. Please try again.";
            $message_type = "danger";
        } else {
            $stmt_check->bind_param("iii", $user_id, $month, $year);
            if (!$stmt_check->execute()) {
                $message = "Database error. Please try again.";
                $message_type = "danger";
                $stmt_check->close();
            } else {
                $result = $stmt_check->get_result();
                $exists = $result->num_rows > 0;
                $stmt_check->close();

                if ($exists) {
                    // Update existing budget
                    $stmt_update = $conn->prepare("UPDATE budgets SET amount = ? WHERE user_id = ? AND month = ? AND year = ?");
                    if ($stmt_update === false) {
                        $message = "Database error. Please try again.";
                        $message_type = "danger";
                    } else {
                        $stmt_update->bind_param("diii", $budget_amount, $user_id, $month, $year);
                        if ($stmt_update->execute()) {
                            $message = "Budget updated successfully!";
                            $message_type = "success";
                        } else {
                            $message = "Failed to update budget: " . $stmt_update->error;
                            $message_type = "danger";
                        }
                        $stmt_update->close();
                    }
                } else {
                    // Insert new budget
                    $stmt_insert = $conn->prepare("INSERT INTO budgets (user_id, month, year, amount) VALUES (?, ?, ?, ?)");
                    if ($stmt_insert === false) {
                        $message = "Database error. Please try again.";
                        $message_type = "danger";
                    } else {
                        $stmt_insert->bind_param("iiid", $user_id, $month, $year, $budget_amount);
                        if ($stmt_insert->execute()) {
                            $message = "Budget set successfully!";
                            $message_type = "success";
                        } else {
                            $message = "Failed to set budget: " . $stmt_insert->error;
                            $message_type = "danger";
                        }
                        $stmt_insert->close();
                    }
                }
            }
        }
    }
}

// Get selected month/year from GET or use current
$selected_month = isset($_GET['month']) ? (int)$_GET['month'] : (int)date('m');
$selected_year = isset($_GET['year']) ? (int)$_GET['year'] : (int)date('Y');

if ($selected_month < 1 || $selected_month > 12) {
    $selected_month = (int)date('m');
}
if ($selected_year < 2000 || $selected_year > 2100) {
    $selected_year = (int)date('Y');
}

// Get budget for selected month/year
$budget_amount = 0;
$stmt_budget = $conn->prepare("SELECT amount FROM budgets WHERE user_id = ? AND month = ? AND year = ?");
if ($stmt_budget !== false) {
    $stmt_budget->bind_param("iii", $user_id, $selected_month, $selected_year);
    if ($stmt_budget->execute()) {
        $result_budget = $stmt_budget->get_result();
        if ($result_budget && $row = $result_budget->fetch_assoc()) {
            $budget_amount = $row['amount'];
        }
    }
    $stmt_budget->close();
}

// Calculate total expenses for selected month/year
$start_date = sprintf("%04d-%02d-01", $selected_year, $selected_month);
$end_date = date("Y-m-t", strtotime($start_date));

$total_expenses = 0;
$stmt_expenses = $conn->prepare("SELECT SUM(amount) as total FROM expenses WHERE user_id = ? AND expense_date >= ? AND expense_date <= ?");
if ($stmt_expenses !== false) {
    $stmt_expenses->bind_param("iss", $user_id, $start_date, $end_date);
    if ($stmt_expenses->execute()) {
        $result_expenses = $stmt_expenses->get_result();
        if ($result_expenses && $row = $result_expenses->fetch_assoc()) {
            $total_expenses = $row['total'] ?? 0;
        }
    }
    $stmt_expenses->close();
}

// Calculate remaining amount
$remaining = $budget_amount - $total_expenses;
$is_over_budget = $total_expenses > $budget_amount && $budget_amount > 0;

$month_names = [
    1 => "January", 2 => "February", 3 => "March", 4 => "April",
    5 => "May", 6 => "June", 7 => "July", 8 => "August",
    9 => "September", 10 => "October", 11 => "November", 12 => "December"
];
?>

<div class="container mt-4">
    <div class="row">
        <div class="col-md-12">
            <h3 class="mb-4">Monthly Budget</h3>

            <?php if ($message): ?>
                <div class="alert alert-<?php echo $message_type; ?> alert-dismissible fade show" role="alert">
                    <?php echo htmlspecialchars($message); ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>

            <!-- Month/Year Selector -->
            <div class="card shadow-sm mb-4">
                <div class="card-body">
                    <h5 class="card-title">Select Month & Year</h5>
                    <form method="GET" action="monthly_budget.php" class="row g-3">
                        <div class="col-md-4">
                            <label for="month" class="form-label">Month</label>
                            <select class="form-select" id="month" name="month" required>
                                <?php for ($m = 1; $m <= 12; $m++): ?>
                                    <option value="<?php echo $m; ?>" <?php echo $selected_month == $m ? 'selected' : ''; ?>>
                                        <?php echo $month_names[$m]; ?>
                                    </option>
                                <?php endfor; ?>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label for="year" class="form-label">Year</label>
                            <input type="number" class="form-control" id="year" name="year" 
                                   value="<?php echo $selected_year; ?>" min="2000" max="2100" required>
                        </div>
                        <div class="col-md-4 d-flex align-items-end">
                            <button type="submit" class="btn btn-primary w-100">View/Set Budget</button>
                        </div>
                    </form>
                </div>
            </div>

            <!-- Set Budget Form -->
            <div class="card shadow-sm mb-4">
                <div class="card-header bg-dark text-white">
                    <h5 class="mb-0">Set Budget for <?php echo htmlspecialchars($month_names[$selected_month] . " " . $selected_year); ?></h5>
                </div>
                <div class="card-body">
                    <form method="POST" action="monthly_budget.php">
                        <input type="hidden" name="month" value="<?php echo $selected_month; ?>">
                        <input type="hidden" name="year" value="<?php echo $selected_year; ?>">
                        <div class="mb-3">
                            <label for="budget_amount" class="form-label">Budget Amount (₹)</label>
                            <input type="number" step="0.01" min="0.01" class="form-control" id="budget_amount" 
                                   name="budget_amount" value="<?php echo $budget_amount > 0 ? $budget_amount : ''; ?>" required>
                            <small class="text-muted">Enter the total budget for this month.</small>
                        </div>
                        <button type="submit" class="btn btn-dark">
                            <?php echo $budget_amount > 0 ? 'Update Budget' : 'Set Budget'; ?>
                        </button>
                    </form>
                </div>
            </div>

            <!-- Budget Summary -->
            <?php if ($budget_amount > 0): ?>
                <div class="card shadow-sm">
                    <div class="card-header bg-primary text-white">
                        <h5 class="mb-0">Budget Summary - <?php echo htmlspecialchars($month_names[$selected_month] . " " . $selected_year); ?></h5>
                    </div>
                    <div class="card-body">
                        <?php if ($is_over_budget): ?>
                            <div class="alert alert-danger">
                                <strong>⚠️ WARNING:</strong> You have exceeded your budget for this month!
                            </div>
                        <?php endif; ?>

                        <div class="row">
                            <div class="col-md-4 mb-3">
                                <div class="p-3 bg-light rounded">
                                    <h6 class="text-muted mb-1">Budget Amount</h6>
                                    <h4 class="mb-0">₹<?php echo number_format($budget_amount, 2); ?></h4>
                                </div>
                            </div>
                            <div class="col-md-4 mb-3">
                                <div class="p-3 bg-light rounded">
                                    <h6 class="text-muted mb-1">Total Spent</h6>
                                    <h4 class="mb-0">₹<?php echo number_format($total_expenses, 2); ?></h4>
                                </div>
                            </div>
                            <div class="col-md-4 mb-3">
                                <div class="p-3 rounded <?php echo $remaining >= 0 ? 'bg-success bg-opacity-10' : 'bg-danger bg-opacity-10'; ?>">
                                    <h6 class="text-muted mb-1">Remaining Amount</h6>
                                    <h4 class="mb-0 <?php echo $remaining >= 0 ? 'text-success' : 'text-danger'; ?>">
                                        ₹<?php echo number_format($remaining, 2); ?>
                                    </h4>
                                </div>
                            </div>
                        </div>
                        <div class="mt-3">
                            <form method="POST" action="delete_budget.php" onsubmit="return confirm('Delete budget for this month?');">
                                <input type="hidden" name="month" value="<?php echo $selected_month; ?>">
                                <input type="hidden" name="year" value="<?php echo $selected_year; ?>">
                                <button type="submit" class="btn btn-danger">Delete Budget</button>
                            </form>
                        </div>
                    </div>
                </div>
            <?php else: ?>
                <div class="card shadow-sm">
                    <div class="card-body">
                        <div class="alert alert-info">
                            <strong>No Budget Set</strong><br>
                            Set a budget for <?php echo htmlspecialchars($month_names[$selected_month] . " " . $selected_year); ?> to track your spending.
                        </div>
                    </div>
                </div>
            <?php endif; ?>

            <div class="mt-4">
                <a href="dashboard.php" class="btn btn-outline-secondary">Back to Dashboard</a>
            </div>
        </div>
    </div>
</div>

<?php include("../includes/footer.php"); ?>

