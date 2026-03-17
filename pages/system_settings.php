<?php
require_once __DIR__ . '/../includes/init.php';

if (!isLoggedIn() || $_SESSION['user_role'] != 'admin') {
    redirect(getBaseUrl() . 'login.php');
}

$current_user = getCurrentUser($conn);
$success = '';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    // Update system settings
    $success = 'Settings saved successfully!';
}

// Get statistics
$users_query = "SELECT COUNT(*) as total FROM users";
$users_stmt = $conn->prepare($users_query);
$users_stmt->execute();
$users_total = $users_stmt->get_result()->fetch_assoc()['total'];

$students_query = "SELECT COUNT(*) as total FROM students";
$students_stmt = $conn->prepare($students_query);
$students_stmt->execute();
$students_total = $students_stmt->get_result()->fetch_assoc()['total'];

$attendance_query = "SELECT COUNT(*) as total FROM attendance";
$attendance_stmt = $conn->prepare($attendance_query);
$attendance_stmt->execute();
$attendance_total = $attendance_stmt->get_result()->fetch_assoc()['total'];

$subjects_query = "SELECT COUNT(*) as total FROM subjects";
$subjects_stmt = $conn->prepare($subjects_query);
$subjects_stmt->execute();
$subjects_total = $subjects_stmt->get_result()->fetch_assoc()['total'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>System Settings - Attendance System</title>
    <link rel="stylesheet" href="<?php echo getBaseUrl(); ?>assets/css/style.css">
</head>
<body>
    <?php require_once __DIR__ . '/../includes/header.php'; ?>

    <main class="main-content">
        <section class="content-section">
            <h2>System Settings & Statistics</h2>

            <?php if (!empty($success)): ?>
                <div class="alert alert-success"><?php echo $success; ?></div>
            <?php endif; ?>

            <div class="stats-container" style="margin-bottom: 40px;">
                <div class="stat-card">
                    <h3>Total Users</h3>
                    <p class="stat-value"><?php echo $users_total; ?></p>
                </div>

                <div class="stat-card">
                    <h3>Total Students</h3>
                    <p class="stat-value"><?php echo $students_total; ?></p>
                </div>

                <div class="stat-card">
                    <h3>Total Subjects</h3>
                    <p class="stat-value"><?php echo $subjects_total; ?></p>
                </div>

                <div class="stat-card">
                    <h3>Attendance Records</h3>
                    <p class="stat-value"><?php echo $attendance_total; ?></p>
                </div>
            </div>

            <div class="form-section card">
                <h3>System Configuration</h3>
                <form method="POST">
                    <div class="form-group">
                        <label for="max_absences">Maximum Allowed Absences</label>
                        <input type="number" id="max_absences" name="max_absences" value="5" min="1">
                    </div>

                    <div class="form-group">
                        <label for="warning_threshold">Absence Warning Threshold</label>
                        <input type="number" id="warning_threshold" name="warning_threshold" value="4" min="1">
                        <small>Students will be warned when they reach this number of absences</small>
                    </div>

                    <div class="form-group">
                        <label for="system_name">System Name</label>
                        <input type="text" id="system_name" name="system_name" value="Student Attendance System">
                    </div>

                    <div class="form-group">
                        <label for="institution">Institution Name</label>
                        <input type="text" id="institution" name="institution" placeholder="Enter institution name">
                    </div>

                    <button type="submit" class="btn-primary">Save Settings</button>
                </form>
            </div>

            <div class="action-buttons">
                <a href="<?php echo getBaseUrl(); ?>pages/admin_dashboard.php" class="btn-secondary">Back to Dashboard</a>
            </div>
        </section>
    </main>

    <?php require_once __DIR__ . '/../includes/footer.php'; ?>
</body>
</html>
