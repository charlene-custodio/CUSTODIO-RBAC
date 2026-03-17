<?php
// Function to get base URL
function getBaseUrl() {
    $protocol = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https://' : 'http://';
    $host = $_SERVER['HTTP_HOST'];
    $script = $_SERVER['SCRIPT_NAME'];
    
    $path_parts = explode('/', $script);
    $project_index = array_search('CUSTODIO-RBAC', $path_parts);
    
    if ($project_index !== false) {
        $base_path = implode('/', array_slice($path_parts, 0, $project_index + 1));
        return $protocol . $host . $base_path . '/';
    }
    
    // Fallback
    $script = dirname($script);
    return $protocol . $host . $script . '/';
}

// Include initialization files
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/functions.php';

if (session_status() == PHP_SESSION_NONE) {
    session_start();
}

// Enforce dynamic module permissions for instructor/student routes
if (isset($_SESSION['user_role'])) {
    $current_role = $_SESSION['user_role'];
    $current_page = basename($_SERVER['PHP_SELF'] ?? '');

    $page_module_map = [
        'instructor_dashboard.php' => 'dashboard',
        'mark_attendance.php' => 'attendance',
        'scan_qrcode.php' => 'qr_scanner',
        'view_attendance.php' => 'attendance',
        'generate_report.php' => 'reports',
        'manage_subjects.php' => 'subjects',
        'manage_classes.php' => 'schedules',
        'manage_users.php' => 'user_management',

        'student_dashboard.php' => 'dashboard',
        'student_qrcode.php' => 'my_qr_code',
        'student_attendance.php' => 'my_attendance',
    ];

    if (isset($page_module_map[$current_page])) {
        $required_module = $page_module_map[$current_page];

        if ($current_role === 'instructor' || $current_role === 'student') {
            if (!hasModuleAccess($conn, $current_role, $required_module, (int) ($_SESSION['user_id'] ?? 0))) {
                $fallback = $current_role === 'instructor'
                    ? getBaseUrl() . 'pages/instructor_dashboard.php'
                    : getBaseUrl() . 'pages/student_dashboard.php';
                redirect($fallback . '?error=' . urlencode('This module is currently disabled by admin.'));
            }
        }
    }
}
?>
