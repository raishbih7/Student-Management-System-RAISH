<?php
$pageTitle = 'Manage Attendance';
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

// Get current month and year
$month = isset($_GET['month']) ? (int)$_GET['month'] : (int)date('m');
$year = isset($_GET['year']) ? (int)$_GET['year'] : (int)date('Y');
$role = isset($_GET['role']) && in_array($_GET['role'], ['student', 'teacher']) ? $_GET['role'] : 'student';
$department = isset($_GET['department']) ? sanitize($_GET['department']) : '';

// Validate month and year
if ($month < 1 || $month > 12) {
    $month = (int)date('m');
}

if ($year < 2000 || $year > 2100) {
    $year = (int)date('Y');
}

// Get all days in the selected month
$daysInMonth = cal_days_in_month(CAL_GREGORIAN, $month, $year);
$days = [];
for ($day = 1; $day <= $daysInMonth; $day++) {
    $date = sprintf('%04d-%02d-%02d', $year, $month, $day);
    $days[] = $date;
}

// Get current date
$today = date('Y-m-d');

// Get users (students or teachers)
$userQuery = '';
$queryParams = [];
$types = '';

if ($role === 'student') {
    $userQuery = "
        SELECT s.id, s.user_id, s.name, c.department_id, c.semester 
        FROM students s
        JOIN users u ON s.user_id = u.user_id
        JOIN student_classes sc ON s.id = sc.student_id
        JOIN classes c ON sc.class_id = c.id
        WHERE u.status = 'active'
    ";
    if (!empty($department)) {
        $userQuery .= " AND c.department_id = ?";
        $queryParams[] = $department;
        $types .= 's';
    }
    $userQuery .= " ORDER BY s.name";
} else {
    $userQuery = "
        SELECT t.id, t.user_id, t.name, d.code as department_code, d.name as department_name
        FROM teachers t
        JOIN users u ON t.user_id = u.user_id
        JOIN departments d ON t.department_id = d.id
        WHERE u.status = 'active'
    ";
    if (!empty($department)) {
        $userQuery .= " AND d.code = ?";
        $queryParams[] = $department;
        $types .= 's';
    }
    $userQuery .= " ORDER BY t.name";
}

$stmt = $db->prepare($userQuery);
if (!empty($queryParams)) {
    $stmt->bind_param($types, ...$queryParams);
}
$stmt->execute();
$userResult = $stmt->get_result();
$users = [];

if ($userResult) {
    while ($row = $userResult->fetch_assoc()) {
        $users[] = $row;
    }
}

// Get attendance for the month
$attendanceQuery = "
    SELECT a.user_id, a.date, a.status, a.remarks
    FROM attendance a
    JOIN users u ON a.user_id = u.user_id
    WHERE MONTH(a.date) = ? AND YEAR(a.date) = ? AND u.role = ? 
    AND a.role = ?
    ORDER BY a.date ASC
";
$stmt = $db->prepare($attendanceQuery);
$stmt->bind_param("iiss", $month, $year, $role, $role);
$stmt->execute();
$attendanceResult = $stmt->get_result();
$attendance = [];

while ($row = $attendanceResult->fetch_assoc()) {
    $key = $row['user_id'] . '_' . $row['date'];
    $attendance[$key] = [
        'status' => $row['status'],
        'remarks' => $row['remarks']
    ];
}

// Get attendance statistics with more details
$statsQuery = "
    SELECT 
        a.user_id,
        COUNT(*) as marked_days,
        SUM(CASE WHEN a.status = 'present' THEN 1 ELSE 0 END) as present_days,
        SUM(CASE WHEN a.status = 'absent' THEN 1 ELSE 0 END) as absent_days,
        SUM(CASE WHEN a.status = 'late' THEN 1 ELSE 0 END) as late_days
    FROM attendance a
    JOIN users u ON a.user_id = u.user_id
    WHERE MONTH(a.date) = ? AND YEAR(a.date) = ? AND u.role = ? 
    AND a.role = ?
    GROUP BY a.user_id
";
$stmt = $db->prepare($statsQuery);
$stmt->bind_param("iiss", $month, $year, $role, $role);
$stmt->execute();
$statsResult = $stmt->get_result();
$stats = [];

while ($row = $statsResult->fetch_assoc()) {
    $stats[$row['user_id']] = [
        'marked_days' => $row['marked_days'],
        'present' => $row['present_days'],
        'absent' => $row['absent_days'],
        'late' => $row['late_days']
    ];
}

// Calculate total working days for the month (excluding weekends and future dates)
$workingDays = 0;

for ($day = 1; $day <= $daysInMonth; $day++) {
    $date = sprintf('%04d-%02d-%02d', $year, $month, $day);
    $dayOfWeek = date('N', strtotime($date)); // 1 (Monday) to 7 (Sunday)
    
    // Count only weekdays (Monday to Friday) and exclude future dates
    if ($dayOfWeek <= 5 && $date <= $today) {
        $workingDays++;
    }
}

// Update stats with total working days and calculate percentages
foreach ($stats as $userId => &$userStats) {
    $userStats['total'] = $workingDays;
    $userStats['percentage'] = $workingDays > 0 ? 
        round((($userStats['present'] + ($userStats['late'] * 0.5)) / $workingDays) * 100, 1) : 0;
}

// Include header
$relativePath = '../';
include_once '../includes/header.php';
?>

<div class="dashboard">
    <div class="flex" style="justify-content: space-between; align-items: center;">
        <h1><?php echo $role === 'student' ? 'Student' : 'Teacher'; ?> Attendance Management</h1>
        <div>
            <?php if ($role === 'student'): ?>
                <a href="<?php echo SITE_URL; ?>/admin/mark-attendance.php" class="btn btn-primary mr-2">
                    <i class="fas fa-user-graduate"></i> Mark Student Attendance
                </a>
                <a href="<?php echo SITE_URL; ?>/admin/manage-attendance.php?role=teacher" class="btn btn-success">
                    <i class="fas fa-chalkboard-teacher"></i> View Teacher Attendance
                </a>
            <?php else: ?>
                <a href="<?php echo SITE_URL; ?>/admin/mark-teacher-attendance.php" class="btn btn-primary mr-2">
                    <i class="fas fa-chalkboard-teacher"></i> Mark Teacher Attendance
                </a>
                <a href="<?php echo SITE_URL; ?>/admin/manage-attendance.php?role=student" class="btn btn-success">
                    <i class="fas fa-user-graduate"></i> View Student Attendance
                </a>
            <?php endif; ?>
        </div>
    </div>
    
    <!-- Month Selection and Filters -->
    <div class="card mt-4">
        <div class="card-body">
            <form action="" method="get" class="row align-items-end">
                <input type="hidden" name="role" value="<?php echo $role; ?>">
                
                <div class="col-md-3">
                    <div class="form-group">
                        <label for="month">Month:</label>
                        <select id="month" name="month" class="form-control">
                            <?php for ($i = 1; $i <= 12; $i++): ?>
                                <option value="<?php echo $i; ?>" <?php echo $month === $i ? 'selected' : ''; ?>>
                                    <?php echo date('F', mktime(0, 0, 0, $i, 1, $year)); ?>
                                </option>
                            <?php endfor; ?>
                        </select>
                    </div>
                </div>
                
                <div class="col-md-3">
                    <div class="form-group">
                        <label for="year">Year:</label>
                        <select id="year" name="year" class="form-control">
                            <?php for ($i = date('Y'); $i >= 2020; $i--): ?>
                                <option value="<?php echo $i; ?>" <?php echo $year === $i ? 'selected' : ''; ?>>
                                    <?php echo $i; ?>
                                </option>
                            <?php endfor; ?>
                        </select>
                    </div>
                </div>
                
                <div class="col-md-4">
                    <div class="form-group">
                        <label for="department">Department:</label>
                        <select id="department" name="department" class="form-control">
                            <option value="">All Departments</option>
                            <?php foreach (DEPARTMENTS as $code => $name): ?>
                                <option value="<?php echo $code; ?>" <?php echo $department === $code ? 'selected' : ''; ?>>
                                    <?php echo $name; ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                
                <div class="col-md-2">
                    <button type="submit" class="btn btn-primary btn-block">
                        <i class="fas fa-filter"></i> Filter
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Attendance Summary -->
    <div class="card mt-4">
        <div class="card-header">
            <h5 class="mb-0"><?php echo $role === 'student' ? 'Student' : 'Teacher'; ?> Attendance Summary for <?php echo date('F Y', mktime(0, 0, 0, $month, 1, $year)); ?></h5>
        </div>
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-hover">
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Name</th>
                            <?php if ($role === 'student'): ?>
                                <th>Department</th>
                                <th>Semester</th>
                            <?php else: ?>
                                <th>Department</th>
                            <?php endif; ?>
                            <th>Total Days</th>
                            <th>Present</th>
                            <th>Late</th>
                            <th>Absent</th>
                            <th>Attendance %</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($users as $user): ?>
                            <tr>
                                <td><?php echo $user['user_id']; ?></td>
                                <td><?php echo $user['name']; ?></td>
                                <?php if ($role === 'student'): ?>
                                    <td><?php echo getDepartmentName($user['department_id']); ?></td>
                                    <td><?php echo $user['semester']; ?></td>
                                <?php else: ?>
                                    <td><?php echo $user['department_name']; ?></td>
                                <?php endif; ?>
                                <td><?php echo $stats[$user['user_id']]['total'] ?? 0; ?></td>
                                <td class="text-success"><?php echo $stats[$user['user_id']]['present'] ?? 0; ?></td>
                                <td class="text-warning"><?php echo $stats[$user['user_id']]['late'] ?? 0; ?></td>
                                <td class="text-danger"><?php echo $stats[$user['user_id']]['absent'] ?? 0; ?></td>
                                <td><?php echo $stats[$user['user_id']]['percentage'] ?? 0; ?>%</td>
                                <td>
                                    <a href="<?php echo SITE_URL; ?>/admin/view-attendance.php?user_id=<?php echo $user['user_id']; ?>&role=<?php echo $role; ?>&month=<?php echo $month; ?>&year=<?php echo $year; ?>" 
                                       class="btn btn-sm btn-info" 
                                       title="View Details">
                                        <i class="fas fa-eye"></i>
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Detailed Attendance -->
    <div class="card mt-4">
        <div class="card-header">
            <h5 class="mb-0">Detailed <?php echo $role === 'student' ? 'Student' : 'Teacher'; ?> Attendance for <?php echo date('F Y', mktime(0, 0, 0, $month, 1, $year)); ?></h5>
        </div>
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-bordered table-sm">
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Name</th>
                            <?php for ($day = 1; $day <= $daysInMonth; $day++): ?>
                                <th class="text-center"><?php echo $day; ?></th>
                            <?php endfor; ?>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($users as $user): ?>
                            <tr>
                                <td><?php echo $user['user_id']; ?></td>
                                <td><?php echo $user['name']; ?></td>
                                <?php for ($day = 1; $day <= $daysInMonth; $day++): ?>
                                    <?php 
                                    $date = sprintf('%04d-%02d-%02d', $year, $month, $day);
                                    $key = $user['user_id'] . '_' . $date;
                                    $status = $attendance[$key]['status'] ?? null;
                                    $remarks = $attendance[$key]['remarks'] ?? '';
                                    $isFuture = strtotime($date) > strtotime($today);
                                    ?>
                                    <td class="text-center" title="<?php echo $remarks; ?>">
                                        <?php if ($isFuture): ?>
                                            <span class="badge badge-secondary">-</span>
                                        <?php elseif ($status === 'present'): ?>
                                            <span class="badge badge-success">P</span>
                                        <?php elseif ($status === 'late'): ?>
                                            <span class="badge badge-warning">L</span>
                                        <?php elseif ($status === 'absent'): ?>
                                            <span class="badge badge-danger">A</span>
                                        <?php else: ?>
                                            <span class="badge badge-secondary">-</span>
                                        <?php endif; ?>
                                    </td>
                                <?php endfor; ?>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <!-- Legend -->
            <div class="mt-3">
                <h6>Legend:</h6>
                <div class="d-flex gap-3">
                    <span><span class="badge badge-success">P</span> Present</span>
                    <span><span class="badge badge-warning">L</span> Late</span>
                    <span><span class="badge badge-danger">A</span> Absent</span>
                    <span><span class="badge badge-secondary">-</span> Not Marked / Future Date</span>
                </div>
            </div>
        </div>
    </div>
</div>

<?php include_once '../includes/footer.php'; ?> 