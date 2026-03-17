<?php
require_once __DIR__ . '/../includes/init.php';

if (!isLoggedIn()) {
    redirect(getBaseUrl() . 'login.php');
}

$session_role = $_SESSION['user_role'] ?? '';
$session_user_id = (int)($_SESSION['user_id'] ?? 0);
$can_manage_subjects = $session_role === 'admin' || ($session_role === 'instructor' && hasModuleAccess($conn, 'instructor', 'subjects', $session_user_id));

if (!$can_manage_subjects) {
    redirect(getBaseUrl() . 'login.php');
}

$current_user = getCurrentUser($conn);
$error = '';
$success = '';

// Get instructors for dropdowns
$instructors_query = "SELECT user_id, first_name, last_name FROM users WHERE role = 'instructor' ORDER BY last_name, first_name";
$instructors_stmt = $conn->prepare($instructors_query);
$instructors_stmt->execute();
$instructors_result = $instructors_stmt->get_result();

$instructors = [];
while ($ins = $instructors_result->fetch_assoc()) {
    $instructors[] = $ins;
}

// Handle subject operations
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (isset($_POST['action'])) {
        if ($_POST['action'] == 'create') {
            $subject_name = sanitize($_POST['subject_name'] ?? '');
            $subject_code = sanitize($_POST['subject_code'] ?? '');
            $description = sanitize($_POST['description'] ?? '');
            $instructor_id = (int)($_POST['instructor_id'] ?? 0);
            
            if (empty($subject_name) || empty($subject_code) || $instructor_id <= 0) {
                $error = 'Subject name, code, and instructor are required.';
            } else {
                $check_instructor_query = "SELECT user_id FROM users WHERE user_id = ? AND role = 'instructor'";
                $check_instructor_stmt = $conn->prepare($check_instructor_query);
                $check_instructor_stmt->bind_param("i", $instructor_id);
                $check_instructor_stmt->execute();

                if ($check_instructor_stmt->get_result()->num_rows === 0) {
                    $error = 'Invalid instructor selected.';
                } else {
                    if (createSubject($conn, $subject_name, $subject_code, $description, $instructor_id)) {
                        $success = 'Subject created successfully!';
                    } else {
                        $error = 'Error creating subject.';
                    }
                }
            }
        } elseif ($_POST['action'] == 'update') {
            $subject_id = (int)($_POST['subject_id'] ?? 0);
            $subject_name = sanitize($_POST['subject_name'] ?? '');
            $subject_code = sanitize($_POST['subject_code'] ?? '');
            $description = sanitize($_POST['description'] ?? '');
            $instructor_id = (int)($_POST['instructor_id'] ?? 0);

            if ($subject_id <= 0 || empty($subject_name) || empty($subject_code) || $instructor_id <= 0) {
                $error = 'Subject name, code, and instructor are required.';
            } else {
                $check_instructor_query = "SELECT user_id FROM users WHERE user_id = ? AND role = 'instructor'";
                $check_instructor_stmt = $conn->prepare($check_instructor_query);
                $check_instructor_stmt->bind_param("i", $instructor_id);
                $check_instructor_stmt->execute();

                if ($check_instructor_stmt->get_result()->num_rows === 0) {
                    $error = 'Invalid instructor selected.';
                } else {
                    $update_query = "UPDATE subjects
                                     SET subject_name = ?, subject_code = ?, description = ?, created_by = ?
                                     WHERE subject_id = ?";
                    $update_stmt = $conn->prepare($update_query);
                    $update_stmt->bind_param("sssii", $subject_name, $subject_code, $description, $instructor_id, $subject_id);

                    if ($update_stmt->execute()) {
                        $success = 'Subject updated successfully!';
                    } else {
                        $error = 'Error updating subject.';
                    }
                }
            }
        } elseif ($_POST['action'] == 'delete') {
            $subject_id = $_POST['subject_id'] ?? '';
            if (!empty($subject_id)) {
                if (deleteSubject($conn, $subject_id)) {
                    $success = 'Subject deleted successfully (including related classes and attendance records).';
                } else {
                    $error = 'Error deleting subject.';
                }
            }
        }
    }
}

// Get all subjects with assigned instructor
$subjects_query = "SELECT s.*, u.first_name AS instructor_first_name, u.last_name AS instructor_last_name
                   FROM subjects s
                   LEFT JOIN users u ON s.created_by = u.user_id
                   ORDER BY s.subject_name";
$subjects_stmt = $conn->prepare($subjects_query);
$subjects_stmt->execute();
$subjects_result = $subjects_stmt->get_result();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Subjects - Attendance System</title>
    <link rel="stylesheet" href="<?php echo getBaseUrl(); ?>assets/css/style.css">
</head>
<body>
    <?php require_once __DIR__ . '/../includes/header.php'; ?>

    <main class="main-content">
        <section class="content-section">
            <h2>Manage Subjects</h2>

            <?php if (!empty($error)): ?>
                <div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div>
            <?php endif; ?>

            <?php if (!empty($success)): ?>
                <div class="alert alert-success"><?php echo htmlspecialchars($success); ?></div>
            <?php endif; ?>

            <div class="action-buttons" style="margin-top: 0; margin-bottom: 24px;">
                <button type="button" class="btn-primary" onclick="openModal('addSubjectModal')">+ Add Subject</button>
            </div>

            <div class="subjects-table">
                <h3>Subject List</h3>
                <table>
                    <thead>
                        <tr>
                            <th>Name</th>
                            <th>Code</th>
                            <th>Instructor</th>
                            <th>Description</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($subjects_result->num_rows > 0): ?>
                            <?php while ($subject = $subjects_result->fetch_assoc()): ?>
                                <tr>
                                    <td><?php echo htmlspecialchars($subject['subject_name']); ?></td>
                                    <td><?php echo htmlspecialchars($subject['subject_code']); ?></td>
                                    <td>
                                        <?php
                                            $instructor_name = trim(($subject['instructor_first_name'] ?? '') . ' ' . ($subject['instructor_last_name'] ?? ''));
                                            echo !empty($instructor_name) ? htmlspecialchars($instructor_name) : '<span class="text-muted">Not assigned</span>';
                                        ?>
                                    </td>
                                    <td><?php echo htmlspecialchars(substr($subject['description'] ?? '', 0, 50)); ?></td>
                                    <td>
                                        <button
                                            type="button"
                                            class="btn-secondary btn-small"
                                            onclick="openEditSubjectModal(this)"
                                            data-subject-id="<?php echo (int)$subject['subject_id']; ?>"
                                            data-subject-name="<?php echo htmlspecialchars($subject['subject_name'], ENT_QUOTES); ?>"
                                            data-subject-code="<?php echo htmlspecialchars($subject['subject_code'], ENT_QUOTES); ?>"
                                            data-description="<?php echo htmlspecialchars($subject['description'] ?? '', ENT_QUOTES); ?>"
                                            data-instructor-id="<?php echo (int)($subject['created_by'] ?? 0); ?>"
                                        >Edit</button>

                                        <form method="POST" style="display: inline;">
                                            <input type="hidden" name="action" value="delete">
                                            <input type="hidden" name="subject_id" value="<?php echo $subject['subject_id']; ?>">
                                            <button type="submit" class="btn-danger" onclick="return confirm('Are you sure?');">Delete</button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="5" class="no-data">No subjects found.</td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <div class="action-buttons">
                <a href="<?php echo getBaseUrl(); ?>pages/<?php echo ($current_user['role'] === 'instructor') ? 'instructor_dashboard.php' : 'admin_dashboard.php'; ?>" class="btn-secondary">Back to Dashboard</a>
            </div>

            <div id="addSubjectModal" class="modal-overlay">
                <div class="modal-card">
                    <div class="modal-header">
                        <h3>Create New Subject</h3>
                        <button type="button" class="modal-close" onclick="closeModal('addSubjectModal')">&times;</button>
                    </div>

                    <form method="POST" class="modal-form-grid">
                        <input type="hidden" name="action" value="create">

                        <div class="form-group">
                            <label for="add_subject_name">Subject Name</label>
                            <input type="text" id="add_subject_name" name="subject_name" required placeholder="e.g., Web Development">
                        </div>

                        <div class="form-group">
                            <label for="add_subject_code">Subject Code</label>
                            <input type="text" id="add_subject_code" name="subject_code" required placeholder="e.g., CS101">
                        </div>

                        <div class="form-group">
                            <label for="add_instructor_id">Instructor</label>
                            <select id="add_instructor_id" name="instructor_id" required>
                                <option value="">Select Instructor</option>
                                <?php foreach ($instructors as $instructor): ?>
                                    <option value="<?php echo (int)$instructor['user_id']; ?>">
                                        <?php echo htmlspecialchars($instructor['last_name'] . ', ' . $instructor['first_name']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="form-group full-width">
                            <label for="add_description">Description</label>
                            <textarea id="add_description" name="description" rows="4" placeholder="Subject description"></textarea>
                        </div>

                        <div class="modal-actions full-width">
                            <button type="button" class="btn-secondary" onclick="closeModal('addSubjectModal')">Cancel</button>
                            <button type="submit" class="btn-primary">Create Subject</button>
                        </div>
                    </form>
                </div>
            </div>

            <div id="editSubjectModal" class="modal-overlay">
                <div class="modal-card">
                    <div class="modal-header">
                        <h3>Edit Subject</h3>
                        <button type="button" class="modal-close" onclick="closeModal('editSubjectModal')">&times;</button>
                    </div>

                    <form method="POST" class="modal-form-grid">
                        <input type="hidden" name="action" value="update">
                        <input type="hidden" name="subject_id" id="edit_subject_id">

                        <div class="form-group">
                            <label for="edit_subject_name">Subject Name</label>
                            <input type="text" id="edit_subject_name" name="subject_name" required>
                        </div>

                        <div class="form-group">
                            <label for="edit_subject_code">Subject Code</label>
                            <input type="text" id="edit_subject_code" name="subject_code" required>
                        </div>

                        <div class="form-group">
                            <label for="edit_instructor_id">Instructor</label>
                            <select id="edit_instructor_id" name="instructor_id" required>
                                <option value="">Select Instructor</option>
                                <?php foreach ($instructors as $instructor): ?>
                                    <option value="<?php echo (int)$instructor['user_id']; ?>">
                                        <?php echo htmlspecialchars($instructor['last_name'] . ', ' . $instructor['first_name']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="form-group full-width">
                            <label for="edit_description">Description</label>
                            <textarea id="edit_description" name="description" rows="4"></textarea>
                        </div>

                        <div class="modal-actions full-width">
                            <button type="button" class="btn-secondary" onclick="closeModal('editSubjectModal')">Cancel</button>
                            <button type="submit" class="btn-primary">Save Changes</button>
                        </div>
                    </form>
                </div>
            </div>
        </section>
    </main>

    <script>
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

        function openEditSubjectModal(button) {
            document.getElementById('edit_subject_id').value = button.dataset.subjectId || '';
            document.getElementById('edit_subject_name').value = button.dataset.subjectName || '';
            document.getElementById('edit_subject_code').value = button.dataset.subjectCode || '';
            document.getElementById('edit_description').value = button.dataset.description || '';
            document.getElementById('edit_instructor_id').value = button.dataset.instructorId || '';
            openModal('editSubjectModal');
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
