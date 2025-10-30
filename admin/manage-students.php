<?php
$pageTitle = 'Manage Students';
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

// Handle actions (delete, activate, deactivate)
if (isset($_GET['action']) && isset($_GET['id'])) {
    $action = $_GET['action'];
    $id = (int)$_GET['id'];
    
    if ($action === 'delete') {
        // Delete student
        $db->beginTransaction();
        try {
            // Get user_id first
            $stmt = $db->prepare("SELECT user_id FROM students WHERE id = ?");
            $stmt->bind_param("i", $id);
            $stmt->execute();
            $result = $stmt->get_result();
            
            if ($result->num_rows > 0) {
                $student = $result->fetch_assoc();
                $userId = $student['user_id'];
                
                // Delete student
                $stmt = $db->prepare("DELETE FROM students WHERE id = ?");
                $stmt->bind_param("i", $id);
                $stmt->execute();
                
                // Delete user
                $stmt = $db->prepare("DELETE FROM users WHERE user_id = ?");
                $stmt->bind_param("s", $userId);
                $stmt->execute();
                
                setFlashMessage('success', 'Student deleted successfully.');
                logActivity($_SESSION['user_id'], 'delete_student', "Deleted student #$id");
            } else {
                setFlashMessage('danger', 'Student not found.');
            }
            
            $db->commit();
        } catch (Exception $e) {
            $db->rollback();
            setFlashMessage('danger', 'Failed to delete student: ' . $e->getMessage());
        }
    } elseif ($action === 'activate' || $action === 'deactivate') {
        // Activate/Deactivate student
        $status = $action === 'activate' ? 'active' : 'inactive';
        
        try {
            // Get user_id first
            $stmt = $db->prepare("SELECT user_id FROM students WHERE id = ?");
            $stmt->bind_param("i", $id);
            $stmt->execute();
            $result = $stmt->get_result();
            
            if ($result->num_rows > 0) {
                $student = $result->fetch_assoc();
                $userId = $student['user_id'];
                
                // Update user status
                $stmt = $db->prepare("UPDATE users SET status = ? WHERE user_id = ?");
                $stmt->bind_param("ss", $status, $userId);
                $stmt->execute();
                
                setFlashMessage('success', 'Student ' . ($status === 'active' ? 'activated' : 'deactivated') . ' successfully.');
                logActivity($_SESSION['user_id'], 'update_student_status', "Set student #$id status to $status");
            } else {
                setFlashMessage('danger', 'Student not found.');
            }
        } catch (Exception $e) {
            setFlashMessage('danger', 'Failed to update student status: ' . $e->getMessage());
        }
    }
    
    redirect(SITE_URL . '/admin/manage-students.php');
}

// Search functionality
$search = '';
$searchDepartment = '';
if (isset($_GET['search'])) {
    // Remove any % characters from the search query as we'll add them programmatically
    $search = sanitize(str_replace('%', '', $_GET['search']));
}
if (isset($_GET['department'])) {
    $searchDepartment = sanitize($_GET['department']);
}

// Pagination
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$limit = 10;
$offset = ($page - 1) * $limit;

// Base query
$query = "
    SELECT s.*, u.status, c.department_id, c.semester
    FROM students s
    JOIN users u ON s.user_id = u.user_id
    LEFT JOIN student_classes sc ON s.id = sc.student_id
    LEFT JOIN classes c ON sc.class_id = c.id
    WHERE 1=1
";

// Add search conditions
if (!empty($search)) {
    // Create search pattern
    $search = '%' . $search . '%';
    // Use LOWER() function to make search case-insensitive
    $query .= " AND (LOWER(s.name) LIKE LOWER(?) OR LOWER(s.user_id) LIKE LOWER(?) OR LOWER(s.roll_number) LIKE LOWER(?) OR LOWER(s.email) LIKE LOWER(?))";
}

if (!empty($searchDepartment)) {
    $query .= " AND s.department = ?";
}

// Count total for pagination
$countQuery = str_replace("SELECT s.*, u.status", "SELECT COUNT(*) as count", $query);
$stmt = $db->prepare($countQuery);

if (!empty($search) && !empty($searchDepartment)) {
    $stmt->bind_param("sssss", $search, $search, $search, $search, $searchDepartment);
} elseif (!empty($search)) {
    $stmt->bind_param("ssss", $search, $search, $search, $search);
} elseif (!empty($searchDepartment)) {
    $stmt->bind_param("s", $searchDepartment);
}

$stmt->execute();
$result = $stmt->get_result();
$row = $result->fetch_assoc();
$totalRecords = $row['count'];
$totalPages = ceil($totalRecords / $limit);

// Final query with pagination
$query .= " ORDER BY s.id DESC LIMIT ?, ?";
$stmt = $db->prepare($query);

if (!empty($search) && !empty($searchDepartment)) {
    $stmt->bind_param("sssssii", $search, $search, $search, $search, $searchDepartment, $offset, $limit);
} elseif (!empty($search)) {
    $stmt->bind_param("ssssii", $search, $search, $search, $search, $offset, $limit);
} elseif (!empty($searchDepartment)) {
    $stmt->bind_param("sii", $searchDepartment, $offset, $limit);
} else {
    $stmt->bind_param("ii", $offset, $limit);
}

$stmt->execute();
$result = $stmt->get_result();
$students = [];

while ($row = $result->fetch_assoc()) {
    $students[] = $row;
}

// Include header
$relativePath = '../';
include_once '../includes/header.php';
?>

<div class="dashboard">
    <div class="flex" style="justify-content: space-between; align-items: center;">
        <h1>Manage Students</h1>
        <a href="<?php echo SITE_URL; ?>/admin/add-student.php" class="btn btn-primary">
            <i class="fas fa-plus"></i> Add New Student
        </a>
    </div>
    
    <!-- Search Form -->
    <div class="dashboard-card">
        <form action="" method="get" class="flex" style="gap: 1rem; flex-wrap: wrap;">
            <div style="flex: 1;">
                <input type="text" name="search" class="form-control" placeholder="Search by name, ID, student ID, roll number or email" value="<?php echo $search; ?>">
                <small class="text-muted">Enter ID without % symbols. Search is case-insensitive.</small>
            </div>
            
            <div>
                <select name="department" class="form-control">
                    <option value="">All Departments</option>
                    <?php foreach (DEPARTMENTS as $code => $name): ?>
                        <option value="<?php echo $code; ?>" <?php echo $searchDepartment === $code ? 'selected' : ''; ?>>
                            <?php echo $name; ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            
            <div>
                <button type="submit" class="btn btn-primary">Search</button>
                <a href="<?php echo SITE_URL; ?>/admin/manage-students.php" class="btn btn-secondary">Reset</a>
            </div>
        </form>
    </div>
    
    <!-- Students List -->
    <div class="dashboard-card">
        <div class="table-container">
            <table>
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Name</th>
                        <th>Department</th>
                        <th>Student ID</th>
                        <th>Roll Number</th>
                        <th>Email</th>
                        <th>Phone</th>
                        <th>Status</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($students)): ?>
                        <tr>
                            <td colspan="9" class="text-center">No students found.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($students as $student): ?>
                            <tr>
                                <td><?php echo $student['user_id']; ?></td>
                                <td><?php echo $student['name']; ?></td>
                                <td><?php                                     if (!empty($student['department_id'])) {                                        echo getDepartmentName($student['department_id']);                                    } else {                                        echo 'N/A';                                    }                                ?></td>
                                <td><?php echo $student['user_id']; ?></td>
                                <td><?php echo $student['roll_number']; ?></td>
                                <td><?php echo $student['email']; ?></td>
                                <td><?php echo $student['phone']; ?></td>
                                <td>
                                    <span class="badge badge-<?php echo $student['status'] === 'active' ? 'success' : 'danger'; ?>">
                                        <?php echo ucfirst($student['status']); ?>
                                    </span>
                                </td>
                                <td>
                                    <div class="btn-group" role="group" aria-label="Student Actions">
                                        <a href="<?php echo SITE_URL; ?>/admin/view-student.php?id=<?php echo $student['id']; ?>" class="btn btn-sm btn-info" title="View Student">
                                            <i class="fas fa-eye"></i>
                                        </a>
                                        
                                        <a href="<?php echo SITE_URL; ?>/admin/edit-student.php?id=<?php echo $student['id']; ?>" class="btn btn-sm btn-warning" title="Edit Student">
                                            <i class="fas fa-edit"></i>
                                        </a>
                                        
                                        <?php if ($student['status'] === 'active'): ?>
                                            <a href="<?php echo SITE_URL; ?>/admin/manage-students.php?action=deactivate&id=<?php echo $student['id']; ?>" 
                                               class="btn btn-sm btn-secondary" 
                                               title="Deactivate Student"
                                               onclick="return confirm('Are you sure you want to deactivate this student?');">
                                                <i class="fas fa-user-slash"></i>
                                            </a>
                                        <?php else: ?>
                                            <a href="<?php echo SITE_URL; ?>/admin/manage-students.php?action=activate&id=<?php echo $student['id']; ?>" 
                                               class="btn btn-sm btn-success" 
                                               title="Activate Student"
                                               onclick="return confirm('Are you sure you want to activate this student?');">
                                                <i class="fas fa-user-check"></i>
                                            </a>
                                        <?php endif; ?>
                                        
                                        <a href="<?php echo SITE_URL; ?>/admin/manage-students.php?action=delete&id=<?php echo $student['id']; ?>" 
                                           class="btn btn-sm btn-danger" 
                                           title="Delete Student"
                                           onclick="return confirm('Are you sure you want to delete this student? This action cannot be undone.');">
                                            <i class="fas fa-trash"></i>
                                        </a>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
        
        <!-- Pagination -->
        <?php if ($totalPages > 1): ?>
            <div class="pagination" style="margin-top: 1rem; display: flex; justify-content: center;">
                <?php if ($page > 1): ?>
                    <a href="<?php echo SITE_URL; ?>/admin/manage-students.php?page=<?php echo $page - 1; ?>&search=<?php echo urlencode($search); ?>&department=<?php echo urlencode($searchDepartment); ?>" class="btn btn-sm btn-secondary">Previous</a>
                <?php endif; ?>
                
                <?php for ($i = 1; $i <= $totalPages; $i++): ?>
                    <a href="<?php echo SITE_URL; ?>/admin/manage-students.php?page=<?php echo $i; ?>&search=<?php echo urlencode($search); ?>&department=<?php echo urlencode($searchDepartment); ?>" 
                       class="btn btn-sm <?php echo $i === $page ? 'btn-primary' : 'btn-secondary'; ?>" 
                       style="margin: 0 0.25rem;">
                        <?php echo $i; ?>
                    </a>
                <?php endfor; ?>
                
                <?php if ($page < $totalPages): ?>
                    <a href="<?php echo SITE_URL; ?>/admin/manage-students.php?page=<?php echo $page + 1; ?>&search=<?php echo urlencode($search); ?>&department=<?php echo urlencode($searchDepartment); ?>" class="btn btn-sm btn-secondary">Next</a>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php include_once '../includes/footer.php'; ?> 