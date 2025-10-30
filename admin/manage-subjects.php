<?php
$pageTitle = 'Manage Subjects';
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

// Handle form submission for adding new subject
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'add') {
    $csrfToken = $_POST['csrf_token'] ?? '';
    
    // Validate CSRF token
    if (!verifyCSRFToken($csrfToken)) {
        setFlashMessage('danger', 'Invalid form submission. Please try again.');
        redirect(SITE_URL . '/admin/manage-subjects.php');
    }
    
    $name = sanitize($_POST['name'] ?? '');
    $departmentCode = sanitize($_POST['department'] ?? '');
    
    // Validate input
    $errors = [];
    
    if (empty($name)) {
        $errors[] = 'Subject name is required.';
    }
    
    if (empty($departmentCode)) {
        $errors[] = 'Department is required.';
    }
    
    if (empty($errors)) {
        try {
            // Get department ID from department code
            $stmt = $db->prepare("SELECT id FROM departments WHERE code = ?");
            $stmt->bind_param("s", $departmentCode);
            $stmt->execute();
            $deptResult = $stmt->get_result();
            
            if ($deptResult->num_rows === 0) {
                throw new Exception("Department not found with code: $departmentCode");
            }
            
            $departmentId = $deptResult->fetch_assoc()['id'];
            
            // Check if subject already exists
            $stmt = $db->prepare("SELECT id FROM subjects WHERE name = ? AND department_id = ?");
            $stmt->bind_param("si", $name, $departmentId);
            $stmt->execute();
            $result = $stmt->get_result();
            
            if ($result->num_rows > 0) {
                setFlashMessage('danger', 'Subject already exists for this department.');
            } else {
                // Insert new subject
                $stmt = $db->prepare("INSERT INTO subjects (name, department_id) VALUES (?, ?)");
                $stmt->bind_param("si", $name, $departmentId);
                $stmt->execute();
                
                setFlashMessage('success', 'Subject added successfully.');
                logActivity($_SESSION['user_id'], 'add_subject', "Added new subject: $name for " . getDepartmentName($departmentCode));
            }
        } catch (Exception $e) {
            setFlashMessage('danger', 'Failed to add subject: ' . $e->getMessage());
        }
        
        redirect(SITE_URL . '/admin/manage-subjects.php');
    } else {
        setFlashMessage('danger', implode('<br>', $errors));
        redirect(SITE_URL . '/admin/manage-subjects.php');
    }
}

// Handle delete action
if (isset($_GET['action']) && $_GET['action'] === 'delete' && isset($_GET['id'])) {
    $subjectId = (int)$_GET['id'];
    
    try {
        $db->beginTransaction();
        
        // Check if subject has any marks or attendance records
        $stmt = $db->prepare("
            SELECT 1 
            FROM marks 
            WHERE subject_id = ?
            UNION
            SELECT 1 
            FROM attendance 
            WHERE subject_id = ?
        ");
        $stmt->bind_param("ii", $subjectId, $subjectId);
        $stmt->execute();
        
        if ($stmt->get_result()->num_rows > 0) {
            throw new Exception('Cannot delete subject because it has associated marks or attendance records.');
        }
        
        // Check if subject is assigned to any teacher
        $stmt = $db->prepare("SELECT 1 FROM teacher_subjects WHERE subject_id = ?");
        $stmt->bind_param("i", $subjectId);
        $stmt->execute();
        
        if ($stmt->get_result()->num_rows > 0) {
            throw new Exception('Cannot delete subject because it is assigned to teachers. Please unassign it first.');
        }
        
        // Delete subject
        $stmt = $db->prepare("DELETE FROM subjects WHERE id = ?");
        $stmt->bind_param("i", $subjectId);
        $stmt->execute();
        
        $db->commit();
        setFlashMessage('success', 'Subject deleted successfully.');
    } catch (Exception $e) {
        $db->rollback();
        setFlashMessage('danger', 'Failed to delete subject: ' . $e->getMessage());
    }
    
    redirect(SITE_URL . '/admin/manage-subjects.php');
}

// Handle subject edit form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'edit') {
    $csrfToken = $_POST['csrf_token'] ?? '';
    
    // Validate CSRF token
    if (!verifyCSRFToken($csrfToken)) {
        setFlashMessage('danger', 'Invalid form submission. Please try again.');
        redirect(SITE_URL . '/admin/manage-subjects.php');
    }
    
    $id = (int)($_POST['id'] ?? 0);
    $name = sanitize($_POST['name'] ?? '');
    $department = sanitize($_POST['department'] ?? '');
    
    // Validate input
    $errors = [];
    
    if (empty($name)) {
        $errors[] = 'Subject name is required.';
    }
    
    if (empty($department)) {
        $errors[] = 'Department is required.';
    }
    
    if (empty($errors)) {
        try {
            // Check if subject already exists
            $stmt = $db->prepare("SELECT id FROM subjects WHERE name = ? AND department_id = ? AND id != ?");
            $stmt->bind_param("ssi", $name, $department, $id);
            $stmt->execute();
            $result = $stmt->get_result();
            
            if ($result->num_rows > 0) {
                setFlashMessage('danger', 'Subject already exists for this department.');
            } else {
                // Update subject
                $stmt = $db->prepare("UPDATE subjects SET name = ?, department_id = ? WHERE id = ?");
                $stmt->bind_param("ssi", $name, $department, $id);
                $stmt->execute();
                
                setFlashMessage('success', 'Subject updated successfully.');
                logActivity($_SESSION['user_id'], 'update_subject', "Updated subject #$id: $name in " . getDepartmentName($department));
            }
        } catch (Exception $e) {
            setFlashMessage('danger', 'Failed to update subject: ' . $e->getMessage());
        }
        
        redirect(SITE_URL . '/admin/manage-subjects.php');
    } else {
        setFlashMessage('danger', implode('<br>', $errors));
        redirect(SITE_URL . '/admin/manage-subjects.php');
    }
}

// Get subjects (with filters if applicable)
$searchDepartment = '';
if (isset($_GET['department'])) {
    $searchDepartment = sanitize($_GET['department']);
}

$query = "SELECT * FROM subjects WHERE 1=1";

if (!empty($searchDepartment)) {
    $query .= " AND department_id = ?";
}

$query .= " ORDER BY department_id, name";

$stmt = $db->prepare($query);

if (!empty($searchDepartment)) {
    $stmt->bind_param("s", $searchDepartment);
}

$stmt->execute();
$result = $stmt->get_result();
$subjects = [];

while ($row = $result->fetch_assoc()) {
    $subjects[] = $row;
}

// Include header
$relativePath = '../';
include_once '../includes/header.php';
?>

<div class="dashboard">
    <div class="flex" style="justify-content: space-between; align-items: center;">
        <h1>Manage Subjects</h1>
        <div>
            <a href="<?php echo SITE_URL; ?>/admin/assign-subjects.php" class="btn btn-info">
                <i class="fas fa-chalkboard-teacher"></i> Assign to Teachers
            </a>
            <a href="<?php echo SITE_URL; ?>/admin/add-subject.php" class="btn btn-primary">
                <i class="fas fa-plus"></i> Add New Subject
            </a>
            <a href="<?php echo SITE_URL; ?>/admin/dashboard.php" class="btn btn-secondary">
                <i class="fas fa-arrow-left"></i> Back to Dashboard
            </a>
        </div>
    </div>
    
    <!-- Add Subject Form -->
    <div class="dashboard-card mt-3">
        <h3>Add New Subject</h3>
        <form action="" method="post" class="flex" style="gap: 1rem; flex-wrap: wrap; align-items: flex-end;">
            <input type="hidden" name="csrf_token" value="<?php echo generateCSRFToken(); ?>">
            <input type="hidden" name="action" value="add">
            
            <div style="flex: 2;">
                <label for="name">Subject Name</label>
                <input type="text" id="name" name="name" class="form-control" required>
            </div>
            
            <div style="flex: 1;">
                <label for="department">Department</label>
                <select id="department" name="department" class="form-control" required>
                    <option value="">Select Department</option>
                    <?php foreach (DEPARTMENTS as $code => $name): ?>
                        <option value="<?php echo $code; ?>"><?php echo $name; ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            
            <div>
                <button type="submit" class="btn btn-primary">Add Subject</button>
            </div>
        </form>
    </div>
    
    <!-- Filter Form -->
    <div class="dashboard-card mt-3">
        <h3>Filter Subjects</h3>
        <form action="" method="get" class="flex" style="gap: 1rem; flex-wrap: wrap; align-items: flex-end;">
            <div style="flex: 1;">
                <label for="filter-department">Department</label>
                <select id="filter-department" name="department" class="form-control">
                    <option value="">All Departments</option>
                    <?php foreach (DEPARTMENTS as $code => $name): ?>
                        <option value="<?php echo $code; ?>" <?php echo $searchDepartment === $code ? 'selected' : ''; ?>>
                            <?php echo $name; ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            
            <div>
                <button type="submit" class="btn btn-primary">Filter</button>
                <a href="<?php echo SITE_URL; ?>/admin/manage-subjects.php" class="btn btn-secondary">Reset</a>
            </div>
        </form>
    </div>
    
    <!-- Subjects List -->
    <div class="dashboard-card mt-3">
        <h3>Subjects List</h3>
        <div class="table-container">
            <table>
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Subject Name</th>
                        <th>Department</th>
                        <th>Created At</th>
                        <th>Updated At</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($subjects)): ?>
                        <tr>
                            <td colspan="6" class="text-center">No subjects found.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($subjects as $subject): ?>
                            <tr>
                                <td><?php echo $subject['id']; ?></td>
                                <td><?php echo $subject['name']; ?></td>
                                <td><?php echo getDepartmentName($subject['department_id']); ?></td>
                                <td><?php echo date('M d, Y H:i', strtotime($subject['created_at'])); ?></td>
                                <td><?php echo date('M d, Y H:i', strtotime($subject['updated_at'])); ?></td>
                                <td>
                                    <button type="button" class="btn btn-sm btn-warning edit-subject-btn" 
                                            data-id="<?php echo $subject['id']; ?>"
                                            data-name="<?php echo $subject['name']; ?>"
                                            data-department="<?php echo $subject['department_id']; ?>">
                                        <i class="fas fa-edit"></i>
                                    </button>
                                    
                                    <a href="<?php echo SITE_URL; ?>/admin/manage-subjects.php?action=delete&id=<?php echo $subject['id']; ?>" 
                                       class="btn btn-sm btn-danger"
                                       onclick="return confirm('Are you sure you want to delete this subject? This action cannot be undone.');">
                                        <i class="fas fa-trash"></i>
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Edit Subject Modal -->
<div id="editSubjectModal" class="modal" style="display: none; position: fixed; z-index: 100; left: 0; top: 0; width: 100%; height: 100%; overflow: auto; background-color: rgba(0,0,0,0.4);">
    <div class="modal-content" style="background-color: #fefefe; margin: 15% auto; padding: 20px; border: 1px solid #888; width: 50%; border-radius: 5px; box-shadow: 0 4px 8px rgba(0,0,0,0.1);">
        <span class="close" style="color: #aaa; float: right; font-size: 28px; font-weight: bold; cursor: pointer;">&times;</span>
        
        <h3>Edit Subject</h3>
        <form id="editSubjectForm" action="" method="post">
            <input type="hidden" name="csrf_token" value="<?php echo generateCSRFToken(); ?>">
            <input type="hidden" name="action" value="edit">
            <input type="hidden" name="id" id="edit-id">
            
            <div class="form-group">
                <label for="edit-name">Subject Name</label>
                <input type="text" id="edit-name" name="name" class="form-control" required>
            </div>
            
            <div class="form-group">
                <label for="edit-department">Department</label>
                <select id="edit-department" name="department" class="form-control" required>
                    <option value="">Select Department</option>
                    <?php foreach (DEPARTMENTS as $code => $name): ?>
                        <option value="<?php echo $code; ?>"><?php echo $name; ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            
            <div class="form-group" style="margin-top: 1rem;">
                <button type="submit" class="btn btn-primary">Update Subject</button>
                <button type="button" class="btn btn-secondary close-modal">Cancel</button>
            </div>
        </form>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    // Get the modal
    var modal = document.getElementById('editSubjectModal');
    
    // Get all edit buttons
    var editButtons = document.querySelectorAll('.edit-subject-btn');
    
    // Get all close elements
    var closeElements = document.querySelectorAll('.close, .close-modal');
    
    // When the user clicks on an edit button, open the modal and populate form
    editButtons.forEach(function(button) {
        button.addEventListener('click', function() {
            var id = this.getAttribute('data-id');
            var name = this.getAttribute('data-name');
            var department = this.getAttribute('data-department');
            
            document.getElementById('edit-id').value = id;
            document.getElementById('edit-name').value = name;
            document.getElementById('edit-department').value = department;
            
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