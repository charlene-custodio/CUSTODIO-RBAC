<?php
require_once __DIR__ . '/../includes/init.php';

if (!isLoggedIn()) {
    redirect(getBaseUrl() . 'login.php');
}

$current_user = getCurrentUser($conn);
$role = $current_user['role'];
$module_key = sanitize($_GET['module'] ?? '');
$definitions = $role === 'instructor'
    ? getInstructorModuleDefinitions()
    : ($role === 'student' ? getStudentModuleDefinitions() : []);

if (!isset($definitions[$module_key])) {
    redirect(getBaseUrl() . 'pages/' . ($role === 'instructor' ? 'instructor_dashboard.php' : 'student_dashboard.php'));
}

if (!in_array($role, ['instructor', 'student'], true) || !hasModuleAccess($conn, $role, $module_key, (int)$current_user['user_id'])) {
    redirect(getBaseUrl() . 'pages/' . ($role === 'instructor' ? 'instructor_dashboard.php' : 'student_dashboard.php') . '?error=' . urlencode('This module is currently disabled by admin.'));
}

$module_name = $definitions[$module_key]['name'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($module_name); ?> - Demo</title>
    <link rel="stylesheet" href="<?php echo getBaseUrl(); ?>assets/css/style.css">
</head>
<body>
<?php require_once __DIR__ . '/../includes/header.php'; ?>

<main class="main-content">
    <section class="content-section">
        <h2><?php echo htmlspecialchars($module_name); ?> (Demo)</h2>
        <p class="instruction-text">This demo module is visible for presentation because it is checked in Permission Authorization.</p>

        <div class="action-buttons">
            <a href="<?php echo getBaseUrl(); ?>pages/<?php echo $role === 'instructor' ? 'instructor_dashboard.php' : 'student_dashboard.php'; ?>" class="btn-secondary">Back to Dashboard</a>
        </div>
    </section>
</main>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
</body>
</html>
