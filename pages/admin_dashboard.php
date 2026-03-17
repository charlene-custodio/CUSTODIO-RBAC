<?php
require_once __DIR__ . '/../includes/init.php';

if (!isLoggedIn() || $_SESSION['user_role'] != 'admin') {
    redirect(getBaseUrl() . 'login.php');
}

$current_user = getCurrentUser($conn);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard - Attendance System</title>
    <link rel="stylesheet" href="<?php echo getBaseUrl(); ?>assets/css/style.css">
</head>
<body>
    <?php require_once __DIR__ . '/../includes/header.php'; ?>

    <main class="main-content">
        <section class="dashboard">
            <h2>Admin Dashboard</h2>
            
            <div class="dashboard-grid">
                <div class="dashboard-card">
                    <h3>👥 User Management</h3>
                    <p>Create and manage user accounts</p>
                    <a href="<?php echo getBaseUrl(); ?>pages/manage_users.php" class="btn-primary">Manage Users</a>
                </div>

                <div class="dashboard-card">
                    <h3>📖 Subject Management</h3>
                    <p>Add and manage subjects/courses</p>
                    <a href="<?php echo getBaseUrl(); ?>pages/manage_subjects.php" class="btn-primary">Manage Subjects</a>
                </div>

                <div class="dashboard-card">
                    <h3>📅 Class Management</h3>
                    <p>Manage class schedules and enrollments</p>
                    <a href="<?php echo getBaseUrl(); ?>pages/manage_classes.php" class="btn-primary">Manage Classes</a>
                </div>

                <div class="dashboard-card">
                    <h3>📊 View Attendance</h3>
                    <p>View and manage attendance records</p>
                    <a href="<?php echo getBaseUrl(); ?>pages/view_attendance.php" class="btn-primary">View Attendance</a>
                </div>

                <div class="dashboard-card">
                    <h3>📄 Generate Reports</h3>
                    <p>Generate attendance reports (PDF)</p>
                    <a href="<?php echo getBaseUrl(); ?>pages/generate_report.php" class="btn-primary">Generate Report</a>
                </div>

                <div class="dashboard-card">
                    <h3>⚙️ System Settings</h3>
                    <p>Configure system settings</p>
                    <a href="<?php echo getBaseUrl(); ?>pages/system_settings.php" class="btn-primary">Settings</a>
                </div>
            </div>
        </section>
    </main>

    <?php require_once __DIR__ . '/../includes/footer.php'; ?>
</body>
</html>
