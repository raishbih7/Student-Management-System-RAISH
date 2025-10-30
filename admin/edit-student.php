<?php
$pageTitle = 'Edit Student';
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

// Get student ID from URL
$studentId = isset($_GET['id']) ? (int)$_GET['id'] : 0;

if ($studentId <= 0) {
    setFlashMessage('danger', 'Invalid student ID.');
    redirect(SITE_URL . '/admin/manage-students.php');
}

// Get student details
$stmt = $db->prepare("
    SELECT s.*, u.status 
    FROM students s
    JOIN users u ON s.user_id = u.user_id
    WHERE s.id = ?
");
$stmt->bind_param("i", $studentId);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    setFlashMessage('danger', 'Student not found.');
    redirect(SITE_URL . '/admin/manage-students.php');
}

$student = $result->fetch_assoc();

// Process form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrfToken = $_POST['csrf_token'] ?? '';
    
    // Validate CSRF token
    if (!verifyCSRFToken($csrfToken)) {
        setFlashMessage('danger', 'Invalid form submission. Please try again.');
        redirect(SITE_URL . '/admin/edit-student.php?id=' . $studentId);
    }
    
    // Retrieve and sanitize input
    $name = sanitize($_POST['name'] ?? '');
    $gender = sanitize($_POST['gender'] ?? '');
    $dob = sanitize($_POST['dob'] ?? '');
    $email = sanitize($_POST['email'] ?? '');
    $phone = sanitize($_POST['phone'] ?? '');
    $father_name = sanitize($_POST['father_name'] ?? '');
    $department_code = sanitize($_POST['department'] ?? '');
    $session = sanitize($_POST['session'] ?? '');
    $semester = (int)($_POST['semester'] ?? 0);
    $roll_number = sanitize($_POST['roll_number'] ?? '');
    $permanent_address = sanitize($_POST['permanent_address'] ?? '');
    $current_address = sanitize($_POST['current_address'] ?? '');
    $password = $_POST['password'] ?? '';
    $status = sanitize($_POST['status'] ?? 'active');
    $profile_photo = $student['profile_photo'] ?? '';
    
    // Validate input
    $errors = [];
    
    if (empty($name)) {
        $errors[] = 'Name is required.';
    }
    
    if (empty($gender)) {
        $errors[] = 'Gender is required.';
    }
    
    if (empty($dob)) {
        $errors[] = 'Date of birth is required.';
    } elseif (strtotime($dob) > time()) {
        $errors[] = 'Date of birth cannot be in the future.';
    }
    
    if (empty($email)) {
        $errors[] = 'Email is required.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Invalid email format.';
    } else {
        // Check if email already exists for other students
        $stmt = $db->prepare("SELECT id FROM students WHERE email = ? AND id != ?");
        $stmt->bind_param("si", $email, $studentId);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows > 0) {
            $errors[] = 'Email already exists.';
        }
    }
    
    if (empty($department_code)) {
        $errors[] = 'Department is required.';
    }
    
    if (empty($session)) {
        $errors[] = 'Session is required.';
    }
    
    if (empty($semester) || $semester <= 0) {
        $errors[] = 'Semester is required and must be a positive number.';
    }
    
    if (empty($roll_number)) {
        $errors[] = 'Roll number is required.';
    } else {
        // Check if roll number already exists for other students
        $stmt = $db->prepare("SELECT id FROM students WHERE roll_number = ? AND id != ?");
        $stmt->bind_param("si", $roll_number, $studentId);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows > 0) {
            $errors[] = 'Roll number already exists.';
        }
    }
    
    if (!empty($password) && strlen($password) < 6) {
        $errors[] = 'Password must be at least 6 characters long.';
    }
    
    // Handle photo upload if provided
    if (isset($_FILES['photo']) && $_FILES['photo']['error'] === UPLOAD_ERR_OK) {
        $uploadResult = uploadImage($_FILES['photo']);
        
        if ($uploadResult['status']) {
            $profile_photo = $uploadResult['filename'];
        } else {
            $errors[] = 'Photo upload failed: ' . $uploadResult['message'];
        }
    }
    
    if (empty($errors)) {
        $db->beginTransaction();
        
        try {
            // Update students table
            $stmt = $db->prepare("
                UPDATE students SET 
                name = ?, gender = ?, date_of_birth = ?, email = ?, phone = ?, 
                parent_name = ?, roll_number = ?, profile_photo = ?, 
                permanent_address = ?, current_address = ?
                WHERE id = ?
            ");
            
            $stmt->bind_param(
                "ssssssssssi",
                $name, $gender, $dob, $email, $phone,
                $father_name, $roll_number, $profile_photo,
                $permanent_address, $current_address, $studentId
            );
            $stmt->execute();
            
            // Get or create department
            $stmt = $db->prepare("SELECT id FROM departments WHERE code = ?");
            $stmt->bind_param("s", $department_code);
            $stmt->execute();
            $result = $stmt->get_result();
            
            if ($result->num_rows === 0) {
                // Create department if it doesn't exist
                $departmentName = DEPARTMENTS[$department_code] ?? $department_code;
                $stmt = $db->prepare("INSERT INTO departments (name, code) VALUES (?, ?)");
                $stmt->bind_param("ss", $departmentName, $department_code);
                $stmt->execute();
                $departmentId = $db->getLastInsertId();
            } else {
                $departmentId = $result->fetch_assoc()['id'];
            }
            
            // Get or create class
            $stmt = $db->prepare("
                SELECT id FROM classes 
                WHERE department_id = ? AND semester = ? 
                LIMIT 1
            ");
            $stmt->bind_param("ii", $departmentId, $semester);
            $stmt->execute();
            $result = $stmt->get_result();
            
            if ($result->num_rows === 0) {
                // Create a new class
                $className = "Class-" . $department_code . "-Sem" . $semester;
                $stmt = $db->prepare("
                    INSERT INTO classes (name, department_id, semester, academic_year) 
                    VALUES (?, ?, ?, ?)
                ");
                $stmt->bind_param("siis", $className, $departmentId, $semester, $session);
                $stmt->execute();
                $classId = $db->getLastInsertId();
            } else {
                $classId = $result->fetch_assoc()['id'];
            }
            
            // Update student_classes
            $stmt = $db->prepare("
                INSERT INTO student_classes (student_id, class_id, academic_year)
                VALUES (?, ?, ?)
                ON DUPLICATE KEY UPDATE 
                class_id = VALUES(class_id),
                academic_year = VALUES(academic_year)
            ");
            $stmt->bind_param("iis", $studentId, $classId, $session);
            $stmt->execute();
            
            // Update users table (email always, password if changed)
            if (!empty($password)) {
                $hashedPassword = hashPassword($password);
                $stmt = $db->prepare("UPDATE users SET email = ?, password = ?, status = ? WHERE user_id = ?");
                $stmt->bind_param("ssss", $email, $hashedPassword, $status, $student['user_id']);
            } else {
                $stmt = $db->prepare("UPDATE users SET email = ?, status = ? WHERE user_id = ?");
                $stmt->bind_param("sss", $email, $status, $student['user_id']);
            }
            $stmt->execute();
            
            // Log activity
            logActivity($_SESSION['user_id'], 'edit_student', "Updated student: {$student['user_id']}");
            
            $db->commit();
            
            setFlashMessage('success', "Student updated successfully.");
            redirect(SITE_URL . '/admin/view-student.php?id=' . $studentId);
        } catch (Exception $e) {
            $db->rollback();
            setFlashMessage('danger', 'Failed to update student: ' . $e->getMessage());
        }
    } else {
        $errorMessage = implode('<br>', $errors);
        setFlashMessage('danger', $errorMessage);
    }
}

// Get current department and semester for the student
$stmt = $db->prepare("
    SELECT c.department_id, c.semester, d.code as department_code
    FROM student_classes sc
    JOIN classes c ON sc.class_id = c.id
    JOIN departments d ON c.department_id = d.id
    WHERE sc.student_id = ?
    ORDER BY sc.created_at DESC
    LIMIT 1
");
$stmt->bind_param("i", $studentId);
$stmt->execute();
$result = $stmt->get_result();
$currentClass = $result->fetch_assoc();

// Include header
$relativePath = '../';
include_once '../includes/header.php';
?>

<div class="dashboard">
    <div class="flex" style="justify-content: space-between; align-items: center;">
        <h1>Edit Student</h1>
        <div>
            <a href="<?php echo SITE_URL; ?>/admin/assign-subjects-to-student.php?student_id=<?php echo $studentId; ?>" class="btn btn-primary mr-2">
                <i class="fas fa-book"></i> Manage Subjects
            </a>
            <a href="<?php echo SITE_URL; ?>/admin/view-student.php?id=<?php echo $studentId; ?>" class="btn btn-secondary">
                <i class="fas fa-arrow-left"></i> Back to Student Details
            </a>
        </div>
    </div>
    
    <div class="dashboard-card mt-3">
        <form action="" method="post" enctype="multipart/form-data">
            <input type="hidden" name="csrf_token" value="<?php echo generateCSRFToken(); ?>">
            
            <div class="row">
                <!-- Left Column -->
                <div class="col-md-6">
                    <!-- Basic Info Section -->
                    <div class="card mb-4">
                        <div class="card-header bg-primary text-white">
                            <h3><i class="fas fa-user"></i> Basic Information</h3>
                        </div>
                        <div class="card-body">
                            <div class="form-group">
                                <label for="name">Full Name <span class="text-danger">*</span></label>
                                <input type="text" name="name" id="name" class="form-control" value="<?php echo $student['name']; ?>" required>
                            </div>
                            
                            <div class="form-group">
                                <label for="gender">Gender <span class="text-danger">*</span></label>
                                <select name="gender" id="gender" class="form-control" required>
                                    <option value="">Select Gender</option>
                                    <option value="male" <?php echo $student['gender'] === 'male' ? 'selected' : ''; ?>>Male</option>
                                    <option value="female" <?php echo $student['gender'] === 'female' ? 'selected' : ''; ?>>Female</option>
                                    <option value="other" <?php echo $student['gender'] === 'other' ? 'selected' : ''; ?>>Other</option>
                                </select>
                            </div>
                            
                            <div class="form-group">
                                <label for="dob">Date of Birth <span class="text-danger">*</span></label>
                                <input type="date" name="dob" id="dob" class="form-control" value="<?php echo isset($student['date_of_birth']) ? $student['date_of_birth'] : ''; ?>" required>
                            </div>
                            
                            <div class="form-group">
                                <label for="father_name">Father's Name</label>
                                <input type="text" name="father_name" id="father_name" class="form-control" value="<?php echo isset($student['parent_name']) ? $student['parent_name'] : ''; ?>">
                            </div>
                        </div>
                    </div>
                    
                    <!-- Contact Info Section -->
                    <div class="card mb-4">
                        <div class="card-header bg-info text-white">
                            <h3><i class="fas fa-address-card"></i> Contact Information</h3>
                        </div>
                        <div class="card-body">
                            <div class="form-group">
                                <label for="email">Email <span class="text-danger">*</span></label>
                                <input type="email" name="email" id="email" class="form-control" value="<?php echo $student['email']; ?>" required>
                            </div>
                            
                            <div class="form-group">
                                <label for="phone">Phone Number</label>
                                <input type="tel" name="phone" id="phone" class="form-control" value="<?php echo $student['phone']; ?>">
                            </div>
                            
                            <div class="form-group">
                                <label for="permanent_address">Permanent Address</label>
                                <textarea name="permanent_address" id="permanent_address" class="form-control" rows="3"><?php 
                                    // Extract permanent address from the address field
                                    $permanentAddress = isset($student['address']) ? $student['address'] : '';
                                    // If address contains 'Current Address:', extract only the permanent part
                                    if (strpos($permanentAddress, 'Current Address:') !== false) {
                                        $permanentAddress = trim(substr($permanentAddress, 0, strpos($permanentAddress, 'Current Address:')));
                                    }
                                    echo $permanentAddress;
                                ?></textarea>
                            </div>
                            
                            <div class="form-group">
                                <label for="current_address">Current Address</label>
                                <textarea name="current_address" id="current_address" class="form-control" rows="3"><?php 
                                    // Extract current address from the address field if it exists
                                    $currentAddress = '';
                                    if (isset($student['address']) && strpos($student['address'], 'Current Address:') !== false) {
                                        $currentAddress = trim(substr($student['address'], strpos($student['address'], 'Current Address:') + strlen('Current Address:')));
                                    }
                                    echo $currentAddress;
                                ?></textarea>
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- Right Column -->
                <div class="col-md-6">
                    <!-- Academic Info Section -->
                    <div class="card mb-4">
                        <div class="card-header bg-success text-white">
                            <h3><i class="fas fa-graduation-cap"></i> Academic Information</h3>
                        </div>
                        <div class="card-body">
                            <div class="form-group">
                                <label for="department">Department <span class="text-danger">*</span></label>
                                <select name="department" id="department" class="form-control" required>
                                    <option value="">Select Department</option>
                                    <?php foreach (DEPARTMENTS as $code => $name): ?>
                                        <option value="<?php echo $code; ?>" <?php echo isset($currentClass['department_code']) && $currentClass['department_code'] === $code ? 'selected' : ''; ?>>
                                            <?php echo $name; ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            
                            <div class="form-group">
                                <label for="session">Session <span class="text-danger">*</span></label>
                                <input type="text" name="session" id="session" class="form-control" value="<?php echo isset($student['session']) ? $student['session'] : date('Y') . '-' . (date('Y') + 1); ?>" required placeholder="e.g., 2023-2024">
                            </div>
                            
                            <div class="form-group">
                                <label for="semester">Semester <span class="text-danger">*</span></label>
                                <select name="semester" id="semester" class="form-control" required>
                                    <?php for ($i = 1; $i <= 8; $i++): ?>
                                        <option value="<?php echo $i; ?>" <?php echo isset($currentClass['semester']) && $currentClass['semester'] == $i ? 'selected' : ''; ?>>
                                            Semester <?php echo $i; ?>
                                        </option>
                                    <?php endfor; ?>
                                </select>
                            </div>
                            
                            <div class="form-group">
                                <label for="roll_number">Roll Number <span class="text-danger">*</span></label>
                                <input type="text" name="roll_number" id="roll_number" class="form-control" value="<?php echo $student['roll_number']; ?>" required>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Account Settings Section -->
                    <div class="card mb-4">
                        <div class="card-header bg-warning text-white">
                            <h3><i class="fas fa-cog"></i> Account Settings</h3>
                        </div>
                        <div class="card-body">
                            <div class="form-group">
                                <label for="status">Status <span class="text-danger">*</span></label>
                                <select name="status" id="status" class="form-control" required>
                                    <option value="active" <?php echo $student['status'] === 'active' ? 'selected' : ''; ?>>Active</option>
                                    <option value="inactive" <?php echo $student['status'] === 'inactive' ? 'selected' : ''; ?>>Inactive</option>
                                </select>
                            </div>
                            
                            <div class="form-group">
                                <label for="password">Password</label>
                                <input type="password" name="password" id="password" class="form-control" minlength="6">
                                <small class="form-text text-muted">Leave blank to keep current password. Minimum 6 characters if changing.</small>
                            </div>
                            
                            <div class="form-group">
                                <label for="photo">Profile Photo</label>
                                <input type="file" name="photo" id="photo" class="form-control" accept="image/*">
                                <?php if (!empty($student['profile_photo'])): ?>
                                    <div class="mt-2">
                                        <img src="<?php echo SITE_URL . '/assets/images/profile_photos/' . $student['profile_photo']; ?>" 
                                             alt="Current photo" class="img-thumbnail" style="max-width: 150px;">
                                    </div>
                                <?php endif; ?>
                                <small class="form-text text-muted">Leave blank to keep current photo. Max 5MB. Allowed formats: JPG, PNG, GIF.</small>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            
            <div class="form-group text-center mt-4">
                <button type="submit" class="btn btn-primary btn-lg">
                    <i class="fas fa-save"></i> Update Student
                </button>
            </div>
        </form>
    </div>
</div>

<?php include_once '../includes/footer.php'; ?> 