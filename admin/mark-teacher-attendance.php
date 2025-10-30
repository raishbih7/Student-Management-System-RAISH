<?php
$pageTitle = 'Mark Teacher Attendance';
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

// Default to today's date
$date = isset($_GET['date']) ? sanitize($_GET['date']) : date('Y-m-d');
$departmentFilter = isset($_GET['department']) ? sanitize($_GET['department']) : '';

// Validate date - only prevent future dates, allow any past date
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
    $date = date('Y-m-d');
}

$selectedDate = new DateTime($date);
$today = new DateTime();

// Only prevent future dates - allow any past date for back date attendance
if ($selectedDate > $today) {
    setFlashMessage('danger', 'Cannot mark attendance for future dates.');
    $date = date('Y-m-d');
    redirect(SITE_URL . '/admin/mark-teacher-attendance.php?date=' . $date . '&department=' . $departmentFilter);
}

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrfToken = $_POST['csrf_token'] ?? '';
    
    // Validate CSRF token
    if (!verifyCSRFToken($csrfToken)) {
        setFlashMessage('danger', 'Invalid form submission. Please try again.');
        redirect(SITE_URL . '/admin/mark-teacher-attendance.php?date=' . $date);
    }
    
    $attendanceDate = sanitize($_POST['date'] ?? '');
    $teacherStatuses = isset($_POST['attendance']) ? $_POST['attendance'] : [];
    
    try {
        $db->beginTransaction();
        
        // Delete existing attendance records for this date
        $stmt = $db->prepare("
            DELETE FROM attendance 
            WHERE date = ? AND role = 'teacher' 
            AND user_id IN (SELECT user_id FROM teachers)
        ");
        $stmt->bind_param("s", $attendanceDate);
        $stmt->execute();
        
        // Insert new attendance records
        if (!empty($teacherStatuses)) {
            $stmt = $db->prepare("
                INSERT INTO attendance (user_id, date, status, role) 
                VALUES (?, ?, ?, 'teacher')
                ON DUPLICATE KEY UPDATE status = VALUES(status)
            ");
            
            foreach ($teacherStatuses as $userId => $status) {
                $stmt->bind_param("sss", $userId, $attendanceDate, $status);
                $stmt->execute();
            }
        }
        
        $db->commit();
        
        logActivity($_SESSION['user_id'], 'mark_teacher_attendance', "Marked teacher attendance for $attendanceDate");
        setFlashMessage('success', 'Teacher attendance marked successfully.');
        redirect(SITE_URL . '/admin/mark-teacher-attendance.php?date=' . $attendanceDate . '&department=' . $departmentFilter);
    } catch (Exception $e) {
        $db->rollback();
        setFlashMessage('danger', 'Failed to mark attendance: ' . $e->getMessage());
        redirect(SITE_URL . '/admin/mark-teacher-attendance.php?date=' . $date . '&department=' . $departmentFilter);
    }
}

// Get all teachers
$query = "
    SELECT t.*, u.status, d.code as department_code, d.name as department_name
    FROM teachers t
    JOIN users u ON t.user_id = u.user_id
    JOIN departments d ON t.department_id = d.id
    WHERE u.status = 'active'
";

if (!empty($departmentFilter)) {
    $query .= " AND d.code = ?";
}

$query .= " ORDER BY t.name";
$stmt = $db->prepare($query);

if (!empty($departmentFilter)) {
    $stmt->bind_param("s", $departmentFilter);
}

$stmt->execute();
$result = $stmt->get_result();
$teachers = [];

if ($result) {
    while ($row = $result->fetch_assoc()) {
        $teachers[] = $row;
    }
}

// Get existing attendance for the selected date
$attendanceRecords = [];
$stmt = $db->prepare("
    SELECT a.user_id, a.status 
    FROM attendance a
    JOIN teachers t ON a.user_id = t.user_id
    WHERE a.date = ? AND a.role = 'teacher'
");
$stmt->bind_param("s", $date);
$stmt->execute();
$attendanceResult = $stmt->get_result();

while ($row = $attendanceResult->fetch_assoc()) {
    $attendanceRecords[$row['user_id']] = $row['status'];
}

// After fetching attendanceRecords, add a check if attendance already exists for all teachers for the selected date
$attendanceAlreadyMarked = false;
if (!empty($teachers)) {
    $allMarked = true;
    foreach ($teachers as $teacher) {
        if (!isset($attendanceRecords[$teacher['user_id']])) {
            $allMarked = false;
            break;
        }
    }
    $attendanceAlreadyMarked = $allMarked;
}

// Include header
$relativePath = '../';
include_once '../includes/header.php';
?>

<div class="dashboard">
    <div class="flex" style="justify-content: space-between; align-items: center;">
        <h1>Mark Teacher Attendance</h1>
        <a href="<?php echo SITE_URL; ?>/admin/dashboard.php" class="btn btn-secondary">
            <i class="fas fa-arrow-left"></i> Back to Dashboard
        </a>
    </div>
    
    <!-- Date Selection -->
    <div class="dashboard-card">
        <form action="" method="get" class="flex" style="gap: 1rem; flex-wrap: wrap;">
            <div style="flex: 1;">
                <label for="date">Select Date:</label>
                <input type="date" id="date" name="date" class="form-control" 
                       value="<?php echo $date; ?>" 
                       max="<?php echo date('Y-m-d'); ?>"
                       onchange="validateDate(this.value)">
                <small class="form-text text-muted">You can mark attendance for any past date (back date attendance).</small>
            </div>
            
            <div>
                <label for="department">Department:</label>
                <select id="department" name="department" class="form-control">
                    <option value="">All Departments</option>
                    <?php foreach (DEPARTMENTS as $code => $name): ?>
                        <option value="<?php echo $code; ?>" <?php echo $departmentFilter === $code ? 'selected' : ''; ?>>
                            <?php echo $name; ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            
            <div style="align-self: flex-end;">
                <button type="submit" class="btn btn-primary">Load Teachers</button>
            </div>
        </form>
    </div>
    
    <!-- Attendance Form -->
    <div class="dashboard-card mt-3">
        <form action="" method="post" id="attendance-form">
            <input type="hidden" name="csrf_token" value="<?php echo generateCSRFToken(); ?>">
            <input type="hidden" name="date" value="<?php echo $date; ?>">
            
            <div class="flex" style="justify-content: space-between; align-items: center; margin-bottom: 1rem;">
                <h3>Attendance for <?php echo date('F d, Y', strtotime($date)); ?></h3>
                <div class="flex" style="gap: 1rem;">
                    <button type="button" id="mark-all-present" class="btn btn-success">Mark All Present</button>
                    <button type="button" id="mark-all-absent" class="btn btn-danger">Mark All Absent</button>
                    <button type="submit" class="btn btn-primary">Save Attendance</button>
                </div>
            </div>
            
            <?php if ($attendanceAlreadyMarked): ?>
                <div class="alert alert-info text-center mb-3">
                    Attendance for this date is already marked. You can update it below and save again if needed.
                </div>
            <?php elseif (!empty($teachers)): ?>
                <div class="alert alert-warning text-center mb-3">
                    No attendance exists for this date. Please mark and save attendance below.
                </div>
            <?php endif; ?>
            <?php if (empty($teachers)): ?>
                <p class="text-center">No teachers found for the selected department/date.</p>
            <?php else: ?>
                <div class="table-container">
                    <table>
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Name</th>
                                <th>Department</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($teachers as $teacher): ?>
                                <tr>
                                    <td><?php echo $teacher['user_id']; ?></td>
                                    <td><?php echo $teacher['name']; ?></td>
                                    <td><?php echo $teacher['department_name']; ?></td>
                                    <td>
                                        <div class="btn-group" role="group">
                                            <input type="radio" 
                                                   id="present-<?php echo $teacher['user_id']; ?>" 
                                                   name="attendance[<?php echo $teacher['user_id']; ?>]" 
                                                   value="present" 
                                                   <?php echo (isset($attendanceRecords[$teacher['user_id']]) && $attendanceRecords[$teacher['user_id']] === 'present') ? 'checked' : ''; ?>
                                                   required>
                                            <label for="present-<?php echo $teacher['user_id']; ?>" class="btn btn-outline-success">Present</label>
                                            
                                            <input type="radio" 
                                                   id="absent-<?php echo $teacher['user_id']; ?>" 
                                                   name="attendance[<?php echo $teacher['user_id']; ?>]" 
                                                   value="absent" 
                                                   <?php echo (isset($attendanceRecords[$teacher['user_id']]) && $attendanceRecords[$teacher['user_id']] === 'absent') ? 'checked' : ''; ?>
                                                   required>
                                            <label for="absent-<?php echo $teacher['user_id']; ?>" class="btn btn-outline-danger">Absent</label>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                
                <div class="text-right mt-3">
                    <button type="submit" class="btn btn-primary">Save Attendance</button>
                </div>
            <?php endif; ?>
        </form>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    // Mark all present button
    document.getElementById('mark-all-present').addEventListener('click', function() {
        var presentRadios = document.querySelectorAll('input[value="present"]');
        presentRadios.forEach(function(radio) {
            radio.checked = true;
        });
    });
    
    // Mark all absent button
    document.getElementById('mark-all-absent').addEventListener('click', function() {
        var absentRadios = document.querySelectorAll('input[value="absent"]');
        absentRadios.forEach(function(radio) {
            radio.checked = true;
        });
    });

    // Update hidden date field in attendance form when date picker changes
    var dateInput = document.getElementById('date');
    if (dateInput) {
        dateInput.addEventListener('change', function() {
            var hiddenDateInputs = document.querySelectorAll('form#attendance-form input[name="date"]');
            hiddenDateInputs.forEach(function(input) {
                input.value = dateInput.value;
            });
        });
    }
});

// Date validation function
function validateDate(selectedDate) {
    const today = new Date();
    const selected = new Date(selectedDate);
    
    if (selected > today) {
        alert('Cannot mark attendance for future dates.');
        document.getElementById('date').value = today.toISOString().split('T')[0];
        return false;
    }
    
    return true;
}
</script>

<?php include_once '../includes/footer.php'; ?> 