<?php
$pageTitle = 'Send Notifications';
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
        $errors[] = 'Please select a specific recipient.';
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
            if ($recipientType === 'all') {
                // All users
                $stmt = $db->prepare("SELECT user_id FROM users WHERE status = 'active'");
                $stmt->execute();
                $result = $stmt->get_result();
                
                while ($row = $result->fetch_assoc()) {
                    $recipients[] = $row['user_id'];
                }
            } elseif ($recipientType === 'all_students') {
                // All students
                $stmt = $db->prepare("SELECT user_id FROM users WHERE role = 'student' AND status = 'active'");
                $stmt->execute();
                $result = $stmt->get_result();
                
                while ($row = $result->fetch_assoc()) {
                    $recipients[] = $row['user_id'];
                }
            } elseif ($recipientType === 'all_teachers') {
                // All teachers
                $stmt = $db->prepare("SELECT user_id FROM users WHERE role = 'teacher' AND status = 'active'");
                $stmt->execute();
                $result = $stmt->get_result();
                
                while ($row = $result->fetch_assoc()) {
                    $recipients[] = $row['user_id'];
                }
            } elseif ($recipientType === 'specific') {
                // Specific user
                $recipients[] = $specificRecipient;
            }
            
            // Send notifications to all recipients
            $successCount = 0;
            foreach ($recipients as $userId) {
                addNotification($userId, $notificationType, $message);
                $successCount++;
            }
            
            // Log activity
            logActivity($_SESSION['user_id'], 'send_notification', "Sent notification to {$successCount} users: {$message}");
            
            setFlashMessage('success', "Notification sent successfully to {$successCount} recipients.");
            redirect(SITE_URL . '/admin/send-notifications.php');
        } catch (Exception $e) {
            setFlashMessage('danger', 'Error sending notifications: ' . $e->getMessage());
        }
    } else {
        // Display errors
        setFlashMessage('danger', implode('<br>', $errors));
    }
}

// Get users for dropdown
$stmt = $db->prepare("
    SELECT u.user_id, u.email, u.role,
           CASE 
               WHEN u.role = 'student' THEN s.name
               WHEN u.role = 'teacher' THEN t.name
               WHEN u.role = 'admin' THEN a.name
               ELSE 'Unknown'
           END as name
    FROM users u
    LEFT JOIN students s ON u.user_id = s.user_id AND u.role = 'student'
    LEFT JOIN teachers t ON u.user_id = t.user_id AND u.role = 'teacher'
    LEFT JOIN admins a ON u.user_id = a.user_id AND u.role = 'admin'
    WHERE u.status = 'active'
    ORDER BY u.role, name
");
$stmt->execute();
$result = $stmt->get_result();
$users = [];

while ($row = $result->fetch_assoc()) {
    $users[] = $row;
}

// Include header
$relativePath = '../';
include_once '../includes/header.php';
?>

<div class="dashboard">
    <div class="flex" style="justify-content: space-between; align-items: center;">
        <h1><i class="fas fa-bell"></i> Send Notifications</h1>
        
        <div>
            <a href="<?php echo SITE_URL; ?>/admin/dashboard.php" class="btn btn-secondary">
                <i class="fas fa-arrow-left"></i> Back to Dashboard
            </a>
        </div>
    </div>
    
    <div class="dashboard-card mt-3">
        <form action="<?php echo SITE_URL; ?>/admin/send-notifications.php" method="post">
            <div class="form-group">
                <label for="recipient_type">Send To:</label>
                <select name="recipient_type" id="recipient_type" class="form-control" onchange="toggleSpecificRecipient()">
                    <option value="">Select Recipients</option>
                    <option value="all">All Users</option>
                    <option value="all_students">All Students</option>
                    <option value="all_teachers">All Teachers</option>
                    <option value="specific">Specific User</option>
                </select>
            </div>
            
            <div id="specific_recipient_container" style="display: none;" class="form-group">
                <label for="specific_recipient">Select User:</label>
                <select name="specific_recipient" id="specific_recipient" class="form-control">
                    <option value="">Select User</option>
                    <?php foreach ($users as $user): ?>
                        <option value="<?php echo $user['user_id']; ?>">
                            <?php echo $user['name']; ?> (<?php echo $user['email']; ?>) - <?php echo ucfirst($user['role']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            
            <div class="form-group">
                <label for="notification_type">Notification Type:</label>
                <select name="notification_type" id="notification_type" class="form-control">
                    <option value="">Select Type</option>
                    <option value="announcement">Announcement</option>
                    <option value="alert">Alert</option>
                    <option value="information">Information</option>
                    <option value="reminder">Reminder</option>
                    <option value="event">Event</option>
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