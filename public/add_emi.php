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
$affordability_result = null;

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $item_name = trim($_POST['item_name'] ?? '');
    $total_amount = filter_var($_POST['total_amount'] ?? 0, FILTER_VALIDATE_FLOAT);
    $down_payment = filter_var($_POST['down_payment'] ?? 0, FILTER_VALIDATE_FLOAT);
    $interest_rate = filter_var($_POST['interest_rate'] ?? 0, FILTER_VALIDATE_FLOAT);
    $tenure_months = filter_var($_POST['tenure_months'] ?? 0, FILTER_VALIDATE_INT);
    $start_date = $_POST['start_date'] ?? date('Y-m-d');

    // Validate inputs
    if ($item_name === '' || $total_amount === false || $total_amount <= 0 || 
        $down_payment === false || $down_payment < 0 ||
        $interest_rate === false || $interest_rate < 0 || 
        $tenure_months === false || $tenure_months <= 0) {
        $message = "Please fill all required fields correctly.";
        $message_type = "danger";
    } elseif ($down_payment >= $total_amount) {
        $message = "Down payment cannot be greater than or equal to total amount.";
        $message_type = "danger";
    } else {
        // Calculate loan_amount = total_amount - down_payment
        $loan_amount = $total_amount - $down_payment;
        
        // Calculate EMI using standard formula: EMI = P × r × (1 + r)^n / ((1 + r)^n - 1)
        // Where P = loan_amount (principal), r = monthly interest rate, n = number of months
        $principal = $loan_amount;
        $monthly_rate = ($interest_rate / 100) / 12; // Convert annual rate to monthly
        $n = $tenure_months;
        
        if ($monthly_rate == 0) {
            // If no interest, EMI is simply principal divided by tenure
            $monthly_emi = $principal / $n;
        } else {
            // Standard EMI formula
            $monthly_emi = ($principal * $monthly_rate * pow(1 + $monthly_rate, $n)) / 
                          (pow(1 + $monthly_rate, $n) - 1);
        }
        
        $monthly_emi = round($monthly_emi, 2);
        $total_payable = round($monthly_emi * $tenure_months, 2);
        
        // Calculate next due date (first payment is due one month after start date)
        $next_due_date = date('Y-m-d', strtotime($start_date . ' +1 month'));
        
        // AFFORDABILITY CHECK - Smart Feature
        // Rule: Total EMI load (existing + new) should not exceed 40% of monthly budget
        $current_month = (int)date('m');
        $current_year = (int)date('Y');
        
        // Get user's monthly budget for current month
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
        
        // If no budget set for current month, try to get latest budget
        if ($monthly_budget == 0) {
            $stmt_latest_budget = $conn->prepare(
                "SELECT amount FROM budgets WHERE user_id = ? ORDER BY year DESC, month DESC LIMIT 1"
            );
            if ($stmt_latest_budget !== false) {
                $stmt_latest_budget->bind_param("i", $user_id);
                if ($stmt_latest_budget->execute()) {
                    $result_latest = $stmt_latest_budget->get_result();
                    if ($result_latest && $row = $result_latest->fetch_assoc()) {
                        $monthly_budget = (float)($row['amount'] ?? 0);
                    }
                }
                $stmt_latest_budget->close();
            }
        }
        
        // Calculate total existing active EMI load
        $total_existing_emi = 0;
        $stmt_existing = $conn->prepare(
            "SELECT SUM(monthly_emi) as total FROM emi WHERE user_id = ? AND status = 'Active'"
        );
        if ($stmt_existing !== false) {
            $stmt_existing->bind_param("i", $user_id);
            if ($stmt_existing->execute()) {
                $result_existing = $stmt_existing->get_result();
                if ($result_existing && $row = $result_existing->fetch_assoc()) {
                    $total_existing_emi = (float)($row['total'] ?? 0);
                }
            }
            $stmt_existing->close();
        }
        
        // Calculate total EMI load after adding new EMI
        $total_emi_load = $total_existing_emi + $monthly_emi;
        $max_allowed_emi = $monthly_budget * 0.40; // 40% of monthly budget
        
        // Store affordability result for display
        $affordability_result = [
            'monthly_budget' => $monthly_budget,
            'existing_emi' => $total_existing_emi,
            'new_emi' => $monthly_emi,
            'total_emi_load' => $total_emi_load,
            'max_allowed' => $max_allowed_emi,
            'is_affordable' => ($monthly_budget > 0 && $total_emi_load <= $max_allowed_emi) || $monthly_budget == 0
        ];
        
        // Only save EMI if affordable OR if no budget is set (allow but warn)
        if ($affordability_result['is_affordable'] || $monthly_budget == 0) {
            // Insert EMI into database
            $remaining_months = $tenure_months;
            $status = 'Active';
            
            $stmt = $conn->prepare(
                "INSERT INTO emi (user_id, item_name, total_amount, down_payment, loan_amount, 
                 interest_rate, tenure_months, monthly_emi, remaining_months, start_date, next_due_date, status) 
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
            );
            
            if ($stmt === false) {
                $message = "Database error. Please try again.";
                $message_type = "danger";
            } else {
                // Types: i s d d d d i d i s s s
                $stmt->bind_param("isddddidisss", $user_id, $item_name, $total_amount, $down_payment, 
                                 $loan_amount, $interest_rate, $tenure_months, $monthly_emi, 
                                 $remaining_months, $start_date, $next_due_date, $status);
                
                if ($stmt->execute()) {
                    $emi_id = $stmt->insert_id;
                    $stmt->close();
                    
                    // AUTO-GENERATE INSTALLMENT RECORDS for each month of tenure
                    // Each installment is marked as 'Unpaid' initially
                    $installment_date = strtotime($start_date . ' +1 month'); // First installment due one month after start
                    
                    for ($i = 1; $i <= $tenure_months; $i++) {
                        $due_date = date('Y-m-d', $installment_date);
                        
                        $stmt_installment = $conn->prepare(
                            "INSERT INTO emi_installments (emi_id, installment_number, due_date, amount, status) 
                             VALUES (?, ?, ?, ?, 'Unpaid')"
                        );
                        
                        if ($stmt_installment !== false) {
                            $stmt_installment->bind_param("iisd", $emi_id, $i, $due_date, $monthly_emi);
                            $stmt_installment->execute();
                            $stmt_installment->close();
                        }
                        
                        // Move to next month for next installment
                        $installment_date = strtotime(date('Y-m-d', $installment_date) . ' +1 month');
                    }
                    
                    if ($monthly_budget == 0) {
                        $message = "EMI added successfully! Note: No monthly budget set. Please set a budget for better EMI management.";
                        $message_type = "warning";
                    } else {
                        $message = "EMI added successfully! Your EMI load is within affordable limits. " . 
                                   $tenure_months . " installment(s) have been created.";
                        $message_type = "success";
                    }
                    
                    // Reset form by redirecting
                    $_SESSION['emi_success'] = $message;
                    header("Location: add_emi.php");
                    exit;
                } else {
                    $message = "Failed to add EMI: " . $stmt->error;
                    $message_type = "danger";
                    $stmt->close();
                }
            }
        } else {
            // Not affordable - show warning and do NOT save
            $message = "EMI cannot be added! Your total EMI load (₹" . number_format($total_emi_load, 2) . 
                      ") exceeds 40% of your monthly budget (₹" . number_format($monthly_budget, 2) . 
                      "). Maximum allowed EMI: ₹" . number_format($max_allowed_emi, 2) . ".";
            $message_type = "danger";
        }
    }
}

// Display success message from session
if (isset($_SESSION['emi_success'])) {
    $message = $_SESSION['emi_success'];
    $message_type = "success";
    unset($_SESSION['emi_success']);
}
?>

<div class="container mt-4">
    <div class="row justify-content-center">
        <div class="col-md-8">
            <div class="card shadow-sm">
                <div class="card-header bg-dark text-white">
                    <h4 class="mb-0">Add New EMI</h4>
                </div>
                <div class="card-body">
                    <?php if ($message): ?>
                        <div class="alert alert-<?php echo $message_type; ?> alert-dismissible fade show" role="alert">
                            <?php echo htmlspecialchars($message); ?>
                            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                        </div>
                    <?php endif; ?>

                    <?php if ($affordability_result && !$affordability_result['is_affordable']): ?>
                        <div class="alert alert-danger">
                            <h6><strong>Affordability Check Failed</strong></h6>
                            <ul class="mb-0">
                                <li>Monthly Budget: ₹<?php echo number_format($affordability_result['monthly_budget'], 2); ?></li>
                                <li>Existing EMI Load: ₹<?php echo number_format($affordability_result['existing_emi'], 2); ?></li>
                                <li>New EMI Amount: ₹<?php echo number_format($affordability_result['new_emi'], 2); ?></li>
                                <li>Total EMI Load: ₹<?php echo number_format($affordability_result['total_emi_load'], 2); ?></li>
                                <li>Maximum Allowed (40%): ₹<?php echo number_format($affordability_result['max_allowed'], 2); ?></li>
                            </ul>
                        </div>
                    <?php endif; ?>

                    <form method="POST" id="emiForm">
                        <div class="mb-3">
                            <label class="form-label">Item Name *</label>
                            <input type="text" name="item_name" class="form-control" 
                                   placeholder="e.g., iPhone, Car Loan, Home Loan" required>
                        </div>

                        <div class="mb-3">
                            <label class="form-label">Total Amount (₹) *</label>
                            <input type="number" step="0.01" min="0.01" name="total_amount" 
                                   class="form-control" placeholder="100000" required id="total_amount">
                            <small class="text-muted">Total purchase price</small>
                        </div>

                        <div class="mb-3">
                            <label class="form-label">Down Payment (₹) *</label>
                            <input type="number" step="0.01" min="0" name="down_payment" 
                                   class="form-control" placeholder="20000" required id="down_payment">
                            <small class="text-muted">Amount paid upfront</small>
                        </div>

                        <div class="mb-3">
                            <div class="alert alert-info">
                                <strong>Loan Amount:</strong> <span id="loan_amount_display">₹0.00</span>
                                <small class="d-block text-muted">(Total Amount - Down Payment)</small>
                            </div>
                        </div>

                        <div class="mb-3">
                            <label class="form-label">Interest Rate (% per annum) *</label>
                            <input type="number" step="0.01" min="0" name="interest_rate" 
                                   class="form-control" placeholder="12.5" required>
                        </div>

                        <div class="mb-3">
                            <label class="form-label">Tenure (months) *</label>
                            <input type="number" min="1" name="tenure_months" class="form-control" 
                                   placeholder="24" required>
                        </div>

                        <div class="mb-3">
                            <label class="form-label">Start Date *</label>
                            <input type="date" name="start_date" class="form-control" 
                                   value="<?php echo date('Y-m-d'); ?>" required>
                        </div>

                        <div class="mb-3">
                            <button type="submit" class="btn btn-dark w-100">Calculate & Add EMI</button>
                        </div>
                    </form>

                    <div class="mt-3">
                        <a href="view_emi.php" class="btn btn-outline-primary">View All EMIs</a>
                        <a href="dashboard.php" class="btn btn-outline-secondary">Back to Dashboard</a>
                    </div>
                </div>
            </div>

            <!-- EMI Calculation Info Card -->
            <div class="card shadow-sm mt-3">
                <div class="card-header bg-info text-white">
                    <h6 class="mb-0">How EMI Works</h6>
                </div>
                <div class="card-body">
                    <p class="mb-2"><strong>Loan Amount:</strong> Total Amount - Down Payment</p>
                    <p class="mb-2"><strong>EMI Calculation:</strong> Based on loan amount, not total amount</p>
                    <p class="mb-2"><strong>Affordability Rule:</strong> Total EMI load should not exceed 40% of your monthly budget.</p>
                    <p class="mb-0 text-muted small">
                        Installments are automatically created for each month. You can mark them as paid when you make the payment.
                    </p>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
// Real-time loan amount calculation
document.getElementById('total_amount').addEventListener('input', calculateLoanAmount);
document.getElementById('down_payment').addEventListener('input', calculateLoanAmount);

function calculateLoanAmount() {
    const totalAmount = parseFloat(document.getElementById('total_amount').value) || 0;
    const downPayment = parseFloat(document.getElementById('down_payment').value) || 0;
    const loanAmount = Math.max(0, totalAmount - downPayment);
    document.getElementById('loan_amount_display').textContent = '₹' + loanAmount.toFixed(2);
}
</script>

<?php include("../includes/footer.php"); ?>
