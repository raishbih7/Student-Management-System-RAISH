<?php
$pageTitle = 'Manage Student Marks';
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
$stmt = $db->prepare("SELECT id, department_id FROM teachers WHERE user_id = ?");
$stmt->bind_param("s", $_SESSION['user_id']);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    setFlashMessage('danger', 'Teacher profile not found.');
    redirect(SITE_URL . '/logout.php');
}

$teacher = $result->fetch_assoc();

// Get selected subject and class
$selectedSubjectId = isset($_GET['subject_id']) ? (int)$_GET['subject_id'] : 0;
$selectedClassId = isset($_GET['class_id']) ? (int)$_GET['class_id'] : 0;

// Validate if teacher is assigned to this subject and class
if ($selectedSubjectId > 0 && $selectedClassId > 0) {
    $stmt = $db->prepare("
        SELECT 1 
        FROM teacher_subjects 
        WHERE teacher_id = ? 
        AND subject_id = ? 
        AND class_id = ?
    ");
    $stmt->bind_param("iii", $teacher['id'], $selectedSubjectId, $selectedClassId);
    $stmt->execute();
    
    if ($stmt->get_result()->num_rows === 0) {
        setFlashMessage('danger', 'You are not authorized to manage marks for this subject and class.');
        redirect(SITE_URL . '/teacher/dashboard.php');
    }
}

// Get assigned subjects with class information
$stmt = $db->prepare("
    SELECT s.*, c.id as class_id, c.name as class_name, c.semester, c.section,
           ts.academic_year
    FROM subjects s
    JOIN teacher_subjects ts ON s.id = ts.subject_id
    JOIN classes c ON ts.class_id = c.id
    WHERE ts.teacher_id = ?
    ORDER BY s.name, c.semester
");
$stmt->bind_param("i", $teacher['id']);
$stmt->execute();
$subjectsResult = $stmt->get_result();
$subjects = [];

while ($row = $subjectsResult->fetch_assoc()) {
    $subjects[] = $row;
}

// Get students if subject and class are selected
$students = [];
$selectedExamType = isset($_GET['exam_type']) ? $_GET['exam_type'] : 'regular';
if ($selectedSubjectId > 0 && $selectedClassId > 0) {
    $stmt = $db->prepare("
        SELECT 
            s.id,
            s.name,
            s.roll_number,
            COALESCE(m.marks_obtained, 0) as marks_obtained,
            COALESCE(m.total_marks, 100) as total_marks,
            COALESCE(m.result, 'pending') as result,
            m.exam_date,
            m.exam_type,
            m.remarks
        FROM students s
        JOIN student_classes sc ON s.id = sc.student_id
        LEFT JOIN marks m ON s.id = m.student_id 
            AND m.subject_id = ? 
            AND m.class_id = ?
            AND m.exam_type = ?
        WHERE sc.class_id = ?
        AND sc.academic_year = (
            SELECT academic_year 
            FROM teacher_subjects 
            WHERE teacher_id = ? 
            AND subject_id = ? 
            AND class_id = ?
        )
        ORDER BY s.roll_number
    ");
    $stmt->bind_param("iisiiii", $selectedSubjectId, $selectedClassId, $selectedExamType, $selectedClassId, $teacher['id'], $selectedSubjectId, $selectedClassId);
    $stmt->execute();
    $studentsResult = $stmt->get_result();
    
    while ($row = $studentsResult->fetch_assoc()) {
        $students[] = $row;
    }
}

// Handle form submission for updating marks
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_marks'])) {
    $csrfToken = $_POST['csrf_token'] ?? '';
    
    if (!verifyCSRFToken($csrfToken)) {
        setFlashMessage('danger', 'Invalid form submission.');
        redirect(SITE_URL . '/teacher/manage-marks.php?subject_id=' . $selectedSubjectId . '&class_id=' . $selectedClassId . '&exam_type=' . $selectedExamType);
    }
    
    try {
        $db->beginTransaction();
        
        $subjectId = (int)$_POST['subject_id'];
        $classId = (int)$_POST['class_id'];
        $examDate = $_POST['exam_date'] ?? date('Y-m-d');
        $examType = $_POST['exam_type'] ?? 'regular';
        $totalMarks = (int)$_POST['total_marks'];
        
        // Validate teacher's authority
        $stmt = $db->prepare("
            SELECT 1 
            FROM teacher_subjects 
            WHERE teacher_id = ? 
            AND subject_id = ? 
            AND class_id = ?
        ");
        $stmt->bind_param("iii", $teacher['id'], $subjectId, $classId);
        $stmt->execute();
        
        if ($stmt->get_result()->num_rows === 0) {
            throw new Exception('You are not authorized to manage marks for this subject and class.');
        }
        
        // Update marks for each student
        if (isset($_POST['marks']) && is_array($_POST['marks'])) {
            $stmt = $db->prepare("
                INSERT INTO marks (
                    student_id, subject_id, class_id, exam_type,
                    marks_obtained, total_marks, exam_date, result, remarks
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE 
                    marks_obtained = VALUES(marks_obtained),
                    total_marks = VALUES(total_marks),
                    exam_date = VALUES(exam_date),
                    result = VALUES(result),
                    remarks = VALUES(remarks)
            ");
            
            foreach ($_POST['marks'] as $studentId => $marksData) {
                $studentId = (int)$studentId;
                $marksObtained = (float)$marksData['marks'];
                $remarks = trim($marksData['remarks'] ?? '');
                
                // Validate marks
                if ($marksObtained < 0 || $marksObtained > $totalMarks) {
                    throw new Exception("Invalid marks for student ID $studentId. Marks should be between 0 and $totalMarks.");
                }
                
                // Calculate result and grade
                $percentage = ($marksObtained / $totalMarks) * 100;
                $result = 'fail';
                $grade = 'F';
                
                if ($percentage >= 90) {
                    $result = 'pass';
                    $grade = 'A+';
                } elseif ($percentage >= 80) {
                    $result = 'pass';
                    $grade = 'A';
                } elseif ($percentage >= 70) {
                    $result = 'pass';
                    $grade = 'B';
                } elseif ($percentage >= 60) {
                    $result = 'pass';
                    $grade = 'C';
                } elseif ($percentage >= 50) {
                    $result = 'pass';
                    $grade = 'D';
                } elseif ($percentage >= 40) {
                    $result = 'pass';
                    $grade = 'E';
                }
                
                $remarks = $grade . ($remarks ? " - " . $remarks : "");
                
                $stmt->bind_param("iiisddsss", 
                    $studentId, 
                    $subjectId, 
                    $classId,
                    $examType,
                    $marksObtained, 
                    $totalMarks, 
                    $examDate, 
                    $result,
                    $remarks
                );
                $stmt->execute();
                
                // Add notification for student
                $message = "Your marks have been updated for " . $examType . " exam on " . date('M d, Y');
                $studentStmt = $db->prepare("SELECT user_id FROM students WHERE id = ?");
                $studentStmt->bind_param("i", $studentId);
                $studentStmt->execute();
                $studentResult = $studentStmt->get_result();
                if ($student = $studentResult->fetch_assoc()) {
                    addNotification($student['user_id'], 'marks_updated', $message);
                }
            }
        }
        
        $db->commit();
        setFlashMessage('success', 'Marks updated successfully.');
        redirect(SITE_URL . '/teacher/manage-marks.php?subject_id=' . $subjectId . '&class_id=' . $classId . '&exam_type=' . $examType);
        
    } catch (Exception $e) {
        $db->rollback();
        setFlashMessage('danger', 'Failed to update marks: ' . $e->getMessage());
    }
}

// Include header
$relativePath = '../';
include_once '../includes/header.php';
?>

<div class="dashboard">
    <div class="flex" style="justify-content: space-between; align-items: center;">
        <h1>Manage Student Marks</h1>
        <a href="<?php echo SITE_URL; ?>/teacher/dashboard.php" class="btn btn-secondary">
            <i class="fas fa-arrow-left"></i> Back to Dashboard
        </a>
    </div>
    
    <?php if (empty($subjects)): ?>
        <div class="alert alert-info mt-3">
            <i class="fas fa-info-circle"></i> You don't have any subjects assigned yet.
        </div>
    <?php else: ?>
        <!-- Subject Selection -->
        <div class="dashboard-card mt-3">
            <h3>Select Subject and Class</h3>
            <div class="row">
                <?php foreach ($subjects as $subject): ?>
                    <div class="col-md-4 mb-3">
                        <a href="?subject_id=<?php echo $subject['id']; ?>&class_id=<?php echo $subject['class_id']; ?>" 
                           class="card <?php echo ($selectedSubjectId === $subject['id'] && $selectedClassId === $subject['class_id']) ? 'bg-primary text-white' : ''; ?>"
                           style="text-decoration: none;">
                            <div class="card-body">
                                <h4><?php echo $subject['name']; ?></h4>
                                <p class="mb-0">
                                    Class: <?php echo $subject['class_name']; ?><br>
                                    Semester: <?php echo $subject['semester']; ?><br>
                                    Section: <?php echo $subject['section']; ?><br>
                                    Academic Year: <?php echo $subject['academic_year']; ?>
                                </p>
                            </div>
                        </a>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
        
        <?php if ($selectedSubjectId > 0 && $selectedClassId > 0): ?>
            <!-- Marks Form -->
            <div class="dashboard-card mt-3">
                <h3>Update Marks</h3>
                
                <?php if (empty($students)): ?>
                    <div class="alert alert-info">
                        <i class="fas fa-info-circle"></i> No students found in this class.
                    </div>
                <?php else: ?>
                    <form action="" method="post">
                        <input type="hidden" name="csrf_token" value="<?php echo generateCSRFToken(); ?>">
                        <input type="hidden" name="subject_id" value="<?php echo $selectedSubjectId; ?>">
                        <input type="hidden" name="class_id" value="<?php echo $selectedClassId; ?>">
                        <input type="hidden" name="update_marks" value="1">
                        
                        <div class="row mb-3">
                            <div class="col-md-3">
                                <div class="form-group">
                                    <label for="exam_type">Exam Type</label>
                                    <select name="exam_type" id="exam_type" class="form-control" required onchange="this.form.submit()">
                                        <option value="regular" <?php echo $selectedExamType === 'regular' ? 'selected' : ''; ?>>Regular</option>
                                        <option value="midterm" <?php echo $selectedExamType === 'midterm' ? 'selected' : ''; ?>>Mid Term</option>
                                        <option value="final" <?php echo $selectedExamType === 'final' ? 'selected' : ''; ?>>Final</option>
                                        <option value="assignment" <?php echo $selectedExamType === 'assignment' ? 'selected' : ''; ?>>Assignment</option>
                                    </select>
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div class="form-group">
                                    <label for="exam_date">Exam Date</label>
                                    <input type="date" name="exam_date" id="exam_date" class="form-control" value="<?php echo date('Y-m-d'); ?>" required>
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div class="form-group">
                                    <label for="total_marks">Total Marks</label>
                                    <input type="number" name="total_marks" id="total_marks" class="form-control" value="100" min="1" max="100" required>
                                </div>
                            </div>
                        </div>
                        
                        <div class="table-container">
                            <table class="table table-striped">
                                <thead>
                                    <tr>
                                        <th>Roll Number</th>
                                        <th>Student Name</th>
                                        <th>Marks Obtained</th>
                                        <th>Result</th>
                                        <th>Remarks</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($students as $student): ?>
                                        <tr>
                                            <td><?php echo $student['roll_number']; ?></td>
                                            <td><?php echo $student['name']; ?></td>
                                            <td>
                                                <input type="number" 
                                                       name="marks[<?php echo $student['id']; ?>][marks]" 
                                                       class="form-control" 
                                                       min="0" 
                                                       max="<?php echo $student['total_marks']; ?>" 
                                                       step="0.01"
                                                       value="<?php echo $student['marks_obtained']; ?>" 
                                                       required>
                                            </td>
                                            <td>
                                                <span class="badge badge-<?php echo $student['result'] === 'pass' ? 'success' : ($student['result'] === 'fail' ? 'danger' : 'warning'); ?>">
                                                    <?php echo ucfirst($student['result']); ?>
                                                </span>
                                            </td>
                                            <td>
                                                <input type="text" 
                                                       name="marks[<?php echo $student['id']; ?>][remarks]" 
                                                       class="form-control" 
                                                       value="<?php echo htmlspecialchars($student['remarks'] ?? ''); ?>" 
                                                       placeholder="Optional remarks">
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                        
                        <div class="mt-3 text-center">
                            <button type="submit" class="btn btn-primary btn-lg">
                                <i class="fas fa-save"></i> Save Marks
                            </button>
                        </div>
                    </form>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    <?php endif; ?>
</div>

<?php include_once '../includes/footer.php'; ?> 