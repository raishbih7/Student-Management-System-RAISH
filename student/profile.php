<?php
$pageTitle = 'My Profile';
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

// Handle update request submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrfToken = $_POST['csrf_token'] ?? '';
    
    // Validate CSRF token
    if (!verifyCSRFToken($csrfToken)) {
        setFlashMessage('danger', 'Invalid form submission. Please try again.');
        redirect(SITE_URL . '/student/profile.php');
    }
    
    $field = sanitize($_POST['field'] ?? '');
    $oldValue = sanitize($_POST['old_value'] ?? '');
    $newValue = sanitize($_POST['new_value'] ?? '');
    
    // Validate inputs
    if (empty($field) || empty($newValue)) {
        setFlashMessage('danger', 'Field name and new value are required.');
        redirect(SITE_URL . '/student/profile.php');
    }
    
    // Check if a similar request is already pending
    $stmt = $db->prepare("
        SELECT id FROM update_requests 
        WHERE user_id = ? AND request_type = ? AND status = 'pending'
    ");
    $stmt->bind_param("ss", $_SESSION['user_id'], $field);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows > 0) {
        setFlashMessage('warning', 'A request to update this field is already pending approval.');
        redirect(SITE_URL . '/student/profile.php');
    }
    
    // Insert update request
    try {
        $details = json_encode([
            'field' => $field,
            'old_value' => $oldValue,
            'new_value' => $newValue
        ]);
        
        $stmt = $db->prepare("
            INSERT INTO update_requests (user_id, request_type, details) 
            VALUES (?, 'profile_update', ?)
        ");
        $stmt->bind_param("ss", $_SESSION['user_id'], $details);
        $stmt->execute();
        
        // Log activity
        logActivity($_SESSION['user_id'], 'request_update', "Requested update for $field from '$oldValue' to '$newValue'");
        
        // Add notification for admin
        $message = "Student {$_SESSION['user_id']} has requested to update their $field from '$oldValue' to '$newValue'";
        $adminStmt = $db->prepare("SELECT user_id FROM users WHERE role = 'admin'");
        $adminStmt->execute();
        $adminResult = $adminStmt->get_result();
        
        while ($admin = $adminResult->fetch_assoc()) {
            addNotification($admin['user_id'], 'update_request', $message);
        }
        
        setFlashMessage('success', 'Update request submitted successfully. It will be processed by the administrator.');
        redirect(SITE_URL . '/student/profile.php');
    } catch (Exception $e) {
        setFlashMessage('danger', 'Failed to submit update request: ' . $e->getMessage());
        redirect(SITE_URL . '/student/profile.php');
    }
}

// Get student details
$stmt = $db->prepare("
    SELECT s.*, u.status, u.created_at as registration_date, u.email as user_email 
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

// Get current class and semester information
$stmt = $db->prepare("
    SELECT c.id as class_id, c.semester, d.id as department_id, d.name as department_name
    FROM student_classes sc
    JOIN classes c ON sc.class_id = c.id
    LEFT JOIN departments d ON c.department_id = d.id
    WHERE sc.student_id = ?
    ORDER BY sc.created_at DESC
    LIMIT 1
");
$stmt->bind_param("i", $student['id']);
$stmt->execute();
$classResult = $stmt->get_result();
$currentClass = $classResult->fetch_assoc();

// Add class information to student array
if ($currentClass) {
    $student['current_semester'] = $currentClass['semester'] ?? 'N/A';
    $student['current_session'] = date('Y') . '-' . (date('Y') + 1); // Default academic year
    $student['department_id'] = $currentClass['department_id'] ?? '';
    $student['department_name'] = $currentClass['department_name'] ?? '';
}

// Get pending update requests
$stmt = $db->prepare("
    SELECT * FROM update_requests 
    WHERE user_id = ? AND status = 'pending'
    ORDER BY created_at DESC
");
$stmt->bind_param("s", $_SESSION['user_id']);
$stmt->execute();
$result = $stmt->get_result();
$pendingRequests = [];

while ($row = $result->fetch_assoc()) {
    $pendingRequests[] = $row;
}

// Include header
$relativePath = '../';
include_once '../includes/header.php';
?>

<div class="dashboard">
    <div class="flex" style="justify-content: space-between; align-items: center;">
        <h1>My Profile</h1>
        <a href="<?php echo SITE_URL; ?>/student/dashboard.php" class="btn btn-secondary">
            <i class="fas fa-arrow-left"></i> Back to Dashboard
        </a>
    </div>
    
    <div class="profile mt-3">
        <!-- Profile Sidebar -->
        <div class="profile-sidebar">
            <?php if (!empty($student['profile_photo'])): ?>
                <img src="<?php echo SITE_URL; ?>/assets/images/profile_photos/<?php echo $student['profile_photo']; ?>" alt="<?php echo $student['name']; ?>" class="profile-picture">
            <?php else: ?>
                <img src="<?php echo SITE_URL; ?>/assets/images/profile_photos/default.png" alt="Default Profile" class="profile-picture">
            <?php endif; ?>
            
            <h2 class="text-center"><?php echo $student['name']; ?></h2>
            <p class="text-center"><strong><?php echo $student['user_id']; ?></strong></p>
            
            <div style="margin-top: 1rem;">
                <p>
                    <span class="badge badge-<?php echo $student['status'] === 'active' ? 'success' : 'danger'; ?>">
                        <?php echo ucfirst($student['status']); ?>
                    </span>
                </p>
                
                <p><strong>Roll Number:</strong> <?php echo $student['roll_number']; ?></p>
                <p><strong>Department:</strong> <?php echo $student['department_name'] ?? getDepartmentName($student['department_id'] ?? ''); ?></p>
                <p><strong>Semester:</strong> <?php echo $student['current_semester'] ?? 'N/A'; ?></p>
                <p><strong>Session:</strong> <?php echo $student['current_session'] ?? 'N/A'; ?></p>
                <p><strong>Registered:</strong> <?php echo date('M d, Y', strtotime($student['registration_date'])); ?></p>
            </div>
            
            <div style="margin-top: 1rem;">
                <a href="<?php echo SITE_URL; ?>/student/change_password.php" class="btn btn-primary btn-block">
                    <i class="fas fa-key"></i> Change Password
                </a>
                
                <?php if (!empty($student['profile_photo'])): ?>
                    <a href="<?php echo SITE_URL; ?>/student/change_photo.php" class="btn btn-warning btn-block">
                        <i class="fas fa-camera"></i> Change Photo
                    </a>
                <?php else: ?>
                    <a href="<?php echo SITE_URL; ?>/student/change_photo.php" class="btn btn-success btn-block">
                        <i class="fas fa-camera"></i> Add Photo
                    </a>
                <?php endif; ?>
            </div>
        </div>
        
        <!-- Profile Main Content -->
        <div class="profile-main">
            <!-- Personal Information Tab -->
            <div class="dashboard-card">
                <div class="flex" style="justify-content: space-between; align-items: center;">
                    <h3>Personal Information</h3>
                </div>
                
                <div class="grid" style="grid-template-columns: repeat(auto-fill, minmax(250px, 1fr)); gap: 1rem; margin-top: 1rem;">
                    <div class="form-group">
                        <label>Name</label>
                        <div class="input-group">
                            <input type="text" class="form-control" value="<?php echo $student['name']; ?>" readonly>
                            <button type="button" class="btn btn-sm btn-primary request-update-btn" 
                                    data-field="name" 
                                    data-value="<?php echo $student['name']; ?>">
                                <i class="fas fa-edit"></i> Request Update
                            </button>
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label>Gender</label>
                        <input type="text" class="form-control" value="<?php echo ucfirst($student['gender']); ?>" readonly>
                    </div>
                    
                    <div class="form-group">
                        <label>Date of Birth</label>
                        <input type="text" class="form-control" value="<?php echo isset($student['dob']) && !empty($student['dob']) ? date('M d, Y', strtotime($student['dob'])) : 'Not provided'; ?>" readonly>
                    </div>
                    
                    <div class="form-group">
                        <label>Father's Name</label>
                        <div class="input-group">
                            <input type="text" class="form-control" value="<?php echo isset($student['parent_name']) && !empty($student['parent_name']) ? $student['parent_name'] : 'Not provided'; ?>" readonly>
                            <button type="button" class="btn btn-sm btn-primary request-update-btn" 
                                    data-field="parent_name" 
                                    data-value="<?php echo isset($student['parent_name']) ? $student['parent_name'] : ''; ?>">
                                <i class="fas fa-edit"></i> Request Update
                            </button>
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label>Email</label>
                        <div class="input-group">
                            <input type="email" class="form-control" value="<?php echo $student['user_email']; ?>" readonly>
                            <button type="button" class="btn btn-sm btn-primary request-update-btn" 
                                    data-field="email" 
                                    data-value="<?php echo $student['user_email']; ?>">
                                <i class="fas fa-edit"></i> Request Update
                            </button>
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label>Phone</label>
                        <div class="input-group">
                            <input type="text" class="form-control" value="<?php echo $student['phone'] ?: 'Not provided'; ?>" readonly>
                            <button type="button" class="btn btn-sm btn-primary request-update-btn" 
                                    data-field="phone" 
                                    data-value="<?php echo $student['phone']; ?>">
                                <i class="fas fa-edit"></i> Request Update
                            </button>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Address Information Tab -->
            <div class="dashboard-card mt-3">
                <div class="flex" style="justify-content: space-between; align-items: center;">
                    <h3>Address Information</h3>
                </div>
                
                <div class="grid" style="grid-template-columns: repeat(auto-fill, minmax(250px, 1fr)); gap: 1rem; margin-top: 1rem;">
                    <div class="form-group">
                        <label>Current Address</label>
                        <div class="input-group">
                            <textarea class="form-control" rows="3" readonly><?php echo isset($student['current_address']) ? $student['current_address'] : 'Not provided'; ?></textarea>
                            <button type="button" class="btn btn-sm btn-primary request-update-btn" 
                                    data-field="current_address" 
                                    data-value="<?php echo isset($student['current_address']) ? $student['current_address'] : ''; ?>">
                                <i class="fas fa-edit"></i> Request Update
                            </button>
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label>Permanent Address</label>
                        <div class="input-group">
                            <textarea class="form-control" rows="3" readonly><?php echo isset($student['permanent_address']) ? $student['permanent_address'] : 'Not provided'; ?></textarea>
                            <button type="button" class="btn btn-sm btn-primary request-update-btn" 
                                    data-field="permanent_address" 
                                    data-value="<?php echo isset($student['permanent_address']) ? $student['permanent_address'] : ''; ?>">
                                <i class="fas fa-edit"></i> Request Update
                            </button>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Academic Information Tab -->
            <div class="dashboard-card mt-3">
                <h3>Academic Information</h3>
                
                <div class="grid" style="grid-template-columns: repeat(auto-fill, minmax(250px, 1fr)); gap: 1rem; margin-top: 1rem;">
                    <div class="form-group">
                        <label>Department</label>
                        <input type="text" class="form-control" value="<?php echo $student['department_name'] ?? getDepartmentName($student['department_id'] ?? ''); ?>" readonly>
                    </div>
                    
                    <div class="form-group">
                        <label>Session</label>
                        <input type="text" class="form-control" value="<?php echo $student['current_session'] ?? 'N/A'; ?>" readonly>
                    </div>
                    
                    <div class="form-group">
                        <label>Semester</label>
                        <input type="text" class="form-control" value="<?php echo $student['current_semester'] ?? 'N/A'; ?>" readonly>
                    </div>
                    
                    <div class="form-group">
                        <label>Roll Number</label>
                        <input type="text" class="form-control" value="<?php echo $student['roll_number']; ?>" readonly>
                    </div>
                </div>
            </div>
            
            <!-- Pending Update Requests Tab -->
            <?php if (!empty($pendingRequests)): ?>
                <div class="dashboard-card mt-3">
                    <h3>Pending Update Requests</h3>
                    
                    <div class="table-container">
                        <table>
                            <thead>
                                <tr>
                                    <th>Field</th>
                                    <th>Current Value</th>
                                    <th>Requested Value</th>
                                    <th>Requested On</th>
                                    <th>Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($pendingRequests as $request): ?>
                                    <?php 
                                    $details = json_decode($request['details'], true);
                                    $field = $details['field'] ?? 'Unknown';
                                    $oldValue = $details['old_value'] ?? 'Not provided';
                                    $newValue = $details['new_value'] ?? 'Not provided';
                                    ?>
                                    <tr>
                                        <td><?php echo ucwords(str_replace('_', ' ', $field)); ?></td>
                                        <td><?php echo $oldValue ?: 'Not provided'; ?></td>
                                        <td><?php echo $newValue; ?></td>
                                        <td><?php echo date('M d, Y H:i', strtotime($request['created_at'])); ?></td>
                                        <td>
                                            <span class="badge badge-warning">Pending</span>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Update Field Modal -->
<div id="updateFieldModal" class="modal" style="display: none; position: fixed; z-index: 100; left: 0; top: 0; width: 100%; height: 100%; overflow: auto; background-color: rgba(0,0,0,0.4);">
    <div class="modal-content" style="background-color: #fefefe; margin: 15% auto; padding: 20px; border: 1px solid #888; width: 50%; border-radius: 5px; box-shadow: 0 4px 8px rgba(0,0,0,0.1);">
        <span class="close" style="color: #aaa; float: right; font-size: 28px; font-weight: bold; cursor: pointer;">&times;</span>
        
        <h3>Request Update</h3>
        <p>Please enter the new value for <strong id="fieldName"></strong>:</p>
        
        <form action="" method="post">
            <input type="hidden" name="csrf_token" value="<?php echo generateCSRFToken(); ?>">
            <input type="hidden" name="field" id="field">
            <input type="hidden" name="old_value" id="old_value">
            
            <div class="form-group">
                <label for="new_value">New Value</label>
                <input type="text" name="new_value" id="new_value" class="form-control" required>
            </div>
            
            <div class="form-group" style="margin-top: 1rem;">
                <p class="text-muted">Note: This request will be reviewed by the administrator before being applied.</p>
                <button type="submit" class="btn btn-primary">Submit Request</button>
                <button type="button" class="btn btn-secondary close-modal">Cancel</button>
            </div>
        </form>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    // Get the modal
    var modal = document.getElementById('updateFieldModal');
    
    // Get all request update buttons
    var updateButtons = document.querySelectorAll('.request-update-btn');
    
    // Get all close elements
    var closeElements = document.querySelectorAll('.close, .close-modal');
    
    // When the user clicks on an update button, open the modal and populate form
    updateButtons.forEach(function(button) {
        button.addEventListener('click', function() {
            var field = this.getAttribute('data-field');
            var value = this.getAttribute('data-value');
            var fieldNameDisplay = field.replace('_', ' ');
            
            document.getElementById('field').value = field;
            document.getElementById('old_value').value = value;
            document.getElementById('fieldName').textContent = fieldNameDisplay;
            document.getElementById('new_value').value = value;
            
            modal.style.display = 'block';
        });
    });
    
    // When the user clicks on close button or outside the modal, close it
    closeElements.forEach(function(element) {
        element.addEventListener('click', function() {
            modal.style.display = 'none';
        });
    });
    
    window.addEventListener('click', function(event) {
        if (event.target == modal) {
            modal.style.display = 'none';
        }
    });
});
</script>

<?php include_once '../includes/footer.php'; ?> 