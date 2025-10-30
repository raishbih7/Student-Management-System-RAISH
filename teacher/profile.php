<?php
$pageTitle = 'My Profile';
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

// Handle update request submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrfToken = $_POST['csrf_token'] ?? '';
    
    // Validate CSRF token
    if (!verifyCSRFToken($csrfToken)) {
        setFlashMessage('danger', 'Invalid form submission. Please try again.');
        redirect(SITE_URL . '/teacher/profile.php');
    }
    
    // Handle profile photo upload
    if (isset($_FILES['profile_photo']) && $_FILES['profile_photo']['error'] === UPLOAD_ERR_OK) {
        $allowedTypes = ['image/jpeg', 'image/png', 'image/gif'];
        $maxSize = 5 * 1024 * 1024; // 5MB
        
        if (!in_array($_FILES['profile_photo']['type'], $allowedTypes)) {
            setFlashMessage('danger', 'Invalid file type. Only JPG, PNG and GIF are allowed.');
            redirect(SITE_URL . '/teacher/profile.php');
        }
        
        if ($_FILES['profile_photo']['size'] > $maxSize) {
            setFlashMessage('danger', 'File size too large. Maximum size is 5MB.');
            redirect(SITE_URL . '/teacher/profile.php');
        }
        
        $uploadDir = '../assets/images/profile_photos/';
        if (!file_exists($uploadDir)) {
            mkdir($uploadDir, 0777, true);
        }
        
        $fileName = 'teacher_' . $_SESSION['user_id'] . '_' . time() . '.' . pathinfo($_FILES['profile_photo']['name'], PATHINFO_EXTENSION);
        $targetPath = $uploadDir . $fileName;
        
        if (move_uploaded_file($_FILES['profile_photo']['tmp_name'], $targetPath)) {
            // Update profile photo in database
            $stmt = $db->prepare("UPDATE teachers SET profile_photo = ? WHERE user_id = ?");
            $stmt->bind_param("ss", $fileName, $_SESSION['user_id']);
            $stmt->execute();
            
            setFlashMessage('success', 'Profile photo updated successfully.');
            redirect(SITE_URL . '/teacher/profile.php');
        } else {
            setFlashMessage('danger', 'Failed to upload profile photo.');
            redirect(SITE_URL . '/teacher/profile.php');
        }
    }
    
    // Handle regular field updates
    $field = sanitize($_POST['field'] ?? '');
    $oldValue = sanitize($_POST['old_value'] ?? '');
    $newValue = sanitize($_POST['new_value'] ?? '');
    
    // Validate inputs
    if (empty($field) || empty($newValue)) {
        setFlashMessage('danger', 'Field name and new value are required.');
        redirect(SITE_URL . '/teacher/profile.php');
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
        redirect(SITE_URL . '/teacher/profile.php');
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
        $message = "Teacher {$_SESSION['user_id']} has requested to update their $field from '$oldValue' to '$newValue'";
        $adminStmt = $db->prepare("SELECT user_id FROM users WHERE role = 'admin'");
        $adminStmt->execute();
        $adminResult = $adminStmt->get_result();
        
        while ($admin = $adminResult->fetch_assoc()) {
            addNotification($admin['user_id'], 'update_request', $message);
        }
        
        setFlashMessage('success', 'Update request submitted successfully. It will be processed by the administrator.');
        redirect(SITE_URL . '/teacher/profile.php');
    } catch (Exception $e) {
        setFlashMessage('danger', 'Failed to submit update request: ' . $e->getMessage());
        redirect(SITE_URL . '/teacher/profile.php');
    }
}

// Get teacher details with user info
$stmt = $db->prepare("
    SELECT t.*, u.email, u.status, u.created_at as registration_date 
    FROM teachers t
    JOIN users u ON t.user_id = u.user_id
    WHERE t.user_id = ?
");
$stmt->bind_param("s", $_SESSION['user_id']);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    setFlashMessage('danger', 'Teacher profile not found.');
    redirect(SITE_URL . '/logout.php');
}

$teacher = $result->fetch_assoc();

// Debug info removed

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
        <a href="<?php echo SITE_URL; ?>/teacher/dashboard.php" class="btn btn-secondary">
            <i class="fas fa-arrow-left"></i> Back to Dashboard
        </a>
    </div>
    
    <div class="profile mt-3">
        <!-- Profile Sidebar -->
        <div class="profile-sidebar">
            <?php if (!empty($teacher['profile_photo'])): ?>
                <img src="<?php echo SITE_URL; ?>/assets/images/profile_photos/<?php echo $teacher['profile_photo']; ?>" 
                     alt="<?php echo $teacher['name']; ?>" class="profile-picture">
            <?php else: ?>
                <img src="<?php echo SITE_URL; ?>/assets/images/profile_photos/default.png" alt="Default Profile" class="profile-picture">
            <?php endif; ?>
            
            <h2 class="text-center"><?php echo $teacher['name']; ?></h2>
            <p class="text-center"><strong><?php echo $teacher['user_id']; ?></strong></p>
            
            <div style="margin-top: 1rem;">
                <p>
                    <span class="badge badge-<?php echo $teacher['status'] === 'active' ? 'success' : 'danger'; ?>">
                        <?php echo ucfirst($teacher['status']); ?>
                    </span>
                </p>
                
                <p><strong>Department:</strong> <?php echo getDepartmentName($teacher['department_id']); ?></p>
                <p><strong>Qualification:</strong> <?php echo $teacher['qualification']; ?></p>
                <p><strong>Specialization:</strong> <?php echo $teacher['specialization'] ?: 'Not specified'; ?></p>
                <p><strong>Registered:</strong> <?php echo date('M d, Y', strtotime($teacher['registration_date'])); ?></p>
            </div>
            
            <div style="margin-top: 1rem;">
                <a href="<?php echo SITE_URL; ?>/teacher/change_password.php" class="btn btn-primary btn-block">
                    <i class="fas fa-key"></i> Change Password
                </a>
                
                <form action="" method="post" enctype="multipart/form-data" id="photoForm">
                    <input type="hidden" name="csrf_token" value="<?php echo generateCSRFToken(); ?>">
                    <div class="form-group">
                        <label for="profile_photo" class="btn <?php echo !empty($teacher['profile_photo']) ? 'btn-warning' : 'btn-success'; ?> btn-block">
                            <i class="fas fa-camera"></i> <?php echo !empty($teacher['profile_photo']) ? 'Change Photo' : 'Add Photo'; ?>
                        </label>
                        <input type="file" 
                               id="profile_photo" 
                               name="profile_photo" 
                               accept="image/*" 
                               style="display: none;"
                               onchange="document.getElementById('photoForm').submit();">
                    </div>
                </form>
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
                        <label>Full Name</label>
                        <div class="input-with-button">
                            <input type="text" class="form-control" value="<?php echo $teacher['name']; ?>" readonly>
                            <button type="button" class="btn btn-sm btn-primary" onclick="openUpdateModal('name', '<?php echo htmlspecialchars($teacher['name'], ENT_QUOTES); ?>')">
                                <i class="fas fa-edit"></i>
                            </button>
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label>Email</label>
                        <div class="input-with-button">
                            <input type="email" class="form-control" value="<?php echo $teacher['email']; ?>" readonly>
                            <button type="button" class="btn btn-sm btn-primary" onclick="openUpdateModal('email', '<?php echo htmlspecialchars($teacher['email'], ENT_QUOTES); ?>')">
                                <i class="fas fa-edit"></i>
                            </button>
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label>Phone Number</label>
                        <div class="input-with-button">
                            <input type="text" class="form-control" value="<?php echo $teacher['phone']; ?>" readonly>
                            <button type="button" class="btn btn-sm btn-primary" onclick="openUpdateModal('phone', '<?php echo htmlspecialchars($teacher['phone'], ENT_QUOTES); ?>')">
                                <i class="fas fa-edit"></i>
                            </button>
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label>Qualification</label>
                        <div class="input-with-button">
                            <input type="text" class="form-control" value="<?php echo $teacher['qualification']; ?>" readonly>
                            <button type="button" class="btn btn-sm btn-primary" onclick="openUpdateModal('qualification', '<?php echo htmlspecialchars($teacher['qualification'], ENT_QUOTES); ?>')">
                                <i class="fas fa-edit"></i>
                            </button>
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label>Specialization</label>
                        <div class="input-with-button">
                            <input type="text" class="form-control" value="<?php echo $teacher['specialization'] ?: ''; ?>" readonly>
                            <button type="button" class="btn btn-sm btn-primary" onclick="openUpdateModal('specialization', '<?php echo htmlspecialchars($teacher['specialization'] ?: '', ENT_QUOTES); ?>')">
                                <i class="fas fa-edit"></i>
                            </button>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Address Information -->
            <div class="dashboard-card mt-3">
                <div class="flex" style="justify-content: space-between; align-items: center;">
                    <h3>Address Information</h3>
                </div>
                
                <div class="form-group">
                    <label>Address</label>
                    <div class="input-with-button">
                        <textarea class="form-control" rows="3" readonly><?php echo $teacher['address']; ?></textarea>
                        <button type="button" class="btn btn-sm btn-primary" onclick="openUpdateModal('address', '<?php echo htmlspecialchars($teacher['address'], ENT_QUOTES); ?>')">
                            <i class="fas fa-edit"></i>
                        </button>
                    </div>
                </div>
            </div>
            
            <!-- Pending Update Requests -->
            <?php if (!empty($pendingRequests)): ?>
                <div class="dashboard-card mt-3">
                    <h3>Pending Update Requests</h3>
                    
                    <div class="table-container">
                        <table class="table">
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
                                        <td><?php echo date('M d, Y', strtotime($request['created_at'])); ?></td>
                                        <td><span class="badge badge-warning">Pending</span></td>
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
        <span class="close" style="color: #aaa; float: right; font-size: 28px; font-weight: bold; cursor: pointer;" onclick="closeModal()">&times;</span>
        <h2>Update <span id="fieldNameDisplay"></span></h2>
        
        <form action="" method="post">
            <input type="hidden" name="csrf_token" value="<?php echo generateCSRFToken(); ?>">
            <input type="hidden" name="field" id="fieldName">
            <input type="hidden" name="old_value" id="oldValue">
            
            <div class="form-group">
                <label for="current_value">Current Value:</label>
                <input type="text" class="form-control" id="currentValue" readonly>
            </div>
            
            <div class="form-group">
                <label for="new_value">New Value:</label>
                <input type="text" class="form-control" id="newValue" name="new_value" required>
            </div>
            
            <div class="form-group text-right">
                <button type="button" class="btn btn-secondary" onclick="closeModal()">Cancel</button>
                <button type="submit" class="btn btn-primary">Submit Request</button>
            </div>
        </form>
    </div>
</div>

<script>
    function openUpdateModal(field, currentValue) {
        document.getElementById('fieldNameDisplay').textContent = field.replace('_', ' ');
        document.getElementById('fieldName').value = field;
        document.getElementById('oldValue').value = currentValue;
        document.getElementById('currentValue').value = currentValue;
        document.getElementById('newValue').value = currentValue;
        document.getElementById('updateFieldModal').style.display = 'block';
    }
    
    function closeModal() {
        document.getElementById('updateFieldModal').style.display = 'none';
    }
    
    // Close modal when clicking outside of it
    window.onclick = function(event) {
        const modal = document.getElementById('updateFieldModal');
        if (event.target == modal) {
            closeModal();
        }
    }
</script>

<?php include_once '../includes/footer.php'; ?>