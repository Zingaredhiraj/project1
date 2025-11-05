<?php
session_start();
include '../includes/config.php';
include '../includes/functions.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: ../auth/login.php");
    exit();
}

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $employee_id = $_SESSION['user_id'];
    $leave_type = sanitize_input($_POST['leave_type']);
    $start_date = sanitize_input($_POST['start_date']);
    $end_date = sanitize_input($_POST['end_date']);
    $reason = sanitize_input($_POST['reason']);
    
    // Calculate leave days
    $start = new DateTime($start_date);
    $end = new DateTime($end_date);
    $interval = $start->diff($end);
    $leave_days = $interval->days + 1; // Including both start and end dates
    
    // Check available leaves
    $stmt = $conn->prepare("SELECT remaining_leaves FROM employees WHERE id = ?");
    $stmt->bind_param("i", $employee_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $employee = $result->fetch_assoc();
    
    if ($employee['remaining_leaves'] >= $leave_days) {
        $stmt = $conn->prepare("INSERT INTO leave_requests (employee_id, leave_type, start_date, end_date, reason) VALUES (?, ?, ?, ?, ?)");
        $stmt->bind_param("issss", $employee_id, $leave_type, $start_date, $end_date, $reason);
        
        if ($stmt->execute()) {
            $success = "Leave application submitted successfully!";
            
            // Generate PDF
            require_once('../includes/tcpdf/tcpdf.php');
            
            // Create new PDF document
            $pdf = new TCPDF(PDF_PAGE_ORIENTATION, PDF_UNIT, PDF_PAGE_FORMAT, true, 'UTF-8', false);
            
            // Set document information
            $pdf->SetCreator('Leave Management System');
            $pdf->SetAuthor('Your Company');
            $pdf->SetTitle('Leave Application');
            $pdf->SetSubject('Leave Request');
            
            // Add a page
            $pdf->AddPage();
            
            // Set content
            $html = "<h1>Leave Application</h1>
                    <p><strong>Employee ID:</strong> $employee_id</p>
                    <p><strong>Leave Type:</strong> " . ucfirst($leave_type) . "</p>
                    <p><strong>Start Date:</strong> $start_date</p>
                    <p><strong>End Date:</strong> $end_date</p>
                    <p><strong>Reason:</strong> $reason</p>
                    <p><strong>Status:</strong> Pending</p>
                    <p><strong>Applied On:</strong> " . date('Y-m-d H:i:s') . "</p>";
            
            $pdf->writeHTML($html, true, false, true, false, '');
            
            // Save PDF to server
            $pdf_path = '../assets/leave_requests/leave_' . $employee_id . '_' . time() . '.pdf';
            $pdf->Output($pdf_path, 'F');
            
            // Update database with PDF path
            $leave_id = $stmt->insert_id;
            $update_stmt = $conn->prepare("UPDATE leave_requests SET pdf_path = ? WHERE id = ?");
            $update_stmt->bind_param("si", $pdf_path, $leave_id);
            $update_stmt->execute();
        } else {
            $error = "Error submitting leave application. Please try again.";
        }
    } else {
        $error = "You don't have enough remaining leaves for this request.";
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Apply for Leave - Leave Management System</title>
    <link rel="stylesheet" href="../assets/css/employee.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/animate.css/4.1.1/animate.min.css">
</head>
<body>
    <?php include '../includes/header.php'; ?>
    
    <div class="container">
        <div class="sidebar">
            <ul>
                <li><a href="dashboard.php">Dashboard</a></li>
                <li class="active"><a href="apply_leave.php">Apply for Leave</a></li>
                <li><a href="leave_status.php">Leave Status</a></li>
                <li><a href="profile.php">My Profile</a></li>
                <li><a href="../auth/logout.php">Logout</a></li>
            </ul>
        </div>
        
        <div class="main-content">
            <h2 class="animate__animated animate__fadeIn">Apply for Leave</h2>
            
            <?php if (isset($success)): ?>
                <div class="alert alert-success animate__animated animate__fadeIn"><?php echo $success; ?></div>
            <?php endif; ?>
            
            <?php if (isset($error)): ?>
                <div class="alert alert-danger animate__animated animate__fadeIn"><?php echo $error; ?></div>
            <?php endif; ?>
            
            <div class="leave-form animate__animated animate__fadeInUp">
                <form action="" method="POST">
                    <div class="form-row">
                        <div class="form-group">
                            <label for="leave_type">Leave Type</label>
                            <select id="leave_type" name="leave_type" required>
                                <option value="">Select Leave Type</option>
                                <option value="sick">Sick Leave</option>
                                <option value="vacation">Vacation Leave</option>
                                <option value="personal">Personal Leave</option>
                                <option value="other">Other</option>
                            </select>
                        </div>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label for="start_date">Start Date</label>
                            <input type="date" id="start_date" name="start_date" required>
                        </div>
                        
                        <div class="form-group">
                            <label for="end_date">End Date</label>
                            <input type="date" id="end_date" name="end_date" required>
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label for="reason">Reason</label>
                        <textarea id="reason" name="reason" rows="4" required></textarea>
                    </div>
                    
                    <button type="submit" class="btn btn-primary">Submit Application</button>
                </form>
            </div>
        </div>
    </div>
    
    <?php include '../includes/footer.php'; ?>
</body>
</html>