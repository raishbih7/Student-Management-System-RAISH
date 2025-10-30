<?php
$pageTitle = 'Admin Dashboard';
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

// Get statistics
$totalStudents = $db->query("SELECT COUNT(*) as count FROM students")->fetch_assoc()['count'];
$totalTeachers = $db->query("SELECT COUNT(*) as count FROM teachers")->fetch_assoc()['count'];
$totalSubjects = $db->query("SELECT COUNT(*) as count FROM subjects")->fetch_assoc()['count'];
$pendingRequests = $db->query("SELECT COUNT(*) as count FROM update_requests WHERE status = 'pending'")->fetch_assoc()['count'];
$pendingLeaves = $db->query("SELECT COUNT(*) as count FROM leave_requests WHERE status = 'pending'")->fetch_assoc()['count'];

// Get salary statistics
$totalSalary = $db->query("SELECT SUM(salary) as total FROM teachers")->fetch_assoc()['total'] ?? 0;
$avgSalary = $db->query("SELECT AVG(salary) as average FROM teachers")->fetch_assoc()['average'] ?? 0;
$pendingSalaries = $db->query("SELECT COUNT(*) as count FROM salary_payments WHERE payment_status = 'pending'")->fetch_assoc()['count'] ?? 0;

// Get recent activities
$recentActivities = [];
$result = $db->query("
    SELECT u.user_id, al.action, al.details, al.created_at, u.role
    FROM activity_logs al
    JOIN users u ON al.user_id = u.user_id
    ORDER BY al.created_at DESC
    LIMIT 10
");

if ($result) {
    while ($row = $result->fetch_assoc()) {
        $recentActivities[] = $row;
    }
}

// Get department statistics
$departmentStats = [];
$result = $db->query("
    SELECT d.code as department, COUNT(sc.student_id) as count
    FROM departments d
    LEFT JOIN classes c ON c.department_id = d.id
    LEFT JOIN student_classes sc ON sc.class_id = c.id
    GROUP BY d.id, d.code
");

if ($result) {
    while ($row = $result->fetch_assoc()) {
        $departmentStats[$row['department']] = $row['count'];
    }
}

// Include header
$relativePath = '../';
include_once '../includes/header.php';
?>

<div class="dashboard">
    <h1>Admin Dashboard</h1>
    <p>Welcome, <?php echo $_SESSION['email']; ?>!</p>
    
    <!-- Dashboard Stats -->
    <div class="dashboard-stats mt-3">
        <div class="stat-card">
            <i class="fas fa-user-graduate" style="font-size: 2rem; color: #007bff;"></i>
            <div class="stat-value"><?php echo $totalStudents; ?></div>
            <div class="stat-label">Students</div>
            <a href="<?php echo SITE_URL; ?>/admin/manage-students.php" class="btn btn-sm btn-primary mt-3">Manage Students</a>
        </div>
        
        <div class="stat-card">
            <i class="fas fa-chalkboard-teacher" style="font-size: 2rem; color: #28a745;"></i>
            <div class="stat-value"><?php echo $totalTeachers; ?></div>
            <div class="stat-label">Teachers</div>
            <a href="<?php echo SITE_URL; ?>/admin/manage-teachers.php" class="btn btn-sm btn-success mt-3">Manage Teachers</a>
        </div>
        
        <div class="stat-card">
            <i class="fas fa-book" style="font-size: 2rem; color: #ffc107;"></i>
            <div class="stat-value"><?php echo $totalSubjects; ?></div>
            <div class="stat-label">Subjects</div>
            <a href="<?php echo SITE_URL; ?>/admin/manage-subjects.php" class="btn btn-sm btn-warning mt-3">Manage Subjects</a>
        </div>
        
        <div class="stat-card">
            <i class="fas fa-bell" style="font-size: 2rem; color: #dc3545;"></i>
            <div class="stat-value"><?php echo $pendingRequests + $pendingLeaves; ?></div>
            <div class="stat-label">Pending Requests</div>
            <a href="<?php echo SITE_URL; ?>/admin/view-requests.php" class="btn btn-sm btn-danger mt-3">View Requests</a>
        </div>
        
        <div class="stat-card">
            <i class="fas fa-money-bill-wave" style="font-size: 2rem; color: #17a2b8;"></i>
            <div class="stat-value">₹<?php echo number_format($totalSalary, 0); ?></div>
            <div class="stat-label">Total Salary</div>
            <a href="<?php echo SITE_URL; ?>/admin/salary-payments.php" class="btn btn-sm btn-info mt-3">Manage Salaries</a>
        </div>
    </div>
    
    <!-- Salary Statistics -->
    <div class="dashboard-card mt-3">
        <h2><i class="fas fa-money-check-alt"></i> Salary Statistics</h2>
        <div class="grid" style="grid-template-columns: repeat(auto-fit, minmax(250px, 1fr)); gap: 1rem; margin-top: 1rem;">
            <div class="card bg-light">
                <div class="card-body">
                    <h5 class="card-title">Total Monthly Salary</h5>
                    <p class="card-text" style="font-size: 1.5rem; font-weight: bold; color: #17a2b8;">₹<?php echo number_format($totalSalary, 2); ?></p>
                </div>
            </div>
            
            <div class="card bg-light">
                <div class="card-body">
                    <h5 class="card-title">Average Salary</h5>
                    <p class="card-text" style="font-size: 1.5rem; font-weight: bold; color: #28a745;">₹<?php echo number_format($avgSalary, 2); ?></p>
                </div>
            </div>
            
            <div class="card bg-light">
                <div class="card-body">
                    <h5 class="card-title">Pending Payments</h5>
                    <p class="card-text" style="font-size: 1.5rem; font-weight: bold; color: #dc3545;"><?php echo $pendingSalaries; ?></p>
                </div>
            </div>
            
            <div class="card bg-light">
                <div class="card-body text-center">
                    <a href="<?php echo SITE_URL; ?>/admin/salary-payments.php" class="btn btn-primary">
                        <i class="fas fa-money-check"></i> Manage Salary Payments
                    </a>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Department Distribution -->
    <div class="dashboard-card mt-3">
        <h2>Student Distribution by Department</h2>
        <div class="table-container">
            <table>
                <thead>
                    <tr>
                        <th>Department</th>
                        <th>Students</th>
                    </tr>
                </thead>
                <tbody>
                    <?php 
                    $grandTotal = 0;
                    foreach (DEPARTMENTS as $code => $name): ?>
                        <tr>
                            <td><?php echo $name; ?></td>
                            <td><?php echo isset($departmentStats[$code]) ? $departmentStats[$code] : 0; ?></td>
                        </tr>
                        <?php $grandTotal += isset($departmentStats[$code]) ? $departmentStats[$code] : 0; ?>
                    <?php endforeach; ?>
                    <tr style="font-weight: bold; background: #f0f0f0;">
                        <td>Total</td>
                        <td><?php echo $grandTotal; ?></td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
    
    <!-- Leave Requests Section -->
    <div class="dashboard-card mt-3">
        <div class="flex" style="justify-content: space-between; align-items: center;">
            <h2><i class="fas fa-calendar-alt"></i> Pending Leave Requests</h2>
            <div>
                <a href="<?php echo SITE_URL; ?>/admin/leave-requests.php" class="btn btn-sm btn-info">
                    <i class="fas fa-user-tie"></i> Teacher Leaves
                </a>
                <a href="<?php echo SITE_URL; ?>/admin/student-leaves.php" class="btn btn-sm btn-info">
                    <i class="fas fa-user-graduate"></i> Student Leaves
                </a>
            </div>
        </div>
        
        <?php
        // Get pending teacher leave requests
        $teacherLeaveQuery = "
            SELECT lr.*, t.name as teacher_name, d.name as department_name, t.user_id
            FROM leave_requests lr
            JOIN teachers t ON lr.teacher_id = t.id
            JOIN departments d ON t.department_id = d.id
            WHERE lr.status = 'pending'
            ORDER BY lr.start_date ASC
            LIMIT 5
        ";
        $teacherLeaveResult = $db->query($teacherLeaveQuery);
        $teacherLeaves = [];
        
        if ($teacherLeaveResult && $teacherLeaveResult->num_rows > 0) {
            while ($row = $teacherLeaveResult->fetch_assoc()) {
                $teacherLeaves[] = $row;
            }
        }

        // Get pending student leave requests
        $studentLeaveQuery = "
            SELECT sl.*, s.name as student_name, s.user_id,
                   c.semester
            FROM student_leaves sl
            JOIN students s ON sl.student_id = s.id
            LEFT JOIN student_classes sc ON s.id = sc.student_id
            LEFT JOIN classes c ON sc.class_id = c.id
            WHERE sl.status = 'pending'
            ORDER BY sl.start_date ASC
            LIMIT 5
        ";
        $studentLeaveResult = $db->query($studentLeaveQuery);
        $studentLeaves = [];
        
        if ($studentLeaveResult && $studentLeaveResult->num_rows > 0) {
            while ($row = $studentLeaveResult->fetch_assoc()) {
                $studentLeaves[] = $row;
            }
        }
        ?>
        
        <?php if (empty($teacherLeaves) && empty($studentLeaves)): ?>
            <div class="alert alert-info mt-3">
                <i class="fas fa-info-circle"></i> No pending leave requests at this time.
            </div>
        <?php else: ?>
            <!-- Teacher Leave Requests -->
            <?php if (!empty($teacherLeaves)): ?>
                <h4 class="mt-3">Teacher Leave Requests</h4>
                <div class="table-container">
                    <table>
                        <thead>
                            <tr>
                                <th>Teacher</th>
                                <th>Department</th>
                                <th>Duration</th>
                                <th>Days</th>
                                <th>Reason</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($teacherLeaves as $leave): ?>
                                <?php 
                                $startDate = new DateTime($leave['start_date']);
                                $endDate = new DateTime($leave['end_date']);
                                $interval = $startDate->diff($endDate);
                                $days = $interval->days + 1;
                                ?>
                                <tr>
                                    <td>
                                        <a href="<?php echo SITE_URL; ?>/admin/view-teacher.php?id=<?php echo $leave['teacher_id']; ?>">
                                            <?php echo $leave['teacher_name']; ?> (<?php echo $leave['user_id']; ?>)
                                        </a>
                                    </td>
                                    <td><?php echo $leave['department_name']; ?></td>
                                    <td>
                                        <?php echo date('M d', strtotime($leave['start_date'])); ?> - 
                                        <?php echo date('M d, Y', strtotime($leave['end_date'])); ?>
                                    </td>
                                    <td><?php echo $days; ?> days</td>
                                    <td><?php echo $leave['reason']; ?></td>
                                    <td>
                                        <div class="btn-group">
                                            <a href="<?php echo SITE_URL; ?>/admin/leave-requests.php?action=approve&id=<?php echo $leave['id']; ?>" 
                                               class="btn btn-sm btn-success" 
                                               onclick="return confirm('Are you sure you want to approve this leave request?');">
                                                <i class="fas fa-check"></i>
                                            </a>
                                            <a href="<?php echo SITE_URL; ?>/admin/leave-requests.php?action=reject&id=<?php echo $leave['id']; ?>" 
                                               class="btn btn-sm btn-danger" 
                                               onclick="return confirm('Are you sure you want to reject this leave request?');">
                                                <i class="fas fa-times"></i>
                                            </a>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>

            <!-- Student Leave Requests -->
            <?php if (!empty($studentLeaves)): ?>
                <h4 class="mt-4">Student Leave Requests</h4>
                <div class="table-container">
                    <table>
                        <thead>
                            <tr>
                                <th>Student</th>
                                <th>Semester</th>
                                <th>Duration</th>
                                <th>Days</th>
                                <th>Reason</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($studentLeaves as $leave): ?>
                                <?php 
                                $startDate = new DateTime($leave['start_date']);
                                $endDate = new DateTime($leave['end_date']);
                                $interval = $startDate->diff($endDate);
                                $days = $interval->days + 1;
                                ?>
                                <tr>
                                    <td>
                                        <a href="<?php echo SITE_URL; ?>/admin/view-student.php?id=<?php echo $leave['student_id']; ?>">
                                            <?php echo $leave['student_name']; ?> (<?php echo $leave['user_id']; ?>)
                                        </a>
                                    </td>
                                    <td>Semester <?php echo $leave['semester']; ?></td>
                                    <td>
                                        <?php echo date('M d', strtotime($leave['start_date'])); ?> - 
                                        <?php echo date('M d, Y', strtotime($leave['end_date'])); ?>
                                    </td>
                                    <td><?php echo $days; ?> days</td>
                                    <td><?php echo $leave['reason']; ?></td>
                                    <td>
                                        <div class="btn-group">
                                            <a href="<?php echo SITE_URL; ?>/admin/student-leaves.php?action=approve&id=<?php echo $leave['id']; ?>" 
                                               class="btn btn-sm btn-success" 
                                               onclick="return confirm('Are you sure you want to approve this leave request?');">
                                                <i class="fas fa-check"></i>
                                            </a>
                                            <a href="<?php echo SITE_URL; ?>/admin/student-leaves.php?action=reject&id=<?php echo $leave['id']; ?>" 
                                               class="btn btn-sm btn-danger" 
                                               onclick="return confirm('Are you sure you want to reject this leave request?');">
                                                <i class="fas fa-times"></i>
                                            </a>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        <?php endif; ?>
    </div>
    
    <!-- Quick Actions -->
    <div class="dashboard-card mt-3">
        <h2>Quick Actions</h2>
        <div class="grid" style="grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 1rem;">
            <a href="<?php echo SITE_URL; ?>/admin/add-student.php" class="btn btn-primary">Add New Student</a>
            <a href="<?php echo SITE_URL; ?>/admin/add-teacher.php" class="btn btn-success">Add New Teacher</a>
            <a href="<?php echo SITE_URL; ?>/admin/add-subject.php" class="btn btn-warning">Add New Subject</a>
            <a href="<?php echo SITE_URL; ?>/admin/manage-fees.php" class="btn btn-info">Manage Fees</a>
            <a href="<?php echo SITE_URL; ?>/admin/manage-attendance.php" class="btn btn-secondary">Manage Attendance</a>
            <a href="<?php echo SITE_URL; ?>/admin/send-notifications.php" class="btn btn-danger"><i class="fas fa-bell"></i> Send Notifications</a>
            <a href="<?php echo SITE_URL; ?>/admin/reports.php" class="btn btn-dark">Generate Reports</a>
        </div>
    </div>
    
    <!-- Recent Activities -->
    <div class="dashboard-card mt-3">
        <h2>Recent Activities</h2>
        <div class="table-container">
            <table>
                <thead>
                    <tr>
                        <th>User</th>
                        <th>Action</th>
                        <th>Details</th>
                        <th>Time</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($recentActivities)): ?>
                        <tr>
                            <td colspan="4" class="text-center">No recent activities.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($recentActivities as $activity): ?>
                            <tr>
                                <td>
                                    <span class="badge badge-<?php 
                                        echo $activity['role'] === 'admin' ? 'danger' : 
                                            ($activity['role'] === 'teacher' ? 'success' : 'primary'); 
                                    ?>">
                                        <?php echo $activity['user_id']; ?>
                                    </span>
                                </td>
                                <td><?php echo $activity['action']; ?></td>
                                <td><?php echo $activity['details']; ?></td>
                                <td><?php echo date('M d, Y H:i', strtotime($activity['created_at'])); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php include_once '../includes/footer.php'; ?> 