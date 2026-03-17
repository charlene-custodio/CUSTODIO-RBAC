<?php
if (session_status() == PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';

$current_user = getCurrentUser($conn);
$current_path = basename($_SERVER['PHP_SELF']);

function isActivePage($pages) {
    global $current_path;
    if (is_array($pages)) {
        return in_array($current_path, $pages) ? 'active' : '';
    }
    return $current_path === $pages ? 'active' : '';
}
?>
<?php if (isLoggedIn()): ?>
    <aside class="sidebar" id="appSidebar">
        <div class="sidebar-header">
            <h1 class="logo">📚 Marcado: Student Attendance Tracker</h1>
        </div>

        <div class="user-profile">
            <span class="user-avatar">👤</span>
            <div class="user-details">
                <h3><?php echo htmlspecialchars($current_user['first_name']); ?></h3>
                <p><?php echo ucfirst($current_user['role']); ?></p>
            </div>
        </div>

        <nav class="sidebar-nav">
            <ul class="nav-menu">
                <?php if ($current_user['role'] == 'admin'): ?>
                    <li><a class="nav-link <?php echo isActivePage('admin_dashboard.php'); ?>" href="<?php echo getBaseUrl(); ?>pages/admin_dashboard.php"><span class="icon">📊</span>Dashboard</a></li>
                    <li><a class="nav-link <?php echo isActivePage(['manage_users.php', 'enroll_student.php']); ?>" href="<?php echo getBaseUrl(); ?>pages/manage_users.php"><span class="icon">👥</span>Users</a></li>
                    <li><a class="nav-link <?php echo isActivePage('manage_subjects.php'); ?>" href="<?php echo getBaseUrl(); ?>pages/manage_subjects.php"><span class="icon">📖</span>Subjects</a></li>
                    <li><a class="nav-link <?php echo isActivePage('manage_classes.php'); ?>" href="<?php echo getBaseUrl(); ?>pages/manage_classes.php"><span class="icon">🏫</span>Classes</a></li>
                    <li><a class="nav-link <?php echo isActivePage('view_attendance.php'); ?>" href="<?php echo getBaseUrl(); ?>pages/view_attendance.php"><span class="icon">✅</span>Attendance</a></li>
                    <li><a class="nav-link <?php echo isActivePage('generate_report.php'); ?>" href="<?php echo getBaseUrl(); ?>pages/generate_report.php"><span class="icon">📄</span>Reports</a></li>
                    <li><a class="nav-link <?php echo isActivePage('permission_authorization.php'); ?>" href="<?php echo getBaseUrl(); ?>pages/permission_authorization.php"><span class="icon">🛡️</span>Permissions</a></li>
                    <li><a class="nav-link <?php echo isActivePage('system_settings.php'); ?>" href="<?php echo getBaseUrl(); ?>pages/system_settings.php"><span class="icon">⚙️</span>Settings</a></li>
                <?php elseif ($current_user['role'] == 'instructor'): ?>
                    <?php if (hasModuleAccess($conn, 'instructor', 'dashboard', (int)$current_user['user_id'])): ?>
                        <li><a class="nav-link <?php echo isActivePage('instructor_dashboard.php'); ?>" href="<?php echo getBaseUrl(); ?>pages/instructor_dashboard.php"><span class="icon">📊</span>Dashboard</a></li>
                    <?php endif; ?>
                    <?php if (hasModuleAccess($conn, 'instructor', 'attendance', (int)$current_user['user_id'])): ?>
                        <li><a class="nav-link <?php echo isActivePage(['mark_attendance.php', 'scan_qrcode.php']); ?>" href="<?php echo getBaseUrl(); ?>pages/mark_attendance.php"><span class="icon">📝</span>Attendance</a></li>
                    <?php endif; ?>
                    <?php if (hasModuleAccess($conn, 'instructor', 'reports', (int)$current_user['user_id'])): ?>
                        <li><a class="nav-link <?php echo isActivePage('generate_report.php'); ?>" href="<?php echo getBaseUrl(); ?>pages/generate_report.php"><span class="icon">📄</span>Reports</a></li>
                    <?php endif; ?>
                    <?php if (hasModuleAccess($conn, 'instructor', 'qr_scanner', (int)$current_user['user_id'])): ?>
                        <li><a class="nav-link <?php echo isActivePage('scan_qrcode.php'); ?>" href="<?php echo getBaseUrl(); ?>pages/scan_qrcode.php"><span class="icon">🔎</span>QR Scanner</a></li>
                    <?php endif; ?>
                    <?php if (hasModuleAccess($conn, 'instructor', 'subjects', (int)$current_user['user_id'])): ?>
                        <li><a class="nav-link <?php echo isActivePage('manage_subjects.php'); ?>" href="<?php echo getBaseUrl(); ?>pages/manage_subjects.php"><span class="icon">📖</span>Subjects</a></li>
                    <?php endif; ?>
                    <?php if (hasModuleAccess($conn, 'instructor', 'schedules', (int)$current_user['user_id'])): ?>
                        <li><a class="nav-link <?php echo isActivePage('manage_classes.php'); ?>" href="<?php echo getBaseUrl(); ?>pages/manage_classes.php"><span class="icon">🏫</span>Schedules</a></li>
                    <?php endif; ?>
                    <?php if (hasModuleAccess($conn, 'instructor', 'user_management', (int)$current_user['user_id'])): ?>
                        <li><a class="nav-link <?php echo isActivePage('manage_users.php'); ?>" href="<?php echo getBaseUrl(); ?>pages/manage_users.php"><span class="icon">👥</span>User Management</a></li>
                    <?php endif; ?>
                    <li><a class="nav-link <?php echo isActivePage('instructor_account.php'); ?>" href="<?php echo getBaseUrl(); ?>pages/instructor_account.php"><span class="icon">🔐</span>My Account</a></li>
                <?php elseif ($current_user['role'] == 'student'): ?>
                    <?php if (hasModuleAccess($conn, 'student', 'dashboard', (int)$current_user['user_id'])): ?>
                        <li><a class="nav-link <?php echo isActivePage('student_dashboard.php'); ?>" href="<?php echo getBaseUrl(); ?>pages/student_dashboard.php"><span class="icon">📊</span>Dashboard</a></li>
                    <?php endif; ?>
                    <?php if (hasModuleAccess($conn, 'student', 'my_qr_code', (int)$current_user['user_id'])): ?>
                        <li><a class="nav-link <?php echo isActivePage('student_qrcode.php'); ?>" href="<?php echo getBaseUrl(); ?>pages/student_qrcode.php"><span class="icon">🔐</span>My QR Code</a></li>
                    <?php endif; ?>
                    <?php if (hasModuleAccess($conn, 'student', 'my_attendance', (int)$current_user['user_id'])): ?>
                        <li><a class="nav-link <?php echo isActivePage('student_attendance.php'); ?>" href="<?php echo getBaseUrl(); ?>pages/student_attendance.php"><span class="icon">📅</span>My Attendance</a></li>
                    <?php endif; ?>
                    <?php if (hasModuleAccess($conn, 'student', 'reports', (int)$current_user['user_id'])): ?>
                        <li><a class="nav-link <?php echo isActivePage('generate_report.php'); ?>" href="<?php echo getBaseUrl(); ?>pages/generate_report.php"><span class="icon">📄</span>Reports</a></li>
                    <?php endif; ?>
                <?php endif; ?>
            </ul>
        </nav>

        <div class="sidebar-footer">
            <a class="nav-link logout-link" href="<?php echo getBaseUrl(); ?>logout.php"><span class="icon">🚪</span>Logout</a>
        </div>
    </aside>

    <div class="main-wrapper">
        <div class="container">
            <button type="button" class="sidebar-toggle floating-sidebar-toggle" aria-label="Toggle sidebar" onclick="toggleSidebar()">☰</button>
<?php endif; ?>
