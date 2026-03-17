<?php
require_once __DIR__ . '/../includes/init.php';

if (!isLoggedIn() || ($_SESSION['user_role'] ?? '') !== 'instructor') {
    redirect(getBaseUrl() . 'login.php');
}

$current_user = getCurrentUser($conn);
$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $new_username = sanitize($_POST['username'] ?? '');
    $current_password = $_POST['current_password'] ?? '';
    $new_password = $_POST['new_password'] ?? '';
    $confirm_new_password = $_POST['confirm_new_password'] ?? '';

    if (empty($new_username) || empty($current_password)) {
        $error = 'Username and current password are required.';
    } elseif (!password_verify($current_password, $current_user['password'])) {
        $error = 'Current password is incorrect.';
    } elseif (!empty($new_password) && strlen($new_password) < 8) {
        $error = 'New password must be at least 8 characters.';
    } elseif (!empty($new_password) && $new_password !== $confirm_new_password) {
        $error = 'New password and confirmation do not match.';
    } else {
        $username_check_query = "SELECT user_id FROM users WHERE username = ? AND user_id != ? LIMIT 1";
        $username_check_stmt = $conn->prepare($username_check_query);
        $username_check_stmt->bind_param("si", $new_username, $current_user['user_id']);
        $username_check_stmt->execute();

        if ($username_check_stmt->get_result()->num_rows > 0) {
            $error = 'Username is already taken. Please choose another one.';
        } else {
            if (!empty($new_password)) {
                $hashed_password = password_hash($new_password, PASSWORD_BCRYPT);
                $update_query = "UPDATE users SET username = ?, password = ? WHERE user_id = ?";
                $update_stmt = $conn->prepare($update_query);
                $update_stmt->bind_param("ssi", $new_username, $hashed_password, $current_user['user_id']);
            } else {
                $update_query = "UPDATE users SET username = ? WHERE user_id = ?";
                $update_stmt = $conn->prepare($update_query);
                $update_stmt->bind_param("si", $new_username, $current_user['user_id']);
            }

            if ($update_stmt->execute()) {
                $success = 'Account credentials updated successfully.';
                $current_user = getCurrentUser($conn);
            } else {
                $error = 'Unable to update account credentials.';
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
    <title>My Account - Attendance System</title>
    <link rel="stylesheet" href="<?php echo getBaseUrl(); ?>assets/css/style.css">
</head>
<body>
    <?php require_once __DIR__ . '/../includes/header.php'; ?>

    <main class="main-content">
        <section class="content-section">
            <h2>My Account</h2>
            <p class="instruction-text">Update your own username and password here. Current password is required for security.</p>

            <?php if (!empty($error)): ?>
                <div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div>
            <?php endif; ?>

            <?php if (!empty($success)): ?>
                <div class="alert alert-success"><?php echo htmlspecialchars($success); ?></div>
            <?php endif; ?>

            <div class="form-section card" style="max-width: 760px;">
                <form method="POST" class="modal-form-grid">
                    <div class="form-group full-width">
                        <label for="username">Username</label>
                        <input type="text" id="username" name="username" required value="<?php echo htmlspecialchars($current_user['username'] ?? ''); ?>">
                    </div>

                    <div class="form-group full-width">
                        <label for="current_password">Current Password</label>
                        <input type="password" id="current_password" name="current_password" required>
                    </div>

                    <div class="form-group">
                        <label for="new_password">New Password (optional)</label>
                        <input type="password" id="new_password" name="new_password" minlength="8" placeholder="At least 8 characters">
                    </div>

                    <div class="form-group">
                        <label for="confirm_new_password">Confirm New Password</label>
                        <input type="password" id="confirm_new_password" name="confirm_new_password" minlength="8" placeholder="Repeat new password">
                    </div>

                    <div class="modal-actions full-width">
                        <button type="submit" class="btn-primary">Save Account Changes</button>
                    </div>
                </form>
            </div>

            <div class="action-buttons">
                <a href="<?php echo getBaseUrl(); ?>pages/instructor_dashboard.php" class="btn-secondary">Back to Dashboard</a>
            </div>
        </section>
    </main>

    <?php require_once __DIR__ . '/../includes/footer.php'; ?>
</body>
</html>