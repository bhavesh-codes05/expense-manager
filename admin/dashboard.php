<?php
require(__DIR__ . "/auth_check.php");
require(__DIR__ . "/../config/db.php");
include(__DIR__ . "/header.php");

// Get total registered users count
$stmt_users = $conn->prepare("SELECT COUNT(*) as total FROM users");
if ($stmt_users !== false) {
    $stmt_users->execute();
    $result_users = $stmt_users->get_result();
    $total_users = $result_users->fetch_assoc()['total'] ?? 0;
    $stmt_users->close();
} else {
    $total_users = 0;
}

// Get total expenses count
$stmt_exp_count = $conn->prepare("SELECT COUNT(*) as total FROM expenses");
if ($stmt_exp_count !== false) {
    $stmt_exp_count->execute();
    $result_exp_count = $stmt_exp_count->get_result();
    $total_expenses_count = $result_exp_count->fetch_assoc()['total'] ?? 0;
    $stmt_exp_count->close();
} else {
    $total_expenses_count = 0;
}

// Get total expenses amount
$stmt_exp_amount = $conn->prepare("SELECT SUM(amount) as total FROM expenses");
if ($stmt_exp_amount !== false) {
    $stmt_exp_amount->execute();
    $result_exp_amount = $stmt_exp_amount->get_result();
    $total_expenses_amount = $result_exp_amount->fetch_assoc()['total'] ?? 0;
    $stmt_exp_amount->close();
} else {
    $total_expenses_amount = 0;
}

// Get total goals count
$stmt_goals = $conn->prepare("SELECT COUNT(*) as total FROM goals");
if ($stmt_goals !== false) {
    $stmt_goals->execute();
    $result_goals = $stmt_goals->get_result();
    $total_goals = $result_goals->fetch_assoc()['total'] ?? 0;
    $stmt_goals->close();
} else {
    $total_goals = 0;
}

// Get total budgets count
$stmt_budgets_count = $conn->prepare("SELECT COUNT(*) as total FROM budgets");
if ($stmt_budgets_count !== false) {
    $stmt_budgets_count->execute();
    $result_budgets_count = $stmt_budgets_count->get_result();
    $total_budgets_count = $result_budgets_count->fetch_assoc()['total'] ?? 0;
    $stmt_budgets_count->close();
} else {
    $total_budgets_count = 0;
}

// Get sum of all budgets
$stmt_budgets_sum = $conn->prepare("SELECT SUM(amount) as total FROM budgets");
if ($stmt_budgets_sum !== false) {
    $stmt_budgets_sum->execute();
    $result_budgets_sum = $stmt_budgets_sum->get_result();
    $total_budgets_sum = $result_budgets_sum->fetch_assoc()['total'] ?? 0;
    $stmt_budgets_sum->close();
} else {
    $total_budgets_sum = 0;
}

// Get count of users who are over-budget in any month
$stmt_over = $conn->prepare(
    "SELECT COUNT(DISTINCT t.user_id) as total_over FROM (
        SELECT e.user_id, b.month, b.year, SUM(e.amount) as spent, b.amount as budget
        FROM expenses e
        JOIN budgets b ON e.user_id = b.user_id AND MONTH(e.expense_date) = b.month AND YEAR(e.expense_date) = b.year
        GROUP BY e.user_id, b.month, b.year
        HAVING SUM(e.amount) > b.amount
    ) t"
);
if ($stmt_over !== false) {
    $stmt_over->execute();
    $res_over = $stmt_over->get_result();
    $over_budget_users = $res_over->fetch_assoc()['total_over'] ?? 0;
    $stmt_over->close();
} else {
    $over_budget_users = 0;
}

// Get EMI statistics
$total_emi_count = 0;
$active_emi_count = 0;
$total_monthly_emi = 0;
$stmt_emi_count = $conn->prepare("SELECT COUNT(*) as total FROM emi");
if ($stmt_emi_count !== false) {
    $stmt_emi_count->execute();
    $result_emi_count = $stmt_emi_count->get_result();
    $total_emi_count = $result_emi_count->fetch_assoc()['total'] ?? 0;
    $stmt_emi_count->close();
}

$stmt_emi_active = $conn->prepare("SELECT COUNT(*) as total, SUM(monthly_emi) as total_emi FROM emi WHERE status = 'Active'");
if ($stmt_emi_active !== false) {
    $stmt_emi_active->execute();
    $result_emi_active = $stmt_emi_active->get_result();
    if ($row = $result_emi_active->fetch_assoc()) {
        $active_emi_count = $row['total'] ?? 0;
        $total_monthly_emi = $row['total_emi'] ?? 0;
    }
    $stmt_emi_active->close();
}

// Get latest 5 users
$stmt_latest = $conn->prepare("SELECT name, email, created_at FROM users ORDER BY created_at DESC LIMIT 5");
if ($stmt_latest !== false) {
    $stmt_latest->execute();
    $result_latest = $stmt_latest->get_result();
    $latest_users = [];
    while ($row = $result_latest->fetch_assoc()) {
        $latest_users[] = $row;
    }
    $stmt_latest->close();
} else {
    $latest_users = [];
}
?>

<div class="container mt-4">
    <div class="row mb-4">
        <div class="col-md-12">
            <h2>Admin Dashboard</h2>
            <p class="text-muted">Overview of the Expense Manager system</p>
        </div>
    </div>

    <!-- Statistics Cards -->
    <div class="row mb-4">
        <div class="col-md-3 mb-3">
            <div class="card shadow-sm glass-card border-primary">
                <div class="card-body">
                    <h5 class="card-title text-primary">Total Users</h5>
                    <h2 class="mb-0"><?php echo number_format($total_users); ?></h2>
                    <small class="text-muted">Registered users</small>
                </div>
            </div>
        </div>
        <div class="col-md-3 mb-3">
            <div class="card shadow-sm glass-card border-info">
                <div class="card-body">
                    <h5 class="card-title text-info">Total Expenses</h5>
                    <h2 class="mb-0"><?php echo number_format($total_expenses_count); ?></h2>
                    <small class="text-muted">Expense records</small>
                </div>
            </div>
        </div>
        <div class="col-md-3 mb-3">
            <div class="card shadow-sm glass-card border-success">
                <div class="card-body">
                    <h5 class="card-title text-success">Total Amount</h5>
                    <h2 class="mb-0">₹<?php echo number_format($total_expenses_amount, 2); ?></h2>
                    <small class="text-muted">Total expenses</small>
                </div>
            </div>
        </div>
        <div class="col-md-3 mb-3">
            <div class="card shadow-sm glass-card border-warning">
                <div class="card-body">
                    <h5 class="card-title text-warning">Total Goals</h5>
                    <h2 class="mb-0"><?php echo number_format($total_goals); ?></h2>
                    <small class="text-muted">Savings goals</small>
                </div>
            </div>
        </div>
    </div>

    <!-- Budget Statistics -->
    <div class="row mb-4">
        <div class="col-md-6 mb-3">
            <div class="card shadow-sm glass-card border-secondary">
                <div class="card-body">
                    <h5 class="card-title text-secondary">Total Budgets</h5>
                    <h2 class="mb-0"><?php echo number_format($total_budgets_count); ?></h2>
                    <small class="text-muted">Monthly budgets created</small>
                </div>
            </div>
        </div>
        <div class="col-md-6 mb-3">
            <div class="card shadow-sm glass-card border-secondary">
                <div class="card-body">
                    <h5 class="card-title text-secondary">Sum of All Budgets</h5>
                    <h2 class="mb-0">₹<?php echo number_format($total_budgets_sum, 2); ?></h2>
                    <small class="text-muted">Total budget amount</small>
                </div>
            </div>
        </div>
    </div>

    <div class="row mb-4">
        <div class="col-md-6 mb-3">
            <div class="card shadow-sm glass-card border-danger">
                <div class="card-body">
                    <h5 class="card-title text-danger">Over-Budget Users</h5>
                    <h2 class="mb-0"><?php echo number_format($over_budget_users); ?></h2>
                    <small class="text-muted">Users exceeding monthly budgets</small>
                </div>
            </div>
        </div>
    </div>

    <!-- EMI Statistics -->
    <div class="row mb-4">
        <div class="col-md-12">
            <h4 class="mb-3">EMI Management Statistics</h4>
        </div>
        <div class="col-md-4 mb-3">
            <div class="card shadow-sm glass-card border-primary">
                <div class="card-body">
                    <h5 class="card-title text-primary">Total EMIs</h5>
                    <h2 class="mb-0"><?php echo number_format($total_emi_count); ?></h2>
                    <small class="text-muted">All EMI records</small>
                </div>
            </div>
        </div>
        <div class="col-md-4 mb-3">
            <div class="card shadow-sm glass-card border-success">
                <div class="card-body">
                    <h5 class="card-title text-success">Active EMIs</h5>
                    <h2 class="mb-0"><?php echo number_format($active_emi_count); ?></h2>
                    <small class="text-muted">Currently active EMIs</small>
                </div>
            </div>
        </div>
        <div class="col-md-4 mb-3">
            <div class="card shadow-sm glass-card border-info">
                <div class="card-body">
                    <h5 class="card-title text-info">Total Monthly EMI</h5>
                    <h2 class="mb-0">₹<?php echo number_format($total_monthly_emi, 2); ?></h2>
                    <small class="text-muted">Combined monthly EMI load</small>
                </div>
            </div>
        </div>
    </div>

    <!-- Latest Users Table -->
    <div class="row">
        <div class="col-md-12">
            <div class="card shadow-sm">
                <div class="card-header bg-dark text-white">
                    <h5 class="mb-0">Latest 5 Registered Users</h5>
                </div>
                <div class="card-body">
                    <?php if (count($latest_users) > 0): ?>
                        <div class="table-responsive">
                            <table class="table table-hover">
                                <thead>
                                    <tr>
                                        <th>#</th>
                                        <th>Name</th>
                                        <th>Email</th>
                                        <th>Registered Date</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($latest_users as $index => $user): ?>
                                        <tr>
                                            <td><?php echo $index + 1; ?></td>
                                            <td><?php echo htmlspecialchars($user['name']); ?></td>
                                            <td><?php echo htmlspecialchars($user['email']); ?></td>
                                            <td><?php echo date('d M Y', strtotime($user['created_at'])); ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php else: ?>
                        <p class="text-muted mb-0">No users found.</p>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <!-- EMI Management Link -->
    <div class="row mt-4">
        <div class="col-md-12">
            <div class="card shadow-sm">
                <div class="card-header bg-dark text-white">
                    <h5 class="mb-0">Quick Actions</h5>
                </div>
                <div class="card-body">
                    <a href="view_emis.php" class="btn btn-primary">View All EMIs</a>
                </div>
            </div>
        </div>
    </div>

    <div class="row mt-4">
        <div class="col-md-12">
            <div class="alert alert-info">
                <strong>Note:</strong> This is a read-only admin panel. You can view statistics but cannot edit or delete user data.
            </div>
        </div>
    </div>
</div>

<?php include(__DIR__ . "/../includes/footer.php"); ?>

