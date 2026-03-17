<?php
require_once __DIR__ . '/../includes/init.php';

if (!isLoggedIn() || $_SESSION['user_role'] != 'instructor') {
    die(json_encode(['success' => false, 'message' => 'Unauthorized']));
}

$current_user = getCurrentUser($conn);

if (!hasModuleAccess($conn, 'instructor', 'qr_scanner', (int)$current_user['user_id'])) {
    die(json_encode(['success' => false, 'message' => 'This module is disabled by admin']));
}

$student_id = $_POST['student_id'] ?? '';
$class_id = $_POST['class_id'] ?? '';
$attendance_date = $_POST['attendance_date'] ?? date('Y-m-d');

if (empty($student_id) || empty($class_id)) {
    die(json_encode(['success' => false, 'message' => 'Missing parameters']));
}

if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $attendance_date)) {
    die(json_encode(['success' => false, 'message' => 'Invalid attendance date']));
}

$max_absences = 5;

// Verify instructor owns this class
$verify_query = "SELECT class_id FROM classes WHERE class_id = ? AND instructor_id = ?";
$verify_stmt = $conn->prepare($verify_query);
$verify_stmt->bind_param("ii", $class_id, $current_user['user_id']);
$verify_stmt->execute();

if ($verify_stmt->get_result()->num_rows == 0) {
    die(json_encode(['success' => false, 'message' => 'Unauthorized']));
}

$student_id_int = (int)$student_id;
$class_id_int = (int)$class_id;

$window_check = getClassAttendanceWindowStatus($conn, $class_id_int, $attendance_date);
if (!$window_check['allowed']) {
    die(json_encode([
        'success' => false,
        'message' => $window_check['message']
    ]));
}

$absence_count = getAbsenceCount($conn, $student_id_int, $class_id_int);

if ($absence_count >= $max_absences) {
    if ($absence_count == $max_absences) {
        die(json_encode([
            'success' => false,
            'message' => 'Maximum absences reached (5). You can no longer attend via QR. Please talk to your instructor first.'
        ]));
    }

    die(json_encode([
        'success' => false,
        'message' => 'You have exceeded the maximum absences (5). Please talk to your instructor.'
    ]));
}

// Mark attendance as present (scanned via QR code)
if (markAttendance($conn, $class_id_int, $student_id_int, 'present', $current_user['user_id'], $attendance_date)) {
    echo json_encode(['success' => true, 'message' => 'Attendance marked successfully']);
} else {
    echo json_encode(['success' => false, 'message' => 'Error marking attendance']);
}
?>
