<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);
error_log("[DEBUG] add-student.php loaded, REQUEST_METHOD: " . $_SERVER['REQUEST_METHOD']);

// Show errors on the page for debugging
if (isset($_GET['debug'])) {
    echo '<div style="background:#fee;color:#900;padding:10px;font-size:16px;">';
    echo '<b>DEBUG MODE ENABLED</b><br>';
    ini_set('display_errors', 1);
    error_reporting(E_ALL);
    echo '</div>';
}


$pageTitle = 'Add New Student';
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


// Define variables to store form data
$name = '';
$gender = '';
$dob = '';
$email = '';
$phone = '';
$father_name = '';
$department = '';
$session = '';
$semester = '';
$roll_number = '';
$permanent_address = '';
$current_address = '';
$password = '';
$student_id = '';
$subjects = [];
$errors = [];

// Process form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $csrfToken = $_POST['csrf_token'] ?? '';
    
    // Validate CSRF token

    if (!verifyCSRFToken($csrfToken)) {
        error_log('[DEBUG] CSRF token invalid in add-student.php');
        setFlashMessage('danger', 'Invalid form submission. Please try again.');
        // Don't redirect, let the form show with the error message
        $formError = true;
    }
    

    // Retrieve and sanitize input
    $name = sanitize($_POST['name'] ?? '');
    $gender = sanitize($_POST['gender'] ?? '');
    $dob = sanitize($_POST['dob'] ?? '');
$email = sanitize($_POST['email'] ?? '');
    $phone = sanitize($_POST['phone'] ?? '');
    $father_name = sanitize($_POST['father_name'] ?? '');
    $department = sanitize($_POST['department'] ?? '');
    $session = sanitize($_POST['session'] ?? '');
    $semester = (int)($_POST['semester'] ?? 0);
    $roll_number = sanitize($_POST['roll_number'] ?? '');
    $permanent_address = sanitize($_POST['permanent_address'] ?? '');
    $current_address = sanitize($_POST['current_address'] ?? '');
    $password = $_POST['password'] ?? '';
    $student_id = sanitize($_POST['student_id'] ?? '');
    
    // Get selected subjects
    $subjects = isset($_POST['subjects']) ? $_POST['subjects'] : [];
    

    // Validate input
    if (empty($name)) {
        error_log('[DEBUG] Name is required');
        $errors['name'] = 'Name is required.';
    }
    
    if (empty($gender) || !in_array($gender, ['male', 'female', 'other'])) {
        error_log('[DEBUG] Gender is invalid or missing');
        $errors['gender'] = 'Please select a valid gender.';
    }
    
    if (empty($dob)) {
        error_log('[DEBUG] DOB is required');
        $errors['dob'] = 'Date of birth is required.';
    } elseif (strtotime($dob) > time()) {
        error_log('[DEBUG] DOB is in the future');
        $errors['dob'] = 'Date of birth cannot be in the future.';
    }
    
    if (empty($email)) {
        error_log('[DEBUG] Email is required');
        $errors['email'] = 'Email is required.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        error_log('[DEBUG] Email format invalid: ' . $email);
        $errors['email'] = 'Invalid email format.';
    } // Duplicate email check removed as per user request
    
    if (empty($roll_number)) {
        error_log('[DEBUG] Roll number is required');
        $errors['roll_number'] = 'Roll number is required.';
    } // Duplicate roll number check removed as per user request
    
    if (empty($department) || !array_key_exists($department, DEPARTMENTS)) {
        error_log('[DEBUG] Department is invalid or missing');
        $errors['department'] = 'Please select a valid department.';
    }
    
    if (empty($session) || !preg_match('/^\d{4}-\d{4}$/', $session)) {
        error_log('[DEBUG] Session format invalid: ' . $session);
        $errors['session'] = 'Session must be in format YYYY-YYYY (e.g., 2023-2024).';
    }
    
    if (empty($semester) || !is_numeric($semester) || $semester < 1 || $semester > 8) {
        error_log('[DEBUG] Semester is invalid: ' . $semester);
        $errors['semester'] = 'Semester must be between 1 and 8.';
    }
    
    if (empty($password)) {
        error_log('[DEBUG] Password is required');
        $errors['password'] = 'Password is required.';
    } elseif (strlen($password) < 6) {
        error_log('[DEBUG] Password too short');
        $errors['password'] = 'Password must be at least 6 characters long.';
    }
    
    // Phone validation (optional field)
    if (!empty($phone) && !preg_match('/^\+?\d{10,15}$/', $phone)) {
        $errors['phone'] = 'Invalid phone number format.';
    }
    
    if (empty($student_id)) {
        error_log('[DEBUG] Student ID is required');
        $errors['student_id'] = 'Student ID is required.';
    } else {
        // Check if student ID already exists
        $stmt = $db->prepare("SELECT s.user_id FROM students s JOIN users u ON s.user_id = u.user_id WHERE u.user_id = ?");
        $stmt->bind_param("s", $student_id);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows > 0) {
            $errors['student_id'] = 'Student ID already exists.';
        }
    }
    
    // If no errors, insert data

    if (empty($errors) && !isset($formError)) {

        $db->beginTransaction();
        
        try {
            // Generate user ID
            $user_id = generateUserId('student', $db);
            
            // Hash the password

            $hashedPassword = hashPassword($password);
            
            // Debug information
            error_log("Attempting to create student with ID: $user_id");
            
            // Insert user data

            $role = 'student';
            $status = 'active';
            $username = $student_id; // Set username to student_id
            $stmt = $db->prepare("INSERT INTO users (user_id, username, email, password, role, status) VALUES (?, ?, ?, ?, ?, ?)");
            $stmt->bind_param("ssssss", $user_id, $username, $email, $hashedPassword, $role, $status);
            
            if (!$stmt->execute()) {
                error_log("Failed to create user account. Error: " . $stmt->error);
                throw new Exception("Failed to create user account. Error: " . $stmt->error);
            }
            
            // Insert student data
            $stmt = $db->prepare("
                INSERT INTO students (
                    user_id, roll_number, admission_number, name, email, date_of_birth, gender, phone, permanent_address, current_address, parent_name, parent_phone
                ) VALUES (
                    ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?
                )
            ");
            $stmt->bind_param(
                "ssssssssssss",
                $user_id, $roll_number, $student_id, $name, $email, $dob, $gender, $phone, $permanent_address, $current_address, $father_name, $phone
            );
            
            if (!$stmt->execute()) {
                error_log("Failed to create student record. Error: " . $stmt->error);
                throw new Exception("Failed to create student record. Error: " . $stmt->error);
            }
            
            // Get the student's ID

            $studentId = $db->getLastInsertId();
            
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
            } else {

                $departmentId = $result->fetch_assoc()['id'];
            }
            
            // Now get or create class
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
                $className = "Class-" . $department . "-Sem" . $semester;
                $stmt = $db->prepare("
                    INSERT INTO classes (name, department_id, semester) 
                    VALUES (?, ?, ?)
                ");
                $stmt->bind_param("sii", $className, $departmentId, $semester);
                
                if (!$stmt->execute()) {
                    error_log("Failed to create class. Error: " . $stmt->error);
                    throw new Exception("Failed to create class. Error: " . $stmt->error);
                }
                

                $classId = $db->getLastInsertId();
            } else {

                $classId = $result->fetch_assoc()['id'];
            }
            
            // Before inserting into student_classes, check if the class has a department
            $classCheck = $db->prepare("SELECT department_id FROM classes WHERE id = ?");
            $classCheck->bind_param("i", $classId);
            $classCheck->execute();
            $classResult = $classCheck->get_result();
            if ($classResult && $classResult->num_rows > 0) {
                $classRow = $classResult->fetch_assoc();
                if (!empty($classRow['department_id'])) {
                    // Insert into student_classes
                    $currentYear = date('Y');
                    $academicYear = $currentYear . '-' . ($currentYear + 1);
                    $stmt = $db->prepare("
                        INSERT INTO student_classes (student_id, class_id, academic_year) 
                        VALUES (?, ?, ?)
                    ");
                    $stmt->bind_param("iis", $studentId, $classId, $academicYear);
                    if (!$stmt->execute()) {
                        error_log("Failed to assign student to class. Error: " . $stmt->error);
                        throw new Exception("Failed to assign student to class. Error: " . $stmt->error);
                    }
                } else {
                    throw new Exception("Selected class is not linked to any department. Please select a valid class.");
                }
            } else {
                throw new Exception("Selected class does not exist.");
            }
            
            // Assign selected subjects to the student

            if (!empty($subjects) && isset($classId)) {

                $stmt = $db->prepare("INSERT INTO student_subjects (student_id, subject_id, academic_year) VALUES (?, ?, ?)");
                foreach ($subjects as $subjectId) {
                    // Check if the subject_id is valid (optional but good practice)

                    $stmtCheck = $db->prepare("SELECT id FROM subjects WHERE id = ?");
                    $stmtCheck->bind_param("i", $subjectId);
                    $stmtCheck->execute();
                    if ($stmtCheck->get_result()->num_rows > 0) {

                         $stmt->bind_param("iis", $studentId, $subjectId, $academicYear);
                         $stmt->execute();
                    } else {
                        error_log("Attempted to assign invalid subject ID: $subjectId to student ID: $user_id");
                    }
                }
            }
            
            // Handle file upload if provided

            if (isset($_FILES['photo']) && $_FILES['photo']['error'] === UPLOAD_ERR_OK) {

                $uploadResult = uploadImage($_FILES['photo']);
                
                if ($uploadResult['status']) {
                    $photoPath = $uploadResult['filename'];
                    
                    // Update student with photo path

                    $stmt = $db->prepare("UPDATE students SET profile_photo = ? WHERE user_id = ?");
                    $stmt->bind_param("ss", $photoPath, $user_id);
                    

                    if (!$stmt->execute()) {
                        error_log("Failed to update student photo. Error: " . $stmt->error);
                    }
                }
            }
            
            // Log activity

            logActivity($_SESSION['user_id'], 'add_student', "Added new student: $name (ID: $user_id)");
            
            // Set success message with student details
            $successMessage = "Student added successfully!\n";
            $successMessage .= "Student ID: $user_id\n";
            $successMessage .= "Name: $name\n";
            $successMessage .= "Email: $email\n";
            $successMessage .= "Roll Number: $roll_number";
            

            setFlashMessage('success', nl2br($successMessage));
            

            $db->commit();
            redirect(SITE_URL . '/admin/manage-students.php');
            
        } catch (Exception $e) {

            $db->rollback();
            error_log('[DEBUG] Exception in add-student.php: ' . $e->getMessage());
            $errorDetails = 'Failed to add student. ';
            $errorDetails .= 'Error: ' . $e->getMessage();
            if (strpos($e->getMessage(), 'Duplicate entry') !== false) {
                if (strpos($e->getMessage(), 'email') !== false) {
                    $errorDetails = 'This email address is already registered.';
                } elseif (strpos($e->getMessage(), 'roll_number') !== false) {
                    $errorDetails = 'This roll number is already taken.';
                } elseif (strpos($e->getMessage(), 'username') !== false) {
                    $errorDetails = 'This student ID is already used as username.';
                }
            }
            setFlashMessage('danger', $errorDetails);
            echo '<div class="alert alert-danger">' . $errorDetails . '</div>';
            // Don't redirect, let the form show with the error message
        }
    }
}

// Include header
$relativePath = '../';
include_once '../includes/header.php';
?>

<div class="dashboard">
    <div class="flex" style="justify-content: space-between; align-items: center;">
        <h1>Add New Student</h1>
        <a href="<?php echo SITE_URL; ?>/admin/manage-students.php" class="btn btn-secondary">
            <i class="fas fa-arrow-left"></i> Back to Students List
        </a>
    </div>
    
    <!-- Display flash messages -->
    <div id="message-container" class="mt-3">
        <?php 
        $flashMessage = getFlashMessage();
        if ($flashMessage): 
        ?>
            <div class="alert alert-<?php echo $flashMessage['type']; ?> alert-dismissible fade show" role="alert">
                <?php echo $flashMessage['message']; ?>
                <button type="button" class="close" data-dismiss="alert" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
        <?php endif; ?>
    </div>
    
    <!-- Display all validation errors at the top of the form -->
    <div id="all-errors" class="mt-3">
        <?php if (!empty($errors)) : ?>
            <div class="alert alert-danger">
                <ul>
                    <?php foreach ($errors as $field => $error) : ?>
                        <li><strong><?php echo ucfirst($field); ?>:</strong> <?php echo $error; ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>
    </div>

    <div class="dashboard-card mt-3">
        <form action="" method="post" enctype="multipart/form-data">
            <input type="hidden" name="csrf_token" value="<?php echo generateCSRFToken(); ?>">
            
            <div class="row">
                <!-- Left Column -->
                <div class="col-md-6">
                    <!-- Student ID and Basic Info Section -->
                    <div class="card mb-4">
                        <div class="card-header bg-primary text-white">
                            <h3><i class="fas fa-id-card"></i> Student ID & Basic Information</h3>
                        </div>
                        <div class="card-body">
                            
                            <div class="form-group">
                                <label for="student_id">Student ID <span class="text-danger">*</span></label>
                                <input type="text" name="student_id" id="student_id" class="form-control <?php echo isset($errors['student_id']) ? 'error' : ''; ?>" value="<?php echo $student_id; ?>" placeholder="Enter student ID" required>
                                <?php if (isset($errors['student_id'])): ?>
                                    <div class="error-message"><?php echo $errors['student_id']; ?></div>
                                <?php endif; ?>
                                <small class="text-muted">This ID will be used for login and identification.</small>
                            </div>
                            
                            <div class="form-group">
                                <label for="name">Full Name <span class="text-danger">*</span></label>
                                <input type="text" name="name" id="name" class="form-control <?php echo isset($errors['name']) ? 'error' : ''; ?>" value="<?php echo $name; ?>" required>
                                <?php if (isset($errors['name'])): ?>
                                    <div class="error-message"><?php echo $errors['name']; ?></div>
                                <?php endif; ?>
                            </div>
                            
                            <div class="form-row">
                                <div class="form-group col-md-6">
                                    <label for="gender">Gender <span class="text-danger">*</span></label>
                                    <select name="gender" id="gender" class="form-control <?php echo isset($errors['gender']) ? 'error' : ''; ?>" required>
                                        <option value="">Select Gender</option>
                                        <option value="male" <?php echo $gender === 'male' ? 'selected' : ''; ?>>Male</option>
                                        <option value="female" <?php echo $gender === 'female' ? 'selected' : ''; ?>>Female</option>
                                        <option value="other" <?php echo $gender === 'other' ? 'selected' : ''; ?>>Other</option>
                                    </select>
                                    <?php if (isset($errors['gender'])): ?>
                                        <div class="error-message"><?php echo $errors['gender']; ?></div>
                                    <?php endif; ?>
                                </div>
                                
                                <div class="form-group col-md-6">
                                    <label for="dob">Date of Birth <span class="text-danger">*</span></label>
                                    <input type="date" name="dob" id="dob" class="form-control <?php echo isset($errors['dob']) ? 'error' : ''; ?>" value="<?php echo $dob; ?>" required>
                                    <?php if (isset($errors['dob'])): ?>
                                        <div class="error-message"><?php echo $errors['dob']; ?></div>
                                    <?php endif; ?>
                                </div>
                            </div>
                            
                            <div class="form-group">
                                <label for="father_name">Father's Name</label>
                                <input type="text" name="father_name" id="father_name" class="form-control" value="<?php echo $father_name; ?>">
                            </div>
                            
                            <div class="form-group">
                                <label for="photo">Photo</label>
                                <input type="file" name="photo" id="photo" class="form-control-file" accept="image/*">
                                <small class="text-muted">Max file size: 5MB. Allowed formats: JPG, PNG, GIF.</small>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Contact Information Section -->
                    <div class="card mb-4">
                        <div class="card-header bg-info text-white">
                            <h3><i class="fas fa-address-book"></i> Contact Information</h3>
                        </div>
                        <div class="card-body">
                            <div class="form-group">
                                <label for="email">Email <span class="text-danger">*</span></label>
                                <input type="email" name="email" id="email" class="form-control <?php echo isset($errors['email']) ? 'error' : ''; ?>" value="<?php echo $email; ?>" required>
                                <?php if (isset($errors['email'])): ?>
                                    <div class="error-message"><?php echo $errors['email']; ?></div>
                                <?php endif; ?>
                            </div>
                            
                            <div class="form-group">
                                <label for="phone">Phone Number</label>
                                <input type="text" name="phone" id="phone" class="form-control" value="<?php echo $phone; ?>">
                            </div>
                            
                            <div class="form-group">
                                <label for="permanent_address">Permanent Address</label>
                                <textarea name="permanent_address" id="permanent_address" class="form-control" rows="2"><?php echo $permanent_address; ?></textarea>
                            </div>
                            
                            <div class="form-group">
                                <label for="current_address">Current Address</label>
                                <textarea name="current_address" id="current_address" class="form-control" rows="2"><?php echo $current_address; ?></textarea>
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- Right Column -->
                <div class="col-md-6">
                    <!-- Academic Information Section -->
                    <div class="card mb-4">
                        <div class="card-header bg-success text-white">
                            <h3><i class="fas fa-graduation-cap"></i> Academic Information</h3>
                        </div>
                        <div class="card-body">
                            <div class="form-group">
                                <label for="department">Department <span class="text-danger">*</span></label>
                                <select name="department" id="department" class="form-control <?php echo isset($errors['department']) ? 'error' : ''; ?>" required>
                                    <option value="">Select Department</option>
                                    <?php foreach (DEPARTMENTS as $code => $name): ?>
                                        <option value="<?php echo $code; ?>" <?php echo $department === $code ? 'selected' : ''; ?>>
                                            <?php echo $name; ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <?php if (isset($errors['department'])): ?>
                                    <div class="error-message"><?php echo $errors['department']; ?></div>
                                <?php endif; ?>
                            </div>
                            
                            <div class="form-row">
                                <div class="form-group col-md-6">
                                    <label for="session">Session <span class="text-danger">*</span></label>
                                    <input type="text" name="session" id="session" class="form-control <?php echo isset($errors['session']) ? 'error' : ''; ?>" value="<?php echo $session; ?>" placeholder="e.g., 2023-2027" required>
                                    <?php if (isset($errors['session'])): ?>
                                        <div class="error-message"><?php echo $errors['session']; ?></div>
                                    <?php endif; ?>
                                </div>
                                
                                <div class="form-group col-md-6">
                                    <label for="semester">Semester <span class="text-danger">*</span></label>
                                    <input type="number" name="semester" id="semester" class="form-control <?php echo isset($errors['semester']) ? 'error' : ''; ?>" value="<?php echo $semester; ?>" placeholder="e.g., 1" required min="1" max="8">
                                    <?php if (isset($errors['semester'])): ?>
                                        <div class="error-message"><?php echo $errors['semester']; ?></div>
                                    <?php endif; ?>
                                </div>
                            </div>
                            
                            <div class="form-group">
                                <label for="roll_number">Roll Number <span class="text-danger">*</span></label>
                                <input type="text" name="roll_number" id="roll_number" class="form-control <?php echo isset($errors['roll_number']) ? 'error' : ''; ?>" value="<?php echo $roll_number; ?>" required>
                                <?php if (isset($errors['roll_number'])): ?>
                                    <div class="error-message"><?php echo $errors['roll_number']; ?></div>
                                <?php endif; ?>
                            </div>
                            
                            <div class="form-group">
                                <label for="password">Password <span class="text-danger">*</span></label>
                                <div class="input-group">
                                    <input type="password" name="password" id="password" class="form-control <?php echo isset($errors['password']) ? 'error' : ''; ?>" required>
                                    <div class="input-group-append">
                                        <span class="input-group-text toggle-password" style="cursor: pointer;">
                                            <i class="fas fa-eye"></i>
                                        </span>
                                    </div>
                                </div>
                                <?php if (isset($errors['password'])): ?>
                                    <div class="error-message"><?php echo $errors['password']; ?></div>
                                <?php endif; ?>
                                <small class="text-muted">Password must be at least 6 characters long.</small>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Subject Assignment Section -->
                    <div class="card mb-4">
                        <div class="card-header bg-warning text-white">
                            <h3><i class="fas fa-book"></i> Assign Subjects</h3>
                        </div>
                        <div class="card-body" id="subjects-list">
                            <p>Select a Department and Semester above to load available subjects.</p>
                            <!-- Subjects will be loaded here dynamically based on Department and Semester selection -->
                        </div>
                    </div>
                    
                    <!-- Password Information Section -->
                    <div class="card mb-4">
                        <div class="card-header bg-warning text-white">
                            <h3><i class="fas fa-key"></i> Password Information</h3>
                        </div>
                        <div class="card-body">
                            <div class="form-group">
                                <label for="password">Password <span class="text-danger">*</span></label>
                                <div class="input-group">
                                    <input type="password" name="password" id="password" class="form-control <?php echo isset($errors['password']) ? 'error' : ''; ?>" required>
                                    <div class="input-group-append">
                                        <span class="input-group-text toggle-password" style="cursor: pointer;">
                                            <i class="fas fa-eye"></i>
                                        </span>
                                    </div>
                                </div>
                                <?php if (isset($errors['password'])): ?>
                                    <div class="error-message"><?php echo $errors['password']; ?></div>
                                <?php endif; ?>
                                <small class="text-muted">Password must be at least 6 characters long.</small>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            
            <div class="form-group mt-4 text-center">
                <button type="submit" class="btn btn-primary btn-lg px-5">
                    <i class="fas fa-save"></i> Add Student
                </button>
                <a href="<?php echo SITE_URL; ?>/admin/manage-students.php" class="btn btn-secondary btn-lg px-5 ml-2">
                    <i class="fas fa-times"></i> Cancel
                </a>
            </div>
        </form>
    </div>
</div>

<script>
    document.addEventListener('DOMContentLoaded', function() {
        const departmentSelect = document.getElementById('department');
        const semesterInput = document.getElementById('semester');
        const subjectsListDiv = document.getElementById('subjects-list');

        function loadSubjects() {
            const departmentId = departmentSelect.value;
            const semester = semesterInput.value;

            if (departmentId && semester && semester >= 1 && semester <= 8) {
                subjectsListDiv.innerHTML = '<p>Loading subjects...</p>';
                fetch(`<?php echo SITE_URL; ?>/admin/get_subjects.php?department_id=${departmentId}&semester=${semester}`)
                    .then(response => response.json())
                    .then(data => {
                        subjectsListDiv.innerHTML = ''; // Clear loading message
                        if (data.error) {
                            subjectsListDiv.innerHTML = '<p class="text-danger">Error loading subjects: ' + data.error + '</p>';
                        } else if (data.length > 0) {
                            data.forEach(subject => {
                                const checkboxDiv = document.createElement('div');
                                checkboxDiv.classList.add('form-check');
                                checkboxDiv.innerHTML = `
                                    <input class="form-check-input" type="checkbox" name="subjects[]" value="${subject.id}" id="subject-${subject.id}">
                                    <label class="form-check-label" for="subject-${subject.id}">
                                        ${subject.subject_name} (${subject.subject_code})
                                    </label>
                                `;
                                subjectsListDiv.appendChild(checkboxDiv);
                            });
                        } else {
                            subjectsListDiv.innerHTML = '<p>No subjects found for this department and semester.</p>';
                        }
                    })
                    .catch(error => {
                        subjectsListDiv.innerHTML = '<p class="text-danger">Failed to load subjects.</p>';
                        console.error('Error fetching subjects:', error);
                    });
            } else {
                subjectsListDiv.innerHTML = '<p>Select a Department and enter a valid Semester (1-8) to load available subjects.</p>';
            }
        }

        // Load subjects on page load if department and semester are already selected (e.g., after form submission error)
        if (departmentSelect.value && semesterInput.value) {
            loadSubjects();
        }

        // Add event listeners
        departmentSelect.addEventListener('change', loadSubjects);
        semesterInput.addEventListener('change', loadSubjects);
        semesterInput.addEventListener('input', loadSubjects); // Also listen for input as type is number
    });

    // Toggle password visibility
    document.addEventListener('DOMContentLoaded', function() {
        const togglePasswordBtn = document.querySelector('.toggle-password');
        const passwordField = document.getElementById('password');
        
        togglePasswordBtn.addEventListener('click', function() {
            const type = passwordField.getAttribute('type') === 'password' ? 'text' : 'password';
            passwordField.setAttribute('type', type);
            
            // Toggle the eye icon
            const icon = this.querySelector('i');
            if (type === 'text') {
                icon.classList.remove('fa-eye');
                icon.classList.add('fa-eye-slash');
            } else {
                icon.classList.remove('fa-eye-slash');
                icon.classList.add('fa-eye');
            }
        });
    });
</script>

<?php include_once '../includes/footer.php'; ?> 