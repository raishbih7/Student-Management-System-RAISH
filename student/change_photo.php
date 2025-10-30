<?php
$pageTitle = 'Change Profile Photo';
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

// Get student details
$stmt = $db->prepare("
    SELECT s.*, u.status 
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

// Process photo upload
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrfToken = $_POST['csrf_token'] ?? '';
    
    // Validate CSRF token
    if (!verifyCSRFToken($csrfToken)) {
        setFlashMessage('danger', 'Invalid form submission. Please try again.');
        redirect(SITE_URL . '/student/change_photo.php');
    }
    
    // Check if file was uploaded
    if (!isset($_FILES['photo']) || $_FILES['photo']['error'] !== UPLOAD_ERR_OK) {
        setFlashMessage('danger', 'Please select a photo to upload.');
        redirect(SITE_URL . '/student/change_photo.php');
    }
    
    // Upload the new photo
    $uploadResult = uploadImage($_FILES['photo']);
    
    if ($uploadResult['status']) {
        try {
            // Update student's photo in database
            $stmt = $db->prepare("UPDATE students SET profile_photo = ? WHERE user_id = ?");
            $stmt->bind_param("ss", $uploadResult['filename'], $_SESSION['user_id']);
            $stmt->execute();
            
            // Log activity
            logActivity($_SESSION['user_id'], 'change_photo', 'Updated profile photo');
            
            setFlashMessage('success', 'Profile photo updated successfully.');
            redirect(SITE_URL . '/student/profile.php');
        } catch (Exception $e) {
            setFlashMessage('danger', 'Failed to update profile photo: ' . $e->getMessage());
            redirect(SITE_URL . '/student/change_photo.php');
        }
    } else {
        setFlashMessage('danger', 'Failed to upload photo: ' . $uploadResult['message']);
        redirect(SITE_URL . '/student/change_photo.php');
    }
}

// Include header
$relativePath = '../';
include_once '../includes/header.php';
?>

<div class="dashboard">
    <div class="flex" style="justify-content: space-between; align-items: center;">
        <h1>Change Profile Photo</h1>
        <a href="<?php echo SITE_URL; ?>/student/profile.php" class="btn btn-secondary">
            <i class="fas fa-arrow-left"></i> Back to Profile
        </a>
    </div>
    
    <div class="dashboard-card mt-3">
        <div class="row">
            <div class="col-md-4">
                <h3>Current Photo</h3>
                <?php if (!empty($student['profile_photo'])): ?>
                    <img src="<?php echo SITE_URL; ?>/assets/images/profile_photos/<?php echo $student['profile_photo']; ?>" 
                         alt="<?php echo $student['name']; ?>" 
                         class="img-fluid rounded">
                <?php else: ?>
                    <img src="<?php echo SITE_URL; ?>/assets/images/profile_photos/default.png" 
                         alt="Default Profile" 
                         class="img-fluid rounded">
                <?php endif; ?>
            </div>
            
            <div class="col-md-8">
                <h3>Upload New Photo</h3>
                <form action="" method="post" enctype="multipart/form-data">
                    <input type="hidden" name="csrf_token" value="<?php echo generateCSRFToken(); ?>">
                    
                    <div class="form-group">
                        <label for="photo">Select Photo</label>
                        <input type="file" name="photo" id="photo" class="form-control" accept="image/*" required>
                        <small class="text-muted">
                            Allowed formats: JPG, JPEG, PNG, GIF<br>
                            Maximum file size: 5MB
                        </small>
                    </div>
                    
                    <button type="submit" class="btn btn-primary">
                        <i class="fas fa-upload"></i> Upload Photo
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>

<?php include_once '../includes/footer.php'; ?> 