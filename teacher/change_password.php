<?php
$pageTitle = 'Change Password';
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

// Process password change
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrfToken = $_POST['csrf_token'] ?? '';
    
    // Validate CSRF token
    if (!verifyCSRFToken($csrfToken)) {
        setFlashMessage('danger', 'Invalid form submission. Please try again.');
        redirect(SITE_URL . '/teacher/change_password.php');
    }
    
    $currentPassword = $_POST['current_password'] ?? '';
    $newPassword = $_POST['new_password'] ?? '';
    $confirmPassword = $_POST['confirm_password'] ?? '';
    
    // Validate input
    $errors = [];
    
    if (empty($currentPassword)) {
        $errors[] = 'Current password is required.';
    }
    
    if (empty($newPassword)) {
        $errors[] = 'New password is required.';
    } elseif (strlen($newPassword) < 6) {
        $errors[] = 'New password must be at least 6 characters long.';
    }
    
    if ($newPassword !== $confirmPassword) {
        $errors[] = 'New passwords do not match.';
    }
    
    if (empty($errors)) {
        // Verify current password
        $stmt = $db->prepare("SELECT password FROM users WHERE user_id = ?");
        $stmt->bind_param("s", $_SESSION['user_id']);
        $stmt->execute();
        $result = $stmt->get_result();
        $user = $result->fetch_assoc();
        
        if (!verifyPassword($currentPassword, $user['password'])) {
            setFlashMessage('danger', 'Current password is incorrect.');
            redirect(SITE_URL . '/teacher/change_password.php');
        }
        
        try {
            // Hash new password
            $hashedPassword = hashPassword($newPassword);
            
            // Update password in users table
            $stmt = $db->prepare("UPDATE users SET password = ? WHERE user_id = ?");
            $stmt->bind_param("ss", $hashedPassword, $_SESSION['user_id']);
            $stmt->execute();
            
            // Log activity
            logActivity($_SESSION['user_id'], 'change_password', 'Changed password');
            
            setFlashMessage('success', 'Password changed successfully.');
            redirect(SITE_URL . '/teacher/profile.php');
        } catch (Exception $e) {
            setFlashMessage('danger', 'Failed to change password: ' . $e->getMessage());
            redirect(SITE_URL . '/teacher/change_password.php');
        }
    } else {
        $errorMessage = implode('<br>', $errors);
        setFlashMessage('danger', $errorMessage);
    }
}

// Include header
$relativePath = '../';
include_once '../includes/header.php';
?>

<div class="dashboard">
    <div class="flex" style="justify-content: space-between; align-items: center;">
        <h1>Change Password</h1>
        <a href="<?php echo SITE_URL; ?>/teacher/profile.php" class="btn btn-secondary">
            <i class="fas fa-arrow-left"></i> Back to Profile
        </a>
    </div>
    
    <div class="dashboard-card mt-3">
        <div class="row justify-content-center">
            <div class="col-md-6">
                <form action="" method="post">
                    <input type="hidden" name="csrf_token" value="<?php echo generateCSRFToken(); ?>">
                    
                    <div class="form-group">
                        <label for="current_password">Current Password</label>
                        <input type="password" name="current_password" id="current_password" class="form-control" required>
                    </div>
                    
                    <div class="form-group">
                        <label for="new_password">New Password</label>
                        <input type="password" name="new_password" id="new_password" class="form-control" required minlength="6">
                        <small class="text-muted">Password must be at least 6 characters long.</small>
                    </div>
                    
                    <div class="form-group">
                        <label for="confirm_password">Confirm New Password</label>
                        <input type="password" name="confirm_password" id="confirm_password" class="form-control" required>
                    </div>
                    
                    <button type="submit" class="btn btn-primary">
                        <i class="fas fa-key"></i> Change Password
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>

<script>
// Optionally, add JS for password visibility toggle
</script>

<?php include_once '../includes/footer.php'; ?> 