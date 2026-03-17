<?php
// Get current user information
function getCurrentUser($conn) {
    if (!isLoggedIn()) {
        return null;
    }
    
    $user_id = $_SESSION['user_id'];
    $query = "SELECT * FROM users WHERE user_id = ?";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    return $result->fetch_assoc();
}

function getInstructorModuleDefinitions() {
    return [
        'dashboard' => ['name' => 'Dashboard'],
        'user_management' => ['name' => 'User Management'],
        'subjects' => ['name' => 'Subjects'],
        'schedules' => ['name' => 'Schedules'],
        'qr_scanner' => ['name' => 'QR Scanner'],
        'attendance' => ['name' => 'Attendance'],
        'reports' => ['name' => 'Reports'],
    ];
}

function getStudentModuleDefinitions() {
    return [
        'dashboard' => ['name' => 'Dashboard'],
        'my_qr_code' => ['name' => 'My QR Code'],
        'my_attendance' => ['name' => 'My Attendance'],
        'reports' => ['name' => 'Reports'],
    ];
}

function getRoleModulePermissions($conn, $role, $definitions) {
    $permissions = [];
    foreach ($definitions as $module_key => $meta) {
        $permissions[$module_key] = false;
    }

    $query = "SELECT module_key, is_enabled FROM module_permissions WHERE role = ?";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("s", $role);
    $stmt->execute();
    $result = $stmt->get_result();

    while ($row = $result->fetch_assoc()) {
        if (isset($permissions[$row['module_key']])) {
            $permissions[$row['module_key']] = (int)$row['is_enabled'] === 1;
        }
    }

    return $permissions;
}

function saveRoleModulePermissions($conn, $role, $definitions, $posted_permissions) {
    foreach ($definitions as $module_key => $meta) {
        $is_enabled = isset($posted_permissions[$module_key]);
        $enabled_int = $is_enabled ? 1 : 0;

        $query = "INSERT INTO module_permissions (module_key, role, is_enabled)
                  VALUES (?, ?, ?)
                  ON DUPLICATE KEY UPDATE is_enabled = VALUES(is_enabled)";
        $stmt = $conn->prepare($query);
        $stmt->bind_param("ssi", $module_key, $role, $enabled_int);
        if (!$stmt->execute()) {
            return false;
        }
    }

    return true;
}

function setRoleModulePermission($conn, $role, $module_key, $is_enabled, $definitions) {
    if (!isset($definitions[$module_key])) {
        return false;
    }

    $enabled_int = $is_enabled ? 1 : 0;
    $query = "INSERT INTO module_permissions (module_key, role, is_enabled)
              VALUES (?, ?, ?)
              ON DUPLICATE KEY UPDATE is_enabled = VALUES(is_enabled)";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("ssi", $module_key, $role, $enabled_int);

    return $stmt->execute();
}

function getInstructorOverridePermissions($conn, $instructor_id, $definitions) {
    $permissions = [];
    foreach ($definitions as $module_key => $meta) {
        $permissions[$module_key] = null;
    }

    $query = "SELECT module_key, is_enabled FROM instructor_module_overrides WHERE instructor_id = ?";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("i", $instructor_id);
    $stmt->execute();
    $result = $stmt->get_result();

    while ($row = $result->fetch_assoc()) {
        if (array_key_exists($row['module_key'], $permissions)) {
            $permissions[$row['module_key']] = (int)$row['is_enabled'] === 1;
        }
    }

    return $permissions;
}

function saveInstructorOverridePermissions($conn, $instructor_id, $definitions, $posted_permissions) {
    foreach ($definitions as $module_key => $meta) {
        $is_enabled = isset($posted_permissions[$module_key]);
        $enabled_int = $is_enabled ? 1 : 0;

        $query = "INSERT INTO instructor_module_overrides (instructor_id, module_key, is_enabled)
                  VALUES (?, ?, ?)
                  ON DUPLICATE KEY UPDATE is_enabled = VALUES(is_enabled)";
        $stmt = $conn->prepare($query);
        $stmt->bind_param("isi", $instructor_id, $module_key, $enabled_int);
        if (!$stmt->execute()) {
            return false;
        }
    }

    return true;
}

function clearInstructorOverridePermissions($conn, $instructor_id) {
    $query = "DELETE FROM instructor_module_overrides WHERE instructor_id = ?";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("i", $instructor_id);
    return $stmt->execute();
}

function hasModuleAccess($conn, $role, $module_key, $user_id = null) {
    if ($role === 'admin') {
        return true;
    }

    if ($role === 'instructor') {
        $definitions = getInstructorModuleDefinitions();
        if (!isset($definitions[$module_key])) {
            return false;
        }

        if ($user_id) {
            $override_query = "SELECT is_enabled FROM instructor_module_overrides WHERE instructor_id = ? AND module_key = ? LIMIT 1";
            $override_stmt = $conn->prepare($override_query);
            $override_stmt->bind_param("is", $user_id, $module_key);
            $override_stmt->execute();
            $override_result = $override_stmt->get_result();

            if ($override_result->num_rows > 0) {
                $override_row = $override_result->fetch_assoc();
                return (int)$override_row['is_enabled'] === 1;
            }
        }

        $general_query = "SELECT is_enabled FROM module_permissions WHERE role = 'instructor' AND module_key = ? LIMIT 1";
        $general_stmt = $conn->prepare($general_query);
        $general_stmt->bind_param("s", $module_key);
        $general_stmt->execute();
        $general_result = $general_stmt->get_result();
        if ($general_result->num_rows === 0) {
            return false;
        }

        return (int)$general_result->fetch_assoc()['is_enabled'] === 1;
    }

    if ($role === 'student') {
        $definitions = getStudentModuleDefinitions();
        if (!isset($definitions[$module_key])) {
            return false;
        }

        $query = "SELECT is_enabled FROM module_permissions WHERE role = 'student' AND module_key = ? LIMIT 1";
        $stmt = $conn->prepare($query);
        $stmt->bind_param("s", $module_key);
        $stmt->execute();
        $result = $stmt->get_result();
        if ($result->num_rows === 0) {
            return false;
        }
        return (int)$result->fetch_assoc()['is_enabled'] === 1;
    }

    return false;
}

// Backward-compatible wrapper for older calls
function isModuleEnabledForRole($conn, $role, $module_key, $user_id = null) {
    return hasModuleAccess($conn, $role, $module_key, $user_id);
}

// Get student by user ID
function getStudentByUserId($conn, $user_id) {
    $query = "SELECT * FROM students WHERE user_id = ?";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    return $result->fetch_assoc();
}

// Get attendance percentage for a student
function getAttendancePercentage($conn, $student_id, $class_id = null) {
    if ($class_id) {
        $query = "SELECT 
                    COUNT(CASE WHEN status = 'present' THEN 1 END) as present_count,
                    COUNT(*) as total_count
                  FROM attendance 
                  WHERE student_id = ? AND class_id = ?";
        $stmt = $conn->prepare($query);
        $stmt->bind_param("ii", $student_id, $class_id);
    } else {
        $query = "SELECT 
                    COUNT(CASE WHEN status = 'present' THEN 1 END) as present_count,
                    COUNT(*) as total_count
                  FROM attendance 
                  WHERE student_id = ?";
        $stmt = $conn->prepare($query);
        $stmt->bind_param("i", $student_id);
    }
    
    $stmt->execute();
    $result = $stmt->get_result();
    $data = $result->fetch_assoc();
    
    if ($data['total_count'] == 0) {
        return 0;
    }
    
    return round(($data['present_count'] / $data['total_count']) * 100, 2);
}

// Get absence count for a student
function getAbsenceCount($conn, $student_id, $class_id = null) {
    if ($class_id) {
        $query = "SELECT COUNT(*) as absence_count 
                  FROM attendance 
                  WHERE student_id = ? AND class_id = ? AND status = 'absent'";
        $stmt = $conn->prepare($query);
        $stmt->bind_param("ii", $student_id, $class_id);
    } else {
        $query = "SELECT COUNT(*) as absence_count 
                  FROM attendance 
                  WHERE student_id = ? AND status = 'absent'";
        $stmt = $conn->prepare($query);
        $stmt->bind_param("i", $student_id);
    }
    
    $stmt->execute();
    $result = $stmt->get_result();
    $data = $result->fetch_assoc();
    
    return $data['absence_count'];
}

// Get late count for a student
function getLateCount($conn, $student_id, $class_id = null) {
    if ($class_id) {
        $query = "SELECT COUNT(*) as late_count
                  FROM attendance
                  WHERE student_id = ? AND class_id = ? AND status = 'late'";
        $stmt = $conn->prepare($query);
        $stmt->bind_param("ii", $student_id, $class_id);
    } else {
        $query = "SELECT COUNT(*) as late_count
                  FROM attendance
                  WHERE student_id = ? AND status = 'late'";
        $stmt = $conn->prepare($query);
        $stmt->bind_param("i", $student_id);
    }

    $stmt->execute();
    $result = $stmt->get_result();
    $data = $result->fetch_assoc();

    return $data['late_count'];
}

// Check if student should receive warning
function shouldReceiveWarning($conn, $student_id, $class_id = null) {
    $absences = getAbsenceCount($conn, $student_id, $class_id);
    return $absences >= 4;
}

// Get instructor's classes
function getInstructorClasses($conn, $instructor_id) {
    $query = "SELECT c.*, s.subject_name, s.subject_code 
              FROM classes c
              JOIN subjects s ON c.subject_id = s.subject_id
              WHERE c.instructor_id = ?
              ORDER BY c.schedule_day, c.schedule_time";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("i", $instructor_id);
    $stmt->execute();
    
    return $stmt->get_result();
}

// Get class students with attendance
function getClassStudents($conn, $class_id, $attendance_date = null) {
    if (!$attendance_date) {
        $attendance_date = date('Y-m-d');
    }
    
    $query = "SELECT 
                st.student_id,
                u.first_name,
                u.last_name,
                st.student_number,
                COALESCE(a.status, 'absent') as attendance_status,
                a.attendance_id
              FROM class_enrollments ce
              JOIN students st ON ce.student_id = st.student_id
              JOIN users u ON st.user_id = u.user_id
              LEFT JOIN attendance a ON ce.class_id = a.class_id 
                AND ce.student_id = a.student_id 
                AND a.attendance_date = ?
              WHERE ce.class_id = ?
              ORDER BY u.last_name, u.first_name";
    
    $stmt = $conn->prepare($query);
    $stmt->bind_param("si", $attendance_date, $class_id);
    $stmt->execute();
    
    return $stmt->get_result();
}

function getClassAttendanceWindowStatus($conn, $class_id, $attendance_date = null) {
    if (!$attendance_date) {
        $attendance_date = date('Y-m-d');
    }

    $schedule_query = "SELECT schedule_day, schedule_time, schedule_end_time FROM classes WHERE class_id = ? LIMIT 1";
    $schedule_stmt = $conn->prepare($schedule_query);
    $schedule_stmt->bind_param("i", $class_id);
    $schedule_stmt->execute();
    $schedule_result = $schedule_stmt->get_result();
    $schedule_row = $schedule_result->fetch_assoc();

    if (!$schedule_row) {
        return ['allowed' => false, 'message' => 'Class not found.'];
    }

    if (empty($schedule_row['schedule_day']) || empty($schedule_row['schedule_time']) || empty($schedule_row['schedule_end_time'])) {
        return ['allowed' => false, 'message' => 'Class schedule window is incomplete. Please set start and end time in Manage Classes.'];
    }

    $today = date('Y-m-d');
    if (defined('ATTENDANCE_ENFORCE_TODAY_ONLY') && ATTENDANCE_ENFORCE_TODAY_ONLY && $attendance_date !== $today) {
        return [
            'allowed' => false,
            'message' => 'Attendance can only be marked for today (' . $today . ').'
        ];
    }

    $selected_day = date('l', strtotime($attendance_date));
    if (strcasecmp($selected_day, $schedule_row['schedule_day']) !== 0) {
        return [
            'allowed' => false,
            'message' => 'Attendance is only allowed on scheduled day: ' . $schedule_row['schedule_day'] . '.'
        ];
    }

    $now_time = date('H:i:s');
    $start_time = $schedule_row['schedule_time'];
    $end_time = $schedule_row['schedule_end_time'];

    if (strcmp($now_time, $start_time) < 0) {
        return [
            'allowed' => false,
            'message' => 'Attendance is not open yet. It starts at ' . date('g:i A', strtotime($start_time)) . '.'
        ];
    }

    if (strcmp($now_time, $end_time) > 0) {
        return [
            'allowed' => false,
            'message' => 'Attendance window already closed at ' . date('g:i A', strtotime($end_time)) . '.'
        ];
    }

    return ['allowed' => true, 'message' => 'Attendance window is open.'];
}

// Mark attendance
function markAttendance($conn, $class_id, $student_id, $status, $user_id, $attendance_date = null) {
    if (!$attendance_date) {
        $attendance_date = date('Y-m-d');
    }
    
    // Check if attendance already exists
    $check_query = "SELECT attendance_id FROM attendance 
                    WHERE class_id = ? AND student_id = ? AND attendance_date = ?";
    $check_stmt = $conn->prepare($check_query);
    $check_stmt->bind_param("iis", $class_id, $student_id, $attendance_date);
    $check_stmt->execute();
    $result = $check_stmt->get_result();
    
    if ($result->num_rows > 0) {
        // Update existing attendance
        $update_query = "UPDATE attendance SET status = ?, marked_by = ?, marked_at = NOW() 
                         WHERE class_id = ? AND student_id = ? AND attendance_date = ?";
        $update_stmt = $conn->prepare($update_query);
        $update_stmt->bind_param("siiis", $status, $user_id, $class_id, $student_id, $attendance_date);
        return $update_stmt->execute();
    } else {
        // Insert new attendance
        $insert_query = "INSERT INTO attendance (class_id, student_id, status, marked_by, attendance_date) 
                         VALUES (?, ?, ?, ?, ?)";
        $insert_stmt = $conn->prepare($insert_query);
        $insert_stmt->bind_param("iisis", $class_id, $student_id, $status, $user_id, $attendance_date);
        return $insert_stmt->execute();
    }
}

// Get all users
function getAllUsers($conn, $role = null) {
    if ($role) {
        $query = "SELECT * FROM users WHERE role = ? ORDER BY created_at DESC";
        $stmt = $conn->prepare($query);
        $stmt->bind_param("s", $role);
    } else {
        $query = "SELECT * FROM users ORDER BY created_at DESC";
        $stmt = $conn->prepare($query);
    }
    
    $stmt->execute();
    return $stmt->get_result();
}

// Create new user
function createUser($conn, $username, $password, $email, $role, $first_name, $last_name, $is_approved = 1) {
    $hashed_password = password_hash($password, PASSWORD_BCRYPT);
    
    $query = "INSERT INTO users (username, password, email, role, is_approved, first_name, last_name) 
              VALUES (?, ?, ?, ?, ?, ?, ?)";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("ssssiss", $username, $hashed_password, $email, $role, $is_approved, $first_name, $last_name);
    
    if ($stmt->execute()) {
        return $conn->insert_id;
    }
    return false;
}

// Update user
function updateUser($conn, $user_id, $email, $first_name, $last_name) {
    $query = "UPDATE users SET email = ?, first_name = ?, last_name = ? WHERE user_id = ?";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("sssi", $email, $first_name, $last_name, $user_id);
    
    return $stmt->execute();
}

// Delete user
function deleteUser($conn, $user_id) {
    try {
        $conn->begin_transaction();

        // Load user role and student record if present
        $user_meta_query = "SELECT u.role, st.student_id
                            FROM users u
                            LEFT JOIN students st ON st.user_id = u.user_id
                            WHERE u.user_id = ?";
        $user_meta_stmt = $conn->prepare($user_meta_query);
        $user_meta_stmt->bind_param("i", $user_id);
        $user_meta_stmt->execute();
        $user_meta = $user_meta_stmt->get_result()->fetch_assoc();

        if (!$user_meta) {
            $conn->rollback();
            return false;
        }

        $student_id = !empty($user_meta['student_id']) ? (int)$user_meta['student_id'] : 0;

        // If user is a student, delete student-related records first
        if ($student_id > 0) {
            $delete_student_attendance_query = "DELETE FROM attendance WHERE student_id = ?";
            $delete_student_attendance_stmt = $conn->prepare($delete_student_attendance_query);
            $delete_student_attendance_stmt->bind_param("i", $student_id);
            $delete_student_attendance_stmt->execute();

            $delete_student_qr_query = "DELETE FROM qr_codes WHERE student_id = ?";
            $delete_student_qr_stmt = $conn->prepare($delete_student_qr_query);
            $delete_student_qr_stmt->bind_param("i", $student_id);
            $delete_student_qr_stmt->execute();

            $delete_student_enrollments_query = "DELETE FROM class_enrollments WHERE student_id = ?";
            $delete_student_enrollments_stmt = $conn->prepare($delete_student_enrollments_query);
            $delete_student_enrollments_stmt->bind_param("i", $student_id);
            $delete_student_enrollments_stmt->execute();

            $delete_student_record_query = "DELETE FROM students WHERE student_id = ?";
            $delete_student_record_stmt = $conn->prepare($delete_student_record_query);
            $delete_student_record_stmt->bind_param("i", $student_id);
            $delete_student_record_stmt->execute();
        }

        // If user is an instructor, remove dependent class and attendance data
        if ($user_meta['role'] === 'instructor') {
            $delete_instructor_attendance_query = "DELETE a
                                                  FROM attendance a
                                                  JOIN classes c ON a.class_id = c.class_id
                                                  WHERE c.instructor_id = ?";
            $delete_instructor_attendance_stmt = $conn->prepare($delete_instructor_attendance_query);
            $delete_instructor_attendance_stmt->bind_param("i", $user_id);
            $delete_instructor_attendance_stmt->execute();

            $delete_instructor_enrollments_query = "DELETE ce
                                                   FROM class_enrollments ce
                                                   JOIN classes c ON ce.class_id = c.class_id
                                                   WHERE c.instructor_id = ?";
            $delete_instructor_enrollments_stmt = $conn->prepare($delete_instructor_enrollments_query);
            $delete_instructor_enrollments_stmt->bind_param("i", $user_id);
            $delete_instructor_enrollments_stmt->execute();

            $delete_instructor_classes_query = "DELETE FROM classes WHERE instructor_id = ?";
            $delete_instructor_classes_stmt = $conn->prepare($delete_instructor_classes_query);
            $delete_instructor_classes_stmt->bind_param("i", $user_id);
            $delete_instructor_classes_stmt->execute();
        }

        // Clear references from other tables that point to users
        $nullify_marked_by_query = "UPDATE attendance SET marked_by = NULL WHERE marked_by = ?";
        $nullify_marked_by_stmt = $conn->prepare($nullify_marked_by_query);
        $nullify_marked_by_stmt->bind_param("i", $user_id);
        $nullify_marked_by_stmt->execute();

        $nullify_created_by_subjects_query = "UPDATE subjects SET created_by = NULL WHERE created_by = ?";
        $nullify_created_by_subjects_stmt = $conn->prepare($nullify_created_by_subjects_query);
        $nullify_created_by_subjects_stmt->bind_param("i", $user_id);
        $nullify_created_by_subjects_stmt->execute();

        // Finally delete user
        $query = "DELETE FROM users WHERE user_id = ?";
        $stmt = $conn->prepare($query);
        $stmt->bind_param("i", $user_id);
        $result = $stmt->execute();

        $conn->commit();
        return $result;
    } catch (mysqli_sql_exception $e) {
        $conn->rollback();
        return false;
    }
}

// Get all subjects
function getAllSubjects($conn) {
    $query = "SELECT * FROM subjects ORDER BY subject_name";
    $stmt = $conn->prepare($query);
    $stmt->execute();
    
    return $stmt->get_result();
}

// Create subject
function createSubject($conn, $subject_name, $subject_code, $description, $created_by) {
    $query = "INSERT INTO subjects (subject_name, subject_code, description, created_by) 
              VALUES (?, ?, ?, ?)";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("sssi", $subject_name, $subject_code, $description, $created_by);
    
    if ($stmt->execute()) {
        return $conn->insert_id;
    }
    return false;
}

// Update subject
function updateSubject($conn, $subject_id, $subject_name, $subject_code, $description) {
    $query = "UPDATE subjects SET subject_name = ?, subject_code = ?, description = ? WHERE subject_id = ?";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("sssi", $subject_name, $subject_code, $description, $subject_id);
    
    return $stmt->execute();
}

// Delete subject
function deleteSubject($conn, $subject_id) {
    try {
        $conn->begin_transaction();

        // Delete attendance records tied to classes under this subject
        $delete_attendance_query = "DELETE a
                                    FROM attendance a
                                    JOIN classes c ON a.class_id = c.class_id
                                    WHERE c.subject_id = ?";
        $delete_attendance_stmt = $conn->prepare($delete_attendance_query);
        $delete_attendance_stmt->bind_param("i", $subject_id);
        $delete_attendance_stmt->execute();

        // Delete class enrollments tied to classes under this subject
        $delete_enrollments_query = "DELETE ce
                                     FROM class_enrollments ce
                                     JOIN classes c ON ce.class_id = c.class_id
                                     WHERE c.subject_id = ?";
        $delete_enrollments_stmt = $conn->prepare($delete_enrollments_query);
        $delete_enrollments_stmt->bind_param("i", $subject_id);
        $delete_enrollments_stmt->execute();

        // Delete classes under this subject
        $delete_classes_query = "DELETE FROM classes WHERE subject_id = ?";
        $delete_classes_stmt = $conn->prepare($delete_classes_query);
        $delete_classes_stmt->bind_param("i", $subject_id);
        $delete_classes_stmt->execute();

        // Finally delete subject
        $delete_subject_query = "DELETE FROM subjects WHERE subject_id = ?";
        $delete_subject_stmt = $conn->prepare($delete_subject_query);
        $delete_subject_stmt->bind_param("i", $subject_id);
        $delete_subject_stmt->execute();

        $conn->commit();
        return true;
    } catch (mysqli_sql_exception $e) {
        $conn->rollback();
        return false;
    }
}
?>
