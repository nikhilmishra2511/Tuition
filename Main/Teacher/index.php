<?php
session_start();
header('Content-Type: application/json');
error_reporting(E_ALL);
ini_set('display_errors', 0);
ini_set('log_errors', 1);

// Database connection
$conn = mysqli_connect("localhost", "root", "", "student");
if (!$conn) {
    echo json_encode(['status' => 'error', 'message' => 'Database connection failed: ' . mysqli_connect_error()]);
    exit;
}

mysqli_set_charset($conn, 'utf8mb4');
$action = isset($_POST['action']) ? $_POST['action'] : (isset($_GET['action']) ? $_GET['action'] : '');

// Check authentication for all actions except logout
if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'teacher') {
    if ($action !== 'logout') {
        echo json_encode(['status' => 'error', 'message' => 'Unauthorized access. Please login.']);
        exit;
    }
}

$userId = isset($_SESSION['user_id']) ? $_SESSION['user_id'] : null;

// ==================== HELPER FUNCTIONS ====================

function getTeacherInfo($conn, $userId) {
    $stmt = mysqli_prepare($conn, "SELECT id, course_id FROM teachers WHERE user_id = ?");
    if (!$stmt) {
        return null;
    }
    mysqli_stmt_bind_param($stmt, "i", $userId);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    $teacher = mysqli_fetch_assoc($result);
    mysqli_stmt_close($stmt);
    return $teacher;
}

function sanitizeInput($data) {
    if (is_array($data)) {
        return array_map('sanitizeInput', $data);
    }
    return htmlspecialchars(trim($data), ENT_QUOTES, 'UTF-8');
}

function logActivity($event, $details = '') {
    $logFile = __DIR__ . '/teacher_activity.log';
    $timestamp = date('Y-m-d H:i:s');
    $userId = isset($_SESSION['user_id']) ? $_SESSION['user_id'] : 'Unknown';
    $logEntry = "[$timestamp] User: $userId | Event: $event | Details: $details" . PHP_EOL;
    error_log($logEntry, 3, $logFile);
}

function sendResponse($status, $message = '', $data = []) {
    $response = ['status' => $status];
    if (!empty($message)) {
        $response['message'] = $message;
    }
    if (!empty($data)) {
        $response = array_merge($response, $data);
    }
    echo json_encode($response);
    exit;
}

// ==================== GET USER INFO ====================
if ($action === 'get_user_info') {
    try {
        $stmt = mysqli_prepare($conn, "SELECT name, email FROM users WHERE id = ?");
        mysqli_stmt_bind_param($stmt, "i", $userId);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        $user = mysqli_fetch_assoc($result);
        mysqli_stmt_close($stmt);

        if (!$user) {
            sendResponse('error', 'User not found');
        }

        $teacherInfo = getTeacherInfo($conn, $userId);
        if (!$teacherInfo) {
            sendResponse('error', 'Teacher profile not found');
        }

        sendResponse('success', '', [
            'user' => $user,
            'teacher_id' => $teacherInfo['id'],
            'course_id' => $teacherInfo['course_id']
        ]);
    } catch (Exception $e) {
        sendResponse('error', 'Failed to get user info');
    }
}

// ==================== GET TEACHER SUBJECTS ====================
if ($action === 'get_teacher_subjects') {
    try {
        $teacherInfo = getTeacherInfo($conn, $userId);
        if (!$teacherInfo) {
            sendResponse('error', 'Teacher profile not found');
        }
        $teacherId = $teacherInfo['id'];

        $stmt = mysqli_prepare($conn, "
            SELECT s.id, s.subject_name, s.course_id, c.course_name
            FROM subjects s
            JOIN teacher_subjects ts ON s.id = ts.subject_id
            JOIN courses c ON s.course_id = c.id
            WHERE ts.teacher_id = ?
            ORDER BY c.course_name, s.subject_name
        ");
        mysqli_stmt_bind_param($stmt, "i", $teacherId);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        
        $subjects = [];
        while ($row = mysqli_fetch_assoc($result)) {
            $subjects[] = $row;
        }
        mysqli_stmt_close($stmt);

        sendResponse('success', '', ['subjects' => $subjects]);
    } catch (Exception $e) {
        sendResponse('error', 'Failed to load subjects');
    }
}

// ==================== GET DASHBOARD STATS ====================
if ($action === 'get_dashboard_stats') {
    try {
        $subjectId = intval($_POST['subject_id'] ?? 0);
        $courseId = intval($_POST['course_id'] ?? 0);

        if (!$subjectId || !$courseId) {
            sendResponse('error', 'Subject and course are required');
        }

        // Total students in course
        $stmt = mysqli_prepare($conn, "SELECT COUNT(*) as count FROM students WHERE course_id = ?");
        mysqli_stmt_bind_param($stmt, "i", $courseId);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        $totalStudents = mysqli_fetch_assoc($result)['count'];
        mysqli_stmt_close($stmt);

        // Present today for this subject
        $today = date('Y-m-d');
        $stmt = mysqli_prepare($conn, "
            SELECT COUNT(*) as count 
            FROM attendance a 
            JOIN students s ON a.student_id = s.id 
            WHERE s.course_id = ? AND a.subject_id = ? AND a.date = ? AND a.status = 'present'
        ");
        mysqli_stmt_bind_param($stmt, "iis", $courseId, $subjectId, $today);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        $presentToday = mysqli_fetch_assoc($result)['count'];
        mysqli_stmt_close($stmt);

        // Unpaid fees for course
        $stmt = mysqli_prepare($conn, "
            SELECT COUNT(*) as count 
            FROM fees f 
            JOIN students s ON f.student_id = s.id 
            WHERE s.course_id = ? AND f.status = 'unpaid'
        ");
        mysqli_stmt_bind_param($stmt, "i", $courseId);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        $unpaidFees = mysqli_fetch_assoc($result)['count'];
        mysqli_stmt_close($stmt);

        sendResponse('success', '', [
            'stats' => [
                'total_students' => (int)$totalStudents,
                'present_today' => (int)$presentToday,
                'unpaid_fees' => (int)$unpaidFees
            ]
        ]);
    } catch (Exception $e) {
        sendResponse('error', 'Failed to load statistics');
    }
}

// ==================== GET ATTENDANCE ====================
if ($action === 'get_attendance') {
    try {
        $date = sanitizeInput($_POST['date'] ?? '');
        $subjectId = intval($_POST['subject_id'] ?? 0);
        $courseId = intval($_POST['course_id'] ?? 0);
        
        if (!$date || !$subjectId || !$courseId) {
            sendResponse('error', 'Date, subject, and course are required');
        }

        $teacherInfo = getTeacherInfo($conn, $userId);
        $teacherId = $teacherInfo['id'];

        // Verify teacher teaches this subject
        $stmt = mysqli_prepare($conn, "SELECT id FROM teacher_subjects WHERE teacher_id = ? AND subject_id = ?");
        mysqli_stmt_bind_param($stmt, "ii", $teacherId, $subjectId);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        if (!mysqli_fetch_assoc($result)) {
            mysqli_stmt_close($stmt);
            sendResponse('error', 'You are not assigned to teach this subject');
        }
        mysqli_stmt_close($stmt);

        // Get students with attendance
        $stmt = mysqli_prepare($conn, "
            SELECT 
                s.id,
                s.roll_no,
                u.name,
                a.status as attendance_status
            FROM students s
            JOIN users u ON s.user_id = u.id
            LEFT JOIN attendance a ON a.student_id = s.id AND a.date = ? AND a.subject_id = ?
            WHERE s.course_id = ?
            ORDER BY s.roll_no
        ");
        mysqli_stmt_bind_param($stmt, "sii", $date, $subjectId, $courseId);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        
        $students = [];
        while ($row = mysqli_fetch_assoc($result)) {
            $students[] = $row;
        }
        mysqli_stmt_close($stmt);

        sendResponse('success', '', ['students' => $students]);
    } catch (Exception $e) {
        sendResponse('error', 'Failed to load attendance');
    }
}

// ==================== SAVE BULK ATTENDANCE ====================
if ($action === 'save_bulk_attendance') {
    try {
        $date = sanitizeInput($_POST['date'] ?? '');
        $subjectId = intval($_POST['subject_id'] ?? 0);
        $courseId = intval($_POST['course_id'] ?? 0);
        $attendanceJson = $_POST['attendance'] ?? '[]';
        $attendanceData = json_decode($attendanceJson, true);

        if (!$date || !$subjectId || !$courseId || empty($attendanceData)) {
            sendResponse('error', 'All fields are required');
        }

        $teacherInfo = getTeacherInfo($conn, $userId);
        $teacherId = $teacherInfo['id'];

        // Verify teacher teaches this subject
        $stmt = mysqli_prepare($conn, "SELECT id FROM teacher_subjects WHERE teacher_id = ? AND subject_id = ?");
        mysqli_stmt_bind_param($stmt, "ii", $teacherId, $subjectId);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        if (!mysqli_fetch_assoc($result)) {
            mysqli_stmt_close($stmt);
            sendResponse('error', 'You are not authorized to mark attendance for this subject');
        }
        mysqli_stmt_close($stmt);

        mysqli_autocommit($conn, FALSE);
        
        $successCount = 0;
        foreach ($attendanceData as $record) {
            $studentId = intval($record['student_id']);
            $status = sanitizeInput($record['status']);

            if (!in_array($status, ['present', 'absent', 'late'])) {
                continue;
            }

            // Check if attendance exists
            $stmt = mysqli_prepare($conn, "
                SELECT id FROM attendance 
                WHERE student_id = ? AND date = ? AND course_id = ? AND subject_id = ?
            ");
            mysqli_stmt_bind_param($stmt, "isii", $studentId, $date, $courseId, $subjectId);
            mysqli_stmt_execute($stmt);
            $result = mysqli_stmt_get_result($stmt);
            $existing = mysqli_fetch_assoc($result);
            mysqli_stmt_close($stmt);

            if ($existing) {
                // Update existing
                $stmt = mysqli_prepare($conn, "UPDATE attendance SET status = ? WHERE id = ?");
                mysqli_stmt_bind_param($stmt, "si", $status, $existing['id']);
            } else {
                // Insert new
                $stmt = mysqli_prepare($conn, "
                    INSERT INTO attendance (student_id, course_id, subject_id, date, status) 
                    VALUES (?, ?, ?, ?, ?)
                ");
                mysqli_stmt_bind_param($stmt, "iiiss", $studentId, $courseId, $subjectId, $date, $status);
            }

            if (mysqli_stmt_execute($stmt)) {
                $successCount++;
            }
            mysqli_stmt_close($stmt);
        }

        if ($successCount > 0) {
            mysqli_commit($conn);
            logActivity('Bulk attendance saved', "Date: $date, Subject: $subjectId, Count: $successCount");
            sendResponse('success', "Attendance saved successfully for $successCount students");
        } else {
            mysqli_rollback($conn);
            sendResponse('error', 'Failed to save attendance');
        }
    } catch (Exception $e) {
        if ($conn) {
            mysqli_rollback($conn);
        }
        sendResponse('error', 'An error occurred while saving attendance');
    } finally {
        if ($conn) {
            mysqli_autocommit($conn, TRUE);
        }
    }
}

// ==================== GET STUDENTS ====================
if ($action === 'get_students') {
    try {
        $courseId = intval($_POST['course_id'] ?? 0);

        if (!$courseId) {
            sendResponse('error', 'Course ID is required');
        }

        $stmt = mysqli_prepare($conn, "
            SELECT s.id, s.roll_no, u.name
            FROM students s
            JOIN users u ON s.user_id = u.id
            WHERE s.course_id = ?
            ORDER BY s.roll_no
        ");
        mysqli_stmt_bind_param($stmt, "i", $courseId);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        
        $students = [];
        while ($row = mysqli_fetch_assoc($result)) {
            $students[] = $row;
        }
        mysqli_stmt_close($stmt);

        sendResponse('success', '', ['students' => $students]);
    } catch (Exception $e) {
        sendResponse('error', 'Failed to load students');
    }
}

// ==================== ADD RESULT ====================
if ($action === 'add_result') {
    try {
        $studentId = intval($_POST['student_id'] ?? 0);
        $subjectId = intval($_POST['subject_id'] ?? 0);
        $courseId = intval($_POST['course_id'] ?? 0);
        $marks = intval($_POST['marks'] ?? -1);
        $grade = sanitizeInput($_POST['grade'] ?? '');
        $examType = sanitizeInput($_POST['exam_type'] ?? '');

        if (!$studentId || !$subjectId || !$courseId || $marks < 0 || !$grade || !$examType) {
            sendResponse('error', 'All fields are required');
        }

        if ($marks > 100) {
            sendResponse('error', 'Marks cannot exceed 100');
        }

        if (!in_array($examType, ['internal', 'midterm', 'final'])) {
            sendResponse('error', 'Invalid exam type');
        }

        $teacherInfo = getTeacherInfo($conn, $userId);
        $teacherId = $teacherInfo['id'];

        // Verify teacher teaches this subject
        $stmt = mysqli_prepare($conn, "SELECT id FROM teacher_subjects WHERE teacher_id = ? AND subject_id = ?");
        mysqli_stmt_bind_param($stmt, "ii", $teacherId, $subjectId);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        if (!mysqli_fetch_assoc($result)) {
            mysqli_stmt_close($stmt);
            sendResponse('error', 'You are not authorized to add results for this subject');
        }
        mysqli_stmt_close($stmt);

        // Insert result
        $stmt = mysqli_prepare($conn, "
            INSERT INTO results (student_id, course_id, subject_id, marks, grade, exam_type) 
            VALUES (?, ?, ?, ?, ?, ?)
        ");
        mysqli_stmt_bind_param($stmt, "iiiiss", $studentId, $courseId, $subjectId, $marks, $grade, $examType);

        if (mysqli_stmt_execute($stmt)) {
            mysqli_stmt_close($stmt);
            logActivity('Result added', "Student: $studentId, Subject: $subjectId, Marks: $marks");
            sendResponse('success', 'Result added successfully');
        } else {
            mysqli_stmt_close($stmt);
            sendResponse('error', 'Failed to add result');
        }
    } catch (Exception $e) {
        sendResponse('error', 'An error occurred while adding result');
    }
}

// ==================== GET RESULTS ====================
if ($action === 'get_results') {
    try {
        $subjectId = intval($_POST['subject_id'] ?? 0);
        $courseId = intval($_POST['course_id'] ?? 0);

        if (!$subjectId || !$courseId) {
            sendResponse('error', 'Subject and course are required');
        }

        $teacherInfo = getTeacherInfo($conn, $userId);
        $teacherId = $teacherInfo['id'];

        $stmt = mysqli_prepare($conn, "
            SELECT 
                r.id,
                r.marks,
                r.grade,
                r.exam_type,
                u.name as student_name,
                s.roll_no
            FROM results r
            JOIN students s ON r.student_id = s.id
            JOIN users u ON s.user_id = u.id
            JOIN teacher_subjects ts ON ts.subject_id = r.subject_id
            WHERE ts.teacher_id = ? AND r.subject_id = ? AND r.course_id = ?
            ORDER BY s.roll_no, r.exam_type
        ");
        mysqli_stmt_bind_param($stmt, "iii", $teacherId, $subjectId, $courseId);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        
        $results = [];
        while ($row = mysqli_fetch_assoc($result)) {
            $results[] = $row;
        }
        mysqli_stmt_close($stmt);

        sendResponse('success', '', ['results' => $results]);
    } catch (Exception $e) {
        sendResponse('error', 'Failed to load results');
    }
}

// ==================== DELETE RESULT ====================
if ($action === 'delete_result') {
    try {
        $resultId = intval($_POST['result_id'] ?? 0);
        if (!$resultId) {
            sendResponse('error', 'Result ID is required');
        }

        $teacherInfo = getTeacherInfo($conn, $userId);
        $teacherId = $teacherInfo['id'];

        // Verify ownership
        $stmt = mysqli_prepare($conn, "
            SELECT r.id
            FROM results r
            JOIN teacher_subjects ts ON ts.subject_id = r.subject_id
            WHERE r.id = ? AND ts.teacher_id = ?
        ");
        mysqli_stmt_bind_param($stmt, "ii", $resultId, $teacherId);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        if (!mysqli_fetch_assoc($result)) {
            mysqli_stmt_close($stmt);
            sendResponse('error', 'Unauthorized to delete this result');
        }
        mysqli_stmt_close($stmt);

        // Delete
        $stmt = mysqli_prepare($conn, "DELETE FROM results WHERE id = ?");
        mysqli_stmt_bind_param($stmt, "i", $resultId);
        
        if (mysqli_stmt_execute($stmt)) {
            mysqli_stmt_close($stmt);
            logActivity('Result deleted', "Result ID: $resultId");
            sendResponse('success', 'Result deleted successfully');
        } else {
            mysqli_stmt_close($stmt);
            sendResponse('error', 'Failed to delete result');
        }
    } catch (Exception $e) {
        sendResponse('error', 'An error occurred while deleting result');
    }
}

// ==================== GET ANNOUNCEMENTS ====================
if ($action === 'get_announcements') {
    try {
        $courseId = intval($_POST['course_id'] ?? 0);

        if (!$courseId) {
            sendResponse('error', 'Course ID is required');
        }

        $stmt = mysqli_prepare($conn, "
            SELECT 
                a.id,
                a.teacher_id,
                a.title,
                a.content,
                a.created_at,
                u.name as teacher_name
            FROM announcements a
            JOIN teachers t ON a.teacher_id = t.id
            JOIN users u ON t.user_id = u.id
            WHERE a.course_id = ?
            ORDER BY a.created_at DESC
        ");
        mysqli_stmt_bind_param($stmt, "i", $courseId);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        
        $announcements = [];
        while ($row = mysqli_fetch_assoc($result)) {
            $announcements[] = $row;
        }
        mysqli_stmt_close($stmt);

        sendResponse('success', '', ['announcements' => $announcements]);
    } catch (Exception $e) {
        sendResponse('error', 'Failed to load announcements');
    }
}

// ==================== ADD ANNOUNCEMENT ====================
if ($action === 'add_announcement') {
    try {
        $title = sanitizeInput($_POST['title'] ?? '');
        $content = sanitizeInput($_POST['content'] ?? '');
        $courseId = intval($_POST['course_id'] ?? 0);

        if (!$title || !$content || !$courseId) {
            sendResponse('error', 'All fields are required');
        }

        if (strlen($title) > 200) {
            sendResponse('error', 'Title is too long (max 200 characters)');
        }

        $teacherInfo = getTeacherInfo($conn, $userId);
        $teacherId = $teacherInfo['id'];

        $stmt = mysqli_prepare($conn, "
            INSERT INTO announcements (teacher_id, course_id, title, content) 
            VALUES (?, ?, ?, ?)
        ");
        mysqli_stmt_bind_param($stmt, "iiss", $teacherId, $courseId, $title, $content);

        if (mysqli_stmt_execute($stmt)) {
            mysqli_stmt_close($stmt);
            logActivity('Announcement posted', "Title: $title");
            sendResponse('success', 'Announcement posted successfully');
        } else {
            mysqli_stmt_close($stmt);
            sendResponse('error', 'Failed to post announcement');
        }
    } catch (Exception $e) {
        sendResponse('error', 'An error occurred while posting announcement');
    }
}

// ==================== DELETE ANNOUNCEMENT ====================
if ($action === 'delete_announcement') {
    try {
        $announcementId = intval($_POST['announcement_id'] ?? 0);
        if (!$announcementId) {
            sendResponse('error', 'Announcement ID is required');
        }

        $teacherInfo = getTeacherInfo($conn, $userId);
        $teacherId = $teacherInfo['id'];

        // Verify ownership
        $stmt = mysqli_prepare($conn, "SELECT id FROM announcements WHERE id = ? AND teacher_id = ?");
        mysqli_stmt_bind_param($stmt, "ii", $announcementId, $teacherId);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        if (!mysqli_fetch_assoc($result)) {
            mysqli_stmt_close($stmt);
            sendResponse('error', 'Unauthorized to delete this announcement');
        }
        mysqli_stmt_close($stmt);

        // Delete
        $stmt = mysqli_prepare($conn, "DELETE FROM announcements WHERE id = ?");
        mysqli_stmt_bind_param($stmt, "i", $announcementId);
        
        if (mysqli_stmt_execute($stmt)) {
            mysqli_stmt_close($stmt);
            logActivity('Announcement deleted', "ID: $announcementId");
            sendResponse('success', 'Announcement deleted successfully');
        } else {
            mysqli_stmt_close($stmt);
            sendResponse('error', 'Failed to delete announcement');
        }
    } catch (Exception $e) {
        sendResponse('error', 'An error occurred while deleting announcement');
    }
}

// ==================== GET FEE STATUS ====================
if ($action === 'get_fee_status') {
    try {
        $courseId = intval($_POST['course_id'] ?? 0);

        if (!$courseId) {
            sendResponse('error', 'Course ID is required');
        }

        $stmt = mysqli_prepare($conn, "
            SELECT 
                f.id,
                f.amount,
                f.due_date,
                f.status,
                f.payment_date,
                u.name as student_name,
                s.roll_no
            FROM fees f
            JOIN students s ON f.student_id = s.id
            JOIN users u ON s.user_id = u.id
            WHERE s.course_id = ?
            ORDER BY f.due_date DESC, s.roll_no
        ");
        mysqli_stmt_bind_param($stmt, "i", $courseId);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        
        $fees = [];
        while ($row = mysqli_fetch_assoc($result)) {
            $fees[] = $row;
        }
        mysqli_stmt_close($stmt);

        sendResponse('success', '', ['fees' => $fees]);
    } catch (Exception $e) {
        sendResponse('error', 'Failed to load fee status');
    }
}

// ==================== UPDATE FEE STATUS ====================
if ($action === 'update_fee_status') {
    try {
        $feeId = intval($_POST['fee_id'] ?? 0);
        $status = sanitizeInput($_POST['status'] ?? '');
        $paymentDate = sanitizeInput($_POST['payment_date'] ?? '');

        if (!$feeId || !$status) {
            sendResponse('error', 'Fee ID and status are required');
        }

        if (!in_array($status, ['paid', 'unpaid', 'partial'])) {
            sendResponse('error', 'Invalid status');
        }

        // Update based on status
        if ($status === 'paid' && $paymentDate) {
            $stmt = mysqli_prepare($conn, "UPDATE fees SET status = ?, payment_date = ? WHERE id = ?");
            mysqli_stmt_bind_param($stmt, "ssi", $status, $paymentDate, $feeId);
        } else if ($status === 'unpaid') {
            $stmt = mysqli_prepare($conn, "UPDATE fees SET status = ?, payment_date = NULL WHERE id = ?");
            mysqli_stmt_bind_param($stmt, "si", $status, $feeId);
        } else {
            $stmt = mysqli_prepare($conn, "UPDATE fees SET status = ? WHERE id = ?");
            mysqli_stmt_bind_param($stmt, "si", $status, $feeId);
        }

        if (mysqli_stmt_execute($stmt)) {
            mysqli_stmt_close($stmt);
            logActivity('Fee status updated', "Fee ID: $feeId, Status: $status");
            sendResponse('success', 'Fee status updated successfully');
        } else {
            mysqli_stmt_close($stmt);
            sendResponse('error', 'Failed to update fee status');
        }
    } catch (Exception $e) {
        sendResponse('error', 'An error occurred while updating fee status');
    }
}

// ==================== GET SUBJECT REQUESTS ====================
if ($action === 'get_subject_requests') {
    try {
        $teacherInfo = getTeacherInfo($conn, $userId);
        $teacherId = $teacherInfo['id'];

        $stmt = mysqli_prepare($conn, "
            SELECT 
                id,
                course_name,
                subject_name,
                status,
                requested_at
            FROM teacher_subject_requests
            WHERE teacher_id = ?
            ORDER BY requested_at DESC
        ");
        mysqli_stmt_bind_param($stmt, "i", $teacherId);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        
        $requests = [];
        while ($row = mysqli_fetch_assoc($result)) {
            $requests[] = $row;
        }
        mysqli_stmt_close($stmt);

        sendResponse('success', '', ['requests' => $requests]);
    } catch (Exception $e) {
        sendResponse('error', 'Failed to load requests');
    }
}

// ==================== GET COURSES ====================
if ($action === 'get_courses') {
    try {
        $stmt = mysqli_prepare($conn, "SELECT id, course_name FROM courses ORDER BY course_name");
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        
        $courses = [];
        while ($row = mysqli_fetch_assoc($result)) {
            $courses[] = $row;
        }
        mysqli_stmt_close($stmt);

        sendResponse('success', '', ['courses' => $courses]);
    } catch (Exception $e) {
        sendResponse('error', 'Failed to load courses');
    }
}

// ==================== GET SUBJECTS BY COURSE ====================
if ($action === 'get_subjects_by_course') {
    try {
        $courseId = intval($_POST['course_id'] ?? 0);
        if (!$courseId) {
            sendResponse('error', 'Course ID is required');
        }

        $stmt = mysqli_prepare($conn, "
            SELECT id, subject_name 
            FROM subjects 
            WHERE course_id = ? 
            ORDER BY subject_name
        ");
        mysqli_stmt_bind_param($stmt, "i", $courseId);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        
        $subjects = [];
        while ($row = mysqli_fetch_assoc($result)) {
            $subjects[] = $row;
        }
        mysqli_stmt_close($stmt);

        sendResponse('success', '', ['subjects' => $subjects]);
    } catch (Exception $e) {
        sendResponse('error', 'Failed to load subjects');
    }
}

// ==================== SUBMIT SUBJECT REQUEST ====================
if ($action === 'submit_subject_request') {
    try {
        $courseId = intval($_POST['course_id'] ?? 0);
        $subjectId = intval($_POST['subject_id'] ?? 0);

        if (!$courseId || !$subjectId) {
            sendResponse('error', 'Course and subject are required');
        }

        $teacherInfo = getTeacherInfo($conn, $userId);
        $teacherId = $teacherInfo['id'];

        // Check if already teaching
        $stmt = mysqli_prepare($conn, "SELECT id FROM teacher_subjects WHERE teacher_id = ? AND subject_id = ?");
        mysqli_stmt_bind_param($stmt, "ii", $teacherId, $subjectId);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        if (mysqli_fetch_assoc($result)) {
            mysqli_stmt_close($stmt);
            sendResponse('error', 'You already teach this subject');
        }
        mysqli_stmt_close($stmt);

        // Check if pending request exists
        $stmt = mysqli_prepare($conn, "
            SELECT id FROM teacher_subject_requests 
            WHERE teacher_id = ? AND course_id = ? AND subject_id = ? AND status = 'pending'
        ");
        mysqli_stmt_bind_param($stmt, "iii", $teacherId, $courseId, $subjectId);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        if (mysqli_fetch_assoc($result)) {
            mysqli_stmt_close($stmt);
            sendResponse('error', 'You already have a pending request for this subject');
        }
        mysqli_stmt_close($stmt);

        // Get course and subject names
        $stmt = mysqli_prepare($conn, "SELECT course_name FROM courses WHERE id = ?");
        mysqli_stmt_bind_param($stmt, "i", $courseId);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        $course = mysqli_fetch_assoc($result);
        mysqli_stmt_close($stmt);

        $stmt = mysqli_prepare($conn, "SELECT subject_name FROM subjects WHERE id = ?");
        mysqli_stmt_bind_param($stmt, "i", $subjectId);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        $subject = mysqli_fetch_assoc($result);
        mysqli_stmt_close($stmt);

        if (!$course || !$subject) {
            sendResponse('error', 'Invalid course or subject');
        }

        // Insert request
        $stmt = mysqli_prepare($conn, "
            INSERT INTO teacher_subject_requests 
            (teacher_id, user_id, course_id, course_name, subject_id, subject_name, status) 
            VALUES (?, ?, ?, ?, ?, ?, 'pending')
        ");
        mysqli_stmt_bind_param($stmt, "iiisis", 
            $teacherId, $userId, $courseId, $course['course_name'], 
            $subjectId, $subject['subject_name']
        );

        if (mysqli_stmt_execute($stmt)) {
            mysqli_stmt_close($stmt);
            logActivity('Subject request submitted', "Course: {$course['course_name']}, Subject: {$subject['subject_name']}");
            sendResponse('success', 'Subject request submitted successfully');
        } else {
            mysqli_stmt_close($stmt);
            sendResponse('error', 'Failed to submit request');
        }
    } catch (Exception $e) {
        sendResponse('error', 'An error occurred while submitting request');
    }
}

// ==================== CANCEL REQUEST ====================
if ($action === 'cancel_request') {
    try {
        $requestId = intval($_POST['request_id'] ?? 0);
        if (!$requestId) {
            sendResponse('error', 'Request ID is required');
        }

        $teacherInfo = getTeacherInfo($conn, $userId);
        $teacherId = $teacherInfo['id'];

        // Verify ownership and pending status
        $stmt = mysqli_prepare($conn, "
            SELECT id FROM teacher_subject_requests 
            WHERE id = ? AND teacher_id = ? AND status = 'pending'
        ");
        mysqli_stmt_bind_param($stmt, "ii", $requestId, $teacherId);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        if (!mysqli_fetch_assoc($result)) {
            mysqli_stmt_close($stmt);
            sendResponse('error', 'Cannot cancel this request');
        }
        mysqli_stmt_close($stmt);

        // Delete request
        $stmt = mysqli_prepare($conn, "DELETE FROM teacher_subject_requests WHERE id = ?");
        mysqli_stmt_bind_param($stmt, "i", $requestId);
        
        if (mysqli_stmt_execute($stmt)) {
            mysqli_stmt_close($stmt);
            logActivity('Subject request cancelled', "Request ID: $requestId");
            sendResponse('success', 'Request cancelled successfully');
        } else {
            mysqli_stmt_close($stmt);
            sendResponse('error', 'Failed to cancel request');
        }
    } catch (Exception $e) {
        sendResponse('error', 'An error occurred while cancelling request');
    }
}

// ==================== GENERATE ATTENDANCE REPORT ====================
if ($action === 'generate_attendance_report') {
    try {
        $subjectId = intval($_POST['subject_id'] ?? 0);
        $courseId = intval($_POST['course_id'] ?? 0);

        if (!$subjectId || !$courseId) {
            sendResponse('error', 'Subject and course are required');
        }

        $stmt = mysqli_prepare($conn, "
            SELECT 
                u.name as student_name,
                s.roll_no,
                COUNT(a.id) as total_classes,
                SUM(CASE WHEN a.status = 'present' THEN 1 ELSE 0 END) as present_count,
                SUM(CASE WHEN a.status = 'absent' THEN 1 ELSE 0 END) as absent_count,
                SUM(CASE WHEN a.status = 'late' THEN 1 ELSE 0 END) as late_count
            FROM students s
            JOIN users u ON s.user_id = u.id
            LEFT JOIN attendance a ON a.student_id = s.id AND a.subject_id = ?
            WHERE s.course_id = ?
            GROUP BY s.id, u.name, s.roll_no
            ORDER BY s.roll_no
        ");
        mysqli_stmt_bind_param($stmt, "ii", $subjectId, $courseId);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        
        $report = [];
        while ($row = mysqli_fetch_assoc($result)) {
            $report[] = $row;
        }
        mysqli_stmt_close($stmt);

        sendResponse('success', '', ['report' => $report]);
    } catch (Exception $e) {
        sendResponse('error', 'Failed to generate attendance report');
    }
}

// ==================== GENERATE RESULTS REPORT ====================
if ($action === 'generate_results_report') {
    try {
        $subjectId = intval($_POST['subject_id'] ?? 0);
        $courseId = intval($_POST['course_id'] ?? 0);

        if (!$subjectId || !$courseId) {
            sendResponse('error', 'Subject and course are required');
        }

        $stmt = mysqli_prepare($conn, "
            SELECT 
                u.name as student_name,
                s.roll_no,
                COALESCE(ROUND(AVG(r.marks), 1), 0) as avg_marks,
                COALESCE(MIN(r.grade), '-') as best_grade,
                COUNT(r.id) as total_exams
            FROM students s
            JOIN users u ON s.user_id = u.id
            LEFT JOIN results r ON r.student_id = s.id AND r.subject_id = ?
            WHERE s.course_id = ?
            GROUP BY s.id, u.name, s.roll_no
            ORDER BY s.roll_no
        ");
        mysqli_stmt_bind_param($stmt, "ii", $subjectId, $courseId);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        
        $report = [];
        while ($row = mysqli_fetch_assoc($result)) {
            $report[] = $row;
        }
        mysqli_stmt_close($stmt);

        sendResponse('success', '', ['report' => $report]);
    } catch (Exception $e) {
        sendResponse('error', 'Failed to generate results report');
    }
}

// ==================== LOGOUT ====================
if ($action === 'logout') {
    logActivity('User logged out');
    session_destroy();
    sendResponse('success', 'Logged out successfully');
}

// ==================== INVALID ACTION ====================
sendResponse('error', 'Invalid action: ' . $action);

// Close database connection
if ($conn) {
    mysqli_close($conn);
}
?>