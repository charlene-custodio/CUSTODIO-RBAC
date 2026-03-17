<?php
require_once __DIR__ . '/../includes/init.php';

if (!isLoggedIn() || $_SESSION['user_role'] !== 'admin') {
    redirect(getBaseUrl() . 'login.php');
}

$instructorDefinitions = getInstructorModuleDefinitions();
$studentDefinitions = getStudentModuleDefinitions();
$error = '';
$success = '';
$selectedInstructorId = (int)($_GET['instructor_id'] ?? ($_POST['instructor_id'] ?? 0));

$instructors_query = "SELECT user_id, first_name, last_name FROM users WHERE role = 'instructor' ORDER BY last_name, first_name";
$instructors_stmt = $conn->prepare($instructors_query);
$instructors_stmt->execute();
$instructors_result = $instructors_stmt->get_result();
$instructors = [];
while ($ins = $instructors_result->fetch_assoc()) {
    $instructors[] = $ins;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'save_general') {
        $posted_instructor = $_POST['instructor_modules'] ?? [];
        $posted_student = $_POST['student_modules'] ?? [];

        if (!saveRoleModulePermissions($conn, 'instructor', $instructorDefinitions, $posted_instructor)) {
            $error = 'Failed to save general instructor permissions.';
        } elseif (!saveRoleModulePermissions($conn, 'student', $studentDefinitions, $posted_student)) {
            $error = 'Failed to save student permissions.';
        } else {
            $success = 'General permissions saved successfully.';
        }
    } elseif ($action === 'save_override') {
        $selectedInstructorId = (int)($_POST['instructor_id'] ?? 0);
        $override_modules = $_POST['override_modules'] ?? [];

        if ($selectedInstructorId <= 0) {
            $error = 'Please select an instructor first.';
        } elseif (!saveInstructorOverridePermissions($conn, $selectedInstructorId, $instructorDefinitions, $override_modules)) {
            $error = 'Failed to save specific instructor override.';
        } else {
            $success = 'Specific instructor override saved successfully.';
        }
    } elseif ($action === 'clear_override') {
        $selectedInstructorId = (int)($_POST['instructor_id'] ?? 0);
        if ($selectedInstructorId <= 0) {
            $error = 'Please select an instructor first.';
        } elseif (!clearInstructorOverridePermissions($conn, $selectedInstructorId)) {
            $error = 'Failed to clear override.';
        } else {
            $success = 'Specific instructor override cleared. General instructor modules will be used.';
        }
    }
}

$generalInstructorPermissions = getRoleModulePermissions($conn, 'instructor', $instructorDefinitions);
$studentPermissions = getRoleModulePermissions($conn, 'student', $studentDefinitions);
$overridePermissions = $selectedInstructorId > 0
    ? getInstructorOverridePermissions($conn, $selectedInstructorId, $instructorDefinitions)
    : [];

if ($selectedInstructorId > 0) {
    foreach ($instructorDefinitions as $module_key => $meta) {
        if (!array_key_exists($module_key, $overridePermissions) || $overridePermissions[$module_key] === null) {
            $overridePermissions[$module_key] = $generalInstructorPermissions[$module_key] ?? false;
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Permission Authorization - Attendance System</title>
    <link rel="stylesheet" href="<?php echo getBaseUrl(); ?>assets/css/style.css">
    <style>
        .permission-layout {
            display: grid;
            grid-template-columns: minmax(0, 1.4fr) minmax(340px, 1fr);
            gap: 20px;
            align-items: start;
        }
        .permission-column {
            min-width: 0;
        }
        .permission-panel {
            background: rgba(255, 255, 255, 0.03);
            border: 1px solid var(--border-color);
            border-radius: 14px;
            padding: 20px;
            margin-bottom: 20px;
        }
        .permission-panel h3 {
            margin-bottom: 6px;
            color: #fff;
            font-size: 24px;
        }
        .module-section {
            margin-top: 18px;
            padding-top: 14px;
            border-top: 1px solid rgba(255, 255, 255, 0.08);
        }
        .module-section:first-of-type {
            margin-top: 0;
            padding-top: 0;
            border-top: none;
        }
        .module-section h4 {
            margin: 0 0 8px;
            color: #fff;
            font-size: 18px;
            font-weight: 700;
        }
        .permission-subtitle {
            color: var(--text-light);
            margin-bottom: 14px;
            font-size: 14px;
        }
        .module-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
            gap: 12px;
        }
        .module-item {
            display: flex;
            align-items: center;
            gap: 10px;
            background: rgba(255, 255, 255, 0.04);
            border: 1px solid var(--border-color);
            border-radius: 12px;
            padding: 10px 12px;
        }
        .module-item label {
            margin: 0;
            cursor: pointer;
            color: #fff;
            font-weight: 600;
        }
        .inline-actions {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
            margin-top: 14px;
            align-items: center;
        }
        .instructor-picker {
            max-width: 420px;
        }
        .live-status {
            margin-top: 10px;
            font-size: 13px;
            color: var(--text-light);
        }
        .picker-row {
            display: grid;
            grid-template-columns: minmax(0, 1fr) auto;
            gap: 10px;
            align-items: end;
        }
        @media (max-width: 1024px) {
            .permission-layout {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>
<body>
    <?php require_once __DIR__ . '/../includes/header.php'; ?>

    <main class="main-content">
        <section class="content-section">
            <h2>Access Control Center</h2>
            <p class="instruction-text">Set your baseline access on the left, then fine-tune a single instructor on the right. Instructor custom access overrides baseline settings.</p>

            <?php if (!empty($error)): ?>
                <div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div>
            <?php endif; ?>

            <?php if (!empty($success)): ?>
                <div class="alert alert-success"><?php echo htmlspecialchars($success); ?></div>
            <?php endif; ?>

            <div class="permission-layout">
                <div class="permission-column">
                    <form method="POST" class="permission-panel">
                        <input type="hidden" name="action" value="save_general">

                        <h3>Baseline Access Rules</h3>
                        <p class="permission-subtitle">These are the default permissions used system-wide before instructor-specific customization.</p>

                        <div class="module-section">
                            <h4>Instructor Baseline Modules</h4>
                            <p class="permission-subtitle">Modules checked here are your default instructor toolkit.</p>
                            <div class="module-grid">
                                <?php foreach ($instructorDefinitions as $module_key => $meta): ?>
                                    <div class="module-item">
                                        <input type="checkbox" id="ins_<?php echo htmlspecialchars($module_key); ?>" name="instructor_modules[<?php echo htmlspecialchars($module_key); ?>]" <?php echo !empty($generalInstructorPermissions[$module_key]) ? 'checked' : ''; ?>>
                                        <label for="ins_<?php echo htmlspecialchars($module_key); ?>"><?php echo htmlspecialchars($meta['name']); ?></label>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>

                        <div class="module-section">
                            <h4>Student Baseline Modules</h4>
                            <p class="permission-subtitle">Only checked modules are visible and usable for student accounts.</p>
                            <div class="module-grid">
                                <?php foreach ($studentDefinitions as $module_key => $meta): ?>
                                    <div class="module-item">
                                        <input type="checkbox" id="std_<?php echo htmlspecialchars($module_key); ?>" name="student_modules[<?php echo htmlspecialchars($module_key); ?>]" <?php echo !empty($studentPermissions[$module_key]) ? 'checked' : ''; ?>>
                                        <label for="std_<?php echo htmlspecialchars($module_key); ?>"><?php echo htmlspecialchars($meta['name']); ?></label>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>

                        <div class="inline-actions">
                            <button type="submit" class="btn-primary">Save Baseline Rules</button>
                        </div>
                        <div id="general-live-status" class="live-status">Live sync is active for baseline rules.</div>
                    </form>
                </div>

                <div class="permission-column">
                    <div class="permission-panel">
                        <h3>Instructor Custom Access</h3>
                        <p class="permission-subtitle">Pick an instructor, then assign a custom module combination just for that account.</p>

                        <form method="GET" class="picker-row">
                            <div class="form-group instructor-picker" style="margin:0; max-width:none;">
                                <select name="instructor_id" required>
                                    <option value="">-- Select Instructor --</option>
                                    <?php foreach ($instructors as $ins): ?>
                                        <option value="<?php echo (int)$ins['user_id']; ?>" <?php echo $selectedInstructorId === (int)$ins['user_id'] ? 'selected' : ''; ?>>
                                            <?php echo htmlspecialchars($ins['last_name'] . ', ' . $ins['first_name']); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <button type="submit" class="btn-secondary">Load Profile</button>
                        </form>

                        <?php if ($selectedInstructorId > 0): ?>
                            <form method="POST" style="margin-top: 16px;">
                                <input type="hidden" name="action" value="save_override">
                                <input type="hidden" name="instructor_id" value="<?php echo $selectedInstructorId; ?>">

                                <div class="module-grid">
                                    <?php foreach ($instructorDefinitions as $module_key => $meta): ?>
                                        <div class="module-item">
                                            <input type="checkbox" id="ovr_<?php echo htmlspecialchars($module_key); ?>" name="override_modules[<?php echo htmlspecialchars($module_key); ?>]" <?php echo !empty($overridePermissions[$module_key]) ? 'checked' : ''; ?>>
                                            <label for="ovr_<?php echo htmlspecialchars($module_key); ?>"><?php echo htmlspecialchars($meta['name']); ?></label>
                                        </div>
                                    <?php endforeach; ?>
                                </div>

                                <div class="inline-actions">
                                    <button type="submit" class="btn-primary">Save Custom Access</button>
                                    <button type="submit" class="btn-danger" name="action" value="clear_override" onclick="return confirm('Remove custom access and return to baseline rules?');">Reset to Baseline</button>
                                    <input type="hidden" name="instructor_id" value="<?php echo $selectedInstructorId; ?>">
                                </div>
                            </form>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <div class="action-buttons">
                <a href="<?php echo getBaseUrl(); ?>pages/admin_dashboard.php" class="btn-secondary">Back to Dashboard</a>
            </div>
        </section>
    </main>

    <?php require_once __DIR__ . '/../includes/footer.php'; ?>
    <script>
        (function () {
            const generalStatus = document.getElementById('general-live-status');
            const generalCheckboxes = document.querySelectorAll(
                'input[name^="instructor_modules["] , input[name^="student_modules["]'
            );

            const setStatus = (message, type) => {
                if (!generalStatus) {
                    return;
                }
                generalStatus.textContent = message;
                if (type === 'ok') {
                    generalStatus.style.color = '#8ddf8d';
                } else if (type === 'error') {
                    generalStatus.style.color = '#ff8f8f';
                } else {
                    generalStatus.style.color = 'var(--text-light)';
                }
            };

            const updatePermission = async (checkbox, role) => {
                const keyMatch = checkbox.name.match(/\[(.*?)\]/);
                if (!keyMatch || !keyMatch[1]) {
                    return;
                }

                const moduleKey = keyMatch[1];
                const prevState = !checkbox.checked;
                checkbox.disabled = true;
                setStatus('Saving change...', 'idle');

                try {
                    const body = new URLSearchParams({
                        module_key: moduleKey,
                        role: role,
                        is_enabled: checkbox.checked ? '1' : '0'
                    });

                    const response = await fetch('<?php echo getBaseUrl(); ?>api/update_permission.php', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/x-www-form-urlencoded'
                        },
                        body: body.toString()
                    });

                    const result = await response.json();
                    if (!response.ok || !result.success) {
                        checkbox.checked = prevState;
                        setStatus(result.message || 'Failed to update permission.', 'error');
                        return;
                    }

                    setStatus('Saved. Baseline access updated instantly.', 'ok');
                } catch (error) {
                    checkbox.checked = prevState;
                    setStatus('Network error while updating permission.', 'error');
                } finally {
                    checkbox.disabled = false;
                }
            };

            generalCheckboxes.forEach((checkbox) => {
                checkbox.addEventListener('change', () => {
                    const isInstructor = checkbox.name.startsWith('instructor_modules[');
                    updatePermission(checkbox, isInstructor ? 'instructor' : 'student');
                });
            });
        })();
    </script>
</body>
</html>
