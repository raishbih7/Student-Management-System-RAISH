<?php
$pageTitle = 'View Student';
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

// Check if student ID is provided
if (!isset($_GET['id']) || empty($_GET['id'])) {
    setFlashMessage('danger', 'Student ID is required.');
    redirect(SITE_URL . '/admin/manage-students.php');
}

$studentId = (int)$_GET['id'];

try {
    // Get student basic details first
    $stmt = $db->prepare("
        SELECT s.*, u.status, u.email, u.created_at as registration_date,
               c.semester, d.name as department_name, d.code as department_code,
               sc.academic_year
        FROM students s
        JOIN users u ON s.user_id = u.user_id
        LEFT JOIN student_classes sc ON s.id = sc.student_id
        LEFT JOIN classes c ON sc.class_id = c.id
        LEFT JOIN departments d ON c.department_id = d.id
        WHERE s.id = ?
        ORDER BY sc.created_at DESC
        LIMIT 1
    ");
    
    if (!$stmt) {
        throw new Exception("Failed to prepare student query");
    }
    
    $stmt->bind_param("i", $studentId);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows === 0) {
        setFlashMessage('danger', 'Student not found.');
        redirect(SITE_URL . '/admin/manage-students.php');
    }

    $student = $result->fetch_assoc();

    // Get student's current class and subjects
    $stmt = $db->prepare("
        SELECT c.name as class_name, c.semester, d.name as department_name,
               GROUP_CONCAT(s.name SEPARATOR ', ') as subjects
        FROM student_classes sc
        JOIN classes c ON sc.class_id = c.id
        JOIN departments d ON c.department_id = d.id
        LEFT JOIN student_subjects ss ON sc.student_id = ss.student_id
        LEFT JOIN subjects s ON ss.subject_id = s.id
        WHERE sc.student_id = ?
        GROUP BY c.id
        ORDER BY sc.created_at DESC
        LIMIT 1
    ");
    $stmt->bind_param("i", $studentId);
    $stmt->execute();
    $classResult = $stmt->get_result();
    $currentClass = $classResult->fetch_assoc();

    // Get attendance summary
    $stmt = $db->prepare("
        SELECT COUNT(*) as total_days,
               SUM(CASE WHEN status = 'present' THEN 1 ELSE 0 END) as present_days
        FROM attendance
        WHERE user_id = ?
        AND date >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)
    ");
    $stmt->bind_param("s", $student['user_id']);
    $stmt->execute();
    $attendanceResult = $stmt->get_result();
    $attendance = $attendanceResult->fetch_assoc();

    // Calculate attendance percentage
    $attendancePercentage = 0;
    if ($attendance['total_days'] > 0) {
        $attendancePercentage = ($attendance['present_days'] / $attendance['total_days']) * 100;
    }

    // Include header
    $relativePath = '../';
    include_once '../includes/header.php';
?>

<style>
.dashboard-card {
    background: #fff;
    border-radius: 8px;
    box-shadow: 0 2px 4px rgba(0,0,0,0.1);
    padding: 20px;
    margin-bottom: 20px;
}

.profile-photo {
    width: 200px;
    height: 200px;
    object-fit: cover;
    border: 3px solid #ddd;
    border-radius: 50%;
    box-shadow: 0 0 10px rgba(0,0,0,0.1);
}

.default-profile-photo {
    width: 200px;
    height: 200px;
    margin: 0 auto;
    background: #f8f9fa;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    border: 3px solid #ddd;
}

.student-info p {
    margin-bottom: 10px;
    padding: 8px;
    border-bottom: 1px solid #eee;
}

.student-info strong {
    min-width: 150px;
    display: inline-block;
}

.stat-card {
    padding: 15px;
    border-radius: 8px;
    background: #f8f9fa;
    margin-bottom: 15px;
}

.stat-value {
    font-size: 24px;
    font-weight: bold;
    margin: 10px 0;
}

.stat-label {
    color: #6c757d;
    font-size: 14px;
}

.card-header h4 {
    margin: 0;
    font-size: 1.1rem;
}

.btn-block {
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}
</style>

<div class="dashboard">
    <div class="flex" style="justify-content: space-between; align-items: center;">
        <h1>Student Details</h1>
        <div>
            <a href="<?php echo SITE_URL; ?>/admin/edit-student.php?id=<?php echo $student['id']; ?>" class="btn btn-primary">
                <i class="fas fa-edit"></i> Edit Student
            </a>
            <a href="<?php echo SITE_URL; ?>/admin/manage-students.php" class="btn btn-secondary">
                <i class="fas fa-arrow-left"></i> Back to Students List
            </a>
        </div>
    </div>

    <!-- Student Profile Header -->
    <div class="dashboard-card mt-3">
        <div class="row">
            <div class="col-md-3 text-center">
                <?php 
                $photoPath = '';
                if (isset($student['profile_photo']) && !empty($student['profile_photo'])) {
                    $photoPath = '../assets/images/profile_photos/' . $student['profile_photo'];
                    if (!file_exists($photoPath)) {
                        $photoPath = '';
                    }
                }
                
                if (!empty($photoPath)): ?>
                    <img src="<?php echo SITE_URL . '/assets/images/profile_photos/' . $student['profile_photo']; ?>" 
                         alt="Profile Photo" 
                         class="profile-photo">
                <?php else: ?>
                    <div class="default-profile-photo">
                        <i class="fas fa-user" style="font-size: 80px; color: #adb5bd;"></i>
                    </div>
                <?php endif; ?>
                
                <h3 class="mt-3"><?php echo htmlspecialchars($student['name']); ?></h3>
                <p class="text-muted">Roll No: <?php echo htmlspecialchars($student['roll_number']); ?></p>
                
                <span class="badge badge-<?php echo $student['status'] === 'active' ? 'success' : 'danger'; ?>">
                    <?php echo ucfirst($student['status']); ?>
                </span>
            </div>
            
            <div class="col-md-9">
                <div class="row">
                    <!-- Basic Information -->
                    <div class="col-md-6">
                        <div class="card mb-4">
                            <div class="card-header bg-primary text-white">
                                <h4><i class="fas fa-user"></i> Basic Information</h4>
                            </div>
                            <div class="card-body">
                                <div class="student-info">
                                    <p><strong>Student ID:</strong> <?php echo htmlspecialchars($student['user_id']); ?></p>
                                    <p><strong>Roll Number:</strong> <?php echo htmlspecialchars($student['roll_number']); ?></p>
                                    <p><strong>Email:</strong> <?php echo htmlspecialchars($student['email']); ?></p>
                                    <p><strong>Phone:</strong> <?php echo htmlspecialchars($student['phone']); ?></p>
                                    <p><strong>Gender:</strong> <?php echo ucfirst($student['gender']); ?></p>
                                    <p><strong>Date of Birth:</strong> <?php echo date('M d, Y', strtotime($student['date_of_birth'])); ?></p>
                                    <p><strong>Father's Name:</strong> <?php echo isset($student['parent_name']) && !empty($student['parent_name']) ? htmlspecialchars($student['parent_name']) : 'Not specified'; ?></p>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Academic Information -->
                    <div class="col-md-6">
                        <div class="card mb-4">
                            <div class="card-header bg-success text-white">
                                <h4><i class="fas fa-graduation-cap"></i> Academic Information</h4>
                            </div>
                            <div class="card-body">
                                <div class="student-info">
                                    <p><strong>Department:</strong> <?php echo isset($student['department_name']) ? htmlspecialchars($student['department_name']) : 'Not assigned'; ?></p>
                                    <p><strong>Current Semester:</strong> <?php echo isset($student['semester']) ? 'Semester ' . $student['semester'] : 'Not assigned'; ?></p>
                                    <p><strong>Academic Year:</strong> <?php echo isset($student['academic_year']) ? htmlspecialchars($student['academic_year']) : 'Not assigned'; ?></p>
                                    <p><strong>Class:</strong> <?php echo isset($currentClass['class_name']) ? htmlspecialchars($currentClass['class_name']) : 'Not assigned'; ?></p>
                                    <p><strong>Subjects:</strong> <?php echo isset($currentClass['subjects']) ? htmlspecialchars($currentClass['subjects']) : 'No subjects assigned'; ?></p>
                                    <p><strong>Registration Date:</strong> <?php echo date('M d, Y', strtotime($student['registration_date'])); ?></p>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Contact Information -->
                    <div class="col-md-6">
                        <div class="card mb-4">
                            <div class="card-header bg-info text-white">
                                <h4><i class="fas fa-address-card"></i> Contact Information</h4>
                            </div>
                            <div class="card-body">
                                <div class="student-info">
                                    <p><strong>Permanent Address:</strong> <?php echo isset($student['permanent_address']) && !empty($student['permanent_address']) ? htmlspecialchars($student['permanent_address']) : 'Not specified'; ?></p>
                                    <p><strong>Current Address:</strong> <?php echo isset($student['current_address']) && !empty($student['current_address']) ? htmlspecialchars($student['current_address']) : 'Not specified'; ?></p>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Quick Stats -->
                    <div class="col-md-6">
                        <div class="card mb-4">
                            <div class="card-header bg-warning text-white">
                                <h4><i class="fas fa-chart-bar"></i> Quick Stats</h4>
                            </div>
                            <div class="card-body">
                                <div class="row">
                                    <div class="col-6">
                                        <div class="stat-card text-center">
                                            <i class="fas fa-calendar-check" style="font-size: 2rem; color: #28a745;"></i>
                                            <div class="stat-value"><?php echo number_format($attendancePercentage, 1); ?>%</div>
                                            <div class="stat-label">Attendance (Last 30 Days)</div>
                                        </div>
                                    </div>
                                    <div class="col-6">
                                        <div class="stat-card text-center">
                                            <i class="fas fa-book" style="font-size: 2rem; color: #007bff;"></i>
                                            <div class="stat-value"><?php echo isset($currentClass['subjects']) ? substr_count($currentClass['subjects'], ',') + 1 : 0; ?></div>
                                            <div class="stat-label">Enrolled Subjects</div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- Quick Actions -->
                <div class="card">
                    <div class="card-header bg-secondary text-white">
                        <h4><i class="fas fa-tasks"></i> Quick Actions</h4>
                    </div>
                    <div class="card-body">
                        <div class="row">
                            <div class="col-md-3 mb-2">
                                <a href="<?php echo SITE_URL; ?>/admin/assign-class.php?student_id=<?php echo $studentId; ?>" class="btn btn-primary btn-block">
                                    <i class="fas fa-chalkboard"></i> Assign Class
                                </a>
                            </div>
                            <div class="col-md-3 mb-2">
                                <a href="<?php echo SITE_URL; ?>/admin/assign-subjects-to-student.php?student_id=<?php echo $studentId; ?>" class="btn btn-success btn-block">
                                    <i class="fas fa-book"></i> Assign Subjects
                                </a>
                            </div>
                            <div class="col-md-3 mb-2">
                                <a href="<?php echo SITE_URL; ?>/admin/add-marks.php?student_id=<?php echo $studentId; ?>" class="btn btn-info btn-block">
                                    <i class="fas fa-star"></i> Add Marks
                                </a>
                            </div>
                            <div class="col-md-3 mb-2">
                                <a href="<?php echo SITE_URL; ?>/admin/manage-attendance.php?student_id=<?php echo $studentId; ?>" class="btn btn-warning btn-block">
                                    <i class="fas fa-calendar-check"></i> Mark Attendance
                                </a>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<?php
} catch (Exception $e) {
    error_log("Error in view-student.php: " . $e->getMessage());
    setFlashMessage('danger', 'An error occurred while fetching student data. Please try again later.');
    redirect(SITE_URL . '/admin/manage-students.php');
}

include_once '../includes/footer.php';
?> 