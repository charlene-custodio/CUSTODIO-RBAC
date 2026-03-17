<?php
require_once __DIR__ . '/../includes/init.php';
require_once __DIR__ . '/../lib/fpdf/fpdf.php';

if (!isLoggedIn() || ($_SESSION['user_role'] != 'admin' && $_SESSION['user_role'] != 'instructor' && $_SESSION['user_role'] != 'student')) {
    die('Unauthorized');
}

$current_user = getCurrentUser($conn);
$class_id = $_POST['class_id'] ?? '';

if ($current_user['role'] === 'instructor' && !hasModuleAccess($conn, 'instructor', 'reports', (int)$current_user['user_id'])) {
    die('This module is disabled by admin');
}

if ($current_user['role'] === 'student' && !hasModuleAccess($conn, 'student', 'reports', (int)$current_user['user_id'])) {
    die('This module is disabled by admin');
}

if (empty($class_id)) {
    die('Report scope not selected');
}

class AttendancePDF extends FPDF
{
    public $reportTitle = 'Attendance Report';

    function Header()
    {
        $this->SetFont('Arial', 'B', 14);
        $this->Cell(0, 8, $this->reportTitle, 0, 1, 'C');
        $this->Ln(2);
    }

    function Footer()
    {
        $this->SetY(-12);
        $this->SetFont('Arial', '', 8);
        $this->Cell(0, 6, 'Student Attendance System | Page ' . $this->PageNo(), 0, 0, 'C');
    }
}

function printInfoRow($pdf, $label, $value)
{
    $pdf->SetFont('Arial', 'B', 10);
    $pdf->Cell(35, 7, $label . ':', 0, 0, 'L');
    $pdf->SetFont('Arial', '', 10);
    $pdf->Cell(0, 7, $value, 0, 1, 'L');
}

function printClassTableHeader($pdf)
{
    $pdf->SetFont('Arial', 'B', 9);
    $pdf->SetFillColor(230, 230, 230);
    $pdf->Cell(86, 8, 'Name', 1, 0, 'C', true);
    $pdf->Cell(18, 8, 'Present', 1, 0, 'C', true);
    $pdf->Cell(18, 8, 'Absent', 1, 0, 'C', true);
    $pdf->Cell(18, 8, 'Late', 1, 0, 'C', true);
    $pdf->Cell(18, 8, 'Total', 1, 0, 'C', true);
    $pdf->Cell(26, 8, 'Percentage', 1, 1, 'C', true);
}

function getAllClassColumnWidths($includeInstructor)
{
    if ($includeInstructor) {
        return [
            'subject' => 65,
            'class' => 30,
            'instructor' => 35,
            'name' => 65,
            'p' => 10,
            'a' => 10,
            'l' => 10,
            't' => 10,
            'percent' => 22,
        ];
    }

    return [
        'subject' => 80,
        'class' => 35,
        'name' => 85,
        'p' => 10,
        'a' => 10,
        'l' => 10,
        't' => 10,
        'percent' => 17,
    ];
}

function printAllClassTableHeader($pdf, $includeInstructor = false)
{
    $widths = getAllClassColumnWidths($includeInstructor);

    $pdf->SetFont('Arial', 'B', 8);
    $pdf->SetFillColor(230, 230, 230);
    $pdf->Cell($widths['subject'], 8, 'Subject', 1, 0, 'C', true);
    $pdf->Cell($widths['class'], 8, 'Class', 1, 0, 'C', true);
    if ($includeInstructor) {
        $pdf->Cell($widths['instructor'], 8, 'Instructor', 1, 0, 'C', true);
    }
    $pdf->Cell($widths['name'], 8, 'Name', 1, 0, 'C', true);
    $pdf->Cell($widths['p'], 8, 'P', 1, 0, 'C', true);
    $pdf->Cell($widths['a'], 8, 'A', 1, 0, 'C', true);
    $pdf->Cell($widths['l'], 8, 'L', 1, 0, 'C', true);
    $pdf->Cell($widths['t'], 8, 'T', 1, 0, 'C', true);
    $pdf->Cell($widths['percent'], 8, '%', 1, 1, 'C', true);
}

$fileName = 'attendance_report_' . date('Y-m-d_His') . '.pdf';

if ($class_id === 'all') {
    if ($current_user['role'] === 'student') {
        $student = getStudentByUserId($conn, $current_user['user_id']);
        if (!$student) {
            die('Student profile not found');
        }

        $pdf = new AttendancePDF('P', 'mm', 'A4');
        $pdf->reportTitle = 'Attendance Report - My Enrolled Classes';
        $pdf->SetAutoPageBreak(true, 15);
        $pdf->AddPage();

        printInfoRow($pdf, 'Student', $current_user['first_name'] . ' ' . $current_user['last_name']);
        printInfoRow($pdf, 'Generated', date('F d, Y H:i:s'));
        $pdf->Ln(2);

        $pdf->SetFont('Arial', 'B', 9);
        $pdf->SetFillColor(230, 230, 230);
        $pdf->Cell(60, 8, 'Subject', 1, 0, 'C', true);
        $pdf->Cell(35, 8, 'Class', 1, 0, 'C', true);
        $pdf->Cell(14, 8, 'P', 1, 0, 'C', true);
        $pdf->Cell(14, 8, 'A', 1, 0, 'C', true);
        $pdf->Cell(14, 8, 'L', 1, 0, 'C', true);
        $pdf->Cell(14, 8, 'T', 1, 0, 'C', true);
        $pdf->Cell(24, 8, '%', 1, 1, 'C', true);

        $attend_query = "SELECT
                            s.subject_code,
                            s.subject_name,
                            c.class_name,
                            COUNT(a.attendance_id) as total_classes,
                            SUM(CASE WHEN a.status = 'present' THEN 1 ELSE 0 END) as present_count,
                            SUM(CASE WHEN a.status = 'absent' THEN 1 ELSE 0 END) as absent_count,
                            SUM(CASE WHEN a.status = 'late' THEN 1 ELSE 0 END) as late_count
                         FROM class_enrollments ce
                         JOIN classes c ON ce.class_id = c.class_id
                         JOIN subjects s ON c.subject_id = s.subject_id
                         LEFT JOIN attendance a ON ce.class_id = a.class_id
                            AND ce.student_id = a.student_id
                         WHERE ce.student_id = ?
                         GROUP BY c.class_id, s.subject_code, s.subject_name, c.class_name
                         ORDER BY s.subject_name, c.class_name";
        $attend_stmt = $conn->prepare($attend_query);
        $attend_stmt->bind_param("i", $student['student_id']);
        $attend_stmt->execute();
        $attend_result = $attend_stmt->get_result();

        while ($record = $attend_result->fetch_assoc()) {
            $total = (int)$record['total_classes'];
            $present = (int)($record['present_count'] ?? 0);
            $absent = (int)($record['absent_count'] ?? 0);
            $late = (int)($record['late_count'] ?? 0);
            $percentage = $total > 0 ? round(($present / $total) * 100, 2) : 0;

            $pdf->SetFont('Arial', '', 8);
            $pdf->Cell(60, 7, $record['subject_code'] . ' - ' . $record['subject_name'], 1);
            $pdf->Cell(35, 7, $record['class_name'], 1);
            $pdf->Cell(14, 7, (string)$present, 1, 0, 'C');
            $pdf->Cell(14, 7, (string)$absent, 1, 0, 'C');
            $pdf->Cell(14, 7, (string)$late, 1, 0, 'C');
            $pdf->Cell(14, 7, (string)$total, 1, 0, 'C');
            $pdf->Cell(24, 7, $percentage . '%', 1, 1, 'C');
        }

        header('Content-Type: application/pdf');
        header('Content-Disposition: inline; filename="' . $fileName . '"');
        $pdf->Output('I', $fileName);
        exit;
    }

    $pdf = new AttendancePDF('L', 'mm', 'A4');
    $pdf->reportTitle = $current_user['role'] === 'instructor'
        ? 'Attendance Report - All My Classes'
        : 'Attendance Report - All Classes';
    $pdf->SetAutoPageBreak(true, 15);
    $pdf->AddPage();

    if ($current_user['role'] === 'instructor') {
        $instructor_id = (int)$current_user['user_id'];
        $instructor_query = "SELECT first_name, last_name FROM users WHERE user_id = ? AND role = 'instructor'";
        $instructor_stmt = $conn->prepare($instructor_query);
        $instructor_stmt->bind_param("i", $instructor_id);
        $instructor_stmt->execute();
        $instructor_data = $instructor_stmt->get_result()->fetch_assoc();
        if (!$instructor_data) {
            die('Instructor not found');
        }
        printInfoRow($pdf, 'Instructor', $instructor_data['first_name'] . ' ' . $instructor_data['last_name']);
    } else {
        printInfoRow($pdf, 'Scope', 'All Classes');
    }
    printInfoRow($pdf, 'Generated', date('F d, Y H:i:s'));
    $pdf->Ln(2);

    $attend_query = "SELECT
                        s.subject_code,
                        s.subject_name,
                        c.class_name,
                        iu.first_name AS instructor_first_name,
                        iu.last_name AS instructor_last_name,
                        u.first_name,
                        u.last_name,
                        st.student_number,
                        COUNT(a.attendance_id) as total_classes,
                        SUM(CASE WHEN a.status = 'present' THEN 1 ELSE 0 END) as present_count,
                        SUM(CASE WHEN a.status = 'absent' THEN 1 ELSE 0 END) as absent_count,
                        SUM(CASE WHEN a.status = 'late' THEN 1 ELSE 0 END) as late_count
                    FROM classes c
                    JOIN subjects s ON c.subject_id = s.subject_id
                    JOIN class_enrollments ce ON ce.class_id = c.class_id
                    JOIN students st ON ce.student_id = st.student_id
                    JOIN users u ON st.user_id = u.user_id
                    JOIN users iu ON c.instructor_id = iu.user_id
                    LEFT JOIN attendance a ON ce.class_id = a.class_id
                        AND ce.student_id = a.student_id";

    if ($current_user['role'] === 'instructor') {
        $attend_query .= " WHERE c.instructor_id = ?";
    }

    $attend_query .= "
                    GROUP BY c.class_id, ce.student_id, s.subject_code, s.subject_name, c.class_name, iu.first_name, iu.last_name, u.first_name, u.last_name, st.student_number
                    ORDER BY s.subject_name, c.class_name, u.last_name, u.first_name";

    $attend_stmt = $conn->prepare($attend_query);
    if ($current_user['role'] === 'instructor') {
        $attend_stmt->bind_param("i", $instructor_id);
    }
    $attend_stmt->execute();
    $attend_result = $attend_stmt->get_result();

    $includeInstructor = $current_user['role'] !== 'instructor';
    $widths = getAllClassColumnWidths($includeInstructor);
    printAllClassTableHeader($pdf, $includeInstructor);

    while ($record = $attend_result->fetch_assoc()) {
        $total = (int)$record['total_classes'];
        $present = (int)($record['present_count'] ?? 0);
        $absent = (int)($record['absent_count'] ?? 0);
        $late = (int)($record['late_count'] ?? 0);
        $percentage = $total > 0 ? round(($present / $total) * 100, 2) : 0;

        $pdf->SetFont('Arial', '', 8);
        $pdf->Cell($widths['subject'], 7, $record['subject_code'] . ' - ' . $record['subject_name'], 1);
        $pdf->Cell($widths['class'], 7, $record['class_name'], 1);
        if ($includeInstructor) {
            $pdf->Cell($widths['instructor'], 7, $record['instructor_first_name'] . ' ' . $record['instructor_last_name'], 1);
        }
        $pdf->Cell($widths['name'], 7, $record['first_name'] . ' ' . $record['last_name'], 1);
        $pdf->Cell($widths['p'], 7, (string)$present, 1, 0, 'C');
        $pdf->Cell($widths['a'], 7, (string)$absent, 1, 0, 'C');
        $pdf->Cell($widths['l'], 7, (string)$late, 1, 0, 'C');
        $pdf->Cell($widths['t'], 7, (string)$total, 1, 0, 'C');
        $pdf->Cell($widths['percent'], 7, $percentage . '%', 1, 1, 'C');
    }

    header('Content-Type: application/pdf');
    header('Content-Disposition: inline; filename="' . $fileName . '"');
    $pdf->Output('I', $fileName);
    exit;
} else {
    $class_id_int = (int)$class_id;
    if ($class_id_int <= 0) {
        die('Class not selected');
    }

    if ($current_user['role'] === 'student') {
        $student = getStudentByUserId($conn, $current_user['user_id']);
        if (!$student) {
            die('Student profile not found');
        }

        $class_query = "SELECT c.class_id, c.class_name, s.subject_name, s.subject_code
                        FROM class_enrollments ce
                        JOIN classes c ON ce.class_id = c.class_id
                        JOIN subjects s ON c.subject_id = s.subject_id
                        WHERE ce.student_id = ? AND ce.class_id = ?";
        $class_stmt = $conn->prepare($class_query);
        $class_stmt->bind_param("ii", $student['student_id'], $class_id_int);
        $class_stmt->execute();
        $class_result = $class_stmt->get_result();
        $class_data = $class_result->fetch_assoc();

        if (!$class_data) {
            die('Class not found');
        }

        $pdf = new AttendancePDF('P', 'mm', 'A4');
        $pdf->reportTitle = 'Attendance Report - My Class';
        $pdf->SetAutoPageBreak(true, 15);
        $pdf->AddPage();

        printInfoRow($pdf, 'Student', $current_user['first_name'] . ' ' . $current_user['last_name']);
        printInfoRow($pdf, 'Subject', $class_data['subject_name'] . ' (' . $class_data['subject_code'] . ')');
        printInfoRow($pdf, 'Class', $class_data['class_name']);
        printInfoRow($pdf, 'Generated', date('F d, Y H:i:s'));
        $pdf->Ln(2);

        $summary_query = "SELECT
                            COUNT(attendance_id) as total_classes,
                            SUM(CASE WHEN status = 'present' THEN 1 ELSE 0 END) as present_count,
                            SUM(CASE WHEN status = 'absent' THEN 1 ELSE 0 END) as absent_count,
                            SUM(CASE WHEN status = 'late' THEN 1 ELSE 0 END) as late_count
                          FROM attendance
                          WHERE class_id = ? AND student_id = ?";
        $summary_stmt = $conn->prepare($summary_query);
        $summary_stmt->bind_param("ii", $class_id_int, $student['student_id']);
        $summary_stmt->execute();
        $summary = $summary_stmt->get_result()->fetch_assoc();

        $total = (int)($summary['total_classes'] ?? 0);
        $present = (int)($summary['present_count'] ?? 0);
        $absent = (int)($summary['absent_count'] ?? 0);
        $late = (int)($summary['late_count'] ?? 0);
        $percentage = $total > 0 ? round(($present / $total) * 100, 2) : 0;

        $pdf->SetFont('Arial', 'B', 10);
        $pdf->SetFillColor(230, 230, 230);
        $pdf->Cell(40, 8, 'Present', 1, 0, 'C', true);
        $pdf->Cell(40, 8, 'Absent', 1, 0, 'C', true);
        $pdf->Cell(40, 8, 'Late', 1, 0, 'C', true);
        $pdf->Cell(30, 8, 'Total', 1, 0, 'C', true);
        $pdf->Cell(40, 8, 'Percentage', 1, 1, 'C', true);

        $pdf->SetFont('Arial', '', 10);
        $pdf->Cell(40, 8, (string)$present, 1, 0, 'C');
        $pdf->Cell(40, 8, (string)$absent, 1, 0, 'C');
        $pdf->Cell(40, 8, (string)$late, 1, 0, 'C');
        $pdf->Cell(30, 8, (string)$total, 1, 0, 'C');
        $pdf->Cell(40, 8, $percentage . '%', 1, 1, 'C');

        header('Content-Type: application/pdf');
        header('Content-Disposition: inline; filename="' . $fileName . '"');
        $pdf->Output('I', $fileName);
        exit;
    }

    $class_query = "SELECT c.class_id, c.class_name, s.subject_name, s.subject_code
                    FROM classes c
                    JOIN subjects s ON c.subject_id = s.subject_id
                    WHERE c.class_id = ?";

    if ($current_user['role'] == 'instructor') {
        $class_query .= " AND c.instructor_id = ?";
    }

    $class_stmt = $conn->prepare($class_query);
    if ($current_user['role'] == 'instructor') {
        $class_stmt->bind_param("ii", $class_id_int, $current_user['user_id']);
    } else {
        $class_stmt->bind_param("i", $class_id_int);
    }
    $class_stmt->execute();
    $class_result = $class_stmt->get_result();
    $class_data = $class_result->fetch_assoc();

    if (!$class_data) {
        die('Class not found');
    }

    $pdf = new AttendancePDF('P', 'mm', 'A4');
    $pdf->reportTitle = 'Attendance Report - Per Class';
    $pdf->SetAutoPageBreak(true, 15);
    $pdf->AddPage();

    printInfoRow($pdf, 'Subject', $class_data['subject_name'] . ' (' . $class_data['subject_code'] . ')');
    printInfoRow($pdf, 'Class', $class_data['class_name']);
    printInfoRow($pdf, 'Generated', date('F d, Y H:i:s'));
    $pdf->Ln(2);

    printClassTableHeader($pdf);

    $attend_query = "SELECT
                        u.first_name, u.last_name, s.student_number,
                        COUNT(a.attendance_id) as total_classes,
                        SUM(CASE WHEN a.status = 'present' THEN 1 ELSE 0 END) as present_count,
                        SUM(CASE WHEN a.status = 'absent' THEN 1 ELSE 0 END) as absent_count,
                        SUM(CASE WHEN a.status = 'late' THEN 1 ELSE 0 END) as late_count
                    FROM class_enrollments ce
                    JOIN students s ON ce.student_id = s.student_id
                    JOIN users u ON s.user_id = u.user_id
                    LEFT JOIN attendance a ON ce.class_id = a.class_id
                        AND ce.student_id = a.student_id";

    $attend_query .= " WHERE ce.class_id = ?
                    GROUP BY ce.student_id, u.first_name, u.last_name, s.student_number
                    ORDER BY u.last_name, u.first_name";

    $attend_stmt = $conn->prepare($attend_query);
    $attend_stmt->bind_param("i", $class_id_int);
    $attend_stmt->execute();
    $attend_result = $attend_stmt->get_result();

    while ($record = $attend_result->fetch_assoc()) {
        $total = (int)$record['total_classes'];
        $present = (int)($record['present_count'] ?? 0);
        $absent = (int)($record['absent_count'] ?? 0);
        $late = (int)($record['late_count'] ?? 0);
        $percentage = $total > 0 ? round(($present / $total) * 100, 2) : 0;

        $pdf->SetFont('Arial', '', 9);
        $pdf->Cell(86, 7, $record['first_name'] . ' ' . $record['last_name'], 1);
        $pdf->Cell(18, 7, (string)$present, 1, 0, 'C');
        $pdf->Cell(18, 7, (string)$absent, 1, 0, 'C');
        $pdf->Cell(18, 7, (string)$late, 1, 0, 'C');
        $pdf->Cell(18, 7, (string)$total, 1, 0, 'C');
        $pdf->Cell(26, 7, $percentage . '%', 1, 1, 'C');
    }
}

header('Content-Type: application/pdf');
header('Content-Disposition: inline; filename="' . $fileName . '"');
$pdf->Output('I', $fileName);
exit;
?>
