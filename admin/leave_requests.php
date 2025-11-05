<?php
session_start();
require_once '../includes/config.php';
require_once '../includes/functions.php';

if (!isset($_SESSION['admin_id'])) {
    header("Location: ../auth/login.php");
    exit();
}

// Get filter parameters
$status = isset($_GET['status']) ? sanitize_input($_GET['status']) : 'all';
$type = isset($_GET['type']) ? sanitize_input($_GET['type']) : 'all';
$employee = isset($_GET['employee']) ? intval($_GET['employee']) : 0;

// Base query
$query = "SELECT lr.*, e.first_name, e.last_name, e.email 
          FROM leave_requests lr 
          JOIN employees e ON lr.employee_id = e.id";

// Add conditions based on filters
$conditions = [];
$params = [];
$types = "";

if ($status != 'all') {
    $conditions[] = "lr.status = ?";
    $params[] = $status;
    $types .= "s";
}

if ($type != 'all') {
    $conditions[] = "lr.leave_type = ?";
    $params[] = $type;
    $types .= "s";
}

if ($employee > 0) {
    $conditions[] = "lr.employee_id = ?";
    $params[] = $employee;
    $types .= "i";
}

if (!empty($conditions)) {
    $query .= " WHERE " . implode(" AND ", $conditions);
}

$query .= " ORDER BY lr.applied_at DESC";

// Prepare and execute query
$stmt = $conn->prepare($query);

if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}

$stmt->execute();
$result = $stmt->get_result();
$leave_requests = $result->fetch_all(MYSQLI_ASSOC);

// Get all employees for filter dropdown
$employees = $conn->query("SELECT id, first_name, last_name FROM employees ORDER BY first_name")->fetch_all(MYSQLI_ASSOC);

// Handle leave approval/rejection
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['action'])) {
    $leave_id = intval($_POST['leave_id']);
    $action = sanitize_input($_POST['action']);
    $comments = sanitize_input($_POST['comments']);
    
    if (in_array($action, ['approve', 'reject'])) {
        $status = $action == 'approve' ? 'approved' : 'rejected';
        
        // Update leave request status
        $stmt = $conn->prepare("UPDATE leave_requests SET status = ?, admin_comments = ? WHERE id = ?");
        $stmt->bind_param("ssi", $status, $comments, $leave_id);
        
        if ($stmt->execute()) {
            // If approved, deduct leaves from employee's balance
            if ($action == 'approve') {
                // Get leave details
                $stmt = $conn->prepare("SELECT employee_id, start_date, end_date FROM leave_requests WHERE id = ?");
                $stmt->bind_param("i", $leave_id);
                $stmt->execute();
                $result = $stmt->get_result();
                $leave = $result->fetch_assoc();
                
                // Calculate leave days
                $start = new DateTime($leave['start_date']);
                $end = new DateTime($leave['end_date']);
                $interval = $start->diff($end);
                $leave_days = $interval->days + 1;
                
                // Update employee's remaining leaves
                $stmt = $conn->prepare("UPDATE employees SET remaining_leaves = remaining_leaves - ? WHERE id = ?");
                $stmt->bind_param("ii", $leave_days, $leave['employee_id']);
                $stmt->execute();
            }
            
            // Generate PDF response
            require_once('../includes/tcpdf/tcpdf.php');
            
            // Get leave request details
            $stmt = $conn->prepare("SELECT lr.*, e.first_name, e.last_name, e.email 
                                   FROM leave_requests lr 
                                   JOIN employees e ON lr.employee_id = e.id 
                                   WHERE lr.id = ?");
            $stmt->bind_param("i", $leave_id);
            $stmt->execute();
            $result = $stmt->get_result();
            $leave = $result->fetch_assoc();
            
            // Create new PDF document
            $pdf = new TCPDF(PDF_PAGE_ORIENTATION, PDF_UNIT, PDF_PAGE_FORMAT, true, 'UTF-8', false);
            
            // Set document information
            $pdf->SetCreator('Leave Management System');
            $pdf->SetAuthor('Your Company');
            $pdf->SetTitle('Leave Application Response');
            $pdf->SetSubject('Leave Request ' . ucfirst($status));
            
            // Add a page
            $pdf->AddPage();
            
            // Set content
            $html = "<h1>Leave Application Response</h1>
                    <p><strong>Employee:</strong> {$leave['first_name']} {$leave['last_name']}</p>
                    <p><strong>Employee ID:</strong> {$leave['employee_id']}</p>
                    <p><strong>Leave Type:</strong> " . ucfirst($leave['leave_type']) . "</p>
                    <p><strong>Start Date:</strong> {$leave['start_date']}</p>
                    <p><strong>End Date:</strong> {$leave['end_date']}</p>
                    <p><strong>Reason:</strong> {$leave['reason']}</p>
                    <p><strong>Status:</strong> " . ucfirst($status) . "</p>
                    <p><strong>Admin Comments:</strong> $comments</p>
                    <p><strong>Response Date:</strong> " . date('Y-m-d H:i:s') . "</p>";
            
            $pdf->writeHTML($html, true, false, true, false, '');
            
            // Save PDF to server
            $pdf_path = '../assets/leave_responses/response_' . $leave_id . '.pdf';
            $pdf->Output($pdf_path, 'F');
            
            // Update database with response PDF path
            $update_stmt = $conn->prepare("UPDATE leave_requests SET response_pdf_path = ? WHERE id = ?");
            $update_stmt->bind_param("si", $pdf_path, $leave_id);
            $update_stmt->execute();
            
            // Send email notification
            send_leave_response_email($leave['email'], $leave['first_name'], $status, $comments, $pdf_path);
            
            $success = "Leave request has been " . $status . " and response sent to employee.";
            header("Location: leave_requests.php?success=" . urlencode($success));
            exit();
        } else {
            $error = "Error processing leave request. Please try again.";
        }
    }
}

// Function to send email notification
function send_leave_response_email($to, $name, $status, $comments, $pdf_path) {
    $subject = "Your Leave Request Has Been " . ucfirst($status);
    $message = "Dear $name,\n\n";
    $message .= "Your leave request has been $status.\n";
    $message .= "Admin Comments: $comments\n\n";
    $message .= "Please find attached the official response.\n\n";
    $message .= "Best regards,\nLeave Management System";
    
    // For actual implementation, use PHPMailer or similar library
    // This is a simplified example
    $headers = "From: leave@yourcompany.com";
    
    // In a real application, you would use proper email sending with attachments
    // mail($to, $subject, $message, $headers);
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Leave Requests - Admin Dashboard</title>
    <link rel="stylesheet" href="../assets/css/admin.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/animate.css/4.1.1/animate.min.css">
</head>
<body>
    <?php include '../includes/header.php'; ?>
    
    <div class="container">
        <?php include 'sidebar.php'; ?>
        
        <div class="main-content">
            <h2 class="animate__animated animate__fadeIn">Manage Leave Requests</h2>
            
            <?php if (isset($_GET['success'])): ?>
                <div class="alert alert-success animate__animated animate__fadeIn"><?php echo htmlspecialchars($_GET['success']); ?></div>
            <?php endif; ?>
            
            <?php if (isset($error)): ?>
                <div class="alert alert-danger animate__animated animate__fadeIn"><?php echo $error; ?></div>
            <?php endif; ?>
            
            <div class="filters animate__animated animate__fadeIn">
                <form method="GET" action="">
                    <div class="filter-row">
                        <div class="filter-group">
                            <label for="status">Status:</label>
                            <select id="status" name="status">
                                <option value="all" <?php echo $status == 'all' ? 'selected' : ''; ?>>All Statuses</option>
                                <option value="pending" <?php echo $status == 'pending' ? 'selected' : ''; ?>>Pending</option>
                                <option value="approved" <?php echo $status == 'approved' ? 'selected' : ''; ?>>Approved</option>
                                <option value="rejected" <?php echo $status == 'rejected' ? 'selected' : ''; ?>>Rejected</option>
                            </select>
                        </div>
                        
                        <div class="filter-group">
                            <label for="type">Leave Type:</label>
                            <select id="type" name="type">
                                <option value="all" <?php echo $type == 'all' ? 'selected' : ''; ?>>All Types</option>
                                <option value="sick" <?php echo $type == 'sick' ? 'selected' : ''; ?>>Sick Leave</option>
                                <option value="vacation" <?php echo $type == 'vacation' ? 'selected' : ''; ?>>Vacation Leave</option>
                                <option value="personal" <?php echo $type == 'personal' ? 'selected' : ''; ?>>Personal Leave</option>
                                <option value="other" <?php echo $type == 'other' ? 'selected' : ''; ?>>Other</option>
                            </select>
                        </div>
                        
                        <div class="filter-group">
                            <label for="employee">Employee:</label>
                            <select id="employee" name="employee">
                                <option value="0" <?php echo $employee == 0 ? 'selected' : ''; ?>>All Employees</option>
                                <?php foreach ($employees as $emp): ?>
                                    <option value="<?php echo $emp['id']; ?>" <?php echo $employee == $emp['id'] ? 'selected' : ''; ?>>
                                        <?php echo $emp['first_name'] . ' ' . $emp['last_name']; ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        
                        <div class="filter-group">
                            <button type="submit" class="btn btn-primary">Apply Filters</button>
                            <a href="leave_requests.php" class="btn btn-secondary">Reset</a>
                        </div>
                    </div>
                </form>
            </div>
            
            <div class="leave-requests-table animate__animated animate__fadeInUp">
                <?php if (count($leave_requests) > 0): ?>
                    <table>
                        <thead>
                            <tr>
                                <th>Employee</th>
                                <th>Leave Type</th>
                                <th>Dates</th>
                                <th>Days</th>
                                <th>Reason</th>
                                <th>Status</th>
                                <th>Applied On</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($leave_requests as $request): 
                                $start = new DateTime($request['start_date']);
                                $end = new DateTime($request['end_date']);
                                $interval = $start->diff($end);
                                $days = $interval->days + 1;
                            ?>
                                <tr>
                                    <td><?php echo $request['first_name'] . ' ' . $request['last_name']; ?></td>
                                    <td><?php echo ucfirst($request['leave_type']); ?></td>
                                    <td><?php echo date('M d', strtotime($request['start_date'])) . ' - ' . date('M d, Y', strtotime($request['end_date'])); ?></td>
                                    <td><?php echo $days; ?></td>
                                    <td><?php echo substr($request['reason'], 0, 30) . (strlen($request['reason']) > 30 ? '...' : ''); ?></td>
                                    <td>
                                        <span class="status-badge <?php echo $request['status']; ?>">
                                            <?php echo ucfirst($request['status']); ?>
                                        </span>
                                    </td>
                                    <td><?php echo date('M d, Y', strtotime($request['applied_at'])); ?></td>
                                    <td>
                                        <button class="btn btn-sm btn-view" onclick="viewLeaveDetails(<?php echo $request['id']; ?>)">
                                            <i class="fas fa-eye"></i> View
                                        </button>
                                        <?php if ($request['status'] == 'pending'): ?>
                                            <button class="btn btn-sm btn-approve" onclick="showActionForm(<?php echo $request['id']; ?>, 'approve')">
                                                <i class="fas fa-check"></i> Approve
                                            </button>
                                            <button class="btn btn-sm btn-reject" onclick="showActionForm(<?php echo $request['id']; ?>, 'reject')">
                                                <i class="fas fa-times"></i> Reject
                                            </button>
                                        <?php endif; ?>
                                        <?php if (!empty($request['response_pdf_path'])): ?>
                                            <a href="<?php echo $request['response_pdf_path']; ?>" class="btn btn-sm btn-download" download>
                                                <i class="fas fa-download"></i> PDF
                                            </a>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php else: ?>
                    <div class="no-records">
                        <p>No leave requests found matching your criteria.</p>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
    
    <!-- Leave Details Modal -->
    <div id="leaveDetailsModal" class="modal">
        <div class="modal-content animate__animated animate__fadeIn">
            <span class="close">&times;</span>
            <div id="leaveDetailsContent"></div>
        </div>
    </div>
    
    <!-- Action Form Modal -->
    <div id="actionFormModal" class="modal">
        <div class="modal-content animate__animated animate__fadeIn">
            <span class="close">&times;</span>
            <h3 id="actionModalTitle">Approve Leave Request</h3>
            <form id="actionForm" method="POST">
                <input type="hidden" name="leave_id" id="actionLeaveId">
                <input type="hidden" name="action" id="actionType">
                
                <div class="form-group">
                    <label for="comments">Comments</label>
                    <textarea id="comments" name="comments" rows="4" required></textarea>
                </div>
                
                <button type="submit" class="btn btn-primary">Submit</button>
                <button type="button" class="btn btn-secondary" onclick="document.getElementById('actionFormModal').style.display='none'">Cancel</button>
            </form>
        </div>
    </div>
    
    <?php include '../includes/footer.php'; ?>
    
    <script>
        // View leave details
        function viewLeaveDetails(leaveId) {
            fetch(`get_leave_details.php?id=${leaveId}`)
                .then(response => response.text())
                .then(data => {
                    document.getElementById('leaveDetailsContent').innerHTML = data;
                    document.getElementById('leaveDetailsModal').style.display = 'block';
                });
        }
        
        // Show action form
        function showActionForm(leaveId, actionType) {
            document.getElementById('actionLeaveId').value = leaveId;
            document.getElementById('actionType').value = actionType;
            document.getElementById('actionModalTitle').textContent = 
                actionType === 'approve' ? 'Approve Leave Request' : 'Reject Leave Request';
            document.getElementById('actionFormModal').style.display = 'block';
        }
        
        // Close modals
        document.querySelectorAll('.close').forEach(closeBtn => {
            closeBtn.addEventListener('click', function() {
                this.closest('.modal').style.display = 'none';
            });
        });
        
        // Close modal when clicking outside
        window.addEventListener('click', function(event) {
            if (event.target.className === 'modal') {
                event.target.style.display = 'none';
            }
        });
    </script>
</body>
</html>