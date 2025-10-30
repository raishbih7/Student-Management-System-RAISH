<?php
$pageTitle = 'Reports';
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

// Handle report generation
$reportType = isset($_GET['type']) ? sanitize($_GET['type']) : '';
$department = isset($_GET['department']) ? sanitize($_GET['department']) : '';
$semester = isset($_GET['semester']) ? (int)$_GET['semester'] : 0;
$fromDate = isset($_GET['from_date']) ? sanitize($_GET['from_date']) : date('Y-m-01'); // First day of current month
$toDate = isset($_GET['to_date']) ? sanitize($_GET['to_date']) : date('Y-m-t'); // Last day of current month
$subject = isset($_GET['subject']) ? (int)$_GET['subject'] : 0;

// Initialize variables
$reportData = [];
$reportTitle = '';
$chartData = [];

// Generate report based on type
if ($reportType === 'attendance') {
    $reportTitle = 'Attendance Report';
    
    // First get total users count for each role
    $totalUsersQuery = "
        SELECT 
            u.role,
            COUNT(DISTINCT u.user_id) as total_users
        FROM users u
        WHERE u.status = 'active'
        AND u.role IN ('student', 'teacher')
    ";
    
    if (!empty($department)) {
        $totalUsersQuery .= " AND (
            (u.role = 'student' AND u.user_id IN (
                SELECT s.user_id 
                FROM students s 
                JOIN student_classes sc ON s.id = sc.student_id 
                JOIN classes c ON sc.class_id = c.id 
                JOIN departments d ON c.department_id = d.id
                WHERE d.code = ?
            ))
            OR 
            (u.role = 'teacher' AND u.user_id IN (
                SELECT t.user_id 
                FROM teachers t 
                JOIN departments d ON t.department_id = d.id
                WHERE d.code = ?
            ))
        )";
    }
    
    $totalUsersQuery .= " GROUP BY u.role";
    
    $stmt = $db->prepare($totalUsersQuery);
    if (!empty($department)) {
        $stmt->bind_param("ss", $department, $department);
    }
    $stmt->execute();
    $totalUsersResult = $stmt->get_result();
    
    $totalUsers = [
        'student' => 0,
        'teacher' => 0
    ];
    
    while ($row = $totalUsersResult->fetch_assoc()) {
        $totalUsers[$row['role']] = $row['total_users'];
    }
    
    // Now get attendance data with proper counting
    $query = "
        SELECT 
            u.role,
            a.status,
            COUNT(DISTINCT CONCAT(a.user_id, DATE(a.date))) as count
        FROM attendance a
        JOIN users u ON a.user_id = u.user_id
        WHERE a.date BETWEEN ? AND ?
        AND u.status = 'active'
        AND u.role IN ('student', 'teacher')
    ";
    $params = [$fromDate, $toDate];
    $types = 'ss';
    
    if (!empty($department)) {
        $query .= " AND (
            (u.role = 'student' AND a.user_id IN (
                SELECT s.user_id 
                FROM students s 
                JOIN student_classes sc ON s.id = sc.student_id 
                JOIN classes c ON sc.class_id = c.id 
                JOIN departments d ON c.department_id = d.id
                WHERE d.code = ?
            ))
            OR 
            (u.role = 'teacher' AND a.user_id IN (
                SELECT t.user_id 
                FROM teachers t 
                JOIN departments d ON t.department_id = d.id
                WHERE d.code = ?
            ))
        )";
        $params[] = $department;
        $params[] = $department;
        $types .= 'ss';
    }
    
    $query .= " GROUP BY u.role, a.status";
    
    $stmt = $db->prepare($query);
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $result = $stmt->get_result();
    
    $attendanceSummary = [
        'student' => ['present' => 0, 'absent' => 0, 'total' => 0, 'percentage' => 0],
        'teacher' => ['present' => 0, 'absent' => 0, 'total' => 0, 'percentage' => 0]
    ];
    
    while ($row = $result->fetch_assoc()) {
        $attendanceSummary[$row['role']][$row['status']] = $row['count'];
    }
    
    // Calculate totals and percentages
    foreach (['student', 'teacher'] as $role) {
        $attendanceSummary[$role]['total'] = $attendanceSummary[$role]['present'] + $attendanceSummary[$role]['absent'];
        
        // Calculate percentage based on total attendance days
        $totalDays = (strtotime($toDate) - strtotime($fromDate)) / (60 * 60 * 24) + 1;
        $expectedAttendance = $totalUsers[$role] * $totalDays;
        
        if ($expectedAttendance > 0) {
            $attendanceSummary[$role]['percentage'] = round(
                ($attendanceSummary[$role]['present'] / $expectedAttendance) * 100, 
                2
            );
        }
    }
    
    $reportData = $attendanceSummary;
    
    // Chart data
    $chartData = [
        'labels' => ['Students', 'Teachers'],
        'datasets' => [
            [
                'label' => 'Present',
                'data' => [
                    $attendanceSummary['student']['present'],
                    $attendanceSummary['teacher']['present']
                ],
                'backgroundColor' => '#28a745'
            ],
            [
                'label' => 'Absent',
                'data' => [
                    $attendanceSummary['student']['absent'],
                    $attendanceSummary['teacher']['absent']
                ],
                'backgroundColor' => '#dc3545'
            ]
        ]
    ];
    
} elseif ($reportType === 'fees') {
    $reportTitle = 'Fee Collection Report';
    
    $query = "
        SELECT 
            d.id as department_id,
            d.name as department_name,
            SUM(f.amount) as total_fees,
            SUM(f.paid_amount) as fees_paid,
            SUM(f.amount - f.paid_amount) as due_amount
        FROM fees f
        JOIN students s ON f.student_id = s.id
        JOIN student_classes sc ON s.id = sc.student_id
        JOIN classes c ON sc.class_id = c.id
        JOIN departments d ON c.department_id = d.id
        WHERE 1=1
    ";
    $params = [];
    $types = '';
    
    if (!empty($department)) {
        $query .= " AND d.code = ?";
        $params[] = $department;
        $types .= 's';
    }
    
    if ($semester > 0) {
        $query .= " AND c.semester = ?";
        $params[] = $semester;
        $types .= 'i';
    }
    
    $query .= " GROUP BY d.id, d.name";
    
    $stmt = $db->prepare($query);
    if (!empty($params)) {
        $stmt->bind_param($types, ...$params);
    }
    $stmt->execute();
    $result = $stmt->get_result();
    
    $feeSummary = [];
    $labels = [];
    $totalFeesData = [];
    $feesPaidData = [];
    $dueAmountData = [];
    
    while ($row = $result->fetch_assoc()) {
        $feeSummary[$row['department_id']] = [
            'department_name' => $row['department_name'],
            'total_fees' => $row['total_fees'],
            'fees_paid' => $row['fees_paid'],
            'due_amount' => $row['due_amount']
        ];
        
        $labels[] = $row['department_name'];
        $totalFeesData[] = $row['total_fees'];
        $feesPaidData[] = $row['fees_paid'];
        $dueAmountData[] = $row['due_amount'];
    }
    
    $reportData = $feeSummary;
    
    // Chart data
    $chartData = [
        'labels' => $labels,
        'datasets' => [
            [
                'label' => 'Total Fees',
                'data' => $totalFeesData,
                'backgroundColor' => '#007bff'
            ],
            [
                'label' => 'Fees Paid',
                'data' => $feesPaidData,
                'backgroundColor' => '#28a745'
            ],
            [
                'label' => 'Due Amount',
                'data' => $dueAmountData,
                'backgroundColor' => '#dc3545'
            ]
        ]
    ];
    
} elseif ($reportType === 'marks') {
    $reportTitle = 'Student Performance Report';
    
    $query = "
        SELECT 
            s.id,
            s.name, 
            s.user_id,
            sub.name as subject_name,
            m.marks_obtained,
            m.total_marks,
            m.result,
            c.semester,
            d.name as department_name
        FROM marks m
        JOIN students s ON m.student_id = s.id
        JOIN subjects sub ON m.subject_id = sub.id
        JOIN classes c ON m.class_id = c.id
        JOIN departments d ON c.department_id = d.id
        WHERE 1=1
    ";
    $params = [];
    $types = '';
    
    if (!empty($department)) {
        $query .= " AND d.code = ?";
        $params[] = $department;
        $types .= 's';
    }
    
    if ($semester > 0) {
        $query .= " AND c.semester = ?";
        $params[] = $semester;
        $types .= 'i';
    }
    
    if ($subject > 0) {
        $query .= " AND m.subject_id = ?";
        $params[] = $subject;
        $types .= 'i';
    }
    
    $query .= " ORDER BY s.name, sub.name";
    
    $stmt = $db->prepare($query);
    if (!empty($params)) {
        $stmt->bind_param($types, ...$params);
    }
    $stmt->execute();
    $result = $stmt->get_result();
    
    $markSummary = [];
    $subjectPerformance = [];
    
    while ($row = $result->fetch_assoc()) {
        $markSummary[] = $row;
        
        if (!isset($subjectPerformance[$row['subject_name']])) {
            $subjectPerformance[$row['subject_name']] = [
                'pass' => 0,
                'fail' => 0,
                'total_marks' => 0,
                'students' => 0,
                'department' => $row['department_name'],
                'semester' => $row['semester']
            ];
        }
        
        $subjectPerformance[$row['subject_name']]['students']++;
        $subjectPerformance[$row['subject_name']]['total_marks'] += ($row['marks_obtained'] / $row['total_marks']) * 100;
        $subjectPerformance[$row['subject_name']][$row['result']]++;
    }
    
    // Calculate average percentage and pass percentage
    foreach ($subjectPerformance as $subject => $data) {
        if ($data['students'] > 0) {
            $subjectPerformance[$subject]['average'] = round($data['total_marks'] / $data['students'], 2);
            $subjectPerformance[$subject]['pass_percentage'] = round(($data['pass'] / $data['students']) * 100, 2);
        } else {
            $subjectPerformance[$subject]['average'] = 0;
            $subjectPerformance[$subject]['pass_percentage'] = 0;
        }
    }
    
    $reportData = [
        'marks' => $markSummary,
        'performance' => $subjectPerformance
    ];
    
    // Chart data
    $labels = [];
    $averageData = [];
    $passData = [];
    $failData = [];
    
    foreach ($subjectPerformance as $subject => $data) {
        $labels[] = $subject;
        $averageData[] = $data['average'];
        $passData[] = $data['pass'];
        $failData[] = $data['fail'];
    }
    
    $chartData = [
        'labels' => $labels,
        'datasets' => [
            [
                'label' => 'Average Percentage',
                'data' => $averageData,
                'backgroundColor' => '#007bff',
                'type' => 'line',
                'yAxisID' => 'y-axis-1'
            ],
            [
                'label' => 'Pass',
                'data' => $passData,
                'backgroundColor' => '#28a745',
                'yAxisID' => 'y-axis-2'
            ],
            [
                'label' => 'Fail',
                'data' => $failData,
                'backgroundColor' => '#dc3545',
                'yAxisID' => 'y-axis-2'
            ]
        ]
    ];
}

// Get departments for filter
$departments = DEPARTMENTS;

// Get semesters for filter
$semesters = [];
for ($i = 1; $i <= 8; $i++) {
    $semesters[$i] = "Semester $i";
}

// Get subjects for filter
$subjectsQuery = "
    SELECT s.id, s.name 
    FROM subjects s
    JOIN departments d ON s.department_id = d.id
    WHERE 1=1
";

if (!empty($department)) {
    $subjectsQuery .= " AND d.code = ?";
    $stmt = $db->prepare($subjectsQuery);
    $stmt->bind_param("s", $department);
} else {
    $stmt = $db->prepare($subjectsQuery);
}

$stmt->execute();
$subjectsResult = $stmt->get_result();
$subjects = [];

if ($subjectsResult) {
    while ($row = $subjectsResult->fetch_assoc()) {
        $subjects[$row['id']] = $row['name'];
    }
}

// Include header
$relativePath = '../';
include_once '../includes/header.php';
?>

<div class="dashboard">
    <div class="flex" style="justify-content: space-between; align-items: center;">
        <h1>Reports</h1>
        <a href="<?php echo SITE_URL; ?>/admin/dashboard.php" class="btn btn-secondary">
            <i class="fas fa-arrow-left"></i> Back to Dashboard
        </a>
    </div>
    
    <!-- Report Selection and Filters -->
    <div class="dashboard-card">
        <form action="" method="get" class="flex" style="gap: 1rem; flex-wrap: wrap;">
            <div>
                <label for="type">Report Type:</label>
                <select id="type" name="type" class="form-control" required>
                    <option value="">Select Report Type</option>
                    <option value="attendance" <?php echo $reportType === 'attendance' ? 'selected' : ''; ?>>Attendance Report</option>
                    <option value="fees" <?php echo $reportType === 'fees' ? 'selected' : ''; ?>>Fee Collection Report</option>
                    <option value="marks" <?php echo $reportType === 'marks' ? 'selected' : ''; ?>>Student Performance Report</option>
                </select>
            </div>
            
            <div>
                <label for="department">Department:</label>
                <select id="department" name="department" class="form-control">
                    <option value="">All Departments</option>
                    <?php foreach ($departments as $code => $name): ?>
                        <option value="<?php echo $code; ?>" <?php echo $department === $code ? 'selected' : ''; ?>>
                            <?php echo $name; ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            
            <div class="semester-filter" style="<?php echo $reportType === 'attendance' ? 'display: none;' : ''; ?>">
                <label for="semester">Semester:</label>
                <select id="semester" name="semester" class="form-control">
                    <option value="0">All Semesters</option>
                    <?php foreach ($semesters as $id => $name): ?>
                        <option value="<?php echo $id; ?>" <?php echo $semester === $id ? 'selected' : ''; ?>>
                            <?php echo $name; ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            
            <div class="date-filter" style="<?php echo $reportType !== 'attendance' ? 'display: none;' : ''; ?>">
                <label for="from_date">From Date:</label>
                <input type="date" id="from_date" name="from_date" class="form-control" value="<?php echo $fromDate; ?>">
            </div>
            
            <div class="date-filter" style="<?php echo $reportType !== 'attendance' ? 'display: none;' : ''; ?>">
                <label for="to_date">To Date:</label>
                <input type="date" id="to_date" name="to_date" class="form-control" value="<?php echo $toDate; ?>">
            </div>
            
            <div class="subject-filter" style="<?php echo $reportType !== 'marks' ? 'display: none;' : ''; ?>">
                <label for="subject">Subject:</label>
                <select id="subject" name="subject" class="form-control">
                    <option value="0">All Subjects</option>
                    <?php foreach ($subjects as $id => $name): ?>
                        <option value="<?php echo $id; ?>" <?php echo $subject === $id ? 'selected' : ''; ?>>
                            <?php echo $name; ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            
            <div style="align-self: flex-end;">
                <button type="submit" class="btn btn-primary">Generate Report</button>
                <?php if (!empty($reportType)): ?>
                    <button type="button" class="btn btn-success" onclick="window.print();">
                        <i class="fas fa-print"></i> Print Report
                    </button>
                <?php endif; ?>
            </div>
        </form>
    </div>
    
    <?php if (!empty($reportType)): ?>
        <!-- Report Display -->
        <div class="dashboard-card mt-3 print-section">
            <h2><?php echo $reportTitle; ?></h2>
            
            <div class="report-filters mb-3">
                <strong>Filters:</strong>
                <?php if (!empty($department)): ?>
                    <span class="badge badge-primary">Department: <?php echo getDepartmentName($department); ?></span>
                <?php endif; ?>
                
                <?php if ($semester > 0): ?>
                    <span class="badge badge-primary">Semester: <?php echo $semester; ?></span>
                <?php endif; ?>
                
                <?php if ($reportType === 'attendance'): ?>
                    <span class="badge badge-primary">Period: <?php echo date('M d, Y', strtotime($fromDate)); ?> to <?php echo date('M d, Y', strtotime($toDate)); ?></span>
                <?php endif; ?>
                
                <?php if ($reportType === 'marks' && $subject > 0 && isset($subjects[$subject])): ?>
                    <span class="badge badge-primary">Subject: <?php echo $subjects[$subject]; ?></span>
                <?php endif; ?>
            </div>
            
            <!-- Chart Display -->
            <div class="chart-container" style="position: relative; height: 300px;">
                <canvas id="reportChart"></canvas>
            </div>
            
            <!-- Attendance Report Display -->
            <?php if ($reportType === 'attendance'): ?>
                <div class="table-container mt-4">
                    <table>
                        <thead>
                            <tr>
                                <th>Role</th>
                                <th>Present</th>
                                <th>Absent</th>
                                <th>Total</th>
                                <th>Attendance %</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr>
                                <td>Students</td>
                                <td><?php echo $reportData['student']['present']; ?></td>
                                <td><?php echo $reportData['student']['absent']; ?></td>
                                <td><?php echo $reportData['student']['total']; ?></td>
                                <td>
                                    <div class="progress" style="height: 20px;">
                                        <div class="progress-bar <?php echo $reportData['student']['percentage'] >= 75 ? 'bg-success' : ($reportData['student']['percentage'] >= 50 ? 'bg-warning' : 'bg-danger'); ?>" 
                                             role="progressbar" 
                                             style="width: <?php echo $reportData['student']['percentage']; ?>%;" 
                                             aria-valuenow="<?php echo $reportData['student']['percentage']; ?>" 
                                             aria-valuemin="0" 
                                             aria-valuemax="100">
                                            <?php echo $reportData['student']['percentage']; ?>%
                                        </div>
                                    </div>
                                </td>
                            </tr>
                            <tr>
                                <td>Teachers</td>
                                <td><?php echo $reportData['teacher']['present']; ?></td>
                                <td><?php echo $reportData['teacher']['absent']; ?></td>
                                <td><?php echo $reportData['teacher']['total']; ?></td>
                                <td>
                                    <div class="progress" style="height: 20px;">
                                        <div class="progress-bar <?php echo $reportData['teacher']['percentage'] >= 75 ? 'bg-success' : ($reportData['teacher']['percentage'] >= 50 ? 'bg-warning' : 'bg-danger'); ?>" 
                                             role="progressbar" 
                                             style="width: <?php echo $reportData['teacher']['percentage']; ?>%;" 
                                             aria-valuenow="<?php echo $reportData['teacher']['percentage']; ?>" 
                                             aria-valuemin="0" 
                                             aria-valuemax="100">
                                            <?php echo $reportData['teacher']['percentage']; ?>%
                                        </div>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            
            <!-- Fee Report Display -->
            <?php elseif ($reportType === 'fees'): ?>
                <div class="table-container mt-4">
                    <table>
                        <thead>
                            <tr>
                                <th>Department</th>
                                <th>Total Fees</th>
                                <th>Fees Paid</th>
                                <th>Due Amount</th>
                                <th>Collection %</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($reportData as $deptId => $data): ?>
                                <tr>
                                    <td><?php echo $data['department_name']; ?></td>
                                    <td>₹<?php echo number_format($data['total_fees'], 2); ?></td>
                                    <td>₹<?php echo number_format($data['fees_paid'], 2); ?></td>
                                    <td>₹<?php echo number_format($data['due_amount'], 2); ?></td>
                                    <td>
                                        <?php 
                                        echo $data['total_fees'] > 0 ? round(($data['fees_paid'] / $data['total_fees']) * 100, 2) : 0; 
                                        ?>%
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            
            <!-- Marks Report Display -->
            <?php elseif ($reportType === 'marks'): ?>
                <!-- Subject Performance Summary -->
                <div class="table-container mt-4">
                    <h4>Subject Performance Summary</h4>
                    <table>
                        <thead>
                            <tr>
                                <th>Subject</th>
                                <th>Department</th>
                                <th>Semester</th>
                                <th>Total Students</th>
                                <th>Pass</th>
                                <th>Fail</th>
                                <th>Pass %</th>
                                <th>Average %</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($reportData['performance'] as $subject => $data): ?>
                                <tr>
                                    <td><?php echo $subject; ?></td>
                                    <td><?php echo $data['department']; ?></td>
                                    <td><?php echo $data['semester']; ?></td>
                                    <td><?php echo $data['students']; ?></td>
                                    <td><?php echo $data['pass']; ?></td>
                                    <td><?php echo $data['fail']; ?></td>
                                    <td>
                                        <div class="progress" style="height: 20px;">
                                            <div class="progress-bar <?php echo $data['pass_percentage'] >= 75 ? 'bg-success' : ($data['pass_percentage'] >= 50 ? 'bg-warning' : 'bg-danger'); ?>" 
                                                 role="progressbar" 
                                                 style="width: <?php echo $data['pass_percentage']; ?>%;" 
                                                 aria-valuenow="<?php echo $data['pass_percentage']; ?>" 
                                                 aria-valuemin="0" 
                                                 aria-valuemax="100">
                                                <?php echo $data['pass_percentage']; ?>%
                                            </div>
                                        </div>
                                    </td>
                                    <td>
                                        <div class="progress" style="height: 20px;">
                                            <div class="progress-bar <?php echo $data['average'] >= 75 ? 'bg-success' : ($data['average'] >= 50 ? 'bg-warning' : 'bg-danger'); ?>" 
                                                 role="progressbar" 
                                                 style="width: <?php echo $data['average']; ?>%;" 
                                                 aria-valuenow="<?php echo $data['average']; ?>" 
                                                 aria-valuemin="0" 
                                                 aria-valuemax="100">
                                                <?php echo $data['average']; ?>%
                                            </div>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                
                <!-- Detailed Marks List -->
                <div class="table-container mt-4">
                    <h4>Detailed Student Marks</h4>
                    <table>
                        <thead>
                            <tr>
                                <th>Student ID</th>
                                <th>Name</th>
                                <th>Subject</th>
                                <th>Department</th>
                                <th>Semester</th>
                                <th>Marks</th>
                                <th>Percentage</th>
                                <th>Result</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($reportData['marks'] as $mark): ?>
                                <tr>
                                    <td><?php echo $mark['user_id']; ?></td>
                                    <td><?php echo $mark['name']; ?></td>
                                    <td><?php echo $mark['subject_name']; ?></td>
                                    <td><?php echo $mark['department_name']; ?></td>
                                    <td><?php echo $mark['semester']; ?></td>
                                    <td><?php echo $mark['marks_obtained']; ?> / <?php echo $mark['total_marks']; ?></td>
                                    <td>
                                        <?php 
                                        $percentage = round(($mark['marks_obtained'] / $mark['total_marks']) * 100, 2);
                                        ?>
                                        <div class="progress" style="height: 20px;">
                                            <div class="progress-bar <?php echo $percentage >= 75 ? 'bg-success' : ($percentage >= 50 ? 'bg-warning' : 'bg-danger'); ?>" 
                                                 role="progressbar" 
                                                 style="width: <?php echo $percentage; ?>%;" 
                                                 aria-valuenow="<?php echo $percentage; ?>" 
                                                 aria-valuemin="0" 
                                                 aria-valuemax="100">
                                                <?php echo $percentage; ?>%
                                            </div>
                                        </div>
                                    </td>
                                    <td>
                                        <span class="badge badge-<?php echo $mark['result'] === 'pass' ? 'success' : 'danger'; ?>">
                                            <?php echo ucfirst($mark['result']); ?>
                                        </span>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    <?php else: ?>
        <!-- No Report Selected -->
        <div class="dashboard-card mt-3">
            <div class="alert alert-info">
                Please select a report type to generate a report.
            </div>
        </div>
    <?php endif; ?>
</div>

<style>
@media print {
    body * {
        visibility: hidden;
    }
    .print-section, .print-section * {
        visibility: visible;
    }
    .print-section {
        position: absolute;
        left: 0;
        top: 0;
        width: 100%;
    }
    .dashboard-card {
        border: none;
        box-shadow: none;
    }
}
</style>

<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function() {
    // Show/hide filters based on report type
    document.getElementById('type').addEventListener('change', function() {
        var reportType = this.value;
        var dateFilters = document.querySelectorAll('.date-filter');
        var semesterFilter = document.querySelectorAll('.semester-filter');
        var subjectFilter = document.querySelectorAll('.subject-filter');
        
        dateFilters.forEach(function(filter) {
            filter.style.display = reportType === 'attendance' ? 'block' : 'none';
        });
        
        semesterFilter.forEach(function(filter) {
            filter.style.display = reportType === 'attendance' ? 'none' : 'block';
        });
        
        subjectFilter.forEach(function(filter) {
            filter.style.display = reportType === 'marks' ? 'block' : 'none';
        });
    });
    
    // Initialize chart if data is available
    <?php if (!empty($chartData)): ?>
        var ctx = document.getElementById('reportChart').getContext('2d');
        var chartData = <?php echo json_encode($chartData); ?>;
        
        <?php if ($reportType === 'marks'): ?>
            var myChart = new Chart(ctx, {
                type: 'bar',
                data: chartData,
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    scales: {
                        'y-axis-1': {
                            type: 'linear',
                            position: 'left',
                            title: {
                                display: true,
                                text: 'Average Percentage'
                            }
                        },
                        'y-axis-2': {
                            type: 'linear',
                            position: 'right',
                            title: {
                                display: true,
                                text: 'Number of Students'
                            }
                        }
                    }
                }
            });
        <?php else: ?>
            var myChart = new Chart(ctx, {
                type: 'bar',
                data: chartData,
                options: {
                    responsive: true,
                    maintainAspectRatio: false
                }
            });
        <?php endif; ?>
    <?php endif; ?>
});
</script>

<?php include_once '../includes/footer.php'; ?> 