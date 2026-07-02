<?php
require("../config/db.php");
include("../includes/header.php");

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}
?>

<div class="container">
  <div class="mb-4">
    <h3>Welcome, <?php echo htmlspecialchars($_SESSION['user_name']); ?> 👋</h3>
    <p class="text-muted">This is your dashboard. Start by adding your daily expenses.</p>
  </div>

  <?php
    // Show latest 3 unread alerts
    $alerts = [];
    $user_id = $_SESSION['user_id'];
    $stmt_alerts = $conn->prepare(
        "SELECT message, category, month_year, type, created_at 
         FROM alerts 
         WHERE user_id = ? AND is_read = 0 
         ORDER BY created_at DESC 
         LIMIT 3"
    );
    if ($stmt_alerts !== false) {
        $stmt_alerts->bind_param("i", $user_id);
        if ($stmt_alerts->execute()) {
            $res_a = $stmt_alerts->get_result();
            while ($row = $res_a->fetch_assoc()) {
                $alerts[] = $row;
            }
        }
        $stmt_alerts->close();
    }
  ?>

  <?php if (count($alerts) > 0): ?>
    <div class="mb-4">
      <div class="card shadow-sm glass-card border-warning">
        <div class="card-body">
          <div class="d-flex justify-content-between align-items-center mb-2">
            <h5 class="card-title mb-0">Budget Alerts</h5>
            <a href="alerts.php" class="small">View all</a>
          </div>
          <ul class="list-unstyled mb-0">
            <?php foreach ($alerts as $a): ?>
              <?php
                // Determine badge class based on alert type
                if ($a['type'] === 'over_budget') {
                    $badge_class = 'danger';
                    $badge_text = 'Over Budget';
                } elseif ($a['type'] === 'emi_due_today') {
                    $badge_class = 'danger';
                    $badge_text = 'EMI Due Today';
                } elseif ($a['type'] === 'emi_due_soon') {
                    $badge_class = 'warning';
                    $badge_text = 'EMI Due Soon';
                } else {
                    $badge_class = 'warning';
                    $badge_text = '80% Reached';
                }
              ?>
              <li class="mb-2">
                <span class="badge bg-<?php echo $badge_class; ?> me-1">
                  <?php echo htmlspecialchars($badge_text); ?>
                </span>
                <?php if ($a['category'] !== 'EMI'): ?>
                  <strong><?php echo htmlspecialchars($a['category'] . " - " . $a['month_year']); ?>:</strong>
                <?php endif; ?>
                <?php echo htmlspecialchars($a['message']); ?>
              </li>
            <?php endforeach; ?>
          </ul>
        </div>
      </div>
    </div>
  <?php endif; ?>

  <div class="row">
    <div class="col-md-4 mb-3">
      <div class="card shadow-sm glass-card">
        <div class="card-body">
          <h5 class="card-title">Add Expense</h5>
          <p class="card-text">Record your daily spending.</p>
          <a href="add_expense.php" class="btn btn-dark">Go</a>
        </div>
      </div>
    </div>
    <div class="col-md-4 mb-3">
      <div class="card shadow-sm glass-card">
        <div class="card-body">
          <h5 class="card-title">View Expenses</h5>
          <p class="card-text">See monthly expense history.</p>
          <a href="expenses.php" class="btn btn-outline-dark">Open</a>
        </div>
      </div>
    </div>
    <div class="col-md-4 mb-3">
      <div class="card shadow-sm glass-card">
        <div class="card-body">
          <h5 class="card-title">Monthly Budget</h5>
          <p class="card-text">Set and track your monthly budget.</p>
          <a href="monthly_budget.php" class="btn btn-outline-dark">Open</a>
        </div>
      </div>
    </div>
  </div>

  <div class="row mt-3">
    <div class="col-md-4 mb-3">
      <div class="card shadow-sm glass-card">
        <div class="card-body">
          <h5 class="card-title">Savings Goals</h5>
          <p class="card-text">Create and track your financial goals.</p>
          <a href="add_goal.php" class="btn btn-outline-primary">Add Goal</a>
          <a href="goals.php" class="btn btn-outline-secondary">View Goals</a>
        </div>
      </div>
    </div>
    <div class="col-md-4 mb-3">
      <div class="card shadow-sm glass-card">
        <div class="card-body">
          <h5 class="card-title">Budget Analysis</h5>
          <p class="card-text">Compare budget vs expenses.</p>
          <a href="budget.php" class="btn btn-outline-info">View Analysis</a>
        </div>
      </div>
    </div>
    <div class="col-md-4 mb-3">
      <div class="card shadow-sm glass-card">
        <div class="card-body">
          <h5 class="card-title">Charts & Insights</h5>
          <p class="card-text">Visualize your spending trends.</p>
          <a href="charts.php" class="btn btn-outline-dark">View Charts</a>
          <a href="alerts.php" class="btn btn-outline-warning">View Alerts</a>
        </div>
      </div>
    </div>
  </div>

  <div class="row mt-3">
    <div class="col-md-4 mb-3">
      <div class="card shadow-sm glass-card border-primary">
        <div class="card-body">
          <h5 class="card-title">EMI Management</h5>
          <p class="card-text">Track your Equated Monthly Installments.</p>
          <a href="add_emi.php" class="btn btn-primary">Add EMI</a>
          <a href="view_emi.php" class="btn btn-outline-primary">View EMIs</a>
        </div>
      </div>
    </div>
  </div>

  <a href="logout.php" class="btn btn-outline-danger mt-3">Logout</a>
</div>

<?php include("../includes/footer.php"); ?>
