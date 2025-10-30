<?php
// Enable error reporting for debugging
ini_set('display_errors', 1);
error_reporting(E_ALL);

$pageTitle = 'Manage Fees';
require_once '../includes/config.php';
require_once '../includes/db.php';
require_once '../includes/functions.php';

// Check if user is logged in and is admin
if (!isLoggedIn() || getUserRole() !== 'admin') {
    setFlashMessage('danger', 'You do not have permission to access this page.');
    redirect(SITE_URL . '/login.php');
}

// Get database instance
$db = Database::getInstance();

// Handle update payment status
if (isset($_GET['action']) && $_GET['action'] === 'update' && isset($_GET['id'])) {
    $feeId = (int)$_GET['id'];
    $newStatus = $_GET['status'] === 'paid' ? 'paid' : 'pending';
    
    try {
        // Get fee details first for notification
        $stmt = $db->prepare("
            SELECT f.*, s.user_id, s.name, c.semester
            FROM fees f
            JOIN students s ON f.student_id = s.id
            JOIN student_classes sc ON s.id = sc.student_id
            JOIN classes c ON sc.class_id = c.id
            WHERE f.id = ?
        ");
        $stmt->bind_param("i", $feeId);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows > 0) {
            $fee = $result->fetch_assoc();
            
            // Update fee status
            $stmt = $db->prepare("UPDATE fees SET payment_status = ?, updated_at = NOW() WHERE id = ?");
            $stmt->bind_param("si", $newStatus, $feeId);
            $stmt->execute();
            
            // Add notification for student
            $message = "Your fee payment status has been updated to " . ucfirst($newStatus) . ".";
            addNotification($fee['user_id'], 'fee_update', $message);
            
            // Log activity
            logActivity($_SESSION['user_id'], 'update_fee_status', "Updated fee #$feeId status to $newStatus for student: {$fee['name']}");
            
            setFlashMessage('success', 'Fee status updated successfully.');
        } else {
            setFlashMessage('danger', 'Fee record not found.');
        }
    } catch (Exception $e) {
        setFlashMessage('danger', 'Failed to update fee status: ' . $e->getMessage());
    }
    
    redirect(SITE_URL . '/admin/manage-fees.php');
}

// Handle add payment
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'add_payment') {
    $csrfToken = $_POST['csrf_token'] ?? '';
    
    // Validate CSRF token
    if (!verifyCSRFToken($csrfToken)) {
        setFlashMessage('danger', 'Invalid form submission. Please try again.');
        redirect(SITE_URL . '/admin/manage-fees.php');
    }
    
    // Sanitize inputs
    $studentId = (int)(sanitize($_POST['student_id'] ?? ''));
    $totalFees = (float)(sanitize($_POST['total_fees'] ?? ''));
    $feesPaid = (float)(sanitize($_POST['fees_paid'] ?? ''));
    
    // Validate inputs
    $errors = [];
    
    if (empty($studentId)) {
        $errors[] = 'Student is required.';
    }
    
    if (empty($totalFees) || !is_numeric($totalFees) || $totalFees <= 0) {
        $errors[] = 'Valid total fees is required.';
    }
    
    if (!isset($_POST['fees_paid']) || !is_numeric($feesPaid) || $feesPaid < 0) {
        $errors[] = 'Valid paid fees is required.';
    }
    
    if ($feesPaid > $totalFees) {
        $errors[] = 'Paid fees cannot be more than total fees.';
    }
    
    // Process if no errors
    if (empty($errors)) {
        try {
            // Calculate due amount
            $dueAmount = $totalFees - $feesPaid;
            $paymentStatus = $dueAmount <= 0 ? 'paid' : 'pending';
            
            // Check if fee record already exists for this student
            $stmt = $db->prepare("SELECT id FROM fees WHERE student_id = ?");
            $stmt->bind_param("i", $studentId);
            $stmt->execute();
            $result = $stmt->get_result();
            
            if ($result->num_rows > 0) {
                // Update existing record
                $feeId = $result->fetch_assoc()['id'];
                $stmt = $db->prepare("
                    UPDATE fees 
                    SET amount = ?, paid_amount = ?, payment_status = ?, updated_at = NOW() 
                    WHERE id = ?
                ");
                $stmt->bind_param("ddsi", $totalFees, $feesPaid, $paymentStatus, $feeId);
                $stmt->execute();
                
                // Log activity
                logActivity($_SESSION['user_id'], 'update_fee', "Updated fee #$feeId for student #$studentId");
                
                setFlashMessage('success', "Fee record updated successfully.");
            } else {
                // Insert new record
                $stmt = $db->prepare("
                    INSERT INTO fees (student_id, amount, paid_amount, payment_status, fee_type, due_date)
                    VALUES (?, ?, ?, ?, 'tuition', CURDATE())
                ");
                $stmt->bind_param("idds", $studentId, $totalFees, $feesPaid, $paymentStatus);
                $stmt->execute();
                
                $feeId = $db->getLastInsertId();
                
                // Get student user_id for notification
                $stmt = $db->prepare("SELECT user_id FROM students WHERE id = ?");
                $stmt->bind_param("i", $studentId);
                $stmt->execute();
                $result = $stmt->get_result();
                
                if ($result->num_rows > 0) {
                    $student = $result->fetch_assoc();
                    
                    // Add notification for student
                    $message = "Your fee has been updated. Total: ₹$totalFees, Paid: ₹$feesPaid, Due: ₹$dueAmount";
                    addNotification($student['user_id'], 'fee_update', $message);
                    
                    // Log activity
                    logActivity($_SESSION['user_id'], 'add_fee', "Added fee record #$feeId for student #$studentId");
                }
                
                setFlashMessage('success', "Fee record added successfully.");
            }
            
            redirect(SITE_URL . '/admin/manage-fees.php');
        } catch (Exception $e) {
            setFlashMessage('danger', 'Failed to process fee: ' . $e->getMessage());
        }
    } else {
        $errorMessage = implode('<br>', $errors);
        setFlashMessage('danger', $errorMessage);
    }
}

// Filtering and pagination
$search = '';
$department = '';
$status = '';
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$limit = 10;
$offset = ($page - 1) * $limit;

// Handle search and filters
if (isset($_GET['search'])) {
    $search = sanitize($_GET['search']);
}

if (isset($_GET['department']) && array_key_exists($_GET['department'], DEPARTMENTS)) {
    $department = sanitize($_GET['department']);
}

if (isset($_GET['status']) && in_array($_GET['status'], ['paid', 'pending'])) {
    $status = sanitize($_GET['status']);
}

// Base query
$query = "
    SELECT f.*, s.user_id, s.name, c.department_id, c.semester, d.code as department_code, d.name as department_name,
           f.amount as total_fees,
           f.paid_amount as fees_paid,
           (f.amount - f.paid_amount) as due_amount
    FROM fees f
    JOIN students s ON f.student_id = s.id
    JOIN student_classes sc ON s.id = sc.student_id
    JOIN classes c ON sc.class_id = c.id
    JOIN departments d ON c.department_id = d.id
    WHERE 1=1
";

$countQuery = "
    SELECT COUNT(*) as count
    FROM fees f
    JOIN students s ON f.student_id = s.id
    JOIN student_classes sc ON s.id = sc.student_id
    JOIN classes c ON sc.class_id = c.id
    JOIN departments d ON c.department_id = d.id
    WHERE 1=1
";

$queryParams = [];
$types = '';

// Add filters to query
if (!empty($search)) {
    $search = '%' . $search . '%';
    $query .= " AND (s.name LIKE ? OR s.user_id LIKE ? OR s.roll_number LIKE ?)";
    $countQuery .= " AND (s.name LIKE ? OR s.user_id LIKE ? OR s.roll_number LIKE ?)";
    $queryParams[] = $search;
    $queryParams[] = $search;
    $queryParams[] = $search;
    $types .= 'sss';
}

if (!empty($department)) {
    $query .= " AND d.code = ?";
    $countQuery .= " AND d.code = ?";
    $queryParams[] = $department;
    $types .= 's';
}

if (!empty($status)) {
    $query .= " AND f.payment_status = ?";
    $countQuery .= " AND f.payment_status = ?";
    $queryParams[] = $status;
    $types .= 's';
}

// Get total count for pagination
$stmt = $db->prepare($countQuery);
if (!empty($queryParams)) {
    $stmt->bind_param($types, ...$queryParams);
}
$stmt->execute();
$result = $stmt->get_result();
$row = $result->fetch_assoc();
$totalRecords = $row['count'];
$totalPages = ceil($totalRecords / $limit);

// Debug information
error_log("Fees Filter Debug - Search: '$search', Department: '$department', Status: '$status'");
error_log("Fees Filter Debug - Total Records: $totalRecords, Total Pages: $totalPages, Page: $page, Limit: $limit, Offset: $offset");

// Final query with pagination
$query .= " ORDER BY f.updated_at DESC LIMIT ?, ?";
$types .= 'ii';
$queryParams[] = $offset;
$queryParams[] = $limit;

$stmt = $db->prepare($query);
if (!empty($queryParams)) {
    $stmt->bind_param($types, ...$queryParams);
}
$stmt->execute();
$result = $stmt->get_result();
$fees = [];

while ($row = $result->fetch_assoc()) {
    $fees[] = $row;
}

error_log("Fees Filter Debug - Found " . count($fees) . " fee records");

// Get students for add payment form
$studentsQuery = "
    SELECT s.id, s.user_id, s.name, c.department_id, c.semester 
    FROM students s
    JOIN student_classes sc ON s.id = sc.student_id
    JOIN classes c ON sc.class_id = c.id
    ORDER BY s.name
";
$studentsResult = $db->query($studentsQuery);
$students = [];

while ($row = $studentsResult->fetch_assoc()) {
    $students[] = $row;
}

// We don't need chart data anymore

// Calculate total statistics
$statsQuery = "
    SELECT 
        SUM(amount) as total_fees, 
        SUM(paid_amount) as paid_fees, 
        SUM(amount - paid_amount) as pending_fees,
        SUM(CASE WHEN payment_status = 'paid' THEN 1 ELSE 0 END) as paid_count,
        SUM(CASE WHEN payment_status IN ('pending', 'partial') THEN 1 ELSE 0 END) as pending_count
    FROM fees
";
$statsResult = $db->query($statsQuery);
$totalStats = [];
if ($statsResult && $statsResult->num_rows > 0) {
    $totalStats = $statsResult->fetch_assoc();
}

// Add fees-specific CSS
$additionalCSS = '<link rel="stylesheet" href="' . SITE_URL . '/assets/css/manage-fees.css">';

// Include header
$relativePath = '../';
include_once '../includes/header.php';
?>

<div class="fees-dashboard">
    <div class="fees-header">
        <h1>Manage Fees</h1>
        <button type="button" class="add-fee-btn" data-toggle="modal" data-target="#addFeeModal">
            <i class="fas fa-plus"></i> Add/Update Fee
        </button>
    </div>
    
    <!-- Display flash messages -->
    <?php 
    $flashMessage = getFlashMessage();
    if ($flashMessage): 
    ?>
        <div class="alert alert-<?php echo $flashMessage['type']; ?> alert-dismissible fade show mt-3" role="alert">
            <?php echo $flashMessage['message']; ?>
            <button type="button" class="close" data-dismiss="alert" aria-label="Close">
                <span aria-hidden="true">&times;</span>
            </button>
        </div>
    <?php endif; ?>
    
    <!-- Fee Statistics and Visualization -->
    <div class="dashboard-card mt-3">
        <h3><i class="fas fa-chart-pie"></i> Fee Payment Statistics</h3>
        
        <div class="row">
            <div class="fees-stats-container">
                <div class="fees-stat-card total-fees">
                    <div class="stat-icon">
                        <i class="fas fa-rupee-sign"></i>
                    </div>
                    <div class="stat-content">
                        <h3>Total Fees</h3>
                        <p class="stat-value">₹<?php echo number_format($totalStats['total_fees'] ?? 0, 2); ?></p>
                    </div>
                </div>
                <div class="fees-stat-card paid-fees">
                    <div class="stat-icon">
                        <i class="fas fa-check-circle"></i>
                    </div>
                    <div class="stat-content">
                        <h3>Paid Fees</h3>
                        <p class="stat-value">₹<?php echo number_format($totalStats['paid_fees'] ?? 0, 2); ?></p>
                    </div>
                </div>
                <div class="fees-stat-card pending-fees">
                    <div class="stat-icon">
                        <i class="fas fa-clock"></i>
                    </div>
                    <div class="stat-content">
                        <h3>Pending Fees</h3>
                        <p class="stat-value">₹<?php echo number_format($totalStats['pending_fees'] ?? 0, 2); ?></p>
                    </div>
                </div>
                <div class="fees-stat-card payment-rate">
                    <div class="stat-icon">
                        <i class="fas fa-chart-pie"></i>
                    </div>
                    <div class="stat-content">
                        <h3>Payment Rate</h3>
                        <p class="stat-value"><?php echo ($totalStats['total_fees'] > 0) ? round(($totalStats['paid_fees'] / $totalStats['total_fees']) * 100, 2) : 0; ?>%</p>
                    </div>
                </div>
            </div>
            
            <!-- No charts needed -->
            
        </div>
    </div>
        
    <!-- Individual Student Payment Cards -->
    <div class="dashboard-card">
        <h4><i class="fas fa-id-card"></i> Individual Student Payment Cards</h4>
        <div class="row">
            <?php if (!empty($fees)): ?>
                <?php foreach ($fees as $fee): ?>
                    <div class="col-md-6 col-lg-4 mb-3">
                        <div class="card h-100">
                            <div class="card-header bg-<?php echo $fee['payment_status'] === 'paid' ? 'success' : 'warning'; ?> text-white">
                                <strong><?php echo $fee['name']; ?></strong>
                                <span class="badge badge-light float-right"><?php echo $fee['user_id']; ?></span>
                            </div>
                            <div class="card-body">
                                <h5 class="text-center mb-3"><?php echo getDepartmentName($fee['department_id']); ?> (Semester <?php echo $fee['semester']; ?>)</h5>
                                
                                <div class="fee-summary">
                                    <div class="row mb-2">
                                        <div class="col-6 text-right font-weight-bold">Total Fees:</div>
                                        <div class="col-6">₹<?php echo number_format($fee['total_fees'], 2); ?></div>
                                    </div>
                                    <div class="row mb-2">
                                        <div class="col-6 text-right font-weight-bold">Paid Amount:</div>
                                        <div class="col-6 text-success">₹<?php echo number_format($fee['fees_paid'], 2); ?></div>
                                    </div>
                                    <div class="row mb-3">
                                        <div class="col-6 text-right font-weight-bold">Due Amount:</div>
                                        <div class="col-6 text-danger">₹<?php echo number_format($fee['due_amount'], 2); ?></div>
                                    </div>
                                </div>
                                
                                <div class="progress mb-3" style="height: 25px;">
                                    <?php 
                                    $paidPercentage = ($fee['fees_paid'] / $fee['total_fees']) * 100;
                                    ?>
                                    <div class="progress-bar bg-success" role="progressbar" style="width: <?php echo $paidPercentage; ?>%;" 
                                        aria-valuenow="<?php echo $paidPercentage; ?>" aria-valuemin="0" aria-valuemax="100">
                                        <?php echo round($paidPercentage); ?>% Paid
                                    </div>
                                </div>
                                
                                <div class="text-center">
                                    <span class="badge badge-<?php echo $fee['payment_status'] === 'paid' ? 'success' : 'warning'; ?> p-2">
                                        <i class="fas fa-<?php echo $fee['payment_status'] === 'paid' ? 'check-circle' : 'clock'; ?>"></i>
                                        <?php echo ucfirst($fee['payment_status']); ?>
                                    </span>
                                    <small class="d-block mt-2 text-muted">Last Updated: <?php echo date('M d, Y', strtotime($fee['updated_at'])); ?></small>
                                </div>
                            </div>
                            <div class="card-footer">
                                <?php if ($fee['payment_status'] === 'pending'): ?>
                                    <a href="<?php echo SITE_URL; ?>/admin/manage-fees.php?action=update&id=<?php echo $fee['id']; ?>&status=paid" 
                                       class="btn btn-sm btn-success" 
                                       onclick="return confirm('Are you sure you want to mark this fee as paid?');">
                                        <i class="fas fa-check"></i> Mark Paid
                                    </a>
                                <?php else: ?>
                                    <a href="<?php echo SITE_URL; ?>/admin/manage-fees.php?action=update&id=<?php echo $fee['id']; ?>&status=pending" 
                                       class="btn btn-sm btn-warning" 
                                       onclick="return confirm('Are you sure you want to mark this fee as pending?');">
                                        <i class="fas fa-clock"></i> Mark Pending
                                    </a>
                                <?php endif; ?>
                                
                                <button type="button" 
                                        class="btn btn-sm btn-primary update-fee-btn" 
                                        data-toggle="modal" 
                                        data-target="#addFeeModal"
                                        data-id="<?php echo $fee['student_id']; ?>"
                                        data-total="<?php echo $fee['total_fees']; ?>"
                                        data-paid="<?php echo $fee['fees_paid']; ?>"
                                        onclick="updateFee(this)">
                                    <i class="fas fa-edit"></i> Update
                                </button>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php else: ?>
                <div class="col-12">
                    <div class="alert alert-info">
                        No student fee records found.
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </div>
    <!-- Filters and Search -->
    <div class="fees-filters">
        <form method="GET" action="" class="fees-filter-form">
            <div class="filter-group search-group">
                <i class="fas fa-search search-icon"></i>
                <input type="text" name="search" class="fees-search" placeholder="Search student name or ID" value="<?php echo htmlspecialchars($search); ?>">
            </div>
            <div class="filter-group">
                <select name="department" class="fees-select">
                    <option value="">All Departments</option>
                    <?php foreach (DEPARTMENTS as $key => $name): ?>
                        <option value="<?php echo $key; ?>" <?php echo ($department == $key) ? 'selected' : ''; ?>>
                            <?php echo $name; ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="filter-group">
                <select name="status" class="fees-select">
                    <option value="">All Status</option>
                    <option value="paid" <?php echo ($status == 'paid') ? 'selected' : ''; ?>>Paid</option>
                    <option value="pending" <?php echo ($status == 'pending') ? 'selected' : ''; ?>>Pending</option>
                </select>
            </div>
            <div class="filter-buttons">
                <button type="submit" class="filter-btn apply"><i class="fas fa-filter"></i> Apply Filters</button>
                <a href="manage-fees.php" class="filter-btn reset"><i class="fas fa-undo"></i> Reset</a>
            </div>
        </form>
    </div>
    
    <div class="dashboard-card">
        <div class="table-container">
            <table>
                <thead>
                    <tr>
                        <th>Student ID</th>
                        <th>Name</th>
                        <th>Department</th>
                        <th>Semester</th>
                        <th>Total Fees</th>
                        <th>Paid</th>
                        <th>Due</th>
                        <th>Status</th>
                        <th>Last Update</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($fees)): ?>
                        <tr>
                            <td colspan="10" class="text-center">No fee records found.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($fees as $fee): ?>
                            <tr>
                                <td><?php echo $fee['user_id']; ?></td>
                                <td>
                                    <a href="<?php echo SITE_URL; ?>/admin/view-student.php?id=<?php echo $fee['student_id']; ?>">
                                        <?php echo $fee['name']; ?>
                                    </a>
                                </td>
                                <td><?php echo getDepartmentName($fee['department_id']); ?></td>
                                <td><?php echo $fee['semester']; ?></td>
                                <td>₹<?php echo number_format($fee['total_fees'], 2); ?></td>
                                <td>₹<?php echo number_format($fee['fees_paid'], 2); ?></td>
                                <td>₹<?php echo number_format($fee['due_amount'], 2); ?></td>
                                <td>
                                    <span class="badge badge-<?php echo $fee['payment_status'] === 'paid' ? 'success' : 'warning'; ?>">
                                        <?php echo ucfirst($fee['payment_status']); ?>
                                    </span>
                                    <div class="mt-2" style="width: 100%; height: 20px; background-color: #f8f9fa; border-radius: 4px; overflow: hidden;">
                                        <?php 
                                        $paidPercentage = ($fee['fees_paid'] / $fee['total_fees']) * 100;
                                        ?>
                                        <div class="progress" style="height: 100%;">
                                            <div class="progress-bar bg-success" role="progressbar" style="width: <?php echo $paidPercentage; ?>%;" 
                                                aria-valuenow="<?php echo $paidPercentage; ?>" aria-valuemin="0" aria-valuemax="100">
                                                <?php echo round($paidPercentage); ?>%
                                            </div>
                                        </div>
                                    </div>
                                </td>
                                <td><?php echo date('M d, Y', strtotime($fee['updated_at'])); ?></td>
                                <td>
                                    <?php if ($fee['payment_status'] === 'pending'): ?>
                                        <a href="<?php echo SITE_URL; ?>/admin/manage-fees.php?action=update&id=<?php echo $fee['id']; ?>&status=paid" 
                                           class="btn btn-sm btn-success" 
                                           onclick="return confirm('Are you sure you want to mark this fee as paid?');">
                                            <i class="fas fa-check"></i> Mark Paid
                                        </a>
                                    <?php else: ?>
                                        <a href="<?php echo SITE_URL; ?>/admin/manage-fees.php?action=update&id=<?php echo $fee['id']; ?>&status=pending" 
                                           class="btn btn-sm btn-warning" 
                                           onclick="return confirm('Are you sure you want to mark this fee as pending?');">
                                            <i class="fas fa-clock"></i> Mark Pending
                                        </a>
                                    <?php endif; ?>
                                    
                                    <button type="button" 
                                            class="btn btn-sm btn-primary update-fee-btn" 
                                            data-toggle="modal" 
                                            data-target="#addFeeModal"
                                            data-id="<?php echo $fee['student_id']; ?>"
                                            data-total="<?php echo $fee['total_fees']; ?>"
                                            data-paid="<?php echo $fee['fees_paid']; ?>"
                                            onclick="updateFee(this)">
                                        <i class="fas fa-edit"></i> Update
                                    </button>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
        
        <!-- Pagination -->
        <?php if ($totalPages > 1): ?>
            <div class="pagination" style="margin-top: 1rem; display: flex; justify-content: center;">
                <?php if ($page > 1): ?>
                    <a href="<?php echo SITE_URL; ?>/admin/manage-fees.php?page=<?php echo $page - 1; ?>&search=<?php echo urlencode($search); ?>&department=<?php echo urlencode($department); ?>&status=<?php echo urlencode($status); ?>" class="btn btn-sm btn-secondary">Previous</a>
                <?php endif; ?>
                
                <?php for ($i = 1; $i <= $totalPages; $i++): ?>
                    <a href="<?php echo SITE_URL; ?>/admin/manage-fees.php?page=<?php echo $i; ?>&search=<?php echo urlencode($search); ?>&department=<?php echo urlencode($department); ?>&status=<?php echo urlencode($status); ?>" 
                       class="btn btn-sm <?php echo $i === $page ? 'btn-primary' : 'btn-secondary'; ?>" 
                       style="margin: 0 0.25rem;">
                        <?php echo $i; ?>
                    </a>
                <?php endfor; ?>
                
                <?php if ($page < $totalPages): ?>
                    <a href="<?php echo SITE_URL; ?>/admin/manage-fees.php?page=<?php echo $page + 1; ?>&search=<?php echo urlencode($search); ?>&department=<?php echo urlencode($department); ?>&status=<?php echo urlencode($status); ?>" class="btn btn-sm btn-secondary">Next</a>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </div>
    
    <!-- Add/Update Fee Modal -->
    <div class="modal fade" id="addFeeModal" tabindex="-1" role="dialog" aria-labelledby="addFeeModalLabel" aria-hidden="true">
        <div class="modal-dialog" role="document">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="addFeeModalLabel">Update Fee</h5>
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
                <div class="modal-body">
                    <form action="" method="post" id="feeForm" class="needs-validation" novalidate>
                        <input type="hidden" name="csrf_token" value="<?php echo generateCSRFToken(); ?>">
                        <input type="hidden" name="action" value="add_payment">
                        
                        <div class="form-group">
                            <label for="student_id">Student <span class="text-danger">*</span></label>
                            <select id="student_id" name="student_id" class="form-control" required>
                                <option value="">Select Student</option>
                                <?php foreach ($students as $student): ?>
                                    <option value="<?php echo $student['id']; ?>">
                                        <?php echo $student['name']; ?> (<?php echo $student['user_id']; ?>) - 
                                        <?php echo getDepartmentName($student['department_id']); ?> - 
                                        Semester <?php echo $student['semester']; ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <div class="invalid-feedback">Please select a student.</div>
                        </div>
                        
                        <div class="form-group">
                            <label for="total_fees">Total Fees (₹) <span class="text-danger">*</span></label>
                            <input type="number" id="total_fees" name="total_fees" class="form-control" required min="1" step="0.01">
                            <div class="invalid-feedback">Please enter a valid total fee amount.</div>
                        </div>
                        
                        <div class="form-group">
                            <label for="fees_paid">Fees Paid (₹) <span class="text-danger">*</span></label>
                            <input type="number" id="fees_paid" name="fees_paid" class="form-control" required min="0" step="0.01">
                            <div class="invalid-feedback">Please enter a valid paid amount.</div>
                        </div>
                        
                        <div class="form-group">
                            <label>Due Amount (₹)</label>
                            <input type="text" id="due_amount" class="form-control" readonly>
                        </div>
                        
                        <div class="modal-footer">
                            <button type="button" class="btn btn-secondary" data-dismiss="modal">Close</button>
                            <button type="submit" class="btn btn-primary">Save Changes</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
// Function to handle fee update
function updateFee(button) {
    // Get data from the button
    var studentId = button.getAttribute('data-id');
    var totalFees = button.getAttribute('data-total');
    var feesPaid = button.getAttribute('data-paid');
    
    // Set values in the form
    document.getElementById('student_id').value = studentId;
    document.getElementById('total_fees').value = totalFees;
    document.getElementById('fees_paid').value = feesPaid;
    
    // Calculate and display due amount
    calculateDue();
}

// Calculate due amount
function calculateDue() {
    var totalFees = parseFloat(document.getElementById('total_fees').value) || 0;
    var feesPaid = parseFloat(document.getElementById('fees_paid').value) || 0;
    var dueAmount = Math.max(0, totalFees - feesPaid);
    document.getElementById('due_amount').value = dueAmount.toFixed(2);
}

// Initialize when document is ready
$(document).ready(function() {
    // Initialize modal
    $('#addFeeModal').modal({
        backdrop: 'static',
        keyboard: false,
        show: false
    });
    
    // Add event listeners for fee calculation
    $('#total_fees, #fees_paid').on('input', calculateDue);
    
    // Form validation
    $('#feeForm').on('submit', function(e) {
        if (!this.checkValidity()) {
            e.preventDefault();
            e.stopPropagation();
        }
        
        var totalFees = parseFloat($('#total_fees').val()) || 0;
        var feesPaid = parseFloat($('#fees_paid').val()) || 0;
        
        if (feesPaid > totalFees) {
            e.preventDefault();
            alert('Fees paid cannot be more than total fees.');
            return false;
        }
        
        $(this).addClass('was-validated');
    });
    
    // Reset form when modal is closed
    $('#addFeeModal').on('hidden.bs.modal', function () {
        $('#feeForm')[0].reset();
        $('#feeForm').removeClass('was-validated');
    });
});

// Add CSS to ensure modal is visible and properly styled
</script>

<style>
.modal-backdrop {
    z-index: 1040;
}
.modal {
    z-index: 1050;
}
.update-fee-btn {
    cursor: pointer;
}
.modal-dialog {
    max-width: 500px;
}
.modal-content {
    border-radius: 8px;
}
.modal-header {
    background-color: #f8f9fa;
    border-bottom: 1px solid #dee2e6;
}
.modal-footer {
    background-color: #f8f9fa;
    border-top: 1px solid #dee2e6;
}
.form-group {
    margin-bottom: 1rem;
}
.invalid-feedback {
    display: none;
    color: #dc3545;
    font-size: 80%;
}
.was-validated .form-control:invalid ~ .invalid-feedback {
    display: block;
}
</style>

<?php include_once '../includes/footer.php'; ?>

<!-- No charts needed -->