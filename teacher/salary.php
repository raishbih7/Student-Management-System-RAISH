<?php
$pageTitle = 'Salary Information';
require_once '../includes/config.php';
require_once '../includes/db.php';
require_once '../includes/functions.php';

// Check if user is logged in and is teacher
if (!isLoggedIn() || getUserRole() !== 'teacher') {
    setFlashMessage('danger', 'You do not have permission to access this page.');
    redirect(SITE_URL . '/login.php');
}

// Get database instance
$db = Database::getInstance();

// Get teacher details
$stmt = $db->prepare("
    SELECT t.*, u.status
    FROM teachers t
    JOIN users u ON t.user_id = u.user_id
    WHERE t.user_id = ?
");
$stmt->bind_param("s", $_SESSION['user_id']);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    setFlashMessage('danger', 'Teacher profile not found.');
    redirect(SITE_URL . '/logout.php');
}

$teacher = $result->fetch_assoc();

// Get salary payments
$stmt = $db->prepare("
    SELECT * FROM salary_payments 
    WHERE teacher_id = ?
    ORDER BY payment_date DESC
");
$stmt->bind_param("i", $teacher['id']);
$stmt->execute();
$paymentsResult = $stmt->get_result();
$payments = [];

while ($row = $paymentsResult->fetch_assoc()) {
    $payments[] = $row;
}

// Calculate total received amount this year
$currentYear = date('Y');
$totalReceivedThisYear = 0;

foreach ($payments as $payment) {
    $paymentYear = date('Y', strtotime($payment['payment_date']));
    if ($paymentYear == $currentYear && $payment['payment_status'] === 'paid') {
        $totalReceivedThisYear += $payment['amount'];
    }
}

// Include header
$relativePath = '../';
include_once '../includes/header.php';
?>

<div class="dashboard">
    <div class="flex" style="justify-content: space-between; align-items: center;">
        <h1>Salary Information</h1>
        <a href="<?php echo SITE_URL; ?>/teacher/dashboard.php" class="btn btn-secondary">
            <i class="fas fa-arrow-left"></i> Back to Dashboard
        </a>
    </div>
    
    <!-- Salary Overview -->
    <div class="dashboard-stats mt-3">
        <div class="stat-card">
            <i class="fas fa-money-bill-wave" style="font-size: 2rem; color: #28a745;"></i>
            <div class="stat-value">₹<?php echo number_format($teacher['salary'], 2); ?></div>
            <div class="stat-label">Monthly Salary</div>
        </div>
        
        <div class="stat-card">
            <i class="fas fa-calendar-alt" style="font-size: 2rem; color: #007bff;"></i>
            <div class="stat-value">₹<?php echo number_format($teacher['salary'] * 12, 2); ?></div>
            <div class="stat-label">Annual Salary</div>
        </div>
        
        <div class="stat-card">
            <i class="fas fa-hand-holding-usd" style="font-size: 2rem; color: #ffc107;"></i>
            <div class="stat-value">₹<?php echo number_format($totalReceivedThisYear, 2); ?></div>
            <div class="stat-label">Received (<?php echo $currentYear; ?>)</div>
        </div>
        
        <div class="stat-card">
            <i class="fas fa-calendar-check" style="font-size: 2rem; color: #6f42c1;"></i>
            <div class="stat-value"><?php echo count($payments); ?></div>
            <div class="stat-label">Total Payments</div>
        </div>
    </div>
    
    <!-- Salary Details -->
    <div class="dashboard-card mt-3">
        <h3>Salary Structure</h3>
        
        <div class="grid" style="grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); gap: 1rem; margin-top: 1rem;">
            <div>
                <h4>Basic Salary Components</h4>
                <table style="width: 100%;">
                    <tbody>
                        <tr>
                            <td><strong>Basic Pay</strong></td>
                            <td>₹<?php echo number_format($teacher['salary'] * 0.6, 2); ?></td>
                        </tr>
                        <tr>
                            <td><strong>Dearness Allowance</strong></td>
                            <td>₹<?php echo number_format($teacher['salary'] * 0.15, 2); ?></td>
                        </tr>
                        <tr>
                            <td><strong>House Rent Allowance</strong></td>
                            <td>₹<?php echo number_format($teacher['salary'] * 0.1, 2); ?></td>
                        </tr>
                        <tr>
                            <td><strong>Travel Allowance</strong></td>
                            <td>₹<?php echo number_format($teacher['salary'] * 0.05, 2); ?></td>
                        </tr>
                        <tr>
                            <td><strong>Medical Allowance</strong></td>
                            <td>₹<?php echo number_format($teacher['salary'] * 0.1, 2); ?></td>
                        </tr>
                    </tbody>
                    <tfoot>
                        <tr style="font-weight: bold; border-top: 1px solid #ddd;">
                            <td>Gross Salary</td>
                            <td>₹<?php echo number_format($teacher['salary'], 2); ?></td>
                        </tr>
                    </tfoot>
                </table>
            </div>
            
            <div>
                <h4>Deductions</h4>
                <table style="width: 100%;">
                    <tbody>
                        <tr>
                            <td><strong>Provident Fund</strong></td>
                            <td>₹<?php echo number_format($teacher['salary'] * 0.12, 2); ?></td>
                        </tr>
                        <tr>
                            <td><strong>Professional Tax</strong></td>
                            <td>₹<?php echo number_format($teacher['salary'] * 0.01, 2); ?></td>
                        </tr>
                        <tr>
                            <td><strong>Income Tax</strong> (TDS)</td>
                            <td>₹<?php echo number_format($teacher['salary'] * 0.05, 2); ?></td>
                        </tr>
                    </tbody>
                    <tfoot>
                        <tr style="font-weight: bold; border-top: 1px solid #ddd;">
                            <td>Total Deductions</td>
                            <td>₹<?php echo number_format($teacher['salary'] * 0.18, 2); ?></td>
                        </tr>
                    </tfoot>
                </table>
            </div>
            
            <div>
                <h4>Net Salary</h4>
                <table style="width: 100%;">
                    <tbody>
                        <tr>
                            <td><strong>Gross Salary</strong></td>
                            <td>₹<?php echo number_format($teacher['salary'], 2); ?></td>
                        </tr>
                        <tr>
                            <td><strong>Total Deductions</strong></td>
                            <td>₹<?php echo number_format($teacher['salary'] * 0.18, 2); ?></td>
                        </tr>
                    </tbody>
                    <tfoot>
                        <tr style="font-weight: bold; border-top: 1px solid #ddd;">
                            <td>Net Salary</td>
                            <td>₹<?php echo number_format($teacher['salary'] * 0.82, 2); ?></td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>
    </div>
    
    <!-- Salary Payment History -->
    <div class="dashboard-card mt-3">
        <h3>Payment History</h3>
        
        <?php if (empty($payments)): ?>
            <p class="text-center">No payment records found.</p>
        <?php else: ?>
            <div class="table-container">
                <table>
                    <thead>
                        <tr>
                            <th>Payment Date</th>
                            <th>Month</th>
                            <th>Amount</th>
                            <th>Status</th>
                            <th>Paid On</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($payments as $payment): ?>
                            <tr>
                                <td><?php echo date('M d, Y', strtotime($payment['payment_date'])); ?></td>
                                <td><?php echo date('F Y', strtotime($payment['payment_date'])); ?></td>
                                <td>₹<?php echo number_format($payment['amount'], 2); ?></td>
                                <td>
                                    <?php if ($payment['payment_status'] === 'paid'): ?>
                                        <span class="badge badge-success">Paid</span>
                                    <?php else: ?>
                                        <span class="badge badge-warning">Pending</span>
                                    <?php endif; ?>
                                </td>
                                <td><?php echo date('M d, Y', strtotime($payment['created_at'])); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
    
    <!-- Tax Information -->
    <div class="dashboard-card mt-3">
        <h3>Tax Information</h3>
        
        <div class="mt-3">
            <p>For official tax documentation and salary certificates, please contact the accounts department:</p>
            <ul>
                <li>Email: raishbih786@gmail.com</li>
                <li>Phone: 8340634737</li>
                <li>Office Hours: Monday to Friday, 10:00 AM to 4:00 PM</li>
            </ul>
            
            <div class="alert alert-info mt-3">
                <strong>Form 16 Information:</strong>
                <ul class="mb-0 mt-2">
                    <li>Form 16 (Tax Deduction Certificate) will be issued by March 31st</li>
                    <li>Required for filing income tax returns</li>
                    <li>Contains your salary and tax deduction details</li>
                    <li>Contact accounts department for any tax-related queries</li>
                </ul>
            </div>
        </div>
    </div>
</div>

<?php include_once '../includes/footer.php'; ?> 