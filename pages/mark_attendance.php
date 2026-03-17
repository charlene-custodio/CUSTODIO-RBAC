<?php
require_once __DIR__ . '/../includes/init.php';

if (!isLoggedIn() || $_SESSION['user_role'] != 'instructor') {
    redirect(getBaseUrl() . 'login.php');
}

$current_user = getCurrentUser($conn);
$instructor_id = $current_user['user_id'];

$selected_date = $_POST['attendance_date'] ?? ($_GET['attendance_date'] ?? date('Y-m-d'));
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $selected_date)) {
    $selected_date = date('Y-m-d');
}

// Get selected class
$class_id = $_GET['class_id'] ?? '';
if (empty($class_id)) {
    $classes_result = getInstructorClasses($conn, $instructor_id);
    $class_id = '';
    if ($classes_result->num_rows > 0) {
        $first_class = $classes_result->fetch_assoc();
        $class_id = $first_class['class_id'];
    }
}

// Handle attendance marking
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $student_id = $_POST['student_id'] ?? '';
    $status = $_POST['status'] ?? '';
    $selected_date = $_POST['attendance_date'] ?? $selected_date;
    
    if (!empty($student_id) && !empty($status) && !empty($class_id)) {
        $window_check = getClassAttendanceWindowStatus($conn, (int)$class_id, $selected_date);
        if (!$window_check['allowed']) {
            $error_message = $window_check['message'];
        } elseif (markAttendance($conn, $class_id, $student_id, $status, $instructor_id, $selected_date)) {
            $success_message = "Attendance marked successfully!";
        } else {
            $error_message = "Unable to mark attendance.";
        }
    }
}

// Get class details
$class_query = "SELECT c.*, s.subject_name
                FROM classes c
                JOIN subjects s ON c.subject_id = s.subject_id
                WHERE c.class_id = ? AND c.instructor_id = ?";
$class_stmt = $conn->prepare($class_query);
$class_stmt->bind_param("ii", $class_id, $instructor_id);
$class_stmt->execute();
$class_result = $class_stmt->get_result();
$class_data = $class_result->fetch_assoc();

// Get students in class for selected date
$students_result = getClassStudents($conn, $class_id, $selected_date);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Mark Attendance - Attendance System</title>
    <link rel="stylesheet" href="<?php echo getBaseUrl(); ?>assets/css/style.css">
</head>
<body>
    <?php require_once __DIR__ . '/../includes/header.php'; ?>

    <main class="main-content">
        <section class="content-section">
            <h2>Mark Attendance</h2>

            <?php if (isset($success_message)): ?>
                <div class="alert alert-success"><?php echo $success_message; ?></div>
            <?php endif; ?>
            <?php if (isset($error_message)): ?>
                <div class="alert alert-error"><?php echo htmlspecialchars($error_message); ?></div>
            <?php endif; ?>

            <div class="form-section">
                <label for="class_select">Select Class:</label>
                <form method="GET" id="class_form">
                    <div style="display: flex; gap: 12px; align-items: end; margin-top: 8px; flex-wrap: wrap;">
                        <div>
                            <select id="class_select" name="class_id" onchange="document.getElementById('class_form').submit();">
                                <?php
                                $classes_result = getInstructorClasses($conn, $instructor_id);
                                while ($class = $classes_result->fetch_assoc()):
                                ?>
                                    <option value="<?php echo $class['class_id']; ?>" <?php echo ($class['class_id'] == $class_id) ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($class['subject_name']); ?> - <?php echo htmlspecialchars($class['schedule_day']); ?>
                                    </option>
                                <?php endwhile; ?>
                            </select>
                        </div>
                        <div>
                            <label for="attendance_date" style="display:block; margin-bottom:6px; font-size: 13px; color:#b0b0b0;">Attendance Date</label>
                            <input type="date" id="attendance_date" name="attendance_date" value="<?php echo htmlspecialchars($selected_date); ?>" onchange="document.getElementById('class_form').submit();">
                        </div>
                    </div>
                </form>
            </div>

            <?php if ($class_data): ?>
                <div class="class-info">
                    <h3><?php echo htmlspecialchars($class_data['subject_name']); ?></h3>
                    <p><strong>Date:</strong> <?php echo date('F d, Y', strtotime($selected_date)); ?></p>
                    <p><strong>Schedule:</strong> <?php echo htmlspecialchars($class_data['schedule_day']); ?> <?php echo htmlspecialchars($class_data['schedule_time']); ?> - <?php echo htmlspecialchars($class_data['schedule_end_time']); ?></p>
                </div>

                <div class="attendance-table">
                    <table>
                        <thead>
                            <tr>
                                <th>Student ID</th>
                                <th>Name</th>
                                <th>Status</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php while ($student = $students_result->fetch_assoc()): ?>
                                <tr>
                                    <td><?php echo htmlspecialchars($student['student_number']); ?></td>
                                    <td><?php echo htmlspecialchars($student['first_name'] . ' ' . $student['last_name']); ?></td>
                                    <td>
                                        <span class="status-badge status-<?php echo $student['attendance_status']; ?>">
                                            <?php echo ucfirst($student['attendance_status']); ?>
                                        </span>
                                    </td>
                                    <td>
                                        <form method="POST" class="inline-form">
                                            <input type="hidden" name="student_id" value="<?php echo $student['student_id']; ?>">
                                            <input type="hidden" name="attendance_date" value="<?php echo htmlspecialchars($selected_date); ?>">
                                            <select name="status" required>
                                                <option value="">Select Status</option>
                                                <option value="present" <?php echo ($student['attendance_status'] == 'present') ? 'selected' : ''; ?>>Present</option>
                                                <option value="late" <?php echo ($student['attendance_status'] == 'late') ? 'selected' : ''; ?>>Late</option>
                                                <option value="absent" <?php echo ($student['attendance_status'] == 'absent') ? 'selected' : ''; ?>>Absent</option>
                                            </select>
                                            <button type="submit" class="btn-small">Update</button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endwhile; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <p class="no-data">No class selected or class not found.</p>
            <?php endif; ?>
        </section>
    </main>

    <?php require_once __DIR__ . '/../includes/footer.php'; ?>
</body>
</html>
