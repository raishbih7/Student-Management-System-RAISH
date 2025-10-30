<?php
$pageTitle = 'View Payment Details';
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

// Check if payment ID is provided
if (!isset($_GET['id']) || empty($_GET['id'])) {
    setFlashMessage('danger', 'Payment ID is required.');
    redirect(SITE_URL . '/admin/manage-teachers.php');
}

$paymentId = (int)$_GET['id'];

// Get payment details with teacher information
$stmt = $db->prepare("
    SELECT sp.*, 
           t.name as teacher_name,
           t.user_id as teacher_user_id,
           DATE_FORMAT(sp.payment_date, '%M %d, %Y') as formatted_payment_date,
           DATE_FORMAT(sp.created_at, '%M %d, %Y %h:%i %p') as formatted_created_at,
           DATE_FORMAT(sp.updated_at, '%M %d, %Y %h:%i %p') as formatted_updated_at
    FROM salary_payments sp
    JOIN teachers t ON sp.teacher_id = t.id
    WHERE sp.id = ?
");
$stmt->bind_param("i", $paymentId);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    setFlashMessage('danger', 'Payment not found.');
    redirect(SITE_URL . '/admin/manage-teachers.php');
}

$payment = $result->fetch_assoc();

// Include header
$relativePath = '../';
include_once '../includes/header.php';
?>

<div class="dashboard">
    <div class="flex" style="justify-content: space-between; align-items: center;">
        <h1>Payment Details</h1>
        <a href="<?php echo SITE_URL; ?>/admin/teacher-salary.php?teacher_id=<?php echo $payment['teacher_id']; ?>" 
           class="btn btn-secondary">
            <i class="fas fa-arrow-left"></i> Back to Salary Payments
        </a>
    </div>

    <!-- Payment Information -->
    <div class="card mt-4">
        <div class="card-header">
            <h5 class="mb-0">Payment Information</h5>
        </div>
        <div class="card-body">
            <div class="row">
                <div class="col-md-6">
                    <p><strong>Teacher Name:</strong> <?php echo $payment['teacher_name']; ?></p>
                    <p><strong>Teacher ID:</strong> <?php echo $payment['teacher_user_id']; ?></p>
                    <p><strong>Amount:</strong> ₹<?php echo number_format($payment['amount'], 2); ?></p>
                    <p><strong>Payment Date:</strong> <?php echo $payment['formatted_payment_date']; ?></p>
                </div>
                <div class="col-md-6">
                    <p><strong>Payment Method:</strong> <?php echo ucfirst($payment['payment_method']); ?></p>
                    <p><strong>Status:</strong> 
                        <span class="badge badge-<?php echo $payment['payment_status'] === 'paid' ? 'success' : 'warning'; ?>">
                            <?php echo ucfirst($payment['payment_status']); ?>
                        </span>
                    </p>
                    <p><strong>Created At:</strong> <?php echo $payment['formatted_created_at']; ?></p>
                    <?php if ($payment['updated_at']): ?>
                        <p><strong>Last Updated:</strong> <?php echo $payment['formatted_updated_at']; ?></p>
                    <?php endif; ?>
                </div>
            </div>

            <?php if ($payment['payment_status'] === 'pending'): ?>
                <div class="mt-4">
                    <a href="<?php echo SITE_URL; ?>/admin/process-payment.php?id=<?php echo $payment['id']; ?>&action=mark-paid" 
                       class="btn btn-success mr-2"
                       onclick="return confirm('Are you sure you want to mark this payment as paid?')">
                        <i class="fas fa-check"></i> Mark as Paid
                    </a>
                    <a href="<?php echo SITE_URL; ?>/admin/edit-payment.php?id=<?php echo $payment['id']; ?>" 
                       class="btn btn-primary mr-2">
                        <i class="fas fa-edit"></i> Edit Payment
                    </a>
                    <a href="<?php echo SITE_URL; ?>/admin/delete-payment.php?id=<?php echo $payment['id']; ?>" 
                       class="btn btn-danger"
                       onclick="return confirm('Are you sure you want to delete this payment?')">
                        <i class="fas fa-trash"></i> Delete Payment
                    </a>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php include_once '../includes/footer.php'; ?> 