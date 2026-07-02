<?php
/**
 * EMI Expense Integration Script
 * 
 * This script should be run monthly (via cron job or scheduled task) to:
 * 1. Add EMI payments as expenses for the current month
 * 2. Update remaining_months for each EMI
 * 3. Mark EMIs as Completed when remaining_months reaches 0
 * 4. Update next_due_date for next month
 * 
 * To run manually: Access via browser or command line: php process_emi_expenses.php
 * For cron: 0 0 1 * * php /path/to/process_emi_expenses.php
 */

require("../config/db.php");

// Get current month and year
$current_month = (int)date('m');
$current_year = (int)date('Y');
$current_date = date('Y-m-d');

echo "Processing EMI expenses for " . date('F Y') . "...\n\n";

// Fetch all active EMIs
$active_emis = [];
$stmt = $conn->prepare(
    "SELECT emi_id, user_id, item_name, monthly_emi, remaining_months, next_due_date 
     FROM emi 
     WHERE status = 'Active'"
);

if ($stmt === false) {
    die("Database error: " . $conn->error . "\n");
}

$stmt->execute();
$result = $stmt->get_result();
while ($row = $result->fetch_assoc()) {
    $active_emis[] = $row;
}
$stmt->close();

$processed_count = 0;
$completed_count = 0;
$expense_added_count = 0;

foreach ($active_emis as $emi) {
    $emi_id = $emi['emi_id'];
    $user_id = $emi['user_id'];
    $item_name = $emi['item_name'];
    $monthly_emi = $emi['monthly_emi'];
    $remaining_months = $emi['remaining_months'];
    $next_due_date = $emi['next_due_date'];
    
    // Check if EMI due date is in current month
    $due_month = (int)date('m', strtotime($next_due_date));
    $due_year = (int)date('Y', strtotime($next_due_date));
    
    // Process if due date is in current month or has passed
    if (($due_year < $current_year) || 
        ($due_year == $current_year && $due_month <= $current_month)) {
        
        // Check if EMI expense already added for this month
        $expense_date = date('Y-m-01', strtotime($next_due_date)); // First day of due month
        $stmt_check = $conn->prepare(
            "SELECT id FROM expenses 
             WHERE user_id = ? AND category = 'EMI' AND note LIKE ? 
             AND DATE_FORMAT(expense_date, '%Y-%m') = DATE_FORMAT(?, '%Y-%m')"
        );
        
        $note_pattern = "%" . $item_name . "%";
        $stmt_check->bind_param("iss", $user_id, $note_pattern, $expense_date);
        $stmt_check->execute();
        $result_check = $stmt_check->get_result();
        $expense_exists = $result_check->num_rows > 0;
        $stmt_check->close();
        
        if (!$expense_exists) {
            // Add EMI as expense
            $category = 'EMI';
            $payment_method = 'Auto-Debit'; // Default payment method for EMI
            $note = "EMI Payment: " . $item_name;
            
            $stmt_expense = $conn->prepare(
                "INSERT INTO expenses (user_id, category, amount, payment_method, note, expense_date) 
                 VALUES (?, ?, ?, ?, ?, ?)"
            );
            
            if ($stmt_expense !== false) {
                $stmt_expense->bind_param("isdsss", $user_id, $category, $monthly_emi, 
                                         $payment_method, $note, $expense_date);
                
                if ($stmt_expense->execute()) {
                    $expense_added_count++;
                    echo "✓ Added expense: ₹" . number_format($monthly_emi, 2) . 
                         " for " . $item_name . " (User ID: $user_id)\n";
                } else {
                    echo "✗ Failed to add expense for " . $item_name . ": " . $stmt_expense->error . "\n";
                }
                $stmt_expense->close();
            }
        } else {
            echo "- Expense already exists for " . $item_name . " in " . date('F Y', strtotime($expense_date)) . "\n";
        }
        
        // Update remaining_months
        $remaining_months--;
        
        if ($remaining_months <= 0) {
            // Mark EMI as Completed
            $status = 'Completed';
            $next_due_date_new = null;
            
            $stmt_update = $conn->prepare(
                "UPDATE emi SET remaining_months = 0, status = ?, next_due_date = NULL 
                 WHERE emi_id = ?"
            );
            
            if ($stmt_update !== false) {
                $stmt_update->bind_param("si", $status, $emi_id);
                if ($stmt_update->execute()) {
                    $completed_count++;
                    echo "✓ Marked EMI as Completed: " . $item_name . "\n";
                }
                $stmt_update->close();
            }
        } else {
            // Update next_due_date for next month
            $next_due_date_new = date('Y-m-d', strtotime($next_due_date . ' +1 month'));
            
            $stmt_update = $conn->prepare(
                "UPDATE emi SET remaining_months = ?, next_due_date = ? WHERE emi_id = ?"
            );
            
            if ($stmt_update !== false) {
                $stmt_update->bind_param("isi", $remaining_months, $next_due_date_new, $emi_id);
                if ($stmt_update->execute()) {
                    $processed_count++;
                    echo "✓ Updated EMI: " . $item_name . " - Remaining: $remaining_months months, Next due: $next_due_date_new\n";
                }
                $stmt_update->close();
            }
        }
    }
}

echo "\n=== Summary ===\n";
echo "EMIs Processed: $processed_count\n";
echo "EMIs Completed: $completed_count\n";
echo "Expenses Added: $expense_added_count\n";
echo "\nProcessing completed!\n";

$conn->close();
?>

