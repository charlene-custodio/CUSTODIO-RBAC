<?php
if (session_status() == PHP_SESSION_NONE) {
    session_start();
}

require_once 'config/db.php';
require_once 'includes/functions.php';

$googleRegistration = $_SESSION['google_registration'] ?? null;
if (!$googleRegistration || empty($googleRegistration['email'])) {
    header('Location: register.php?error=' . urlencode('Please continue with Google first.'));
    exit();
}

$error = '';
$defaultUsername = strtolower(preg_replace('/[^a-zA-Z0-9_]/', '', strstr((string)($googleRegistration['email'] ?? ''), '@', true)));
if (empty($defaultUsername)) {
    $defaultUsername = 'student';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $student_number = sanitize($_POST['student_number'] ?? '');
    $username = sanitize($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';

    if (empty($student_number)) {
        $error = 'Student ID is required.';
    } elseif (empty($username)) {
        $error = 'Username is required.';
    } elseif (empty($password) || empty($confirm_password)) {
        $error = 'Password and confirm password are required.';
    } elseif (strlen($password) < 8) {
        $error = 'Password must be at least 8 characters.';
    } elseif ($password !== $confirm_password) {
        $error = 'Password and confirm password do not match.';
    } elseif (!preg_match('/^\d{4}-\d{5}$/', $student_number)) {
        $error = 'Student ID must be in format YYYY-NNNNN (example: 2023-33421).';
    } else {
        $checkStudentQuery = "SELECT student_id FROM students WHERE student_number = ?";
        $checkStudentStmt = $conn->prepare($checkStudentQuery);
        $checkStudentStmt->bind_param('s', $student_number);
        $checkStudentStmt->execute();

        if ($checkStudentStmt->get_result()->num_rows > 0) {
            $error = 'Student ID already exists.';
        } else {
            $email = strtolower(trim($googleRegistration['email']));
            $firstName = sanitize($googleRegistration['first_name'] ?? 'Google');
            $lastName = sanitize($googleRegistration['last_name'] ?? 'User');

            $checkEmailQuery = "SELECT user_id FROM users WHERE email = ?";
            $checkEmailStmt = $conn->prepare($checkEmailQuery);
            $checkEmailStmt->bind_param('s', $email);
            $checkEmailStmt->execute();

            if ($checkEmailStmt->get_result()->num_rows > 0) {
                $error = 'Email is already registered.';
            } else {
                $checkUsernameQuery = "SELECT user_id FROM users WHERE username = ?";
                $checkUsernameStmt = $conn->prepare($checkUsernameQuery);
                $checkUsernameStmt->bind_param('s', $username);
                $checkUsernameStmt->execute();

                if ($checkUsernameStmt->get_result()->num_rows > 0) {
                    $error = 'Username already exists. Please choose another.';
                }
            }

            if (empty($error)) {
                $userId = createUser(
                    $conn,
                    $username,
                    $password,
                    $email,
                    'student',
                    $firstName,
                    $lastName,
                    0
                );

                if ($userId) {
                    $studentIdEncrypted = encryptValue($student_number);
                    $insertStudentQuery = "INSERT INTO students (user_id, student_number, student_id_encrypted) VALUES (?, ?, ?)";
                    $insertStudentStmt = $conn->prepare($insertStudentQuery);
                    $insertStudentStmt->bind_param('iss', $userId, $student_number, $studentIdEncrypted);

                    if ($insertStudentStmt->execute()) {
                        unset($_SESSION['google_registration']);
                        header('Location: login.php?success=' . urlencode('Google registration complete. You can now login with Google or your username/password after admin approval.'));
                        exit();
                    }

                    $deleteUserQuery = "DELETE FROM users WHERE user_id = ?";
                    $deleteUserStmt = $conn->prepare($deleteUserQuery);
                    $deleteUserStmt->bind_param('i', $userId);
                    $deleteUserStmt->execute();
                    $error = 'Unable to complete Google registration.';
                } else {
                    $error = 'Unable to create account from Google registration.';
                }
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
    <title>Complete Google Registration - Student Attendance System</title>
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body class="login-page">
    <div class="login-container register-container">
        <div class="login-box">
            <div class="login-header">
                <h1>🔐 Complete Registration</h1>
                <p>Continue with Google + Student ID</p>
            </div>

            <?php if (!empty($error)): ?>
                <div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div>
            <?php endif; ?>

            <form method="POST" class="login-form register-form">
                <div class="register-grid">
                    <div class="form-group">
                        <label>Email</label>
                        <input type="text" value="<?php echo htmlspecialchars($googleRegistration['email'] ?? ''); ?>" readonly>
                    </div>

                    <div class="form-group">
                        <label>First Name</label>
                        <input type="text" value="<?php echo htmlspecialchars($googleRegistration['first_name'] ?? ''); ?>" readonly>
                    </div>

                    <div class="form-group">
                        <label>Last Name</label>
                        <input type="text" value="<?php echo htmlspecialchars($googleRegistration['last_name'] ?? ''); ?>" readonly>
                    </div>

                    <div class="form-group">
                        <label for="student_number">Student ID</label>
                        <input type="text" id="student_number" name="student_number" pattern="\d{4}-\d{5}" title="Format: YYYY-NNNNN (example: 2023-33421)" required value="<?php echo htmlspecialchars($_POST['student_number'] ?? ''); ?>">
                        <small class="text-muted">Format: 2023-33421</small>
                    </div>

                    <div class="form-group">
                        <label for="username">Username</label>
                        <input type="text" id="username" name="username" required value="<?php echo htmlspecialchars($_POST['username'] ?? $defaultUsername); ?>">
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

                <button type="submit" class="btn-primary" style="width: 100%;">Finish Registration</button>
            </form>

            <div class="login-info" style="margin-top: 20px; text-align: center;">
                <a href="register.php" class="btn-secondary" style="display: inline-block; width: 100%; text-align: center;">Back to Register</a>
            </div>
        </div>
    </div>
</body>
</html>
