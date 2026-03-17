<?php
require_once __DIR__ . '/../includes/init.php';

if (!isLoggedIn() || $_SESSION['user_role'] != 'student') {
    redirect(getBaseUrl() . 'login.php');
}

$current_user = getCurrentUser($conn);
$student = getStudentByUserId($conn, $current_user['user_id']);
$student_id = $student['student_id'];

// Get overall statistics
$overall_percentage = getAttendancePercentage($conn, $student_id);
$overall_absences = getAbsenceCount($conn, $student_id);
$overall_lates = getLateCount($conn, $student_id);
$should_warn = shouldReceiveWarning($conn, $student_id);

// Get classes enrolled
$query = "SELECT c.class_id, s.subject_name, s.subject_code, c.schedule_day, c.schedule_time
          FROM class_enrollments ce
          JOIN classes c ON ce.class_id = c.class_id
          JOIN subjects s ON c.subject_id = s.subject_id
          WHERE ce.student_id = ?";
$stmt = $conn->prepare($query);
$stmt->bind_param("i", $student_id);
$stmt->execute();
$classes_result = $stmt->get_result();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Student Dashboard - Attendance System</title>
    <link rel="stylesheet" href="<?php echo getBaseUrl(); ?>assets/css/style.css">
</head>
<body>
    <?php require_once __DIR__ . '/../includes/header.php'; ?>

    <main class="main-content">
        <section class="dashboard">
            <h2>Student Dashboard</h2>
            <p class="welcome-text">Welcome, <?php echo htmlspecialchars($current_user['first_name']); ?>!</p>

            <div class="stats-container">
                <div class="stat-card">
                    <h3>Attendance Percentage</h3>
                    <p class="stat-value"><?php echo $overall_percentage; ?>%</p>
                </div>
                
                <div class="stat-card">
                    <h3>Total Absences</h3>
                    <p class="stat-value"><?php echo $overall_absences; ?>/5</p>
                </div>

                <div class="stat-card">
                    <h3>Total Late</h3>
                    <p class="stat-value"><?php echo $overall_lates; ?></p>
                </div>

                <?php if ($should_warn): ?>
                    <div class="stat-card warning">
                        <h3>⚠️ WARNING</h3>
                        <?php if ($overall_absences >= 5): ?>
                            <p>You reached the maximum absences (5). You can no longer attend via QR attendance. Please talk to your instructor.</p>
                        <?php else: ?>
                            <p>You have <?php echo $overall_absences; ?> absences. Maximum allowed is 5.</p>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </div>

            <div class="section-card">
                <h3>📚 My Classes</h3>
                
                <?php if ($classes_result->num_rows > 0): ?>
                    <div class="classes-grid">
                        <?php while ($class = $classes_result->fetch_assoc()): 
                            $class_percentage = getAttendancePercentage($conn, $student_id, $class['class_id']);
                            $class_absences = getAbsenceCount($conn, $student_id, $class['class_id']);
                            $class_lates = getLateCount($conn, $student_id, $class['class_id']);
                        ?>
                            <div class="class-card">
                                <h4><?php echo htmlspecialchars($class['subject_name']); ?></h4>
                                <p><strong>Code:</strong> <?php echo htmlspecialchars($class['subject_code']); ?></p>
                                <p><strong>Schedule:</strong> <?php echo htmlspecialchars($class['schedule_day']); ?> at <?php echo htmlspecialchars($class['schedule_time']); ?></p>
                                <div class="class-stats">
                                    <p>Attendance: <strong><?php echo $class_percentage; ?>%</strong></p>
                                    <p>Absences: <strong><?php echo $class_absences; ?></strong></p>
                                    <p>Late: <strong><?php echo $class_lates; ?></strong></p>
                                </div>
                                <a href="<?php echo getBaseUrl(); ?>pages/student_attendance.php?class_id=<?php echo $class['class_id']; ?>" class="btn-secondary">View Details</a>
                            </div>
                        <?php endwhile; ?>
                    </div>
                <?php else: ?>
                    <p class="no-data">No classes enrolled yet.</p>
                <?php endif; ?>
            </div>

            <div class="section-card">
                <h3>🔐 My Profile</h3>
                <div class="profile-info">
                    <p><strong>Name:</strong> <?php echo htmlspecialchars($current_user['first_name'] . ' ' . $current_user['last_name']); ?></p>
                    <p><strong>Email:</strong> <?php echo htmlspecialchars($current_user['email']); ?></p>
                    <p><strong>Student ID:</strong> <?php echo htmlspecialchars($student['student_number']); ?></p>
                </div>
                <a href="<?php echo getBaseUrl(); ?>pages/student_qrcode.php" class="btn-primary">View My QR Code</a>
            </div>
        </section>
    </main>

    <?php require_once __DIR__ . '/../includes/footer.php'; ?>
</body>
</html>
