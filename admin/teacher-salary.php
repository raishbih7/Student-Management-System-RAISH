<?php
$pageTitle = 'Teacher Salary Payments';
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

// Check if teacher ID is provided
if (!isset($_GET['teacher_id']) || empty($_GET['teacher_id'])) {
    setFlashMessage('danger', 'Teacher ID is required.');
    redirect(SITE_URL . '/admin/manage-teachers.php');
}

$teacherId = (int)$_GET['teacher_id'];

// Get teacher details
$stmt = $db->prepare("
    SELECT t.*, u.status, u.email as user_email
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

// Get all salary payments for this teacher
$stmt = $db->prepare("
    SELECT sp.*, 
           DATE_FORMAT(sp.payment_date, '%M %d, %Y') as formatted_payment_date,
           DATE_FORMAT(sp.payment_month, '%Y-%m') as payment_month,
           DATE_FORMAT(sp.payment_month, '%M %Y') as formatted_month
    FROM salary_payments sp
    WHERE sp.teacher_id = ?
    ORDER BY sp.payment_month DESC, sp.payment_date DESC
");
$stmt->bind_param("i", $teacherId);
$stmt->execute();
$salaryPayments = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

// Calculate total statistics
$totalAmount = 0;
$paidAmount = 0;
$pendingAmount = 0;
$cancelledAmount = 0;
$overdueAmount = 0;

foreach ($salaryPayments as $payment) {
    $totalAmount += $payment['amount'];
    switch ($payment['payment_status']) {
        case 'paid':
            $paidAmount += $payment['amount'];
            break;
        case 'pending':
            $pendingAmount += $payment['amount'];
            break;
        case 'cancelled':
            $cancelledAmount += $payment['amount'];
            break;
        case 'overdue':
            $overdueAmount += $payment['amount'];
            break;
    }
}

// Include header
$relativePath = '../';
include_once '../includes/header.php';
?>

<div class="dashboard">
    <div class="flex" style="justify-content: space-between; align-items: center;">
        <h1>Salary Payments for <?php echo $teacher['name']; ?></h1>
        <div>
            <a href="<?php echo SITE_URL; ?>/admin/add-salary-payment.php?teacher_id=<?php echo $teacherId; ?>" class="btn btn-success mr-2">
                <i class="fas fa-plus"></i> Add Payment
            </a>
            <a href="<?php echo SITE_URL; ?>/admin/view-teacher.php?id=<?php echo $teacherId; ?>" class="btn btn-primary">
                <i class="fas fa-arrow-left"></i> Back to Teacher
            </a>
        </div>
    </div>

    <!-- Salary Statistics -->
    <div class="row mt-4">
        <div class="col-md-3">
            <div class="card bg-primary text-white">
                <div class="card-body">
                    <h5 class="card-title">Total Salary</h5>
                    <h3>₹<?php echo number_format($totalAmount, 2); ?></h3>
                    <p class="mb-0"><?php echo count($salaryPayments); ?> payments</p>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card bg-success text-white">
                <div class="card-body">
                    <h5 class="card-title">Paid Amount</h5>
                    <h3>₹<?php echo number_format($paidAmount, 2); ?></h3>
                    <p class="mb-0">Completed payments</p>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card bg-warning text-white">
                <div class="card-body">
                    <h5 class="card-title">Pending Amount</h5>
                    <h3>₹<?php echo number_format($pendingAmount, 2); ?></h3>
                    <p class="mb-0">Awaiting payment</p>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card bg-danger text-white">
                <div class="card-body">
                    <h5 class="card-title">Overdue/Cancelled</h5>
                    <h3>₹<?php echo number_format($overdueAmount + $cancelledAmount, 2); ?></h3>
                    <p class="mb-0">Overdue or cancelled</p>
                </div>
            </div>
        </div>
    </div>

    <!-- Salary Payments Table -->
    <div class="card mt-4">
        <div class="card-body">
            <?php if (empty($salaryPayments)): ?>
                <p class="text-muted">No salary payments found.</p>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-hover">
                        <thead>
                            <tr>
                                <th>Payment Month</th>
                                <th>Payment Date</th>
                                <th>Amount</th>
                                <th>Payment Method</th>
                                <th>Receipt No.</th>
                                <th>Status</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($salaryPayments as $payment): ?>
                                <tr>
                                    <td><?php echo $payment['formatted_month']; ?></td>
                                    <td><?php echo $payment['formatted_payment_date']; ?></td>
                                    <td>₹<?php echo number_format($payment['amount'], 2); ?></td>
                                    <td><?php echo ucfirst($payment['payment_method']); ?></td>
                                    <td><?php echo $payment['receipt_number']; ?></td>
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
                                    <td>
                                        <div class="btn-group">
                                            <a href="<?php echo SITE_URL; ?>/admin/view-payment.php?id=<?php echo $payment['id']; ?>" 
                                               class="btn btn-sm btn-info" title="View Details">
                                                <i class="fas fa-eye"></i>
                                            </a>
                                            <?php if ($payment['payment_status'] === 'pending'): ?>
                                                <a href="<?php echo SITE_URL; ?>/admin/salary-payments.php?action=update-status&id=<?php echo $payment['id']; ?>&status=paid" 
                                                   class="btn btn-sm btn-success" title="Mark as Paid"
                                                   onclick="return confirm('Are you sure you want to mark this payment as paid?')">
                                                    <i class="fas fa-check"></i>
                                                </a>
                                            <?php endif; ?>
                                            <?php if ($payment['payment_status'] === 'paid'): ?>
                                                <a href="<?php echo SITE_URL; ?>/admin/salary-payments.php?action=update-status&id=<?php echo $payment['id']; ?>&status=pending" 
                                                   class="btn btn-sm btn-warning" title="Mark as Pending"
                                                   onclick="return confirm('Are you sure you want to mark this payment as pending?')">
                                                    <i class="fas fa-clock"></i>
                                                </a>
                                            <?php endif; ?>
                                            <?php if (in_array($payment['payment_status'], ['pending', 'overdue'])): ?>
                                                <a href="<?php echo SITE_URL; ?>/admin/salary-payments.php?action=update-status&id=<?php echo $payment['id']; ?>&status=cancelled" 
                                                   class="btn btn-sm btn-danger" title="Cancel Payment"
                                                   onclick="return confirm('Are you sure you want to cancel this payment?')">
                                                    <i class="fas fa-times"></i>
                                                </a>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php include_once '../includes/footer.php'; ?> 