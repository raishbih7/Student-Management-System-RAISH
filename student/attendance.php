<?php
$pageTitle = 'My Attendance';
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

// Get attendance records
$stmt = $db->prepare("
    SELECT * FROM attendance 
    WHERE user_id = ? AND subject_id IS NULL
    ORDER BY date DESC
");
$stmt->bind_param("s", $_SESSION['user_id']);
$stmt->execute();
$attendanceResult = $stmt->get_result();
$attendance = [];
$monthlyAttendance = [];
$currentMonth = date('Y-m');

while ($row = $attendanceResult->fetch_assoc()) {
    $attendance[] = $row;
    
    // Track monthly attendance
    $month = date('Y-m', strtotime($row['date']));
    if (!isset($monthlyAttendance[$month])) {
        $monthlyAttendance[$month] = [
            'present' => 0,
            'absent' => 0
        ];
    }
    if ($row['status'] === 'present') {
        $monthlyAttendance[$month]['present']++;
    } else {
        $monthlyAttendance[$month]['absent']++;
    }
}

// Calculate overall attendance
$totalClasses = count($attendance);
$totalPresent = array_reduce($attendance, function($carry, $item) {
    return $carry + ($item['status'] === 'present' ? 1 : 0);
}, 0);
$attendancePercentage = $totalClasses > 0 ? ($totalPresent / $totalClasses) * 100 : 0;

// Include header
$relativePath = '../';
include_once '../includes/header.php';
?>

<div class="dashboard">
    <div class="flex" style="justify-content: space-between; align-items: center;">
        <h1>My Attendance</h1>
        <a href="<?php echo SITE_URL; ?>/student/dashboard.php" class="btn btn-secondary">
            <i class="fas fa-arrow-left"></i> Back to Dashboard
        </a>
    </div>
    
    <?php if (empty($attendance)): ?>
        <div class="alert alert-info mt-3">
            <i class="fas fa-info-circle"></i> No attendance records found.
        </div>
    <?php else: ?>
        <!-- Attendance Summary -->
        <div class="row mt-3">
            <div class="col-md-3">
                <div class="card bg-primary text-white">
                    <div class="card-body">
                        <h5 class="card-title">Overall Attendance</h5>
                        <h2 class="card-text"><?php echo number_format($attendancePercentage, 1); ?>%</h2>
                    </div>
                </div>
            </div>
            
            <div class="col-md-3">
                <div class="card bg-success text-white">
                    <div class="card-body">
                        <h5 class="card-title">Total Present</h5>
                        <h2 class="card-text"><?php echo $totalPresent; ?> days</h2>
                    </div>
                </div>
            </div>
            
            <div class="col-md-3">
                <div class="card bg-danger text-white">
                    <div class="card-body">
                        <h5 class="card-title">Total Absent</h5>
                        <h2 class="card-text"><?php echo $totalClasses - $totalPresent; ?> days</h2>
                    </div>
                </div>
            </div>
            
            <div class="col-md-3">
                <div class="card bg-info text-white">
                    <div class="card-body">
                        <h5 class="card-title">Total Classes</h5>
                        <h2 class="card-text"><?php echo $totalClasses; ?></h2>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Attendance Calendar -->
        <div class="dashboard-card mt-3">
            <h3><i class="fas fa-calendar"></i> Attendance Calendar</h3>
            <div class="calendar-container mt-3">
                <?php
                $currentYear = date('Y');
                $currentMonth = date('m');
                $firstDay = date('Y-m-01');
                $lastDay = date('Y-m-t');
                $daysInMonth = date('t');
                $firstDayOfWeek = date('w', strtotime($firstDay));
                
                // Create attendance lookup array
                $attendanceLookup = [];
                foreach ($attendance as $record) {
                    $attendanceLookup[date('Y-m-d', strtotime($record['date']))] = $record['status'];
                }
                ?>
                
                <div class="calendar">
                    <div class="calendar-header">
                        <div>Sun</div>
                        <div>Mon</div>
                        <div>Tue</div>
                        <div>Wed</div>
                        <div>Thu</div>
                        <div>Fri</div>
                        <div>Sat</div>
                    </div>
                    <div class="calendar-body">
                        <?php
                        // Add empty cells for days before the first day of month
                        for ($i = 0; $i < $firstDayOfWeek; $i++) {
                            echo '<div class="calendar-day empty"></div>';
                        }
                        
                        // Add cells for each day of the month
                        for ($day = 1; $day <= $daysInMonth; $day++) {
                            $date = sprintf('%04d-%02d-%02d', $currentYear, $currentMonth, $day);
                            $status = $attendanceLookup[$date] ?? '';
                            $statusClass = '';
                            
                            if ($status === 'present') {
                                $statusClass = 'present';
                            } elseif ($status === 'absent') {
                                $statusClass = 'absent';
                            }
                            
                            echo '<div class="calendar-day ' . $statusClass . '">';
                            echo '<div class="day-number">' . $day . '</div>';
                            if ($status) {
                                echo '<div class="status">' . ucfirst($status) . '</div>';
                            }
                            echo '</div>';
                        }
                        
                        // Add empty cells for remaining days
                        $remainingDays = 7 - ((($firstDayOfWeek + $daysInMonth) % 7) ?: 7);
                        if ($remainingDays < 7) {
                            for ($i = 0; $i < $remainingDays; $i++) {
                                echo '<div class="calendar-day empty"></div>';
                            }
                        }
                        ?>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Attendance Records -->
        <div class="dashboard-card mt-3">
            <h3><i class="fas fa-calendar-check"></i> Attendance Records</h3>
            
            <div class="table-container mt-3">
                <table>
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th>Day</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($attendance as $record): ?>
                            <tr>
                                <td><?php echo date('M d, Y', strtotime($record['date'])); ?></td>
                                <td><?php echo date('l', strtotime($record['date'])); ?></td>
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
        </div>
        
        <style>
        .calendar {
            width: 100%;
            border: 1px solid #ddd;
            border-radius: 5px;
            padding: 10px;
        }
        
        .calendar-header {
            display: grid;
            grid-template-columns: repeat(7, 1fr);
            text-align: center;
            font-weight: bold;
            margin-bottom: 10px;
            background-color: #f8f9fa;
            padding: 10px 0;
        }
        
        .calendar-body {
            display: grid;
            grid-template-columns: repeat(7, 1fr);
            gap: 5px;
        }
        
        .calendar-day {
            aspect-ratio: 1;
            border: 1px solid #ddd;
            padding: 5px;
            min-height: 80px;
            position: relative;
        }
        
        .calendar-day.empty {
            background-color: #f8f9fa;
        }
        
        .calendar-day.present {
            background-color: rgba(40, 167, 69, 0.1);
            border-color: #28a745;
        }
        
        .calendar-day.absent {
            background-color: rgba(220, 53, 69, 0.1);
            border-color: #dc3545;
        }
        
        .day-number {
            font-weight: bold;
            margin-bottom: 5px;
        }
        
        .status {
            font-size: 0.8em;
            position: absolute;
            bottom: 5px;
            left: 5px;
            right: 5px;
            text-align: center;
            padding: 2px;
            border-radius: 3px;
        }
        
        .present .status {
            background-color: #28a745;
            color: white;
        }
        
        .absent .status {
            background-color: #dc3545;
            color: white;
        }
        </style>
        
        <script>
        document.addEventListener('DOMContentLoaded', function() {
            // No charts needed
        });
        </script>
    <?php endif; ?>
</div>

<?php include_once '../includes/footer.php'; ?> 