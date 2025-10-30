<?php
$pageTitle = 'Check Fees Table';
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

// Check fees table structure
$tableExists = false;
$result = $db->query("SHOW TABLES LIKE 'fees'");
if ($result->num_rows > 0) {
    $tableExists = true;
}

// Get fees table structure
$tableStructure = [];
if ($tableExists) {
    $result = $db->query("DESCRIBE fees");
    while ($row = $result->fetch_assoc()) {
        $tableStructure[] = $row;
    }
}

// Count records
$recordCount = 0;
if ($tableExists) {
    $result = $db->query("SELECT COUNT(*) as count FROM fees");
    $row = $result->fetch_assoc();
    $recordCount = $row['count'];
}

// Get sample records
$sampleRecords = [];
if ($tableExists && $recordCount > 0) {
    $result = $db->query("
        SELECT f.*, s.name, s.department 
        FROM fees f
        JOIN students s ON f.student_id = s.id
        LIMIT 10
    ");
    while ($row = $result->fetch_assoc()) {
        $sampleRecords[] = $row;
    }
}

// Include header
$relativePath = '../';
include_once '../includes/header.php';
?>

<div class="dashboard">
    <h1>Check Fees Table</h1>
    
    <!-- Table Status -->
    <div class="dashboard-card">
        <h3>Table Status</h3>
        <?php if ($tableExists): ?>
            <div class="alert alert-success">Fees table exists in the database.</div>
            <p>Record count: <strong><?php echo $recordCount; ?></strong></p>
        <?php else: ?>
            <div class="alert alert-danger">Fees table does not exist in the database!</div>
            
            <h4>Creating Fees Table</h4>
            <?php
            try {
                $sql = "
                    CREATE TABLE fees (
                        id INT PRIMARY KEY AUTO_INCREMENT,
                        student_id INT NOT NULL,
                        total_fees DECIMAL(10,2) NOT NULL,
                        fees_paid DECIMAL(10,2) NOT NULL,
                        due_amount DECIMAL(10,2) NOT NULL,
                        payment_status ENUM('paid', 'pending') NOT NULL,
                        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                        updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                        FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE
                    )
                ";
                $db->query($sql);
                echo '<div class="alert alert-success">Fees table created successfully!</div>';
            } catch (Exception $e) {
                echo '<div class="alert alert-danger">Failed to create fees table: ' . $e->getMessage() . '</div>';
            }
            ?>
        <?php endif; ?>
    </div>
    
    <?php if ($tableExists): ?>
        <!-- Table Structure -->
        <div class="dashboard-card">
            <h3>Table Structure</h3>
            <div class="table-container">
                <table>
                    <thead>
                        <tr>
                            <th>Field</th>
                            <th>Type</th>
                            <th>Null</th>
                            <th>Key</th>
                            <th>Default</th>
                            <th>Extra</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($tableStructure as $column): ?>
                            <tr>
                                <td><?php echo $column['Field']; ?></td>
                                <td><?php echo $column['Type']; ?></td>
                                <td><?php echo $column['Null']; ?></td>
                                <td><?php echo $column['Key']; ?></td>
                                <td><?php echo $column['Default']; ?></td>
                                <td><?php echo $column['Extra']; ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
        
        <!-- Sample Records -->
        <?php if (!empty($sampleRecords)): ?>
            <div class="dashboard-card">
                <h3>Sample Records</h3>
                <div class="table-container">
                    <table>
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Student</th>
                                <th>Department</th>
                                <th>Total Fees</th>
                                <th>Fees Paid</th>
                                <th>Due Amount</th>
                                <th>Payment Status</th>
                                <th>Last Update</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($sampleRecords as $record): ?>
                                <tr>
                                    <td><?php echo $record['id']; ?></td>
                                    <td><?php echo $record['name']; ?></td>
                                    <td><?php echo getDepartmentName($record['department']); ?></td>
                                    <td>₹<?php echo number_format($record['total_fees'], 2); ?></td>
                                    <td>₹<?php echo number_format($record['fees_paid'], 2); ?></td>
                                    <td>₹<?php echo number_format($record['due_amount'], 2); ?></td>
                                    <td>
                                        <span class="badge badge-<?php echo $record['payment_status'] === 'paid' ? 'success' : 'warning'; ?>">
                                            <?php echo ucfirst($record['payment_status']); ?>
                                        </span>
                                    </td>
                                    <td><?php echo date('M d, Y', strtotime($record['updated_at'])); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        <?php endif; ?>
        
        <div class="mt-4">
            <a href="<?php echo SITE_URL; ?>/admin/manage-fees.php" class="btn btn-primary">Go to Manage Fees</a>
        </div>
    <?php endif; ?>
</div>

<?php include_once '../includes/footer.php'; ?> 