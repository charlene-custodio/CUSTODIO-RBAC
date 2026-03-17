<?php
require_once __DIR__ . '/../includes/init.php';

if (!isLoggedIn() || ($_SESSION['user_role'] != 'admin' && $_SESSION['user_role'] != 'instructor' && $_SESSION['user_role'] != 'student')) {
    redirect(getBaseUrl() . 'login.php');
}

$current_user = getCurrentUser($conn);
$isInstructor = $current_user['role'] == 'instructor';
$isStudent = $current_user['role'] == 'student';

// Get classes for report generation
if ($current_user['role'] == 'admin') {
    $classes_query = "SELECT c.class_id, c.class_name, s.subject_name, s.subject_code
                      FROM classes c
                      JOIN subjects s ON c.subject_id = s.subject_id
                      ORDER BY s.subject_name";
    $classes_stmt = $conn->prepare($classes_query);
} elseif ($current_user['role'] == 'instructor') {
    $classes_query = "SELECT c.class_id, c.class_name, s.subject_name, s.subject_code
                      FROM classes c
                      JOIN subjects s ON c.subject_id = s.subject_id
                      WHERE c.instructor_id = ?
                      ORDER BY s.subject_name";
    $classes_stmt = $conn->prepare($classes_query);
    $classes_stmt->bind_param("i", $current_user['user_id']);
} else {
    $student = getStudentByUserId($conn, $current_user['user_id']);
    if (!$student) {
        redirect(getBaseUrl() . 'pages/student_dashboard.php?error=' . urlencode('Student profile not found.'));
    }

    $classes_query = "SELECT c.class_id, c.class_name, s.subject_name, s.subject_code
                      FROM class_enrollments ce
                      JOIN classes c ON ce.class_id = c.class_id
                      JOIN subjects s ON c.subject_id = s.subject_id
                      WHERE ce.student_id = ?
                      ORDER BY s.subject_name";
    $classes_stmt = $conn->prepare($classes_query);
    $classes_stmt->bind_param("i", $student['student_id']);
}

$classes_stmt->execute();
$classes_result = $classes_stmt->get_result();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Generate Report - Attendance System</title>
    <link rel="stylesheet" href="<?php echo getBaseUrl(); ?>assets/css/style.css">
</head>
<body>
    <?php require_once __DIR__ . '/../includes/header.php'; ?>

    <main class="main-content">
        <section class="content-section">
            <h2>Generate Attendance Report</h2>
            <p class="instruction-text">
                <?php if ($isInstructor): ?>
                    Choose if you want report for all your classes or a specific class.
                <?php elseif ($isStudent): ?>
                    Choose if you want report for all your enrolled classes or a specific class.
                <?php else: ?>
                    Select a class to generate attendance report.
                <?php endif; ?>
            </p>

            <div class="form-section card">
                <form method="POST" action="<?php echo getBaseUrl(); ?>api/generate_pdf_report.php">
                    <div class="form-group">
                        <label for="class_id"><?php echo ($isInstructor || $isStudent) ? 'Report Scope' : 'Select Class'; ?></label>
                        <select id="class_id" name="class_id" required>
                            <option value="all"><?php echo $isInstructor ? '-- All My Classes --' : ($isStudent ? '-- All My Enrolled Classes --' : '-- All Classes --'); ?></option>
                            <?php while ($class = $classes_result->fetch_assoc()): ?>
                                <option value="<?php echo $class['class_id']; ?>">
                                    <?php echo htmlspecialchars($class['subject_code'] . ' - ' . $class['class_name']); ?>
                                </option>
                            <?php endwhile; ?>
                        </select>
                    </div>

                    <button type="submit" class="btn-primary" onclick="return validateForm();">Generate PDF Report</button>
                </form>
            </div>

            <div class="action-buttons">
                <a href="<?php echo getBaseUrl(); ?>pages/<?php echo $isStudent ? 'student_dashboard.php' : ($isInstructor ? 'instructor_dashboard.php' : 'admin_dashboard.php'); ?>" class="btn-secondary">Back to Dashboard</a>
            </div>
        </section>
    </main>

    <?php require_once __DIR__ . '/../includes/footer.php'; ?>

    <script>
        function validateForm() {
            const classId = document.getElementById('class_id').value;
            if (classId === '') {
                alert('Please select report scope');
                return false;
            }
            return true;
        }
    </script>
</body>
</html>
