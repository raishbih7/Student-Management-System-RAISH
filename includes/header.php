<?php
// Use $relativePath if defined, otherwise default to current directory
$relativePath = isset($relativePath) ? $relativePath : '';
require_once $relativePath . 'includes/config.php';
require_once $relativePath . 'includes/functions.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo isset($pageTitle) ? $pageTitle . ' - ' . SITE_NAME : SITE_NAME; ?></title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@4.6.0/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="<?php echo SITE_URL; ?>/assets/css/style.css">
    <link rel="stylesheet" href="<?php echo SITE_URL; ?>/assets/css/custom.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.15.4/css/all.min.css">
    <!-- Chart.js with required dependencies -->
    <script src="https://cdn.jsdelivr.net/npm/chart.js@2.9.4/dist/Chart.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/chartjs-adapter-date-fns@2.0.0/dist/chartjs-adapter-date-fns.bundle.min.js"></script>
    <!-- Add meta tag to prevent caching issues -->
    <meta http-equiv="Cache-Control" content="no-cache, no-store, must-revalidate">
    <meta http-equiv="Pragma" content="no-cache">
    <meta http-equiv="Expires" content="0">
    <?php if (isset($additionalCSS)) echo $additionalCSS; ?>
</head>
<body class="<?php echo isset($bodyClass) ? $bodyClass : ''; ?>">

    <header>
        <div class="container">
            <div class="flex" style="justify-content: space-between; align-items: center;">
                <div class="logo">
                    <a href="<?php echo SITE_URL; ?>" style="color: white; text-decoration: none;">
                        <?php echo SITE_NAME; ?>
                    </a>
                </div>
                
                <nav>
                    <ul>
                        <?php if (isLoggedIn()): ?>
                            <?php if (getUserRole() === 'admin'): ?>
                                <li><a href="<?php echo SITE_URL; ?>/admin/dashboard.php">Dashboard</a></li>
                                <li><a href="<?php echo SITE_URL; ?>/admin/manage-students.php">Students</a></li>
                                <li><a href="<?php echo SITE_URL; ?>/admin/manage-teachers.php">Teachers</a></li>
                                <li><a href="<?php echo SITE_URL; ?>/admin/manage-subjects.php">Subjects</a></li>
                                <li><a href="<?php echo SITE_URL; ?>/admin/leave-requests.php">Teacher Leaves</a></li>
                                <li><a href="<?php echo SITE_URL; ?>/admin/student-leaves.php">Student Leaves</a></li>
                                <li><a href="<?php echo SITE_URL; ?>/admin/view-requests.php">Requests</a></li>
                            <?php elseif (getUserRole() === 'teacher'): ?>
                                <li><a href="<?php echo SITE_URL; ?>/teacher/dashboard.php">Dashboard</a></li>
                                <li><a href="<?php echo SITE_URL; ?>/teacher/students.php">Students</a></li>
                                <li><a href="<?php echo SITE_URL; ?>/teacher/leave-request.php">Leave</a></li>
                                <li><a href="<?php echo SITE_URL; ?>/teacher/salary.php">Salary</a></li>
                                <li><a href="<?php echo SITE_URL; ?>/teacher/attendance.php">Attendance</a></li>
                            <?php elseif (getUserRole() === 'student'): ?>
                                <li><a href="<?php echo SITE_URL; ?>/student/dashboard.php">Dashboard</a></li>
                                <li><a href="<?php echo SITE_URL; ?>/student/marks.php">Marks</a></li>
                                <li><a href="<?php echo SITE_URL; ?>/student/fees.php">Fees</a></li>
                                <li><a href="<?php echo SITE_URL; ?>/student/attendance.php">Attendance</a></li>
                                <li><a href="<?php echo SITE_URL; ?>/student/profile.php">Profile</a></li>
                            <?php endif; ?>
                            
                            <li>
                                <a href="<?php echo SITE_URL; ?>/notifications.php">
                                    <i class="fas fa-bell"></i>
                                    <?php
                                    $unreadCount = getUnreadNotificationCount($_SESSION['user_id']);
                                    if ($unreadCount > 0): ?>
                                        <span class="badge"><?php echo $unreadCount; ?></span>
                                    <?php endif; ?>
                                </a>
                            </li>
                            <li><a href="<?php echo SITE_URL; ?>/logout.php">Logout</a></li>
                        <?php else: ?>
                            <li><a href="<?php echo SITE_URL; ?>/index.php">Home</a></li>
                            <li><a href="<?php echo SITE_URL; ?>/login.php">Login</a></li>
                        <?php endif; ?>
                    </ul>
                </nav>
            </div>
        </div>
    </header>
    
    <div class="container">
        <?php
        $flashMessage = getFlashMessage();
        if ($flashMessage): ?>
            <div class="alert alert-<?php echo $flashMessage['type']; ?> mt-3">
                <?php echo $flashMessage['message']; ?>
            </div>
        <?php endif; ?> 