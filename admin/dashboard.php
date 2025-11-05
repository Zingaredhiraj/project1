<?php
session_start();
require_once '../includes/config.php';
require_once '../includes/functions.php';

if (!isset($_SESSION['admin_id'])) {
    header("Location: ../auth/login.php");
    exit();
}

// Get statistics
$stmt = $conn->prepare("SELECT COUNT(*) as total FROM employees");
$stmt->execute();
$total_employees = $stmt->get_result()->fetch_assoc()['total'];

$stmt = $conn->prepare("SELECT COUNT(*) as total FROM leave_requests WHERE status = 'pending'");
$stmt->execute();
$pending_leaves = $stmt->get_result()->fetch_assoc()['total'];

$stmt = $conn->prepare("SELECT COUNT(*) as total FROM leave_requests WHERE status = 'approved' AND MONTH(applied_at) = MONTH(CURRENT_DATE())");
$stmt->execute();
$approved_this_month = $stmt->get_result()->fetch_assoc()['total'];

// Get recent leave requests
$stmt = $conn->prepare("SELECT lr.*, e.first_name, e.last_name 
                       FROM leave_requests lr 
                       JOIN employees e ON lr.employee_id = e.id 
                       ORDER BY lr.applied_at DESC 
                       LIMIT 5");
$stmt->execute();
$recent_leaves = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard - Leave Management System</title>
    <link rel="stylesheet" href="../assets/css/admin.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/animate.css/4.1.1/animate.min.css">
</head>
<body>
    <?php include '../includes/header.php'; ?>
    
    <div class="container">
        <?php include 'sidebar.php'; ?>
        
        <div class="main-content">
            <h2 class="animate__animated animate__fadeIn">Dashboard Overview</h2>
            
            <div class="stats-container animate__animated animate__fadeInUp">
                <div class="stat-card">
                    <div class="stat-icon" style="background-color: #3498db;">
                        <i class="fas fa-users"></i>
                    </div>
                    <div class="stat-info">
                        <h3><?php echo $total_employees; ?></h3>
                        <p>Total Employees</p>
                    </div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-icon" style="background-color: #f39c12;">
                        <i class="fas fa-clock"></i>
                    </div>
                    <div class="stat-info">
                        <h3><?php echo $pending_leaves; ?></h3>
                        <p>Pending Leaves</p>
                    </div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-icon" style="background-color: #2ecc71;">
                        <i class="fas fa-check-circle"></i>
                    </div>
                    <div class="stat-info">
                        <h3><?php echo $approved_this_month; ?></h3>
                        <p>Approved This Month</p>
                    </div>
                </div>
            </div>
            
            <div class="recent-leaves animate__animated animate__fadeInUp delay-1s">
                <h3>Recent Leave Requests</h3>
                <?php if (count($recent_leaves) > 0): ?>
                    <table>
                        <thead>
                            <tr>
                                <th>Employee</th>
                                <th>Leave Type</th>
                                <th>Dates</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($recent_leaves as $leave): ?>
                                <tr>
                                    <td><?php echo $leave['first_name'] . ' ' . $leave['last_name']; ?></td>
                                    <td><?php echo ucfirst($leave['leave_type']); ?></td>
                                    <td><?php echo $leave['start_date'] . ' to ' . $leave['end_date']; ?></td>
                                    <td>
                                        <span class="status-badge <?php echo $leave['status']; ?>">
                                            <?php echo ucfirst($leave['status']); ?>
                                        </span>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                    <div class="view-all">
                        <a href="leave_requests.php" class="btn btn-primary">View All Leaves</a>
                    </div>
                <?php else: ?>
                    <p>No recent leave requests found.</p>
                <?php endif; ?>
            </div>
        </div>
    </div>
    
    <?php include '../includes/footer.php'; ?>
</body>
</html>