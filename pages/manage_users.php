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

// Handle user operations
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['action'])) {
    if ($_POST['action'] == 'create') {
        $username = sanitize($_POST['username'] ?? '');
        $email = sanitize($_POST['email'] ?? '');
        $role = sanitize($_POST['role'] ?? '');
        $first_name = sanitize($_POST['first_name'] ?? '');
        $last_name = sanitize($_POST['last_name'] ?? '');
        $student_number_input = sanitize($_POST['student_number'] ?? '');
        $password = $_POST['password'] ?? '';
        
        if (empty($username) || empty($password) || empty($role)) {
            $error = 'Username, password, and role are required.';
        } elseif ($role === 'student' && empty($student_number_input)) {
            $error = 'Student ID is required for student accounts.';
        } elseif ($role === 'student' && !preg_match('/^\d{4}-\d{5}$/', $student_number_input)) {
            $error = 'Student ID must be in format YYYY-NNNNN (example: 2023-33421).';
        } elseif (strlen($password) < 8) {
            $error = 'Password must be at least 8 characters.';
        } else {
            // Check if username exists
            $check_query = "SELECT user_id FROM users WHERE username = ?";
            $check_stmt = $conn->prepare($check_query);
            $check_stmt->bind_param("s", $username);
            $check_stmt->execute();
            
            if ($check_stmt->get_result()->num_rows > 0) {
                $error = 'Username already exists.';
            } elseif ($role === 'student') {
                $check_student_query = "SELECT student_id FROM students WHERE student_number = ?";
                $check_student_stmt = $conn->prepare($check_student_query);
                $check_student_stmt->bind_param("s", $student_number_input);
                $check_student_stmt->execute();

                if ($check_student_stmt->get_result()->num_rows > 0) {
                    $error = 'Student ID already exists.';
                }
            }

            if (empty($error)) {
                $user_id = createUser($conn, $username, $password, $email, $role, $first_name, $last_name);
                
                if ($role == 'student' && $user_id) {
                    $student_id_encrypted = encryptValue($student_number_input);
                    $student_insert = "INSERT INTO students (user_id, student_number, student_id_encrypted) VALUES (?, ?, ?)";
                    $student_stmt = $conn->prepare($student_insert);
                    $student_stmt->bind_param("iss", $user_id, $student_number_input, $student_id_encrypted);
                    if (!$student_stmt->execute()) {
                        $delete_user_query = "DELETE FROM users WHERE user_id = ?";
                        $delete_user_stmt = $conn->prepare($delete_user_query);
                        $delete_user_stmt->bind_param("i", $user_id);
                        $delete_user_stmt->execute();
                        $error = 'Unable to save Student ID.';
                    }
                }
            } else {
                if (empty($error)) {
                    $success = 'User created successfully!';
                }
            }
        }
    } elseif ($_POST['action'] == 'update') {
        $user_id = (int)($_POST['user_id'] ?? 0);
        $username = sanitize($_POST['username'] ?? '');
        $email = sanitize($_POST['email'] ?? '');
        $role = sanitize($_POST['role'] ?? '');
        $first_name = sanitize($_POST['first_name'] ?? '');
        $last_name = sanitize($_POST['last_name'] ?? '');
        $student_number_input = sanitize($_POST['student_number'] ?? '');
        $password = $_POST['password'] ?? '';
        $existing_student = null;

        if ($user_id <= 0 || empty($username) || empty($role)) {
            $error = 'User ID, username, and role are required.';
        } else {
            if ($role === 'student') {
                $existing_student_query = "SELECT student_id, student_number FROM students WHERE user_id = ?";
                $existing_student_stmt = $conn->prepare($existing_student_query);
                $existing_student_stmt->bind_param("i", $user_id);
                $existing_student_stmt->execute();
                $existing_student = $existing_student_stmt->get_result()->fetch_assoc();

                if (empty($student_number_input) && !$existing_student) {
                    $error = 'Student ID is required for student accounts.';
                } elseif (!empty($student_number_input) && !preg_match('/^\d{4}-\d{5}$/', $student_number_input)) {
                    $error = 'Student ID must be in format YYYY-NNNNN (example: 2023-33421).';
                } elseif (!empty($student_number_input)) {
                    $student_id_unique_query = "SELECT st.student_id
                                                FROM students st
                                                JOIN users u ON st.user_id = u.user_id
                                                WHERE st.student_number = ? AND u.user_id != ?";
                    $student_id_unique_stmt = $conn->prepare($student_id_unique_query);
                    $student_id_unique_stmt->bind_param("si", $student_number_input, $user_id);
                    $student_id_unique_stmt->execute();
                    if ($student_id_unique_stmt->get_result()->num_rows > 0) {
                        $error = 'Student ID already exists.';
                    }
                }
            }

            if (!empty($error)) {
                // Do not continue update if student ID validation fails
            }

            $check_query = "SELECT user_id FROM users WHERE username = ? AND user_id != ?";
            $check_stmt = $conn->prepare($check_query);
            $check_stmt->bind_param("si", $username, $user_id);
            $check_stmt->execute();

            if (empty($error) && $check_stmt->get_result()->num_rows > 0) {
                $error = 'Username already exists.';
            } else {
                if (!empty($password)) {
                    if (strlen($password) < 8) {
                        $error = 'New password must be at least 8 characters.';
                    } else {
                        $hashed_password = password_hash($password, PASSWORD_BCRYPT);
                        $update_query = "UPDATE users
                                         SET username = ?, email = ?, role = ?, first_name = ?, last_name = ?, password = ?
                                         WHERE user_id = ?";
                        $update_stmt = $conn->prepare($update_query);
                        $update_stmt->bind_param("ssssssi", $username, $email, $role, $first_name, $last_name, $hashed_password, $user_id);
                    }
                } else {
                    $update_query = "UPDATE users
                                     SET username = ?, email = ?, role = ?, first_name = ?, last_name = ?
                                     WHERE user_id = ?";
                    $update_stmt = $conn->prepare($update_query);
                    $update_stmt->bind_param("sssssi", $username, $email, $role, $first_name, $last_name, $user_id);
                }

                if (empty($error) && $update_stmt->execute()) {
                    if ($role === 'student') {
                        $final_student_number = !empty($student_number_input)
                            ? $student_number_input
                            : ($existing_student['student_number'] ?? '');

                        if (!empty($final_student_number)) {
                            $student_id_encrypted = encryptValue($final_student_number);
                            if ($existing_student) {
                                $student_update_query = "UPDATE students SET student_number = ?, student_id_encrypted = ? WHERE user_id = ?";
                                $student_update_stmt = $conn->prepare($student_update_query);
                                $student_update_stmt->bind_param("ssi", $final_student_number, $student_id_encrypted, $user_id);
                                $student_update_stmt->execute();
                            } else {
                                $student_insert = "INSERT INTO students (user_id, student_number, student_id_encrypted) VALUES (?, ?, ?)";
                                $student_stmt = $conn->prepare($student_insert);
                                $student_stmt->bind_param("iss", $user_id, $final_student_number, $student_id_encrypted);
                                $student_stmt->execute();
                            }
                        }
                    }

                    $success = 'User updated successfully!';
                } elseif (empty($error)) {
                    $error = 'Error updating user.';
                }
            }
        }
    } elseif ($_POST['action'] == 'enroll') {
        $student_id = (int)($_POST['student_id'] ?? 0);
        $class_id = (int)($_POST['class_id'] ?? 0);

        if ($student_id <= 0 || $class_id <= 0) {
            $error = 'Please select both student and class.';
        } else {
            $enroll_query = "INSERT INTO class_enrollments (class_id, student_id) VALUES (?, ?)";
            $enroll_stmt = $conn->prepare($enroll_query);
            $enroll_stmt->bind_param("ii", $class_id, $student_id);

            try {
                if ($enroll_stmt->execute()) {
                    $success = 'Student enrolled successfully!';
                } else {
                    $error = 'Error enrolling student.';
                }
            } catch (mysqli_sql_exception $exception) {
                if ((int)$exception->getCode() === 1062) {
                    $error = 'Student is already enrolled in this class.';
                } else {
                    $error = 'Error enrolling student.';
                }
            }
        }
    } elseif ($_POST['action'] == 'approve') {
        $user_id = (int)($_POST['user_id'] ?? 0);
        if ($user_id <= 0) {
            $error = 'Invalid user selected.';
        } else {
            $approve_query = "UPDATE users SET is_approved = 1 WHERE user_id = ? AND role = 'student'";
            $approve_stmt = $conn->prepare($approve_query);
            $approve_stmt->bind_param("i", $user_id);
            if ($approve_stmt->execute() && $approve_stmt->affected_rows > 0) {
                $success = 'Student account approved successfully!';
            } else {
                $error = 'Unable to approve student account.';
            }
        }
    } elseif ($_POST['action'] == 'delete') {
        $user_id = $_POST['user_id'] ?? '';
        if (!empty($user_id)) {
            if (deleteUser($conn, $user_id)) {
                $success = 'User deleted successfully!';
            }
        }
    }
}

// Get users table data
$users_query = "SELECT u.*, st.student_id, st.student_number
                FROM users u
                LEFT JOIN students st ON u.user_id = st.user_id
                ORDER BY u.created_at DESC";
$users_stmt = $conn->prepare($users_query);
$users_stmt->execute();
$users_result = $users_stmt->get_result();

// Students for enrollment modal
$students_query = "SELECT st.student_id, st.student_number, u.first_name, u.last_name
                   FROM students st
                   JOIN users u ON st.user_id = u.user_id
                   ORDER BY u.last_name, u.first_name";
$students_stmt = $conn->prepare($students_query);
$students_stmt->execute();
$students_result = $students_stmt->get_result();

// Classes (with subject) for enrollment modal
$classes_query = "SELECT c.class_id, c.class_name, s.subject_code, s.subject_name
                  FROM classes c
                  JOIN subjects s ON c.subject_id = s.subject_id
                  ORDER BY s.subject_name, c.class_name";
$classes_stmt = $conn->prepare($classes_query);
$classes_stmt->execute();
$classes_result = $classes_stmt->get_result();

// Enrollment summary per student (for Enroll column modal view)
$enrollment_summary_query = "SELECT ce.student_id, s.subject_code, s.subject_name, c.class_name
                             FROM class_enrollments ce
                             JOIN classes c ON ce.class_id = c.class_id
                             JOIN subjects s ON c.subject_id = s.subject_id
                             ORDER BY s.subject_name, c.class_name";
$enrollment_summary_stmt = $conn->prepare($enrollment_summary_query);
$enrollment_summary_stmt->execute();
$enrollment_summary_result = $enrollment_summary_stmt->get_result();

$enrollment_map = [];
while ($enrollment_row = $enrollment_summary_result->fetch_assoc()) {
    $student_key = (int)$enrollment_row['student_id'];
    if (!isset($enrollment_map[$student_key])) {
        $enrollment_map[$student_key] = [];
    }

    $enrollment_map[$student_key][] = $enrollment_row['subject_code'] . ' - ' . $enrollment_row['subject_name'] . ' | ' . $enrollment_row['class_name'];
}

// Subject handled map per instructor:
// 1) classes actually handled by instructor
// 2) assigned subjects without any class handled yet (shows "No class yet")
$instructor_subjects_query = "
    SELECT
        c.instructor_id,
        s.subject_code,
        s.subject_name,
        c.class_name,
        0 AS no_class_yet
    FROM classes c
    JOIN subjects s ON s.subject_id = c.subject_id

    UNION ALL

    SELECT
        s.created_by AS instructor_id,
        s.subject_code,
        s.subject_name,
        NULL AS class_name,
        1 AS no_class_yet
    FROM subjects s
    JOIN users u ON u.user_id = s.created_by AND u.role = 'instructor'
    WHERE s.created_by IS NOT NULL
      AND NOT EXISTS (
          SELECT 1
          FROM classes c2
          WHERE c2.subject_id = s.subject_id
            AND c2.instructor_id = s.created_by
      )

    ORDER BY subject_name, class_name
";
$instructor_subjects_stmt = $conn->prepare($instructor_subjects_query);
$instructor_subjects_stmt->execute();
$instructor_subjects_result = $instructor_subjects_stmt->get_result();

$instructor_subjects_map = [];
while ($instructor_row = $instructor_subjects_result->fetch_assoc()) {
    $instructor_key = (int)$instructor_row['instructor_id'];
    if ($instructor_key <= 0) {
        continue;
    }

    if (!isset($instructor_subjects_map[$instructor_key])) {
        $instructor_subjects_map[$instructor_key] = [];
    }

    $label = $instructor_row['subject_code'] . ' - ' . $instructor_row['subject_name'];
    if ((int)$instructor_row['no_class_yet'] === 1 || empty($instructor_row['class_name'])) {
        $label .= ' | No class yet';
    } else {
        $label .= ' | ' . $instructor_row['class_name'];
    }

    $instructor_subjects_map[$instructor_key][] = $label;
}

foreach ($instructor_subjects_map as $key => $labels) {
    $instructor_subjects_map[$key] = array_values(array_unique($labels));
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Users - Attendance System</title>
    <link rel="stylesheet" href="<?php echo getBaseUrl(); ?>assets/css/style.css">
</head>
<body>
    <?php require_once __DIR__ . '/../includes/header.php'; ?>

    <main class="main-content">
        <section class="content-section">
            <h2>Manage Users</h2>

            <?php if (!empty($error)): ?>
                <div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div>
            <?php endif; ?>

            <?php if (!empty($success)): ?>
                <div class="alert alert-success"><?php echo htmlspecialchars($success); ?></div>
            <?php endif; ?>

            <div class="action-buttons" style="margin-top: 0; margin-bottom: 24px;">
                <button type="button" class="btn-primary" onclick="openModal('addUserModal')">+ Add User</button>
                <button type="button" class="btn-secondary" onclick="openModal('enrollModal')">Enroll Student</button>
                <div class="form-group" style="margin: 0; min-width: 220px;">
                    <select id="roleFilter" onchange="filterUsersByRole()">
                        <option value="student" selected>Student</option>
                        <option value="instructor">Instructor</option>
                        <option value="admin">Admin</option>
                    </select>
                </div>
            </div>

            <div class="users-table">
                <h3>User List</h3>
                <table>
                    <thead>
                        <tr>
                            <th>Name</th>
                            <th>Username</th>
                            <th>Email</th>
                            <th>Role</th>
                            <th>Actions</th>
                            <th id="subjectsColumnHeader">Enrolled Subjects</th>
                        </tr>
                    </thead>
                    <tbody id="usersTableBody">
                        <?php while ($user = $users_result->fetch_assoc()): ?>
                            <tr data-role="<?php echo htmlspecialchars($user['role']); ?>">
                                <td><?php echo htmlspecialchars($user['first_name'] . ' ' . $user['last_name']); ?></td>
                                <td><?php echo htmlspecialchars($user['username']); ?></td>
                                <td><?php echo htmlspecialchars($user['email']); ?></td>
                                <td>
                                    <span class="badge badge-<?php echo $user['role']; ?>"><?php echo ucfirst($user['role']); ?></span>
                                    <?php if ($user['role'] === 'student'): ?>
                                        <div class="text-muted" style="font-size: 12px; margin-top: 4px; color: <?php echo ((int)$user['is_approved'] === 1) ? '#27ae60' : '#f39c12'; ?>;">
                                            <?php echo ((int)$user['is_approved'] === 1) ? 'Approved' : 'Pending Approval'; ?>
                                        </div>
                                    <?php endif; ?>
                                    <?php if ($user['role'] === 'student' && !empty($user['student_number'])): ?>
                                        <div class="text-muted" style="font-size: 12px; margin-top: 4px;">
                                            <?php echo htmlspecialchars($user['student_number']); ?>
                                        </div>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($user['role'] === 'student' && (int)$user['is_approved'] !== 1): ?>
                                        <form method="POST" style="display: inline; margin-right: 6px;">
                                            <input type="hidden" name="action" value="approve">
                                            <input type="hidden" name="user_id" value="<?php echo (int)$user['user_id']; ?>">
                                            <button type="submit" class="btn-primary btn-small">Approve</button>
                                        </form>
                                    <?php endif; ?>
                                    <button
                                        type="button"
                                        class="btn-secondary btn-small"
                                        onclick="openEditModal(this)"
                                        data-user-id="<?php echo (int)$user['user_id']; ?>"
                                        data-first-name="<?php echo htmlspecialchars($user['first_name'], ENT_QUOTES); ?>"
                                        data-last-name="<?php echo htmlspecialchars($user['last_name'], ENT_QUOTES); ?>"
                                        data-email="<?php echo htmlspecialchars($user['email'], ENT_QUOTES); ?>"
                                        data-username="<?php echo htmlspecialchars($user['username'], ENT_QUOTES); ?>"
                                        data-role="<?php echo htmlspecialchars($user['role'], ENT_QUOTES); ?>"
                                        data-student-number="<?php echo htmlspecialchars($user['student_number'] ?? '', ENT_QUOTES); ?>"
                                    >Edit</button>

                                    <?php if ($user['user_id'] != $current_user['user_id']): ?>
                                        <form method="POST" style="display: inline;">
                                            <input type="hidden" name="action" value="delete">
                                            <input type="hidden" name="user_id" value="<?php echo $user['user_id']; ?>">
                                            <button type="submit" class="btn-danger" onclick="return confirm('Are you sure?');">Delete</button>
                                        </form>
                                    <?php else: ?>
                                        <span class="text-muted">Current User</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($user['role'] === 'student' && !empty($user['student_id'])): ?>
                                        <?php
                                            $student_subjects = $enrollment_map[(int)$user['student_id']] ?? [];
                                            $subjects_json = htmlspecialchars(json_encode($student_subjects), ENT_QUOTES, 'UTF-8');
                                            $student_name = htmlspecialchars($user['first_name'] . ' ' . $user['last_name'], ENT_QUOTES, 'UTF-8');
                                        ?>
                                        <button
                                            type="button"
                                            class="btn-primary btn-small"
                                            onclick="openSubjectsViewModal(this)"
                                            data-user-name="<?php echo $student_name; ?>"
                                            data-mode="enrolled"
                                            data-empty-label="No subjects enrolled"
                                            data-subjects="<?php echo $subjects_json; ?>"
                                        >View</button>
                                    <?php elseif ($user['role'] === 'instructor'): ?>
                                        <?php
                                            $instructor_subjects = $instructor_subjects_map[(int)$user['user_id']] ?? [];
                                            $instructor_subjects_json = htmlspecialchars(json_encode($instructor_subjects), ENT_QUOTES, 'UTF-8');
                                            $instructor_name = htmlspecialchars($user['first_name'] . ' ' . $user['last_name'], ENT_QUOTES, 'UTF-8');
                                        ?>
                                        <button
                                            type="button"
                                            class="btn-primary btn-small"
                                            onclick="openSubjectsViewModal(this)"
                                            data-user-id="<?php echo (int)$user['user_id']; ?>"
                                            data-user-name="<?php echo $instructor_name; ?>"
                                            data-mode="handled"
                                            data-empty-label="No subjects handled"
                                            data-subjects="<?php echo $instructor_subjects_json; ?>"
                                        >View</button>
                                    <?php else: ?>
                                        <span class="text-muted">N/A</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endwhile; ?>
                        <tr id="noUsersRow" style="display: none;">
                            <td colspan="6" class="no-data">No users found for selected role.</td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div class="action-buttons">
                <a href="<?php echo getBaseUrl(); ?>pages/admin_dashboard.php" class="btn-secondary">Back to Dashboard</a>
            </div>

            <div id="addUserModal" class="modal-overlay">
                <div class="modal-card">
                    <div class="modal-header">
                        <h3>Create New User</h3>
                        <button type="button" class="modal-close" onclick="closeModal('addUserModal')">&times;</button>
                    </div>
                    <form method="POST" class="modal-form-grid">
                        <input type="hidden" name="action" value="create">

                        <div class="form-group">
                            <label for="add_first_name">First Name</label>
                            <input type="text" id="add_first_name" name="first_name" required>
                        </div>

                        <div class="form-group">
                            <label for="add_last_name">Last Name</label>
                            <input type="text" id="add_last_name" name="last_name" required>
                        </div>

                        <div class="form-group">
                            <label for="add_email">Email</label>
                            <input type="email" id="add_email" name="email" required>
                        </div>

                        <div class="form-group">
                            <label for="add_username">Username</label>
                            <input type="text" id="add_username" name="username" required>
                        </div>

                        <div class="form-group">
                            <label for="add_password">Password</label>
                            <input type="password" id="add_password" name="password" minlength="8" required>
                            <small class="text-muted">Minimum 8 characters</small>
                        </div>

                        <div class="form-group">
                            <label for="add_role">Role</label>
                            <select id="add_role" name="role" required onchange="toggleStudentIdFields('add')">
                                <option value="">Select Role</option>
                                <option value="admin">Admin</option>
                                <option value="instructor">Instructor</option>
                                <option value="student">Student</option>
                            </select>
                        </div>

                        <div class="form-group full-width" id="add_student_id_group" style="display: none;">
                            <label for="add_student_number">Student ID</label>
                            <input type="text" id="add_student_number" name="student_number" pattern="\d{4}-\d{5}" title="Format: YYYY-NNNNN (example: 2023-33421)">
                            <small class="text-muted">Format: 2023-33421</small>
                        </div>

                        <div class="modal-actions full-width">
                            <button type="button" class="btn-secondary" onclick="closeModal('addUserModal')">Cancel</button>
                            <button type="submit" class="btn-primary">Create User</button>
                        </div>
                    </form>
                </div>
            </div>

            <div id="editUserModal" class="modal-overlay">
                <div class="modal-card">
                    <div class="modal-header">
                        <h3>Edit User</h3>
                        <button type="button" class="modal-close" onclick="closeModal('editUserModal')">&times;</button>
                    </div>
                    <form method="POST" class="modal-form-grid">
                        <input type="hidden" name="action" value="update">
                        <input type="hidden" name="user_id" id="edit_user_id">

                        <div class="form-group">
                            <label for="edit_first_name">First Name</label>
                            <input type="text" id="edit_first_name" name="first_name" required>
                        </div>

                        <div class="form-group">
                            <label for="edit_last_name">Last Name</label>
                            <input type="text" id="edit_last_name" name="last_name" required>
                        </div>

                        <div class="form-group">
                            <label for="edit_email">Email</label>
                            <input type="email" id="edit_email" name="email" required>
                        </div>

                        <div class="form-group">
                            <label for="edit_username">Username</label>
                            <input type="text" id="edit_username" name="username" required>
                        </div>

                        <div class="form-group">
                            <label for="edit_role">Role</label>
                            <select id="edit_role" name="role" required onchange="toggleStudentIdFields('edit')">
                                <option value="admin">Admin</option>
                                <option value="instructor">Instructor</option>
                                <option value="student">Student</option>
                            </select>
                        </div>

                        <div class="form-group full-width" id="edit_student_id_group" style="display: none;">
                            <label for="edit_student_number">Student ID</label>
                            <input type="text" id="edit_student_number" name="student_number" pattern="\d{4}-\d{5}" title="Format: YYYY-NNNNN (example: 2023-33421)">
                            <small class="text-muted">Format: 2023-33421</small>
                        </div>

                        <div class="form-group full-width">
                            <label for="edit_password">New Password (optional)</label>
                            <input type="password" id="edit_password" name="password" minlength="8" placeholder="Leave blank to keep current password">
                            <small class="text-muted">If set, minimum 8 characters</small>
                        </div>

                        <div class="modal-actions full-width">
                            <button type="button" class="btn-secondary" onclick="closeModal('editUserModal')">Cancel</button>
                            <button type="submit" class="btn-primary">Save Changes</button>
                        </div>
                    </form>
                </div>
            </div>

            <div id="enrollModal" class="modal-overlay">
                <div class="modal-card">
                    <div class="modal-header">
                        <h3>Enroll Student to Subject</h3>
                        <button type="button" class="modal-close" onclick="closeModal('enrollModal')">&times;</button>
                    </div>
                    <form method="POST" class="modal-form-grid">
                        <input type="hidden" name="action" value="enroll">

                        <div class="form-group">
                            <label for="enroll_student_id">Student</label>
                            <select id="enroll_student_id" name="student_id" required>
                                <option value="">Select Student</option>
                                <?php while ($student = $students_result->fetch_assoc()): ?>
                                    <option value="<?php echo (int)$student['student_id']; ?>">
                                        <?php echo htmlspecialchars($student['student_number'] . ' - ' . $student['last_name'] . ', ' . $student['first_name']); ?>
                                    </option>
                                <?php endwhile; ?>
                            </select>
                        </div>

                        <div class="form-group">
                            <label for="enroll_class_id">Class / Subject</label>
                            <select id="enroll_class_id" name="class_id" required>
                                <option value="">Select Class</option>
                                <?php while ($class = $classes_result->fetch_assoc()): ?>
                                    <option value="<?php echo (int)$class['class_id']; ?>">
                                        <?php echo htmlspecialchars($class['subject_code'] . ' - ' . $class['subject_name'] . ' | ' . $class['class_name']); ?>
                                    </option>
                                <?php endwhile; ?>
                            </select>
                        </div>

                        <div class="modal-actions full-width">
                            <button type="button" class="btn-secondary" onclick="closeModal('enrollModal')">Cancel</button>
                            <button type="submit" class="btn-primary">Enroll</button>
                        </div>
                    </form>
                </div>
            </div>

            <div id="viewEnrollmentsModal" class="modal-overlay">
                <div class="modal-card">
                    <div class="modal-header">
                        <h3 id="enrolledModalTitle">Enrolled Subjects</h3>
                        <button type="button" class="modal-close" onclick="closeModal('viewEnrollmentsModal')">&times;</button>
                    </div>

                    <div id="enrolledSubjectsContainer" class="info-section" style="margin-top: 0;">
                        <ul id="enrolledSubjectsList"></ul>
                    </div>

                    <div class="modal-actions">
                        <button type="button" class="btn-secondary" onclick="closeModal('viewEnrollmentsModal')">Close</button>
                    </div>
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

        function openEditModal(button) {
            document.getElementById('edit_user_id').value = button.dataset.userId || '';
            document.getElementById('edit_first_name').value = button.dataset.firstName || '';
            document.getElementById('edit_last_name').value = button.dataset.lastName || '';
            document.getElementById('edit_email').value = button.dataset.email || '';
            document.getElementById('edit_username').value = button.dataset.username || '';
            document.getElementById('edit_role').value = button.dataset.role || 'student';
            document.getElementById('edit_student_number').value = button.dataset.studentNumber || '';
            document.getElementById('edit_password').value = '';
            toggleStudentIdFields('edit');
            openModal('editUserModal');
        }

        function toggleStudentIdFields(prefix) {
            const roleField = document.getElementById(prefix + '_role');
            const studentIdGroup = document.getElementById(prefix + '_student_id_group');
            const studentIdInput = document.getElementById(prefix + '_student_number');

            if (!roleField || !studentIdGroup || !studentIdInput) {
                return;
            }

            const isStudent = roleField.value === 'student';
            studentIdGroup.style.display = isStudent ? '' : 'none';
            studentIdInput.required = isStudent;

            if (!isStudent) {
                studentIdInput.value = '';
            }
        }

        function openEnrollModal(studentId) {
            const studentSelect = document.getElementById('enroll_student_id');
            if (studentSelect && studentId) {
                studentSelect.value = studentId;
            }
            openModal('enrollModal');
        }

        function openSubjectsViewModal(button) {
            const userName = button.dataset.userName || 'User';
            const mode = button.dataset.mode || 'enrolled';
            const emptyLabel = button.dataset.emptyLabel || 'No subjects found';
            const subjectsRaw = button.dataset.subjects || '[]';

            let subjects = [];
            try {
                subjects = JSON.parse(subjectsRaw);
            } catch (error) {
                subjects = [];
            }

            const title = document.getElementById('enrolledModalTitle');
            const list = document.getElementById('enrolledSubjectsList');

            if (title) {
                title.textContent = (mode === 'handled' ? 'Subjects Handled - ' : 'Enrolled Subjects - ') + userName;
            }

            if (list) {
                list.innerHTML = '';
                if (subjects.length === 0) {
                    const emptyItem = document.createElement('li');
                    emptyItem.textContent = emptyLabel;
                    list.appendChild(emptyItem);
                } else {
                    subjects.forEach(function(subjectLabel) {
                        const item = document.createElement('li');
                        item.textContent = subjectLabel;
                        list.appendChild(item);
                    });
                }
            }

            openModal('viewEnrollmentsModal');
        }

        function filterUsersByRole() {
            const filterSelect = document.getElementById('roleFilter');
            const selectedRole = filterSelect ? filterSelect.value : 'student';
            const rows = document.querySelectorAll('#usersTableBody tr[data-role]');
            const noUsersRow = document.getElementById('noUsersRow');
            const subjectsHeader = document.getElementById('subjectsColumnHeader');

            let visibleCount = 0;

            rows.forEach(function(row) {
                const rowRole = row.getAttribute('data-role');
                const shouldShow = rowRole === selectedRole;
                row.style.display = shouldShow ? '' : 'none';
                if (shouldShow) {
                    visibleCount++;
                }
            });

            if (noUsersRow) {
                noUsersRow.style.display = visibleCount === 0 ? '' : 'none';
            }

            if (subjectsHeader) {
                if (selectedRole === 'instructor') {
                    subjectsHeader.textContent = 'Subjects Handled';
                } else if (selectedRole === 'student') {
                    subjectsHeader.textContent = 'Enrolled Subjects';
                } else {
                    subjectsHeader.textContent = 'Subjects';
                }
            }
        }

        document.addEventListener('DOMContentLoaded', function () {
            filterUsersByRole();
            toggleStudentIdFields('add');
            toggleStudentIdFields('edit');
        });

        window.addEventListener('click', function(event) {
            document.querySelectorAll('.modal-overlay.show').forEach(function(modal) {
                if (event.target === modal) {
                    modal.classList.remove('show');
                }
            });
        });
    </script>

    <?php require_once __DIR__ . '/../includes/footer.php'; ?>
</body>
</html>
