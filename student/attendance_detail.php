<?php
$pageTitle = 'Attendance Details';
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

// Get filter params
$month = isset($_GET['month']) ? sanitize($_GET['month']) : date('Y-m');
$status = isset($_GET['status']) ? sanitize($_GET['status']) : '';

// Create pagination
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$limit = 20;
$offset = ($page - 1) * $limit;

// Build query conditionally
$whereClause = "WHERE user_id = ?";
$params = [$_SESSION['user_id']];
$types = "s";

if (!empty($month)) {
    $whereClause .= " AND DATE_FORMAT(date, '%Y-%m') = ?";
    $params[] = $month;
    $types .= "s";
}

if (!empty($status)) {
    $whereClause .= " AND status = ?";
    $params[] = $status;
    $types .= "s";
}

// Get total count
$countQuery = "SELECT COUNT(*) as total FROM attendance $whereClause";
$countStmt = $db->prepare($countQuery);
$countStmt->bind_param($types, ...$params);
$countStmt->execute();
$countResult = $countStmt->get_result();
$totalAttendance = $countResult->fetch_assoc()['total'];
$totalPages = ceil($totalAttendance / $limit);

// Get attendance data for current page
$query = "
    SELECT * FROM attendance 
    $whereClause
    ORDER BY date DESC
    LIMIT ?, ?
";
$params[] = $offset;
$params[] = $limit;
$types .= "ii";

$stmt = $db->prepare($query);
$stmt->bind_param($types, ...$params);
$stmt->execute();
$attendanceResult = $stmt->get_result();

// Get summary statistics
$summaryQuery = "
    SELECT 
        COUNT(*) as total_days,
        SUM(CASE WHEN status = 'present' THEN 1 ELSE 0 END) as present_days,
        SUM(CASE WHEN status = 'absent' THEN 1 ELSE 0 END) as absent_days,
        SUM(CASE WHEN status = 'late' THEN 1 ELSE 0 END) as late_days
    FROM attendance
    WHERE user_id = ?
";

// Add month filter if selected
if (!empty($month)) {
    $summaryQuery .= " AND DATE_FORMAT(date, '%Y-%m') = ?";
    $summaryParams = [$_SESSION['user_id'], $month];
    $summaryTypes = "ss";
} else {
    $summaryParams = [$_SESSION['user_id']];
    $summaryTypes = "s";
}

$summaryStmt = $db->prepare($summaryQuery);
$summaryStmt->bind_param($summaryTypes, ...$summaryParams);
$summaryStmt->execute();
$summaryResult = $summaryStmt->get_result();
$summary = $summaryResult->fetch_assoc();

// Calculate percentages
$attendancePercentage = 0;
$latePercentage = 0;

if ($summary['total_days'] > 0) {
    $attendancePercentage = ($summary['present_days'] / $summary['total_days']) * 100;
    $latePercentage = ($summary['late_days'] / $summary['total_days']) * 100;
}

// Get available months for filter dropdown
$monthsQuery = "
    SELECT DISTINCT DATE_FORMAT(date, '%Y-%m') as month_code, 
                   DATE_FORMAT(date, '%M %Y') as month_name
    FROM attendance
    WHERE user_id = ?
    ORDER BY month_code DESC
";
$monthsStmt = $db->prepare($monthsQuery);
$monthsStmt->bind_param("s", $_SESSION['user_id']);
$monthsStmt->execute();
$monthsResult = $monthsStmt->get_result();
$availableMonths = [];

while ($row = $monthsResult->fetch_assoc()) {
    $availableMonths[] = $row;
}

// Get day-wise attendance for the current month for calendar view
$calendarQuery = "
    SELECT 
        DAY(date) as day, 
        status
    FROM attendance
    WHERE user_id = ? AND DATE_FORMAT(date, '%Y-%m') = ?
";
$calendarStmt = $db->prepare($calendarQuery);
$calendarStmt->bind_param("ss", $_SESSION['user_id'], $month);
$calendarStmt->execute();
$calendarResult = $calendarStmt->get_result();
$calendarData = [];

while ($row = $calendarResult->fetch_assoc()) {
    $calendarData[$row['day']] = $row['status'];
}

// Include header
$relativePath = '../';
include_once '../includes/header.php';
?>

<div class="container mt-4">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h1 class="h2">Attendance Details</h1>
        <a href="<?php echo SITE_URL; ?>/student/dashboard.php" class="btn btn-secondary">
            <i class="fas fa-arrow-left"></i> Back to Dashboard
        </a>
    </div>
    
    <!-- Summary Cards -->
    <div class="row mb-4">
        <div class="col-md-3">
            <div class="card bg-light">
                <div class="card-body text-center">
                    <h3 class="h2 mb-0"><?php echo $summary['total_days'] ?: 0; ?></h3>
                    <p class="text-muted">Total Days</p>
                </div>
            </div>
        </div>
        
        <div class="col-md-3">
            <div class="card bg-success text-white">
                <div class="card-body text-center">
                    <h3 class="h2 mb-0"><?php echo $summary['present_days'] ?: 0; ?></h3>
                    <p>Present Days</p>
                </div>
            </div>
        </div>
        
        <div class="col-md-3">
            <div class="card bg-danger text-white">
                <div class="card-body text-center">
                    <h3 class="h2 mb-0"><?php echo $summary['absent_days'] ?: 0; ?></h3>
                    <p>Absent Days</p>
                </div>
            </div>
        </div>
        
        <div class="col-md-3">
            <div class="card bg-warning text-white">
                <div class="card-body text-center">
                    <h3 class="h2 mb-0"><?php echo $summary['late_days'] ?: 0; ?></h3>
                    <p>Late Days</p>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Filters -->
    <div class="card shadow mb-4">
        <div class="card-header bg-primary text-white">
            <h2 class="h5 mb-0">Filter Attendance</h2>
        </div>
        
        <div class="card-body">
            <form action="" method="get" class="row g-3">
                <div class="col-md-4">
                    <label for="month" class="form-label">Month</label>
                    <select id="month" name="month" class="form-select">
                        <option value="">All Months</option>
                        <?php foreach ($availableMonths as $availableMonth): ?>
                            <option value="<?php echo $availableMonth['month_code']; ?>" <?php echo $month === $availableMonth['month_code'] ? 'selected' : ''; ?>>
                                <?php echo $availableMonth['month_name']; ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <div class="col-md-4">
                    <label for="status" class="form-label">Status</label>
                    <select id="status" name="status" class="form-select">
                        <option value="">All Statuses</option>
                        <option value="present" <?php echo $status === 'present' ? 'selected' : ''; ?>>Present</option>
                        <option value="absent" <?php echo $status === 'absent' ? 'selected' : ''; ?>>Absent</option>
                        <option value="late" <?php echo $status === 'late' ? 'selected' : ''; ?>>Late</option>
                    </select>
                </div>
                
                <div class="col-md-4 d-flex align-items-end">
                    <button type="submit" class="btn btn-primary me-2">Apply Filters</button>
                    <a href="<?php echo SITE_URL; ?>/student/attendance_detail.php" class="btn btn-secondary">Reset</a>
                </div>
            </form>
        </div>
    </div>
    
    <div class="row">
        <!-- Attendance Calendar -->
        <div class="col-md-7">
            <div class="card shadow mb-4">
                <div class="card-header bg-info text-white">
                    <h2 class="h5 mb-0">Attendance Calendar - <?php echo !empty($month) ? date('F Y', strtotime($month . '-01')) : 'All Time'; ?></h2>
                </div>
                
                <div class="card-body">
                    <?php if (!empty($month)): 
                        $currentMonth = date('F Y', strtotime($month . '-01'));
                        $daysInMonth = date('t', strtotime($month . '-01'));
                        $firstDayOfMonth = date('N', strtotime($month . '-01')); // 1 (Mon) to 7 (Sun)
                        
                        // Convert to 0 (Mon) to 6 (Sun) format
                        $firstDayOfMonth = $firstDayOfMonth - 1;
                    ?>
                        <div class="calendar">
                            <div class="calendar-header text-center mb-3">
                                <h3><?php echo $currentMonth; ?></h3>
                            </div>
                            
                            <div class="calendar-grid">
                                <div class="calendar-days-header">
                                    <span>Mon</span>
                                    <span>Tue</span>
                                    <span>Wed</span>
                                    <span>Thu</span>
                                    <span>Fri</span>
                                    <span>Sat</span>
                                    <span>Sun</span>
                                </div>
                                
                                <div class="calendar-days">
                                    <?php
                                    // Add empty cells for days before the 1st day of month
                                    for ($i = 0; $i < $firstDayOfMonth; $i++) {
                                        echo '<div class="calendar-day empty"></div>';
                                    }
                                    
                                    // Add cells for all days in the month
                                    for ($day = 1; $day <= $daysInMonth; $day++) {
                                        $status = $calendarData[$day] ?? null;
                                        $statusClass = '';
                                        $statusText = '';
                                        
                                        if ($status === 'present') {
                                            $statusClass = 'present';
                                            $statusText = 'Present';
                                        } else if ($status === 'absent') {
                                            $statusClass = 'absent';
                                            $statusText = 'Absent';
                                        } else if ($status === 'late') {
                                            $statusClass = 'late';
                                            $statusText = 'Late';
                                        }
                                        
                                        echo '<div class="calendar-day ' . $statusClass . '">';
                                        echo '<span class="day-number">' . $day . '</span>';
                                        
                                        if ($status) {
                                            echo '<span class="status-badge">' . $statusText . '</span>';
                                        }
                                        
                                        echo '</div>';
                                    }
                                    
                                    // Add empty cells for days after the last day of month to complete the grid
                                    $remainingCells = 7 - (($daysInMonth + $firstDayOfMonth) % 7);
                                    if ($remainingCells < 7) {
                                        for ($i = 0; $i < $remainingCells; $i++) {
                                            echo '<div class="calendar-day empty"></div>';
                                        }
                                    }
                                    ?>
                                </div>
                            </div>
                            
                            <div class="calendar-legend mt-3">
                                <div class="legend-item">
                                    <span class="legend-color present"></span>
                                    <span>Present</span>
                                </div>
                                <div class="legend-item">
                                    <span class="legend-color absent"></span>
                                    <span>Absent</span>
                                </div>
                                <div class="legend-item">
                                    <span class="legend-color late"></span>
                                    <span>Late</span>
                                </div>
                            </div>
                        </div>
                    <?php else: ?>
                        <div class="alert alert-info">
                            Please select a month to view the attendance calendar.
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        
        <!-- Attendance Charts -->
        <div class="col-md-5">
            <div class="card shadow mb-4">
                <div class="card-header bg-success text-white">
                    <h2 class="h5 mb-0">Attendance Summary</h2>
                </div>
                
                <div class="card-body">
                    <div class="text-center mb-4">
                        <div class="progress-circle mx-auto" style="width: 150px; height: 150px;" data-value="<?php echo $attendancePercentage; ?>">
                            <div class="progress-circle-inner">
                                <div class="progress-circle-text"><?php echo number_format($attendancePercentage, 1); ?>%</div>
                            </div>
                        </div>
                        <h5 class="mt-3">Attendance Rate</h5>
                        <p class="text-muted small">
                            <?php if ($attendancePercentage >= 90): ?>
                                Excellent attendance! Keep it up!
                            <?php elseif ($attendancePercentage >= 75): ?>
                                Good attendance rate. Try to improve more.
                            <?php elseif ($attendancePercentage >= 60): ?>
                                Average attendance. You need to improve.
                            <?php else: ?>
                                Critical attendance level. Immediate improvement needed.
                            <?php endif; ?>
                        </p>
                    </div>
                    
                    <canvas id="attendanceChart" width="100%" height="300"></canvas>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Attendance Records Table -->
    <div class="card shadow">
        <div class="card-header bg-primary text-white d-flex justify-content-between align-items-center">
            <h2 class="h5 mb-0">Attendance Records</h2>
            <span class="badge bg-light text-dark">Total: <?php echo $totalAttendance; ?></span>
        </div>
        
        <div class="card-body">
            <?php if ($attendanceResult->num_rows === 0): ?>
                <div class="alert alert-info">
                    <p class="mb-0">No attendance records found for the selected filters.</p>
                </div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-hover">
                        <thead class="table-light">
                            <tr>
                                <th>#</th>
                                <th>Date</th>
                                <th>Day</th>
                                <th>Status</th>
                                <th>Remarks</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php
                            $count = $offset + 1;
                            while ($attendance = $attendanceResult->fetch_assoc()):
                                $statusClass = '';
                                switch ($attendance['status']) {
                                    case 'present':
                                        $statusClass = 'success';
                                        break;
                                    case 'absent':
                                        $statusClass = 'danger';
                                        break;
                                    case 'late':
                                        $statusClass = 'warning';
                                        break;
                                }
                            ?>
                                <tr>
                                    <td><?php echo $count++; ?></td>
                                    <td><?php echo date('d M Y', strtotime($attendance['date'])); ?></td>
                                    <td><?php echo date('l', strtotime($attendance['date'])); ?></td>
                                    <td>
                                        <span class="badge bg-<?php echo $statusClass; ?>">
                                            <?php echo ucfirst($attendance['status']); ?>
                                        </span>
                                    </td>
                                    <td>
                                        <?php
                                        if (!empty($attendance['remarks'])) {
                                            echo strlen($attendance['remarks']) > 30 
                                                ? substr($attendance['remarks'], 0, 30) . '...' 
                                                : $attendance['remarks'];
                                        } else {
                                            echo '<span class="text-muted">No remarks</span>';
                                        }
                                        ?>
                                    </td>
                                </tr>
                            <?php endwhile; ?>
                        </tbody>
                    </table>
                </div>
                
                <!-- Pagination -->
                <?php if ($totalPages > 1): ?>
                <nav aria-label="Attendance pagination" class="mt-4">
                    <ul class="pagination justify-content-center">
                        <li class="page-item <?php echo $page <= 1 ? 'disabled' : ''; ?>">
                            <a class="page-link" href="?page=<?php echo $page - 1; ?>&month=<?php echo $month; ?>&status=<?php echo $status; ?>" tabindex="-1" aria-disabled="<?php echo $page <= 1 ? 'true' : 'false'; ?>">Previous</a>
                        </li>
                        
                        <?php for ($i = 1; $i <= $totalPages; $i++): ?>
                            <li class="page-item <?php echo $i === $page ? 'active' : ''; ?>">
                                <a class="page-link" href="?page=<?php echo $i; ?>&month=<?php echo $month; ?>&status=<?php echo $status; ?>"><?php echo $i; ?></a>
                            </li>
                        <?php endfor; ?>
                        
                        <li class="page-item <?php echo $page >= $totalPages ? 'disabled' : ''; ?>">
                            <a class="page-link" href="?page=<?php echo $page + 1; ?>&month=<?php echo $month; ?>&status=<?php echo $status; ?>" aria-disabled="<?php echo $page >= $totalPages ? 'true' : 'false'; ?>">Next</a>
                        </li>
                    </ul>
                </nav>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Styles for Calendar -->
<style>
.calendar-grid {
    display: grid;
    grid-template-rows: auto 1fr;
    gap: 10px;
}

.calendar-days-header {
    display: grid;
    grid-template-columns: repeat(7, 1fr);
    text-align: center;
    font-weight: bold;
    background-color: #f8f9fa;
    padding: 8px 0;
    border-radius: 5px;
}

.calendar-days {
    display: grid;
    grid-template-columns: repeat(7, 1fr);
    gap: 5px;
}

.calendar-day {
    position: relative;
    height: 60px;
    border-radius: 5px;
    border: 1px solid #dee2e6;
    padding: 5px;
    background-color: #ffffff;
}

.calendar-day.empty {
    background-color: #f8f9fa;
    border: none;
}

.calendar-day.present {
    background-color: rgba(40, 167, 69, 0.2);
    border-color: rgba(40, 167, 69, 0.5);
}

.calendar-day.absent {
    background-color: rgba(220, 53, 69, 0.2);
    border-color: rgba(220, 53, 69, 0.5);
}

.calendar-day.late {
    background-color: rgba(255, 193, 7, 0.2);
    border-color: rgba(255, 193, 7, 0.5);
}

.day-number {
    font-weight: bold;
    font-size: 14px;
}

.status-badge {
    position: absolute;
    bottom: 5px;
    left: 5px;
    right: 5px;
    font-size: 12px;
    text-align: center;
    border-radius: 3px;
    padding: 2px 4px;
}

.present .status-badge {
    background-color: rgba(40, 167, 69, 0.7);
    color: white;
}

.absent .status-badge {
    background-color: rgba(220, 53, 69, 0.7);
    color: white;
}

.late .status-badge {
    background-color: rgba(255, 193, 7, 0.7);
    color: black;
}

.calendar-legend {
    display: flex;
    justify-content: center;
    gap: 20px;
}

.legend-item {
    display: flex;
    align-items: center;
    gap: 5px;
}

.legend-color {
    display: inline-block;
    width: 16px;
    height: 16px;
    border-radius: 3px;
}

.legend-color.present {
    background-color: rgba(40, 167, 69, 0.7);
}

.legend-color.absent {
    background-color: rgba(220, 53, 69, 0.7);
}

.legend-color.late {
    background-color: rgba(255, 193, 7, 0.7);
}

/* Progress Circle Styles */
.progress-circle {
    position: relative;
    display: inline-block;
    border-radius: 50%;
    background-color: #f5f5f5;
}

.progress-circle:after {
    content: '';
    display: block;
    padding-bottom: 100%;
}

.progress-circle-inner {
    position: absolute;
    top: 0;
    bottom: 0;
    left: 0;
    right: 0;
    border-radius: 50%;
    margin: 10px;
}

.progress-circle-text {
    position: absolute;
    top: 50%;
    left: 50%;
    transform: translate(-50%, -50%);
    font-size: 24px;
    font-weight: bold;
}
</style>

<script>
document.addEventListener('DOMContentLoaded', function() {
    // Progress circle animation
    const circles = document.querySelectorAll('.progress-circle');
    circles.forEach(function(circle) {
        const value = parseFloat(circle.getAttribute('data-value'));
        const radius = circle.clientWidth / 2;
        const circumference = radius * 2 * Math.PI;
        const offset = circumference - (value / 100) * circumference;
        
        const background = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
        background.setAttribute('width', '100%');
        background.setAttribute('height', '100%');
        background.setAttribute('viewBox', `0 0 ${radius * 2} ${radius * 2}`);
        background.style.position = 'absolute';
        background.style.transform = 'rotate(-90deg)';
        
        const circle1 = document.createElementNS('http://www.w3.org/2000/svg', 'circle');
        circle1.setAttribute('cx', radius);
        circle1.setAttribute('cy', radius);
        circle1.setAttribute('r', radius - 10);
        circle1.setAttribute('fill', 'none');
        circle1.setAttribute('stroke', '#e9ecef');
        circle1.setAttribute('stroke-width', '20');
        
        const circle2 = document.createElementNS('http://www.w3.org/2000/svg', 'circle');
        circle2.setAttribute('cx', radius);
        circle2.setAttribute('cy', radius);
        circle2.setAttribute('r', radius - 10);
        circle2.setAttribute('fill', 'none');
        circle2.setAttribute('stroke', value >= 75 ? '#28a745' : (value >= 60 ? '#ffc107' : '#dc3545'));
        circle2.setAttribute('stroke-width', '20');
        circle2.setAttribute('stroke-dasharray', circumference);
        circle2.setAttribute('stroke-dashoffset', offset);
        
        background.appendChild(circle1);
        background.appendChild(circle2);
        circle.appendChild(background);
    });
    
    // Attendance Summary Chart
    var attendanceCtx = document.getElementById('attendanceChart').getContext('2d');
    var attendanceChart = new Chart(attendanceCtx, {
        type: 'doughnut',
        data: {
            labels: ['Present', 'Absent', 'Late'],
            datasets: [{
                data: [
                    <?php echo $summary['present_days'] ?: 0; ?>,
                    <?php echo $summary['absent_days'] ?: 0; ?>,
                    <?php echo $summary['late_days'] ?: 0; ?>
                ],
                backgroundColor: [
                    'rgba(40, 167, 69, 0.8)',
                    'rgba(220, 53, 69, 0.8)',
                    'rgba(255, 193, 7, 0.8)'
                ],
                borderColor: [
                    'rgba(40, 167, 69, 1)',
                    'rgba(220, 53, 69, 1)',
                    'rgba(255, 193, 7, 1)'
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
                    text: 'Attendance Distribution'
                }
            }
        }
    });
});
</script>

<?php include_once '../includes/footer.php'; ?> 