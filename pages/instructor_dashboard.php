<?php
require_once __DIR__ . '/../includes/init.php';

if (!isLoggedIn() || $_SESSION['user_role'] != 'instructor') {
    redirect(getBaseUrl() . 'login.php');
}

$current_user = getCurrentUser($conn);
$instructor_id = $current_user['user_id'];
$classes_result = getInstructorClasses($conn, $instructor_id);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Instructor Dashboard - Attendance System</title>
    <link rel="stylesheet" href="<?php echo getBaseUrl(); ?>assets/css/style.css">
</head>
<body>
    <?php require_once __DIR__ . '/../includes/header.php'; ?>

    <main class="main-content">
        <section class="dashboard">
            <h2>Instructor Dashboard</h2>
            <p class="welcome-text">Welcome, <?php echo htmlspecialchars($current_user['first_name']); ?>!</p>

            <div class="section-card">
                <h3>📚 My Classes</h3>
                
                <?php if ($classes_result->num_rows > 0): ?>
                    <div class="classes-grid">
                        <?php while ($class = $classes_result->fetch_assoc()): ?>
                            <div class="class-card">
                                <h4><?php echo htmlspecialchars($class['subject_name']); ?></h4>
                                <p><strong>Code:</strong> <?php echo htmlspecialchars($class['subject_code']); ?></p>
                                <p><strong>Schedule:</strong> <?php echo htmlspecialchars($class['schedule_day']); ?> at <?php echo htmlspecialchars($class['schedule_time']); ?></p>
                                <div class="class-actions">
                                    <a href="<?php echo getBaseUrl(); ?>pages/scan_qrcode.php?class_id=<?php echo $class['class_id']; ?>" class="btn-primary">🔍 Scan QR</a>
                                    <a href="<?php echo getBaseUrl(); ?>pages/mark_attendance.php?class_id=<?php echo $class['class_id']; ?>" class="btn-secondary">📝 Manual</a>
                                    <a href="<?php echo getBaseUrl(); ?>pages/view_attendance.php?class_id=<?php echo $class['class_id']; ?>" class="btn-secondary">📊 View</a>
                                </div>
                            </div>
                        <?php endwhile; ?>
                    </div>
                <?php else: ?>
                    <p class="no-data">No classes assigned yet.</p>
                <?php endif; ?>
            </div>

            <div class="dashboard-grid" style="margin-top: 30px;">
                <div class="dashboard-card">
                    <h3>📄 Generate Reports</h3>
                    <p>Generate attendance reports (PDF)</p>
                    <a href="<?php echo getBaseUrl(); ?>pages/generate_report.php" class="btn-primary">Generate Report</a>
                </div>
            </div>
        </section>
    </main>

    <?php require_once __DIR__ . '/../includes/footer.php'; ?>
</body>
</html>
