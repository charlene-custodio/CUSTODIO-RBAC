<?php
if (session_status() == PHP_SESSION_NONE) {
    session_start();
}

// If already logged in, redirect to appropriate dashboard
if (isset($_SESSION['user_id'])) {
    $role = $_SESSION['user_role'];
    if ($role == 'admin') {
        header('Location: pages/admin_dashboard.php');
    } elseif ($role == 'instructor') {
        header('Location: pages/instructor_dashboard.php');
    } else {
        header('Location: pages/student_dashboard.php');
    }
    exit();
}

require_once 'config/db.php';

$error = '';
$success = '';

if (isset($_GET['registered']) && $_GET['registered'] === '1') {
    $success = 'Registration submitted. Please wait for admin approval before logging in.';
}

if (isset($_GET['error']) && !empty($_GET['error'])) {
    $error = sanitize($_GET['error']);
}

if (isset($_GET['success']) && !empty($_GET['success'])) {
    $success = sanitize($_GET['success']);
}

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $username = sanitize($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';
    
    if (empty($username) || empty($password)) {
        $error = 'Please enter both username and password';
    } else {
        $query = "SELECT user_id, username, password, role, is_approved, first_name, last_name FROM users WHERE username = ?";
        $stmt = $conn->prepare($query);
        $stmt->bind_param("s", $username);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows > 0) {
            $user = $result->fetch_assoc();

            if ($user['role'] === 'student' && (int)$user['is_approved'] !== 1) {
                $error = 'Your student account is pending admin approval.';
            }
            
            // Verify password using password_verify
            elseif (password_verify($password, $user['password'])) {
                $_SESSION['user_id'] = $user['user_id'];
                $_SESSION['user_role'] = $user['role'];
                $_SESSION['user_name'] = $user['first_name'];
                
                // Redirect based on role
                if ($user['role'] == 'admin') {
                    header('Location: pages/admin_dashboard.php');
                } elseif ($user['role'] == 'instructor') {
                    header('Location: pages/instructor_dashboard.php');
                } else {
                    header('Location: pages/student_dashboard.php');
                }
                exit();
            } else {
                $error = 'Invalid username or password';
            }
        } else {
            $error = 'Invalid username or password';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - Student Attendance System</title>
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body class="login-page">
    <div class="login-container">
        <div class="login-box">
            <div class="login-header">
                <h1>📚 Attendance System</h1>
                <p>QR Code Based Student Attendance</p>
            </div>

            <?php if (!empty($error)): ?>
                <div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div>
            <?php endif; ?>

            <?php if (!empty($success)): ?>
                <div class="alert alert-success"><?php echo htmlspecialchars($success); ?></div>
            <?php endif; ?>

            <form method="POST" class="login-form">
                <div class="form-group">
                    <label for="username">Username</label>
                    <input type="text" id="username" name="username" required placeholder="Enter your username">
                </div>

                <div class="form-group">
                    <label for="password">Password</label>
                    <input type="password" id="password" name="password" required placeholder="Enter your password">
                </div>

                <button type="submit" class="btn-primary" style="width: 100%;">Login</button>
            </form>

            <div style="margin-top: 12px;">
                <a href="google_auth.php?mode=login" class="btn-secondary" style="display: inline-block; width: 100%; text-align: center;">Continue with Google</a>
            </div>

            <div class="login-info" style="margin-top: 20px; text-align: center;">
                <p style="margin-bottom: 10px;">No account yet?</p>
                <a href="register.php" class="btn-secondary" style="display: inline-block; width: 100%; text-align: center;">Register as Student</a>
            </div>

        </div>
    </div>

    <script src="assets/js/main.js"></script>
</body>
</html>
