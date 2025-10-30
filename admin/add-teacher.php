<?php
$pageTitle = 'Add Teacher';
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

// First, check if the teachers table has the necessary columns
$result = $db->query("SHOW COLUMNS FROM teachers LIKE 'gender'");
if ($result->num_rows === 0) {
    // Add gender column
    $db->query("ALTER TABLE teachers ADD COLUMN gender ENUM('male', 'female', 'other') DEFAULT NULL AFTER name");
}

$result = $db->query("SHOW COLUMNS FROM teachers LIKE 'dob'");
if ($result->num_rows === 0) {
    // Add dob column
    $db->query("ALTER TABLE teachers ADD COLUMN dob DATE DEFAULT NULL AFTER gender");
}

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrfToken = $_POST['csrf_token'] ?? '';
    
    // Validate CSRF token
    if (!verifyCSRFToken($csrfToken)) {
        setFlashMessage('danger', 'Invalid form submission. Please try again.');
        redirect(SITE_URL . '/admin/add-teacher.php');
    }
    
    // Sanitize inputs
    $name = sanitize($_POST['name'] ?? '');
    $gender = sanitize($_POST['gender'] ?? '');
    $dob = sanitize($_POST['dob'] ?? '');
    $email = sanitize($_POST['email'] ?? '');
    $phone = sanitize($_POST['phone'] ?? '');
    $department = sanitize($_POST['department'] ?? '');
    $joiningDate = sanitize($_POST['joining_date'] ?? '');
    $salary = sanitize($_POST['salary'] ?? '');
    $password = $_POST['password'] ?? '';
    $confirmPassword = $_POST['confirm_password'] ?? '';
    
    // Validate inputs
    $errors = [];
    
    if (empty($name)) {
        $errors[] = 'Name is required.';
    }
    
    if (empty($gender) || !in_array($gender, ['male', 'female', 'other'])) {
        $errors[] = 'Gender is required.';
    }
    
    if (empty($dob)) {
        $errors[] = 'Date of Birth is required.';
    }
    
    if (empty($email)) {
        $errors[] = 'Email is required.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Invalid email format.';
    } else {
        // Check if email already exists
        $stmt = $db->prepare("SELECT user_id FROM users WHERE email = ?");
        $stmt->bind_param("s", $email);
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
    
    if (empty($password)) {
        $errors[] = 'Password is required.';
    } elseif (strlen($password) < 6) {
        $errors[] = 'Password must be at least 6 characters.';
    }
    
    // Handle photo upload if provided
    $profilePhoto = null;
    if (isset($_FILES['photo']) && $_FILES['photo']['error'] === UPLOAD_ERR_OK) {
        $uploadResult = uploadImage($_FILES['photo']);
        
        if ($uploadResult['status']) {
            $profilePhoto = $uploadResult['filename'];
        } else {
            $errors[] = 'Photo upload failed: ' . $uploadResult['message'];
        }
    }
    
    // Process if no errors
    if (empty($errors)) {
        $db->beginTransaction();
        
        try {
            // Generate teacher ID
            $year = date('y');
            $dept = strtoupper(substr($department, 0, 3));
            
            // Get latest teacher number for this department and year
            $stmt = $db->prepare("
                SELECT MAX(CAST(SUBSTRING(user_id, 10) AS UNSIGNED)) as max_num 
                FROM users 
                WHERE user_id LIKE 'TCH$year$dept%'
            ");
            $stmt->execute();
            $result = $stmt->get_result();
            $row = $result->fetch_assoc();
            
            $nextNum = ($row['max_num'] ?? 0) + 1;
            $teacherId = "TCH$year$dept" . str_pad($nextNum, 3, '0', STR_PAD_LEFT);
            
            // Hash password using the hashPassword function from functions.php
            $hashedPassword = hashPassword($password);
            
            // Insert into users table
            $stmt = $db->prepare("
                INSERT INTO users (user_id, username, email, password, role) 
                VALUES (?, ?, ?, ?, 'teacher')
            ");
            $stmt->bind_param("ssss", $teacherId, $email, $email, $hashedPassword);
            $stmt->execute();
            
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
            
            // Insert into teachers table
            $stmt = $db->prepare("
                INSERT INTO teachers (
                    user_id, name, gender, dob, department_id, phone,
                    address, joining_date, salary, profile_photo
                ) VALUES (
                    ?, ?, ?, ?, ?, ?,
                    ?, ?, ?, ?
                )
            ");
            
            // Use address from the form
            $address = $_POST['address'] ?? '';
            
            $stmt->bind_param(
                "ssssssssds",
                $teacherId, $name, $gender, $dob, $departmentId, $phone,
                $address, $joiningDate, $salary, $profilePhoto
            );
            $stmt->execute();
            
            // Log activity
            logActivity($_SESSION['user_id'], 'add_teacher', "Added new teacher: $teacherId");
            
            $db->commit();
            
            setFlashMessage('success', "Teacher added successfully. ID: $teacherId");
            redirect(SITE_URL . '/admin/manage-teachers.php');
        } catch (Exception $e) {
            $db->rollback();
            setFlashMessage('danger', 'Failed to add teacher: ' . $e->getMessage());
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
        <h1>Add Teacher</h1>
        <a href="<?php echo SITE_URL; ?>/admin/manage-teachers.php" class="btn btn-secondary">
            <i class="fas fa-arrow-left"></i> Back to Teachers List
        </a>
    </div>
    
    <div class="dashboard-card">
        <form action="" method="post" enctype="multipart/form-data">
            <input type="hidden" name="csrf_token" value="<?php echo generateCSRFToken(); ?>">
            
            <div class="grid" style="grid-template-columns: repeat(auto-fit, minmax(250px, 1fr)); gap: 1rem;">
                <div class="form-group">
                    <label for="name">Full Name <span class="text-danger">*</span></label>
                    <input type="text" id="name" name="name" class="form-control" required>
                </div>
                
                <div class="form-group">
                    <label for="gender">Gender <span class="text-danger">*</span></label>
                    <select id="gender" name="gender" class="form-control" required>
                        <option value="">Select Gender</option>
                        <option value="male">Male</option>
                        <option value="female">Female</option>
                        <option value="other">Other</option>
                    </select>
                </div>
                
                <div class="form-group">
                    <label for="dob">Date of Birth <span class="text-danger">*</span></label>
                    <input type="date" id="dob" name="dob" class="form-control" required>
                </div>
                
                <div class="form-group">
                    <label for="email">Email <span class="text-danger">*</span></label>
                    <input type="email" id="email" name="email" class="form-control" required>
                </div>
                
                <div class="form-group">
                    <label for="phone">Phone <span class="text-danger">*</span></label>
                    <input type="text" id="phone" name="phone" class="form-control" required>
                </div>
                
                <div class="form-group">
                    <label for="department">Department <span class="text-danger">*</span></label>
                    <select id="department" name="department" class="form-control" required>
                        <option value="">Select Department</option>
                        <?php foreach (DEPARTMENTS as $code => $name): ?>
                            <option value="<?php echo $code; ?>"><?php echo $name; ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <div class="form-group">
                    <label for="joining_date">Joining Date <span class="text-danger">*</span></label>
                    <input type="date" id="joining_date" name="joining_date" class="form-control" required>
                </div>
                
                <div class="form-group">
                    <label for="salary">Salary <span class="text-danger">*</span></label>
                    <input type="number" id="salary" name="salary" class="form-control" required min="0" step="0.01">
                </div>
                
                <div class="form-group">
                    <label for="address">Address</label>
                    <textarea id="address" name="address" class="form-control" rows="3"></textarea>
                </div>
                
                <div class="form-group">
                    <label for="photo">Profile Photo</label>
                    <input type="file" id="photo" name="photo" class="form-control-file" accept="image/*">
                    <small class="text-muted">Max file size: 5MB. Allowed formats: JPG, PNG, GIF</small>
                </div>
                
                <div class="form-group">
                    <label for="password">Password <span class="text-danger">*</span></label>
                    <div class="input-group">
                        <input type="password" id="password" name="password" class="form-control" required minlength="6">
                        <div class="input-group-append">
                            <button type="button" class="input-group-text toggle-password" style="cursor: pointer;">
                                <i class="fas fa-eye"></i>
                            </button>
                        </div>
                    </div>
                    <small class="text-muted">Password must be at least 6 characters long</small>
                </div>
                
                <div class="form-group">
                    <label for="confirm_password">Confirm Password <span class="text-danger">*</span></label>
                    <div class="input-group">
                        <input type="password" id="confirm_password" name="confirm_password" class="form-control" required minlength="6">
                        <div class="input-group-append">
                            <button type="button" class="input-group-text toggle-password" style="cursor: pointer;">
                                <i class="fas fa-eye"></i>
                            </button>
                        </div>
                    </div>
                </div>
            </div>
            
            <div class="form-group mt-4 text-center">
                <button type="submit" class="btn btn-primary btn-lg">
                    <i class="fas fa-save"></i> Add Teacher
                </button>
                <a href="<?php echo SITE_URL; ?>/admin/manage-teachers.php" class="btn btn-secondary btn-lg ml-2">
                    <i class="fas fa-times"></i> Cancel
                </a>
            </div>
        </form>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    // Validate passwords match
    document.querySelector('form').addEventListener('submit', function(e) {
        var password = document.getElementById('password').value;
        var confirmPassword = document.getElementById('confirm_password').value;
        
        if (password !== confirmPassword) {
            e.preventDefault();
            alert('Passwords do not match!');
        }
    });
    
    // Toggle password visibility
    var toggleButtons = document.querySelectorAll('.toggle-password');
    toggleButtons.forEach(function(button) {
        button.addEventListener('click', function() {
            var input = this.closest('.input-group').querySelector('input');
            var icon = this.querySelector('i');
            
            if (input.type === 'password') {
                input.type = 'text';
                icon.classList.remove('fa-eye');
                icon.classList.add('fa-eye-slash');
            } else {
                input.type = 'password';
                icon.classList.remove('fa-eye-slash');
                icon.classList.add('fa-eye');
            }
        });
    });
});
</script>

<?php include_once '../includes/footer.php'; ?> 