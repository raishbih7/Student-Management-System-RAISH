<?php
$pageTitle = 'Test Photo Upload';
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

// Get teacher ID
$teacherId = $_SESSION['user_id'];

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrfToken = $_POST['csrf_token'] ?? '';
    
    // Validate CSRF token
    if (!verifyCSRFToken($csrfToken)) {
        setFlashMessage('danger', 'Invalid form submission. Please try again.');
        redirect(SITE_URL . '/teacher/test_photo_upload.php');
    }
    
    // Process direct update
    if (isset($_POST['direct_update'])) {
        $photoName = sanitize($_POST['photo_name']);
        
        if (!empty($photoName)) {
            // Update profile photo in database
            $stmt = $db->prepare("UPDATE teachers SET profile_photo = ? WHERE user_id = ?");
            $stmt->bind_param("ss", $photoName, $teacherId);
            $stmt->execute();
            
            setFlashMessage('success', 'Profile photo name updated successfully.');
            redirect(SITE_URL . '/teacher/profile.php');
        }
    }
    
    // Process file upload
    if (isset($_FILES['profile_photo']) && $_FILES['profile_photo']['error'] === UPLOAD_ERR_OK) {
        $allowedTypes = ['image/jpeg', 'image/png', 'image/gif'];
        $maxSize = 5 * 1024 * 1024; // 5MB
        
        if (!in_array($_FILES['profile_photo']['type'], $allowedTypes)) {
            setFlashMessage('danger', 'Invalid file type. Only JPG, PNG and GIF are allowed.');
            redirect(SITE_URL . '/teacher/test_photo_upload.php');
        }
        
        if ($_FILES['profile_photo']['size'] > $maxSize) {
            setFlashMessage('danger', 'File size too large. Maximum size is 5MB.');
            redirect(SITE_URL . '/teacher/test_photo_upload.php');
        }
        
        $uploadDir = '../assets/images/profile_photos/';
        if (!file_exists($uploadDir)) {
            mkdir($uploadDir, 0777, true);
        }
        
        $fileName = 'teacher_' . $teacherId . '_' . time() . '.' . pathinfo($_FILES['profile_photo']['name'], PATHINFO_EXTENSION);
        $targetPath = $uploadDir . $fileName;
        
        if (move_uploaded_file($_FILES['profile_photo']['tmp_name'], $targetPath)) {
            // Update profile photo in database
            $stmt = $db->prepare("UPDATE teachers SET profile_photo = ? WHERE user_id = ?");
            $stmt->bind_param("ss", $fileName, $teacherId);
            $stmt->execute();
            
            setFlashMessage('success', 'Profile photo uploaded successfully.');
            redirect(SITE_URL . '/teacher/profile.php');
        } else {
            setFlashMessage('danger', 'Failed to upload profile photo.');
            redirect(SITE_URL . '/teacher/test_photo_upload.php');
        }
    }
}

// Get current teacher data
$stmt = $db->prepare("SELECT profile_photo FROM teachers WHERE user_id = ?");
$stmt->bind_param("s", $teacherId);
$stmt->execute();
$result = $stmt->get_result();
$teacher = $result->fetch_assoc();

// Include header
$relativePath = '../';
include_once '../includes/header.php';
?>

<div class="dashboard">
    <div class="flex" style="justify-content: space-between; align-items: center;">
        <h1>Test Photo Upload</h1>
        <a href="<?php echo SITE_URL; ?>/teacher/profile.php" class="btn btn-secondary">
            <i class="fas fa-arrow-left"></i> Back to Profile
        </a>
    </div>
    
    <div class="dashboard-card mt-3">
        <h3>Current Profile Photo Information</h3>
        <p><strong>Profile Photo Field Value:</strong> <?php echo $teacher['profile_photo'] ?? 'NULL'; ?></p>
        
        <?php if (!empty($teacher['profile_photo'])): ?>
            <div style="margin: 20px 0;">
                <h4>Current Photo Preview</h4>
                <img src="<?php echo SITE_URL; ?>/assets/images/profile_photos/<?php echo $teacher['profile_photo']; ?>" 
                     alt="Profile Photo" style="max-width: 200px; border: 1px solid #ddd;">
            </div>
        <?php endif; ?>
    </div>
    
    <div class="dashboard-card mt-3">
        <h3>Upload New Photo</h3>
        <form action="" method="post" enctype="multipart/form-data">
            <input type="hidden" name="csrf_token" value="<?php echo generateCSRFToken(); ?>">
            
            <div class="form-group">
                <label for="profile_photo">Select Photo</label>
                <input type="file" id="profile_photo" name="profile_photo" class="form-control" accept="image/*" required>
            </div>
            
            <div class="form-group">
                <button type="submit" class="btn btn-primary">
                    <i class="fas fa-upload"></i> Upload Photo
                </button>
            </div>
        </form>
    </div>
    
    <div class="dashboard-card mt-3">
        <h3>Direct Database Update</h3>
        <p class="text-muted">Use this form to directly update the profile_photo field in the database.</p>
        
        <form action="" method="post">
            <input type="hidden" name="csrf_token" value="<?php echo generateCSRFToken(); ?>">
            <input type="hidden" name="direct_update" value="1">
            
            <div class="form-group">
                <label for="photo_name">Photo Filename</label>
                <input type="text" id="photo_name" name="photo_name" class="form-control" required>
                <small class="text-muted">Enter the filename of an existing photo in the assets/images/profile_photos/ directory.</small>
            </div>
            
            <div class="form-group">
                <button type="submit" class="btn btn-warning">
                    <i class="fas fa-database"></i> Update Database
                </button>
            </div>
        </form>
    </div>
</div>

<?php include_once '../includes/footer.php'; ?>
