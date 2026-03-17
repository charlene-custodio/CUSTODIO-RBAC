<?php
require_once __DIR__ . '/../includes/init.php';

if (!isLoggedIn()) {
    redirect(getBaseUrl() . 'login.php');
}

$current_user = getCurrentUser($conn);
$class_id = $_GET['class_id'] ?? ($_POST['class_id'] ?? '');
$success = '';
$error = '';

if (!empty($_GET['success'])) {
    if ($_GET['success'] === 'updated') {
        $success = 'Attendance record updated successfully.';
    } elseif ($_GET['success'] === 'deleted') {
        $success = 'Attendance record deleted successfully.';
    }
}

if ($current_user['role'] === 'instructor' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $attendance_id = (int)($_POST['attendance_id'] ?? 0);
    $posted_class_id = $_POST['class_id'] ?? '';

    if ($attendance_id <= 0) {
        $error = 'Invalid attendance record.';
    } elseif ($action === 'update_status') {
        $status = $_POST['status'] ?? '';
        $allowed_statuses = ['present', 'absent', 'late'];

        if (!in_array($status, $allowed_statuses, true)) {
            $error = 'Invalid attendance status.';
        } else {
            $update_query = "UPDATE attendance a
                             JOIN classes c ON a.class_id = c.class_id
                             SET a.status = ?, a.marked_by = ?, a.marked_at = NOW()
                             WHERE a.attendance_id = ? AND c.instructor_id = ?";
            $update_stmt = $conn->prepare($update_query);
            $update_stmt->bind_param("siii", $status, $current_user['user_id'], $attendance_id, $current_user['user_id']);

            if ($update_stmt->execute() && $update_stmt->affected_rows > 0) {
                $redirect = getBaseUrl() . 'pages/view_attendance.php?success=updated';
                if (!empty($posted_class_id)) {
                    $redirect .= '&class_id=' . urlencode($posted_class_id);
                }
                redirect($redirect);
            } else {
                $error = 'Unable to update attendance record.';
            }
        }
    } elseif ($action === 'delete_record') {
        $delete_query = "DELETE a
                         FROM attendance a
                         JOIN classes c ON a.class_id = c.class_id
                         WHERE a.attendance_id = ? AND c.instructor_id = ?";
        $delete_stmt = $conn->prepare($delete_query);
        $delete_stmt->bind_param("ii", $attendance_id, $current_user['user_id']);

        if ($delete_stmt->execute() && $delete_stmt->affected_rows > 0) {
            $redirect = getBaseUrl() . 'pages/view_attendance.php?success=deleted';
            if (!empty($posted_class_id)) {
                $redirect .= '&class_id=' . urlencode($posted_class_id);
            }
            redirect($redirect);
        } else {
            $error = 'Unable to delete attendance record.';
        }
    }
}

$query = '';

if ($current_user['role'] === 'admin') {
    if (!empty($class_id)) {
        $query = "SELECT a.attendance_id, a.attendance_date, a.status,
                         u.first_name, u.last_name, s.student_number,
                         c.class_id, subj.subject_name
                  FROM attendance a
                  JOIN students s ON a.student_id = s.student_id
                  JOIN users u ON s.user_id = u.user_id
                  JOIN classes c ON a.class_id = c.class_id
                  JOIN subjects subj ON c.subject_id = subj.subject_id
                  WHERE a.class_id = ?
                  ORDER BY a.attendance_date DESC, u.last_name";
    } else {
        $query = "SELECT a.attendance_id, a.attendance_date, a.status,
                         u.first_name, u.last_name, s.student_number,
                         c.class_id, subj.subject_name
                  FROM attendance a
                  JOIN students s ON a.student_id = s.student_id
                  JOIN users u ON s.user_id = u.user_id
                  JOIN classes c ON a.class_id = c.class_id
                  JOIN subjects subj ON c.subject_id = subj.subject_id
                  ORDER BY a.attendance_date DESC, u.last_name
                  LIMIT 100";
    }
} elseif ($current_user['role'] === 'instructor') {
    if (!empty($class_id)) {
        $query = "SELECT a.attendance_id, a.attendance_date, a.status,
                         u.first_name, u.last_name, s.student_number,
                         c.class_id, subj.subject_name
                  FROM attendance a
                  JOIN students s ON a.student_id = s.student_id
                  JOIN users u ON s.user_id = u.user_id
                  JOIN classes c ON a.class_id = c.class_id
                  JOIN subjects subj ON c.subject_id = subj.subject_id
                  WHERE a.class_id = ? AND c.instructor_id = ?
                  ORDER BY a.attendance_date DESC, u.last_name";
    } else {
        $query = "SELECT a.attendance_id, a.attendance_date, a.status,
                         u.first_name, u.last_name, s.student_number,
                         c.class_id, subj.subject_name
                  FROM attendance a
                  JOIN students s ON a.student_id = s.student_id
                  JOIN users u ON s.user_id = u.user_id
                  JOIN classes c ON a.class_id = c.class_id
                  JOIN subjects subj ON c.subject_id = subj.subject_id
                  WHERE c.instructor_id = ?
                  ORDER BY a.attendance_date DESC, u.last_name
                  LIMIT 100";
    }
} else {
    $student = getStudentByUserId($conn, $current_user['user_id']);
    $student_id = $student['student_id'];

    if (!empty($class_id)) {
        $query = "SELECT a.attendance_id, a.attendance_date, a.status,
                         u.first_name, u.last_name, s.student_number,
                         c.class_id, subj.subject_name
                  FROM attendance a
                  JOIN students s ON a.student_id = s.student_id
                  JOIN users u ON s.user_id = u.user_id
                  JOIN classes c ON a.class_id = c.class_id
                  JOIN subjects subj ON c.subject_id = subj.subject_id
                  WHERE a.student_id = ? AND a.class_id = ?
                  ORDER BY a.attendance_date DESC";
    } else {
        $query = "SELECT a.attendance_id, a.attendance_date, a.status,
                         u.first_name, u.last_name, s.student_number,
                         c.class_id, subj.subject_name
                  FROM attendance a
                  JOIN students s ON a.student_id = s.student_id
                  JOIN users u ON s.user_id = u.user_id
                  JOIN classes c ON a.class_id = c.class_id
                  JOIN subjects subj ON c.subject_id = subj.subject_id
                  WHERE a.student_id = ?
                  ORDER BY a.attendance_date DESC";
    }
}

$stmt = $conn->prepare($query);
if ($current_user['role'] === 'admin' || $current_user['role'] === 'instructor') {
    if (!empty($class_id)) {
        if ($current_user['role'] === 'instructor') {
            $stmt->bind_param("ii", $class_id, $current_user['user_id']);
        } else {
            $stmt->bind_param("i", $class_id);
        }
    } elseif ($current_user['role'] === 'instructor') {
        $stmt->bind_param("i", $current_user['user_id']);
    }
} else {
    if (!empty($class_id)) {
        $stmt->bind_param("ii", $student_id, $class_id);
    } else {
        $stmt->bind_param("i", $student_id);
    }
}

$stmt->execute();
$attendance_result = $stmt->get_result();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>View Attendance - Attendance System</title>
    <link rel="stylesheet" href="<?php echo getBaseUrl(); ?>assets/css/style.css">
</head>
<body>
    <?php require_once __DIR__ . '/../includes/header.php'; ?>

    <main class="main-content">
        <section class="content-section">
            <h2>Attendance Records</h2>

            <?php if (!empty($success)): ?>
                <div class="alert alert-success"><?php echo htmlspecialchars($success); ?></div>
            <?php endif; ?>

            <?php if (!empty($error)): ?>
                <div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div>
            <?php endif; ?>

            <div class="attendance-table">
                <table>
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th>Subject</th>
                            <th>Student</th>
                            <th>Status</th>
                            <?php if ($current_user['role'] === 'instructor'): ?>
                                <th>Actions</th>
                            <?php endif; ?>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($attendance_result->num_rows > 0): ?>
                            <?php while ($record = $attendance_result->fetch_assoc()): ?>
                                <tr>
                                    <td><?php echo date('M d, Y', strtotime($record['attendance_date'])); ?></td>
                                    <td><?php echo htmlspecialchars($record['subject_name']); ?></td>
                                    <td><?php echo htmlspecialchars($record['first_name'] . ' ' . $record['last_name']); ?></td>
                                    <td>
                                        <span class="status-badge status-<?php echo htmlspecialchars($record['status']); ?>">
                                            <?php echo ucfirst($record['status']); ?>
                                        </span>
                                    </td>
                                    <?php if ($current_user['role'] === 'instructor'): ?>
                                        <td>
                                            <form method="POST" style="display:inline-flex; gap:8px; align-items:center; margin-right:8px;">
                                                <input type="hidden" name="action" value="update_status">
                                                <input type="hidden" name="attendance_id" value="<?php echo (int)$record['attendance_id']; ?>">
                                                <input type="hidden" name="class_id" value="<?php echo htmlspecialchars((string)$class_id); ?>">
                                                <select name="status" style="min-width:110px;">
                                                    <option value="present" <?php echo $record['status'] === 'present' ? 'selected' : ''; ?>>Present</option>
                                                    <option value="absent" <?php echo $record['status'] === 'absent' ? 'selected' : ''; ?>>Absent</option>
                                                    <option value="late" <?php echo $record['status'] === 'late' ? 'selected' : ''; ?>>Late</option>
                                                </select>
                                                <button type="submit" class="btn-small">Save</button>
                                            </form>
                                            <form method="POST" style="display:inline-block;" onsubmit="return confirm('Delete this attendance record?');">
                                                <input type="hidden" name="action" value="delete_record">
                                                <input type="hidden" name="attendance_id" value="<?php echo (int)$record['attendance_id']; ?>">
                                                <input type="hidden" name="class_id" value="<?php echo htmlspecialchars((string)$class_id); ?>">
                                                <button type="submit" class="btn-small btn-danger">Delete</button>
                                            </form>
                                        </td>
                                    <?php endif; ?>
                                </tr>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="<?php echo $current_user['role'] === 'instructor' ? 5 : 4; ?>" class="no-data">No attendance records found.</td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <div class="action-buttons">
                <a href="<?php echo getBaseUrl(); ?>" class="btn-secondary">Back to Dashboard</a>
            </div>
        </section>
    </main>

    <?php require_once __DIR__ . '/../includes/footer.php'; ?>
</body>
</html>
