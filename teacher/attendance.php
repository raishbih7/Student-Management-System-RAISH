<?php
$pageTitle = 'My Attendance';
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

// Get current month and year (default) or from GET parameters
$currentMonth = date('m');
$currentYear = date('Y');

$month = isset($_GET['month']) ? (int)$_GET['month'] : (int)$currentMonth;
$year = isset($_GET['year']) ? (int)$_GET['year'] : (int)$currentYear;

// Validate month and year
if ($month < 1 || $month > 12) {
    $month = (int)$currentMonth;
}

if ($year < 2000 || $year > 2100) {
    $year = (int)$currentYear;
}

// Get attendance for the selected month and year
$startDate = "$year-$month-01";
$endDate = date('Y-m-t', strtotime($startDate));

$stmt = $db->prepare("
    SELECT date, status 
    FROM attendance 
    WHERE user_id = ? AND date BETWEEN ? AND ? 
    ORDER BY date
");
$stmt->bind_param("sss", $_SESSION['user_id'], $startDate, $endDate);
$stmt->execute();
$result = $stmt->get_result();

$attendanceData = [];
while ($row = $result->fetch_assoc()) {
    $attendanceData[$row['date']] = $row['status'];
}

// Get overall attendance statistics
$stmt = $db->prepare("
    SELECT 
        COUNT(*) as total_days,
        SUM(CASE WHEN status = 'present' THEN 1 ELSE 0 END) as present_days
    FROM attendance
    WHERE user_id = ?
");
$stmt->bind_param("s", $_SESSION['user_id']);
$stmt->execute();
$statsResult = $stmt->get_result();
$stats = $statsResult->fetch_assoc();

// Calculate attendance percentage
$attendancePercentage = 0;
if ($stats['total_days'] > 0) {
    $attendancePercentage = ($stats['present_days'] / $stats['total_days']) * 100;
}

// Get monthly statistics
$stmt = $db->prepare("
    SELECT 
        COUNT(*) as total_days,
        SUM(CASE WHEN status = 'present' THEN 1 ELSE 0 END) as present_days
    FROM attendance
    WHERE user_id = ? AND date BETWEEN ? AND ?
");
$stmt->bind_param("sss", $_SESSION['user_id'], $startDate, $endDate);
$stmt->execute();
$monthlyStatsResult = $stmt->get_result();
$monthlyStats = $monthlyStatsResult->fetch_assoc();

// Calculate monthly attendance percentage
$monthlyAttendancePercentage = 0;
if ($monthlyStats['total_days'] > 0) {
    $monthlyAttendancePercentage = ($monthlyStats['present_days'] / $monthlyStats['total_days']) * 100;
}

// Generate previous and next month links
$prevMonth = $month - 1;
$prevYear = $year;
if ($prevMonth < 1) {
    $prevMonth = 12;
    $prevYear--;
}

$nextMonth = $month + 1;
$nextYear = $year;
if ($nextMonth > 12) {
    $nextMonth = 1;
    $nextYear++;
}

// Get month name
$monthName = date('F', mktime(0, 0, 0, $month, 1, $year));

// Include header
$relativePath = '../';
include_once '../includes/header.php';
?>

<div class="dashboard">
    <div class="flex" style="justify-content: space-between; align-items: center;">
        <h1>My Attendance</h1>
        <a href="<?php echo SITE_URL; ?>/teacher/dashboard.php" class="btn btn-secondary">
            <i class="fas fa-arrow-left"></i> Back to Dashboard
        </a>
    </div>
    
    <!-- Attendance Statistics -->
    <div class="dashboard-stats mt-3">
        <div class="stat-card">
            <i class="fas fa-calendar-check" style="font-size: 2rem; color: #28a745;"></i>
            <div class="stat-value"><?php echo $stats['total_days'] ?: 0; ?></div>
            <div class="stat-label">Total Working Days</div>
        </div>
        
        <div class="stat-card">
            <i class="fas fa-user-check" style="font-size: 2rem; color: #007bff;"></i>
            <div class="stat-value"><?php echo $stats['present_days'] ?: 0; ?></div>
            <div class="stat-label">Days Present</div>
        </div>
        
        <div class="stat-card">
            <i class="fas fa-user-times" style="font-size: 2rem; color: #dc3545;"></i>
            <div class="stat-value"><?php echo $stats['total_days'] - $stats['present_days']; ?></div>
            <div class="stat-label">Days Absent</div>
        </div>
        
        <div class="stat-card">
            <i class="fas fa-percentage" style="font-size: 2rem; color: 
                <?php echo $attendancePercentage >= 75 ? '#28a745' : ($attendancePercentage >= 60 ? '#ffc107' : '#dc3545'); ?>"></i>
            <div class="stat-value"><?php echo number_format($attendancePercentage, 1); ?>%</div>
            <div class="stat-label">Overall Attendance</div>
        </div>
    </div>
    
    <!-- Month Navigation -->
    <div class="dashboard-card mt-3">
        <div class="flex" style="justify-content: space-between; align-items: center;">
            <a href="<?php echo SITE_URL; ?>/teacher/attendance.php?month=<?php echo $prevMonth; ?>&year=<?php echo $prevYear; ?>" class="btn btn-secondary">
                <i class="fas fa-chevron-left"></i> Previous Month
            </a>
            
            <h2><?php echo $monthName . ' ' . $year; ?></h2>
            
            <a href="<?php echo SITE_URL; ?>/teacher/attendance.php?month=<?php echo $nextMonth; ?>&year=<?php echo $nextYear; ?>" class="btn btn-secondary">
                Next Month <i class="fas fa-chevron-right"></i>
            </a>
        </div>
        
        <!-- Monthly Statistics -->
        <div class="flex" style="justify-content: center; align-items: center; margin-top: 1.5rem;">
            <div style="text-align: center; margin-right: 2rem;">
                <h4><?php echo $monthlyStats['total_days'] ?: 0; ?></h4>
                <p>Total Days</p>
            </div>
            
            <div style="text-align: center; margin-right: 2rem;">
                <h4><?php echo $monthlyStats['present_days'] ?: 0; ?></h4>
                <p>Days Present</p>
            </div>
            
            <div style="text-align: center; margin-right: 2rem;">
                <h4><?php echo $monthlyStats['total_days'] - $monthlyStats['present_days']; ?></h4>
                <p>Days Absent</p>
            </div>
            
            <div style="text-align: center;">
                <h4><?php echo number_format($monthlyAttendancePercentage, 1); ?>%</h4>
                <p>Monthly Attendance</p>
            </div>
        </div>
        
        <!-- Progress Bar -->
        <div class="progress mt-3" style="height: 25px; background-color: #f5f5f5; border-radius: 5px; overflow: hidden;">
            <div class="progress-bar" role="progressbar" 
                style="width: <?php echo $monthlyAttendancePercentage; ?>%; background-color: <?php echo $monthlyAttendancePercentage >= 75 ? '#28a745' : ($monthlyAttendancePercentage >= 60 ? '#ffc107' : '#dc3545'); ?>; height: 100%; text-align: center; line-height: 25px; color: white; font-weight: bold;">
                <?php echo number_format($monthlyAttendancePercentage, 1); ?>%
            </div>
        </div>
    </div>
    
    <!-- Monthly Calendar View -->
    <div class="dashboard-card mt-3">
        <h3>Monthly Attendance Calendar</h3>
        
        <div class="calendar" style="margin-top: 1.5rem;">
            <div class="calendar-header" style="display: grid; grid-template-columns: repeat(7, 1fr); text-align: center; font-weight: bold; margin-bottom: 1rem;">
                <div>Sun</div>
                <div>Mon</div>
                <div>Tue</div>
                <div>Wed</div>
                <div>Thu</div>
                <div>Fri</div>
                <div>Sat</div>
            </div>
            
            <div class="calendar-body" style="display: grid; grid-template-columns: repeat(7, 1fr); gap: 0.5rem;">
                <?php
                $firstDay = strtotime("$year-$month-01");
                $lastDay = strtotime("$year-$month-" . date('t', $firstDay));
                $startDayOfWeek = date('w', $firstDay);
                
                // Add empty cells for days before the first day of month
                for ($i = 0; $i < $startDayOfWeek; $i++) {
                    echo '<div style="height: 80px;"></div>';
                }
                
                // Loop through all days in the month
                for ($day = 1; $day <= date('t', $firstDay); $day++) {
                    $date = sprintf('%04d-%02d-%02d', $year, $month, $day);
                    $dayOfWeek = date('w', strtotime($date));
                    $isToday = ($date === date('Y-m-d'));
                    $status = isset($attendanceData[$date]) ? $attendanceData[$date] : '';
                    
                    $cellStyle = 'height: 80px; border: 1px solid #ddd; border-radius: 5px; padding: 0.5rem; display: flex; flex-direction: column;';
                    
                    if ($isToday) {
                        $cellStyle .= ' border: 2px solid #007bff;';
                    }
                    
                    if ($status === 'present') {
                        $cellStyle .= ' background-color: rgba(40, 167, 69, 0.1);';
                    } elseif ($status === 'absent') {
                        $cellStyle .= ' background-color: rgba(220, 53, 69, 0.1);';
                    }
                    
                    echo '<div style="' . $cellStyle . '">';
                    echo '<div style="font-weight: bold; margin-bottom: 0.5rem;">' . $day . '</div>';
                    
                    if ($status === 'present') {
                        echo '<div style="background-color: #28a745; color: white; padding: 0.25rem 0.5rem; border-radius: 3px; text-align: center; margin-top: auto;">Present</div>';
                    } elseif ($status === 'absent') {
                        echo '<div style="background-color: #dc3545; color: white; padding: 0.25rem 0.5rem; border-radius: 3px; text-align: center; margin-top: auto;">Absent</div>';
                    }
                    
                    echo '</div>';
                }
                
                // Add empty cells for days after the last day of month
                $endDayOfWeek = date('w', $lastDay);
                for ($i = $endDayOfWeek; $i < 6; $i++) {
                    echo '<div style="height: 80px;"></div>';
                }
                ?>
            </div>
        </div>
    </div>
    
    <!-- Monthly List View -->
    <div class="dashboard-card mt-3">
        <h3>Attendance Details</h3>
        
        <?php if (empty($attendanceData)): ?>
            <p class="text-center">No attendance records found for this month.</p>
        <?php else: ?>
            <div class="table-container">
                <table>
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th>Day</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php
                        $startDate = strtotime("$year-$month-01");
                        $endDate = strtotime("$year-$month-" . date('t', $startDate));
                        
                        for ($i = $startDate; $i <= $endDate; $i += 86400) {
                            $date = date('Y-m-d', $i);
                            $day = date('l', $i);
                            $status = isset($attendanceData[$date]) ? $attendanceData[$date] : '';
                            
                            if ($status) {
                                echo '<tr>';
                                echo '<td>' . date('d M Y', $i) . '</td>';
                                echo '<td>' . $day . '</td>';
                                echo '<td>';
                                
                                if ($status === 'present') {
                                    echo '<span class="badge badge-success">Present</span>';
                                } else {
                                    echo '<span class="badge badge-danger">Absent</span>';
                                }
                                
                                echo '</td>';
                                echo '</tr>';
                            }
                        }
                        ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php include_once '../includes/footer.php'; ?> 