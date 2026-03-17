<?php
require_once __DIR__ . '/../includes/init.php';

if (!isLoggedIn() || $_SESSION['user_role'] != 'instructor') {
    redirect(getBaseUrl() . 'login.php');
}

$current_user = getCurrentUser($conn);
$instructor_id = $current_user['user_id'];
$selected_date = $_GET['attendance_date'] ?? date('Y-m-d');
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $selected_date)) {
    $selected_date = date('Y-m-d');
}

// Get selected class
$class_id = $_GET['class_id'] ?? '';
if (empty($class_id)) {
    $classes_result = getInstructorClasses($conn, $instructor_id);
    $class_id = '';
    if ($classes_result->num_rows > 0) {
        $first_class = $classes_result->fetch_assoc();
        $class_id = $first_class['class_id'];
    }
}

// Get class details
$class_query = "SELECT c.*, s.subject_name
                FROM classes c
                JOIN subjects s ON c.subject_id = s.subject_id
                WHERE c.class_id = ? AND c.instructor_id = ?";
$class_stmt = $conn->prepare($class_query);
$class_stmt->bind_param("ii", $class_id, $instructor_id);
$class_stmt->execute();
$class_result = $class_stmt->get_result();
$class_data = $class_result->fetch_assoc();

$window_status = null;
if (!empty($class_id)) {
    $window_status = getClassAttendanceWindowStatus($conn, (int)$class_id, $selected_date);
}

// Get students in class
$students_result = getClassStudents($conn, $class_id, $selected_date);
$students = [];
while ($student = $students_result->fetch_assoc()) {
    $students[] = $student;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Scan QR Code - Attendance System</title>
    <link rel="stylesheet" href="<?php echo getBaseUrl(); ?>assets/css/style.css">
    <style>
        .scanner-container {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 24px;
            margin-bottom: 30px;
        }

        .camera-section {
            background: var(--card-bg);
            padding: 24px;
            border-radius: 10px;
            box-shadow: 0 8px 24px rgba(0,0,0,0.3);
            border: 1px solid var(--border-color);
        }

        .camera-section h3 {
            color: #fff;
            margin-bottom: 16px;
            font-size: 18px;
            font-weight: 600;
        }

        video, canvas {
            width: 100%;
            border-radius: 8px;
            background: #000;
            margin-bottom: 16px;
        }

        .upload-section {
            background: var(--card-bg);
            padding: 24px;
            border-radius: 10px;
            box-shadow: 0 8px 24px rgba(0,0,0,0.3);
            border: 1px solid var(--border-color);
        }

        .upload-section h3 {
            color: #fff;
            margin-bottom: 16px;
            font-size: 18px;
            font-weight: 600;
        }

        .upload-area {
            border: 2px dashed var(--primary-color);
            border-radius: 8px;
            padding: 30px;
            text-align: center;
            cursor: pointer;
            transition: all 0.3s;
        }

        .upload-area:hover {
            background: rgba(78, 44, 93, 0.1);
            border-color: #7a5a9e;
        }

        .upload-area.dragover {
            background: rgba(78, 44, 93, 0.2);
        }

        .upload-area input {
            display: none;
        }

        .upload-area-text {
            color: #b0b0b0;
            font-size: 14px;
        }

        .scan-result {
            background: var(--card-bg);
            padding: 20px;
            border-radius: 8px;
            margin-top: 16px;
            border-left: 4px solid var(--primary-color);
        }

        .scan-result.success {
            border-left-color: var(--success-color);
        }

        .scan-result.error {
            border-left-color: var(--danger-color);
        }

        .result-message {
            color: #e0e0e0;
            margin-bottom: 12px;
        }

        .student-info {
            background: rgba(78, 44, 93, 0.15);
            padding: 12px;
            border-radius: 6px;
            margin-top: 12px;
        }

        .student-info p {
            margin: 6px 0;
            color: #b0b0b0;
            font-size: 14px;
        }

        .student-info strong {
            color: #fff;
        }

        .scanner-controls {
            display: flex;
            gap: 12px;
            margin-bottom: 16px;
        }

        .scanner-controls button {
            flex: 1;
            padding: 10px;
            border: none;
            background: var(--primary-color);
            color: white;
            border-radius: 6px;
            cursor: pointer;
            font-weight: 600;
            transition: all 0.3s;
        }

        .scanner-controls button:hover {
            background: #5e3c6d;
        }

        .scanner-controls button:disabled {
            background: #4a4a4a;
            cursor: not-allowed;
        }

        .attendance-list {
            background: var(--card-bg);
            border-radius: 10px;
            overflow: hidden;
            box-shadow: 0 8px 24px rgba(0,0,0,0.3);
            border: 1px solid var(--border-color);
            margin-top: 30px;
        }

        .attendance-list h3 {
            background: var(--secondary-color);
            color: #fff;
            padding: 16px;
            margin: 0;
            font-size: 18px;
            font-weight: 600;
            border-bottom: 2px solid var(--primary-color);
        }

        .attendance-list table {
            width: 100%;
        }

        .attendance-list thead {
            background: var(--secondary-color);
        }

        .attendance-list th {
            color: #fff;
            padding: 12px 16px;
            text-align: left;
            font-weight: 600;
        }

        .attendance-list td {
            color: #b0b0b0;
            padding: 12px 16px;
            border-bottom: 1px solid var(--border-color);
        }

        .attendance-list tr:hover {
            background: rgba(78, 44, 93, 0.1);
        }

        .toast-container {
            position: fixed;
            top: 28px;
            right: 28px;
            z-index: 4000;
            display: flex;
            flex-direction: column;
            gap: 14px;
        }

        .toast {
            min-width: 380px;
            max-width: 480px;
            background: var(--card-bg);
            border: 1px solid var(--border-color);
            border-left: 6px solid var(--success-color);
            color: #e0e0e0;
            border-radius: 10px;
            padding: 18px 20px;
            box-shadow: 0 14px 32px rgba(0,0,0,0.45);
            animation: toastIn 0.2s ease;
        }

        .toast.error {
            border-left-color: var(--danger-color);
        }

        .toast-title {
            font-weight: 700;
            margin-bottom: 8px;
            color: #fff;
            font-size: 19px;
            line-height: 1.2;
        }

        .toast-message {
            font-size: 16px;
            color: #e0e0e0;
            line-height: 1.35;
        }

        @media (max-width: 768px) {
            .toast-container {
                top: 16px;
                right: 16px;
                left: 16px;
            }

            .toast {
                min-width: 0;
                max-width: none;
                width: 100%;
                padding: 16px;
            }

            .toast-title {
                font-size: 17px;
            }

            .toast-message {
                font-size: 15px;
            }
        }

        @keyframes toastIn {
            from { transform: translateY(-8px); opacity: 0; }
            to { transform: translateY(0); opacity: 1; }
        }

        @media (max-width: 768px) {
            .scanner-container {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>
<body>
    <div id="toastContainer" class="toast-container"></div>

    <?php require_once __DIR__ . '/../includes/header.php'; ?>

    <main class="main-content">
        <section class="content-section">
            <h2>Scan QR Code</h2>
            
            <div class="form-section" style="margin-bottom: 24px;">
                <label for="class_select" style="font-weight: 600; color: #e0e0e0;">Select Class:</label>
                <form method="GET" id="class_form">
                    <div style="display: flex; gap: 12px; align-items: end; margin-top: 8px; flex-wrap: wrap;">
                        <div>
                            <select id="class_select" name="class_id" onchange="document.getElementById('class_form').submit();">
                                <?php
                                $classes_result = getInstructorClasses($conn, $instructor_id);
                                while ($class = $classes_result->fetch_assoc()):
                                ?>
                                    <option value="<?php echo $class['class_id']; ?>" <?php echo ($class['class_id'] == $class_id) ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($class['subject_name']); ?> - <?php echo htmlspecialchars($class['schedule_day']); ?>
                                    </option>
                                <?php endwhile; ?>
                            </select>
                        </div>
                        <div>
                            <label for="attendance_date" style="display:block; margin-bottom:6px; font-size: 13px; color:#b0b0b0;">Attendance Date</label>
                            <input type="date" id="attendance_date" name="attendance_date" value="<?php echo htmlspecialchars($selected_date); ?>" onchange="document.getElementById('class_form').submit();">
                        </div>
                    </div>
                </form>
            </div>

            <?php if ($class_data): ?>
                <?php if ($window_status && !$window_status['allowed']): ?>
                    <div class="alert alert-error"><?php echo htmlspecialchars($window_status['message']); ?></div>
                <?php endif; ?>
                <div class="class-info">
                    <h3><?php echo htmlspecialchars($class_data['subject_name'] ?? 'Class'); ?></h3>
                    <p>Schedule: <?php echo htmlspecialchars($class_data['schedule_day'] ?? 'N/A'); ?> - <?php echo htmlspecialchars(($class_data['schedule_time'] ?? 'N/A') . ' to ' . ($class_data['schedule_end_time'] ?? 'N/A')); ?></p>
                    <p>Room: <?php echo htmlspecialchars($class_data['room'] ?? 'Not specified'); ?></p>
                </div>

                <div class="scanner-container">
                    <!-- Camera Scanner Section -->
                    <div class="camera-section">
                        <h3>📷 Camera Scanner</h3>
                        <video id="video" autoplay playsinline></video>
                        <canvas id="canvas" style="display: none;"></canvas>
                        
                        <div class="scanner-controls">
                            <button id="startBtn" onclick="startScanning()">Start Camera</button>
                            <button id="stopBtn" onclick="stopScanning()" disabled>Stop Camera</button>
                        </div>

                        <div id="cameraResult"></div>
                    </div>

                    <!-- Image Upload Section -->
                    <div class="upload-section">
                        <h3>📤 Upload Image</h3>
                        <div class="upload-area" id="uploadArea" ondrop="handleDrop(event)" ondragover="handleDragOver(event)" ondragleave="handleDragLeave(event)">
                            <input type="file" id="imageInput" accept="image/*" onchange="handleImageUpload(event)">
                            <div class="upload-area-text">
                                <p style="margin: 0 0 8px 0;">📁 Drag & drop image here</p>
                                <p style="margin: 0; font-size: 12px; color: #7a7a7a;">or click to select file</p>
                            </div>
                        </div>

                        <div id="uploadResult"></div>
                    </div>
                </div>

                <!-- Attendance Marked Today -->
                <?php
                $attendance_query = "SELECT DISTINCT
                    s.student_id,
                    s.student_number,
                    u.first_name,
                    u.last_name,
                    a.status,
                    a.marked_at
                FROM attendance a
                JOIN students s ON a.student_id = s.student_id
                JOIN users u ON s.user_id = u.user_id
                WHERE a.class_id = ? AND a.attendance_date = ?
                ORDER BY a.marked_at DESC";
                $attendance_stmt = $conn->prepare($attendance_query);
                $attendance_stmt->bind_param("is", $class_id, $selected_date);
                $attendance_stmt->execute();
                $attendance_result = $attendance_stmt->get_result();
                ?>

                <?php if ($attendance_result->num_rows > 0): ?>
                <div class="attendance-list">
                    <h3>✅ Attendance Marked (<?php echo date('M d, Y', strtotime($selected_date)); ?>)</h3>
                    <table>
                        <thead>
                            <tr>
                                <th>Student Number</th>
                                <th>Name</th>
                                <th>Status</th>
                                <th>Time</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php while ($attendance = $attendance_result->fetch_assoc()): ?>
                            <tr>
                                <td><?php echo htmlspecialchars($attendance['student_number']); ?></td>
                                <td><?php echo htmlspecialchars($attendance['first_name'] . ' ' . $attendance['last_name']); ?></td>
                                <td>
                                    <span class="status-badge status-<?php echo strtolower($attendance['status']); ?>">
                                        <?php echo ucfirst($attendance['status']); ?>
                                    </span>
                                </td>
                                <td><?php echo date('H:i', strtotime($attendance['marked_at'])); ?></td>
                            </tr>
                            <?php endwhile; ?>
                        </tbody>
                    </table>
                </div>
                <?php endif; ?>
            <?php endif; ?>
        </section>
    </main>

    <?php require_once __DIR__ . '/../includes/footer.php'; ?>

    <!-- jsQR Library for QR Code Decoding -->
    <script src="https://cdn.jsdelivr.net/npm/jsqr@1.4.0/dist/jsQR.js"></script>
    
    <script>
        const video = document.getElementById('video');
        const canvas = document.getElementById('canvas');
        const ctx = canvas.getContext('2d');
        const uploadArea = document.getElementById('uploadArea');
        const imageInput = document.getElementById('imageInput');
        let isScanning = false;
        const classId = <?php echo json_encode($class_id); ?>;
        const attendanceDate = <?php echo json_encode($selected_date); ?>;
        const students = <?php echo json_encode($students); ?>;

        // Make upload area clickable
        uploadArea.addEventListener('click', () => imageInput.click());

        // Drag and drop handlers
        function handleDragOver(e) {
            e.preventDefault();
            uploadArea.classList.add('dragover');
        }

        function handleDragLeave(e) {
            e.preventDefault();
            uploadArea.classList.remove('dragover');
        }

        function handleDrop(e) {
            e.preventDefault();
            uploadArea.classList.remove('dragover');
            const files = e.dataTransfer.files;
            if (files.length > 0) {
                handleImageFile(files[0]);
            }
        }

        function handleImageUpload(e) {
            const files = e.target.files;
            if (files.length > 0) {
                handleImageFile(files[0]);
            }
        }

        function handleImageFile(file) {
            const reader = new FileReader();
            reader.onload = (e) => {
                const img = new Image();
                img.onload = () => {
                    canvas.width = img.width;
                    canvas.height = img.height;
                    ctx.drawImage(img, 0, 0);
                    decodeQRCode();
                };
                img.src = e.target.result;
            };
            reader.readAsDataURL(file);
        }

        function startScanning() {
            if (navigator.mediaDevices && navigator.mediaDevices.getUserMedia) {
                navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' } })
                    .then(stream => {
                        video.srcObject = stream;
                        isScanning = true;
                        document.getElementById('startBtn').disabled = true;
                        document.getElementById('stopBtn').disabled = false;
                        scanFrame();
                    })
                    .catch(err => {
                        alert('Error accessing camera: ' + err.message);
                    });
            } else {
                alert('Camera not supported in this browser.');
            }
        }

        function stopScanning() {
            if (video.srcObject) {
                video.srcObject.getTracks().forEach(track => track.stop());
            }
            isScanning = false;
            document.getElementById('startBtn').disabled = false;
            document.getElementById('stopBtn').disabled = true;
            document.getElementById('cameraResult').innerHTML = '';
        }

        function scanFrame() {
            if (!isScanning) return;

            if (video.readyState === video.HAVE_ENOUGH_DATA) {
                canvas.width = video.videoWidth;
                canvas.height = video.videoHeight;
                ctx.drawImage(video, 0, 0, canvas.width, canvas.height);
                
                const imageData = ctx.getImageData(0, 0, canvas.width, canvas.height);
                const code = jsQR(imageData.data, imageData.width, imageData.height);

                if (code) {
                    processQRCode(code.data, 'camera');
                    stopScanning();
                    return;
                }
            }

            requestAnimationFrame(scanFrame);
        }

        function decodeQRCode() {
            if (canvas.width > 0 && canvas.height > 0) {
                const imageData = ctx.getImageData(0, 0, canvas.width, canvas.height);
                const code = jsQR(imageData.data, imageData.width, imageData.height);

                if (code) {
                    processQRCode(code.data, 'upload');
                } else {
                    showUploadResult('error', 'No QR code found in the image. Please try another image.');
                }
            }
        }

        function processQRCode(data, source) {
            console.log('QR Code Data:', data);

            // Parse QR format: STUDENT-[student_number]-[timestamp]
            // student_number can contain hyphen (e.g., 2023-33421), so don't use simple split index.
            const qrText = (data || '').trim();
            if (!qrText.startsWith('STUDENT-')) {
                showResult(source, 'error', 'Invalid QR code format.');
                return;
            }

            const payload = qrText.substring('STUDENT-'.length);
            const lastDashIndex = payload.lastIndexOf('-');
            if (lastDashIndex <= 0) {
                showResult(source, 'error', 'Invalid QR code data.');
                return;
            }

            const studentNumber = payload.substring(0, lastDashIndex);
            const student = students.find(s => s.student_number === studentNumber);

            if (!student) {
                showResult(source, 'error', 'Student not found in this class.');
                return;
            }

            // Mark attendance via API
            markAttendanceViaAPI(student.student_id, source);
        }

        function markAttendanceViaAPI(studentId, source) {
            fetch('<?php echo getBaseUrl(); ?>api/scan_qr_code.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: `student_id=${studentId}&class_id=${classId}&attendance_date=${encodeURIComponent(attendanceDate)}`
            })
            .then(response => response.text())
            .then(text => {
                try {
                    return JSON.parse(text);
                } catch (e) {
                    throw new Error('Unexpected server response');
                }
            })
            .then(data => {
                if (data.success) {
                    const student = students.find(s => s.student_id === studentId);
                    showResult(source, 'success', 
                        `✅ Attendance marked for ${student.first_name} ${student.last_name}`);
                    showToast('Attendance Successful', `${student.first_name} ${student.last_name} is marked as Present.`, 'success');
                    setTimeout(() => location.reload(), 2200);
                } else {
                    showResult(source, 'error', data.message || 'Error marking attendance');
                    showToast('Attendance Error', data.message || 'Error marking attendance', 'error');
                }
            })
            .catch(err => {
                showResult(source, 'error', 'Network error: ' + err.message);
                showToast('Network Error', err.message, 'error');
            });
        }

        function showResult(source, type, message) {
            if (source === 'camera') {
                showCameraResult(type, message);
            } else {
                showUploadResult(type, message);
            }
        }

        function showCameraResult(type, message) {
            const resultDiv = document.getElementById('cameraResult');
            resultDiv.innerHTML = `
                <div class="scan-result ${type}">
                    <div class="result-message">${message}</div>
                </div>
            `;
        }

        function showUploadResult(type, message) {
            const resultDiv = document.getElementById('uploadResult');
            resultDiv.innerHTML = `
                <div class="scan-result ${type}">
                    <div class="result-message">${message}</div>
                </div>
            `;
        }

        function showToast(title, message, type = 'success') {
            const container = document.getElementById('toastContainer');
            if (!container) return;

            const toast = document.createElement('div');
            toast.className = `toast ${type === 'error' ? 'error' : ''}`;
            toast.innerHTML = `
                <div class="toast-title">${title}</div>
                <div class="toast-message">${message}</div>
            `;

            container.appendChild(toast);

            setTimeout(() => {
                toast.remove();
            }, 2500);
        }
    </script>
</body>
</html>
