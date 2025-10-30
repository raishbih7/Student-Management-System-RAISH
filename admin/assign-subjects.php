<?php
$pageTitle = 'Assign Subjects to Teachers';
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

// Get current academic year
$currentYear = date('Y');
$academicYear = isset($_GET['academic_year']) ? sanitize($_GET['academic_year']) : ($currentYear . '-' . ($currentYear + 1));

// Get all teachers with their departments and assigned subjects for selected academic year
$query = "
    SELECT 
        t.id as teacher_id,
        t.name as teacher_name,
        t.user_id as teacher_code,
        d.name as department_name,
        GROUP_CONCAT(DISTINCT CONCAT(s.name, ' (', c.name, ')')) as assigned_subjects,
        GROUP_CONCAT(DISTINCT CONCAT(s.id, ':', c.id)) as assigned_subject_class_ids
    FROM teachers t
    JOIN departments d ON t.department_id = d.id
    LEFT JOIN teacher_subjects ts ON t.id = ts.teacher_id AND ts.academic_year = ?
    LEFT JOIN subjects s ON ts.subject_id = s.id
    LEFT JOIN classes c ON ts.class_id = c.id
    GROUP BY t.id
    ORDER BY t.name
";
$stmt = $db->prepare($query);
$stmt->bind_param("s", $academicYear);
$stmt->execute();
$result = $stmt->get_result();
$teachers = $result->fetch_all(MYSQLI_ASSOC);

// Get all available subjects and classes
$subjects = $db->query("
    SELECT s.id, s.name, s.department_id, d.name as department_name 
    FROM subjects s 
    JOIN departments d ON s.department_id = d.id 
    ORDER BY s.name
")->fetch_all(MYSQLI_ASSOC);

$classes = $db->query("
    SELECT id, name, semester, section, academic_year 
    FROM classes 
    WHERE is_active = 1 
    ORDER BY name, semester, section
")->fetch_all(MYSQLI_ASSOC);

// Handle subject assignment/deletion
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['action']) && isset($_POST['teacher_id']) && isset($_POST['subject_id']) && isset($_POST['class_id'])) {
        $teacherId = (int)$_POST['teacher_id'];
        $subjectId = (int)$_POST['subject_id'];
        $classId = (int)$_POST['class_id'];
        $formAcademicYear = isset($_POST['academic_year']) ? sanitize($_POST['academic_year']) : $academicYear;
        
        if ($_POST['action'] === 'assign') {
            // Check if assignment already exists
            $stmt = $db->prepare("SELECT id FROM teacher_subjects WHERE teacher_id = ? AND subject_id = ? AND class_id = ? AND academic_year = ?");
            $stmt->bind_param("iiis", $teacherId, $subjectId, $classId, $formAcademicYear);
            $stmt->execute();
            $result = $stmt->get_result();
            
            if ($result->num_rows === 0) {
                // Assign subject to teacher
                $stmt = $db->prepare("INSERT INTO teacher_subjects (teacher_id, subject_id, class_id, academic_year) VALUES (?, ?, ?, ?)");
                $stmt->bind_param("iiis", $teacherId, $subjectId, $classId, $formAcademicYear);
                
                if ($stmt->execute()) {
                    setFlashMessage('success', 'Subject assigned successfully.');
                    logActivity("Assigned subject ID: $subjectId to teacher ID: $teacherId for class ID: $classId", $_SESSION['user_id']);
                } else {
                    setFlashMessage('danger', 'Failed to assign subject.');
                }
            } else {
                setFlashMessage('warning', 'Subject is already assigned to this teacher for the selected class.');
            }
        } elseif ($_POST['action'] === 'remove') {
            // Remove subject assignment
            $stmt = $db->prepare("DELETE FROM teacher_subjects WHERE teacher_id = ? AND subject_id = ? AND class_id = ? AND academic_year = ?");
            $stmt->bind_param("iiis", $teacherId, $subjectId, $classId, $formAcademicYear);
            
            if ($stmt->execute()) {
                setFlashMessage('success', 'Subject removed successfully.');
                logActivity("Removed subject ID: $subjectId from teacher ID: $teacherId for class ID: $classId", $_SESSION['user_id']);
            } else {
                setFlashMessage('danger', 'Failed to remove subject.');
            }
        }
        
        // Redirect back to the same academic year
        redirect(SITE_URL . '/admin/assign-subjects.php?academic_year=' . $formAcademicYear);
    }
}

// Include header
$relativePath = '../';
include_once '../includes/header.php';
?>

<div class="dashboard">
    <div class="flex" style="justify-content: space-between; align-items: center;">
        <h1>Assign Subjects to Teachers</h1>
        <div>
            <a href="<?php echo SITE_URL; ?>/admin/manage-subjects.php" class="btn btn-primary mr-2">
                <i class="fas fa-book"></i> Manage Subjects
            </a>
            <a href="<?php echo SITE_URL; ?>/admin/dashboard.php" class="btn btn-secondary">
                <i class="fas fa-arrow-left"></i> Back to Dashboard
            </a>
        </div>
    </div>

    <!-- Academic Year Selection -->
    <div class="dashboard-card mt-3">
        <form action="" method="get" class="flex" style="gap: 1rem; align-items: flex-end;">
            <div>
                <label for="academic_year">Academic Year:</label>
                <select id="academic_year" name="academic_year" class="form-control" onchange="this.form.submit()">
                    <?php 
                    // Generate academic years (current year - 2 to current year + 1)
                    for ($year = $currentYear - 2; $year <= $currentYear + 1; $year++) {
                        $yearRange = $year . '-' . ($year + 1);
                        $selected = ($academicYear === $yearRange) ? 'selected' : '';
                        echo "<option value='$yearRange' $selected>$yearRange</option>";
                    }
                    ?>
                </select>
            </div>
            <div>
                <button type="submit" class="btn btn-primary">Load Assignments</button>
            </div>
        </form>
        <p class="text-muted mt-2">Currently viewing assignments for Academic Year: <strong><?php echo $academicYear; ?></strong></p>
    </div>

    <?php if (empty($teachers)): ?>
        <div class="alert alert-info mt-4">
            No teachers found. Please add teachers first.
        </div>
    <?php else: ?>
        <div class="card mt-4">
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-hover">
                        <thead>
                            <tr>
                                <th>Teacher Name</th>
                                <th>Department</th>
                                <th>Assigned Subjects</th>
                                <th>Available Subjects</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($teachers as $teacher): ?>
                                <tr>
                                    <td>
                                        <?php echo $teacher['teacher_name']; ?>
                                        <br>
                                        <small class="text-muted">ID: <?php echo $teacher['teacher_code']; ?></small>
                                    </td>
                                    <td><?php echo $teacher['department_name']; ?></td>
                                    <td>
                                        <?php if (empty($teacher['assigned_subjects'])): ?>
                                            <span class="text-muted">No subjects assigned</span>
                                        <?php else: ?>
                                            <?php 
                                            $assignedSubjects = explode(',', $teacher['assigned_subjects']);
                                            $assignedSubjectClassIds = explode(',', $teacher['assigned_subject_class_ids']);
                                            foreach ($assignedSubjects as $index => $subject): 
                                                list($subjectId, $classId) = explode(':', $assignedSubjectClassIds[$index]);
                                            ?>
                                                <div class="d-flex align-items-center mb-1">
                                                    <span class="badge badge-primary mr-2"><?php echo $subject; ?></span>
                                                    <form action="" method="post" class="d-inline" 
                                                          onsubmit="return confirm('Are you sure you want to remove this subject?');">
                                                        <input type="hidden" name="action" value="remove">
                                                        <input type="hidden" name="teacher_id" value="<?php echo $teacher['teacher_id']; ?>">
                                                        <input type="hidden" name="subject_id" value="<?php echo $subjectId; ?>">
                                                        <input type="hidden" name="class_id" value="<?php echo $classId; ?>">
                                                        <input type="hidden" name="academic_year" value="<?php echo $academicYear; ?>">
                                                        <button type="submit" class="btn btn-sm btn-danger" title="Remove Subject">
                                                            <i class="fas fa-times"></i>
                                                        </button>
                                                    </form>
                                                </div>
                                            <?php endforeach; ?>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if (empty($subjects)): ?>
                                            <span class="text-muted">No subjects available</span>
                                        <?php else: ?>
                                            <form action="" method="post" class="d-flex align-items-center">
                                                <input type="hidden" name="action" value="assign">
                                                <input type="hidden" name="teacher_id" value="<?php echo $teacher['teacher_id']; ?>">
                                                <input type="hidden" name="academic_year" value="<?php echo $academicYear; ?>">
                                                <select name="subject_id" class="form-control form-control-sm mr-2" required>
                                                    <option value="">Select Subject</option>
                                                    <?php foreach ($subjects as $subject): 
                                                        if (!in_array($subject['id'], array_map(function($id) { return explode(':', $id)[0]; }, explode(',', $teacher['assigned_subject_class_ids'] ?? '')))): ?>
                                                            <option value="<?php echo $subject['id']; ?>">
                                                                <?php echo $subject['name']; ?> (<?php echo $subject['department_name']; ?>)
                                                            </option>
                                                        <?php endif; ?>
                                                    <?php endforeach; ?>
                                                </select>
                                                <select name="class_id" class="form-control form-control-sm mr-2" required>
                                                    <option value="">Select Class</option>
                                                    <?php foreach ($classes as $class): ?>
                                                        <option value="<?php echo $class['id']; ?>">
                                                            <?php echo $class['name']; ?> (Semester <?php echo $class['semester']; ?>, Section <?php echo $class['section']; ?>)
                                                        </option>
                                                    <?php endforeach; ?>
                                                </select>
                                                <button type="submit" class="btn btn-sm btn-success" title="Assign Subject">
                                                    <i class="fas fa-plus"></i>
                                                </button>
                                            </form>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <button type="button" 
                                                class="btn btn-sm btn-info view-subject-btn" 
                                                data-teacher-id="<?php echo $teacher['teacher_id']; ?>"
                                                data-teacher-name="<?php echo htmlspecialchars($teacher['teacher_name']); ?>"
                                                data-subjects="<?php echo htmlspecialchars($teacher['assigned_subjects'] ?? ''); ?>">
                                            <i class="fas fa-eye"></i>
                                        </button>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <!-- View Subjects Modal -->
    <div class="modal fade" id="viewSubjectsModal" tabindex="-1" role="dialog" aria-labelledby="viewSubjectsModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header bg-info text-white">
                    <h5 class="modal-title" id="viewSubjectsModalLabel">
                        <i class="fas fa-book mr-2"></i>Teacher Subject Details
                    </h5>
                    <button type="button" class="close text-white" data-dismiss="modal" aria-label="Close">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
                <div class="modal-body">
                    <div class="teacher-info mb-4">
                        <h6 class="text-muted mb-2">Teacher Details</h6>
                        <div class="teacher-details p-3 bg-light rounded">
                            <p class="teacher-name font-weight-bold mb-0 h5"></p>
                            <p class="teacher-id text-muted mb-0 mt-1"></p>
                        </div>
                    </div>
                    <div class="subjects-info">
                        <h6 class="text-muted mb-3">Assigned Subjects</h6>
                        <div class="subjects-list p-3 bg-light rounded"></div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-dismiss="modal">
                        <i class="fas fa-times mr-1"></i>Close
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Add this before the closing body tag -->
    <script>
    $(document).ready(function() {
        // Initialize Bootstrap modal
        var viewSubjectsModal = $('#viewSubjectsModal');
        
        // View Subjects Modal with improved click handling
        $(document).on('click', '.view-subject-btn', function(e) {
            e.preventDefault();
            e.stopPropagation();
            
            const teacherName = $(this).data('teacher-name');
            const teacherId = $(this).data('teacher-id');
            const subjects = $(this).data('subjects');
            
            // Update modal content
            viewSubjectsModal.find('.teacher-name').text(teacherName);
            viewSubjectsModal.find('.teacher-id').text('ID: ' + teacherId);
            
            let subjectsHtml = '';
            if (subjects && subjects.trim() !== '') {
                const subjectsList = subjects.split(',');
                subjectsList.forEach(subject => {
                    subjectsHtml += `
                        <div class="subject-item mb-2">
                            <div class="badge badge-primary p-2">
                                <i class="fas fa-book mr-1"></i>${subject}
                            </div>
                        </div>`;
                });
            } else {
                subjectsHtml = `
                    <div class="alert alert-info mb-0">
                        <i class="fas fa-info-circle mr-1"></i>No subjects assigned yet
                    </div>`;
            }
            
            viewSubjectsModal.find('.subjects-list').html(subjectsHtml);
            
            // Show modal with animation
            viewSubjectsModal.modal({
                backdrop: 'static',
                keyboard: false
            });
        });

        // Handle modal hidden event
        viewSubjectsModal.on('hidden.bs.modal', function() {
            // Clear modal content when it's hidden
            $(this).find('.teacher-name').text('');
            $(this).find('.teacher-id').text('');
            $(this).find('.subjects-list').empty();
        });

        // Form validation for subject assignment
        $('form').on('submit', function(e) {
            const subjectSelect = $(this).find('select[name="subject_id"]');
            const classSelect = $(this).find('select[name="class_id"]');
            
            if (!subjectSelect.val()) {
                e.preventDefault();
                alert('Please select a subject');
                return false;
            }
            
            if (!classSelect.val()) {
                e.preventDefault();
                alert('Please select a class');
                return false;
            }
            
            return true;
        });

        // Enable tooltips
        $('[title]').tooltip();

        // Confirm before removing subject
        $('form[action=""]').on('submit', function(e) {
            if ($(this).find('input[name="action"]').val() === 'remove') {
                if (!confirm('Are you sure you want to remove this subject assignment?')) {
                    e.preventDefault();
                    return false;
                }
            }
        });

        // Refresh page after successful assignment/removal
        <?php if (isset($_SESSION['flash_message'])): ?>
            setTimeout(function() {
                window.location.reload();
            }, 2000);
        <?php endif; ?>
    });
    </script>

    <!-- Add required CSS -->
    <style>
    .badge {
        font-size: 0.9em;
        padding: 0.5em 0.8em;
    }
    .form-control-sm {
        min-width: 150px;
    }
    .btn-sm {
        padding: 0.25rem 0.5rem;
    }
    .table td {
        vertical-align: middle;
    }
    .modal-body {
        max-height: 70vh;
        overflow-y: auto;
    }
    .subjects-list {
        display: flex;
        flex-direction: column;
        gap: 0.5rem;
    }
    .subject-item {
        display: flex;
        align-items: center;
    }
    .subject-item .badge {
        font-size: 1em;
        padding: 0.6em 1em;
    }
    .teacher-details {
        border-left: 4px solid #17a2b8;
    }
    .modal-content {
        border: none;
        border-radius: 8px;
        box-shadow: 0 2px 10px rgba(0,0,0,0.1);
    }
    .modal-header {
        border-radius: 8px 8px 0 0;
        padding: 1rem 1.5rem;
    }
    .modal-footer {
        border-top: 1px solid #eee;
        padding: 1rem 1.5rem;
    }
    .close {
        font-size: 1.5rem;
        opacity: 0.8;
        transition: opacity 0.2s;
    }
    .close:hover {
        opacity: 1;
    }
    .view-subject-btn {
        cursor: pointer;
        transition: transform 0.2s;
    }
    .view-subject-btn:hover {
        transform: scale(1.1);
    }
    </style>
</div>

<?php include_once '../includes/footer.php'; ?> 