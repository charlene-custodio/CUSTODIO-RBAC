<?php
if (session_status() == PHP_SESSION_NONE) {
    session_start();
}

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
require_once 'includes/functions.php';

$error = '';

if (isset($_GET['error']) && !empty($_GET['error'])) {
    $error = sanitize($_GET['error']);
}

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $first_name = sanitize($_POST['first_name'] ?? '');
    $last_name = sanitize($_POST['last_name'] ?? '');
    $email = sanitize($_POST['email'] ?? '');
    $username = sanitize($_POST['username'] ?? '');
    $student_number = sanitize($_POST['student_number'] ?? '');
    $password = $_POST['password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';

    if (empty($first_name) || empty($last_name) || empty($email) || empty($username) || empty($student_number) || empty($password) || empty($confirm_password)) {
        $error = 'Please fill in all required fields.';
    } elseif (!preg_match('/^\d{4}-\d{5}$/', $student_number)) {
        $error = 'Student ID must be in format YYYY-NNNNN (example: 2023-33421).';
    } elseif (strlen($password) < 8) {
        $error = 'Password must be at least 8 characters.';
    } elseif ($password !== $confirm_password) {
        $error = 'Password and confirm password do not match.';
    } else {
        $check_query = "SELECT user_id FROM users WHERE username = ?";
        $check_stmt = $conn->prepare($check_query);
        $check_stmt->bind_param("s", $username);
        $check_stmt->execute();

        if ($check_stmt->get_result()->num_rows > 0) {
            $error = 'Username already exists. Please choose another.';
        } else {
            $check_student_id_query = "SELECT student_id FROM students WHERE student_number = ?";
            $check_student_id_stmt = $conn->prepare($check_student_id_query);
            $check_student_id_stmt->bind_param("s", $student_number);
            $check_student_id_stmt->execute();

            if ($check_student_id_stmt->get_result()->num_rows > 0) {
                $error = 'Student ID already exists. Please use another Student ID.';
            }
        }

        if (empty($error)) {
            $user_id = createUser($conn, $username, $password, $email, 'student', $first_name, $last_name, 0);

            if ($user_id) {
                $student_id_encrypted = encryptValue($student_number);
                $student_insert = "INSERT INTO students (user_id, student_number, student_id_encrypted) VALUES (?, ?, ?)";
                $student_stmt = $conn->prepare($student_insert);
                $student_stmt->bind_param("iss", $user_id, $student_number, $student_id_encrypted);

                if ($student_stmt->execute()) {
                    header('Location: login.php?registered=1');
                    exit();
                }

                $delete_user_query = "DELETE FROM users WHERE user_id = ?";
                $delete_user_stmt = $conn->prepare($delete_user_query);
                $delete_user_stmt->bind_param("i", $user_id);
                $delete_user_stmt->execute();
                $error = 'Registration failed. Please try again.';
            } else {
                $error = 'Registration failed. Please try again.';
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Student Registration - Student Attendance System</title>
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body class="login-page">
    <div class="login-container register-container">
        <div class="login-box">
            <div class="login-header">
                <h1>📝 Student Registration</h1>
                <p>Create your account (Admin approval required)</p>
            </div>

            <?php if (!empty($error)): ?>
                <div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div>
            <?php endif; ?>

            <form method="POST" class="login-form register-form">
                <div class="register-grid">
                    <div class="form-group">
                        <label for="first_name">First Name</label>
                        <input type="text" id="first_name" name="first_name" required value="<?php echo htmlspecialchars($_POST['first_name'] ?? ''); ?>">
                    </div>

                    <div class="form-group">
                        <label for="last_name">Last Name</label>
                        <input type="text" id="last_name" name="last_name" required value="<?php echo htmlspecialchars($_POST['last_name'] ?? ''); ?>">
                    </div>

                    <div class="form-group">
                        <label for="email">Email</label>
                        <input type="email" id="email" name="email" required value="<?php echo htmlspecialchars($_POST['email'] ?? ''); ?>">
                    </div>

                    <div class="form-group">
                        <label for="username">Username</label>
                        <input type="text" id="username" name="username" required value="<?php echo htmlspecialchars($_POST['username'] ?? ''); ?>">
                    </div>

                    <div class="form-group">
                        <label for="student_number">Student ID</label>
                        <input type="text" id="student_number" name="student_number" pattern="\d{4}-\d{5}" title="Format: YYYY-NNNNN (example: 2023-33421)" required value="<?php echo htmlspecialchars($_POST['student_number'] ?? ''); ?>">
                        <small class="text-muted">Format: 2023-33421</small>
                    </div>

                    <div class="form-group">
                        <label for="password">Password</label>
                        <input type="password" id="password" name="password" minlength="8" required>
                        <small class="text-muted">Minimum 8 characters</small>
                    </div>

                    <div class="form-group register-full-width">
                        <label for="confirm_password">Confirm Password</label>
                        <input type="password" id="confirm_password" name="confirm_password" minlength="8" required>
                    </div>
                </div>

                <button type="submit" class="btn-primary" style="width: 100%;">Register</button>
            </form>

            <div style="margin-top: 12px;">
                <a href="google_auth.php?mode=register" class="btn-secondary" style="display: inline-block; width: 100%; text-align: center;">Continue with Google</a>
            </div>

            <div class="login-info" style="margin-top: 20px; text-align: center;">
                <a href="login.php" class="btn-secondary" style="display: inline-block; width: 100%; text-align: center;">Back to Login</a>
            </div>
        </div>
    </div>

    <script src="assets/js/main.js"></script>
</body>
</html>
