<?php
$pageTitle = 'My Exam Results';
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

// Get available semesters with marks
$stmt = $db->prepare("
    SELECT DISTINCT c.semester 
    FROM marks m
    JOIN classes c ON m.class_id = c.id
    WHERE m.student_id = ? 
    ORDER BY c.semester DESC
");
$stmt->bind_param("i", $student['id']);
$stmt->execute();
$semesterResult = $stmt->get_result();
$semesters = [];

while ($row = $semesterResult->fetch_assoc()) {
    $semesters[] = $row['semester'];
}

// Get selected semester
$selectedSemester = isset($_GET['semester']) ? (int)$_GET['semester'] : ($semesters ? $semesters[0] : 0);

// Get marks for selected semester
$marks = [];
$totalMarks = 0;
$totalObtained = 0;
$totalSubjects = 0;
$passedSubjects = 0;

if ($selectedSemester > 0) {
    $stmt = $db->prepare("
        SELECT m.*, s.name as subject_name 
        FROM marks m
        JOIN subjects s ON m.subject_id = s.id
        JOIN classes c ON m.class_id = c.id
        WHERE m.student_id = ? AND c.semester = ?
        ORDER BY s.name
    ");
    $stmt->bind_param("ii", $student['id'], $selectedSemester);
    $stmt->execute();
    $marksResult = $stmt->get_result();

    while ($row = $marksResult->fetch_assoc()) {
        $marks[] = $row;
        $totalMarks += $row['total_marks'];
        $totalObtained += $row['marks_obtained'];
        $totalSubjects++;
        
        if ($row['result'] === 'pass') {
            $passedSubjects++;
        }
    }
}

// Calculate overall percentage and grade
$overallPercentage = $totalMarks > 0 ? ($totalObtained / $totalMarks) * 100 : 0;

function getGrade($percentage) {
    if ($percentage >= 90) return ['A+', 'text-success'];
    if ($percentage >= 80) return ['A', 'text-success'];
    if ($percentage >= 70) return ['B+', 'text-primary'];
    if ($percentage >= 60) return ['B', 'text-primary'];
    if ($percentage >= 50) return ['C+', 'text-warning'];
    if ($percentage >= 40) return ['C', 'text-warning'];
    return ['F', 'text-danger'];
}

// Include header
$relativePath = '../';
include_once '../includes/header.php';
?>

<div class="dashboard">
    <div class="flex" style="justify-content: space-between; align-items: center;">
        <h1>My Exam Results</h1>
        <a href="<?php echo SITE_URL; ?>/student/dashboard.php" class="btn btn-secondary">
            <i class="fas fa-arrow-left"></i> Back to Dashboard
        </a>
    </div>
    
    <?php if (empty($semesters)): ?>
        <div class="alert alert-info mt-3">
            <i class="fas fa-info-circle"></i> No exam results available yet.
        </div>
    <?php else: ?>
        <!-- Semester Selection -->
        <div class="dashboard-card mt-3">
            <form action="" method="get" class="form-inline">
                <div class="form-group">
                    <label for="semester" class="mr-2">Select Semester:</label>
                    <select name="semester" id="semester" class="form-control" onchange="this.form.submit()">
                        <?php foreach ($semesters as $sem): ?>
                            <option value="<?php echo $sem; ?>" <?php echo $selectedSemester === $sem ? 'selected' : ''; ?>>
                                Semester <?php echo $sem; ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </form>
        </div>
        
        <!-- Results Summary -->
        <div class="row mt-3">
            <div class="col-md-3">
                <div class="card bg-primary text-white">
                    <div class="card-body">
                        <h5 class="card-title">Overall Percentage</h5>
                        <h2 class="card-text"><?php echo number_format($overallPercentage, 1); ?>%</h2>
                    </div>
                </div>
            </div>
            
            <div class="col-md-3">
                <div class="card bg-success text-white">
                    <div class="card-body">
                        <h5 class="card-title">Subjects Passed</h5>
                        <h2 class="card-text"><?php echo $passedSubjects; ?>/<?php echo $totalSubjects; ?></h2>
                    </div>
                </div>
            </div>
            
            <div class="col-md-3">
                <div class="card bg-info text-white">
                    <div class="card-body">
                        <h5 class="card-title">Total Marks</h5>
                        <h2 class="card-text"><?php echo $totalObtained; ?>/<?php echo $totalMarks; ?></h2>
                    </div>
                </div>
            </div>
            
            <div class="col-md-3">
                <div class="card <?php echo $overallPercentage >= 40 ? 'bg-success' : 'bg-danger'; ?> text-white">
                    <div class="card-body">
                        <h5 class="card-title">Overall Grade</h5>
                        <h2 class="card-text">
                            <?php 
                            list($grade, $class) = getGrade($overallPercentage);
                            echo $grade;
                            ?>
                        </h2>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Detailed Results -->
        <div class="dashboard-card mt-3">
            <h3><i class="fas fa-graduation-cap"></i> Subject-wise Results</h3>
            
            <div class="table-container mt-3">
                <table>
                    <thead>
                        <tr>
                            <th>Subject</th>
                            <th>Marks Obtained</th>
                            <th>Total Marks</th>
                            <th>Percentage</th>
                            <th>Grade</th>
                            <th>Result</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($marks as $mark): ?>
                            <?php 
                            $percentage = ($mark['marks_obtained'] / $mark['total_marks']) * 100;
                            list($grade, $gradeClass) = getGrade($percentage);
                            ?>
                            <tr>
                                <td><?php echo $mark['subject_name']; ?></td>
                                <td><?php echo $mark['marks_obtained']; ?></td>
                                <td><?php echo $mark['total_marks']; ?></td>
                                <td><?php echo number_format($percentage, 1); ?>%</td>
                                <td class="<?php echo $gradeClass; ?>"><?php echo $grade; ?></td>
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
        </div>
        
        <!-- Performance Chart -->
        <div class="dashboard-card mt-3">
            <h3><i class="fas fa-chart-line"></i> Performance Analysis</h3>
            <canvas id="performanceChart" style="width: 100%; height: 300px;"></canvas>
        </div>
        
        <script>
        // Performance Chart
        var ctx = document.getElementById('performanceChart').getContext('2d');
        var subjects = <?php echo json_encode(array_column($marks, 'subject_name')); ?>;
        var percentages = <?php echo json_encode(array_map(function($mark) {
            return ($mark['marks_obtained'] / $mark['total_marks']) * 100;
        }, $marks)); ?>;
        
        new Chart(ctx, {
            type: 'bar',
            data: {
                labels: subjects,
                datasets: [{
                    label: 'Subject Performance (%)',
                    data: percentages,
                    backgroundColor: 'rgba(54, 162, 235, 0.5)',
                    borderColor: 'rgba(54, 162, 235, 1)',
                    borderWidth: 1
                }]
            },
            options: {
                responsive: true,
                scales: {
                    y: {
                        beginAtZero: true,
                        max: 100
                    }
                }
            }
        });
        </script>
    <?php endif; ?>
</div>

<?php include_once '../includes/footer.php'; ?> 