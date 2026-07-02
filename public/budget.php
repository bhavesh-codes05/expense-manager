<?php
session_start();
require("../config/db.php");
include("../includes/header.php");

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

$user_id = $_SESSION['user_id'];
$selected_month = $_GET['month'] ?? date('m');
$selected_year = $_GET['year'] ?? date('Y');

// Validate month and year
$selected_month = (int)$selected_month;
$selected_year = (int)$selected_year;
if ($selected_month < 1 || $selected_month > 12) {
    $selected_month = (int)date('m');
}
if ($selected_year < 2000 || $selected_year > 2100) {
    $selected_year = (int)date('Y');
}

// Initialize variables
$budget_amount = 0;
$total_expenses = 0;
$remaining = 0;
$percentage = 0;
$status = "No Budget";
$status_class = "secondary";

// Calculate date range for the selected month/year
$start_date = sprintf("%04d-%02d-01", $selected_year, $selected_month);
$end_date = date("Y-m-t", strtotime($start_date)); // Last day of the month

// Use JOIN to get budget and expenses in one query for better performance
$sql = "SELECT 
            COALESCE(b.amount, 0) as budget_amount,
            COALESCE(SUM(e.amount), 0) as total_expenses
        FROM users u
        LEFT JOIN budgets b ON u.id = b.user_id AND b.month = ? AND b.year = ?
        LEFT JOIN expenses e ON u.id = e.user_id AND e.expense_date >= ? AND e.expense_date <= ?
        WHERE u.id = ?
        GROUP BY u.id, b.amount";

$stmt = $conn->prepare($sql);
if ($stmt === false) {
    // Fallback to separate queries if JOIN fails
    $budget_amount = 0;
    $total_expenses = 0;
    
    $stmt_budget = $conn->prepare("SELECT amount FROM budgets WHERE user_id = ? AND month = ? AND year = ?");
    if ($stmt_budget !== false) {
        $stmt_budget->bind_param("iii", $user_id, $selected_month, $selected_year);
        if ($stmt_budget->execute()) {
            $result_budget = $stmt_budget->get_result();
            if ($result_budget && $row = $result_budget->fetch_assoc()) {
                $budget_amount = $row['amount'] ?? 0;
            }
        }
        $stmt_budget->close();
    }
    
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
} else {
    $stmt->bind_param("iissi", $selected_month, $selected_year, $start_date, $end_date, $user_id);
    if ($stmt->execute()) {
        $result = $stmt->get_result();
        if ($result && $row = $result->fetch_assoc()) {
            $budget_amount = $row['budget_amount'] ?? 0;
            $total_expenses = $row['total_expenses'] ?? 0;
        }
    }
    $stmt->close();
}

// Calculate remaining amount and percentage
if ($budget_amount > 0) {
    $remaining = $budget_amount - $total_expenses;
    $percentage = ($total_expenses / $budget_amount) * 100;
    
    // Determine status based on percentage
    if ($percentage <= 70) {
        $status = "Safe";
        $status_class = "success"; // green
    } elseif ($percentage > 70 && $percentage <= 100) {
        $status = "Warning";
        $status_class = "warning"; // orange
    } else {
        $status = "Over Budget";
        $status_class = "danger"; // red
    }
} else {
    // No budget set
    $status = "No Budget Set";
    $status_class = "secondary";
    $remaining = 0;
    $percentage = 0;
}

// Get month name for display
$month_names = [
    1 => "January", 2 => "February", 3 => "March", 4 => "April",
    5 => "May", 6 => "June", 7 => "July", 8 => "August",
    9 => "September", 10 => "October", 11 => "November", 12 => "December"
];
$month_name = $month_names[$selected_month] ?? "Unknown";
?>

<div class="container mt-4">
    <div class="row">
        <div class="col-md-12">
            <h3 class="mb-4">Budget vs Expense Comparison</h3>
            
            <!-- Month/Year Selection Form -->
            <div class="card mb-4 shadow-sm">
                <div class="card-body">
                    <h5 class="card-title">Select Month & Year</h5>
                    <form method="GET" action="budget.php" class="row g-3">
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
                            <button type="submit" class="btn btn-primary w-100">View Report</button>
                        </div>
                    </form>
                </div>
            </div>

            <!-- Budget Comparison Card -->
            <div class="card shadow-sm">
                <div class="card-header bg-primary text-white">
                    <h5 class="mb-0"><?php echo htmlspecialchars($month_name . " " . $selected_year); ?> - Budget Analysis</h5>
                </div>
                <div class="card-body">
                    <?php if ($budget_amount == 0): ?>
                        <div class="alert alert-info">
                            <strong>No Budget Set</strong><br>
                            You haven't set a budget for <?php echo htmlspecialchars($month_name . " " . $selected_year); ?>.
                            Please set a budget first to see the comparison.
                        </div>
                    <?php else: ?>
                        <!-- Budget Amount -->
                        <div class="row mb-3">
                            <div class="col-md-6">
                                <div class="p-3 bg-light rounded">
                                    <h6 class="text-muted mb-1">Budget Amount</h6>
                                    <h4 class="mb-0">₹<?php echo number_format($budget_amount, 2); ?></h4>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="p-3 bg-light rounded">
                                    <h6 class="text-muted mb-1">Total Spent</h6>
                                    <h4 class="mb-0">₹<?php echo number_format($total_expenses, 2); ?></h4>
                                </div>
                            </div>
                        </div>

                        <!-- Remaining Amount -->
                        <div class="row mb-3">
                            <div class="col-md-6">
                                <div class="p-3 rounded <?php echo $remaining >= 0 ? 'bg-success bg-opacity-10' : 'bg-danger bg-opacity-10'; ?>">
                                    <h6 class="text-muted mb-1">Remaining Amount</h6>
                                    <h4 class="mb-0 <?php echo $remaining >= 0 ? 'text-success' : 'text-danger'; ?>">
                                        ₹<?php echo number_format($remaining, 2); ?>
                                    </h4>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="p-3 rounded bg-light">
                                    <h6 class="text-muted mb-1">Percentage Used</h6>
                                    <h4 class="mb-0"><?php echo number_format($percentage, 2); ?>%</h4>
                                </div>
                            </div>
                        </div>

                        <!-- Budget Status -->
                        <div class="row">
                            <div class="col-md-12">
                                <div class="p-3 rounded bg-<?php echo $status_class; ?> bg-opacity-10">
                                    <h6 class="text-muted mb-1">Budget Status</h6>
                                    <h4 class="mb-0 text-<?php echo $status_class; ?>">
                                        <strong><?php echo htmlspecialchars($status); ?></strong>
                                    </h4>
                                    <?php if ($status == "Safe"): ?>
                                        <p class="text-muted mb-0 mt-2">You're within safe spending limits. Keep it up!</p>
                                    <?php elseif ($status == "Warning"): ?>
                                        <p class="text-muted mb-0 mt-2">You're approaching your budget limit. Be cautious with spending.</p>
                                    <?php elseif ($status == "Over Budget"): ?>
                                        <p class="text-muted mb-0 mt-2">You've exceeded your budget. Consider reviewing your expenses.</p>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>

                        <!-- Progress Bar -->
                        <div class="mt-4">
                            <h6 class="text-muted mb-2">Budget Usage Progress</h6>
                            <div class="progress" style="height: 30px;">
                                <div class="progress-bar progress-bar-striped progress-bar-animated bg-<?php echo $status_class; ?>" 
                                     role="progressbar" 
                                     style="width: <?php echo min($percentage, 100); ?>%" 
                                     aria-valuenow="<?php echo $percentage; ?>" 
                                     aria-valuemin="0" 
                                     aria-valuemax="100">
                                    <?php echo number_format($percentage, 1); ?>%
                                </div>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Navigation Links -->
            <div class="mt-4">
                <a href="dashboard.php" class="btn btn-outline-secondary">Back to Dashboard</a>
                <a href="monthly_budget.php" class="btn btn-outline-primary">Set/Update Budget</a>
            </div>
        </div>
    </div>
</div>

<?php include("../includes/footer.php"); ?>
