<?php
/**
 * EMI Alert Generation Script
 * 
 * This script generates alerts for EMIs:
 * - 7 days before EMI due date
 * - On EMI due date
 * 
 * Should be run daily (via cron job or scheduled task)
 * Cron example: 0 9 * * * php /path/to/generate_emi_alerts.php
 */

require("../config/db.php");

$today = date('Y-m-d');
$seven_days_later = date('Y-m-d', strtotime('+7 days'));

echo "Generating EMI alerts for " . $today . "...\n\n";

// Fetch all active EMIs with due dates approaching
$active_emis = [];
$stmt = $conn->prepare(
    "SELECT emi_id, user_id, item_name, monthly_emi, next_due_date 
     FROM emi 
     WHERE status = 'Active' 
     AND next_due_date IS NOT NULL 
     AND next_due_date >= ? 
     AND next_due_date <= ?"
);

if ($stmt === false) {
    die("Database error: " . $conn->error . "\n");
}

$stmt->bind_param("ss", $today, $seven_days_later);
$stmt->execute();
$result = $stmt->get_result();
while ($row = $result->fetch_assoc()) {
    $active_emis[] = $row;
}
$stmt->close();

$alerts_created = 0;

foreach ($active_emis as $emi) {
    $user_id = $emi['user_id'];
    $item_name = $emi['item_name'];
    $monthly_emi = $emi['monthly_emi'];
    $next_due_date = $emi['next_due_date'];
    
    // Calculate days until due
    $due_date_obj = new DateTime($next_due_date);
    $today_obj = new DateTime($today);
    $days_until_due = $today_obj->diff($due_date_obj)->days;
    
    // Determine alert type and message
    $alert_type = '';
    $alert_message = '';
    
    if ($days_until_due == 0) {
        // Due today
        $alert_type = 'emi_due_today';
        $alert_message = "Your EMI of ₹" . number_format($monthly_emi, 2) . 
                        " for " . $item_name . " is due today (" . 
                        date('d M Y', strtotime($next_due_date)) . ").";
    } elseif ($days_until_due == 7) {
        // Due in 7 days
        $alert_type = 'emi_due_soon';
        $alert_message = "Your EMI of ₹" . number_format($monthly_emi, 2) . 
                        " for " . $item_name . " is due on " . 
                        date('d M Y', strtotime($next_due_date)) . " (in 7 days).";
    } elseif ($days_until_due > 0 && $days_until_due <= 7) {
        // Due within 7 days (but not exactly 7 days or today)
        $alert_type = 'emi_due_soon';
        $alert_message = "Your EMI of ₹" . number_format($monthly_emi, 2) . 
                        " for " . $item_name . " is due on " . 
                        date('d M Y', strtotime($next_due_date)) . " (in $days_until_due days).";
    }
    
    // Only create alert if we have a valid type
    if ($alert_type !== '') {
        // Check if alert already exists for this EMI and date
        $stmt_check = $conn->prepare(
            "SELECT id FROM alerts 
             WHERE user_id = ? 
             AND type = ? 
             AND message LIKE ? 
             AND DATE(created_at) = ?"
        );
        
        $message_pattern = "%" . $item_name . "%";
        $stmt_check->bind_param("isss", $user_id, $alert_type, $message_pattern, $today);
        $stmt_check->execute();
        $result_check = $stmt_check->get_result();
        $alert_exists = $result_check->num_rows > 0;
        $stmt_check->close();
        
        if (!$alert_exists) {
            // Create alert
            // Note: Using 'EMI' as category and current month_year format
            $category = 'EMI';
            $month_year = date('Y-m');
            
            $stmt_alert = $conn->prepare(
                "INSERT INTO alerts (user_id, category, month_year, type, message) 
                 VALUES (?, ?, ?, ?, ?)"
            );
            
            if ($stmt_alert !== false) {
                $stmt_alert->bind_param("issss", $user_id, $category, $month_year, 
                                       $alert_type, $alert_message);
                
                if ($stmt_alert->execute()) {
                    $alerts_created++;
                    echo "✓ Created alert: " . $alert_message . "\n";
                } else {
                    echo "✗ Failed to create alert: " . $stmt_alert->error . "\n";
                }
                $stmt_alert->close();
            }
        } else {
            echo "- Alert already exists for " . $item_name . " (due " . date('d M Y', strtotime($next_due_date)) . ")\n";
        }
    }
}

echo "\n=== Summary ===\n";
echo "Alerts Created: $alerts_created\n";
echo "\nAlert generation completed!\n";

$conn->close();
?>

