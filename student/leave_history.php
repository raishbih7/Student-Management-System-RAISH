<?php
$pageTitle = 'Leave History';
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
    SELECT s.*, u.status, u.created_at as registration_date 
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

// Get leave applications with pagination
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$limit = 10;
$offset = ($page - 1) * $limit;

// Check if the student_leaves table exists
$tableExists = $db->query("SHOW TABLES LIKE 'student_leaves'");
if ($tableExists->num_rows === 0) {
    // Create the table if it doesn't exist
    $db->query("
        CREATE TABLE IF NOT EXISTS student_leaves (
            id INT AUTO_INCREMENT PRIMARY KEY,
            student_id INT NOT NULL,
            start_date DATE NOT NULL,
            end_date DATE NOT NULL,
            reason TEXT NOT NULL,
            status ENUM('pending', 'approved', 'rejected') DEFAULT 'pending',
            admin_remarks TEXT,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE
        )
    ");
}

// Get total count
$countStmt = $db->prepare("SELECT COUNT(*) as total FROM student_leaves WHERE student_id = ?");
$countStmt->bind_param("i", $student['id']);
$countStmt->execute();
$countResult = $countStmt->get_result();
$totalLeaves = $countResult->fetch_assoc()['total'];
$totalPages = ceil($totalLeaves / $limit);

// Get leave applications for current page
$stmt = $db->prepare("
    SELECT * FROM student_leaves 
    WHERE student_id = ? 
    ORDER BY created_at DESC
    LIMIT ?, ?
");
$stmt->bind_param("iii", $student['id'], $offset, $limit);
$stmt->execute();
$leavesResult = $stmt->get_result();

// Include header
$relativePath = '../';
include_once '../includes/header.php';
?>

<div class="container mt-4">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h1 class="h2">Leave Application History</h1>
        <a href="<?php echo SITE_URL; ?>/student/leave_apply.php" class="btn btn-primary">
            <i class="fas fa-plus-circle"></i> Apply for Leave
        </a>
    </div>
    
    <div class="card shadow">
        <div class="card-header bg-info text-white d-flex justify-content-between align-items-center">
            <h2 class="h4 mb-0">Your Leave Applications</h2>
            <span class="badge bg-light text-dark">Total: <?php echo $totalLeaves; ?></span>
        </div>
        
        <div class="card-body">
            <?php if ($leavesResult->num_rows === 0): ?>
                <div class="alert alert-info">
                    <p class="mb-0">You haven't submitted any leave applications yet.</p>
                </div>
                <div class="text-center mt-3">
                    <a href="<?php echo SITE_URL; ?>/student/leave_apply.php" class="btn btn-primary">
                        <i class="fas fa-plus-circle"></i> Apply for Leave
                    </a>
                </div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-hover">
                        <thead class="table-light">
                            <tr>
                                <th>#</th>
                                <th>From Date</th>
                                <th>To Date</th>
                                <th>Days</th>
                                <th>Reason</th>
                                <th>Status</th>
                                <th>Admin Remarks</th>
                                <th>Applied On</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php 
                            $count = $offset + 1;
                            while ($leave = $leavesResult->fetch_assoc()): 
                                $start = new DateTime($leave['start_date']);
                                $end = new DateTime($leave['end_date']);
                                $days = $start->diff($end)->days + 1;
                                
                                $statusClass = '';
                                $statusBadge = '';
                                switch ($leave['status']) {
                                    case 'approved':
                                        $statusClass = 'success';
                                        $statusBadge = '<i class="fas fa-check-circle"></i> Approved';
                                        break;
                                    case 'rejected':
                                        $statusClass = 'danger';
                                        $statusBadge = '<i class="fas fa-times-circle"></i> Rejected';
                                        break;
                                    default:
                                        $statusClass = 'warning';
                                        $statusBadge = '<i class="fas fa-clock"></i> Pending';
                                }
                            ?>
                                <tr>
                                    <td><?php echo $count++; ?></td>
                                    <td><?php echo date('d M Y', strtotime($leave['start_date'])); ?></td>
                                    <td><?php echo date('d M Y', strtotime($leave['end_date'])); ?></td>
                                    <td><?php echo $days; ?></td>
                                    <td>
                                        <?php 
                                        echo strlen($leave['reason']) > 50 
                                            ? substr($leave['reason'], 0, 50) . '...' 
                                            : $leave['reason']; 
                                        ?>
                                        <a href="#" data-bs-toggle="modal" data-bs-target="#reasonModal<?php echo $leave['id']; ?>" class="text-info">
                                            <i class="fas fa-info-circle"></i>
                                        </a>
                                    </td>
                                    <td>
                                        <span class="badge bg-<?php echo $statusClass; ?>">
                                            <?php echo $statusBadge; ?>
                                        </span>
                                    </td>
                                    <td>
                                        <?php if (!empty($leave['admin_remarks'])): ?>
                                            <a href="#" data-bs-toggle="modal" data-bs-target="#remarksModal<?php echo $leave['id']; ?>" class="text-info">
                                                <i class="fas fa-comment"></i> View Remarks
                                            </a>
                                        <?php else: ?>
                                            <span class="text-muted">No remarks</span>
                                        <?php endif; ?>
                                    </td>
                                    <td><?php echo date('d M Y', strtotime($leave['created_at'])); ?></td>
                                </tr>
                                
                                <!-- Reason Modal -->
                                <div class="modal fade" id="reasonModal<?php echo $leave['id']; ?>" tabindex="-1" aria-labelledby="reasonModalLabel<?php echo $leave['id']; ?>" aria-hidden="true">
                                    <div class="modal-dialog">
                                        <div class="modal-content">
                                            <div class="modal-header">
                                                <h5 class="modal-title" id="reasonModalLabel<?php echo $leave['id']; ?>">Leave Reason</h5>
                                                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                            </div>
                                            <div class="modal-body">
                                                <p><?php echo nl2br($leave['reason']); ?></p>
                                            </div>
                                            <div class="modal-footer">
                                                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                
                                <!-- Remarks Modal -->
                                <?php if (!empty($leave['admin_remarks'])): ?>
                                <div class="modal fade" id="remarksModal<?php echo $leave['id']; ?>" tabindex="-1" aria-labelledby="remarksModalLabel<?php echo $leave['id']; ?>" aria-hidden="true">
                                    <div class="modal-dialog">
                                        <div class="modal-content">
                                            <div class="modal-header">
                                                <h5 class="modal-title" id="remarksModalLabel<?php echo $leave['id']; ?>">Admin Remarks</h5>
                                                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                            </div>
                                            <div class="modal-body">
                                                <p><?php echo nl2br($leave['admin_remarks']); ?></p>
                                            </div>
                                            <div class="modal-footer">
                                                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                <?php endif; ?>
                            <?php endwhile; ?>
                        </tbody>
                    </table>
                </div>
                
                <!-- Pagination -->
                <?php if ($totalPages > 1): ?>
                <nav aria-label="Leave application pagination" class="mt-4">
                    <ul class="pagination justify-content-center">
                        <li class="page-item <?php echo $page <= 1 ? 'disabled' : ''; ?>">
                            <a class="page-link" href="?page=<?php echo $page - 1; ?>" tabindex="-1" aria-disabled="<?php echo $page <= 1 ? 'true' : 'false'; ?>">Previous</a>
                        </li>
                        
                        <?php for ($i = 1; $i <= $totalPages; $i++): ?>
                            <li class="page-item <?php echo $i === $page ? 'active' : ''; ?>">
                                <a class="page-link" href="?page=<?php echo $i; ?>"><?php echo $i; ?></a>
                            </li>
                        <?php endfor; ?>
                        
                        <li class="page-item <?php echo $page >= $totalPages ? 'disabled' : ''; ?>">
                            <a class="page-link" href="?page=<?php echo $page + 1; ?>" aria-disabled="<?php echo $page >= $totalPages ? 'true' : 'false'; ?>">Next</a>
                        </li>
                    </ul>
                </nav>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    </div>
    
    <div class="card shadow mt-4">
        <div class="card-header bg-primary text-white">
            <h2 class="h4 mb-0">Leave Status Summary</h2>
        </div>
        
        <div class="card-body">
            <?php
            // Get status summary
            $summaryQuery = "
                SELECT 
                    status,
                    COUNT(*) as count,
                    SUM(DATEDIFF(end_date, start_date) + 1) as total_days
                FROM student_leaves 
                WHERE student_id = ?
                GROUP BY status
            ";
            $summaryStmt = $db->prepare($summaryQuery);
            $summaryStmt->bind_param("i", $student['id']);
            $summaryStmt->execute();
            $summaryResult = $summaryStmt->get_result();
            
            $summary = [
                'pending' => ['count' => 0, 'days' => 0],
                'approved' => ['count' => 0, 'days' => 0],
                'rejected' => ['count' => 0, 'days' => 0]
            ];
            
            while ($row = $summaryResult->fetch_assoc()) {
                $summary[$row['status']]['count'] = $row['count'];
                $summary[$row['status']]['days'] = $row['total_days'];
            }
            
            $totalApplications = array_sum(array_column($summary, 'count'));
            $totalDays = array_sum(array_column($summary, 'days'));
            ?>
            
            <div class="row">
                <div class="col-md-3">
                    <div class="card bg-light">
                        <div class="card-body text-center">
                            <h3 class="h2 mb-0"><?php echo $totalApplications; ?></h3>
                            <p class="text-muted">Total Applications</p>
                        </div>
                    </div>
                </div>
                
                <div class="col-md-3">
                    <div class="card bg-warning text-white">
                        <div class="card-body text-center">
                            <h3 class="h2 mb-0"><?php echo $summary['pending']['count']; ?></h3>
                            <p>Pending Applications</p>
                        </div>
                    </div>
                </div>
                
                <div class="col-md-3">
                    <div class="card bg-success text-white">
                        <div class="card-body text-center">
                            <h3 class="h2 mb-0"><?php echo $summary['approved']['count']; ?></h3>
                            <p>Approved Applications</p>
                        </div>
                    </div>
                </div>
                
                <div class="col-md-3">
                    <div class="card bg-danger text-white">
                        <div class="card-body text-center">
                            <h3 class="h2 mb-0"><?php echo $summary['rejected']['count']; ?></h3>
                            <p>Rejected Applications</p>
                        </div>
                    </div>
                </div>
            </div>
            
            <div class="row mt-4">
                <div class="col-md-6">
                    <canvas id="leaveStatusChart" width="100%" height="300"></canvas>
                </div>
                
                <div class="col-md-6">
                    <canvas id="leaveDaysChart" width="100%" height="300"></canvas>
                </div>
            </div>
            
            <script>
            document.addEventListener('DOMContentLoaded', function() {
                // Status Chart
                var statusCtx = document.getElementById('leaveStatusChart').getContext('2d');
                var statusChart = new Chart(statusCtx, {
                    type: 'pie',
                    data: {
                        labels: ['Pending', 'Approved', 'Rejected'],
                        datasets: [{
                            data: [
                                <?php echo $summary['pending']['count']; ?>,
                                <?php echo $summary['approved']['count']; ?>,
                                <?php echo $summary['rejected']['count']; ?>
                            ],
                            backgroundColor: [
                                'rgba(255, 193, 7, 0.8)',
                                'rgba(40, 167, 69, 0.8)',
                                'rgba(220, 53, 69, 0.8)'
                            ],
                            borderColor: [
                                'rgba(255, 193, 7, 1)',
                                'rgba(40, 167, 69, 1)',
                                'rgba(220, 53, 69, 1)'
                            ],
                            borderWidth: 1
                        }]
                    },
                    options: {
                        responsive: true,
                        plugins: {
                            legend: {
                                position: 'bottom'
                            },
                            title: {
                                display: true,
                                text: 'Leave Applications by Status'
                            }
                        }
                    }
                });
                
                // Days Chart
                var daysCtx = document.getElementById('leaveDaysChart').getContext('2d');
                var daysChart = new Chart(daysCtx, {
                    type: 'bar',
                    data: {
                        labels: ['Pending', 'Approved', 'Rejected'],
                        datasets: [{
                            label: 'Total Days',
                            data: [
                                <?php echo $summary['pending']['days']; ?>,
                                <?php echo $summary['approved']['days']; ?>,
                                <?php echo $summary['rejected']['days']; ?>
                            ],
                            backgroundColor: [
                                'rgba(255, 193, 7, 0.8)',
                                'rgba(40, 167, 69, 0.8)',
                                'rgba(220, 53, 69, 0.8)'
                            ],
                            borderColor: [
                                'rgba(255, 193, 7, 1)',
                                'rgba(40, 167, 69, 1)',
                                'rgba(220, 53, 69, 1)'
                            ],
                            borderWidth: 1
                        }]
                    },
                    options: {
                        responsive: true,
                        scales: {
                            y: {
                                beginAtZero: true,
                                ticks: {
                                    precision: 0
                                }
                            }
                        },
                        plugins: {
                            legend: {
                                display: false
                            },
                            title: {
                                display: true,
                                text: 'Total Days by Leave Status'
                            }
                        }
                    }
                });
            });
            </script>
        </div>
    </div>
</div>

<?php include_once '../includes/footer.php'; ?> 