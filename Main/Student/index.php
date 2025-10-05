<?php
session_start();
header('Content-Type: application/json');

// Enable error reporting for debugging
error_reporting(E_ALL);
ini_set('display_errors', 0);
ini_set('log_errors', 1);

// DB Connection
$conn = mysqli_connect("localhost", "root", "", "student");
if (!$conn) {
    echo json_encode(['status' => 'error', 'message' => 'DB connection failed: ' . mysqli_connect_error()]);
    exit;
}

$action = $_POST['action'] ?? $_GET['action'] ?? '';

// Check if user is logged in and is a student
if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'student') {
    echo json_encode(['status' => 'error', 'message' => 'Unauthorized access']);
    exit;
}

$user_id = $_SESSION['user_id'];

if ($action === 'get_profile') {
    try {
        // Get user and student basic info
        $stmt = mysqli_prepare($conn, "
            SELECT u.name, u.email, s.roll_no, s.course_id, s.year, c.course_name, c.course_code, s.id as student_id
            FROM users u 
            JOIN students s ON u.id = s.user_id 
            JOIN courses c ON s.course_id = c.id 
            WHERE u.id = ?
        ");
        mysqli_stmt_bind_param($stmt, "i", $user_id);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        
        if (!$row = mysqli_fetch_assoc($result)) {
            throw new Exception('Student profile not found');
        }
        
        $profile = $row;
        mysqli_stmt_close($stmt);
        
        // Get parent/guardian info
        $stmt = mysqli_prepare($conn, "
            SELECT relation, phone, address, u.name as parent_name
            FROM parents p 
            JOIN users u ON p.user_id = u.id
            WHERE p.student_id = ?
        ");
        mysqli_stmt_bind_param($stmt, "i", $profile['student_id']);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        
        $parents = [];
        while ($row = mysqli_fetch_assoc($result)) {
            $parents[] = $row;
        }
        mysqli_stmt_close($stmt);
        
        $profile['parents'] = $parents;
        
        echo json_encode(['status' => 'success', 'profile' => $profile]);
        
    } catch (Exception $e) {
        echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
    }
}

elseif ($action === 'get_subjects') {
    try {
        // Get student's course_id
        $stmt = mysqli_prepare($conn, "SELECT course_id, id as student_id FROM students WHERE user_id = ?");
        mysqli_stmt_bind_param($stmt, "i", $user_id);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        
        if (!$row = mysqli_fetch_assoc($result)) {
            throw new Exception('Student not found');
        }
        
        $course_id = $row['course_id'];
        mysqli_stmt_close($stmt);
        
        // Get subjects with assigned teachers
        $stmt = mysqli_prepare($conn, "
            SELECT s.id, s.subject_name, s.subject_code, s.semester,
                   u.name as teacher_name, t.id as teacher_id
            FROM subjects s
            LEFT JOIN teacher_subjects ts ON s.id = ts.subject_id
            LEFT JOIN teachers t ON ts.teacher_id = t.id
            LEFT JOIN users u ON t.user_id = u.id
            WHERE s.course_id = ?
            ORDER BY s.semester, s.subject_name
        ");
        mysqli_stmt_bind_param($stmt, "i", $course_id);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        
        $subjects = [];
        while ($row = mysqli_fetch_assoc($result)) {
            $subjects[] = $row;
        }
        mysqli_stmt_close($stmt);
        
        echo json_encode(['status' => 'success', 'subjects' => $subjects]);
        
    } catch (Exception $e) {
        echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
    }
}

elseif ($action === 'get_attendance') {
    try {
        // Get student info
        $stmt = mysqli_prepare($conn, "SELECT id as student_id, course_id FROM students WHERE user_id = ?");
        mysqli_stmt_bind_param($stmt, "i", $user_id);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        
        if (!$row = mysqli_fetch_assoc($result)) {
            throw new Exception('Student not found');
        }
        
        $student_id = $row['student_id'];
        $course_id = $row['course_id'];
        mysqli_stmt_close($stmt);
        
        // Get attendance statistics per subject
        $stmt = mysqli_prepare($conn, "
            SELECT s.subject_name, s.subject_code,
                   COUNT(*) as total_classes,
                   SUM(CASE WHEN a.status = 'present' THEN 1 ELSE 0 END) as present_count,
                   SUM(CASE WHEN a.status = 'late' THEN 1 ELSE 0 END) as late_count,
                   ROUND((SUM(CASE WHEN a.status = 'present' THEN 1 ELSE 0 END) / COUNT(*)) * 100, 2) as attendance_percentage
            FROM attendance a
            JOIN subjects s ON a.subject_id = s.id
            WHERE a.student_id = ? AND a.course_id = ?
            GROUP BY s.id, s.subject_name, s.subject_code
            ORDER BY s.subject_name
        ");
        mysqli_stmt_bind_param($stmt, "ii", $student_id, $course_id);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        
        $attendance = [];
        while ($row = mysqli_fetch_assoc($result)) {
            $attendance[] = $row;
        }
        mysqli_stmt_close($stmt);
        
        echo json_encode(['status' => 'success', 'attendance' => $attendance]);
        
    } catch (Exception $e) {
        echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
    }
}

elseif ($action === 'get_results') {
    $exam_type = $_GET['exam_type'] ?? 'all';
    
    try {
        // Get student info
        $stmt = mysqli_prepare($conn, "SELECT id as student_id, course_id FROM students WHERE user_id = ?");
        mysqli_stmt_bind_param($stmt, "i", $user_id);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        
        if (!$row = mysqli_fetch_assoc($result)) {
            throw new Exception('Student not found');
        }
        
        $student_id = $row['student_id'];
        $course_id = $row['course_id'];
        mysqli_stmt_close($stmt);
        
        // Build query based on exam type filter
        $whereClause = "WHERE r.student_id = ? AND r.course_id = ?";
        $params = [$student_id, $course_id];
        $types = "ii";
        
        if ($exam_type !== 'all') {
            $whereClause .= " AND r.exam_type = ?";
            $params[] = $exam_type;
            $types .= "s";
        }
        
        // Get results
        $stmt = mysqli_prepare($conn, "
            SELECT s.subject_name, s.subject_code, r.marks, r.grade, r.exam_type, s.semester
            FROM results r
            JOIN subjects s ON r.subject_id = s.id
            $whereClause
            ORDER BY s.semester, s.subject_name, r.exam_type
        ");
        mysqli_stmt_bind_param($stmt, $types, ...$params);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        
        $results = [];
        while ($row = mysqli_fetch_assoc($result)) {
            $results[] = $row;
        }
        mysqli_stmt_close($stmt);
        
        echo json_encode(['status' => 'success', 'results' => $results]);
        
    } catch (Exception $e) {
        echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
    }
}

elseif ($action === 'get_fees') {
    try {
        // Get student info
        $stmt = mysqli_prepare($conn, "SELECT id as student_id, course_id FROM students WHERE user_id = ?");
        mysqli_stmt_bind_param($stmt, "i", $user_id);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        
        if (!$row = mysqli_fetch_assoc($result)) {
            throw new Exception('Student not found');
        }
        
        $student_id = $row['student_id'];
        $course_id = $row['course_id'];
        mysqli_stmt_close($stmt);
        
        // Get fee records
        $stmt = mysqli_prepare($conn, "
            SELECT amount, due_date, status, payment_date,
                   CASE WHEN due_date < CURDATE() AND status != 'paid' THEN 1 ELSE 0 END as is_overdue
            FROM fees
            WHERE student_id = ? AND course_id = ?
            ORDER BY due_date DESC
        ");
        mysqli_stmt_bind_param($stmt, "ii", $student_id, $course_id);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        
        $fees = [];
        while ($row = mysqli_fetch_assoc($result)) {
            $fees[] = $row;
        }
        mysqli_stmt_close($stmt);
        
        echo json_encode(['status' => 'success', 'fees' => $fees]);
        
    } catch (Exception $e) {
        echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
    }
}

elseif ($action === 'get_announcements') {
    try {
        // Get student's course_id
        $stmt = mysqli_prepare($conn, "SELECT course_id FROM students WHERE user_id = ?");
        mysqli_stmt_bind_param($stmt, "i", $user_id);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        
        if (!$row = mysqli_fetch_assoc($result)) {
            throw new Exception('Student not found');
        }
        
        $course_id = $row['course_id'];
        mysqli_stmt_close($stmt);
        
        // Get announcements
        $stmt = mysqli_prepare($conn, "
            SELECT a.title, a.content, a.created_at, u.name as teacher_name
            FROM announcements a
            JOIN teachers t ON a.teacher_id = t.id
            JOIN users u ON t.user_id = u.id
            WHERE a.course_id = ?
            ORDER BY a.created_at DESC
            LIMIT 10
        ");
        mysqli_stmt_bind_param($stmt, "i", $course_id);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        
        $announcements = [];
        while ($row = mysqli_fetch_assoc($result)) {
            $announcements[] = $row;
        }
        mysqli_stmt_close($stmt);
        
        echo json_encode(['status' => 'success', 'announcements' => $announcements]);
        
    } catch (Exception $e) {
        echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
    }
}

else {
    echo json_encode(['status' => 'error', 'message' => 'Invalid action']);
}

mysqli_close($conn);
?>