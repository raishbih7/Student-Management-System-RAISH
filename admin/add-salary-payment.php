<?php
$pageTitle = 'Add Salary Payment';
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

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $errors = [];
    
    // Validate amount
    $amount = filter_input(INPUT_POST, 'amount', FILTER_VALIDATE_FLOAT);
    if ($amount === false || $amount <= 0) {
        $errors[] = "Invalid salary amount. Please enter a positive number.";
    }
    
    // Validate payment date
    $paymentDate = $_POST['payment_date'];
    if (empty($paymentDate)) {
        $errors[] = "Payment date is required.";
    } else {
        // Convert any date format to YYYY-MM-DD
        $timestamp = strtotime($paymentDate);
        if ($timestamp === false) {
            $errors[] = "Invalid payment date format.";
        } else {
            $paymentDate = date('Y-m-d', $timestamp);
            // Set payment month in YYYY-MM format
            $paymentMonth = date('Y-m', $timestamp);
        }
    }
    
    // Validate payment method
    $paymentMethod = $_POST['payment_method'];
    $validMethods = ['bank_transfer', 'cash', 'cheque', 'upi'];
    if (!in_array($paymentMethod, $validMethods)) {
        $errors[] = "Invalid payment method.";
    }
    
    // Validate payment status
    $paymentStatus = $_POST['payment_status'];
    $validStatuses = ['paid', 'pending', 'cancelled', 'overdue'];
    if (!in_array($paymentStatus, $validStatuses)) {
        $errors[] = "Invalid payment status.";
    }
    
    // Check for duplicate payment in the same month
    if (empty($errors)) {
        $stmt = $db->prepare("
            SELECT id FROM salary_payments 
            WHERE teacher_id = ? 
            AND payment_month = ?
            AND payment_status != 'cancelled'
        ");
        $stmt->bind_param("is", $teacherId, $paymentMonth);
        $stmt->execute();
        $result = $stmt->get_result();
        if ($result && $result->num_rows > 0) {
            $errors[] = "A salary payment for " . date('F Y', strtotime($paymentMonth . '-01')) . " already exists for this teacher.";
        }
    }
    
    // If no errors, proceed with payment
    if (empty($errors)) {
        try {
            // Set the month column to the first day of the payment month
            $monthDate = $paymentMonth . '-01';
            
            // Step 1: Insert payment with empty receipt_number
            $stmt = $db->prepare("
                INSERT INTO salary_payments (
                    teacher_id, amount, payment_date, payment_month, month, payment_method, 
                    payment_status, receipt_number, created_at
                ) VALUES (?, ?, ?, ?, ?, ?, ?, '', NOW())
            ");
            $stmt->bind_param(
                "idsssss",
                $teacherId,
                $amount,
                $paymentDate,
                $paymentMonth,
                $monthDate,
                $paymentMethod,
                $paymentStatus
            );
            if (!$stmt->execute()) {
                throw new Exception("Failed to add salary payment. " . $stmt->error);
            }
            $paymentId = $db->insert_id;
            // Step 2: Generate unique receipt number using paymentId
            $receiptNumber = 'RCPT-' . date('Ymd') . '-' . str_pad($teacherId, 4, '0', STR_PAD_LEFT) . '-' . $paymentId;
            $stmt = $db->prepare("UPDATE salary_payments SET receipt_number = ? WHERE id = ?");
            $stmt->bind_param("si", $receiptNumber, $paymentId);
            $stmt->execute();
            // Add notification for teacher
            $message = "A new salary payment of ₹" . number_format($amount, 2) . 
                      " has been added to your account for " . date('F Y', strtotime($paymentMonth . '-01')) . ".";
            addNotification($teacher['user_id'], 'salary_payment', $message);
            // Log activity
            logActivity($_SESSION['user_id'], 'add_salary_payment', 
                       "Added salary payment of ₹" . number_format($amount, 2) . 
                       " for teacher: {$teacher['name']} for " . date('F Y', strtotime($paymentMonth . '-01')));
            setFlashMessage('success', 'Salary payment added successfully.');
            redirect(SITE_URL . '/admin/teacher-salary.php?teacher_id=' . $teacherId);
        } catch (Exception $e) {
            $errors[] = 'Error: ' . $e->getMessage();
        }
    }
    
    if (!empty($errors)) {
        setFlashMessage('danger', implode('<br>', $errors));
    }
}

// Include header
$relativePath = '../';
include_once '../includes/header.php';
?>

<div class="dashboard">
    <div class="flex" style="justify-content: space-between; align-items: center;">
        <h1>Add Salary Payment for <?php echo $teacher['name']; ?></h1>
        <div>
            <a href="<?php echo SITE_URL; ?>/admin/teacher-salary.php?teacher_id=<?php echo $teacherId; ?>" class="btn btn-primary">
                <i class="fas fa-arrow-left"></i> Back to Salary Payments
            </a>
        </div>
    </div>

    <div class="card mt-4">
        <div class="card-body">
            <form method="POST" action="">
                <div class="row">
                    <div class="col-md-6">
                        <div class="form-group">
                            <label for="amount">Amount (₹)</label>
                            <input type="number" 
                                   class="form-control" 
                                   id="amount" 
                                   name="amount" 
                                   step="0.01" 
                                   min="0" 
                                   value="<?php echo $teacher['salary']; ?>" 
                                   required>
                        </div>
                    </div>
                    
                    <div class="col-md-6">
                        <div class="form-group">
                            <label for="payment_date">Payment Date</label>
                            <input type="date" 
                                   class="form-control" 
                                   id="payment_date" 
                                   name="payment_date" 
                                   value="<?php echo date('Y-m-d'); ?>" 
                                   required
                                   onchange="updatePaymentMonth(this.value)">
                            <small class="form-text text-muted">Select the date of payment. The salary will be recorded for the month of the selected date.</small>
                        </div>
                    </div>
                </div>

                <div class="row mt-3">
                    <div class="col-md-6">
                        <div class="form-group">
                            <label for="payment_method">Payment Method</label>
                            <select class="form-control" id="payment_method" name="payment_method" required>
                                <option value="bank_transfer">Bank Transfer</option>
                                <option value="cash">Cash</option>
                                <option value="cheque">Cheque</option>
                                <option value="upi">UPI</option>
                            </select>
                        </div>
                    </div>
                    
                    <div class="col-md-6">
                        <div class="form-group">
                            <label for="payment_status">Payment Status</label>
                            <select class="form-control" id="payment_status" name="payment_status" required>
                                <option value="paid">Paid</option>
                                <option value="pending">Pending</option>
                                <option value="cancelled">Cancelled</option>
                                <option value="overdue">Overdue</option>
                            </select>
                        </div>
                    </div>
                </div>

                <div class="mt-4">
                    <button type="submit" class="btn btn-success">
                        <i class="fas fa-save"></i> Save Payment
                    </button>
                    <a href="<?php echo SITE_URL; ?>/admin/teacher-salary.php?teacher_id=<?php echo $teacherId; ?>" 
                       class="btn btn-secondary">
                        Cancel
                    </a>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
function updatePaymentMonth(dateStr) {
    if (dateStr) {
        const date = new Date(dateStr);
        const monthYear = date.toLocaleString('default', { month: 'long', year: 'numeric' });
        document.getElementById('payment_month_display').textContent = monthYear;
    }
}
</script>

<?php include_once '../includes/footer.php'; ?> 