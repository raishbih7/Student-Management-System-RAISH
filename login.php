<?php
$pageTitle = 'Login';
require_once 'includes/config.php';
require_once 'includes/db.php';
require_once 'includes/functions.php';

// Redirect if already logged in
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
            redirect(SITE_URL);
            break;
    }
}

// Process login form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email_or_id'] ?? '');
    $password = $_POST['password'] ?? '';
    $role = trim($_POST['role'] ?? '');
    
    // Validate input
    if (empty($email) || empty($password) || empty($role)) {
        setFlashMessage('danger', 'All fields are required.');
        redirect(SITE_URL . '/login.php');
    }
    
    // Connect to database
    $db = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
    
    if ($db->connect_error) {
        die("Connection failed: " . $db->connect_error);
    }
    
    // Admin login check - simplified for direct access
    if ($role === 'admin') {
        // Check if using the hardcoded admin credentials
        if (($email === 'raishbih786@gmail.com' || $email === 'ADMIN001') && $password === 'admin123') {
            // Set session directly
            $_SESSION['user_id'] = 'ADMIN001';
            $_SESSION['email'] = 'raishbih786@gmail.com';
            $_SESSION['role'] = 'admin';
            redirect(SITE_URL . '/admin/dashboard.php');
        } else {
            // Try database login as fallback
            $stmt = $db->prepare("SELECT user_id, email FROM users WHERE (email = ? OR user_id = ?) AND role = 'admin'");
            $stmt->bind_param("ss", $email, $email);
            $stmt->execute();
            $result = $stmt->get_result();
            
            if ($result->num_rows === 1) {
                $user = $result->fetch_assoc();
                // For admin, accept any password that matches the expected one
                if ($password === 'admin123') {
                    $_SESSION['user_id'] = $user['user_id'];
                    $_SESSION['email'] = $user['email'];
                    $_SESSION['role'] = 'admin';
                    redirect(SITE_URL . '/admin/dashboard.php');
                } else {
                    setFlashMessage('danger', 'Invalid admin password.');
                    redirect(SITE_URL . '/login.php');
                }
            } else {
                setFlashMessage('danger', 'Invalid admin credentials.');
                redirect(SITE_URL . '/login.php');
            }
        }
    }
    
    // Regular user login (teachers and students)
    $stmt = $db->prepare("SELECT * FROM users WHERE (email = ? OR user_id = ?) AND role = ?");
    $stmt->bind_param("sss", $email, $email, $role);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows === 1) {
        $user = $result->fetch_assoc();
        
        if ($user['status'] !== 'active') {
            setFlashMessage('danger', 'Your account is inactive.');
            redirect(SITE_URL . '/login.php');
        }
        
        if (verifyPassword($password, $user['password'])) {
            $_SESSION['user_id'] = $user['user_id'];
            $_SESSION['email'] = $user['email'];
            $_SESSION['role'] = $user['role'];
            
            switch ($user['role']) {
                case 'teacher':
                    redirect(SITE_URL . '/teacher/dashboard.php');
                    break;
                case 'student':
                    redirect(SITE_URL . '/student/dashboard.php');
                    break;
            }
        }
    }
    
    setFlashMessage('danger', 'Invalid credentials.');
    redirect(SITE_URL . '/login.php');
}

// Add login-specific CSS
$additionalCSS = '<link rel="stylesheet" href="' . SITE_URL . '/assets/css/login.css">';

// Include header with body class for login page
$bodyClass = 'login-page';
include_once 'includes/header.php';
?>

<div class="login-container">
    <div class="login-left">
        <div class="login-header">
            <h1>Welcome to <span class="highlight"><?php echo SITE_NAME; ?></span></h1>
            <p class="animate-text">Your complete education management solution</p>
        </div>
        <div class="login-features">
            <div class="feature-item">
                <i class="fas fa-user-graduate feature-icon"></i>
                <div>
                    <h3>Student Portal</h3>
                    <p>Access your grades, attendance, and course materials</p>
                </div>
            </div>
            <div class="feature-item">
                <i class="fas fa-chalkboard-teacher feature-icon"></i>
                <div>
                    <h3>Teacher Dashboard</h3>
                    <p>Manage classes, assignments, and student progress</p>
                </div>
            </div>
            <div class="feature-item">
                <i class="fas fa-user-shield feature-icon"></i>
                <div>
                    <h3>Admin Control</h3>
                    <p>Complete system management and oversight</p>
                </div>
            </div>
        </div>
    </div>
    <div class="login-right">
        <div class="login-card">
            <div class="login-form-header">
                <h2>Sign In</h2>
                <p>Please enter your credentials to continue</p>
            </div>
            
            <form action="<?php echo SITE_URL; ?>/login.php" method="post" class="animated-form">
                <div class="form-group">
                    <div class="input-group">
                        <div class="input-icon"><i class="fas fa-user"></i></div>
                        <input type="text" name="email_or_id" id="email" class="form-control custom-input" placeholder="Email or ID" required>
                    </div>
                </div>
                
                <div class="form-group">
                    <div class="input-group">
                        <div class="input-icon"><i class="fas fa-lock"></i></div>
                        <input type="password" name="password" id="password" class="form-control custom-input" placeholder="Password" required>
                        <span id="togglePassword" class="password-toggle">
                            <i class="fas fa-eye"></i>
                        </span>
                    </div>
                </div>
                
                <div class="form-group">
                    <div class="input-group">
                        <div class="input-icon"><i class="fas fa-user-tag"></i></div>
                        <select name="role" id="role" class="form-control custom-input" required>
                            <option value="">Select User Type</option>
                            <option value="admin">Administrator</option>
                            <option value="teacher">Teacher</option>
                            <option value="student">Student</option>
                        </select>
                    </div>
                </div>
                
                <div class="form-group">
                    <button type="submit" class="btn custom-btn-primary btn-block">
                        <span>Login</span> <i class="fas fa-arrow-right"></i>
                    </button>
                </div>
            </form>
            
            <div class="login-footer">
                <p>© <?php echo date('Y'); ?> <?php echo SITE_NAME; ?>. All rights reserved.</p>
            </div>
        </div>
    </div>
</div>

<script>
document.getElementById('togglePassword').addEventListener('click', function() {
    const passwordInput = document.getElementById('password');
    const icon = this.getElementsByTagName('i')[0];
    
    if (passwordInput.type === 'password') {
        passwordInput.type = 'text';
        icon.classList.remove('fa-eye');
        icon.classList.add('fa-eye-slash');
    } else {
        passwordInput.type = 'password';
        icon.classList.remove('fa-eye-slash');
        icon.classList.add('fa-eye');
    }
});
</script>

<?php include_once 'includes/footer.php'; ?> 