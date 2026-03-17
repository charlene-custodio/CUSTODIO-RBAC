<?php
require_once __DIR__ . '/../includes/init.php';

if (!isLoggedIn() || $_SESSION['user_role'] != 'student') {
    redirect(getBaseUrl() . 'login.php');
}

$current_user = getCurrentUser($conn);
$student = getStudentByUserId($conn, $current_user['user_id']);
$student_id = $student['student_id'];

// Get class filter
$class_id = $_GET['class_id'] ?? '';

// Get student's classes
$classes_query = "SELECT c.class_id, s.subject_name, s.subject_code
                  FROM class_enrollments ce
                  JOIN classes c ON ce.class_id = c.class_id
                  JOIN subjects s ON c.subject_id = s.subject_id
                  WHERE ce.student_id = ?
                  ORDER BY s.subject_name";
$classes_stmt = $conn->prepare($classes_query);
$classes_stmt->bind_param("i", $student_id);
$classes_stmt->execute();
$classes_result = $classes_stmt->get_result();

// Get attendance records
if (!empty($class_id)) {
    $attend_query = "SELECT a.attendance_date, a.status, c.class_id, s.subject_name
                     FROM attendance a
                     JOIN classes c ON a.class_id = c.class_id
                     JOIN subjects s ON c.subject_id = s.subject_id
                     WHERE a.student_id = ? AND a.class_id = ?
                     ORDER BY a.attendance_date DESC";
    $attend_stmt = $conn->prepare($attend_query);
    $attend_stmt->bind_param("ii", $student_id, $class_id);
} else {
    $attend_query = "SELECT a.attendance_date, a.status, c.class_id, s.subject_name
                     FROM attendance a
                     JOIN classes c ON a.class_id = c.class_id
                     JOIN subjects s ON c.subject_id = s.subject_id
                     WHERE a.student_id = ?
                     ORDER BY a.attendance_date DESC";
    $attend_stmt = $conn->prepare($attend_query);
    $attend_stmt->bind_param("i", $student_id);
}

$attend_stmt->execute();
$attendance_result = $attend_stmt->get_result();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Attendance - Attendance System</title>
    <link rel="stylesheet" href="<?php echo getBaseUrl(); ?>assets/css/style.css">
</head>
<body>
    <?php require_once __DIR__ . '/../includes/header.php'; ?>

    <main class="main-content">
        <section class="content-section">
            <h2>My Attendance Records</h2>

            <div class="filter-section">
                <form method="GET">
                    <select name="class_id" onchange="this.form.submit();">
                        <option value="">All Classes</option>
                        <?php 
                        $classes_result->data_seek(0);
                        while ($class = $classes_result->fetch_assoc()): 
                        ?>
                            <option value="<?php echo $class['class_id']; ?>" <?php echo ($class['class_id'] == $class_id) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($class['subject_name']); ?>
                            </option>
                        <?php endwhile; ?>
                    </select>
                </form>
            </div>

            <div class="attendance-table">
                <table>
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th>Subject</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($attendance_result->num_rows > 0): ?>
                            <?php while ($record = $attendance_result->fetch_assoc()): ?>
                                <tr>
                                    <td><?php echo date('M d, Y', strtotime($record['attendance_date'])); ?></td>
                                    <td><?php echo htmlspecialchars($record['subject_name']); ?></td>
                                    <td>
                                        <span class="status-badge status-<?php echo $record['status']; ?>">
                                            <?php echo ucfirst($record['status']); ?>
                                        </span>
                                    </td>
                                </tr>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="3" class="no-data">No attendance records found.</td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <div class="action-buttons">
                <a href="<?php echo getBaseUrl(); ?>pages/student_dashboard.php" class="btn-secondary">Back to Dashboard</a>
            </div>
        </section>
    </main>

    <?php require_once __DIR__ . '/../includes/footer.php'; ?>
</body>
</html>
