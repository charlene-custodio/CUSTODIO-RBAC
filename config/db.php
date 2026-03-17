<?php
// Database Configuration
define('DB_HOST', 'localhost');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_NAME', 'attendance_system');
define('STUDENT_ID_ENCRYPTION_KEY', 'custodio-rbac-student-id-key-2026');
define('APP_TIMEZONE', 'Asia/Manila');
define('ATTENDANCE_ENFORCE_TODAY_ONLY', true);

if (function_exists('date_default_timezone_set')) {
    date_default_timezone_set(APP_TIMEZONE);
}

// Create connection
$conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);

// Check connection
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// Set charset to UTF-8
$conn->set_charset("utf8");

// Encrypt plain value (AES-256-CBC)
function encryptValue($plainText) {
    $cipher = 'AES-256-CBC';
    $ivLength = openssl_cipher_iv_length($cipher);
    $iv = random_bytes($ivLength);
    $encrypted = openssl_encrypt($plainText, $cipher, STUDENT_ID_ENCRYPTION_KEY, 0, $iv);
    if ($encrypted === false) {
        return null;
    }
    return base64_encode($iv . $encrypted);
}

// Decrypt previously encrypted value
function decryptValue($encodedValue) {
    $cipher = 'AES-256-CBC';
    $ivLength = openssl_cipher_iv_length($cipher);
    $decoded = base64_decode($encodedValue, true);
    if ($decoded === false || strlen($decoded) <= $ivLength) {
        return null;
    }

    $iv = substr($decoded, 0, $ivLength);
    $encrypted = substr($decoded, $ivLength);
    $decrypted = openssl_decrypt($encrypted, $cipher, STUDENT_ID_ENCRYPTION_KEY, 0, $iv);

    return $decrypted === false ? null : $decrypted;
}

// Ensure approval column exists for student account workflow
$approval_column_check = $conn->query("SHOW COLUMNS FROM users LIKE 'is_approved'");
if ($approval_column_check && $approval_column_check->num_rows === 0) {
    $conn->query("ALTER TABLE users ADD COLUMN is_approved TINYINT(1) NOT NULL DEFAULT 1 AFTER role");
}

// Ensure encrypted student ID column exists
$encrypted_student_id_column_check = $conn->query("SHOW COLUMNS FROM students LIKE 'student_id_encrypted'");
if ($encrypted_student_id_column_check && $encrypted_student_id_column_check->num_rows === 0) {
    $conn->query("ALTER TABLE students ADD COLUMN student_id_encrypted TEXT NULL AFTER student_number");
}

$schedule_end_time_column_check = $conn->query("SHOW COLUMNS FROM classes LIKE 'schedule_end_time'");
if ($schedule_end_time_column_check && $schedule_end_time_column_check->num_rows === 0) {
    $conn->query("ALTER TABLE classes ADD COLUMN schedule_end_time TIME NULL AFTER schedule_time");
}

$conn->query("UPDATE classes
              SET schedule_end_time = ADDTIME(schedule_time, '01:00:00')
              WHERE schedule_time IS NOT NULL
                AND (schedule_end_time IS NULL OR schedule_end_time = '00:00:00')");

// Backfill encrypted student IDs for existing student rows
$students_backfill_query = "SELECT student_id, student_number FROM students WHERE student_id_encrypted IS NULL OR student_id_encrypted = ''";
$students_backfill_result = $conn->query($students_backfill_query);
if ($students_backfill_result) {
    while ($student_row = $students_backfill_result->fetch_assoc()) {
        $encrypted_student_id = encryptValue($student_row['student_number']);
        if (!empty($encrypted_student_id)) {
            $update_student_query = "UPDATE students SET student_id_encrypted = ? WHERE student_id = ?";
            $update_student_stmt = $conn->prepare($update_student_query);
            $student_pk = (int)$student_row['student_id'];
            $update_student_stmt->bind_param("si", $encrypted_student_id, $student_pk);
            $update_student_stmt->execute();
        }
    }
}

// Ensure module permissions table exists
$conn->query("CREATE TABLE IF NOT EXISTS module_permissions (
    permission_id INT AUTO_INCREMENT PRIMARY KEY,
    module_key VARCHAR(100) NOT NULL,
    role ENUM('instructor', 'student') NOT NULL,
    is_enabled TINYINT(1) NOT NULL DEFAULT 1,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_module_role (module_key, role)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

// Ensure specific instructor override table exists
$conn->query("CREATE TABLE IF NOT EXISTS instructor_module_overrides (
    override_id INT AUTO_INCREMENT PRIMARY KEY,
    instructor_id INT NOT NULL,
    module_key VARCHAR(100) NOT NULL,
    is_enabled TINYINT(1) NOT NULL DEFAULT 1,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_instructor_module (instructor_id, module_key),
    FOREIGN KEY (instructor_id) REFERENCES users(user_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

// Seed default module permissions (enabled by default)
$default_permission_rows = [
    ['dashboard', 'instructor', 1],
    ['user_management', 'instructor', 0],
    ['subjects', 'instructor', 0],
    ['schedules', 'instructor', 0],
    ['qr_scanner', 'instructor', 1],
    ['attendance', 'instructor', 1],
    ['reports', 'instructor', 1],
    ['dashboard', 'student', 1],
    ['my_qr_code', 'student', 1],
    ['my_attendance', 'student', 1],
    ['reports', 'student', 0],
];

foreach ($default_permission_rows as $permission_row) {
    $module_key = $permission_row[0];
    $role_key = $permission_row[1];
    $default_enabled = (int)$permission_row[2];

    $existing_permission_query = "SELECT permission_id FROM module_permissions WHERE module_key = ? AND role = ? LIMIT 1";
    $existing_permission_stmt = $conn->prepare($existing_permission_query);
    $existing_permission_stmt->bind_param("ss", $module_key, $role_key);
    $existing_permission_stmt->execute();

    if ($existing_permission_stmt->get_result()->num_rows === 0) {
        $seed_permission_query = "INSERT INTO module_permissions (module_key, role, is_enabled) VALUES (?, ?, ?)";
        $seed_permission_stmt = $conn->prepare($seed_permission_query);
        $seed_permission_stmt->bind_param("ssi", $module_key, $role_key, $default_enabled);
        $seed_permission_stmt->execute();
    }
}

$conn->query("DELETE FROM module_permissions WHERE module_key = 'student_approvals'");
$conn->query("DELETE FROM instructor_module_overrides WHERE module_key = 'student_approvals'");

// Function to sanitize input
function sanitize($input) {
    return htmlspecialchars(trim($input), ENT_QUOTES, 'UTF-8');
}

// Function to check if user is logged in
function isLoggedIn() {
    return isset($_SESSION['user_id']) && isset($_SESSION['user_role']);
}

// Function to get user role
function getUserRole() {
    return isset($_SESSION['user_role']) ? $_SESSION['user_role'] : null;
}

// Function to check user permissions
function checkPermission($role) {
    if (!isLoggedIn()) {
        header('Location: login.php');
        exit();
    }
    
    if ($_SESSION['user_role'] != $role && $_SESSION['user_role'] != 'admin') {
        header('Location: unauthorized.php');
        exit();
    }
}

// Function to redirect
function redirect($url) {
    header("Location: " . $url);
    exit();
}
?>
