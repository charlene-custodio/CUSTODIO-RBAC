<?php
require_once __DIR__ . '/../includes/init.php';

if (!isLoggedIn() || $_SESSION['user_role'] != 'student') {
    die('Unauthorized');
}

if (!hasModuleAccess($conn, 'student', 'my_qr_code', (int)$_SESSION['user_id'])) {
    die('Unauthorized');
}

$current_user = getCurrentUser($conn);
$student = getStudentByUserId($conn, $current_user['user_id']);

// Get QR code or generate one
$qr_query = "SELECT * FROM qr_codes WHERE student_id = ?";
$qr_stmt = $conn->prepare($qr_query);
$qr_stmt->bind_param("i", $student['student_id']);
$qr_stmt->execute();
$qr_result = $qr_stmt->get_result();

if ($qr_result->num_rows > 0) {
    $qr_code = $qr_result->fetch_assoc();
} else {
    // Generate new QR code
    $qr_data = "STUDENT-" . $student['student_number'] . "-" . time();
    
    $insert_query = "INSERT INTO qr_codes (student_id, qr_code_data) VALUES (?, ?)";
    $insert_stmt = $conn->prepare($insert_query);
    $insert_stmt->bind_param("is", $student['student_id'], $qr_data);
    $insert_stmt->execute();
    
    $qr_code = array(
        'student_id' => $student['student_id'],
        'qr_code_data' => $qr_data
    );
}

header('Content-Type: application/json');
echo json_encode($qr_code);
?>
