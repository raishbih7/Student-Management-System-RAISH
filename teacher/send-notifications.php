<?php
$pageTitle = 'Send Notifications';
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
$stmt = $db->prepare("SELECT id FROM teachers WHERE user_id = ?");
$stmt->bind_param("s", $_SESSION['user_id']);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    setFlashMessage('danger', 'Teacher profile not found.');
    redirect(SITE_URL . '/teacher/dashboard.php');
}

$teacher = $result->fetch_assoc();
$teacherId = $teacher['id'];

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Validate input
    $errors = [];
    $recipientType = sanitize($_POST['recipient_type'] ?? '');
    $specificRecipient = sanitize($_POST['specific_recipient'] ?? '');
    $notificationType = sanitize($_POST['notification_type'] ?? '');
    $message = sanitize($_POST['message'] ?? '');
    
    if (empty($recipientType)) {
        $errors[] = 'Please select a recipient type.';
    }
    
    if ($recipientType === 'specific' && empty($specificRecipient)) {
        $errors[] = 'Please select a specific student.';
    }
    
    if (empty($notificationType)) {
        $errors[] = 'Please enter a notification type.';
    }
    
    if (empty($message)) {
        $errors[] = 'Please enter a message.';
    }
    
    if (empty($errors)) {
        try {
            $recipients = [];
            
            // Determine recipients based on recipient type
            if ($recipientType === 'all_students') {
                // All students - can be refined to only include students in classes taught by this teacher
                $stmt = $db->prepare("SELECT user_id FROM users WHERE role = 'student' AND status = 'active'");
                $stmt->execute();
                $result = $stmt->get_result();
                
                while ($row = $result->fetch_assoc()) {
                    $recipients[] = $row['user_id'];
                }
            } elseif ($recipientType === 'specific') {
                // Specific student
                $recipients[] = $specificRecipient;
            }
            
            // Send notifications to all recipients
            $successCount = 0;
            foreach ($recipients as $userId) {
                addNotification($userId, $notificationType, $message);
                $successCount++;
            }
            
            // Log activity
            logActivity($_SESSION['user_id'], 'send_notification', "Sent notification to {$successCount} students: {$message}");
            
            setFlashMessage('success', "Notification sent successfully to {$successCount} students.");
            redirect(SITE_URL . '/teacher/send-notifications.php');
        } catch (Exception $e) {
            setFlashMessage('danger', 'Error sending notifications: ' . $e->getMessage());
        }
    } else {
        // Display errors
        setFlashMessage('danger', implode('<br>', $errors));
    }
}

// Get students for dropdown
$stmt = $db->prepare("
    SELECT u.user_id, u.email, s.name
    FROM users u
    JOIN students s ON u.user_id = s.user_id
    WHERE u.role = 'student' AND u.status = 'active'
    ORDER BY s.name
");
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
        <h1><i class="fas fa-bell"></i> Send Notifications to Students</h1>
        
        <div>
            <a href="<?php echo SITE_URL; ?>/teacher/dashboard.php" class="btn btn-secondary">
                <i class="fas fa-arrow-left"></i> Back to Dashboard
            </a>
        </div>
    </div>
    
    <div class="dashboard-card mt-3">
        <form action="<?php echo SITE_URL; ?>/teacher/send-notifications.php" method="post">
            <div class="form-group">
                <label for="recipient_type">Send To:</label>
                <select name="recipient_type" id="recipient_type" class="form-control" onchange="toggleSpecificRecipient()">
                    <option value="">Select Recipients</option>
                    <option value="all_students">All Students</option>
                    <option value="specific">Specific Student</option>
                </select>
            </div>
            
            <div id="specific_recipient_container" style="display: none;" class="form-group">
                <label for="specific_recipient">Select Student:</label>
                <select name="specific_recipient" id="specific_recipient" class="form-control">
                    <option value="">Select Student</option>
                    <?php foreach ($students as $student): ?>
                        <option value="<?php echo $student['user_id']; ?>">
                            <?php echo $student['name']; ?> (<?php echo $student['email']; ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            
            <div class="form-group">
                <label for="notification_type">Notification Type:</label>
                <select name="notification_type" id="notification_type" class="form-control">
                    <option value="">Select Type</option>
                    <option value="announcement">Announcement</option>
                    <option value="assignment">Assignment</option>
                    <option value="reminder">Reminder</option>
                    <option value="exam">Exam Information</option>
                    <option value="class_notice">Class Notice</option>
                </select>
            </div>
            
            <div class="form-group">
                <label for="message">Message:</label>
                <textarea name="message" id="message" class="form-control" rows="5" placeholder="Enter notification message..."></textarea>
            </div>
            
            <div class="form-group">
                <button type="submit" class="btn btn-primary">
                    <i class="fas fa-paper-plane"></i> Send Notification
                </button>
            </div>
        </form>
    </div>
</div>

<script>
function toggleSpecificRecipient() {
    const recipientType = document.getElementById('recipient_type').value;
    const specificRecipientContainer = document.getElementById('specific_recipient_container');
    
    if (recipientType === 'specific') {
        specificRecipientContainer.style.display = 'block';
    } else {
        specificRecipientContainer.style.display = 'none';
    }
}
</script>

<?php include_once '../includes/footer.php'; ?> 