<?php
$pageTitle = 'Manage Student Attendance';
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
        setFlashMessage('danger', 'You are not authorized to manage attendance for this subject and class.');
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
if ($selectedSubjectId > 0 && $selectedClassId > 0) {
    $stmt = $db->prepare("
        SELECT 
            s.id,
            s.user_id,
            s.name,
            s.roll_number,
            COALESCE(
                (SELECT COUNT(*) 
                FROM attendance a 
                WHERE a.user_id = s.user_id 
                AND a.subject_id = ? 
                AND a.class_id = ?
                AND a.status = 'present'
                AND a.date = CURDATE()
                AND a.role = 'student'
                ), 0
            ) as is_present_today
        FROM students s
        JOIN student_classes sc ON s.id = sc.student_id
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
    $stmt->bind_param("iiiiii", $selectedSubjectId, $selectedClassId, $selectedClassId, $teacher['id'], $selectedSubjectId, $selectedClassId);
    $stmt->execute();
    $studentsResult = $stmt->get_result();
    
    while ($row = $studentsResult->fetch_assoc()) {
        $students[] = $row;
    }
}

// Handle form submission for marking attendance
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['mark_attendance'])) {
    $csrfToken = $_POST['csrf_token'] ?? '';
    
    if (!verifyCSRFToken($csrfToken)) {
        setFlashMessage('danger', 'Invalid form submission.');
        redirect(SITE_URL . '/teacher/manage-attendance.php?subject_id=' . $selectedSubjectId . '&class_id=' . $selectedClassId);
    }
    
    try {
        $db->beginTransaction();
        
        $date = isset($_POST['date']) ? sanitize($_POST['date']) : date('Y-m-d');
        $subjectId = (int)$_POST['subject_id'];
        $classId = (int)$_POST['class_id'];
        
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
            throw new Exception('You are not authorized to mark attendance for this subject and class.');
        }
        
        // Delete existing attendance for today
        $stmt = $db->prepare("
            DELETE FROM attendance 
            WHERE subject_id = ? 
            AND class_id = ? 
            AND date = ?
            AND role = 'student'
        ");
        $stmt->bind_param("iis", $subjectId, $classId, $date);
        $stmt->execute();
        
        // Insert new attendance records
        if (isset($_POST['attendance']) && is_array($_POST['attendance'])) {
            $stmt = $db->prepare("
                INSERT INTO attendance (
                    user_id, subject_id, class_id, date, status, role
                ) VALUES (?, ?, ?, ?, ?, 'student')
            ");
            
            foreach ($_POST['attendance'] as $studentId => $status) {
                // Get student's user_id
                $studentStmt = $db->prepare("SELECT user_id FROM students WHERE id = ?");
                $studentStmt->bind_param("i", $studentId);
                $studentStmt->execute();
                $studentResult = $studentStmt->get_result();
                $student = $studentResult->fetch_assoc();
                
                if ($student) {
                    $status = $status === 'present' ? 'present' : 'absent';
                    
                    $stmt->bind_param("siiss", 
                        $student['user_id'], 
                        $subjectId, 
                        $classId, 
                        $date, 
                        $status
                    );
                    $stmt->execute();
                }
            }
        }
        
        $db->commit();
        setFlashMessage('success', 'Attendance marked successfully.');
        redirect(SITE_URL . '/teacher/manage-attendance.php?subject_id=' . $subjectId . '&class_id=' . $classId);
        
    } catch (Exception $e) {
        $db->rollback();
        setFlashMessage('danger', 'Failed to mark attendance: ' . $e->getMessage());
    }
}

// Include header
$relativePath = '../';
include_once '../includes/header.php';
?>

<div class="dashboard">
    <div class="flex" style="justify-content: space-between; align-items: center;">
        <h1>Manage Student Attendance</h1>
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
            <!-- Attendance Form -->
            <div class="dashboard-card mt-3">
                <h3>Mark Attendance for <?php echo date('d M Y'); ?></h3>
                
                <?php if (empty($students)): ?>
                    <div class="alert alert-info">
                        <i class="fas fa-info-circle"></i> No students found in this class.
                    </div>
                <?php else: ?>
                    <form action="" method="post">
                        <input type="hidden" name="csrf_token" value="<?php echo generateCSRFToken(); ?>">
                        <input type="hidden" name="subject_id" value="<?php echo $selectedSubjectId; ?>">
                        <input type="hidden" name="class_id" value="<?php echo $selectedClassId; ?>">
                        <input type="hidden" name="mark_attendance" value="1">
                        <div class="form-group mb-3">
                            <label for="attendance-date">Select Date:</label>
                            <input type="date" id="attendance-date" name="date" class="form-control" value="<?php echo isset($_GET['date']) ? $_GET['date'] : date('Y-m-d'); ?>" max="<?php echo date('Y-m-d'); ?>" required>
                        </div>
                        
                        <div class="table-container">
                            <table class="table table-striped">
                                <thead>
                                    <tr>
                                        <th>Roll Number</th>
                                        <th>Student Name</th>
                                        <th>Attendance</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($students as $student): ?>
                                        <tr>
                                            <td><?php echo $student['roll_number']; ?></td>
                                            <td><?php echo $student['name']; ?></td>
                                            <td>
                                                <div class="btn-group" role="group">
                                                    <input type="radio" 
                                                           class="btn-check" 
                                                           name="attendance[<?php echo $student['id']; ?>]" 
                                                           id="present-<?php echo $student['id']; ?>" 
                                                           value="present" 
                                                           <?php echo $student['is_present_today'] ? 'checked' : ''; ?>
                                                           required>
                                                    <label class="btn btn-outline-success" for="present-<?php echo $student['id']; ?>">
                                                        Present
                                                    </label>
                                                    
                                                    <input type="radio" 
                                                           class="btn-check" 
                                                           name="attendance[<?php echo $student['id']; ?>]" 
                                                           id="absent-<?php echo $student['id']; ?>" 
                                                           value="absent" 
                                                           <?php echo !$student['is_present_today'] ? 'checked' : ''; ?>
                                                           required>
                                                    <label class="btn btn-outline-danger" for="absent-<?php echo $student['id']; ?>">
                                                        Absent
                                                    </label>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                        
                        <div class="mt-3 text-center">
                            <button type="submit" class="btn btn-primary btn-lg">
                                <i class="fas fa-save"></i> Save Attendance
                            </button>
                        </div>
                    </form>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    <?php endif; ?>
</div>

<?php include_once '../includes/footer.php'; ?> 