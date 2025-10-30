<?php
$pageTitle = 'Notifications';
require_once 'includes/config.php';
require_once 'includes/db.php';
require_once 'includes/functions.php';

// Check if user is logged in
if (!isLoggedIn()) {
    setFlashMessage('danger', 'You must be logged in to view notifications.');
    redirect(SITE_URL . '/login.php');
}

// Get database instance
$db = Database::getInstance();

// Mark notification as read if requested
if (isset($_GET['mark_read']) && is_numeric($_GET['mark_read'])) {
    $notificationId = (int)$_GET['mark_read'];
    
    try {
        // Verify that the notification belongs to the current user
        $stmt = $db->prepare("SELECT id FROM notifications WHERE id = ? AND user_id = ?");
        $stmt->bind_param("is", $notificationId, $_SESSION['user_id']);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows > 0) {
            markNotificationAsRead($notificationId);
            setFlashMessage('success', 'Notification marked as read.');
        } else {
            setFlashMessage('danger', 'You do not have permission to mark this notification as read.');
        }
    } catch (Exception $e) {
        setFlashMessage('danger', 'Failed to mark notification as read: ' . $e->getMessage());
    }
    
    redirect(SITE_URL . '/notifications.php');
}

// Mark all notifications as read if requested
if (isset($_GET['mark_all_read'])) {
    try {
        $stmt = $db->prepare("UPDATE notifications SET is_read = 1 WHERE user_id = ?");
        $stmt->bind_param("s", $_SESSION['user_id']);
        $stmt->execute();
        
        setFlashMessage('success', 'All notifications marked as read.');
    } catch (Exception $e) {
        setFlashMessage('danger', 'Failed to mark all notifications as read: ' . $e->getMessage());
    }
    
    redirect(SITE_URL . '/notifications.php');
}

// Get user's notifications
$stmt = $db->prepare("
    SELECT * FROM notifications 
    WHERE user_id = ? 
    ORDER BY is_read ASC, created_at DESC
");
$stmt->bind_param("s", $_SESSION['user_id']);
$stmt->execute();
$result = $stmt->get_result();
$notifications = [];

while ($row = $result->fetch_assoc()) {
    $notifications[] = $row;
}

// Include header
include_once 'includes/header.php';
?>

<div class="dashboard">
    <div class="flex" style="justify-content: space-between; align-items: center;">
        <h1>Notifications</h1>
        
        <?php if (!empty($notifications)): ?>
            <a href="<?php echo SITE_URL; ?>/notifications.php?mark_all_read=1" class="btn btn-primary">
                <i class="fas fa-check-double"></i> Mark All as Read
            </a>
        <?php endif; ?>
    </div>
    
    <div class="dashboard-card mt-3">
        <?php if (empty($notifications)): ?>
            <p class="text-center">You have no notifications.</p>
        <?php else: ?>
            <div class="list-group">
                <?php foreach ($notifications as $notification): ?>
                    <div class="list-group-item" style="margin-bottom: 10px; padding: 15px; border-radius: 5px; border: 1px solid #ddd; background-color: <?php echo $notification['is_read'] ? '#fff' : '#f8f9fa'; ?>;">
                        <div class="flex" style="justify-content: space-between; align-items: center;">
                            <div>
                                <h4 style="margin: 0;">
                                    <?php if (!$notification['is_read']): ?>
                                        <span class="badge badge-primary" style="background-color: #007bff; color: white; padding: 5px; border-radius: 5px; font-size: 12px; margin-right: 10px;">New</span>
                                    <?php endif; ?>
                                    <?php echo ucfirst($notification['type']); ?>
                                </h4>
                                <p style="margin: 5px 0 0 0;"><?php echo $notification['message']; ?></p>
                                <small style="color: #6c757d;"><?php echo date('M d, Y H:i', strtotime($notification['created_at'])); ?></small>
                            </div>
                            
                            <?php if (!$notification['is_read']): ?>
                                <a href="<?php echo SITE_URL; ?>/notifications.php?mark_read=<?php echo $notification['id']; ?>" class="btn btn-sm btn-success">
                                    <i class="fas fa-check"></i> Mark as Read
                                </a>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
    
    <div class="mt-3 text-center">
        <a href="<?php echo SITE_URL; ?>/<?php echo getUserRole(); ?>/dashboard.php" class="btn btn-secondary">
            <i class="fas fa-arrow-left"></i> Back to Dashboard
        </a>
    </div>
</div>

<?php include_once 'includes/footer.php'; ?> 