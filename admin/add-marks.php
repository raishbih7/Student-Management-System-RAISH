<?php
$pageTitle = 'Add Marks for Student';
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

// Check if student ID is provided
if (!isset($_GET['student_id']) || empty($_GET['student_id'])) {
    setFlashMessage('danger', 'Student ID is required.');
    redirect(SITE_URL . '/admin/manage-students.php');
}

$studentId = (int)$_GET['student_id'];

// Get student details and class information
$stmt = $db->prepare("
    SELECT s.*, u.status, sc.class_id 
    FROM students s
    JOIN users u ON s.user_id = u.user_id
    LEFT JOIN student_classes sc ON s.id = sc.student_id
    WHERE s.id = ?
");
$stmt->bind_param("i", $studentId);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    setFlashMessage('danger', 'Student not found.');
    redirect(SITE_URL . '/admin/manage-students.php');
}

$student = $result->fetch_assoc();

// Check if student is assigned to a class
if (empty($student['class_id'])) {
    setFlashMessage('danger', 'Student is not assigned to any class. Please assign student to a class first.');
    redirect(SITE_URL . '/admin/manage-students.php');
}

// Get subjects assigned to the student
$subjects = [];
$stmt = $db->prepare("
    SELECT s.*, m.marks_obtained, m.total_marks, m.result 
    FROM subjects s
    LEFT JOIN marks m ON s.id = m.subject_id AND m.student_id = ?
    ORDER BY s.name ASC
");
$stmt->bind_param("i", $studentId);
$stmt->execute();
$result = $stmt->get_result();

while ($row = $result->fetch_assoc()) {
    $subjects[] = $row;
}

// Process form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrfToken = $_POST['csrf_token'] ?? '';
    
    // Validate CSRF token
    if (!verifyCSRFToken($csrfToken)) {
        setFlashMessage('danger', 'Invalid form submission. Please try again.');
        redirect(SITE_URL . '/admin/add-marks.php?student_id=' . $studentId);
    }
    
    $subjectMarks = $_POST['marks'] ?? [];
    $totalMarks = $_POST['total_marks'] ?? [];
    $examDate = $_POST['exam_date'] ?? date('Y-m-d');
    
    if (empty($subjectMarks)) {
        setFlashMessage('danger', 'No marks provided.');
    } else {
        $db->beginTransaction();
        $success = true;
        
        try {
            foreach ($subjectMarks as $subjectId => $marks) {
                $subjectId = (int)$subjectId;
                $marks = (float)$marks;
                
                // Validate marks (0-100)
                if ($marks < 0 || $marks > 100) {
                    throw new Exception("Marks must be between 0 and 100.");
                }
                
                // Get total marks for this subject (default to 100 if not provided)
                $totalMark = isset($totalMarks[$subjectId]) ? (float)$totalMarks[$subjectId] : 100;
                
                // Calculate result (pass/fail)
                $result = ($marks >= 40) ? 'pass' : 'fail';
                
                // Check if marks already exist for this subject
                $stmt = $db->prepare("SELECT 1 FROM marks WHERE student_id = ? AND subject_id = ?");
                $stmt->bind_param("ii", $studentId, $subjectId);
                $stmt->execute();
                $queryResult = $stmt->get_result();
                
                if ($queryResult->num_rows > 0) {
                    // Update existing marks
                    $stmt = $db->prepare("UPDATE marks SET marks_obtained = ?, total_marks = ?, exam_date = ?, result = ? WHERE student_id = ? AND subject_id = ?");
                    $stmt->bind_param("ddssii", $marks, $totalMark, $examDate, $result, $studentId, $subjectId);
                } else {
                    // Insert new marks
                    $stmt = $db->prepare("INSERT INTO marks (student_id, subject_id, class_id, marks_obtained, total_marks, exam_date, result) VALUES (?, ?, ?, ?, ?, ?, ?)");
                    $stmt->bind_param("iiiddss", $studentId, $subjectId, $student['class_id'], $marks, $totalMark, $examDate, $result);
                }
                
                $stmt->execute();
            }
            
            $db->commit();
            setFlashMessage('success', 'Marks added/updated successfully.');
            logActivity($_SESSION['user_id'], 'add_marks', "Added/updated marks for student #{$studentId}");
            redirect(SITE_URL . '/admin/view-student.php?id=' . $studentId);
        } catch (Exception $e) {
            $db->rollback();
            setFlashMessage('danger', 'Failed to add/update marks: ' . $e->getMessage());
        }
    }
}

// Include header
$relativePath = '../';
include_once '../includes/header.php';
?>

<div class="dashboard">
    <div class="flex" style="justify-content: space-between; align-items: center;">
        <h1>Add Marks for Student</h1>
        <a href="<?php echo SITE_URL; ?>/admin/view-student.php?id=<?php echo $studentId; ?>" class="btn btn-secondary">
            <i class="fas fa-arrow-left"></i> Back to Student Details
        </a>
    </div>
    
    <div class="dashboard-card mt-3">
        <div class="student-info mb-4">
            <h3><?php echo htmlspecialchars($student['name']); ?></h3>
            <p><strong>Roll Number:</strong> <?php echo htmlspecialchars($student['roll_number']); ?></p>
        </div>
        
        <?php if (empty($subjects)): ?>
            <div class="alert alert-info">
                No subjects found. Please assign subjects to this student first.
                <a href="<?php echo SITE_URL; ?>/admin/assign-subjects-to-student.php?student_id=<?php echo $studentId; ?>" class="btn btn-sm btn-primary ml-2">
                    Assign Subjects
                </a>
            </div>
        <?php else: ?>
            <form action="" method="post">
                <input type="hidden" name="csrf_token" value="<?php echo generateCSRFToken(); ?>">
                
                <div class="form-group">
                    <label for="exam_date">Exam Date <span class="text-danger">*</span></label>
                    <input type="date" name="exam_date" id="exam_date" class="form-control" value="<?php echo date('Y-m-d'); ?>" required>
                </div>
                
                <div class="table-container mt-4">
                    <table class="table table-striped">
                        <thead>
                            <tr>
                                <th>Subject</th>
                                <th>Code</th>
                                <th>Marks Obtained</th>
                                <th>Total Marks</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($subjects as $subject): ?>
                                <tr>
                                    <td><?php echo htmlspecialchars($subject['name']); ?></td>
                                    <td><?php echo htmlspecialchars($subject['code'] ?? 'N/A'); ?></td>
                                    <td>
                                        <input type="number" name="marks[<?php echo $subject['id']; ?>]" 
                                               class="form-control" min="0" max="100" step="0.01"
                                               value="<?php echo isset($subject['marks_obtained']) ? $subject['marks_obtained'] : ''; ?>">
                                    </td>
                                    <td>
                                        <input type="number" name="total_marks[<?php echo $subject['id']; ?>]" 
                                               class="form-control" min="0" max="100" step="0.01"
                                               value="<?php echo isset($subject['total_marks']) ? $subject['total_marks'] : '100'; ?>">
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                
                <div class="form-group mt-4 text-center">
                    <button type="submit" class="btn btn-primary btn-lg">
                        <i class="fas fa-save"></i> Save Marks
                    </button>
                </div>
            </form>
        <?php endif; ?>
    </div>
</div>

<?php include_once '../includes/footer.php'; ?>
