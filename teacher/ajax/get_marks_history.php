<?php
require_once '../../includes/config.php';
require_once '../../includes/db.php';
require_once '../../includes/functions.php';

// Check if user is logged in and is teacher
if (!isLoggedIn() || getUserRole() !== 'teacher') {
    http_response_code(403);
    echo 'Access denied';
    exit;
}

$studentId = (int)($_GET['student_id'] ?? 0);
$subjectId = (int)($_GET['subject_id'] ?? 0);

if ($studentId <= 0 || $subjectId <= 0) {
    http_response_code(400);
    echo 'Invalid request';
    exit;
}

// Get database instance
$db = Database::getInstance();

// Verify if teacher has access to this subject
$teacherId = getTeacherId($_SESSION['user_id']);
$stmt = $db->prepare("SELECT 1 FROM teacher_subjects WHERE teacher_id = ? AND subject_id = ?");
$stmt->bind_param("ii", $teacherId, $subjectId);
$stmt->execute();

if ($stmt->get_result()->num_rows === 0) {
    http_response_code(403);
    echo 'You are not authorized to view marks for this subject';
    exit;
}

// Get marks history
$stmt = $db->prepare("
    SELECT 
        m.marks_obtained,
        m.total_marks,
        m.result,
        m.updated_at,
        CONCAT(t.first_name, ' ', t.last_name) as updated_by
    FROM marks_history m
    JOIN teachers t ON m.updated_by = t.user_id
    WHERE m.student_id = ? AND m.subject_id = ?
    ORDER BY m.updated_at DESC
");
$stmt->bind_param("ii", $studentId, $subjectId);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    echo '<div class="alert alert-info">No marks history available.</div>';
    exit;
}
?>

<div class="table-responsive">
    <table class="table table-bordered">
        <thead>
            <tr>
                <th>Date</th>
                <th>Marks</th>
                <th>Result</th>
                <th>Updated By</th>
            </tr>
        </thead>
        <tbody>
            <?php while ($row = $result->fetch_assoc()): ?>
                <tr>
                    <td><?php echo date('M d, Y H:i', strtotime($row['updated_at'])); ?></td>
                    <td>
                        <?php echo $row['marks_obtained']; ?> / <?php echo $row['total_marks']; ?>
                        (<?php echo number_format(($row['marks_obtained'] / $row['total_marks']) * 100, 1); ?>%)
                    </td>
                    <td>
                        <span class="badge badge-<?php echo $row['result'] === 'pass' ? 'success' : 'danger'; ?>">
                            <?php echo ucfirst($row['result']); ?>
                        </span>
                    </td>
                    <td><?php echo $row['updated_by']; ?></td>
                </tr>
            <?php endwhile; ?>
        </tbody>
    </table>
</div> 