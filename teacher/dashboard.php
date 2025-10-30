<?php
$pageTitle = 'Teacher Dashboard';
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
    SELECT t.*, u.status, u.created_at as registration_date 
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

// Get attendance summary
$stmt = $db->prepare("
    SELECT COUNT(*) as total_days,
    SUM(CASE WHEN status = 'present' THEN 1 ELSE 0 END) as present_days
    FROM attendance
    WHERE user_id = ?
");
$stmt->bind_param("s", $_SESSION['user_id']);
$stmt->execute();
$attendanceResult = $stmt->get_result();
$attendance = $attendanceResult->fetch_assoc();

// Calculate attendance percentage
$attendancePercentage = 0;
if ($attendance['total_days'] > 0) {
    $attendancePercentage = ($attendance['present_days'] / $attendance['total_days']) * 100;
}

// Get assigned subjects
$stmt = $db->prepare("
    SELECT s.id, s.name, s.department_id, d.name as department_name,
           c.id as class_id, c.name as class_name, c.semester, c.section,
           ts.academic_year,
           (SELECT COUNT(*) FROM student_classes sc 
            WHERE sc.class_id = ts.class_id 
            AND sc.academic_year = ts.academic_year) as total_students
    FROM subjects s
    JOIN teacher_subjects ts ON s.id = ts.subject_id
    JOIN classes c ON ts.class_id = c.id
    LEFT JOIN departments d ON s.department_id = d.id
    WHERE ts.teacher_id = ?
    ORDER BY s.department_id, s.name, c.semester
");
$stmt->bind_param("i", $teacher['id']);
$stmt->execute();
$subjectsResult = $stmt->get_result();
$subjects = [];

while ($row = $subjectsResult->fetch_assoc()) {
    $subjects[] = $row;
}

// Get pending leave requests
$stmt = $db->prepare("
    SELECT * FROM leave_requests 
    WHERE teacher_id = ? AND status = 'pending'
    ORDER BY start_date
");
$stmt->bind_param("i", $teacher['id']);
$stmt->execute();
$leaveResult = $stmt->get_result();
$leaveRequests = [];

while ($row = $leaveResult->fetch_assoc()) {
    $leaveRequests[] = $row;
}

// Get recent notifications
$notifications = getUserNotifications($_SESSION['user_id'], 5);

// Include header
$relativePath = '../';
include_once '../includes/header.php';
?>

<div class="dashboard">
    <h1>Welcome, <?php echo $teacher['name']; ?>!</h1>
    <p>Teacher ID: <strong><?php echo $teacher['user_id']; ?></strong> <?php if (!empty($teacher['teacher_id'])): ?>| Login ID: <strong><?php echo $teacher['teacher_id']; ?></strong><?php endif; ?> | Department: <strong><?php echo getDepartmentName($teacher['department_id']); ?></strong> | Joined: <strong><?php echo date('M d, Y', strtotime($teacher['joining_date'])); ?></strong></p>
    
    <!-- Overview Stats -->
    <div class="dashboard-stats mt-3">
        <div class="stat-card">
            <i class="fas fa-user" style="font-size: 2rem; color: #17a2b8;"></i>
            <div class="stat-value">Profile</div>
            <div class="stat-label">View/Edit Profile</div>
            <a href="<?php echo SITE_URL; ?>/teacher/profile.php" class="btn btn-sm btn-info mt-3">Manage Profile</a>
        </div>

        <div class="stat-card">
            <i class="fas fa-book" style="font-size: 2rem; color: #007bff;"></i>
            <div class="stat-value"><?php echo count($subjects); ?></div>
            <div class="stat-label">Assigned Subjects</div>
            <a href="<?php echo SITE_URL; ?>/teacher/students.php" class="btn btn-sm btn-primary mt-3">View Students</a>
        </div>
        
        <div class="stat-card">
            <i class="fas fa-calendar-check" style="font-size: 2rem; color: #28a745;"></i>
            <div class="stat-value"><?php echo number_format($attendancePercentage, 1); ?>%</div>
            <div class="stat-label">My Attendance</div>
            <a href="<?php echo SITE_URL; ?>/teacher/attendance.php" class="btn btn-sm btn-success mt-3">View Details</a>
        </div>

        <div class="stat-card">
            <i class="fas fa-user-check" style="font-size: 2rem; color: #6610f2;"></i>
            <div class="stat-value">Students</div>
            <div class="stat-label">Mark Attendance</div>
            <a href="<?php echo SITE_URL; ?>/teacher/manage-attendance.php" class="btn btn-sm btn-purple mt-3">Manage Attendance</a>
        </div>

        <div class="stat-card">
            <i class="fas fa-graduation-cap" style="font-size: 2rem; color: #fd7e14;"></i>
            <div class="stat-value">Results</div>
            <div class="stat-label">Manage Marks</div>
            <a href="<?php echo SITE_URL; ?>/teacher/manage-marks.php" class="btn btn-sm btn-orange mt-3">Manage Results</a>
        </div>
        
        <div class="stat-card">
            <i class="fas fa-calendar-alt" style="font-size: 2rem; color: #ffc107;"></i>
            <div class="stat-value"><?php echo count($leaveRequests); ?></div>
            <div class="stat-label">Pending Leaves</div>
            <a href="<?php echo SITE_URL; ?>/teacher/leave-request.php" class="btn btn-sm btn-warning mt-3">Apply Leave</a>
        </div>
        
        <div class="stat-card">
            <i class="fas fa-bell" style="font-size: 2rem; color: #dc3545;"></i>
            <div class="stat-value">Notify</div>
            <div class="stat-label">Send Messages</div>
            <a href="<?php echo SITE_URL; ?>/teacher/send-notifications.php" class="btn btn-sm btn-danger mt-3">Send Notifications</a>
        </div>
        
        <div class="stat-card">
            <i class="fas fa-money-bill-wave" style="font-size: 2rem; color: #6f42c1;"></i>
            <div class="stat-value">₹<?php echo number_format($teacher['salary'], 2); ?></div>
            <div class="stat-label">Monthly Salary</div>
            <a href="<?php echo SITE_URL; ?>/teacher/salary.php" class="btn btn-sm btn-info mt-3">Salary Details</a>
        </div>
    </div>
    
    <!-- Assigned Subjects -->
    <div class="dashboard-card mt-3">
        <h3><i class="fas fa-book"></i> Assigned Subjects</h3>
        
        <?php if (empty($subjects)): ?>
            <p class="text-center">No subjects assigned yet.</p>
        <?php else: ?>
            <div class="table-container">
                <table class="table table-striped">
                    <thead>
                        <tr>
                            <th>Subject Name</th>
                            <th>Department</th>
                            <th>Class</th>
                            <th>Semester</th>
                            <th>Section</th>
                            <th>Academic Year</th>
                            <th>Students</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($subjects as $subject): ?>
                            <tr>
                                <td><?php echo $subject['name']; ?></td>
                                <td><?php echo $subject['department_name'] ?? getDepartmentName($subject['department_id']); ?></td>
                                <td><?php echo $subject['class_name']; ?></td>
                                <td><?php echo $subject['semester']; ?></td>
                                <td><?php echo $subject['section']; ?></td>
                                <td><?php echo $subject['academic_year']; ?></td>
                                <td><?php echo $subject['total_students']; ?></td>
                                <td>
                                    <a href="<?php echo SITE_URL; ?>/teacher/manage-attendance.php?subject_id=<?php echo $subject['id']; ?>&class_id=<?php echo $subject['class_id']; ?>" 
                                       class="btn btn-sm btn-info">
                                        <i class="fas fa-calendar-check"></i> Attendance
                                    </a>
                                    <a href="<?php echo SITE_URL; ?>/teacher/manage-marks.php?subject_id=<?php echo $subject['id']; ?>&class_id=<?php echo $subject['class_id']; ?>" 
                                       class="btn btn-sm btn-success">
                                        <i class="fas fa-star"></i> Marks
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
    
    <!-- Attendance Summary -->
    <div class="dashboard-card mt-3">
        <h3><i class="fas fa-calendar-check"></i> Attendance Summary</h3>
        
        <div class="grid" style="grid-template-columns: repeat(3, 1fr); gap: 1rem;">
            <div style="text-align: center;">
                <h4><?php echo $attendance['total_days'] ?: 0; ?></h4>
                <p>Total Days</p>
            </div>
            
            <div style="text-align: center;">
                <h4><?php echo $attendance['present_days'] ?: 0; ?></h4>
                <p>Present Days</p>
            </div>
            
            <div style="text-align: center;">
                <h4><?php echo $attendance['total_days'] - $attendance['present_days']; ?></h4>
                <p>Absent Days</p>
            </div>
        </div>
        
        <div class="progress mt-3" style="height: 25px; background-color: #f5f5f5; border-radius: 5px; overflow: hidden;">
            <div class="progress-bar" role="progressbar" style="width: <?php echo $attendancePercentage; ?>%; background-color: <?php echo $attendancePercentage >= 75 ? '#28a745' : ($attendancePercentage >= 60 ? '#ffc107' : '#dc3545'); ?>; height: 100%; text-align: center; line-height: 25px; color: white; font-weight: bold;">
                <?php echo number_format($attendancePercentage, 1); ?>%
            </div>
        </div>
        
        <div class="text-center mt-3">
            <a href="<?php echo SITE_URL; ?>/teacher/attendance.php" class="btn btn-primary">View Full Attendance</a>
        </div>
    </div>
    
    <!-- Pending Leave Requests -->
    <?php if (!empty($leaveRequests)): ?>
        <div class="dashboard-card mt-3">
            <h3><i class="fas fa-calendar-alt"></i> Pending Leave Requests</h3>
            
            <div class="table-container">
                <table>
                    <thead>
                        <tr>
                            <th>Start Date</th>
                            <th>End Date</th>
                            <th>Duration</th>
                            <th>Reason</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($leaveRequests as $leave): ?>
                            <tr>
                                <td><?php echo date('M d, Y', strtotime($leave['start_date'])); ?></td>
                                <td><?php echo date('M d, Y', strtotime($leave['end_date'])); ?></td>
                                <td>
                                    <?php 
                                    $start = new DateTime($leave['start_date']);
                                    $end = new DateTime($leave['end_date']);
                                    $interval = $start->diff($end);
                                    echo $interval->days + 1; ?> days
                                </td>
                                <td><?php echo $leave['reason']; ?></td>
                                <td>
                                    <span class="badge badge-warning">Pending</span>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endif; ?>
    
    <!-- Recent Notifications -->
    <div class="dashboard-card mt-3">
        <h3><i class="fas fa-bell"></i> Recent Notifications</h3>
        
        <?php if (empty($notifications)): ?>
            <p class="text-center">No notifications available.</p>
        <?php else: ?>
            <div class="list-group">
                <?php foreach ($notifications as $notification): ?>
                    <div class="list-group-item" style="margin-bottom: 10px; padding: 15px; border-radius: 5px; border: 1px solid #ddd; background-color: <?php echo $notification['is_read'] ? '#fff' : '#f8f9fa'; ?>;">
                        <div class="flex" style="justify-content: space-between; align-items: center;">
                            <div>
                                <h4 style="margin: 0;">
                                    <?php if (!$notification['is_read']): ?>
                                        <span class="badge badge-primary" style="background-color: #007bff; color: white; padding: 5px; border-radius: 5px; font-size: 12px; margin-right: 10px;">New</span>
                                    <?php endif; ?>
                                    <?php echo ucfirst($notification['type']); ?>
                                </h4>
                                <p style="margin: 5px 0 0 0;"><?php echo $notification['message']; ?></p>
                                <small style="color: #6c757d;"><?php echo date('M d, Y H:i', strtotime($notification['created_at'])); ?></small>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
            
            <div class="text-center mt-3">
                <a href="<?php echo SITE_URL; ?>/notifications.php" class="btn btn-primary">View All Notifications</a>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php include_once '../includes/footer.php'; ?> 