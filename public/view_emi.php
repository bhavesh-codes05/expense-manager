<?php
session_start();
require("../config/db.php");
include("../includes/header.php");

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

$user_id = $_SESSION['user_id'];

// Fetch all EMIs for the user with installment counts
$emi_list = [];
$stmt = $conn->prepare(
    "SELECT e.emi_id, e.item_name, e.total_amount, e.down_payment, e.loan_amount, 
     e.interest_rate, e.tenure_months, e.monthly_emi, e.remaining_months, e.start_date, 
     e.next_due_date, e.status, e.created_at,
     (SELECT COUNT(*) FROM emi_installments WHERE emi_id = e.emi_id AND status = 'Paid') as paid_count,
     (SELECT COUNT(*) FROM emi_installments WHERE emi_id = e.emi_id) as total_installments
     FROM emi e 
     WHERE e.user_id = ? 
     ORDER BY e.status ASC, e.next_due_date ASC"
);

if ($stmt !== false) {
    $stmt->bind_param("i", $user_id);
    if ($stmt->execute()) {
        $result = $stmt->get_result();
        while ($row = $result->fetch_assoc()) {
            $emi_list[] = $row;
        }
    }
    $stmt->close();
}

// Calculate summary statistics
$total_active_emi = 0;
$total_completed_emi = 0;
$active_count = 0;
$completed_count = 0;

foreach ($emi_list as $emi) {
    if ($emi['status'] === 'Active') {
        $total_active_emi += $emi['monthly_emi'];
        $active_count++;
    } else {
        $total_completed_emi += $emi['monthly_emi'];
        $completed_count++;
    }
}

// Get monthly budget for affordability check
$current_month = (int)date('m');
$current_year = (int)date('Y');
$monthly_budget = 0;
$stmt_budget = $conn->prepare("SELECT amount FROM budgets WHERE user_id = ? AND month = ? AND year = ?");
if ($stmt_budget !== false) {
    $stmt_budget->bind_param("iii", $user_id, $current_month, $current_year);
    if ($stmt_budget->execute()) {
        $result_budget = $stmt_budget->get_result();
        if ($result_budget && $row = $result_budget->fetch_assoc()) {
            $monthly_budget = (float)($row['amount'] ?? 0);
        }
    }
    $stmt_budget->close();
}

// If no budget for current month, get latest budget
if ($monthly_budget == 0) {
    $stmt_latest = $conn->prepare(
        "SELECT amount FROM budgets WHERE user_id = ? ORDER BY year DESC, month DESC LIMIT 1"
    );
    if ($stmt_latest !== false) {
        $stmt_latest->bind_param("i", $user_id);
        if ($stmt_latest->execute()) {
            $result_latest = $stmt_latest->get_result();
            if ($result_latest && $row = $result_latest->fetch_assoc()) {
                $monthly_budget = (float)($row['amount'] ?? 0);
            }
        }
        $stmt_latest->close();
    }
}

$emi_percentage = $monthly_budget > 0 ? ($total_active_emi / $monthly_budget) * 100 : 0;
$current_date = date('Y-m-d');

// Display success/error messages
$success_message = isset($_SESSION['emi_success']) ? $_SESSION['emi_success'] : '';
$error_message = isset($_SESSION['emi_error']) ? $_SESSION['emi_error'] : '';
unset($_SESSION['emi_success'], $_SESSION['emi_error']);
?>

<div class="container mt-4">
    <div class="row mb-3">
        <div class="col-md-12">
            <h3>My EMIs</h3>
            <p class="text-muted">Track all your Equated Monthly Installments</p>
        </div>
    </div>

    <?php if ($success_message): ?>
        <div class="alert alert-success alert-dismissible fade show" role="alert">
            <?php echo htmlspecialchars($success_message); ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <?php if ($error_message): ?>
        <div class="alert alert-danger alert-dismissible fade show" role="alert">
            <?php echo htmlspecialchars($error_message); ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <!-- Summary Cards -->
    <div class="row mb-4">
        <div class="col-md-3 mb-3">
            <div class="card shadow-sm glass-card border-primary">
                <div class="card-body">
                    <h6 class="card-title text-primary">Active EMIs</h6>
                    <h3 class="mb-0"><?php echo $active_count; ?></h3>
                </div>
            </div>
        </div>
        <div class="col-md-3 mb-3">
            <div class="card shadow-sm glass-card border-success">
                <div class="card-body">
                    <h6 class="card-title text-success">Completed EMIs</h6>
                    <h3 class="mb-0"><?php echo $completed_count; ?></h3>
                </div>
            </div>
        </div>
        <div class="col-md-3 mb-3">
            <div class="card shadow-sm glass-card border-info">
                <div class="card-body">
                    <h6 class="card-title text-info">Total Monthly EMI</h6>
                    <h3 class="mb-0">₹<?php echo number_format($total_active_emi, 2); ?></h3>
                </div>
            </div>
        </div>
        <div class="col-md-3 mb-3">
            <div class="card shadow-sm glass-card border-warning">
                <div class="card-body">
                    <h6 class="card-title text-warning">EMI Load %</h6>
                    <h3 class="mb-0">
                        <?php 
                        if ($monthly_budget > 0) {
                            echo number_format($emi_percentage, 1) . "%";
                        } else {
                            echo "N/A";
                        }
                        ?>
                    </h3>
                    <?php if ($monthly_budget > 0): ?>
                        <small class="text-muted">
                            <?php if ($emi_percentage > 40): ?>
                                <span class="text-danger">Exceeds 40% limit</span>
                            <?php else: ?>
                                <span class="text-success">Within safe limit</span>
                            <?php endif; ?>
                        </small>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <!-- EMI List -->
    <?php if (count($emi_list) > 0): ?>
        <?php foreach ($emi_list as $emi): ?>
            <div class="row mb-4">
                <div class="col-md-12">
                    <div class="card shadow-sm">
                        <div class="card-header bg-dark text-white d-flex justify-content-between align-items-center">
                            <h5 class="mb-0"><?php echo htmlspecialchars($emi['item_name']); ?></h5>
                            <?php if ($emi['status'] === 'Active'): ?>
                                <span class="badge bg-success">Active</span>
                            <?php else: ?>
                                <span class="badge bg-secondary">Completed</span>
                            <?php endif; ?>
                        </div>
                        <div class="card-body">
                            <!-- EMI Details Row -->
                            <div class="row mb-3">
                                <div class="col-md-3">
                                    <strong>Total Amount:</strong><br>
                                    ₹<?php echo number_format($emi['total_amount'], 2); ?>
                                </div>
                                <div class="col-md-3">
                                    <strong>Down Payment:</strong><br>
                                    ₹<?php echo number_format($emi['down_payment'], 2); ?>
                                </div>
                                <div class="col-md-3">
                                    <strong>Loan Amount:</strong><br>
                                    ₹<?php echo number_format($emi['loan_amount'], 2); ?>
                                </div>
                                <div class="col-md-3">
                                    <strong>Monthly EMI:</strong><br>
                                    <span class="text-primary">₹<?php echo number_format($emi['monthly_emi'], 2); ?></span>
                                </div>
                            </div>
                            
                            <div class="row mb-3">
                                <div class="col-md-3">
                                    <strong>Interest Rate:</strong><br>
                                    <?php echo number_format($emi['interest_rate'], 2); ?>%
                                </div>
                                <div class="col-md-3">
                                    <strong>Tenure:</strong><br>
                                    <?php echo $emi['tenure_months']; ?> months
                                </div>
                                <div class="col-md-3">
                                    <strong>Progress:</strong><br>
                                    <?php echo $emi['paid_count']; ?> / <?php echo $emi['total_installments']; ?> paid
                                    <?php if ($emi['total_installments'] > 0): ?>
                                        <?php 
                                        $progress = ($emi['paid_count'] / $emi['total_installments']) * 100;
                                        ?>
                                        <div class="progress mt-1" style="height: 8px;">
                                            <div class="progress-bar" role="progressbar" 
                                                 style="width: <?php echo $progress; ?>%"></div>
                                        </div>
                                    <?php endif; ?>
                                </div>
                                <div class="col-md-3">
                                    <strong>Remaining:</strong><br>
                                    <?php echo $emi['remaining_months']; ?> months
                                </div>
                            </div>

                            <!-- Current Month's Installment -->
                            <?php if ($emi['status'] === 'Active'): ?>
                                <?php
                                // Get current month's unpaid installment
                                $current_month_start = date('Y-m-01');
                                $current_month_end = date('Y-m-t');
                                
                                $stmt_installment = $conn->prepare(
                                    "SELECT installment_id, installment_number, due_date, amount, status 
                                     FROM emi_installments 
                                     WHERE emi_id = ? 
                                     AND due_date >= ? 
                                     AND due_date <= ? 
                                     AND status = 'Unpaid' 
                                     ORDER BY due_date ASC 
                                     LIMIT 1"
                                );
                                
                                $current_installment = null;
                                if ($stmt_installment !== false) {
                                    $stmt_installment->bind_param("iss", $emi['emi_id'], $current_month_start, $current_month_end);
                                    if ($stmt_installment->execute()) {
                                        $result_installment = $stmt_installment->get_result();
                                        if ($result_installment && $row = $result_installment->fetch_assoc()) {
                                            $current_installment = $row;
                                        }
                                    }
                                    $stmt_installment->close();
                                }
                                
                                // If no installment found for current month, get next unpaid installment
                                if (!$current_installment) {
                                    $stmt_next = $conn->prepare(
                                        "SELECT installment_id, installment_number, due_date, amount, status 
                                         FROM emi_installments 
                                         WHERE emi_id = ? 
                                         AND status = 'Unpaid' 
                                         ORDER BY due_date ASC 
                                         LIMIT 1"
                                    );
                                    
                                    if ($stmt_next !== false) {
                                        $stmt_next->bind_param("i", $emi['emi_id']);
                                        if ($stmt_next->execute()) {
                                            $result_next = $stmt_next->get_result();
                                            if ($result_next && $row = $result_next->fetch_assoc()) {
                                                $current_installment = $row;
                                            }
                                        }
                                        $stmt_next->close();
                                    }
                                }
                                ?>
                                
                                <?php if ($current_installment): ?>
                                    <div class="alert alert-info mb-3">
                                        <div class="d-flex justify-content-between align-items-center">
                                            <div>
                                                <strong>Current Installment:</strong><br>
                                                Installment #<?php echo $current_installment['installment_number']; ?> - 
                                                Due Date: <?php echo date('d M Y', strtotime($current_installment['due_date'])); ?><br>
                                                Amount: <strong>₹<?php echo number_format($current_installment['amount'], 2); ?></strong>
                                            </div>
                                            <div>
                                                <form method="POST" action="mark_emi_paid.php" style="display: inline;">
                                                    <input type="hidden" name="installment_id" value="<?php echo $current_installment['installment_id']; ?>">
                                                    <input type="hidden" name="emi_id" value="<?php echo $emi['emi_id']; ?>">
                                                    <button type="submit" class="btn btn-success" 
                                                            onclick="return confirm('Mark this installment as paid? This will add ₹<?php echo number_format($current_installment['amount'], 2); ?> to your expenses.');">
                                                        Mark as Paid
                                                    </button>
                                                </form>
                                            </div>
                                        </div>
                                    </div>
                                <?php endif; ?>
                            <?php endif; ?>

                            <!-- Installment History -->
                            <div class="mt-3">
                                <h6>Installment History</h6>
                                <div class="table-responsive">
                                    <table class="table table-sm table-bordered">
                                        <thead>
                                            <tr>
                                                <th>#</th>
                                                <th>Due Date</th>
                                                <th>Amount</th>
                                                <th>Status</th>
                                                <th>Paid Date</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php
                                            // Fetch all installments for this EMI
                                            $installments = [];
                                            $stmt_inst = $conn->prepare(
                                                "SELECT installment_id, installment_number, due_date, amount, status, paid_date 
                                                 FROM emi_installments 
                                                 WHERE emi_id = ? 
                                                 ORDER BY installment_number ASC"
                                            );
                                            
                                            if ($stmt_inst !== false) {
                                                $stmt_inst->bind_param("i", $emi['emi_id']);
                                                if ($stmt_inst->execute()) {
                                                    $result_inst = $stmt_inst->get_result();
                                                    while ($row = $result_inst->fetch_assoc()) {
                                                        $installments[] = $row;
                                                    }
                                                }
                                                $stmt_inst->close();
                                            }
                                            
                                            foreach ($installments as $inst):
                                            ?>
                                                <tr class="<?php echo $inst['status'] === 'Paid' ? 'table-success' : ''; ?>">
                                                    <td><?php echo $inst['installment_number']; ?></td>
                                                    <td><?php echo date('d M Y', strtotime($inst['due_date'])); ?></td>
                                                    <td>₹<?php echo number_format($inst['amount'], 2); ?></td>
                                                    <td>
                                                        <?php if ($inst['status'] === 'Paid'): ?>
                                                            <span class="badge bg-success">Paid</span>
                                                        <?php else: ?>
                                                            <span class="badge bg-warning">Unpaid</span>
                                                        <?php endif; ?>
                                                    </td>
                                                    <td>
                                                        <?php echo $inst['paid_date'] ? date('d M Y', strtotime($inst['paid_date'])) : '-'; ?>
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
            </div>
        <?php endforeach; ?>
    <?php else: ?>
        <div class="row">
            <div class="col-md-12">
                <div class="card shadow-sm">
                    <div class="card-body text-center py-5">
                        <h5 class="text-muted">No EMIs found</h5>
                        <p class="text-muted">Start tracking your EMIs by adding your first one.</p>
                        <a href="add_emi.php" class="btn btn-dark">Add Your First EMI</a>
                    </div>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <div class="row mt-4">
        <div class="col-md-12">
            <a href="add_emi.php" class="btn btn-primary">Add New EMI</a>
            <a href="dashboard.php" class="btn btn-outline-secondary">Back to Dashboard</a>
        </div>
    </div>
</div>

<?php include("../includes/footer.php"); ?>
