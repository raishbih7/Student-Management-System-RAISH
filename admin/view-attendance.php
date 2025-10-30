<?php
$pageTitle = 'View Attendance Details';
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

// Validate required parameters
if (!isset($_GET['user_id']) || !isset($_GET['role']) || !in_array($_GET['role'], ['student', 'teacher'])) {
    setFlashMessage('danger', 'Invalid request parameters.');
    redirect(SITE_URL . '/admin/manage-attendance.php');
}

$userId = (int)$_GET['user_id'];
$role = $_GET['role'];
$month = isset($_GET['month']) ? (int)$_GET['month'] : (int)date('m');
$year = isset($_GET['year']) ? (int)$_GET['year'] : (int)date('Y');

// Validate month and year
if ($month < 1 || $month > 12) {
    $month = (int)date('m');
}
if ($year < 2000 || $year > 2100) {
    $year = (int)date('Y');
}

// Get user details
$userQuery = '';
if ($role === 'student') {
    $userQuery = "
        SELECT s.id, s.user_id, s.name, c.department_id, c.semester 
        FROM students s
        JOIN users u ON s.user_id = u.user_id
        JOIN student_classes sc ON s.id = sc.student_id
        JOIN classes c ON sc.class_id = c.id
        WHERE s.user_id = ? AND u.status = 'active'
    ";
} else {
    $userQuery = "
        SELECT t.id, t.user_id, t.name, t.department_id
        FROM teachers t
        JOIN users u ON t.user_id = u.user_id
        WHERE t.user_id = ? AND u.status = 'active'
    ";
}

$stmt = $db->prepare($userQuery);
$stmt->bind_param("i", $userId);
$stmt->execute();
$userResult = $stmt->get_result();
$user = $userResult->fetch_assoc();

if (!$user) {
    setFlashMessage('danger', 'User not found or inactive.');
    redirect(SITE_URL . '/admin/manage-attendance.php');
}

// Get attendance for the month
$attendanceQuery = "
    SELECT a.date, a.status, a.remarks, a.created_at
    FROM attendance a
    WHERE a.user_id = ? 
    AND MONTH(a.date) = ? 
    AND YEAR(a.date) = ? 
    AND a.role = ?
    ORDER BY a.date ASC
";
$stmt = $db->prepare($attendanceQuery);
$stmt->bind_param("iiis", $userId, $month, $year, $role);
$stmt->execute();
$attendanceResult = $stmt->get_result();
$attendance = [];

while ($row = $attendanceResult->fetch_assoc()) {
    $attendance[$row['date']] = [
        'status' => $row['status'],
        'remarks' => $row['remarks'],
        'created_at' => $row['created_at']
    ];
}

// Calculate statistics
$totalDays = 0;
$presentDays = 0;
$lateDays = 0;
$absentDays = 0;
$markedDays = 0;

// Count marked attendance days
foreach ($attendance as $date => $record) {
    $markedDays++;
    switch ($record['status']) {
        case 'present':
            $presentDays++;
            break;
        case 'late':
            $lateDays++;
            break;
        case 'absent':
            $absentDays++;
            break;
    }
}

// Calculate total working days in the month (excluding weekends and future dates)
$daysInMonth = cal_days_in_month(CAL_GREGORIAN, $month, $year);
$workingDays = 0;
$today = date('Y-m-d');

for ($day = 1; $day <= $daysInMonth; $day++) {
    $date = sprintf('%04d-%02d-%02d', $year, $month, $day);
    $dayOfWeek = date('N', strtotime($date)); // 1 (Monday) to 7 (Sunday)
    
    // Count only weekdays (Monday to Friday) and exclude future dates
    if ($dayOfWeek <= 5 && $date <= $today) {
        $workingDays++;
    }
}

$totalDays = $workingDays; // Total working days in the month (excluding weekends and future dates)

// Calculate attendance percentage based on present days vs total working days
$attendancePercentage = $totalDays > 0 ? 
    round((($presentDays + ($lateDays * 0.5)) / $totalDays) * 100, 1) : 0;

// Include header
$relativePath = '../';
include_once '../includes/header.php';
?>

<div class="dashboard">
    <div class="flex" style="justify-content: space-between; align-items: center;">
        <h1>Attendance Details</h1>
        <a href="<?php echo SITE_URL; ?>/admin/manage-attendance.php?role=<?php echo $role; ?>&month=<?php echo $month; ?>&year=<?php echo $year; ?>" 
           class="btn btn-secondary">
            <i class="fas fa-arrow-left"></i> Back to Attendance List
        </a>
    </div>

    <!-- User Information -->
    <div class="card mt-4">
        <div class="card-header">
            <h5 class="mb-0">User Information</h5>
        </div>
        <div class="card-body">
            <div class="row">
                <div class="col-md-6">
                    <p><strong>Name:</strong> <?php echo $user['name']; ?></p>
                    <p><strong>ID:</strong> <?php echo $user['user_id']; ?></p>
                    <p><strong>Department:</strong> <?php echo getDepartmentName($user['department_id']); ?></p>
                    <?php if ($role === 'student'): ?>
                        <p><strong>Semester:</strong> <?php echo $user['semester']; ?></p>
                    <?php endif; ?>
                </div>
                <div class="col-md-6">
                    <p><strong>Month:</strong> <?php echo date('F', mktime(0, 0, 0, $month, 1)); ?></p>
                    <p><strong>Year:</strong> <?php echo $year; ?></p>
                    <p><strong>Role:</strong> <?php echo ucfirst($role); ?></p>
                </div>
            </div>
        </div>
    </div>

    <!-- Attendance Statistics -->
    <div class="card mt-4">
        <div class="card-header">
            <h5 class="mb-0">Attendance Statistics</h5>
        </div>
        <div class="card-body">
            <div class="row">
                <div class="col-md-3">
                    <div class="card bg-light">
                        <div class="card-body text-center">
                            <h6>Total Days</h6>
                            <h3><?php echo $totalDays; ?></h3>
                        </div>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="card bg-success text-white">
                        <div class="card-body text-center">
                            <h6>Present Days</h6>
                            <h3><?php echo $presentDays; ?></h3>
                        </div>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="card bg-warning text-white">
                        <div class="card-body text-center">
                            <h6>Late Days</h6>
                            <h3><?php echo $lateDays; ?></h3>
                        </div>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="card bg-danger text-white">
                        <div class="card-body text-center">
                            <h6>Absent Days</h6>
                            <h3><?php echo $absentDays; ?></h3>
                        </div>
                    </div>
                </div>
            </div>
            <div class="mt-4">
                <div class="progress" style="height: 25px;">
                    <div class="progress-bar bg-success" 
                         role="progressbar" 
                         style="width: <?php echo $attendancePercentage; ?>%" 
                         aria-valuenow="<?php echo $attendancePercentage; ?>" 
                         aria-valuemin="0" 
                         aria-valuemax="100">
                        <?php echo $attendancePercentage; ?>% Attendance
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Detailed Attendance -->
    <div class="card mt-4">
        <div class="card-header">
            <h5 class="mb-0">Detailed Attendance Record</h5>
        </div>
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-bordered">
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th>Status</th>
                            <th>Remarks</th>
                            <th>Marked At</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php 
                        $daysInMonth = cal_days_in_month(CAL_GREGORIAN, $month, $year);
                        for ($day = 1; $day <= $daysInMonth; $day++): 
                            $date = sprintf('%04d-%02d-%02d', $year, $month, $day);
                            $record = $attendance[$date] ?? null;
                            $isFuture = strtotime($date) > strtotime(date('Y-m-d'));
                        ?>
                            <tr>
                                <td><?php echo date('d M Y (D)', strtotime($date)); ?></td>
                                <td>
                                    <?php if ($isFuture): ?>
                                        <span class="badge badge-secondary">Not Marked</span>
                                    <?php elseif ($record): ?>
                                        <span class="badge badge-<?php 
                                            echo $record['status'] === 'present' ? 'success' : 
                                                ($record['status'] === 'late' ? 'warning' : 'danger'); 
                                        ?>">
                                            <?php echo ucfirst($record['status']); ?>
                                        </span>
                                    <?php else: ?>
                                        <span class="badge badge-secondary">Not Marked</span>
                                    <?php endif; ?>
                                </td>
                                <td><?php echo $record ? $record['remarks'] : '-'; ?></td>
                                <td>
                                    <?php echo $record ? date('d M Y H:i', strtotime($record['created_at'])) : '-'; ?>
                                </td>
                            </tr>
                        <?php endfor; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<?php include_once '../includes/footer.php'; ?> 