<?php
require_once __DIR__ . '/../includes/init.php';

if (!isLoggedIn()) {
    redirect(getBaseUrl() . 'login.php');
}

$session_role = $_SESSION['user_role'] ?? '';
$session_user_id = (int)($_SESSION['user_id'] ?? 0);
$can_manage_schedules = $session_role === 'admin' || ($session_role === 'instructor' && hasModuleAccess($conn, 'instructor', 'schedules', $session_user_id));

if (!$can_manage_schedules) {
    redirect(getBaseUrl() . 'login.php');
}

$current_user = getCurrentUser($conn);
$error = '';
$success = '';

// Get instructors
$instructors_query = "SELECT user_id, CONCAT(first_name, ' ', last_name) as name
                      FROM users WHERE role = 'instructor'
                      ORDER BY first_name";
$instructors_stmt = $conn->prepare($instructors_query);
$instructors_stmt->execute();
$instructors_result = $instructors_stmt->get_result();

$instructors = [];
while ($instructor_row = $instructors_result->fetch_assoc()) {
    $instructors[] = $instructor_row;
}

// Get subjects
$subjects_result = getAllSubjects($conn);
$subjects = [];
while ($subject_row = $subjects_result->fetch_assoc()) {
    $subjects[] = $subject_row;
}

// Handle class operations
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (isset($_POST['action'])) {
        if ($_POST['action'] == 'create') {
            $class_name = sanitize($_POST['class_name'] ?? '');
            $subject_id = (int)($_POST['subject_id'] ?? 0);
            $instructor_id = (int)($_POST['instructor_id'] ?? 0);
            $schedule_day = sanitize($_POST['schedule_day'] ?? '');
            $schedule_time = $_POST['schedule_time'] ?? '';
            $schedule_end_time = $_POST['schedule_end_time'] ?? '';
            
            if (empty($class_name) || $subject_id <= 0 || $instructor_id <= 0 || empty($schedule_day) || empty($schedule_time) || empty($schedule_end_time)) {
                $error = 'All fields are required.';
            } elseif (strtotime($schedule_end_time) <= strtotime($schedule_time)) {
                $error = 'End time must be later than start time.';
            } else {
                $query = "INSERT INTO classes (class_name, subject_id, instructor_id, schedule_day, schedule_time, schedule_end_time) 
                         VALUES (?, ?, ?, ?, ?, ?)";
                $stmt = $conn->prepare($query);
                $stmt->bind_param("siisss", $class_name, $subject_id, $instructor_id, $schedule_day, $schedule_time, $schedule_end_time);
                
                if ($stmt->execute()) {
                    $success = 'Class created successfully!';
                } else {
                    $error = 'Error creating class.';
                }
            }
        } elseif ($_POST['action'] == 'update') {
            $class_id = (int)($_POST['class_id'] ?? 0);
            $class_name = sanitize($_POST['class_name'] ?? '');
            $subject_id = (int)($_POST['subject_id'] ?? 0);
            $instructor_id = (int)($_POST['instructor_id'] ?? 0);
            $schedule_day = sanitize($_POST['schedule_day'] ?? '');
            $schedule_time = $_POST['schedule_time'] ?? '';
            $schedule_end_time = $_POST['schedule_end_time'] ?? '';

            if ($class_id <= 0 || empty($class_name) || $subject_id <= 0 || $instructor_id <= 0 || empty($schedule_day) || empty($schedule_time) || empty($schedule_end_time)) {
                $error = 'Class name, subject, instructor, day, start time, and end time are required.';
            } elseif (strtotime($schedule_end_time) <= strtotime($schedule_time)) {
                $error = 'End time must be later than start time.';
            } else {
                $update_query = "UPDATE classes
                                 SET class_name = ?, subject_id = ?, instructor_id = ?, schedule_day = ?, schedule_time = ?, schedule_end_time = ?
                                 WHERE class_id = ?";
                $update_stmt = $conn->prepare($update_query);
                $update_stmt->bind_param("siisssi", $class_name, $subject_id, $instructor_id, $schedule_day, $schedule_time, $schedule_end_time, $class_id);

                if ($update_stmt->execute()) {
                    $success = 'Class updated successfully!';
                } else {
                    $error = 'Error updating class.';
                }
            }
        } elseif ($_POST['action'] == 'delete') {
            $class_id = (int)($_POST['class_id'] ?? 0);
            if ($class_id > 0) {
                try {
                    $conn->begin_transaction();

                    $delete_attendance_query = "DELETE FROM attendance WHERE class_id = ?";
                    $delete_attendance_stmt = $conn->prepare($delete_attendance_query);
                    $delete_attendance_stmt->bind_param("i", $class_id);
                    $delete_attendance_stmt->execute();

                    $delete_enrollment_query = "DELETE FROM class_enrollments WHERE class_id = ?";
                    $delete_enrollment_stmt = $conn->prepare($delete_enrollment_query);
                    $delete_enrollment_stmt->bind_param("i", $class_id);
                    $delete_enrollment_stmt->execute();

                    $delete_query = "DELETE FROM classes WHERE class_id = ?";
                    $delete_stmt = $conn->prepare($delete_query);
                    $delete_stmt->bind_param("i", $class_id);
                    $delete_stmt->execute();

                    $conn->commit();
                    $success = 'Class deleted successfully!';
                } catch (mysqli_sql_exception $e) {
                    $conn->rollback();
                    $error = 'Error deleting class.';
                }
            }
        }
    }
}

// Get all classes
$classes_query = "SELECT c.class_id, c.class_name, s.subject_name, s.subject_code, 
                u.first_name, u.last_name, c.schedule_day, c.schedule_time, c.schedule_end_time
                  FROM classes c
                  JOIN subjects s ON c.subject_id = s.subject_id
                  JOIN users u ON c.instructor_id = u.user_id
                  ORDER BY c.class_name";
$classes_stmt = $conn->prepare($classes_query);
$classes_stmt->execute();
$classes_result = $classes_stmt->get_result();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Classes - Attendance System</title>
    <link rel="stylesheet" href="<?php echo getBaseUrl(); ?>assets/css/style.css">
    <style>
        .classes-table {
            overflow-x: auto;
        }

        .classes-table table {
            min-width: 860px;
        }

        .modal-card.class-modal {
            max-width: 980px;
            width: min(980px, 96vw);
        }

        .class-form-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 0 16px;
        }

        .class-form-grid .form-group {
            margin-bottom: 16px;
        }

        .class-form-grid .form-group.full-width {
            grid-column: 1 / -1;
        }

        @media (max-width: 860px) {
            .class-form-grid {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>
<body>
    <?php require_once __DIR__ . '/../includes/header.php'; ?>

    <main class="main-content">
        <section class="content-section">
            <h2>Manage Classes</h2>

            <?php if (!empty($error)): ?>
                <div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div>
            <?php endif; ?>

            <?php if (!empty($success)): ?>
                <div class="alert alert-success"><?php echo htmlspecialchars($success); ?></div>
            <?php endif; ?>

            <div class="action-buttons" style="margin-top: 0; margin-bottom: 24px;">
                <button type="button" class="btn-primary" onclick="openModal('addClassModal')">+ Add Class</button>
            </div>

            <div class="classes-table">
                <h3>Class List</h3>
                <table>
                    <thead>
                        <tr>
                            <th>Class Name</th>
                            <th>Subject</th>
                            <th>Instructor</th>
                            <th>Schedule</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($classes_result->num_rows > 0): ?>
                            <?php while ($class = $classes_result->fetch_assoc()): ?>
                                <tr>
                                    <td><?php echo htmlspecialchars($class['class_name']); ?></td>
                                    <td><?php echo htmlspecialchars($class['subject_code']); ?></td>
                                    <td><?php echo htmlspecialchars($class['first_name'] . ' ' . $class['last_name']); ?></td>
                                    <td><?php echo htmlspecialchars($class['schedule_day'] . ' ' . $class['schedule_time'] . ' - ' . $class['schedule_end_time']); ?></td>
                                    <td>
                                        <button
                                            type="button"
                                            class="btn-secondary btn-small"
                                            onclick="openEditClassModal(this)"
                                            data-class-id="<?php echo (int)$class['class_id']; ?>"
                                            data-class-name="<?php echo htmlspecialchars($class['class_name'], ENT_QUOTES); ?>"
                                            data-subject-code="<?php echo htmlspecialchars($class['subject_code'], ENT_QUOTES); ?>"
                                            data-instructor-name="<?php echo htmlspecialchars($class['first_name'] . ' ' . $class['last_name'], ENT_QUOTES); ?>"
                                            data-schedule-day="<?php echo htmlspecialchars($class['schedule_day'], ENT_QUOTES); ?>"
                                            data-schedule-time="<?php echo htmlspecialchars($class['schedule_time'], ENT_QUOTES); ?>"
                                            data-schedule-end-time="<?php echo htmlspecialchars($class['schedule_end_time'], ENT_QUOTES); ?>"
                                            data-subject-id=""
                                            data-instructor-id=""
                                        >Edit</button>

                                        <form method="POST" style="display: inline;">
                                            <input type="hidden" name="action" value="delete">
                                            <input type="hidden" name="class_id" value="<?php echo $class['class_id']; ?>">
                                            <button type="submit" class="btn-danger" onclick="return confirm('Are you sure?');">Delete</button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="5" class="no-data">No classes found.</td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <div class="action-buttons">
                <a href="<?php echo getBaseUrl(); ?>pages/<?php echo ($current_user['role'] === 'instructor') ? 'instructor_dashboard.php' : 'admin_dashboard.php'; ?>" class="btn-secondary">Back to Dashboard</a>
            </div>

            <div id="addClassModal" class="modal-overlay">
                <div class="modal-card class-modal">
                    <div class="modal-header">
                        <h3>Create New Class</h3>
                        <button type="button" class="modal-close" onclick="closeModal('addClassModal')">&times;</button>
                    </div>

                    <form method="POST" class="class-form-grid">
                        <input type="hidden" name="action" value="create">

                        <div class="form-group">
                            <label for="add_class_name">Class Name</label>
                            <input type="text" id="add_class_name" name="class_name" required placeholder="e.g., Web Dev - Section A">
                        </div>

                        <div class="form-group">
                            <label for="add_subject_id">Subject</label>
                            <select id="add_subject_id" name="subject_id" required>
                                <option value="">Select Subject</option>
                                <?php foreach ($subjects as $subject): ?>
                                    <option value="<?php echo (int)$subject['subject_id']; ?>"><?php echo htmlspecialchars($subject['subject_name']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="form-group">
                            <label for="add_instructor_id">Instructor</label>
                            <select id="add_instructor_id" name="instructor_id" required>
                                <option value="">Select Instructor</option>
                                <?php foreach ($instructors as $instructor): ?>
                                    <option value="<?php echo (int)$instructor['user_id']; ?>"><?php echo htmlspecialchars($instructor['name']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="form-group">
                            <label for="add_schedule_day">Schedule Day</label>
                            <select id="add_schedule_day" name="schedule_day" required>
                                <option value="">Select Day</option>
                                <option value="Monday">Monday</option>
                                <option value="Tuesday">Tuesday</option>
                                <option value="Wednesday">Wednesday</option>
                                <option value="Thursday">Thursday</option>
                                <option value="Friday">Friday</option>
                                <option value="Saturday">Saturday</option>
                            </select>
                        </div>

                        <div class="form-group">
                            <label for="add_schedule_time">Start Time</label>
                            <input type="time" id="add_schedule_time" name="schedule_time" required>
                        </div>

                        <div class="form-group">
                            <label for="add_schedule_end_time">End Time</label>
                            <input type="time" id="add_schedule_end_time" name="schedule_end_time" required>
                        </div>

                        <div class="modal-actions full-width">
                            <button type="button" class="btn-secondary" onclick="closeModal('addClassModal')">Cancel</button>
                            <button type="submit" class="btn-primary">Create Class</button>
                        </div>
                    </form>
                </div>
            </div>

            <div id="editClassModal" class="modal-overlay">
                <div class="modal-card class-modal">
                    <div class="modal-header">
                        <h3>Edit Class</h3>
                        <button type="button" class="modal-close" onclick="closeModal('editClassModal')">&times;</button>
                    </div>

                    <form method="POST" class="class-form-grid">
                        <input type="hidden" name="action" value="update">
                        <input type="hidden" name="class_id" id="edit_class_id">

                        <div class="form-group">
                            <label for="edit_class_name">Class Name</label>
                            <input type="text" id="edit_class_name" name="class_name" required>
                        </div>

                        <div class="form-group">
                            <label for="edit_subject_id">Subject</label>
                            <select id="edit_subject_id" name="subject_id" required>
                                <option value="">Select Subject</option>
                                <?php foreach ($subjects as $subject): ?>
                                    <option value="<?php echo (int)$subject['subject_id']; ?>"><?php echo htmlspecialchars($subject['subject_name']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="form-group">
                            <label for="edit_instructor_id">Instructor</label>
                            <select id="edit_instructor_id" name="instructor_id" required>
                                <option value="">Select Instructor</option>
                                <?php foreach ($instructors as $instructor): ?>
                                    <option value="<?php echo (int)$instructor['user_id']; ?>"><?php echo htmlspecialchars($instructor['name']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="form-group">
                            <label for="edit_schedule_day">Schedule Day</label>
                            <select id="edit_schedule_day" name="schedule_day" required>
                                <option value="">Select Day</option>
                                <option value="Monday">Monday</option>
                                <option value="Tuesday">Tuesday</option>
                                <option value="Wednesday">Wednesday</option>
                                <option value="Thursday">Thursday</option>
                                <option value="Friday">Friday</option>
                                <option value="Saturday">Saturday</option>
                            </select>
                        </div>

                        <div class="form-group">
                            <label for="edit_schedule_time">Start Time</label>
                            <input type="time" id="edit_schedule_time" name="schedule_time" required>
                        </div>

                        <div class="form-group">
                            <label for="edit_schedule_end_time">End Time</label>
                            <input type="time" id="edit_schedule_end_time" name="schedule_end_time" required>
                        </div>

                        <div class="modal-actions full-width">
                            <button type="button" class="btn-secondary" onclick="closeModal('editClassModal')">Cancel</button>
                            <button type="submit" class="btn-primary">Save Changes</button>
                        </div>
                    </form>
                </div>
            </div>
        </section>
    </main>

    <script>
        const classLookup = <?php
            $class_lookup_query = "SELECT class_id, class_name, subject_id, instructor_id, schedule_day, schedule_time, schedule_end_time FROM classes";
            $class_lookup_stmt = $conn->prepare($class_lookup_query);
            $class_lookup_stmt->execute();
            $class_lookup_result = $class_lookup_stmt->get_result();
            $class_lookup = [];
            while ($class_lookup_row = $class_lookup_result->fetch_assoc()) {
                $class_lookup[(int)$class_lookup_row['class_id']] = $class_lookup_row;
            }
            echo json_encode($class_lookup);
        ?>;

        function openModal(modalId) {
            const modal = document.getElementById(modalId);
            if (modal) {
                modal.classList.add('show');
            }
        }

        function closeModal(modalId) {
            const modal = document.getElementById(modalId);
            if (modal) {
                modal.classList.remove('show');
            }
        }

        function openEditClassModal(button) {
            const classId = button.dataset.classId || '';
            const classData = classLookup[classId] || null;
            if (!classData) {
                return;
            }

            document.getElementById('edit_class_id').value = classId;
            document.getElementById('edit_class_name').value = classData.class_name || '';
            document.getElementById('edit_subject_id').value = classData.subject_id || '';
            document.getElementById('edit_instructor_id').value = classData.instructor_id || '';
            document.getElementById('edit_schedule_day').value = classData.schedule_day || '';
            document.getElementById('edit_schedule_time').value = (classData.schedule_time || '').toString().substring(0, 5);
            document.getElementById('edit_schedule_end_time').value = (classData.schedule_end_time || '').toString().substring(0, 5);

            openModal('editClassModal');
        }

        window.addEventListener('click', function (event) {
            document.querySelectorAll('.modal-overlay.show').forEach(function (modal) {
                if (event.target === modal) {
                    modal.classList.remove('show');
                }
            });
        });
    </script>

    <?php require_once __DIR__ . '/../includes/footer.php'; ?>
</body>
</html>
