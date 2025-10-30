<?php
$pageTitle = 'Mark Attendance';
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

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrfToken = $_POST['csrf_token'] ?? '';
    
    // Validate CSRF token
    if (!verifyCSRFToken($csrfToken)) {
        setFlashMessage('danger', 'Invalid form submission. Please try again.');
        redirect(SITE_URL . '/admin/mark-attendance.php');
    }
    
    $date = sanitize($_POST['date'] ?? '');
    $userIds = $_POST['user_id'] ?? [];
    $statuses = $_POST['status'] ?? [];
    $role = sanitize($_POST['role'] ?? '');
    
    // Validate inputs
    if (empty($date) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
        setFlashMessage('danger', 'Invalid date format.');
        redirect(SITE_URL . '/admin/mark-attendance.php');
    }
    
    if (empty($role) || !in_array($role, ['student', 'teacher'])) {
        setFlashMessage('danger', 'Invalid role selected.');
        redirect(SITE_URL . '/admin/mark-attendance.php');
    }
    
    if (empty($userIds)) {
        setFlashMessage('danger', 'No users selected for marking attendance.');
        redirect(SITE_URL . '/admin/mark-attendance.php');
    }
    
    // Begin transaction
    $db->beginTransaction();
    
    try {
        // If updating existing attendance for the same date, delete previous records for the selected users
        $placeholders = str_repeat('?,', count($userIds) - 1) . '?';
        $stmt = $db->prepare("DELETE FROM attendance WHERE date = ? AND user_id IN ($placeholders) AND role = ?");
        $params = array_merge([$date], $userIds, [$role]);
        $types = 's' . str_repeat('s', count($userIds)) . 's';
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        
        // Insert new attendance records
        $stmt = $db->prepare("INSERT INTO attendance (user_id, date, status, role) VALUES (?, ?, ?, ?)");
        
        foreach ($userIds as $userId) {
            $status = $statuses[$userId] ?? 'absent';  // Use user_id as the key to get status
            $stmt->bind_param("ssss", $userId, $date, $status, $role);
            $stmt->execute();
        }
        
        $db->commit();
        setFlashMessage('success', 'Attendance marked successfully.');
        logActivity($_SESSION['user_id'], 'mark_attendance', "Marked $role attendance for $date");
        
        // Determine redirect URL based on parameters
        $redirectParams = [];
        if (isset($_POST['department'])) {
            $redirectParams[] = 'department=' . urlencode($_POST['department']);
        }
        if (isset($_POST['role'])) {
            $redirectParams[] = 'role=' . urlencode($_POST['role']);
        }
        if (isset($_POST['date'])) {
            $redirectParams[] = 'date=' . urlencode($_POST['date']);
        }
        
        $redirectUrl = SITE_URL . '/admin/mark-attendance.php';
        if (!empty($redirectParams)) {
            $redirectUrl .= '?' . implode('&', $redirectParams);
        }
        
        redirect($redirectUrl);
    } catch (Exception $e) {
        $db->rollback();
        setFlashMessage('danger', 'Failed to mark attendance: ' . $e->getMessage());
        redirect(SITE_URL . '/admin/mark-attendance.php');
    }
}

// Get filters from URL
$selectedDate = isset($_GET['date']) ? sanitize($_GET['date']) : date('Y-m-d');
$selectedRole = isset($_GET['role']) ? sanitize($_GET['role']) : 'student';
$selectedDepartment = isset($_GET['department']) ? sanitize($_GET['department']) : '';

// Validate date - only prevent future dates, allow any past date
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $selectedDate)) {
    $selectedDate = date('Y-m-d');
}

$selectedDateTime = new DateTime($selectedDate);
$today = new DateTime();

// Only prevent future dates - allow any past date for back date attendance
if ($selectedDateTime > $today) {
    setFlashMessage('danger', 'Cannot mark attendance for future dates.');
    $selectedDate = date('Y-m-d');
    redirect(SITE_URL . '/admin/mark-attendance.php?date=' . $selectedDate . '&role=' . $selectedRole . '&department=' . $selectedDepartment);
}

// Get users based on filters
$query = "SELECT u.user_id, ";

if ($selectedRole === 'student') {
    $query .= "s.name, s.roll_number, d.code as department_code ";
    $query .= "FROM users u 
               JOIN students s ON u.user_id = s.user_id 
               JOIN student_classes sc ON s.id = sc.student_id 
               JOIN classes c ON sc.class_id = c.id 
               JOIN departments d ON c.department_id = d.id ";
    $query .= "WHERE u.role = 'student' AND u.status = 'active' ";
    
    if (!empty($selectedDepartment)) {
        $query .= "AND d.code = ? ";
    }
    
    $query .= "ORDER BY s.name";
} else {
    $query .= "t.name, d.name as department_name, t.id as teacher_id, d.code as department_code ";
    $query .= "FROM users u 
               JOIN teachers t ON u.user_id = t.user_id 
               JOIN departments d ON t.department_id = d.id ";
    $query .= "WHERE u.role = 'teacher' AND u.status = 'active' ";
    
    if (!empty($selectedDepartment)) {
        $query .= "AND d.code = ? ";
    }
    
    $query .= "ORDER BY t.name";
}

$stmt = $db->prepare($query);

if (!empty($selectedDepartment)) {
    $stmt->bind_param("s", $selectedDepartment);
}

$stmt->execute();
$result = $stmt->get_result();
$users = [];

while ($row = $result->fetch_assoc()) {
    $users[] = $row;
}

// Get existing attendance for the selected date
$attendanceRecords = [];
$stmt = $db->prepare("SELECT user_id, status FROM attendance WHERE date = ? AND role = ?");
$stmt->bind_param("ss", $selectedDate, $selectedRole);
$stmt->execute();
$attendanceResult = $stmt->get_result();

while ($row = $attendanceResult->fetch_assoc()) {
    $attendanceRecords[$row['user_id']] = $row['status'];
}

// Include header
$relativePath = '../';
include_once '../includes/header.php';
?>

<div class="dashboard">
    <div class="flex" style="justify-content: space-between; align-items: center;">
        <h1>Mark Attendance</h1>
        <a href="<?php echo SITE_URL; ?>/admin/dashboard.php" class="btn btn-secondary">
            <i class="fas fa-arrow-left"></i> Back to Dashboard
        </a>
    </div>
    
    <!-- Filter Form -->
    <div class="dashboard-card mt-3">
        <h3>Select Date, Role & Department</h3>
        <form action="" method="get" class="flex" style="gap: 1rem; flex-wrap: wrap; align-items: flex-end;">
            <div>
                <label for="date">Date</label>
                <input type="date" id="date" name="date" class="form-control" 
                       value="<?php echo $selectedDate; ?>" 
                       max="<?php echo date('Y-m-d'); ?>"
                       onchange="validateDate(this.value)"
                       required>
                <small class="form-text text-muted">You can mark attendance for any past date (back date attendance).</small>
            </div>
            
            <div>
                <label for="role">Role</label>
                <select id="role" name="role" class="form-control" required>
                    <option value="student" <?php echo $selectedRole === 'student' ? 'selected' : ''; ?>>Student</option>
                    <option value="teacher" <?php echo $selectedRole === 'teacher' ? 'selected' : ''; ?>>Teacher</option>
                </select>
            </div>
            
            <div>
                <label for="department">Department</label>
                <select id="department" name="department" class="form-control">
                    <option value="">All Departments</option>
                    <?php foreach (DEPARTMENTS as $code => $name): ?>
                        <option value="<?php echo $code; ?>" <?php echo $selectedDepartment === $code ? 'selected' : ''; ?>>
                            <?php echo $name; ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            
            <div>
                <button type="submit" class="btn btn-primary">Filter</button>
            </div>
        </form>
    </div>
    
    <!-- Attendance Form -->
    <div class="dashboard-card mt-3">
        <h3>Mark Attendance for <?php echo date('F d, Y', strtotime($selectedDate)); ?></h3>
        
        <?php if (empty($users)): ?>
            <div class="alert alert-info">
                No <?php echo $selectedRole; ?>s found for the selected filters.
            </div>
        <?php else: ?>
            <form action="" method="post">
                <input type="hidden" name="csrf_token" value="<?php echo generateCSRFToken(); ?>">
                <input type="hidden" name="date" value="<?php echo $selectedDate; ?>">
                <input type="hidden" name="role" value="<?php echo $selectedRole; ?>">
                <?php if (!empty($selectedDepartment)): ?>
                    <input type="hidden" name="department" value="<?php echo $selectedDepartment; ?>">
                <?php endif; ?>
                
                <div class="table-responsive">
                    <table class="table table-hover">
                        <thead>
                            <tr>
                                <th>Name</th>
                                <?php if ($selectedRole === 'student'): ?>
                                    <th>Roll Number</th>
                                <?php else: ?>
                                    <th>Teacher ID</th>
                                    <th>Department</th>
                                <?php endif; ?>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($users as $user): ?>
                                <tr>
                                    <td><?php echo $user['name']; ?></td>
                                    <?php if ($selectedRole === 'student'): ?>
                                        <td><?php echo $user['roll_number']; ?></td>
                                    <?php else: ?>
                                        <td><?php echo $user['teacher_id']; ?></td>
                                        <td><?php echo $user['department_name']; ?></td>
                                    <?php endif; ?>
                                    <td>
                                        <input type="hidden" name="user_id[]" value="<?php echo $user['user_id']; ?>">
                                        <div class="btn-group" role="group">
                                            <input type="radio" class="btn-check" name="status[<?php echo $user['user_id']; ?>]" 
                                                   id="present_<?php echo $user['user_id']; ?>" value="present" 
                                                   <?php echo ($attendanceRecords[$user['user_id']] ?? '') === 'present' ? 'checked' : ''; ?> required>
                                            <label class="btn btn-outline-success" for="present_<?php echo $user['user_id']; ?>">
                                                <i class="fas fa-check"></i> Present
                                            </label>
                                            
                                            <input type="radio" class="btn-check" name="status[<?php echo $user['user_id']; ?>]" 
                                                   id="absent_<?php echo $user['user_id']; ?>" value="absent" 
                                                   <?php echo ($attendanceRecords[$user['user_id']] ?? '') === 'absent' ? 'checked' : ''; ?> required>
                                            <label class="btn btn-outline-danger" for="absent_<?php echo $user['user_id']; ?>">
                                                <i class="fas fa-times"></i> Absent
                                            </label>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                
                <div class="mt-3">
                    <button type="submit" class="btn btn-primary">
                        <i class="fas fa-save"></i> Save Attendance
                    </button>
                </div>
            </form>
        <?php endif; ?>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    // Mark all present button
    var markAllPresentBtn = document.getElementById('markAllPresent');
    if (markAllPresentBtn) {
        markAllPresentBtn.addEventListener('click', function() {
            var presentRadios = document.querySelectorAll('input[type="radio"][value="present"]');
            presentRadios.forEach(function(radio) {
                radio.checked = true;
            });
        });
    }
    // Mark all absent button
    var markAllAbsentBtn = document.getElementById('markAllAbsent');
    if (markAllAbsentBtn) {
        markAllAbsentBtn.addEventListener('click', function() {
            var absentRadios = document.querySelectorAll('input[type="radio"][value="absent"]');
            absentRadios.forEach(function(radio) {
                radio.checked = true;
            });
        });
    }
    // Update hidden date field in attendance POST form when date picker changes
    var dateInput = document.getElementById('date');
    if (dateInput) {
        dateInput.addEventListener('change', function() {
            // Update all hidden date inputs in the page
            var hiddenDateInputs = document.querySelectorAll('input[name="date"][type="hidden"]');
            hiddenDateInputs.forEach(function(input) {
                input.value = dateInput.value;
            });
            
            // Also update the form title to reflect the new date
            var formTitle = document.querySelector('h3');
            if (formTitle && formTitle.textContent.includes('Mark Attendance for')) {
                var selectedDate = new Date(dateInput.value);
                var formattedDate = selectedDate.toLocaleDateString('en-US', { 
                    year: 'numeric', 
                    month: 'long', 
                    day: 'numeric' 
                });
                formTitle.textContent = 'Mark Attendance for ' + formattedDate;
            }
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