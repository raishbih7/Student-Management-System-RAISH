<?php
$pageTitle = 'Salary Payments';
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

// Handle specific teacher view
$teacherId = null;
if (isset($_GET['teacher_id']) && !empty($_GET['teacher_id'])) {
    $teacherId = (int)$_GET['teacher_id'];
    
    // Get teacher details
    $stmt = $db->prepare("
        SELECT t.*, u.status
        FROM teachers t
        JOIN users u ON t.user_id = u.user_id
        WHERE t.id = ?
    ");
    $stmt->bind_param("i", $teacherId);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows === 0) {
        setFlashMessage('danger', 'Teacher not found.');
        redirect(SITE_URL . '/admin/manage-teachers.php');
    }
    
    $teacher = $result->fetch_assoc();
}

// Handle payment update action
if (isset($_GET['action']) && $_GET['action'] === 'update-status' && isset($_GET['id'])) {
    $paymentId = (int)$_GET['id'];
    $newStatus = $_GET['status'] === 'paid' ? 'paid' : 'pending';
    
    try {
        $stmt = $db->prepare("
            UPDATE salary_payments 
            SET payment_status = ?
            WHERE id = ?
        ");
        $stmt->bind_param("si", $newStatus, $paymentId);
        $stmt->execute();
        
        // Get payment details for notification
        $stmt = $db->prepare("
            SELECT sp.*, t.user_id, t.name
            FROM salary_payments sp
            JOIN teachers t ON sp.teacher_id = t.id
            WHERE sp.id = ?
        ");
        $stmt->bind_param("i", $paymentId);
        $stmt->execute();
        $result = $stmt->get_result();
        $payment = $result->fetch_assoc();
        
        // Add notification for teacher
        $message = "Your salary payment for " . date('F Y', strtotime($payment['payment_date'])) . 
                   " of amount ₹" . number_format($payment['amount'], 2) . 
                   " has been marked as " . $newStatus . ".";
        
        addNotification($payment['user_id'], 'salary_update', $message);
        
        // Log activity
        logActivity($_SESSION['user_id'], 'update_salary_status', "Updated payment #$paymentId status to $newStatus for teacher: {$payment['name']}");
        
        setFlashMessage('success', 'Payment status updated successfully.');
    } catch (Exception $e) {
        setFlashMessage('danger', 'Failed to update payment status: ' . $e->getMessage());
    }
    
    // Redirect back
    $redirectUrl = 'salary-payments.php';
    if ($teacherId !== null) {
        $redirectUrl .= '?teacher_id=' . $teacherId;
    }
    
    redirect(SITE_URL . '/admin/' . $redirectUrl);
}

// Handle delete payment action
if (isset($_GET['action']) && $_GET['action'] === 'delete' && isset($_GET['id'])) {
    $paymentId = (int)$_GET['id'];
    
    try {
        // Get payment details for logging
        $stmt = $db->prepare("
            SELECT sp.*, t.name
            FROM salary_payments sp
            JOIN teachers t ON sp.teacher_id = t.id
            WHERE sp.id = ?
        ");
        $stmt->bind_param("i", $paymentId);
        $stmt->execute();
        $result = $stmt->get_result();
        $payment = $result->fetch_assoc();
        
        // Delete payment
        $stmt = $db->prepare("DELETE FROM salary_payments WHERE id = ?");
        $stmt->bind_param("i", $paymentId);
        $stmt->execute();
        
        // Log activity
        logActivity($_SESSION['user_id'], 'delete_salary_payment', "Deleted payment #$paymentId for teacher: {$payment['name']}");
        
        setFlashMessage('success', 'Payment deleted successfully.');
    } catch (Exception $e) {
        setFlashMessage('danger', 'Failed to delete payment: ' . $e->getMessage());
    }
    
    // Redirect back
    $redirectUrl = 'salary-payments.php';
    if ($teacherId !== null) {
        $redirectUrl .= '?teacher_id=' . $teacherId;
    }
    
    redirect(SITE_URL . '/admin/' . $redirectUrl);
}

// Filtering and pagination
$month = isset($_GET['month']) ? (int)$_GET['month'] : 0; // 0 means all months
$year = isset($_GET['year']) ? (int)$_GET['year'] : 0; // 0 means all years
$status = isset($_GET['status']) && in_array($_GET['status'], ['paid', 'pending', 'cancelled', 'overdue']) ? $_GET['status'] : '';
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$limit = 10;
$offset = ($page - 1) * $limit;

// Validate month and year
if ($month < 0 || $month > 12) {
    $month = 0; // Show all months
}

if ($year < 0 || $year > 2100) {
    $year = 0; // Show all years
}

// Base query
$queryBase = "
    FROM salary_payments sp
    JOIN teachers t ON sp.teacher_id = t.id
    JOIN users u ON t.user_id = u.user_id
    WHERE 1=1
";

$queryParams = [];
$types = '';

// Add filters to query
if ($teacherId !== null) {
    $queryBase .= " AND sp.teacher_id = ?";
    $queryParams[] = $teacherId;
    $types .= 'i';
}

if ($month > 0 && $year > 0) {
    $paymentMonth = sprintf('%04d-%02d', $year, $month);
    $queryBase .= " AND sp.payment_month = ?";
    $queryParams[] = $paymentMonth;
    $types .= 's';
}

if ($status !== '') {
    $queryBase .= " AND sp.payment_status = ?";
    $queryParams[] = $status;
    $types .= 's';
}

// Get total count for pagination
$countQuery = "SELECT COUNT(*) as count " . $queryBase;
$stmt = $db->prepare($countQuery);

if (!empty($queryParams)) {
    $stmt->bind_param($types, ...$queryParams);
}

$stmt->execute();
$result = $stmt->get_result();
$row = $result->fetch_assoc();
$totalRecords = $row['count'];
$totalPages = ceil($totalRecords / $limit);

// Calculate statistics
$statsQuery = "
    SELECT 
        COUNT(*) as total_count,
        SUM(CASE WHEN payment_status = 'paid' THEN 1 ELSE 0 END) as paid_count,
        SUM(CASE WHEN payment_status = 'pending' THEN 1 ELSE 0 END) as pending_count,
        SUM(CASE WHEN payment_status = 'cancelled' THEN 1 ELSE 0 END) as cancelled_count,
        SUM(CASE WHEN payment_status = 'overdue' THEN 1 ELSE 0 END) as overdue_count,
        SUM(amount) as total_amount,
        SUM(CASE WHEN payment_status = 'paid' THEN amount ELSE 0 END) as paid_amount,
        SUM(CASE WHEN payment_status = 'pending' THEN amount ELSE 0 END) as pending_amount,
        SUM(CASE WHEN payment_status = 'cancelled' THEN amount ELSE 0 END) as cancelled_amount,
        SUM(CASE WHEN payment_status = 'overdue' THEN amount ELSE 0 END) as overdue_amount
    FROM salary_payments
    WHERE 1=1
";

$statsParams = [];
$statsTypes = '';

if ($month > 0 && $year > 0) {
    $paymentMonth = sprintf('%04d-%02d', $year, $month);
    $statsQuery .= " AND payment_month = ?";
    $statsParams[] = $paymentMonth;
    $statsTypes .= 's';
}

if ($status !== '') {
    $statsQuery .= " AND payment_status = ?";
    $statsParams[] = $status;
    $statsTypes .= 's';
}

if ($teacherId !== null) {
    $statsQuery .= " AND teacher_id = ?";
    $statsParams[] = $teacherId;
    $statsTypes .= 'i';
}

$stmt = $db->prepare($statsQuery);
if (!empty($statsParams)) {
    $stmt->bind_param($statsTypes, ...$statsParams);
}
$stmt->execute();
$stats = $stmt->get_result()->fetch_assoc();

// Final query with pagination
$query = "
    SELECT sp.*, 
           t.name as teacher_name, 
           t.user_id,
           t.department_id,
           DATE_FORMAT(sp.payment_date, '%M %d, %Y') as formatted_payment_date,
           DATE_FORMAT(sp.payment_month, '%M %Y') as formatted_month,
           DATE_FORMAT(sp.created_at, '%M %d, %Y %h:%i %p') as formatted_created_at
    " . $queryBase . "
    ORDER BY sp.payment_month DESC, sp.payment_date DESC
    LIMIT ?, ?
";

// Add pagination parameters to the main query
$queryParams[] = $offset;
$queryParams[] = $limit;
$types .= 'ii';

$stmt = $db->prepare($query);
if (!empty($queryParams)) {
    $stmt->bind_param($types, ...$queryParams);
}

$stmt->execute();
$result = $stmt->get_result();
$payments = [];

while ($row = $result->fetch_assoc()) {
    $payments[] = $row;
}

// Include header
$relativePath = '../';
include_once '../includes/header.php';
?>

<div class="dashboard">
    <div class="flex" style="justify-content: space-between; align-items: center;">
        <h1>
            <?php if ($teacherId !== null): ?>
                Salary Payments for <?php echo $teacher['name']; ?>
            <?php else: ?>
                Salary Payments
            <?php endif; ?>
        </h1>
        
        <div>
            <?php if ($teacherId !== null): ?>
                <a href="<?php echo SITE_URL; ?>/admin/add-payment.php?teacher_id=<?php echo $teacherId; ?>" class="btn btn-success">
                    <i class="fas fa-plus"></i> Add Payment
                </a>
                <a href="<?php echo SITE_URL; ?>/admin/view-teacher.php?id=<?php echo $teacherId; ?>" class="btn btn-primary">
                    <i class="fas fa-user"></i> View Teacher
                </a>
            <?php else: ?>
                <a href="<?php echo SITE_URL; ?>/admin/add-payment.php" class="btn btn-success">
                    <i class="fas fa-plus"></i> Add Payment
                </a>
            <?php endif; ?>
            
            <a href="<?php echo SITE_URL; ?>/admin/manage-teachers.php" class="btn btn-secondary">
                <i class="fas fa-arrow-left"></i> Back to Teachers
            </a>
        </div>
    </div>
    
    <!-- Filters -->
    <div class="dashboard-card">
        <form action="" method="get" class="flex" style="gap: 1rem; flex-wrap: wrap;">
            <?php if ($teacherId !== null): ?>
                <input type="hidden" name="teacher_id" value="<?php echo $teacherId; ?>">
            <?php endif; ?>
            
            <div>
                <label for="month">Month:</label>
                <select id="month" name="month" class="form-control">
                    <option value="0" <?php echo $month === 0 ? 'selected' : ''; ?>>All Months</option>
                    <?php for ($i = 1; $i <= 12; $i++): ?>
                        <option value="<?php echo $i; ?>" <?php echo $month === $i ? 'selected' : ''; ?>>
                            <?php echo date('F', mktime(0, 0, 0, $i, 1)); ?>
                        </option>
                    <?php endfor; ?>
                </select>
            </div>
            
            <div>
                <label for="year">Year:</label>
                <select id="year" name="year" class="form-control">
                    <option value="0" <?php echo $year === 0 ? 'selected' : ''; ?>>All Years</option>
                    <?php for ($i = date('Y'); $i >= 2020; $i--): ?>
                        <option value="<?php echo $i; ?>" <?php echo $year === $i ? 'selected' : ''; ?>>
                            <?php echo $i; ?>
                        </option>
                    <?php endfor; ?>
                </select>
            </div>
            
            <div>
                <label for="status">Status:</label>
                <select id="status" name="status" class="form-control">
                    <option value="">All</option>
                    <option value="paid" <?php echo $status === 'paid' ? 'selected' : ''; ?>>Paid</option>
                    <option value="pending" <?php echo $status === 'pending' ? 'selected' : ''; ?>>Pending</option>
                    <option value="cancelled" <?php echo $status === 'cancelled' ? 'selected' : ''; ?>>Cancelled</option>
                    <option value="overdue" <?php echo $status === 'overdue' ? 'selected' : ''; ?>>Overdue</option>
                </select>
            </div>
            
            <div style="align-self: flex-end;">
                <button type="submit" class="btn btn-primary">Filter</button>
                <a href="<?php echo SITE_URL; ?>/admin/salary-payments.php<?php echo $teacherId !== null ? '?teacher_id=' . $teacherId : ''; ?>" class="btn btn-secondary">Reset</a>
            </div>
        </form>
    </div>
    
    <!-- Payments List -->
    <div class="dashboard-card mt-3">
        <!-- Salary Summary Section -->
        <div class="dashboard-stats mb-3">
            <div class="stat-card bg-primary text-white">
                <i class="fas fa-money-bill-wave" style="font-size: 2rem;"></i>
                <div class="stat-value">₹<?php echo number_format($stats['total_amount'] ?? 0, 2); ?></div>
                <div class="stat-label">Total Salary</div>
                <div class="stat-description"><?php echo $stats['total_count'] ?? 0; ?> payments</div>
            </div>
            
            <div class="stat-card bg-success text-white">
                <i class="fas fa-check-circle" style="font-size: 2rem;"></i>
                <div class="stat-value">₹<?php echo number_format($stats['paid_amount'] ?? 0, 2); ?></div>
                <div class="stat-label">Paid Amount</div>
                <div class="stat-description"><?php echo $stats['paid_count'] ?? 0; ?> payments</div>
            </div>
            
            <div class="stat-card bg-warning text-white">
                <i class="fas fa-clock" style="font-size: 2rem;"></i>
                <div class="stat-value">₹<?php echo number_format($stats['pending_amount'] ?? 0, 2); ?></div>
                <div class="stat-label">Pending Amount</div>
                <div class="stat-description"><?php echo $stats['pending_count'] ?? 0; ?> payments</div>
            </div>
            
            <div class="stat-card bg-danger text-white">
                <i class="fas fa-times" style="font-size: 2rem;"></i>
                <div class="stat-value">₹<?php echo number_format(($stats['overdue_amount'] ?? 0) + ($stats['cancelled_amount'] ?? 0), 2); ?></div>
                <div class="stat-label">Overdue/Cancelled</div>
                <div class="stat-description"><?php echo ($stats['overdue_count'] ?? 0) + ($stats['cancelled_count'] ?? 0); ?> payments</div>
            </div>
            
            <!-- Payment Progress -->
            <div class="stat-card bg-light">
                <h4 class="mb-2">Payment Status</h4>
                <div class="progress" style="height: 25px; margin-bottom: 10px;">
                    <?php 
                    $totalAmount = $stats['total_amount'] ?? 0;
                    $paidPercentage = $totalAmount > 0 ? (($stats['paid_amount'] ?? 0) / $totalAmount) * 100 : 0;
                    ?>
                    <div class="progress-bar bg-success" role="progressbar" style="width: <?php echo $paidPercentage; ?>%;" 
                        aria-valuenow="<?php echo $paidPercentage; ?>" aria-valuemin="0" aria-valuemax="100">
                        <?php echo round($paidPercentage); ?>% Paid
                    </div>
                </div>
                <small class="text-muted">
                    <?php echo $stats['paid_count'] ?? 0; ?> paid out of <?php echo $stats['total_count'] ?? 0; ?> total payments
                </small>
            </div>
        </div>
        
        <div class="table-container">
            <table>
                <thead>
                    <tr>
                        <th>Payment ID</th>
                        <?php if ($teacherId === null): ?>
                            <th>Teacher</th>
                            <th>Department</th>
                        <?php endif; ?>
                        <th>Amount</th>
                        <th>Payment Date</th>
                        <th>Month</th>
                        <th>Status</th>
                        <th>Created At</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($payments)): ?>
                        <tr>
                            <td colspan="<?php echo $teacherId === null ? 9 : 7; ?>" class="text-center">No payments found.</td>
                        </tr>
                        <?php if ($stats['total_count'] > 0): ?>
                        <tr>
                            <td colspan="<?php echo $teacherId === null ? 9 : 7; ?>" class="text-center alert alert-info mt-2">
                                <i class="fas fa-info-circle"></i> There are <?php echo $stats['total_count']; ?> payments in the system, but none match your current filter criteria. Try adjusting the month/year or status filters.
                                <br><br>
                                <a href="<?php echo SITE_URL; ?>/admin/salary-payments.php<?php echo $teacherId !== null ? '?teacher_id=' . $teacherId : ''; ?>" class="btn btn-primary">
                                    <i class="fas fa-sync"></i> Reset Filters
                                </a>
                            </td>
                        </tr>
                        <?php endif; ?>
                    <?php else: ?>
                        <?php foreach ($payments as $payment): ?>
                            <tr>
                                <td><?php echo $payment['id']; ?></td>
                                
                                <?php if ($teacherId === null): ?>
                                    <td>
                                        <a href="<?php echo SITE_URL; ?>/admin/view-teacher.php?id=<?php echo $payment['teacher_id']; ?>">
                                            <?php echo $payment['teacher_name']; ?> (<?php echo $payment['user_id']; ?>)
                                        </a>
                                    </td>
                                    <td><?php echo getDepartmentName($payment['department_id']); ?></td>
                                <?php endif; ?>
                                
                                <td>₹<?php echo number_format($payment['amount'], 2); ?></td>
                                <td>
                                    <?php 
                                    if ($payment['payment_date'] == '0000-00-00') {
                                        echo '<span class="badge badge-secondary">No Date</span>';
                                    } else {
                                        echo date('M d, Y', strtotime($payment['payment_date']));
                                    }
                                    ?>
                                </td>
                                <td>
                                    <?php 
                                    if (empty($payment['payment_month'])) {
                                        echo '<span class="badge badge-secondary">Not Specified</span>';
                                    } else {
                                        echo date('F Y', strtotime($payment['payment_month'] . '-01'));
                                    }
                                    ?>
                                </td>
                                <td>
                                    <?php
                                    $statusClass = [
                                        'paid' => 'success',
                                        'pending' => 'warning',
                                        'cancelled' => 'danger',
                                        'overdue' => 'danger'
                                    ][$payment['payment_status']] ?? 'secondary';
                                    ?>
                                    <span class="badge badge-<?php echo $statusClass; ?>">
                                        <?php echo ucfirst($payment['payment_status']); ?>
                                    </span>
                                </td>
                                <td><?php echo date('M d, Y', strtotime($payment['created_at'])); ?></td>
                                <td>
                                    <?php if ($payment['payment_status'] === 'pending'): ?>
                                        <a href="<?php echo SITE_URL; ?>/admin/salary-payments.php?action=update-status&id=<?php echo $payment['id']; ?>&status=paid<?php echo $teacherId !== null ? '&teacher_id=' . $teacherId : ''; ?>" 
                                           class="btn btn-sm btn-success" 
                                           onclick="return confirm('Are you sure you want to mark this payment as paid?');">
                                            <i class="fas fa-check"></i> Mark Paid
                                        </a>
                                    <?php elseif ($payment['payment_status'] === 'paid'): ?>
                                        <a href="<?php echo SITE_URL; ?>/admin/salary-payments.php?action=update-status&id=<?php echo $payment['id']; ?>&status=pending<?php echo $teacherId !== null ? '&teacher_id=' . $teacherId : ''; ?>" 
                                           class="btn btn-sm btn-warning" 
                                           onclick="return confirm('Are you sure you want to mark this payment as pending?');">
                                            <i class="fas fa-clock"></i> Mark Pending
                                        </a>
                                    <?php elseif (in_array($payment['payment_status'], ['pending', 'overdue'])): ?>
                                        <a href="<?php echo SITE_URL; ?>/admin/salary-payments.php?action=update-status&id=<?php echo $payment['id']; ?>&status=cancelled<?php echo $teacherId !== null ? '&teacher_id=' . $teacherId : ''; ?>" 
                                           class="btn btn-sm btn-danger" 
                                           onclick="return confirm('Are you sure you want to cancel this payment?');">
                                            <i class="fas fa-times"></i> Cancel
                                        </a>
                                    <?php endif; ?>
                                    
                                    <a href="<?php echo SITE_URL; ?>/admin/salary-payments.php?action=delete&id=<?php echo $payment['id']; ?><?php echo $teacherId !== null ? '&teacher_id=' . $teacherId : ''; ?>" 
                                       class="btn btn-sm btn-danger" 
                                       onclick="return confirm('Are you sure you want to delete this payment? This action cannot be undone.');">
                                        <i class="fas fa-trash"></i> Delete
                                    </a>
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
                    <a href="<?php echo SITE_URL; ?>/admin/salary-payments.php?page=<?php echo $page - 1; ?>&month=<?php echo $month; ?>&year=<?php echo $year; ?>&status=<?php echo $status; ?><?php echo $teacherId !== null ? '&teacher_id=' . $teacherId : ''; ?>" class="btn btn-sm btn-secondary">Previous</a>
                <?php endif; ?>
                
                <?php for ($i = 1; $i <= $totalPages; $i++): ?>
                    <a href="<?php echo SITE_URL; ?>/admin/salary-payments.php?page=<?php echo $i; ?>&month=<?php echo $month; ?>&year=<?php echo $year; ?>&status=<?php echo $status; ?><?php echo $teacherId !== null ? '&teacher_id=' . $teacherId : ''; ?>" 
                       class="btn btn-sm <?php echo $i === $page ? 'btn-primary' : 'btn-secondary'; ?>" 
                       style="margin: 0 0.25rem;">
                        <?php echo $i; ?>
                    </a>
                <?php endfor; ?>
                
                <?php if ($page < $totalPages): ?>
                    <a href="<?php echo SITE_URL; ?>/admin/salary-payments.php?page=<?php echo $page + 1; ?>&month=<?php echo $month; ?>&year=<?php echo $year; ?>&status=<?php echo $status; ?><?php echo $teacherId !== null ? '&teacher_id=' . $teacherId : ''; ?>" class="btn btn-sm btn-secondary">Next</a>
                <?php endif; ?>
            </div>
        <?php endif; ?>
        
        <?php if (!empty($payments)): ?>
            <div class="mt-3">
                <div class="alert alert-info">
                    <strong>Total: <?php echo count($payments); ?> payments found</strong>
                </div>
            <!-- Payment Details -->
            <div class="mt-4">
                <h3><i class="fas fa-receipt"></i> Payment Details</h3>
                
                <div class="row">
                    <?php foreach ($payments as $payment): ?>
                        <div class="col-md-6 col-lg-4 mb-3">
                            <div class="card">
                                <div class="card-header bg-<?php echo $payment['payment_status'] === 'paid' ? 'success' : ($payment['payment_status'] === 'pending' ? 'warning' : 'danger'); ?> text-white">
                                    <strong><?php echo date('F Y', strtotime($payment['payment_date'])); ?> Salary</strong>
                                </div>
                                <div class="card-body">
                                    <div class="mb-2">
                                        <div class="d-flex justify-content-between align-items-center">
                                            <span><strong>Payment ID:</strong> #<?php echo $payment['id']; ?></span>
                                            <span class="badge badge-<?php echo $payment['payment_status'] === 'paid' ? 'success' : ($payment['payment_status'] === 'pending' ? 'warning' : 'danger'); ?>">
                                                <?php echo ucfirst($payment['payment_status']); ?>
                                            </span>
                                        </div>
                                    </div>
                                    
                                    <?php if ($teacherId === null): ?>
                                        <div class="mb-2">
                                            <strong>Teacher:</strong> 
                                            <a href="<?php echo SITE_URL; ?>/admin/view-teacher.php?id=<?php echo $payment['teacher_id']; ?>">
                                                <?php echo $payment['teacher_name']; ?>
                                            </a>
                                        </div>
                                    <?php endif; ?>
                                    
                                    <div class="mb-2">
                                        <strong>Amount:</strong> 
                                        <span class="text-primary font-weight-bold">₹<?php echo number_format($payment['amount'], 2); ?></span>
                                    </div>
                                    
                                    <div class="mb-2">
                                        <div class="row">
                                            <div class="col-md-6">
                                                <strong>Payment Date:</strong><br>
                                                <small>
                                                    <?php 
                                                    if ($payment['payment_date'] == '0000-00-00') {
                                                        echo '<span class="badge badge-secondary">Not Specified</span>';
                                                    } else {
                                                        echo date('M d, Y', strtotime($payment['payment_date']));
                                                    }
                                                    ?>
                                                </small>
                                            </div>
                                            <div class="col-md-6">
                                                <strong>Created At:</strong><br>
                                                <small><?php echo date('M d, Y', strtotime($payment['created_at'])); ?></small>
                                            </div>
                                        </div>
                                    </div>
                                    
                                    <hr>
                                    
                                    <div class="text-center mt-3">
                                        <?php if ($payment['payment_status'] === 'pending'): ?>
                                            <a href="<?php echo SITE_URL; ?>/admin/salary-payments.php?action=update-status&id=<?php echo $payment['id']; ?>&status=paid<?php echo $teacherId !== null ? '&teacher_id=' . $teacherId : ''; ?>" 
                                               class="btn btn-sm btn-success" 
                                               onclick="return confirm('Are you sure you want to mark this payment as paid?');">
                                                <i class="fas fa-check"></i> Mark Paid
                                            </a>
                                        <?php elseif ($payment['payment_status'] === 'paid'): ?>
                                            <a href="<?php echo SITE_URL; ?>/admin/salary-payments.php?action=update-status&id=<?php echo $payment['id']; ?>&status=pending<?php echo $teacherId !== null ? '&teacher_id=' . $teacherId : ''; ?>" 
                                               class="btn btn-sm btn-warning" 
                                               onclick="return confirm('Are you sure you want to mark this payment as pending?');">
                                                <i class="fas fa-clock"></i> Mark Pending
                                            </a>
                                        <?php elseif (in_array($payment['payment_status'], ['pending', 'overdue'])): ?>
                                            <a href="<?php echo SITE_URL; ?>/admin/salary-payments.php?action=update-status&id=<?php echo $payment['id']; ?>&status=cancelled<?php echo $teacherId !== null ? '&teacher_id=' . $teacherId : ''; ?>" 
                                               class="btn btn-sm btn-danger" 
                                               onclick="return confirm('Are you sure you want to cancel this payment?');">
                                                <i class="fas fa-times"></i> Cancel
                                            </a>
                                        <?php endif; ?>
                                        
                                        <a href="<?php echo SITE_URL; ?>/admin/salary-payments.php?action=delete&id=<?php echo $payment['id']; ?><?php echo $teacherId !== null ? '&teacher_id=' . $teacherId : ''; ?>" 
                                           class="btn btn-sm btn-danger" 
                                           onclick="return confirm('Are you sure you want to delete this payment? This action cannot be undone.');">
                                            <i class="fas fa-trash"></i> Delete
                                        </a>
                                    </div>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php include_once '../includes/footer.php'; ?>