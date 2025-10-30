<?php
$pageTitle = 'View Teacher';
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
if (!isset($_GET['id']) || empty($_GET['id'])) {
    setFlashMessage('danger', 'Teacher ID is required.');
    redirect(SITE_URL . '/admin/manage-teachers.php');
}

$teacherId = (int)$_GET['id'];

// Get teacher details with department name
$stmt = $db->prepare("
    SELECT t.*, u.status, u.email as user_email, u.created_at as registration_date,
           d.name as department_name, d.code as department_code
    FROM teachers t
    JOIN users u ON t.user_id = u.user_id
    LEFT JOIN departments d ON t.department_id = d.id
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

// Get assigned subjects
$stmt = $db->prepare("
    SELECT s.*, d.name as department_name 
    FROM subjects s
    JOIN teacher_subjects ts ON s.id = ts.subject_id
    JOIN departments d ON s.department_id = d.id
    WHERE ts.teacher_id = ?
");
$stmt->bind_param("i", $teacherId);
$stmt->execute();
$subjectsResult = $stmt->get_result();
$subjects = [];

while ($row = $subjectsResult->fetch_assoc()) {
    $subjects[] = $row;
}

// Get leave requests
$stmt = $db->prepare("
    SELECT lr.*, 
           DATE_FORMAT(lr.start_date, '%M %d, %Y') as formatted_start_date,
           DATE_FORMAT(lr.end_date, '%M %d, %Y') as formatted_end_date,
           DATE_FORMAT(lr.created_at, '%M %d, %Y %h:%i %p') as formatted_applied_at,
           DATEDIFF(lr.end_date, lr.start_date) + 1 as duration
    FROM leave_requests lr
    WHERE lr.teacher_id = ?
    ORDER BY lr.created_at DESC
    LIMIT 5
");
$stmt->bind_param("i", $teacherId);
$stmt->execute();
$leaveRequests = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

// Get salary payments
$stmt = $db->prepare("
    SELECT sp.*, 
           DATE_FORMAT(sp.payment_date, '%M %d, %Y') as formatted_payment_date,
           DATE_FORMAT(sp.payment_month, '%M %Y') as formatted_month,
           sp.payment_status,
           sp.payment_method,
           sp.amount
    FROM salary_payments sp
    WHERE sp.teacher_id = ?
    ORDER BY sp.payment_month DESC, sp.payment_date DESC
    LIMIT 5
");
$stmt->bind_param("i", $teacherId);
$stmt->execute();
$salaryPayments = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

// Calculate attendance percentage
$stmt = $db->prepare("
    SELECT 
        COUNT(CASE WHEN status = 'present' THEN 1 END) as present_count,
        COUNT(*) as total_count
    FROM attendance
    WHERE user_id = ? AND date >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)
");
$stmt->bind_param("s", $teacher['user_id']);
$stmt->execute();
$attendanceResult = $stmt->get_result()->fetch_assoc();
$attendancePercentage = $attendanceResult['total_count'] > 0 
    ? round(($attendanceResult['present_count'] / $attendanceResult['total_count']) * 100, 1)
    : 0;

// Include header
$relativePath = '../';
include_once '../includes/header.php';
?>

<div class="dashboard">
    <div class="flex" style="justify-content: space-between; align-items: center;">
        <h1>Teacher Details</h1>
        <div>
            <a href="<?php echo SITE_URL; ?>/admin/edit-teacher.php?id=<?php echo $teacherId; ?>" class="btn btn-primary mr-2">
                <i class="fas fa-edit"></i> Edit
            </a>
            <a href="<?php echo SITE_URL; ?>/admin/assign-subjects-to-teacher.php?teacher_id=<?php echo $teacherId; ?>" class="btn btn-success mr-2">
                <i class="fas fa-book"></i> Assign Subjects
            </a>
            <a href="<?php echo SITE_URL; ?>/admin/manage-teachers.php" class="btn btn-secondary">
                <i class="fas fa-arrow-left"></i> Back to Teachers
            </a>
        </div>
    </div>
    
    <div class="row mt-4">
        <!-- Teacher Profile Card -->
        <div class="col-md-4">
            <div class="card">
                <div class="card-body text-center">
                    <?php if (!empty($teacher['profile_photo'])): ?>
                        <img src="<?php echo SITE_URL . '/assets/images/profile_photos/' . $teacher['profile_photo']; ?>" 
                             alt="<?php echo $teacher['name']; ?>" 
                             class="img-fluid rounded-circle mb-3" 
                             style="width: 150px; height: 150px; object-fit: cover;">
                    <?php else: ?>
                        <img src="<?php echo SITE_URL; ?>/assets/images/profile_photos/default.png" 
                             alt="Default Profile" 
                             class="img-fluid rounded-circle mb-3" 
                             style="width: 150px; height: 150px; object-fit: cover;">
                    <?php endif; ?>
                    
                    <h3><?php echo $teacher['name']; ?></h3>
                    <p class="text-muted"><?php echo $teacher['user_id']; ?></p>
                    
                    <span class="badge badge-<?php echo $teacher['status'] === 'active' ? 'success' : 'danger'; ?>">
                        <?php echo ucfirst($teacher['status']); ?>
                    </span>
                    
                    <div class="mt-3">
                        <p><strong>Department:</strong> <?php echo $teacher['department_name']; ?></p>
                        <p><strong>Joining Date:</strong> <?php echo date('M d, Y', strtotime($teacher['joining_date'])); ?></p>
                        <p><strong>Monthly Salary:</strong> ₹<?php echo number_format($teacher['salary'], 2); ?></p>
                    </div>
                </div>
            </div>
            
            <!-- Quick Stats -->
            <div class="card mt-3">
                <div class="card-body">
                    <h5 class="card-title">Quick Stats</h5>
                    <div class="row text-center">
                        <div class="col-4">
                            <h4><?php echo count($leaveRequests); ?></h4>
                            <small class="text-muted">Leave Requests</small>
                        </div>
                        <div class="col-4">
                            <h4><?php echo $attendancePercentage; ?>%</h4>
                            <small class="text-muted">Attendance</small>
                        </div>
                        <div class="col-4">
                            <h4><?php echo count($salaryPayments); ?></h4>
                            <small class="text-muted">Salary Payments</small>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Teacher Details -->
        <div class="col-md-8">
            <div class="card">
                <div class="card-body">
                    <h5 class="card-title">Contact Information</h5>
                    <div class="row">
                        <div class="col-md-6">
                            <p><strong>Email:</strong> <?php echo $teacher['user_email']; ?></p>
                            <p><strong>Phone:</strong> <?php echo $teacher['phone']; ?></p>
                            <p><strong>Gender:</strong> <?php echo ucfirst($teacher['gender']); ?></p>
                        </div>
                        <div class="col-md-6">
                            <p><strong>Date of Birth:</strong> <?php echo isset($teacher['dob']) && !empty($teacher['dob']) ? date('M d, Y', strtotime($teacher['dob'])) : 'Not specified'; ?></p>
                            <p><strong>Registration Date:</strong> <?php echo date('M d, Y', strtotime($teacher['registration_date'])); ?></p>
                            <?php if (!empty($teacher['address'])): ?>
                                <p><strong>Address:</strong> <?php echo nl2br($teacher['address']); ?></p>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Attendance Details -->
            <div class="card mt-3">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <h5 class="mb-0">Attendance Details</h5>
                    <a href="<?php echo SITE_URL; ?>/admin/manage-attendance.php?role=teacher&department=<?php echo $teacher['department_code']; ?>" 
                       class="btn btn-sm btn-primary">
                        <i class="fas fa-calendar-check"></i> View All Attendance
                    </a>
                </div>
                <div class="card-body">
                    <?php
                    // Get current month and year
                    $currentMonth = date('m');
                    $currentYear = date('Y');
                    
                    // Get attendance for current month
                    $stmt = $db->prepare("
                        SELECT 
                            DATE_FORMAT(date, '%d') as day,
                            status,
                            DATE_FORMAT(date, '%Y-%m-%d') as full_date
                        FROM attendance 
                        WHERE user_id = ? 
                        AND MONTH(date) = ? 
                        AND YEAR(date) = ?
                        AND role = 'teacher'
                        ORDER BY date DESC
                    ");
                    $stmt->bind_param("sii", $teacher['user_id'], $currentMonth, $currentYear);
                    $stmt->execute();
                    $monthlyAttendance = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
                    
                    // Calculate total working days in the current month (excluding weekends and future dates)
                    $daysInMonth = cal_days_in_month(CAL_GREGORIAN, $currentMonth, $currentYear);
                    $workingDays = 0;
                    $today = date('Y-m-d');
                    
                    for ($day = 1; $day <= $daysInMonth; $day++) {
                        $date = sprintf('%04d-%02d-%02d', $currentYear, $currentMonth, $day);
                        $dayOfWeek = date('N', strtotime($date)); // 1 (Monday) to 7 (Sunday)
                        
                        // Count only weekdays (Monday to Friday) and exclude future dates
                        if ($dayOfWeek <= 5 && $date <= $today) {
                            $workingDays++;
                        }
                    }
                    
                    // Calculate monthly stats
                    $totalDays = $workingDays; // Total working days in the month (excluding weekends and future dates)
                    $presentDays = count(array_filter($monthlyAttendance, function($a) { return $a['status'] === 'present'; }));
                    $absentDays = count(array_filter($monthlyAttendance, function($a) { return $a['status'] === 'absent'; }));
                    $monthlyPercentage = $totalDays > 0 ? round(($presentDays / $totalDays) * 100, 1) : 0;
                    ?>
                    
                    <div class="row mb-3">
                        <div class="col-md-3">
                            <div class="text-center">
                                <h4><?php echo $totalDays; ?></h4>
                                <small class="text-muted">Total Days</small>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="text-center">
                                <h4 class="text-success"><?php echo $presentDays; ?></h4>
                                <small class="text-muted">Present Days</small>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="text-center">
                                <h4 class="text-danger"><?php echo $absentDays; ?></h4>
                                <small class="text-muted">Absent Days</small>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="text-center">
                                <h4><?php echo $monthlyPercentage; ?>%</h4>
                                <small class="text-muted">Attendance %</small>
                            </div>
                        </div>
                    </div>

                    <?php if (empty($monthlyAttendance)): ?>
                        <div class="alert alert-info">
                            No attendance records found for this month.
                        </div>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="table table-bordered">
                                <thead>
                                    <tr>
                                        <th>Date</th>
                                        <th>Status</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($monthlyAttendance as $record): ?>
                                        <tr>
                                            <td><?php echo date('d M Y', strtotime($record['full_date'])); ?></td>
                                            <td>
                                                <span class="badge badge-<?php echo $record['status'] === 'present' ? 'success' : 'danger'; ?>">
                                                    <?php echo ucfirst($record['status']); ?>
                                                </span>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
            
            <!-- Leave Requests -->
            <div class="card mt-3">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <h5 class="mb-0">Recent Leave Requests</h5>
                    <a href="<?php echo SITE_URL; ?>/admin/teacher-leaves.php?teacher_id=<?php echo $teacherId; ?>" class="btn btn-sm btn-primary" style="text-decoration: none;">
                        <i class="fas fa-list"></i> View All Requests
                    </a>
                </div>
                <div class="card-body">
                    <?php if (empty($leaveRequests)): ?>
                        <p class="text-muted">No leave requests found.</p>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="table table-hover">
                                <thead>
                                    <tr>
                                        <th>Start Date</th>
                                        <th>End Date</th>
                                        <th>Duration</th>
                                        <th>Reason</th>
                                        <th>Status</th>
                                        <th>Applied On</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($leaveRequests as $request): ?>
                                        <tr>
                                            <td><?php echo $request['formatted_start_date']; ?></td>
                                            <td><?php echo $request['formatted_end_date']; ?></td>
                                            <td><?php echo $request['duration']; ?> days</td>
                                            <td>
                                                <span class="text-truncate d-inline-block" style="max-width: 200px;" 
                                                      title="<?php echo htmlspecialchars($request['reason']); ?>">
                                                    <?php echo htmlspecialchars($request['reason']); ?>
                                                </span>
                                            </td>
                                            <td>
                                                <span class="badge badge-<?php 
                                                    echo $request['status'] === 'approved' ? 'success' : 
                                                        ($request['status'] === 'rejected' ? 'danger' : 'warning'); 
                                                ?>">
                                                    <?php echo ucfirst($request['status']); ?>
                                                </span>
                                            </td>
                                            <td><?php echo $request['formatted_applied_at']; ?></td>
                                            <td>
                                                <?php if ($request['status'] === 'pending'): ?>
                                                    <a href="<?php echo SITE_URL; ?>/admin/process-leave.php?id=<?php echo $request['id']; ?>&action=approve" 
                                                       class="btn btn-sm btn-success" 
                                                       onclick="return confirm('Are you sure you want to approve this leave request?')">
                                                        <i class="fas fa-check"></i>
                                                    </a>
                                                    <a href="<?php echo SITE_URL; ?>/admin/process-leave.php?id=<?php echo $request['id']; ?>&action=reject" 
                                                       class="btn btn-sm btn-danger" 
                                                       onclick="return confirm('Are you sure you want to reject this leave request?')">
                                                        <i class="fas fa-times"></i>
                                                    </a>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
            
            <!-- Salary Payments -->
            <div class="card mt-3">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <h5 class="mb-0">Recent Salary Payments</h5>
                    <div>
                        <a href="<?php echo SITE_URL; ?>/admin/add-salary-payment.php?teacher_id=<?php echo $teacherId; ?>" class="btn btn-sm btn-success mr-2" style="text-decoration: none;">
                            <i class="fas fa-plus"></i> Add Payment
                        </a>
                        <a href="<?php echo SITE_URL; ?>/admin/teacher-salary.php?teacher_id=<?php echo $teacherId; ?>" class="btn btn-sm btn-primary" style="text-decoration: none;">
                            <i class="fas fa-list"></i> View All Payments
                        </a>
                    </div>
                </div>
                <div class="card-body">
                    <?php if (empty($salaryPayments)): ?>
                        <p class="text-muted">No salary payments found.</p>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="table table-hover">
                                <thead>
                                    <tr>
                                        <th>Payment Date</th>
                                        <th>Amount</th>
                                        <th>Month</th>
                                        <th>Payment Method</th>
                                        <th>Status</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($salaryPayments as $payment): ?>
                                        <tr>
                                            <td><?php echo $payment['formatted_payment_date']; ?></td>
                                            <td>₹<?php echo number_format($payment['amount'], 2); ?></td>
                                            <td><?php echo $payment['formatted_month']; ?></td>
                                            <td><?php echo ucwords(str_replace('_', ' ', $payment['payment_method'])); ?></td>
                                            <td>
                                                <span class="badge badge-<?php echo $payment['payment_status'] === 'paid' ? 'success' : 'warning'; ?>">
                                                    <?php echo ucfirst($payment['payment_status']); ?>
                                                </span>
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
    </div>
</div>

<?php include_once '../includes/footer.php'; ?> 