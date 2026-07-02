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
    $name   = trim($_POST['goal_name'] ?? '');
    $cost   = filter_var($_POST['total_cost'] ?? 0, FILTER_VALIDATE_FLOAT);
    $target = $_POST['target_date'] ?? '';

    // Validate date
    if ($target && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $target)) {
        $target = '';
    }

    if ($name === '' || $cost === false || $cost <= 0 || $target === '') {
        $message = "Please fill all fields correctly.";
        $message_type = "danger";
    } else {
        // Check if target date is in the future
        if (strtotime($target) < time()) {
            $message = "Target date must be in the future.";
            $message_type = "danger";
        } else {
            $stmt = $conn->prepare(
                "INSERT INTO goals (user_id, goal_name, total_cost, target_date, saved_amount) 
                 VALUES (?, ?, ?, ?, 0)"
            );
            if ($stmt === false) {
                $message = "Database error. Please try again.";
                $message_type = "danger";
            } else {
                $stmt->bind_param("isds", $user_id, $name, $cost, $target);

                if ($stmt->execute()) {
                    $_SESSION['success'] = "Goal created successfully!";
                    header("Location: add_goal.php");
                    exit;
                } else {
                    $message = "Failed to create goal: " . $stmt->error;
                    $message_type = "danger";
                }
                $stmt->close();
            }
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
      <h3 class="mb-3">Create Savings Goal</h3>

      <?php if ($message): ?>
        <div class="alert alert-<?php echo $message_type; ?> alert-dismissible fade show" role="alert">
          <?php echo htmlspecialchars($message); ?>
          <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
      <?php endif; ?>

      <form method="post">
        <div class="mb-3">
          <label class="form-label">Goal Name *</label>
          <input type="text" name="goal_name" class="form-control" placeholder="Buy PS5, New TV, Trip..." required>
        </div>

        <div class="mb-3">
          <label class="form-label">Total Cost (₹) *</label>
          <input type="number" name="total_cost" step="0.01" class="form-control" required>
        </div>

        <div class="mb-3">
          <label class="form-label">Target Date *</label>
          <input type="date" name="target_date" class="form-control" required>
        </div>

        <button type="submit" class="btn btn-dark w-100">Save Goal</button>

        <div class="mt-3">
          <a href="goals.php" class="btn btn-outline-primary btn-sm">View All Goals</a>
          <a href="dashboard.php" class="btn btn-outline-secondary btn-sm">Back to Dashboard</a>
        </div>
      </form>
    </div>
  </div>
</div>

<?php include("../includes/footer.php"); ?>
