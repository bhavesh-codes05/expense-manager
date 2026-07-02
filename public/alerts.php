<?php
session_start();
require("../config/db.php");
include("../includes/header.php");

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

$user_id = $_SESSION['user_id'];

// Mark all alerts as read when visiting this page
$stmt_mark = $conn->prepare("UPDATE alerts SET is_read = 1 WHERE user_id = ? AND is_read = 0");
if ($stmt_mark !== false) {
    $stmt_mark->bind_param("i", $user_id);
    $stmt_mark->execute();
    $stmt_mark->close();
}

// Fetch all alerts for the user
$alerts = [];
$stmt = $conn->prepare("SELECT type, message, month_year, category, created_at, is_read 
                        FROM alerts 
                        WHERE user_id = ? 
                        ORDER BY created_at DESC");
if ($stmt !== false) {
    $stmt->bind_param("i", $user_id);
    if ($stmt->execute()) {
        $result = $stmt->get_result();
        while ($row = $result->fetch_assoc()) {
            $alerts[] = $row;
        }
    }
    $stmt->close();
}
?>

<div class="container mt-4">
  <div class="d-flex justify-content-between align-items-center mb-3">
    <div>
      <h3 class="mb-0">Alerts & Notifications</h3>
      <small class="text-muted">Budget alerts and EMI payment reminders.</small>
    </div>
  </div>

  <?php if (count($alerts) === 0): ?>
    <div class="alert alert-info">
      You don't have any alerts yet. Set budgets, add expenses, or add EMIs to see alerts here.
    </div>
  <?php else: ?>
    <div class="list-group shadow-sm">
      <?php foreach ($alerts as $alert): ?>
        <?php
          // Determine badge class and text based on alert type
          $badge_class = 'secondary';
          $badge_text = 'Alert';
          
          if ($alert['type'] === '80_percent') {
              $badge_class = 'warning';
              $badge_text = '80% Reached';
          } elseif ($alert['type'] === 'over_budget') {
              $badge_class = 'danger';
              $badge_text = 'Over Budget';
          } elseif ($alert['type'] === 'emi_due_today') {
              $badge_class = 'danger';
              $badge_text = 'EMI Due Today';
          } elseif ($alert['type'] === 'emi_due_soon') {
              $badge_class = 'warning';
              $badge_text = 'EMI Due Soon';
          }
        ?>
        <div class="list-group-item d-flex justify-content-between align-items-start">
          <div class="ms-2 me-auto">
            <div class="fw-bold">
              <span class="badge bg-<?php echo $badge_class; ?> me-2">
                <?php echo htmlspecialchars($badge_text); ?>
              </span>
              <?php if ($alert['category'] !== 'EMI'): ?>
                <?php echo htmlspecialchars($alert['category'] . " - " . $alert['month_year']); ?>
              <?php else: ?>
                <?php echo htmlspecialchars($alert['month_year']); ?>
              <?php endif; ?>
            </div>
            <div><?php echo htmlspecialchars($alert['message']); ?></div>
            <small class="text-muted">
              <?php echo date('d M Y H:i', strtotime($alert['created_at'])); ?>
              <?php if (!$alert['is_read']): ?> · <span class="badge bg-primary">New</span><?php endif; ?>
            </small>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>

  <div class="mt-3">
    <a href="dashboard.php" class="btn btn-outline-secondary">Back to Dashboard</a>
  </div>
</div>

<?php include("../includes/footer.php"); ?>


