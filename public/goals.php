<?php
session_start();
require("../config/db.php");
include("../includes/header.php");

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

$user_id = $_SESSION['user_id'];

// Fetch all goals for the user
$stmt = $conn->prepare("SELECT * FROM goals WHERE user_id = ? ORDER BY target_date ASC, created_at DESC");
if ($stmt === false) {
    die("Database error: " . $conn->error);
}
$stmt->bind_param("i", $user_id);
if (!$stmt->execute()) {
    die("Database error: " . $stmt->error);
}
$result = $stmt->get_result();

$goals = [];
$total_goals = 0;
$total_saved = 0;
while ($row = $result->fetch_assoc()) {
    $goals[] = $row;
    $total_goals++;
    $total_saved += $row['saved_amount'];
}
$stmt->close();
?>

<div class="container mt-4">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h3>My Savings Goals</h3>
        <a href="add_goal.php" class="btn btn-dark btn-sm">+ Add Goal</a>
    </div>

    <?php if (count($goals) > 0): ?>
        <div class="row mb-3">
            <div class="col-md-4">
                <div class="card shadow-sm border-primary">
                    <div class="card-body">
                        <h6 class="text-muted mb-1">Total Goals</h6>
                        <h4 class="mb-0"><?php echo $total_goals; ?></h4>
                    </div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="card shadow-sm border-success">
                    <div class="card-body">
                        <h6 class="text-muted mb-1">Total Saved</h6>
                        <h4 class="mb-0">₹<?php echo number_format($total_saved, 2); ?></h4>
                    </div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="card shadow-sm border-info">
                    <div class="card-body">
                        <h6 class="text-muted mb-1">Goals in Progress</h6>
                        <h4 class="mb-0">
                            <?php 
                            $in_progress = 0;
                            foreach ($goals as $goal) {
                                if ($goal['saved_amount'] < $goal['total_cost'] && strtotime($goal['target_date']) >= time()) {
                                    $in_progress++;
                                }
                            }
                            echo $in_progress;
                            ?>
                        </h4>
                    </div>
                </div>
            </div>
        </div>

        <div class="table-responsive bg-white rounded shadow-sm">
            <table class="table table-striped mb-0">
                <thead class="table-light">
                    <tr>
                        <th>Goal Name</th>
                        <th>Target Amount</th>
                        <th>Saved Amount</th>
                        <th>Remaining</th>
                        <th>Progress</th>
                        <th>Target Date</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($goals as $goal): ?>
                        <?php
                        $remaining = $goal['total_cost'] - $goal['saved_amount'];
                        $percentage = $goal['total_cost'] > 0 ? ($goal['saved_amount'] / $goal['total_cost']) * 100 : 0;
                        $is_completed = $goal['saved_amount'] >= $goal['total_cost'];
                        $is_overdue = strtotime($goal['target_date']) < time() && !$is_completed;
                        ?>
                        <tr>
                            <td><strong><?php echo htmlspecialchars($goal['goal_name']); ?></strong></td>
                            <td>₹<?php echo number_format($goal['total_cost'], 2); ?></td>
                            <td>₹<?php echo number_format($goal['saved_amount'], 2); ?></td>
                            <td>
                                <?php if ($remaining > 0): ?>
                                    <span class="text-danger">₹<?php echo number_format($remaining, 2); ?></span>
                                <?php else: ?>
                                    <span class="text-success">₹0.00</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div class="progress" style="height: 20px;">
                                    <div class="progress-bar <?php echo $is_completed ? 'bg-success' : 'bg-primary'; ?>" 
                                         style="width: <?php echo min($percentage, 100); ?>%">
                                        <?php echo number_format($percentage, 1); ?>%
                                    </div>
                                </div>
                            </td>
                            <td><?php echo date('d M Y', strtotime($goal['target_date'])); ?></td>
                            <td>
                                <?php if ($is_completed): ?>
                                    <span class="badge bg-success">Completed</span>
                                <?php elseif ($is_overdue): ?>
                                    <span class="badge bg-danger">Overdue</span>
                                <?php else: ?>
                                    <span class="badge bg-warning">In Progress</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php else: ?>
        <div class="card shadow-sm">
            <div class="card-body text-center py-5">
                <h5 class="text-muted">No goals created yet</h5>
                <p class="text-muted">Start saving by creating your first goal!</p>
                <a href="add_goal.php" class="btn btn-dark">Create Your First Goal</a>
            </div>
        </div>
    <?php endif; ?>

    <div class="mt-3">
        <a href="dashboard.php" class="btn btn-outline-secondary">Back to Dashboard</a>
    </div>
</div>

<?php include("../includes/footer.php"); ?>

