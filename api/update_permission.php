<?php
require_once __DIR__ . '/../includes/init.php';

header('Content-Type: application/json');

if (!isLoggedIn() || $_SESSION['user_role'] !== 'admin') {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit();
}

$module_key = sanitize($_POST['module_key'] ?? '');
$role = sanitize($_POST['role'] ?? '');
$is_enabled_raw = $_POST['is_enabled'] ?? null;
$is_enabled = ((string)$is_enabled_raw === '1');

if (empty($module_key) || empty($role)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Invalid permission payload']);
    exit();
}

$definitions = [];
if ($role === 'instructor') {
    $definitions = getInstructorModuleDefinitions();
} elseif ($role === 'student') {
    $definitions = getStudentModuleDefinitions();
} else {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Invalid role']);
    exit();
}

if (!setRoleModulePermission($conn, $role, $module_key, $is_enabled, $definitions)) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Failed to update permission']);
    exit();
}

echo json_encode([
    'success' => true,
    'module_key' => $module_key,
    'role' => $role,
    'is_enabled' => $is_enabled,
]);
