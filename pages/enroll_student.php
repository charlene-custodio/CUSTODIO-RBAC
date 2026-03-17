<?php
require_once __DIR__ . '/../includes/init.php';

if (!isLoggedIn()) {
    redirect(getBaseUrl() . 'login.php');
}

$session_role = $_SESSION['user_role'] ?? '';
$session_user_id = (int)($_SESSION['user_id'] ?? 0);
$can_manage_users = $session_role === 'admin' || ($session_role === 'instructor' && hasModuleAccess($conn, 'instructor', 'user_management', $session_user_id));

if (!$can_manage_users) {
    redirect(getBaseUrl() . 'login.php');
}

$current_user = getCurrentUser($conn);
$error = '';
$success = '';

$student_id = isset($_GET['student_id']) ? (int)$_GET['student_id'] : 0;

if ($student_id <= 0) {
    redirect(getBaseUrl() . 'pages/manage_users.php');
}

$student_query = "SELECT st.student_id, st.student_number, u.user_id, u.first_name, u.last_name, u.email
                  FROM students st
                  JOIN users u ON st.user_id = u.user_id
                  WHERE st.student_id = ?";
$student_stmt = $conn->prepare($student_query);
$student_stmt->bind_param("i", $student_id);
$student_stmt->execute();
$student_result = $student_stmt->get_result();
$student = $student_result->fetch_assoc();

if (!$student) {
    redirect(getBaseUrl() . 'pages/manage_users.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if ($_POST['action'] === 'enroll') {
        $class_id = isset($_POST['class_id']) ? (int)$_POST['class_id'] : 0;

        if ($class_id <= 0) {
            $error = 'Please select a class/subject to enroll.';
        } else {
            $enroll_query = "INSERT INTO class_enrollments (class_id, student_id) VALUES (?, ?)";
            $enroll_stmt = $conn->prepare($enroll_query);
            $enroll_stmt->bind_param("ii", $class_id, $student_id);

            try {
                if ($enroll_stmt->execute()) {
                    $success = 'Student enrolled successfully!';
                } else {
                    $error = 'Unable to enroll student. Please try again.';
                }
            } catch (mysqli_sql_exception $exception) {
                if ((int)$exception->getCode() === 1062) {
                    $error = 'Student is already enrolled in that class.';
                } else {
                    $error = 'Unable to enroll student. Please try again.';
                }
            }
        }
    } elseif ($_POST['action'] === 'unenroll') {
        $enrollment_id = isset($_POST['enrollment_id']) ? (int)$_POST['enrollment_id'] : 0;
        if ($enrollment_id > 0) {
            $delete_query = "DELETE FROM class_enrollments WHERE enrollment_id = ? AND student_id = ?";
            $delete_stmt = $conn->prepare($delete_query);
            $delete_stmt->bind_param("ii", $enrollment_id, $student_id);

            if ($delete_stmt->execute()) {
                $success = 'Enrollment removed successfully.';
            } else {
                $error = 'Unable to remove enrollment.';
            }
        }
    }
}

$classes_query = "SELECT c.class_id, c.class_name, s.subject_name, s.subject_code,
                         u.first_name AS instructor_first_name, u.last_name AS instructor_last_name,
                         c.schedule_day, c.schedule_time,
                         ce.enrollment_id
                  FROM classes c
                  JOIN subjects s ON c.subject_id = s.subject_id
                  JOIN users u ON c.instructor_id = u.user_id
                  LEFT JOIN class_enrollments ce
                    ON ce.class_id = c.class_id AND ce.student_id = ?
                  ORDER BY s.subject_name, c.class_name";
$classes_stmt = $conn->prepare($classes_query);
$classes_stmt->bind_param("i", $student_id);
$classes_stmt->execute();
$classes_result = $classes_stmt->get_result();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Enroll Student - Attendance System</title>
    <link rel="stylesheet" href="<?php echo getBaseUrl(); ?>assets/css/style.css">
</head>
<body>
    <?php require_once __DIR__ . '/../includes/header.php'; ?>

    <main class="main-content">
        <section class="content-section">
            <h2>Enroll Student</h2>

            <?php if (!empty($error)): ?>
                <div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div>
            <?php endif; ?>

            <?php if (!empty($success)): ?>
                <div class="alert alert-success"><?php echo htmlspecialchars($success); ?></div>
            <?php endif; ?>

            <div class="section-card">
                <h3>Student Information</h3>
                <p><strong>Name:</strong> <?php echo htmlspecialchars($student['first_name'] . ' ' . $student['last_name']); ?></p>
                <p><strong>Student Number:</strong> <?php echo htmlspecialchars($student['student_number']); ?></p>
                <p><strong>Email:</strong> <?php echo htmlspecialchars($student['email']); ?></p>
            </div>

            <div class="form-section card">
                <h3>Enroll to Class / Subject</h3>
                <form method="POST">
                    <input type="hidden" name="action" value="enroll">

                    <div class="form-group">
                        <label for="class_id">Select Class (Subject)</label>
                        <select id="class_id" name="class_id" required>
                            <option value="">Choose class to enroll</option>
                            <?php
                            $classes_result->data_seek(0);
                            while ($class = $classes_result->fetch_assoc()):
                                if (!empty($class['enrollment_id'])) continue;
                            ?>
                                <option value="<?php echo (int)$class['class_id']; ?>">
                                    <?php echo htmlspecialchars($class['subject_code'] . ' - ' . $class['subject_name'] . ' | ' . $class['class_name']); ?>
                                </option>
                            <?php endwhile; ?>
                        </select>
                    </div>

                    <button type="submit" class="btn-primary">Enroll Student</button>
                </form>
            </div>

            <div class="attendance-table" style="margin-top: 24px;">
                <h3 style="padding: 20px 20px 0;">Current Enrollments</h3>
                <table>
                    <thead>
                        <tr>
                            <th>Subject</th>
                            <th>Class</th>
                            <th>Instructor</th>
                            <th>Schedule</th>
                            <th>Status</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php
                        $classes_result->data_seek(0);
                        $has_rows = false;
                        while ($class = $classes_result->fetch_assoc()):
                            if (empty($class['enrollment_id'])) continue;
                            $has_rows = true;
                        ?>
                            <tr>
                                <td><?php echo htmlspecialchars($class['subject_code'] . ' - ' . $class['subject_name']); ?></td>
                                <td><?php echo htmlspecialchars($class['class_name']); ?></td>
                                <td><?php echo htmlspecialchars($class['instructor_first_name'] . ' ' . $class['instructor_last_name']); ?></td>
                                <td><?php echo htmlspecialchars(($class['schedule_day'] ?: '-') . ' ' . ($class['schedule_time'] ?: '')); ?></td>
                                <td><span class="status-badge status-present">Enrolled</span></td>
                                <td>
                                    <form method="POST" style="display:inline;">
                                        <input type="hidden" name="action" value="unenroll">
                                        <input type="hidden" name="enrollment_id" value="<?php echo (int)$class['enrollment_id']; ?>">
                                        <button type="submit" class="btn-danger btn-small" onclick="return confirm('Remove this enrollment?');">Remove</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endwhile; ?>

                        <?php if (!$has_rows): ?>
                            <tr>
                                <td colspan="6" class="no-data">Student is not enrolled in any class yet.</td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <div class="action-buttons">
                <a href="<?php echo getBaseUrl(); ?>pages/manage_users.php" class="btn-secondary">Back to Manage Users</a>
                <a href="<?php echo getBaseUrl(); ?>pages/manage_classes.php" class="btn-secondary">Manage Classes</a>
            </div>
        </section>
    </main>

    <?php require_once __DIR__ . '/../includes/footer.php'; ?>
</body>
</html>
