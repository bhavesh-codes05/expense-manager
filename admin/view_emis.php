<?php
require(__DIR__ . "/auth_check.php");
require(__DIR__ . "/../config/db.php");
include(__DIR__ . "/header.php");

// Fetch all EMIs from all users
$emi_list = [];
$stmt = $conn->prepare(
    "SELECT e.emi_id, e.user_id, u.name as user_name, u.email, e.item_name, e.total_amount, 
     e.interest_rate, e.tenure_months, e.monthly_emi, e.remaining_months, e.start_date, 
     e.next_due_date, e.status, e.created_at 
     FROM emi e 
     JOIN users u ON e.user_id = u.id 
     ORDER BY e.status ASC, e.next_due_date ASC"
);

if ($stmt !== false) {
    $stmt->execute();
    $result = $stmt->get_result();
    while ($row = $result->fetch_assoc()) {
        $emi_list[] = $row;
    }
    $stmt->close();
}

// Calculate summary statistics
$total_emi = count($emi_list);
$active_count = 0;
$completed_count = 0;
$total_monthly_emi = 0;

foreach ($emi_list as $emi) {
    if ($emi['status'] === 'Active') {
        $active_count++;
        $total_monthly_emi += $emi['monthly_emi'];
    } else {
        $completed_count++;
    }
}
?>

<div class="container mt-4">
    <div class="row mb-4">
        <div class="col-md-12">
            <h2>EMI Management - All Users</h2>
            <p class="text-muted">View and monitor all EMI records across the system</p>
        </div>
    </div>

    <!-- Summary Cards -->
    <div class="row mb-4">
        <div class="col-md-3 mb-3">
            <div class="card shadow-sm glass-card border-primary">
                <div class="card-body">
                    <h6 class="card-title text-primary">Total EMIs</h6>
                    <h3 class="mb-0"><?php echo $total_emi; ?></h3>
                </div>
            </div>
        </div>
        <div class="col-md-3 mb-3">
            <div class="card shadow-sm glass-card border-success">
                <div class="card-body">
                    <h6 class="card-title text-success">Active EMIs</h6>
                    <h3 class="mb-0"><?php echo $active_count; ?></h3>
                </div>
            </div>
        </div>
        <div class="col-md-3 mb-3">
            <div class="card shadow-sm glass-card border-secondary">
                <div class="card-body">
                    <h6 class="card-title text-secondary">Completed EMIs</h6>
                    <h3 class="mb-0"><?php echo $completed_count; ?></h3>
                </div>
            </div>
        </div>
        <div class="col-md-3 mb-3">
            <div class="card shadow-sm glass-card border-info">
                <div class="card-body">
                    <h6 class="card-title text-info">Total Monthly EMI</h6>
                    <h3 class="mb-0">₹<?php echo number_format($total_monthly_emi, 2); ?></h3>
                </div>
            </div>
        </div>
    </div>

    <!-- EMI List -->
    <?php if (count($emi_list) > 0): ?>
        <div class="row">
            <div class="col-md-12">
                <div class="card shadow-sm">
                    <div class="card-header bg-dark text-white">
                        <h5 class="mb-0">All EMI Records</h5>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-hover">
                                <thead>
                                    <tr>
                                        <th>User</th>
                                        <th>Item Name</th>
                                        <th>Total Amount</th>
                                        <th>Interest Rate</th>
                                        <th>Monthly EMI</th>
                                        <th>Remaining Months</th>
                                        <th>Next Due Date</th>
                                        <th>Status</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($emi_list as $emi): ?>
                                        <?php
                                        $due_date = $emi['next_due_date'] ? new DateTime($emi['next_due_date']) : null;
                                        $today = new DateTime();
                                        $is_due_soon = false;
                                        if ($due_date && $emi['status'] === 'Active') {
                                            $days_until_due = $today->diff($due_date)->days;
                                            $is_due_soon = $days_until_due <= 7;
                                        }
                                        ?>
                                        <tr class="<?php echo $is_due_soon ? 'table-warning' : ''; ?>">
                                            <td>
                                                <strong><?php echo htmlspecialchars($emi['user_name']); ?></strong><br>
                                                <small class="text-muted"><?php echo htmlspecialchars($emi['email']); ?></small>
                                            </td>
                                            <td><?php echo htmlspecialchars($emi['item_name']); ?></td>
                                            <td>₹<?php echo number_format($emi['total_amount'], 2); ?></td>
                                            <td><?php echo number_format($emi['interest_rate'], 2); ?>%</td>
                                            <td><strong>₹<?php echo number_format($emi['monthly_emi'], 2); ?></strong></td>
                                            <td>
                                                <?php if ($emi['status'] === 'Active'): ?>
                                                    <span class="badge bg-info"><?php echo $emi['remaining_months']; ?> months</span>
                                                <?php else: ?>
                                                    <span class="badge bg-secondary">Completed</span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <?php if ($emi['status'] === 'Active' && $emi['next_due_date']): ?>
                                                    <?php 
                                                    $due_date_str = date('d M Y', strtotime($emi['next_due_date']));
                                                    echo htmlspecialchars($due_date_str);
                                                    if ($is_due_soon) {
                                                        echo ' <span class="badge bg-warning">Due Soon</span>';
                                                    }
                                                    ?>
                                                <?php else: ?>
                                                    <span class="text-muted">-</span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <?php if ($emi['status'] === 'Active'): ?>
                                                    <span class="badge bg-success">Active</span>
                                                <?php else: ?>
                                                    <span class="badge bg-secondary">Completed</span>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    <?php else: ?>
        <div class="row">
            <div class="col-md-12">
                <div class="card shadow-sm">
                    <div class="card-body text-center py-5">
                        <h5 class="text-muted">No EMIs found</h5>
                        <p class="text-muted">No EMI records exist in the system yet.</p>
                    </div>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <div class="row mt-4">
        <div class="col-md-12">
            <a href="dashboard.php" class="btn btn-outline-secondary">Back to Dashboard</a>
        </div>
    </div>
</div>

<?php include(__DIR__ . "/../includes/footer.php"); ?>

