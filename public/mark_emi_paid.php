<?php
/**
 * Mark EMI Installment as Paid
 * 
 * This script handles marking an EMI installment as paid:
 * 1. Updates installment status to 'Paid'
 * 2. Sets paid_date to current date
 * 3. Automatically adds EMI amount to expenses table
 * 4. Updates remaining_months in emi table
 * 5. Checks if all installments are paid and marks EMI as Completed
 * 6. Recalculates monthly budget impact
 */

session_start();
require("../config/db.php");

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

$user_id = $_SESSION['user_id'];
$message = "";
$message_type = "";

// Validate POST data
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $installment_id = filter_var($_POST['installment_id'] ?? 0, FILTER_VALIDATE_INT);
    $emi_id = filter_var($_POST['emi_id'] ?? 0, FILTER_VALIDATE_INT);
    
    if ($installment_id <= 0 || $emi_id <= 0) {
        $_SESSION['emi_error'] = "Invalid installment or EMI ID.";
        header("Location: view_emi.php");
        exit;
    }
    
    // SECURITY CHECK: Verify that this EMI belongs to the logged-in user
    $stmt_check = $conn->prepare("SELECT user_id FROM emi WHERE emi_id = ?");
    if ($stmt_check === false) {
        $_SESSION['emi_error'] = "Database error. Please try again.";
        header("Location: view_emi.php");
        exit;
    }
    
    $stmt_check->bind_param("i", $emi_id);
    $stmt_check->execute();
    $result_check = $stmt_check->get_result();
    
    if (!$result_check || $result_check->num_rows === 0) {
        $stmt_check->close();
        $_SESSION['emi_error'] = "EMI not found.";
        header("Location: view_emi.php");
        exit;
    }
    
    $emi_data = $result_check->fetch_assoc();
    if ($emi_data['user_id'] != $user_id) {
        $stmt_check->close();
        $_SESSION['emi_error'] = "You can only mark your own EMI installments as paid.";
        header("Location: view_emi.php");
        exit;
    }
    $stmt_check->close();
    
    // Get installment details
    $stmt_inst = $conn->prepare(
        "SELECT ei.installment_id, ei.emi_id, ei.installment_number, ei.amount, ei.due_date, ei.status, 
         e.monthly_emi, e.item_name, e.remaining_months 
         FROM emi_installments ei 
         JOIN emi e ON ei.emi_id = e.emi_id 
         WHERE ei.installment_id = ? AND ei.emi_id = ?"
    );
    
    if ($stmt_inst === false) {
        $_SESSION['emi_error'] = "Database error. Please try again.";
        header("Location: view_emi.php");
        exit;
    }
    
    $stmt_inst->bind_param("ii", $installment_id, $emi_id);
    $stmt_inst->execute();
    $result_inst = $stmt_inst->get_result();
    
    if (!$result_inst || $result_inst->num_rows === 0) {
        $stmt_inst->close();
        $_SESSION['emi_error'] = "Installment not found.";
        header("Location: view_emi.php");
        exit;
    }
    
    $installment = $result_inst->fetch_assoc();
    
    // Check if already paid
    if ($installment['status'] === 'Paid') {
        $stmt_inst->close();
        $_SESSION['emi_error'] = "This installment is already marked as paid.";
        header("Location: view_emi.php");
        exit;
    }
    
    $stmt_inst->close();
    
    // Start transaction
    $conn->begin_transaction();
    
    try {
        // Step 1: Update installment status to 'Paid'
        $paid_date = date('Y-m-d');
        $stmt_update = $conn->prepare(
            "UPDATE emi_installments 
             SET status = 'Paid', paid_date = ? 
             WHERE installment_id = ?"
        );
        
        if ($stmt_update === false) {
            throw new Exception("Failed to prepare update statement.");
        }
        
        $stmt_update->bind_param("si", $paid_date, $installment_id);
        if (!$stmt_update->execute()) {
            throw new Exception("Failed to update installment: " . $stmt_update->error);
        }
        $stmt_update->close();
        
        // Step 2: Add EMI amount to expenses table
        // Use the due_date month/year for the expense date (first day of that month)
        $expense_date = date('Y-m-01', strtotime($installment['due_date']));
        $category = 'EMI';
        $payment_method = 'Auto-Debit';
        $note = "EMI Payment: " . $installment['item_name'] . " (Installment #" . 
                $installment['installment_number'] . ")";
        
        $stmt_expense = $conn->prepare(
            "INSERT INTO expenses (user_id, category, amount, payment_method, note, expense_date) 
             VALUES (?, ?, ?, ?, ?, ?)"
        );
        
        if ($stmt_expense === false) {
            throw new Exception("Failed to prepare expense insert statement.");
        }
        
        $stmt_expense->bind_param("isdsss", $user_id, $category, $installment['amount'], 
                                 $payment_method, $note, $expense_date);
        
        if (!$stmt_expense->execute()) {
            throw new Exception("Failed to add expense: " . $stmt_expense->error);
        }
        $stmt_expense->close();
        
        // Step 3: Check remaining unpaid installments (this becomes the source of truth)
        $stmt_count = $conn->prepare(
            "SELECT COUNT(*) as unpaid_count 
             FROM emi_installments 
             WHERE emi_id = ? AND status = 'Unpaid'"
        );
        
        if ($stmt_count === false) {
            throw new Exception("Failed to prepare count statement.");
        }
        
        $stmt_count->bind_param("i", $emi_id);
        $stmt_count->execute();
        $result_count = $stmt_count->get_result();
        $unpaid_count = $result_count->fetch_assoc()['unpaid_count'] ?? 0;
        $stmt_count->close();

        // Update remaining_months to match unpaid installments
        $stmt_emi_update = $conn->prepare(
            "UPDATE emi SET remaining_months = ? WHERE emi_id = ?"
        );
        if ($stmt_emi_update === false) {
            throw new Exception("Failed to prepare EMI update statement.");
        }
        $stmt_emi_update->bind_param("ii", $unpaid_count, $emi_id);
        if (!$stmt_emi_update->execute()) {
            throw new Exception("Failed to update remaining_months: " . $stmt_emi_update->error);
        }
        $stmt_emi_update->close();

        // Update next_due_date to the next unpaid installment due date (or NULL if completed)
        $next_due = null;
        $stmt_next_due = $conn->prepare(
            "SELECT due_date FROM emi_installments 
             WHERE emi_id = ? AND status = 'Unpaid'
             ORDER BY due_date ASC LIMIT 1"
        );
        if ($stmt_next_due !== false) {
            $stmt_next_due->bind_param("i", $emi_id);
            if ($stmt_next_due->execute()) {
                $res_next = $stmt_next_due->get_result();
                if ($res_next && ($row_next = $res_next->fetch_assoc())) {
                    $next_due = $row_next['due_date'];
                }
            }
            $stmt_next_due->close();
        }
        $stmt_set_next = $conn->prepare("UPDATE emi SET next_due_date = ? WHERE emi_id = ?");
        if ($stmt_set_next !== false) {
            $stmt_set_next->bind_param("si", $next_due, $emi_id);
            $stmt_set_next->execute();
            $stmt_set_next->close();
        }
        
        // Step 4: If all installments are paid, mark EMI as Completed
        if ($unpaid_count == 0) {
            $status = 'Completed';
            $stmt_complete = $conn->prepare(
                "UPDATE emi SET status = ?, remaining_months = 0, next_due_date = NULL 
                 WHERE emi_id = ?"
            );
            
            if ($stmt_complete === false) {
                throw new Exception("Failed to prepare completion statement.");
            }
            
            $stmt_complete->bind_param("si", $status, $emi_id);
            if (!$stmt_complete->execute()) {
                throw new Exception("Failed to mark EMI as completed: " . $stmt_complete->error);
            }
            $stmt_complete->close();
        }
        
        // Commit transaction
        $conn->commit();
        
        // Success message
        $_SESSION['emi_success'] = "Installment marked as paid successfully! ₹" . 
                                   number_format($installment['amount'], 2) . 
                                   " has been added to your expenses.";
        // Budget recalculation happens automatically in your existing screens (they SUM from expenses).
        // We intentionally do not add budget alerts here because this project has mixed budget schemas
        // in different modules; adding alerts here could break existing code.
        
    } catch (Exception $e) {
        // Rollback transaction on error
        $conn->rollback();
        $_SESSION['emi_error'] = "Error: " . $e->getMessage();
    }
} else {
    $_SESSION['emi_error'] = "Invalid request method.";
}

header("Location: view_emi.php");
exit;
?>

