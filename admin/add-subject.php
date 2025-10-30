<?php
$pageTitle = 'Add Subject';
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

// Get all departments for the dropdown
$departments = $db->query("SELECT id, name, code FROM departments ORDER BY name")->fetch_all(MYSQLI_ASSOC);

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Debug raw POST data
    error_log('Raw POST data: ' . print_r($_POST, true));
    error_log('POST department_id type: ' . gettype($_POST['department_id']));
    error_log('POST department_id value: [' . $_POST['department_id'] . ']');
    
    // Basic validation first
    if (!isset($_POST['name']) || !isset($_POST['code']) || !isset($_POST['department_id'])) {
        error_log('Missing required POST fields');
        setFlashMessage('danger', 'Please fill in all required fields.');
    } else {
        // Process the form data
        $name = trim(sanitize($_POST['name']));
        $code = trim(sanitize($_POST['code']));
        $departmentId = filter_var($_POST['department_id'], FILTER_VALIDATE_INT);
        $semester = filter_var($_POST['semester'], FILTER_VALIDATE_INT);
        $description = trim(sanitize($_POST['description'] ?? ''));
        
        // Debug processed values
        error_log('Processed values:');
        error_log('Name: [' . $name . ']');
        error_log('Code: [' . $code . ']');
        error_log('Department ID: [' . $departmentId . '] (type: ' . gettype($departmentId) . ')');
        error_log('Semester: [' . $semester . '] (type: ' . gettype($semester) . ')');
        error_log('Description: [' . $description . ']');
        
        // Validate each field
        $errors = [];
        
        // Name validation
        if (strlen($name) < 2) {
            $errors[] = 'Subject name must be at least 2 characters long.';
        }
        
        // Code validation
        if (empty($code)) {
            $errors[] = 'Subject code is required.';
        } elseif (!preg_match('/^[A-Za-z0-9-]+$/', $code)) {
            $errors[] = 'Subject code can only contain letters, numbers, and hyphens.';
        }
        
        // Department validation
        if ($departmentId === false || $departmentId <= 0) {
            $errors[] = 'Please select a valid department.';
        } else {
            // Verify department exists
            $stmt = $db->prepare("SELECT id FROM departments WHERE id = ?");
            $stmt->bind_param("i", $departmentId);
            $stmt->execute();
            if ($stmt->get_result()->num_rows === 0) {
                $errors[] = 'Selected department does not exist.';
            }
        }
        
        // Semester validation
        if ($semester === false || $semester < 1 || $semester > 8) {
            $errors[] = 'Please select a valid semester (1-8).';
        }
        
        if (!empty($errors)) {
            // Store form data for repopulation
            $_SESSION['form_data'] = [
                'name' => $name,
                'code' => $code,
                'department_id' => $departmentId,
                'semester' => $semester,
                'description' => $description
            ];
            setFlashMessage('danger', implode('<br>', $errors));
        } else {
            // Check if subject code already exists
            $stmt = $db->prepare("SELECT id FROM subjects WHERE code = ?");
            $stmt->bind_param("s", $code);
            $stmt->execute();
            
            if ($stmt->get_result()->num_rows > 0) {
                setFlashMessage('danger', 'Subject code already exists.');
                $_SESSION['form_data'] = [
                    'name' => $name,
                    'code' => $code,
                    'department_id' => $departmentId,
                    'semester' => $semester,
                    'description' => $description
                ];
            } else {
                // Insert new subject
                $stmt = $db->prepare("
                    INSERT INTO subjects (name, code, department_id, semester, description) 
                    VALUES (?, ?, ?, ?, ?)
                ");
                $stmt->bind_param("ssiis", $name, $code, $departmentId, $semester, $description);
                
                if ($stmt->execute()) {
                    $subjectId = $stmt->insert_id;
                    logActivity("Added new subject: $name", $_SESSION['user_id']);
                    setFlashMessage('success', 'Subject added successfully.');
                    redirect(SITE_URL . '/admin/manage-subjects.php');
                } else {
                    error_log('Database error: ' . $stmt->error);
                    setFlashMessage('danger', 'Failed to add subject. Please try again.');
                    $_SESSION['form_data'] = [
                        'name' => $name,
                        'code' => $code,
                        'department_id' => $departmentId,
                        'semester' => $semester,
                        'description' => $description
                    ];
                }
            }
        }
    }
}

// Get form data from session if available
$formData = $_SESSION['form_data'] ?? [];
unset($_SESSION['form_data']); // Clear the stored data

// Include header
$relativePath = '../';
include_once '../includes/header.php';
?>

<div class="dashboard">
    <div class="flex" style="justify-content: space-between; align-items: center;">
        <h1>Add New Subject</h1>
        <a href="<?php echo SITE_URL; ?>/admin/manage-subjects.php" class="btn btn-secondary">
            <i class="fas fa-arrow-left"></i> Back to Subjects
        </a>
    </div>

    <div class="card mt-4">
        <div class="card-body">
            <form action="<?php echo htmlspecialchars($_SERVER['PHP_SELF']); ?>" method="post" class="needs-validation" novalidate>
                <div class="row">
                    <div class="col-md-6">
                        <div class="form-group">
                            <label for="name">Subject Name: <span class="text-danger">*</span></label>
                            <input type="text" 
                                   class="form-control" 
                                   id="name" 
                                   name="name" 
                                   value="<?php echo htmlspecialchars($formData['name'] ?? ''); ?>" 
                                   required
                                   minlength="2">
                            <div class="invalid-feedback">Please enter a valid subject name (minimum 2 characters).</div>
                        </div>
                    </div>
                    
                    <div class="col-md-6">
                        <div class="form-group">
                            <label for="code">Subject Code: <span class="text-danger">*</span></label>
                            <input type="text" 
                                   class="form-control" 
                                   id="code" 
                                   name="code" 
                                   value="<?php echo htmlspecialchars($formData['code'] ?? ''); ?>" 
                                   required
                                   pattern="[A-Za-z0-9-]+"
                                   title="Subject code should only contain letters, numbers, and hyphens">
                            <div class="invalid-feedback">Please enter a valid subject code (letters, numbers, and hyphens only).</div>
                            <small class="form-text text-muted">Example: CS101, MATH-201</small>
                        </div>
                    </div>
                </div>

                <div class="row mt-3">
                    <div class="col-md-6">
                        <div class="form-group">
                            <label for="department_id">Department: <span class="text-danger">*</span></label>
                            <select class="form-control" id="department_id" name="department_id" required>
                                <option value="">Select Department</option>
                                <?php foreach ($departments as $department): ?>
                                    <option value="<?php echo $department['id']; ?>" 
                                            <?php echo (isset($formData['department_id']) && $formData['department_id'] == $department['id']) ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($department['name']); ?> (<?php echo $department['code']; ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <div class="invalid-feedback">Please select a department from the list.</div>
                        </div>
                    </div>
                    
                    <div class="col-md-6">
                        <div class="form-group">
                            <label for="semester">Semester: <span class="text-danger">*</span></label>
                            <select class="form-control" id="semester" name="semester" required>
                                <option value="">Select Semester</option>
                                <?php for ($i = 1; $i <= 8; $i++): ?>
                                    <option value="<?php echo $i; ?>" 
                                            <?php echo (isset($formData['semester']) && $formData['semester'] == $i) ? 'selected' : ''; ?>>
                                        Semester <?php echo $i; ?>
                                    </option>
                                <?php endfor; ?>
                            </select>
                            <div class="invalid-feedback">Please select a semester (1-8).</div>
                        </div>
                    </div>
                </div>

                <div class="row mt-3">
                    <div class="col-md-12">
                        <div class="form-group">
                            <label for="description">Description:</label>
                            <textarea class="form-control" 
                                      id="description" 
                                      name="description" 
                                      rows="3"><?php echo htmlspecialchars($formData['description'] ?? ''); ?></textarea>
                        </div>
                    </div>
                </div>

                <div class="mt-4">
                    <button type="submit" class="btn btn-primary" name="submit" value="1">
                        <i class="fas fa-save"></i> Add Subject
                    </button>
                    <a href="<?php echo SITE_URL; ?>/admin/manage-subjects.php" class="btn btn-secondary">
                        Cancel
                    </a>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
// Form validation
(function() {
    'use strict';
    window.addEventListener('load', function() {
        var forms = document.getElementsByClassName('needs-validation');
        var validation = Array.prototype.filter.call(forms, function(form) {
            form.addEventListener('submit', function(event) {
                if (form.checkValidity() === false) {
                    event.preventDefault();
                    event.stopPropagation();
                }
                form.classList.add('was-validated');
            }, false);
        });
    }, false);
})();

// Enhanced department validation
document.getElementById('department_id').addEventListener('change', function() {
    if (this.value === '') {
        this.setCustomValidity('Please select a department from the list');
    } else {
        this.setCustomValidity('');
    }
});

// Subject code validation
document.getElementById('code').addEventListener('input', function() {
    if (!this.value.match(/^[A-Za-z0-9-]+$/)) {
        this.setCustomValidity('Subject code can only contain letters, numbers, and hyphens');
    } else {
        this.setCustomValidity('');
    }
});

// Semester validation
document.getElementById('semester').addEventListener('change', function() {
    const semester = parseInt(this.value);
    if (isNaN(semester) || semester < 1 || semester > 8) {
        this.setCustomValidity('Please select a valid semester (1-8)');
    } else {
        this.setCustomValidity('');
    }
});
</script>

<?php include_once '../includes/footer.php'; ?> 