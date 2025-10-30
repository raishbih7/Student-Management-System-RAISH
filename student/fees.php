<?php
$pageTitle = 'My Fees';
require_once '../includes/config.php';
require_once '../includes/db.php';
require_once '../includes/functions.php';

// Check if user is logged in and is student
if (!isLoggedIn() || getUserRole() !== 'student') {
    setFlashMessage('danger', 'You do not have permission to access this page.');
    redirect(SITE_URL . '/login.php');
}

// Get database instance
$db = Database::getInstance();

// Get student details
$stmt = $db->prepare("
    SELECT s.*, u.status 
    FROM students s
    JOIN users u ON s.user_id = u.user_id
    WHERE s.user_id = ?
");
$stmt->bind_param("s", $_SESSION['user_id']);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    setFlashMessage('danger', 'Student profile not found.');
    redirect(SITE_URL . '/logout.php');
}

$student = $result->fetch_assoc();

// Get fees history
$stmt = $db->prepare("
    SELECT *, 
           amount as total_fees,
           paid_amount as fees_paid,
           (amount - paid_amount) as due_amount
    FROM fees 
    WHERE student_id = ?
    ORDER BY created_at DESC
");
$stmt->bind_param("i", $student['id']);
$stmt->execute();
$feesResult = $stmt->get_result();
$fees = [];
$paymentHistory = [];
$labels = [];
$paidAmounts = [];
$dueAmounts = [];

while ($row = $feesResult->fetch_assoc()) {
    $fees[] = $row;
    $labels[] = date('M Y', strtotime($row['created_at']));
    $paidAmounts[] = $row['fees_paid'];
    $dueAmounts[] = $row['due_amount'];
}

// Include header
$relativePath = '../';
include_once '../includes/header.php';
?>

<div class="dashboard">
    <div class="flex" style="justify-content: space-between; align-items: center;">
        <h1>My Fees</h1>
        <a href="<?php echo SITE_URL; ?>/student/dashboard.php" class="btn btn-secondary">
            <i class="fas fa-arrow-left"></i> Back to Dashboard
        </a>
    </div>
    
    <!-- Current Fees Status -->
    <div class="row mt-3">
        <div class="col-md-4">
            <div class="card bg-primary text-white">
                <div class="card-body">
                    <h5 class="card-title">Total Fees</h5>
                    <h2 class="card-text">
                        ₹<?php 
                        echo !empty($fees) ? number_format($fees[0]['total_fees'], 2) : '0.00';
                        ?>
                    </h2>
                </div>
            </div>
        </div>
        
        <div class="col-md-4">
            <div class="card bg-success text-white">
                <div class="card-body">
                    <h5 class="card-title">Paid Amount</h5>
                    <h2 class="card-text">
                        ₹<?php 
                        echo !empty($fees) ? number_format($fees[0]['fees_paid'], 2) : '0.00';
                        ?>
                    </h2>
                </div>
            </div>
        </div>
        
        <div class="col-md-4">
            <div class="card bg-warning text-white">
                <div class="card-body">
                    <h5 class="card-title">Due Amount</h5>
                    <h2 class="card-text">
                        ₹<?php 
                        echo !empty($fees) ? number_format($fees[0]['due_amount'], 2) : '0.00';
                        ?>
                    </h2>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Fees History -->
    <div class="dashboard-card mt-3">
        <h3><i class="fas fa-history"></i> Payment History</h3>
        
        <?php if (empty($fees)): ?>
            <p class="text-center mt-3">No fees records found.</p>
        <?php else: ?>
            <!-- No charts needed -->
            
            <div class="table-container mt-4">
                <table>
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th>Total Fees</th>
                            <th>Paid Amount</th>
                            <th>Due Amount</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($fees as $fee): ?>
                            <tr>
                                <td><?php echo date('M d, Y', strtotime($fee['created_at'])); ?></td>
                                <td>₹<?php echo number_format($fee['total_fees'], 2); ?></td>
                                <td>₹<?php echo number_format($fee['fees_paid'], 2); ?></td>
                                <td>₹<?php echo number_format($fee['due_amount'], 2); ?></td>
                                <td>
                                    <span class="badge badge-<?php echo $fee['payment_status'] === 'paid' ? 'success' : 'warning'; ?>">
                                        <?php echo ucfirst($fee['payment_status']); ?>
                                    </span>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            
            <!-- No chart scripts needed -->
        <?php endif; ?>
    </div>
</div>

<?php include_once '../includes/footer.php'; ?> 