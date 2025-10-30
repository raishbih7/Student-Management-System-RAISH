<?php
$pageTitle = 'View Students';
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

// Get selected subject
$selectedSubjectId = isset($_GET['subject_id']) ? (int)$_GET['subject_id'] : 0;

// Get assigned subjects
$stmt = $db->prepare("
    SELECT s.* 
    FROM subjects s
    JOIN teacher_subjects ts ON s.id = ts.subject_id
    WHERE ts.teacher_id = ?
    ORDER BY s.name
");
$stmt->bind_param("i", $teacher['id']);
$stmt->execute();
$subjectsResult = $stmt->get_result();
$subjects = [];

while ($row = $subjectsResult->fetch_assoc()) {
    $subjects[] = $row;
}

// Get students if subject is selected
$students = [];
if ($selectedSubjectId > 0) {
    // Validate if teacher is assigned to this subject
    $stmt = $db->prepare("SELECT 1 FROM teacher_subjects WHERE teacher_id = ? AND subject_id = ?");
    $stmt->bind_param("ii", $teacher['id'], $selectedSubjectId);
    $stmt->execute();
    
    if ($stmt->get_result()->num_rows === 0) {
        setFlashMessage('danger', 'You are not authorized to view students for this subject.');
        redirect(SITE_URL . '/teacher/students.php');
    }
    
    // Get students enrolled in the subject
    $stmt = $db->prepare("
        SELECT
            s.id,
            s.name,
            s.roll_number,
            s.email,
            c.name as class_name,
            COALESCE(m.marks_obtained, 0) as marks_obtained,
            COALESCE(m.total_marks, 100) as total_marks,
            COALESCE(m.result, 'pending') as result,
            (
                SELECT COUNT(*)
                FROM attendance a
                WHERE a.user_id = s.user_id
                AND a.subject_id = ? 
                AND a.status = 'present'
            ) as present_days,
            (
                SELECT COUNT(*)
                FROM attendance a
                WHERE a.user_id = s.user_id
                AND a.subject_id = ?
            ) as total_days
        FROM students s
        JOIN student_subjects ss ON s.id = ss.student_id
        JOIN classes c ON ss.class_id = c.id
        LEFT JOIN marks m ON s.id = m.student_id AND m.subject_id = ?
        WHERE ss.subject_id = ?
        ORDER BY s.roll_number
    ");
    $stmt->bind_param("iiii", $selectedSubjectId, $selectedSubjectId, $selectedSubjectId, $selectedSubjectId);
    $stmt->execute();
    $studentsResult = $stmt->get_result();
    
    while ($row = $studentsResult->fetch_assoc()) {
        $students[] = $row;
    }
}

// Include header
$relativePath = '../';
include_once '../includes/header.php';
?>

<div class="dashboard">
    <div class="flex" style="justify-content: space-between; align-items: center;">
        <h1>View Students</h1>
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
            <h3>Select Subject</h3>
            <div class="row">
                <?php foreach ($subjects as $subject): ?>
                    <div class="col-md-4 mb-3">
                        <a href="?subject_id=<?php echo $subject['id']; ?>" 
                           class="card <?php echo $selectedSubjectId === $subject['id'] ? 'bg-primary text-white' : ''; ?>"
                           style="text-decoration: none;">
                            <div class="card-body">
                                <h4><?php echo $subject['name']; ?></h4>
                                <p class="mb-0"><?php echo getDepartmentName($subject['department_id']); ?></p>
                            </div>
                        </a>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
        
        <?php if ($selectedSubjectId > 0): ?>
            <!-- Students List -->
            <div class="dashboard-card mt-3">
                <h3>Enrolled Students</h3>
                
                <?php if (empty($students)): ?>
                    <div class="alert alert-info">
                        <i class="fas fa-info-circle"></i> No students are currently enrolled in this subject.
                    </div>
                <?php else: ?>
                    <div class="table-container">
                        <table class="table table-striped">
                            <thead>
                                <tr>
                                    <th>Roll Number</th>
                                    <th>Student Name</th>
                                    <th>Class</th>
                                    <th>Email</th>
                                    <th>Marks</th>
                                    <th>Result</th>
                                    <th>Attendance</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($students as $student): ?>
                                    <tr>
                                        <td><?php echo $student['roll_number']; ?></td>
                                        <td><?php echo $student['name']; ?></td>
                                        <td><?php echo $student['class_name']; ?></td>
                                        <td><?php echo $student['email']; ?></td>
                                        <td>
                                            <?php 
                                            if ($student['marks_obtained'] > 0) {
                                                echo $student['marks_obtained'] . ' / ' . $student['total_marks'];
                                                echo ' (' . number_format(($student['marks_obtained'] / $student['total_marks']) * 100, 1) . '%)';
                                            } else {
                                                echo 'Not marked';
                                            }
                                            ?>
                                        </td>
                                        <td>
                                            <span class="badge badge-<?php echo getResultBadgeClass($student['result']); ?>">
                                                <?php echo ucfirst($student['result']); ?>
                                            </span>
                                        </td>
                                        <td>
                                            <?php
                                            $attendancePercentage = $student['total_days'] > 0 
                                                ? ($student['present_days'] / $student['total_days']) * 100 
                                                : 0;
                                            $attendanceBadgeClass = $attendancePercentage >= 75 
                                                ? 'success' 
                                                : ($attendancePercentage >= 60 ? 'warning' : 'danger');
                                            ?>
                                            <span class="badge badge-<?php echo $attendanceBadgeClass; ?>">
                                                <?php 
                                                echo $student['present_days'] . '/' . $student['total_days'];
                                                echo ' (' . number_format($attendancePercentage, 1) . '%)';
                                                ?>
                                            </span>
                                        </td>
                                        <td>
                                            <div class="btn-group">
                                                <a href="<?php echo SITE_URL; ?>/teacher/manage-marks.php?subject_id=<?php echo $selectedSubjectId; ?>&student_id=<?php echo $student['id']; ?>" 
                                                   class="btn btn-sm btn-primary">
                                                    <i class="fas fa-pen"></i> Marks
                                                </a>
                                                <a href="<?php echo SITE_URL; ?>/teacher/manage-attendance.php?subject_id=<?php echo $selectedSubjectId; ?>&student_id=<?php echo $student['id']; ?>" 
                                                   class="btn btn-sm btn-success">
                                                    <i class="fas fa-calendar-check"></i> Attendance
                                                </a>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    <?php endif; ?>
</div>

<?php include_once '../includes/footer.php'; ?> 