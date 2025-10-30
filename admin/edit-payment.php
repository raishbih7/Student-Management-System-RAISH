<?php
$pageTitle = 'Edit Payment';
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

// Get payment details
$stmt = $db->prepare("
    SELECT sp.*, t.name as teacher_name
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

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $amount = (float)$_POST['amount'];
    $paymentDate = $_POST['payment_date'];
    $paymentMethod = sanitize($_POST['payment_method']);
    $paymentStatus = sanitize($_POST['payment_status']);
    
    // Validate input
    if ($amount <= 0) {
        setFlashMessage('danger', 'Amount must be greater than zero.');
    } elseif (empty($paymentDate)) {
        setFlashMessage('danger', 'Payment date is required.');
    } elseif (empty($paymentMethod)) {
        setFlashMessage('danger', 'Payment method is required.');
    } elseif (!in_array($paymentStatus, ['paid', 'pending'])) {
        setFlashMessage('danger', 'Invalid payment status.');
    } else {
        // Update payment
        $stmt = $db->prepare("
            UPDATE salary_payments 
            SET amount = ?, 
                payment_date = ?, 
                payment_method = ?, 
                payment_status = ?,
                updated_at = CURRENT_TIMESTAMP
            WHERE id = ?
        ");
        $stmt->bind_param("dsssi", $amount, $paymentDate, $paymentMethod, $paymentStatus, $paymentId);
        
        if ($stmt->execute()) {
            // Log the activity with user ID
            logActivity("Updated salary payment ID: $paymentId", $_SESSION['user_id']);
            
            setFlashMessage('success', 'Payment updated successfully.');
            redirect(SITE_URL . "/admin/teacher-salary.php?teacher_id=" . $payment['teacher_id']);
        } else {
            setFlashMessage('danger', 'Failed to update payment.');
        }
    }
}

// Include header
$relativePath = '../';
include_once '../includes/header.php';
?>

<div class="dashboard">
    <div class="flex" style="justify-content: space-between; align-items: center;">
        <h1>Edit Payment</h1>
        <a href="<?php echo SITE_URL; ?>/admin/teacher-salary.php?teacher_id=<?php echo $payment['teacher_id']; ?>" 
           class="btn btn-secondary">
            <i class="fas fa-arrow-left"></i> Back to Salary Payments
        </a>
    </div>

    <div class="card mt-4">
        <div class="card-header">
            <h5 class="mb-0">Edit Payment for <?php echo $payment['teacher_name']; ?></h5>
        </div>
        <div class="card-body">
            <form action="" method="post" class="needs-validation" novalidate>
                <div class="row">
                    <div class="col-md-6">
                        <div class="form-group">
                            <label for="amount">Amount (₹):</label>
                            <input type="number" 
                                   class="form-control" 
                                   id="amount" 
                                   name="amount" 
                                   value="<?php echo $payment['amount']; ?>" 
                                   step="0.01" 
                                   min="0" 
                                   required>
                            <div class="invalid-feedback">Please enter a valid amount.</div>
                        </div>
                    </div>
                    
                    <div class="col-md-6">
                        <div class="form-group">
                            <label for="payment_date">Payment Date:</label>
                            <input type="date" 
                                   class="form-control" 
                                   id="payment_date" 
                                   name="payment_date" 
                                   value="<?php echo date('Y-m-d', strtotime($payment['payment_date'])); ?>" 
                                   required>
                            <div class="invalid-feedback">Please select a payment date.</div>
                        </div>
                    </div>
                </div>

                <div class="row mt-3">
                    <div class="col-md-6">
                        <div class="form-group">
                            <label for="payment_method">Payment Method:</label>
                            <select class="form-control" id="payment_method" name="payment_method" required>
                                <option value="">Select Payment Method</option>
                                <option value="cash" <?php echo $payment['payment_method'] === 'cash' ? 'selected' : ''; ?>>Cash</option>
                                <option value="bank_transfer" <?php echo $payment['payment_method'] === 'bank_transfer' ? 'selected' : ''; ?>>Bank Transfer</option>
                                <option value="cheque" <?php echo $payment['payment_method'] === 'cheque' ? 'selected' : ''; ?>>Cheque</option>
                                <option value="upi" <?php echo $payment['payment_method'] === 'upi' ? 'selected' : ''; ?>>UPI</option>
                            </select>
                            <div class="invalid-feedback">Please select a payment method.</div>
                        </div>
                    </div>
                    
                    <div class="col-md-6">
                        <div class="form-group">
                            <label for="payment_status">Payment Status:</label>
                            <select class="form-control" id="payment_status" name="payment_status" required>
                                <option value="pending" <?php echo $payment['payment_status'] === 'pending' ? 'selected' : ''; ?>>Pending</option>
                                <option value="paid" <?php echo $payment['payment_status'] === 'paid' ? 'selected' : ''; ?>>Paid</option>
                            </select>
                            <div class="invalid-feedback">Please select a payment status.</div>
                        </div>
                    </div>
                </div>

                <div class="mt-4">
                    <button type="submit" class="btn btn-primary">
                        <i class="fas fa-save"></i> Update Payment
                    </button>
                    <a href="<?php echo SITE_URL; ?>/admin/teacher-salary.php?teacher_id=<?php echo $payment['teacher_id']; ?>" 
                       class="btn btn-secondary">
                        Cancel
                    </a>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
// Form validation
(function() {
    'use strict';
    window.addEventListener('load', function() {
        var forms = document.getElementsByClassName('needs-validation');
        var validation = Array.prototype.filter.call(forms, function(form) {
            form.addEventListener('submit', function(event) {
                if (form.checkValidity() === false) {
                    event.preventDefault();
                    event.stopPropagation();
                }
                form.classList.add('was-validated');
            }, false);
        });
    }, false);
})();
</script>

<?php include_once '../includes/footer.php'; ?> 