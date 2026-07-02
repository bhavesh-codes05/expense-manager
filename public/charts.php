<?php
session_start();
require("../config/db.php");
include("../includes/header.php");

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

$user_id = $_SESSION['user_id'];

// Selected month_year in format YYYY-MM
$selected_month_year = isset($_GET['month_year']) ? $_GET['month_year'] : date('Y-m');
if (!preg_match('/^\d{4}-\d{2}$/', $selected_month_year)) {
    $selected_month_year = date('Y-m');
}

// ---------- Category-wise monthly expenses ----------
$category_labels = [];
$category_data   = [];

$sql_cat = "SELECT category, SUM(amount) AS total 
            FROM expenses 
            WHERE user_id = ? AND DATE_FORMAT(expense_date, '%Y-%m') = ?
            GROUP BY category
            ORDER BY category";

$stmt_cat = $conn->prepare($sql_cat);
if ($stmt_cat !== false) {
    $stmt_cat->bind_param("is", $user_id, $selected_month_year);
    if ($stmt_cat->execute()) {
        $result_cat = $stmt_cat->get_result();
        while ($row = $result_cat->fetch_assoc()) {
            $category_labels[] = $row['category'];
            $category_data[]   = (float)$row['total'];
        }
    }
    $stmt_cat->close();
}

// ---------- Daily expenses for selected month ----------
$daily_labels = [];
$daily_data   = [];

$sql_daily = "SELECT expense_date, SUM(amount) AS total 
              FROM expenses 
              WHERE user_id = ? AND DATE_FORMAT(expense_date, '%Y-%m') = ?
              GROUP BY expense_date
              ORDER BY expense_date";

$stmt_daily = $conn->prepare($sql_daily);
if ($stmt_daily !== false) {
    $stmt_daily->bind_param("is", $user_id, $selected_month_year);
    if ($stmt_daily->execute()) {
        $result_daily = $stmt_daily->get_result();
        while ($row = $result_daily->fetch_assoc()) {
            $daily_labels[] = $row['expense_date'];
            $daily_data[]   = (float)$row['total'];
        }
    }
    $stmt_daily->close();
}

// ---------- Budget vs Expense for selected month ----------
$total_budget   = 0.0;
$total_expenses = 0.0;

// budgets table: category-wise limits for month_year (VARCHAR 7: YYYY-MM)
$sql_budget_total = "SELECT SUM(amount_limit) AS total_limit 
                     FROM budgets 
                     WHERE user_id = ? AND month_year = ?";
$stmt_bt = $conn->prepare($sql_budget_total);
if ($stmt_bt !== false) {
    $stmt_bt->bind_param("is", $user_id, $selected_month_year);
    if ($stmt_bt->execute()) {
        $res_bt = $stmt_bt->get_result();
        if ($res_bt && $row = $res_bt->fetch_assoc()) {
            $total_budget = (float)($row['total_limit'] ?? 0);
        }
    }
    $stmt_bt->close();
}

$sql_exp_total = "SELECT SUM(amount) AS total_exp 
                  FROM expenses 
                  WHERE user_id = ? AND DATE_FORMAT(expense_date, '%Y-%m') = ?";
$stmt_et = $conn->prepare($sql_exp_total);
if ($stmt_et !== false) {
    $stmt_et->bind_param("is", $user_id, $selected_month_year);
    if ($stmt_et->execute()) {
        $res_et = $stmt_et->get_result();
        if ($res_et && $row = $res_et->fetch_assoc()) {
            $total_expenses = (float)($row['total_exp'] ?? 0);
        }
    }
    $stmt_et->close();
}

?>

<div class="container mb-4">
  <div class="d-flex justify-content-between align-items-center mb-3">
    <div>
      <h3 class="mb-0">Expense Charts</h3>
      <small class="text-muted">Visualize your spending and budgets</small>
    </div>
  </div>

  <form class="row g-2 mb-4" method="get">
    <div class="col-auto">
      <label class="col-form-label">Month:</label>
    </div>
    <div class="col-auto">
      <input type="month" name="month_year" class="form-control"
             value="<?php echo htmlspecialchars($selected_month_year); ?>">
    </div>
    <div class="col-auto">
      <button class="btn btn-outline-dark">Update</button>
    </div>
  </form>

  <div class="row">
    <div class="col-md-6 mb-4">
      <div class="card shadow-sm">
        <div class="card-body">
          <h5 class="card-title">Category-wise Expenses</h5>
          <canvas id="categoryChart" height="200"></canvas>
        </div>
      </div>
    </div>
    <div class="col-md-6 mb-4">
      <div class="card shadow-sm">
        <div class="card-body">
          <h5 class="card-title">Daily Expenses</h5>
          <canvas id="dailyChart" height="200"></canvas>
        </div>
      </div>
    </div>
  </div>

  <div class="row">
    <div class="col-md-6 mb-4">
      <div class="card shadow-sm">
        <div class="card-body">
          <h5 class="card-title">Budget vs Expense (<?php echo htmlspecialchars($selected_month_year); ?>)</h5>
          <canvas id="budgetChart" height="200"></canvas>
          <p class="mt-3 mb-0">
            <strong>Budget:</strong> ₹<?php echo number_format($total_budget, 2); ?>,
            <strong>Spent:</strong> ₹<?php echo number_format($total_expenses, 2); ?>
          </p>
        </div>
      </div>
    </div>
  </div>

  <div class="mt-3">
    <a href="dashboard.php" class="btn btn-outline-secondary">Back to Dashboard</a>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
  const categoryLabels = <?php echo json_encode($category_labels); ?>;
  const categoryData   = <?php echo json_encode($category_data); ?>;

  const dailyLabels = <?php echo json_encode($daily_labels); ?>;
  const dailyData   = <?php echo json_encode($daily_data); ?>;

  const totalBudget   = <?php echo json_encode($total_budget); ?>;
  const totalExpenses = <?php echo json_encode($total_expenses); ?>;

  // Category-wise chart (doughnut)
  const ctxCat = document.getElementById('categoryChart').getContext('2d');
  new Chart(ctxCat, {
    type: 'doughnut',
    data: {
      labels: categoryLabels,
      datasets: [{
        data: categoryData,
        backgroundColor: [
          '#0d6efd', '#198754', '#dc3545', '#ffc107', '#20c997', '#6610f2'
        ]
      }]
    },
    options: {
      plugins: {
        legend: { position: 'bottom' }
      }
    }
  });

  // Daily expenses chart (line)
  const ctxDaily = document.getElementById('dailyChart').getContext('2d');
  new Chart(ctxDaily, {
    type: 'line',
    data: {
      labels: dailyLabels,
      datasets: [{
        label: 'Daily Expense',
        data: dailyData,
        borderColor: '#0d6efd',
        backgroundColor: 'rgba(13,110,253,0.1)',
        fill: true,
        tension: 0.2
      }]
    },
    options: {
      scales: {
        y: {
          beginAtZero: true
        }
      }
    }
  });

  // Budget vs Expense chart (bar)
  const ctxBudget = document.getElementById('budgetChart').getContext('2d');
  new Chart(ctxBudget, {
    type: 'bar',
    data: {
      labels: ['Budget', 'Spent'],
      datasets: [{
        label: 'Amount',
        data: [totalBudget, totalExpenses],
        backgroundColor: ['#198754', '#dc3545']
      }]
    },
    options: {
      scales: {
        y: {
          beginAtZero: true
        }
      }
    }
  });
</script>

<?php include("../includes/footer.php"); ?>


