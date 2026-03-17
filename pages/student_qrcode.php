<?php
require_once __DIR__ . '/../includes/init.php';

if (!isLoggedIn() || $_SESSION['user_role'] != 'student') {
    redirect(getBaseUrl() . 'login.php');
}

$current_user = getCurrentUser($conn);
$student = getStudentByUserId($conn, $current_user['user_id']);
$student_id = $student['student_id'];

// Get QR code data
$qr_query = "SELECT * FROM qr_codes WHERE student_id = ?";
$qr_stmt = $conn->prepare($qr_query);
$qr_stmt->bind_param("i", $student_id);
$qr_stmt->execute();
$qr_result = $qr_stmt->get_result();
$qr_code = null;

if ($qr_result->num_rows > 0) {
    $qr_code = $qr_result->fetch_assoc();
} else {
    // Generate QR code for student
    $qr_data = "STUDENT-" . $student['student_number'] . "-" . time();
    $qr_image_path = "qrcodes/" . $student_id . ".png";
    
    // Insert into database
    $insert_query = "INSERT INTO qr_codes (student_id, qr_code_data, qr_image_path) VALUES (?, ?, ?)";
    $insert_stmt = $conn->prepare($insert_query);
    $insert_stmt->bind_param("iss", $student_id, $qr_data, $qr_image_path);
    $insert_stmt->execute();
    
    $qr_code = array(
        'student_id' => $student_id,
        'qr_code_data' => $qr_data,
        'qr_image_path' => $qr_image_path
    );
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My QR Code - Attendance System</title>
    <link rel="stylesheet" href="<?php echo getBaseUrl(); ?>assets/css/style.css">
</head>
<body>
    <?php require_once __DIR__ . '/../includes/header.php'; ?>

    <main class="main-content">
        <section class="content-section">
            <h2>My QR Code</h2>
            <p class="instruction-text">Show this QR code to your instructor to mark your attendance.</p>

            <div class="qrcode-container">
                <div class="qrcode-box">
                    <!-- Generate QR code dynamically -->
                    <div id="qrcode" style="text-align: center; padding: 20px; background: white; border-radius: 8px;"></div>
                    <p class="qr-info">Student ID: <?php echo htmlspecialchars($student['student_number']); ?></p>
                    <p class="qr-info">Name: <?php echo htmlspecialchars($current_user['first_name'] . ' ' . $current_user['last_name']); ?></p>
                </div>
            </div>

            <div class="action-buttons">
                <button onclick="window.print()" class="btn-primary">Print QR Code</button>
                <a href="<?php echo getBaseUrl(); ?>pages/student_dashboard.php" class="btn-secondary">Back to Dashboard</a>
            </div>
        </section>
    </main>

    <?php require_once __DIR__ . '/../includes/footer.php'; ?>

    <!-- QR Code Library -->
    <script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
    <script>
        // Generate QR code
        let qrcode = new QRCode(document.getElementById('qrcode'), {
            text: "<?php echo htmlspecialchars($qr_code['qr_code_data']); ?>",
            width: 256,
            height: 256,
            colorDark: "#000000",
            colorLight: "#ffffff",
            correctLevel: QRCode.CorrectLevel.H
        });
    </script>
</body>
</html>
