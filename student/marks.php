<?php
$pageTitle = 'My Marks';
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

// Get student ID
$stmt = $db->prepare("SELECT id FROM students WHERE user_id = ?");
$stmt->bind_param("s", $_SESSION['user_id']);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    setFlashMessage('danger', 'Student profile not found.');
    redirect(SITE_URL . '/logout.php');
}

$student = $result->fetch_assoc();
$studentId = $student['id'];

// Get current semester from classes table
$stmt = $db->prepare("
    SELECT c.semester
    FROM student_classes sc
    JOIN classes c ON sc.class_id = c.id
    WHERE sc.student_id = ?
    ORDER BY sc.created_at DESC
    LIMIT 1
");
$stmt->bind_param("i", $studentId);
$stmt->execute();
$classResult = $stmt->get_result();
$currentClass = $classResult->fetch_assoc();
$currentSemester = $currentClass['semester'] ?? 1; // Default to semester 1 if not found

// Get selected semester (default to current semester)
$selectedSemester = isset($_GET['semester']) ? (int)$_GET['semester'] : $currentSemester;

// Get all semesters with marks
$stmt = $db->prepare("
    SELECT DISTINCT c.semester 
    FROM marks m
    JOIN classes c ON m.class_id = c.id
    WHERE m.student_id = ? 
    ORDER BY c.semester
");
$stmt->bind_param("i", $studentId);
$stmt->execute();
$semestersResult = $stmt->get_result();
$semesters = [];

while ($row = $semestersResult->fetch_assoc()) {
    $semesters[] = $row['semester'];
}

// If no marks found in any semester
if (empty($semesters)) {
    $hasMarks = false;
} else {
    $hasMarks = true;
    
    // Ensure selected semester is valid
    if (!in_array($selectedSemester, $semesters)) {
        $selectedSemester = $semesters[0];
    }
    
    // Get marks for selected semester
    $stmt = $db->prepare("
        SELECT m.*, s.name as subject_name, c.semester
        FROM marks m
        JOIN subjects s ON m.subject_id = s.id
        JOIN classes c ON m.class_id = c.id
        WHERE m.student_id = ? AND c.semester = ?
        ORDER BY s.name
    ");
    $stmt->bind_param("ii", $studentId, $selectedSemester);
    $stmt->execute();
    $marksResult = $stmt->get_result();
    $marks = [];
    $totalMarks = 0;
    $totalObtained = 0;
    $totalSubjects = 0;
    $passedSubjects = 0;
    
    while ($row = $marksResult->fetch_assoc()) {
        $marks[] = $row;
        $totalMarks += $row['total_marks'];
        $totalObtained += $row['marks_obtained'];
        $totalSubjects++;
        
        if ($row['result'] === 'pass') {
            $passedSubjects++;
        }
    }
    
    // Calculate overall percentage and result
    $overallPercentage = 0;
    if ($totalMarks > 0) {
        $overallPercentage = ($totalObtained / $totalMarks) * 100;
    }
    $overallResult = $overallPercentage >= 40 ? 'Pass' : 'Fail';
    
    // Get grade based on percentage
    $grade = '';
    if ($overallPercentage >= 90) {
        $grade = 'A+';
    } elseif ($overallPercentage >= 80) {
        $grade = 'A';
    } elseif ($overallPercentage >= 70) {
        $grade = 'B+';
    } elseif ($overallPercentage >= 60) {
        $grade = 'B';
    } elseif ($overallPercentage >= 50) {
        $grade = 'C+';
    } elseif ($overallPercentage >= 40) {
        $grade = 'C';
    } else {
        $grade = 'F';
    }
}

// Include header
$relativePath = '../';
include_once '../includes/header.php';
?>

<div class="dashboard">
    <div class="flex" style="justify-content: space-between; align-items: center;">
        <h1>My Marks</h1>
        <a href="<?php echo SITE_URL; ?>/student/dashboard.php" class="btn btn-secondary">
            <i class="fas fa-arrow-left"></i> Back to Dashboard
        </a>
    </div>
    
    <?php if (!$hasMarks): ?>
        <div class="dashboard-card mt-3">
            <p class="text-center">No marks records found for any semester.</p>
        </div>
    <?php else: ?>
        <!-- Semester Selector -->
        <div class="dashboard-card mt-3">
            <h3>Select Semester</h3>
            <div class="flex" style="gap: 0.5rem; flex-wrap: wrap;">
                <?php foreach ($semesters as $semester): ?>
                    <a href="<?php echo SITE_URL; ?>/student/marks.php?semester=<?php echo $semester; ?>" 
                       class="btn <?php echo $semester === $selectedSemester ? 'btn-primary' : 'btn-secondary'; ?>">
                        Semester <?php echo $semester; ?>
                    </a>
                <?php endforeach; ?>
            </div>
        </div>
        
        <!-- Semester Overview -->
        <div class="dashboard-card mt-3">
            <h3>Semester <?php echo $selectedSemester; ?> Overview</h3>
            
            <div class="grid" style="grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 1rem; margin-top: 1rem;">
                <div class="stat-card">
                    <div class="stat-value"><?php echo $totalSubjects; ?></div>
                    <div class="stat-label">Total Subjects</div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-value"><?php echo $passedSubjects; ?></div>
                    <div class="stat-label">Subjects Passed</div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-value"><?php echo $totalSubjects - $passedSubjects; ?></div>
                    <div class="stat-label">Subjects Failed</div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-value"><?php echo number_format($overallPercentage, 1); ?>%</div>
                    <div class="stat-label">Overall Percentage</div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-value"><?php echo $grade; ?></div>
                    <div class="stat-label">Grade</div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-value">
                        <span class="badge badge-<?php echo $overallResult === 'Pass' ? 'success' : 'danger'; ?>" style="font-size: 1.2rem; padding: 0.5rem;">
                            <?php echo $overallResult; ?>
                        </span>
                    </div>
                    <div class="stat-label">Final Result</div>
                </div>
            </div>
        </div>
        
        <!-- Subject-wise Marks -->
        <div class="dashboard-card mt-3">
            <h3>Subject-wise Marks</h3>
            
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
                            <td>Total</td>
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
        </div>
        
        <!-- Performance Graph -->
        <div class="dashboard-card mt-3">
            <h3>Performance Visualization</h3>
            
            <div style="margin-top: 1rem;">
                <h4>Subject Performance</h4>
                <div class="chart-container" style="height: 250px;">
                    <?php foreach ($marks as $mark): 
                        $percentage = ($mark['marks_obtained'] / $mark['total_marks']) * 100;
                        $color = $percentage >= 40 ? '#28a745' : '#dc3545';
                    ?>
                        <div style="margin-bottom: 1rem;">
                            <div style="display: flex; align-items: center; margin-bottom: 0.5rem;">
                                <div style="width: 150px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">
                                    <?php echo $mark['subject_name']; ?>
                                </div>
                                <div style="flex-grow: 1; margin-left: 1rem;">
                                    <div class="progress" style="height: 25px; background-color: #f5f5f5; border-radius: 5px; overflow: hidden;">
                                        <div class="progress-bar" role="progressbar" 
                                            style="width: <?php echo $percentage; ?>%; background-color: <?php echo $color; ?>; height: 100%; text-align: left; padding-left: 1rem; line-height: 25px; color: white;">
                                            <?php echo number_format($percentage, 1); ?>%
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    <?php endif; ?>
</div>

<?php include_once '../includes/footer.php'; ?> 