<?php
$pageTitle = 'Home';
require_once 'includes/config.php';
require_once 'includes/functions.php';

// Redirect to appropriate dashboard if already logged in
if (isLoggedIn()) {
    switch (getUserRole()) {
        case 'admin':
            redirect(SITE_URL . '/admin/dashboard.php');
            break;
        case 'teacher':
            redirect(SITE_URL . '/teacher/dashboard.php');
            break;
        case 'student':
            redirect(SITE_URL . '/student/dashboard.php');
            break;
        default:
            // Stay on homepage if role is not recognized
            break;
    }
}

include_once 'includes/header.php';
?>

<div class="dashboard-card mt-3">
    <h1 class="text-center">Welcome to <?php echo SITE_NAME; ?></h1>
    <p class="text-center">A comprehensive system for managing students, teachers, courses, and more.</p>
    
    <div class="dashboard-stats mt-3">
        <a href="<?php echo SITE_URL; ?>/login.php?role=student" class="stat-card" style="text-decoration: none; color: inherit; cursor: pointer;">
            <i class="fas fa-user-graduate" style="font-size: 2rem; color: #007bff;"></i>
            <h3 class="stat-label">Student Portal</h3>
            <p>Access marks, attendance, and fee information</p>
        </a>
        
        <a href="<?php echo SITE_URL; ?>/login.php?role=teacher" class="stat-card" style="text-decoration: none; color: inherit; cursor: pointer;">
            <i class="fas fa-chalkboard-teacher" style="font-size: 2rem; color: #28a745;"></i>
            <h3 class="stat-label">Teacher Portal</h3>
            <p>Manage classes, attendance, and leave requests</p>
        </a>
        
        <a href="<?php echo SITE_URL; ?>/login.php?role=admin" class="stat-card" style="text-decoration: none; color: inherit; cursor: pointer;">
            <i class="fas fa-user-shield" style="font-size: 2rem; color: #dc3545;"></i>
            <h3 class="stat-label">Admin Portal</h3>
            <p>Complete control over the entire system</p>
        </a>
    </div>
    
    <div class="text-center mt-3">
        <a href="<?php echo SITE_URL; ?>/login.php" class="btn btn-primary">Login to Continue</a>
    </div>
</div>

<div class="dashboard-card mt-3">
    <h2 class="text-center">Features</h2>
    
    <div class="grid" style="grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); gap: 1.5rem; margin-top: 1.5rem;">
        <div>
            <h3><i class="fas fa-users"></i> User Management</h3>
            <p>Comprehensive management of students, teachers, and administrators with secure authentication and role-based access control.</p>
        </div>
        
        <div>
            <h3><i class="fas fa-book"></i> Subject Management</h3>
            <p>Create and manage subjects across different departments. Assign teachers and track student performance.</p>
        </div>
        
        <div>
            <h3><i class="fas fa-chart-line"></i> Marks & Results</h3>
            <p>Record and analyze student marks, generate reports, and track academic progress over time.</p>
        </div>
        
        <div>
            <h3><i class="fas fa-money-bill-wave"></i> Fee Management</h3>
            <p>Track student fees, payments, and outstanding balances. Generate receipts and payment reminders.</p>
        </div>
        
        <div>
            <h3><i class="fas fa-calendar-check"></i> Attendance System</h3>
            <p>Mark and monitor attendance for both students and teachers. Generate attendance reports and identify patterns.</p>
        </div>
        
        <div>
            <h3><i class="fas fa-bell"></i> Notifications</h3>
            <p>Real-time notifications for important events, updates, and announcements to keep everyone informed.</p>
        </div>
    </div>
</div>

<?php include_once 'includes/footer.php'; ?> 