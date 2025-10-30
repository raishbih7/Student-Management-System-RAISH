<?php
$pageTitle = 'Edit Teacher';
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

// Check if teacher ID is provided
if (!isset($_GET['id']) || empty($_GET['id'])) {
    setFlashMessage('danger', 'Teacher ID is required.');
    redirect(SITE_URL . '/admin/manage-teachers.php');
}

$teacherId = (int)$_GET['id'];

// Get teacher details
$stmt = $db->prepare("
    SELECT t.*, u.status, u.email as user_email,
           d.name as department_name, d.code as department_code
    FROM teachers t
    JOIN users u ON t.user_id = u.user_id
    LEFT JOIN departments d ON t.department_id = d.id
    WHERE t.id = ?
");
$stmt->bind_param("i", $teacherId);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    setFlashMessage('danger', 'Teacher not found.');
    redirect(SITE_URL . '/admin/manage-teachers.php');
}

$teacher = $result->fetch_assoc();

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Validate CSRF token
    $csrfToken = $_POST['csrf_token'] ?? '';
    if (!verifyCSRFToken($csrfToken)) {
        setFlashMessage('danger', 'Invalid form submission.');
        redirect(SITE_URL . '/admin/edit-teacher.php?id=' . $teacherId);
    }
    
    // Sanitize inputs
    $name = sanitize($_POST['name'] ?? '');
    $email = sanitize($_POST['email'] ?? '');
    $phone = sanitize($_POST['phone'] ?? '');
    $department = sanitize($_POST['department'] ?? '');
    $joiningDate = sanitize($_POST['joining_date'] ?? '');
    $salary = sanitize($_POST['salary'] ?? '');
    $address = sanitize($_POST['address'] ?? '');
    $status = sanitize($_POST['status'] ?? '');
    $password = $_POST['password'] ?? '';
    
    // Validate inputs
    $errors = [];
    
    if (empty($name)) {
        $errors[] = 'Name is required.';
    }
    
    if (empty($email)) {
        $errors[] = 'Email is required.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Invalid email format.';
    } elseif ($email !== $teacher['user_email']) {
        // Check if email exists for another user
        $stmt = $db->prepare("SELECT user_id FROM users WHERE email = ? AND user_id != ?");
        $stmt->bind_param("ss", $email, $teacher['user_id']);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows > 0) {
            $errors[] = 'Email already exists.';
        }
    }
    
    if (empty($phone)) {
        $errors[] = 'Phone is required.';
    }
    
    if (empty($department) || !array_key_exists($department, DEPARTMENTS)) {
        $errors[] = 'Department is required.';
    }
    
    if (empty($joiningDate)) {
        $errors[] = 'Joining date is required.';
    }
    
    if (empty($salary) || !is_numeric($salary) || $salary <= 0) {
        $errors[] = 'Valid salary is required.';
    }
    
    if (!empty($password) && strlen($password) < 6) {
        $errors[] = 'Password must be at least 6 characters.';
    }
    
    if (empty($errors)) {
        $db->beginTransaction();
        
        try {
            // Get or create department first
            $stmt = $db->prepare("SELECT id FROM departments WHERE code = ?");
            $stmt->bind_param("s", $department);
            $stmt->execute();
            $result = $stmt->get_result();
            
            if ($result->num_rows === 0) {
                // Create department if it doesn't exist
                $departmentName = isset(DEPARTMENTS[$department]) ? DEPARTMENTS[$department] : $department;
                $stmt = $db->prepare("INSERT INTO departments (name, code) VALUES (?, ?)");
                $stmt->bind_param("ss", $departmentName, $department);
                
                if (!$stmt->execute()) {
                    error_log("Failed to create department. Error: " . $stmt->error);
                    throw new Exception("Failed to create department. Error: " . $stmt->error);
                }
                
                $departmentId = $db->getLastInsertId();
                error_log("Created new department with ID: $departmentId");
            } else {
                $departmentId = $result->fetch_assoc()['id'];
                error_log("Using existing department with ID: $departmentId");
            }
            
            // Update teachers table
            $stmt = $db->prepare("
                UPDATE teachers SET 
                name = ?, department_id = ?, phone = ?, 
                address = ?, joining_date = ?, salary = ?
                WHERE id = ?
            ");
            $stmt->bind_param("sisssdi", 
                $name, $departmentId, $phone, 
                $address, $joiningDate, $salary, $teacherId
            );
            $stmt->execute();
            
            // Update users table (email always, password if changed)
            if (!empty($password)) {
                $hashedPassword = hashPassword($password);
                $stmt = $db->prepare("UPDATE users SET email = ?, password = ?, status = ? WHERE user_id = ?");
                $stmt->bind_param("ssss", $email, $hashedPassword, $status, $teacher['user_id']);
            } else {
                $stmt = $db->prepare("UPDATE users SET email = ?, status = ? WHERE user_id = ?");
                $stmt->bind_param("sss", $email, $status, $teacher['user_id']);
            }
            $stmt->execute();
            
            // Handle file upload if provided
            if (isset($_FILES['photo']) && $_FILES['photo']['error'] === UPLOAD_ERR_OK) {
                $uploadResult = uploadImage($_FILES['photo']);
                
                if ($uploadResult['status']) {
                    $photoPath = $uploadResult['filename'];
                    
                    // Update teacher with photo path
                    $stmt = $db->prepare("UPDATE teachers SET profile_photo = ? WHERE id = ?");
                    $stmt->bind_param("si", $photoPath, $teacherId);
                    
                    if (!$stmt->execute()) {
                        error_log("Failed to update teacher photo. Error: " . $stmt->error);
                        // Don't throw exception here as photo is optional
                    } else {
                        error_log("Teacher photo updated successfully.");
                    }
                }
            }
            
            // Log activity
            logActivity($_SESSION['user_id'], 'edit_teacher', "Updated teacher: {$teacher['user_id']}");
            
            $db->commit();
            
            setFlashMessage('success', "Teacher updated successfully.");
            redirect(SITE_URL . '/admin/view-teacher.php?id=' . $teacherId);
        } catch (Exception $e) {
            $db->rollback();
            setFlashMessage('danger', 'Failed to update teacher: ' . $e->getMessage());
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
        <h1>Edit Teacher</h1>
        <div>
            <a href="<?php echo SITE_URL; ?>/admin/view-teacher.php?id=<?php echo $teacherId; ?>" class="btn btn-primary">
                <i class="fas fa-eye"></i> View Teacher
            </a>
            <a href="<?php echo SITE_URL; ?>/admin/manage-teachers.php" class="btn btn-secondary">
                <i class="fas fa-arrow-left"></i> Back to Teachers List
            </a>
        </div>
    </div>
    
    <div class="dashboard-card">
        <form action="" method="post" enctype="multipart/form-data">
            <input type="hidden" name="csrf_token" value="<?php echo generateCSRFToken(); ?>">
            
            <div class="grid" style="grid-template-columns: repeat(auto-fit, minmax(250px, 1fr)); gap: 1rem;">
                <div class="form-group">
                    <label for="name">Full Name <span class="text-danger">*</span></label>
                    <input type="text" id="name" name="name" class="form-control" required value="<?php echo $teacher['name']; ?>">
                </div>
                
                <div class="form-group">
                    <label for="email">Email <span class="text-danger">*</span></label>
                    <input type="email" id="email" name="email" class="form-control" required value="<?php echo $teacher['user_email']; ?>">
                </div>
                
                <div class="form-group">
                    <label for="phone">Phone <span class="text-danger">*</span></label>
                    <input type="text" id="phone" name="phone" class="form-control" required value="<?php echo $teacher['phone']; ?>">
                </div>
                
                <div class="form-group">
                    <label for="department">Department <span class="text-danger">*</span></label>
                    <select id="department" name="department" class="form-control" required>
                        <option value="">Select Department</option>
                        <?php foreach (DEPARTMENTS as $code => $name): ?>
                            <option value="<?php echo $code; ?>" <?php echo $teacher['department_code'] === $code ? 'selected' : ''; ?>>
                                <?php echo $name; ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <div class="form-group">
                    <label for="joining_date">Joining Date <span class="text-danger">*</span></label>
                    <input type="date" id="joining_date" name="joining_date" class="form-control" required value="<?php echo $teacher['joining_date']; ?>" max="<?php echo date('Y-m-d'); ?>">
                </div>
                
                <div class="form-group">
                    <label for="salary">Salary (₹) <span class="text-danger">*</span></label>
                    <input type="number" id="salary" name="salary" class="form-control" required min="1" step="0.01" value="<?php echo $teacher['salary']; ?>">
                </div>
                
                <div class="form-group">
                    <label for="status">Status <span class="text-danger">*</span></label>
                    <select id="status" name="status" class="form-control" required>
                        <option value="active" <?php echo $teacher['status'] === 'active' ? 'selected' : ''; ?>>Active</option>
                        <option value="inactive" <?php echo $teacher['status'] === 'inactive' ? 'selected' : ''; ?>>Inactive</option>
                    </select>
                </div>
                
                <div class="form-group">
                    <label for="password">Password</label>
                    <input type="password" id="password" name="password" class="form-control" minlength="6">
                    <small class="form-text text-muted">Leave blank to keep current password. Minimum 6 characters if changing.</small>
                </div>
                
                <div class="form-group">
                    <label for="confirm_password">Confirm Password</label>
                    <input type="password" id="confirm_password" name="confirm_password" class="form-control" minlength="6">
                </div>
                
                <div class="form-group">
                    <label for="photo">Profile Photo</label>
                    <input type="file" id="photo" name="photo" class="form-control" accept="image/*">
                    <small class="form-text text-muted">Leave blank to keep current photo. Max 5MB.</small>
                </div>
            </div>
            
            <div class="mt-3">
                <?php if (!empty($teacher['profile_photo'])): ?>
                    <div class="form-group">
                        <label>Current Photo:</label>
                        <div>
                            <img src="<?php echo SITE_URL . '/assets/images/profile_photos/' . $teacher['profile_photo']; ?>" alt="Teacher Photo" style="max-width: 200px; max-height: 200px; border: 1px solid #ddd; border-radius: 5px;">
                        </div>
                    </div>
                <?php endif; ?>
            </div>
            
            <button type="submit" class="btn btn-primary mt-3">Update Teacher</button>
        </form>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    // Validate passwords match
    document.querySelector('form').addEventListener('submit', function(e) {
        var password = document.getElementById('password').value;
        var confirmPassword = document.getElementById('confirm_password').value;
        
        if (password && password !== confirmPassword) {
            e.preventDefault();
            alert('Passwords do not match!');
        }
    });
});
</script>

<?php include_once '../includes/footer.php'; ?> 