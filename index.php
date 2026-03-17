<?php
require_once __DIR__ . '/includes/init.php';

// If already logged in, redirect to appropriate dashboard
if (isLoggedIn()) {
    $role = $_SESSION['user_role'];
    if ($role == 'admin') {
        redirect(getBaseUrl() . 'pages/admin_dashboard.php');
    } elseif ($role == 'instructor') {
        redirect(getBaseUrl() . 'pages/instructor_dashboard.php');
    } else {
        redirect(getBaseUrl() . 'pages/student_dashboard.php');
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Student Attendance System - QR Code</title>
    <link rel="stylesheet" href="<?php echo getBaseUrl(); ?>assets/css/style.css">
</head>
<body>
    <div class="login-page">
        <div class="login-container">
            <div class="login-box">
                <div class="login-header">
                    <h1>📚 Attendance System</h1>
                    <p>QR Code Based Student Attendance</p>
                </div>

                <p style="text-align: center; color: #666; margin-bottom: 20px;">
                    Please login to continue
                </p>

                <div class="action-buttons" style="flex-direction: column; gap: 10px;">
                    <a href="login.php" class="btn-primary" style="text-align: center; width: 100%;">Login</a>
                </div>

                <div class="login-info" style="margin-top: 30px;">
                    <h3>System Features</h3>
                    <ul style="list-style: none; padding: 0;">
                        <li style="padding: 8px 0; border-bottom: 1px solid #ddd;">✓ QR Code Based Attendance</li>
                        <li style="padding: 8px 0; border-bottom: 1px solid #ddd;">✓ Real-time Attendance Tracking</li>
                        <li style="padding: 8px 0; border-bottom: 1px solid #ddd;">✓ PDF Reports</li>
                        <li style="padding: 8px 0; border-bottom: 1px solid #ddd;">✓ Student Enrollment Management</li>
                        <li style="padding: 8px 0;">✓ Absence Warnings</li>
                    </ul>
                </div>
            </div>
        </div>
    </div>

    <script src="<?php echo getBaseUrl(); ?>assets/js/main.js"></script>
</body>
</html>
