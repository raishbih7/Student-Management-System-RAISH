<?php
$pageTitle = 'Student Dashboard';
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

// Get student details with department and class information
$stmt = $db->prepare("
    SELECT 
        s.*,
        u.status,
        d.name as department_name,
        c.semester,
        c.section,
        c.name as class_name,
        sc.academic_year
    FROM students s
    JOIN users u ON s.user_id = u.user_id
    LEFT JOIN student_classes sc ON s.id = sc.student_id
    LEFT JOIN classes c ON sc.class_id = c.id
    LEFT JOIN departments d ON c.department_id = d.id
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

// Get latest marks (current semester)
// First, get the current class and semester for the student
$stmt = $db->prepare("
    SELECT c.id as class_id, c.semester, sc.academic_year
    FROM student_classes sc
    JOIN classes c ON sc.class_id = c.id
    WHERE sc.student_id = ?
    ORDER BY sc.created_at DESC
    LIMIT 1
");
$stmt->bind_param("i", $student['id']);
$stmt->execute();
$classResult = $stmt->get_result();
$currentClass = $classResult->fetch_assoc();

// Now get marks for subjects in the current class
$marks = [];
$totalMarks = 0;
$totalObtained = 0;
$totalSubjects = 0;

if ($currentClass) {
    $stmt = $db->prepare("
        SELECT m.*, s.name as subject_name 
        FROM marks m
        JOIN subjects s ON m.subject_id = s.id
        WHERE m.student_id = ? AND m.class_id = ?
        ORDER BY s.name
    ");
    $stmt->bind_param("ii", $student['id'], $currentClass['class_id']);
    $stmt->execute();
    $marksResult = $stmt->get_result();

    while ($row = $marksResult->fetch_assoc()) {
        $marks[] = $row;
        $totalMarks += $row['total_marks'];
        $totalObtained += $row['marks_obtained'];
        $totalSubjects++;
    }
}

// Calculate overall percentage and result
$overallPercentage = 0;
if ($totalMarks > 0) {
    $overallPercentage = ($totalObtained / $totalMarks) * 100;
}
$overallResult = $overallPercentage >= 40 ? 'Pass' : 'Fail';

// Get fees status
$stmt = $db->prepare("
    SELECT * FROM fees 
    WHERE student_id = ?
    ORDER BY created_at DESC
    LIMIT 1
");
$stmt->bind_param("i", $student['id']);
$stmt->execute();
$feesResult = $stmt->get_result();
$fees = $feesResult->fetch_assoc();

// Get recent notifications
$notifications = getUserNotifications($_SESSION['user_id'], 5);

// Get enrolled subjects with department information
$stmt = $db->prepare("
    SELECT 
        s.id,
        s.name as subject_name,
        s.code as subject_code,
        d.name as department_name,
        ss.academic_year,
        t.name as teacher_name
    FROM student_subjects ss
    JOIN subjects s ON ss.subject_id = s.id
    LEFT JOIN departments d ON s.department_id = d.id
    LEFT JOIN teacher_subjects ts ON s.id = ts.subject_id AND ts.academic_year = ss.academic_year
    LEFT JOIN teachers t ON ts.teacher_id = t.id
    WHERE ss.student_id = ?
    ORDER BY s.name
");
$stmt->bind_param("i", $student['id']);
$stmt->execute();
$subjects = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

// Include header
$relativePath = '../';
include_once '../includes/header.php';
?>

<div class="dashboard">
    <h1>Welcome, <?php echo $student['name']; ?>!</h1>
    <div class="dashboard-card">
        <div class="grid" style="grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 1rem;">
            <div>
                <h4>Student ID</h4>
                <p><?php echo $student['user_id']; ?></p>
            </div>
            
            <div>
                <h4>Roll Number</h4>
                <p><?php echo $student['roll_number']; ?></p>
            </div>
            
            <div>
                <h4>Department</h4>
                <p><?php echo htmlspecialchars($student['department_name'] ?? 'Not Assigned'); ?></p>
            </div>
            
            <div>
                <h4>Class</h4>
                <p>
                    <?php if ($student['class_name']): ?>
                        <?php echo htmlspecialchars($student['class_name']); ?> 
                        (Semester <?php echo $student['semester']; ?>, Section <?php echo $student['section']; ?>)
                    <?php else: ?>
                        Not Assigned
                    <?php endif; ?>
                </p>
            </div>
            
            <div>
                <h4>Academic Year</h4>
                <p><?php echo htmlspecialchars($currentClass['academic_year'] ?? 'Not Set'); ?></p>
            </div>
            
            <div>
                <h4>Status</h4>
                <p>
                    <span class="badge badge-<?php echo $student['status'] === 'active' ? 'success' : 'danger'; ?>">
                        <?php echo ucfirst($student['status']); ?>
                    </span>
                </p>
            </div>
        </div>
    </div>
    
    <!-- Overview Stats -->
    <div class="dashboard-stats mt-3">
        <div class="stat-card">
            <i class="fas fa-calendar-check" style="font-size: 2rem; color: #28a745;"></i>
            <div class="stat-value"><?php echo number_format($attendancePercentage, 1); ?>%</div>
            <div class="stat-label">Attendance</div>
            <a href="<?php echo SITE_URL; ?>/student/attendance.php" class="btn btn-sm btn-success mt-3">View Details</a>
        </div>
        
        <div class="stat-card">
            <i class="fas fa-chart-line" style="font-size: 2rem; color: #007bff;"></i>
            <div class="stat-value"><?php echo $totalSubjects > 0 ? number_format($overallPercentage, 1) . '%' : 'N/A'; ?></div>
            <div class="stat-label">Current Semester Performance</div>
            <a href="<?php echo SITE_URL; ?>/student/marks.php" class="btn btn-sm btn-primary mt-3">View Marks</a>
        </div>
        
        <div class="stat-card">
            <i class="fas fa-money-bill-wave" style="font-size: 2rem; color: #ffc107;"></i>
            <div class="stat-value">
                <?php 
                if ($fees) {
                    $dueAmount = isset($fees['due_amount']) ? $fees['due_amount'] : ($fees['amount'] - $fees['paid_amount']);
                    echo $fees['payment_status'] === 'paid' ? 'Paid' : '₹' . number_format($dueAmount, 2) . ' Due';
                } else {
                    echo 'N/A';
                }
                ?>
            </div>
            <div class="stat-label">Fees Status</div>
            <a href="<?php echo SITE_URL; ?>/student/fees.php" class="btn btn-sm btn-warning mt-3">View Details</a>
        </div>
        
        <div class="stat-card">
            <i class="fas fa-bell" style="font-size: 2rem; color: #dc3545;"></i>
            <div class="stat-value"><?php echo getUnreadNotificationCount($_SESSION['user_id']); ?></div>
            <div class="stat-label">New Notifications</div>
            <a href="<?php echo SITE_URL; ?>/notifications.php" class="btn btn-sm btn-danger mt-3">View All</a>
        </div>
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
            <a href="<?php echo SITE_URL; ?>/student/attendance.php" class="btn btn-primary">View Full Attendance</a>
        </div>
    </div>
    
    <!-- Enrolled Subjects -->
    <div class="dashboard-card mt-3">
        <h3>Enrolled Subjects</h3>
        
        <?php if (empty($subjects)): ?>
            <p class="text-center">No subjects enrolled yet.</p>
        <?php else: ?>
            <div class="table-container">
                <table class="table table-hover">
                    <thead>
                        <tr>
                            <th>Subject Name</th>
                            <th>Subject Code</th>
                            <th>Department</th>
                            <th>Teacher</th>
                            <th>Academic Year</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($subjects as $subject): ?>
                            <tr>
                                <td><?php echo htmlspecialchars($subject['subject_name']); ?></td>
                                <td><?php echo htmlspecialchars($subject['subject_code']); ?></td>
                                <td><?php echo htmlspecialchars($subject['department_name'] ?? 'N/A'); ?></td>
                                <td><?php echo htmlspecialchars($subject['teacher_name'] ?? 'Not Assigned'); ?></td>
                                <td><?php echo htmlspecialchars($subject['academic_year']); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
    
    <!-- Assigned Subjects -->
    <div class="dashboard-card mt-3">
        <h3><i class="fas fa-book-open"></i> Assigned Subjects</h3>
        <?php if (empty($subjects)): ?>
            <p class="text-center">No subjects assigned yet.</p>
        <?php else: ?>
            <div class="table-container">
                <table class="table table-hover">
                    <thead>
                        <tr>
                            <th>Subject Code</th>
                            <th>Subject Name</th>
                            <th>Department</th>
                            <th>Academic Year</th>
                            <th>Teacher</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($subjects as $subject): ?>
                            <tr>
                                <td><?php echo htmlspecialchars($subject['subject_code']); ?></td>
                                <td><?php echo htmlspecialchars($subject['subject_name']); ?></td>
                                <td><?php echo htmlspecialchars($subject['department_name'] ?? 'N/A'); ?></td>
                                <td><?php echo htmlspecialchars($subject['academic_year']); ?></td>
                                <td><?php echo htmlspecialchars($subject['teacher_name'] ?? 'Not Assigned'); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
    
    <!-- Recent Marks -->
    <div class="dashboard-card mt-3">
        <h3><i class="fas fa-chart-line"></i> Recent Marks (Semester <?php echo $currentClass['semester'] ?? 'N/A'; ?>)</h3>
        
        <?php if (empty($marks)): ?>
            <p class="text-center">No marks available for the current semester.</p>
        <?php else: ?>
            <div class="table-container">
                <table>
                    <thead>
                        <tr>
                            <th>Subject</th>
                            <th>Marks Obtained</th>
                            <th>Total Marks</th>
                            <th>Percentage</th>
                            <th>Result</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($marks as $mark): ?>
                            <tr>
                                <td><?php echo $mark['subject_name']; ?></td>
                                <td><?php echo $mark['marks_obtained']; ?></td>
                                <td><?php echo $mark['total_marks']; ?></td>
                                <td>
                                    <?php 
                                    $percentage = ($mark['marks_obtained'] / $mark['total_marks']) * 100;
                                    echo number_format($percentage, 1) . '%';
                                    ?>
                                </td>
                                <td>
                                    <span class="badge badge-<?php echo $mark['result'] === 'pass' ? 'success' : 'danger'; ?>">
                                        <?php echo ucfirst($mark['result']); ?>
                                    </span>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        
                        <tr style="font-weight: bold;">
                            <td>Overall</td>
                            <td><?php echo $totalObtained; ?></td>
                            <td><?php echo $totalMarks; ?></td>
                            <td><?php echo number_format($overallPercentage, 1); ?>%</td>
                            <td>
                                <span class="badge badge-<?php echo $overallResult === 'Pass' ? 'success' : 'danger'; ?>">
                                    <?php echo $overallResult; ?>
                                </span>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            
            <div class="text-center mt-3">
                <a href="<?php echo SITE_URL; ?>/student/marks.php" class="btn btn-primary">View All Marks</a>
            </div>
        <?php endif; ?>
    </div>
    
    <!-- Leave Application Section -->
    <div class="dashboard-card mt-3">
        <h3><i class="fas fa-calendar-minus"></i> Leave Application</h3>
        
        <div class="row">
            <div class="col-md-6">
                <div class="card shadow-sm">
                    <div class="card-header bg-primary text-white">
                        <h5 class="mb-0">Apply for Leave</h5>
                    </div>
                    <div class="card-body">
                        <form action="<?php echo SITE_URL; ?>/student/leave_apply.php" method="post">
                            <input type="hidden" name="csrf_token" value="<?php echo generateCSRFToken(); ?>">
                            
                            <div class="form-group">
                                <label for="start_date">From Date</label>
                                <input type="date" id="start_date" name="start_date" class="form-control" required min="<?php echo date('Y-m-d'); ?>">
                            </div>
                            
                            <div class="form-group">
                                <label for="end_date">To Date</label>
                                <input type="date" id="end_date" name="end_date" class="form-control" required min="<?php echo date('Y-m-d'); ?>">
                            </div>
                            
                            <div class="form-group">
                                <label for="reason">Reason for Leave</label>
                                <textarea id="reason" name="reason" class="form-control" rows="3" required></textarea>
                            </div>
                            
                            <button type="submit" class="btn btn-primary btn-block">Submit Leave Application</button>
                        </form>
                    </div>
                </div>
            </div>
            
            <div class="col-md-6">
                <div class="card shadow-sm">
                    <div class="card-header bg-info text-white">
                        <h5 class="mb-0">Leave Status</h5>
                    </div>
                    <div class="card-body">
                        <?php
                        // Check if the student_leaves table exists, if not create it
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
                        
                        // Get recent leave applications
                        $stmt = $db->prepare("
                            SELECT * FROM student_leaves 
                            WHERE student_id = ? 
                            ORDER BY created_at DESC 
                            LIMIT 5
                        ");
                        $stmt->bind_param("i", $student['id']);
                        $stmt->execute();
                        $leavesResult = $stmt->get_result();
                        
                        if ($leavesResult->num_rows === 0) {
                            echo "<p class='text-center'>No leave applications found.</p>";
                        } else {
                            echo "<div class='table-responsive'>";
                            echo "<table class='table table-hover'>";
                            echo "<thead><tr><th>From</th><th>To</th><th>Days</th><th>Status</th></tr></thead>";
                            echo "<tbody>";
                            
                            while ($leave = $leavesResult->fetch_assoc()) {
                                $start = new DateTime($leave['start_date']);
                                $end = new DateTime($leave['end_date']);
                                $days = $start->diff($end)->days + 1;
                                
                                $statusClass = '';
                                switch ($leave['status']) {
                                    case 'approved':
                                        $statusClass = 'text-success';
                                        break;
                                    case 'rejected':
                                        $statusClass = 'text-danger';
                                        break;
                                    default:
                                        $statusClass = 'text-warning';
                                }
                                
                                echo "<tr>";
                                echo "<td>" . date('d M Y', strtotime($leave['start_date'])) . "</td>";
                                echo "<td>" . date('d M Y', strtotime($leave['end_date'])) . "</td>";
                                echo "<td>{$days}</td>";
                                echo "<td class='{$statusClass}'>" . ucfirst($leave['status']) . "</td>";
                                echo "</tr>";
                            }
                            
                            echo "</tbody></table></div>";
                        }
                        ?>
                        <div class="text-center mt-3">
                            <a href="<?php echo SITE_URL; ?>/student/leave_history.php" class="btn btn-outline-info">View All Applications</a>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Enhanced Attendance Section -->
    <div class="dashboard-card mt-3">
        <h3><i class="fas fa-user-check"></i> Attendance Tracker</h3>
        
        <div class="row">
            <div class="col-md-7">
                <div class="card shadow-sm">
                    <div class="card-header bg-success text-white">
                        <h5 class="mb-0">Monthly Attendance</h5>
                    </div>
                    <div class="card-body">
                        <?php
                        // Get monthly attendance for the last 6 months
                        $months = [];
                        $presentDays = [];
                        $absentDays = [];
                        
                        for ($i = 0; $i < 6; $i++) {
                            $month = date('Y-m', strtotime("-{$i} month"));
                            $months[] = date('M Y', strtotime("-{$i} month"));
                            
                            $stmt = $db->prepare("
                                SELECT 
                                    COUNT(*) as total_days,
                                    SUM(CASE WHEN status = 'present' THEN 1 ELSE 0 END) as present_days
                                FROM attendance
                                WHERE user_id = ? AND DATE_FORMAT(date, '%Y-%m') = ?
                            ");
                            $stmt->bind_param("ss", $_SESSION['user_id'], $month);
                            $stmt->execute();
                            $result = $stmt->get_result();
                            $monthData = $result->fetch_assoc();
                            
                            $presentDays[] = $monthData['present_days'] ?: 0;
                            $absentDays[] = ($monthData['total_days'] ?: 0) - ($monthData['present_days'] ?: 0);
                        }
                        
                        // Reverse arrays to show oldest to newest
                        $months = array_reverse($months);
                        $presentDays = array_reverse($presentDays);
                        $absentDays = array_reverse($absentDays);
                        ?>
                        
                        <!-- Attendance summary is displayed in text format instead of chart -->
                        <div class="attendance-summary mt-3">
                            <p>Your attendance data is available in the Attendance page for detailed view.</p>
                        </div>
                    </div>
                </div>
            </div>
            
            <div class="col-md-5">
                <div class="card shadow-sm h-100">
                    <div class="card-header bg-success text-white">
                        <h5 class="mb-0">Attendance Summary</h5>
                    </div>
                    <div class="card-body d-flex flex-column justify-content-center">
                        <div class="text-center mb-4">
                            <div class="progress-circle mx-auto" style="width: 150px; height: 150px;" data-value="<?php echo $attendancePercentage; ?>">
                                <div class="progress-circle-inner">
                                    <div class="progress-circle-text"><?php echo number_format($attendancePercentage, 1); ?>%</div>
                                </div>
                            </div>
                            <h5 class="mt-3">Overall Attendance</h5>
                        </div>
                        
                        <div class="row text-center">
                            <div class="col-4">
                                <h4 class="text-success"><?php echo $attendance['present_days'] ?: 0; ?></h4>
                                <p>Present</p>
                            </div>
                            <div class="col-4">
                                <h4 class="text-danger"><?php echo $attendance['total_days'] - $attendance['present_days']; ?></h4>
                                <p>Absent</p>
                            </div>
                            <div class="col-4">
                                <h4><?php echo $attendance['total_days'] ?: 0; ?></h4>
                                <p>Total</p>
                            </div>
                        </div>
                        
                        <div class="text-center mt-3">
                            <a href="<?php echo SITE_URL; ?>/student/attendance_detail.php" class="btn btn-outline-success">View Detailed Attendance</a>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Exam Results Section -->
    <div class="dashboard-card mt-3">
        <h3><i class="fas fa-graduation-cap"></i> Exam Results</h3>
        
        <div class="row">
            <div class="col-md-6">
                <div class="card shadow-sm">
                    <div class="card-header bg-primary text-white">
                        <h5 class="mb-0">Current Semester Marks</h5>
                    </div>
                    <div class="card-body">
                        <?php if (empty($marks)): ?>
                            <p class="text-center">No marks available for the current semester.</p>
                        <?php else: ?>
                            <div class="table-container">
                                <table class="table table-hover">
                                    <thead>
                                        <tr>
                                            <th>Subject</th>
                                            <th>Marks</th>
                                            <th>Grade</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($marks as $mark): 
                                            $percentage = ($mark['marks_obtained'] / $mark['total_marks']) * 100;
                                            $grade = '';
                                            $gradeClass = '';
                                            
                                            if ($percentage >= 90) {
                                                $grade = 'A+';
                                                $gradeClass = 'text-success';
                                            } else if ($percentage >= 80) {
                                                $grade = 'A';
                                                $gradeClass = 'text-success';
                                            } else if ($percentage >= 70) {
                                                $grade = 'B+';
                                                $gradeClass = 'text-success';
                                            } else if ($percentage >= 60) {
                                                $grade = 'B';
                                                $gradeClass = 'text-primary';
                                            } else if ($percentage >= 50) {
                                                $grade = 'C';
                                                $gradeClass = 'text-primary';
                                            } else if ($percentage >= 40) {
                                                $grade = 'D';
                                                $gradeClass = 'text-warning';
                                            } else {
                                                $grade = 'F';
                                                $gradeClass = 'text-danger';
                                            }
                                        ?>
                                            <tr>
                                                <td><?php echo $mark['subject_name']; ?></td>
                                                <td><?php echo $mark['marks_obtained']; ?> / <?php echo $mark['total_marks']; ?></td>
                                                <td class="<?php echo $gradeClass; ?>"><?php echo $grade; ?></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                            
                            <div class="text-center mt-3">
                                <a href="<?php echo SITE_URL; ?>/student/exam_results.php" class="btn btn-outline-primary">View All Results</a>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            
            <div class="col-md-6">
                <div class="card shadow-sm">
                    <div class="card-header bg-info text-white">
                        <h5 class="mb-0">Overall Academic Performance</h5>
                    </div>
                    <div class="card-body">
                        <?php
                        // Get marks for all semesters
                        $stmt = $db->prepare("
                            SELECT 
                                c.semester,
                                AVG((m.marks_obtained/m.total_marks)*100) as avg_percentage
                            FROM marks m
                            JOIN subject_classes sc ON m.subject_id = sc.subject_id
                            JOIN classes c ON sc.class_id = c.id
                            WHERE m.student_id = ?
                            GROUP BY c.semester
                            ORDER BY c.semester
                        ");
                        $stmt->bind_param("i", $student['id']);
                        $stmt->execute();
                        $semesterResult = $stmt->get_result();
                        
                        $semesters = [];
                        $percentages = [];
                        
                        while ($row = $semesterResult->fetch_assoc()) {
                            $semesters[] = "Sem " . $row['semester'];
                            $percentages[] = round($row['avg_percentage'], 1);
                        }
                        
                        if (empty($semesters)) {
                            echo "<p class='text-center'>No performance data available yet.</p>";
                        } else {
                        ?>
                            <!-- Performance data is displayed in text format instead of chart -->
                            
                            <div class="d-flex justify-content-between mt-4">
                                <div class="text-center">
                                    <h4 class="mb-0"><?php echo number_format($overallPercentage, 1); ?>%</h4>
                                    <p>Current Semester</p>
                                </div>
                                <div class="text-center">
                                    <h4 class="mb-0"><?php echo number_format(array_sum($percentages) / count($percentages), 1); ?>%</h4>
                                    <p>Overall CGPA</p>
                                </div>
                                <div class="text-center">
                                    <h4 class="mb-0 <?php echo $overallResult === 'Pass' ? 'text-success' : 'text-danger'; ?>">
                                        <?php echo $overallResult; ?>
                                    </h4>
                                    <p>Result</p>
                                </div>
                            </div>
                        <?php
                        }
                        ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <!-- CSS for Progress Circle -->
    <style>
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
    // Progress circle animation
    document.addEventListener('DOMContentLoaded', function() {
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
    });
    </script>
</div>

<?php include_once '../includes/footer.php'; ?> 