<?php
$pageTitle = 'Add Payment';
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

// Check if a specific teacher is selected
$teacherId = isset($_GET['teacher_id']) ? (int)$_GET['teacher_id'] : null;
$teacher = null;

if ($teacherId !== null) {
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

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrfToken = $_POST['csrf_token'] ?? '';
    
    // Validate CSRF token
    if (!verifyCSRFToken($csrfToken)) {
        setFlashMessage('danger', 'Invalid form submission. Please try again.');
        redirect(SITE_URL . '/admin/add-payment.php');
    }
    
    // Sanitize inputs
    $teacherId = sanitize($_POST['teacher_id'] ?? '');
    $paymentDate = sanitize($_POST['payment_date'] ?? '');
    // Ensure payment_date is always in YYYY-MM-01 format
    if (!empty($paymentDate) && strlen($paymentDate) == 7) {
        $paymentDate .= '-01';
    }
    $amount = sanitize($_POST['amount'] ?? '');
    $status = sanitize($_POST['payment_status'] ?? '');
    $paymentMethod = sanitize($_POST['payment_method'] ?? '');
    
    // Validate inputs
    $errors = [];
    
    if (empty($teacherId)) {
        $errors[] = 'Teacher is required.';
    }
    
    if (empty($paymentDate)) {
        $errors[] = 'Payment date is required.';
    }
    
    if (empty($amount) || !is_numeric($amount) || $amount <= 0) {
        $errors[] = 'Valid amount is required.';
    }
    
    if (empty($status) || !in_array($status, ['paid', 'pending'])) {
        $errors[] = 'Payment status is required.';
    }
    
    $validMethods = ['Cash', 'Bank', 'UPI', 'Cheque'];
    if (empty($paymentMethod) || !in_array($paymentMethod, $validMethods)) {
        $errors[] = 'Payment method is required.';
    }
    
    // Check if payment for this month already exists
    // Always derive paymentMonth as YYYY-MM from paymentDate
    if (!empty($paymentDate) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $paymentDate)) {
        $paymentMonth = substr($paymentDate, 0, 7); // YYYY-MM
    } else {
        $paymentMonth = '';
    }
    $stmt = $db->prepare("
        SELECT id FROM salary_payments 
        WHERE teacher_id = ? AND payment_month = ?
    ");
    $stmt->bind_param("is", $teacherId, $paymentMonth);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows > 0) {
        $errors[] = 'A payment for this month already exists for this teacher.';
    }
    
    // Process if no errors
    if (empty($errors)) {
        try {
            // Insert payment record
            $stmt = $db->prepare("
                INSERT INTO salary_payments (teacher_id, amount, payment_date, payment_month, payment_status, payment_method)
                VALUES (?, ?, ?, ?, ?, ?)
            ");
            $stmt->bind_param("idssss", $teacherId, $amount, $paymentDate, $paymentMonth, $status, $paymentMethod);
            $stmt->execute();
            
            $paymentId = $db->getLastInsertId();
            
            // Get teacher details for notification
            $stmt = $db->prepare("SELECT user_id, name FROM teachers WHERE id = ?");
            $stmt->bind_param("i", $teacherId);
            $stmt->execute();
            $teacherResult = $stmt->get_result();
            $teacherData = $teacherResult->fetch_assoc();
            
            // Add notification for teacher
            if ($status === 'paid') {
                $message = "Your salary of ₹" . number_format($amount, 2) . " for " . date('F Y', strtotime($paymentDate)) . " has been paid.";
            } else {
                $message = "Your salary of ₹" . number_format($amount, 2) . " for " . date('F Y', strtotime($paymentDate)) . " has been processed and is pending.";
            }
            
            addNotification($teacherData['user_id'], 'salary_payment', $message);
            
            // Log activity
            logActivity($_SESSION['user_id'], 'add_salary_payment', "Added {$status} salary payment #$paymentId for teacher: {$teacherData['name']}");
            
            setFlashMessage('success', "Salary payment added successfully.");
            
            // Redirect based on context
            if (isset($_GET['teacher_id'])) {
                redirect(SITE_URL . '/admin/salary-payments.php?teacher_id=' . $_GET['teacher_id']);
            } else {
                redirect(SITE_URL . '/admin/salary-payments.php');
            }
        } catch (Exception $e) {
            setFlashMessage('danger', 'Failed to add payment: ' . $e->getMessage());
        }
    } else {
        $errorMessage = implode('<br>', $errors);
        setFlashMessage('danger', $errorMessage);
    }
}

// Get all teachers for selection
$teachersQuery = "
    SELECT t.id, t.user_id, t.name, t.department_id, d.name as department_name, t.salary
    FROM teachers t
    JOIN users u ON t.user_id = u.user_id
    LEFT JOIN departments d ON t.department_id = d.id
    WHERE u.status = 'active'
    ORDER BY t.name
";
$teachersResult = $db->query($teachersQuery);
$teachers = [];

if ($teachersResult) {
    while ($row = $teachersResult->fetch_assoc()) {
        $teachers[] = $row;
    }
}

// Include header
$relativePath = '../';
include_once '../includes/header.php';
?>

<div class="dashboard">
    <div class="flex" style="justify-content: space-between; align-items: center;">
        <h1>Add Salary Payment</h1>
        <div>
            <?php if ($teacherId !== null): ?>
                <a href="<?php echo SITE_URL; ?>/admin/salary-payments.php?teacher_id=<?php echo $teacherId; ?>" class="btn btn-primary">
                    <i class="fas fa-list"></i> View Payments
                </a>
                <a href="<?php echo SITE_URL; ?>/admin/view-teacher.php?id=<?php echo $teacherId; ?>" class="btn btn-info">
                    <i class="fas fa-user"></i> View Teacher
                </a>
            <?php else: ?>
                <a href="<?php echo SITE_URL; ?>/admin/salary-payments.php" class="btn btn-primary">
                    <i class="fas fa-list"></i> View All Payments
                </a>
            <?php endif; ?>
            <a href="<?php echo SITE_URL; ?>/admin/manage-teachers.php" class="btn btn-secondary">
                <i class="fas fa-arrow-left"></i> Back to Teachers
            </a>
        </div>
    </div>
    
    <?php if ($teacher): ?>
        <!-- Teacher Information -->
        <div class="dashboard-card">
            <div class="grid" style="grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 1rem;">
                <div>
                    <h4>Teacher ID</h4>
                    <p><?php echo $teacher['user_id']; ?></p>
                </div>
                
                <div>
                    <h4>Name</h4>
                    <p><?php echo $teacher['name']; ?></p>
                </div>
                
                <div>
                    <h4>Department</h4>
                    <p><?php echo $teacher['department_name'] ?? getDepartmentName($teacher['department_id']); ?></p>
                </div>
                
                <div>
                    <h4>Monthly Salary</h4>
                    <p>₹<?php echo number_format($teacher['salary'], 2); ?></p>
                </div>
                
                <div>
                    <h4>Status</h4>
                    <p>
                        <span class="badge badge-<?php echo $teacher['status'] === 'active' ? 'success' : 'danger'; ?>">
                            <?php echo ucfirst($teacher['status']); ?>
                        </span>
                    </p>
                </div>
            </div>
        </div>
    <?php endif; ?>
    
    <!-- Payment Form -->
    <div class="dashboard-card mt-3">
        <form action="" method="post">
            <input type="hidden" name="csrf_token" value="<?php echo generateCSRFToken(); ?>">
            
            <div class="grid" style="grid-template-columns: repeat(auto-fit, minmax(250px, 1fr)); gap: 1rem;">
                <?php if (!$teacher): ?>
                    <div class="form-group">
                        <label for="teacher_id">Teacher <span class="text-danger">*</span></label>
                        <select id="teacher_id" name="teacher_id" class="form-control" required>
                            <option value="">Select Teacher</option>
                            <?php foreach ($teachers as $t): ?>
                                <option value="<?php echo $t['id']; ?>" data-salary="<?php echo $t['salary']; ?>">
                                    <?php echo $t['name']; ?> (<?php echo $t['user_id']; ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                <?php else: ?>
                    <input type="hidden" name="teacher_id" value="<?php echo $teacher['id']; ?>">
                <?php endif; ?>
                
                <div class="form-group">
                    <label for="payment_date">Payment Month <span class="text-danger">*</span></label>
                    <input type="month" id="payment_date" name="payment_date" class="form-control" required value="<?php echo date('Y-m'); ?>">
                    <small class="form-text text-muted">Select the month for which this payment is being made</small>
                </div>
                
                <div class="form-group">
                    <label for="amount">Salary Amount (₹) <span class="text-danger">*</span></label>
                    <input type="number" id="amount" name="amount" class="form-control" required min="1" step="0.01" value="<?php echo $teacher ? $teacher['salary'] : ''; ?>">
                </div>
                
                <div class="form-group">
                    <label for="payment_status">Payment Status <span class="text-danger">*</span></label>
                    <select id="payment_status" name="payment_status" class="form-control" required>
                        <option value="paid"<?php if(isset($status) && $status=='paid') echo ' selected'; ?>>Paid</option>
                        <option value="pending"<?php if(isset($status) && $status=='pending') echo ' selected'; ?>>Pending</option>
                    </select>
                </div>

                <div class="form-group">
                    <label for="payment_method">Payment Method <span class="text-danger">*</span></label>
                    <select id="payment_method" name="payment_method" class="form-control" required>
                        <option value="">Select Method</option>
                        <option value="Cash"<?php if(isset($paymentMethod) && $paymentMethod=='Cash') echo ' selected'; ?>>Cash</option>
                        <option value="Bank"<?php if(isset($paymentMethod) && $paymentMethod=='Bank') echo ' selected'; ?>>Bank</option>
                        <option value="UPI"<?php if(isset($paymentMethod) && $paymentMethod=='UPI') echo ' selected'; ?>>UPI</option>
                        <option value="Cheque"<?php if(isset($paymentMethod) && $paymentMethod=='Cheque') echo ' selected'; ?>>Cheque</option>
                    </select>
                </div>
            </div>
            
            <button type="submit" class="btn btn-primary mt-3">Add Payment</button>
        </form>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    // Auto-fill salary amount based on selected teacher
    var teacherSelect = document.getElementById('teacher_id');
    var amountInput = document.getElementById('amount');
    
    if (teacherSelect) {
        teacherSelect.addEventListener('change', function() {
            var selectedOption = this.options[this.selectedIndex];
            var salary = selectedOption.getAttribute('data-salary');
            if (salary) {
                amountInput.value = salary;
            } else {
                amountInput.value = '';
            }
        });
    }
    
    // Format the payment date to ensure it's the first day of the month
    var paymentDateInput = document.getElementById('payment_date');
    
    paymentDateInput.addEventListener('change', function() {
        var date = new Date(this.value + '-01');
        var year = date.getFullYear();
        var month = (date.getMonth() + 1).toString().padStart(2, '0');
        this.value = year + '-' + month;
    });
});
</script>

<?php include_once '../includes/footer.php'; ?> 