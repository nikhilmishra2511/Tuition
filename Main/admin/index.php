<?php
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

// Handle preflight requests
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

// Database configuration
$host = 'localhost';
$dbname = 'student';
$username = 'root';  // Change as per your setup
$password = '';      // Change as per your setup

// Create database connection
try {
    $pdo = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8", $username, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch(PDOException $e) {
    die(json_encode(['success' => false, 'error' => 'Database connection failed: ' . $e->getMessage()]));
}

// Get the action parameter
$action = $_GET['action'] ?? '';

// Handle different actions
switch($action) {
    case 'dashboard':
        handleDashboard($pdo);
        break;
    
    // Course management
    case 'get_courses':
        getCourses($pdo);
        break;
    case 'add_course':
        addCourse($pdo);
        break;
    case 'delete_course':
        deleteCourse($pdo);
        break;
    
    // Subject management
    case 'get_subjects':
        getSubjects($pdo);
        break;
    case 'add_subject':
        addSubject($pdo);
        break;
    case 'delete_subject':
        deleteSubject($pdo);
        break;
    case 'get_subjects_by_course':
        getSubjectsByCourse($pdo);
        break;
    
    // User management
    case 'get_users':
        getUsers($pdo);
        break;
    case 'delete_user':
        deleteUser($pdo);
        break;
    
    // Student management
    case 'get_students':
        getStudents($pdo);
        break;
    case 'delete_student':
        deleteStudent($pdo);
        break;
    
    // Teacher management
    case 'get_teachers':
        getTeachers($pdo);
        break;
    case 'delete_teacher':
        deleteTeacher($pdo);
        break;
    case 'get_teacher_requests':
        getTeacherRequests($pdo);
        break;
    case 'approve_teacher_request':
        approveTeacherRequest($pdo);
        break;
    case 'reject_teacher_request':
        rejectTeacherRequest($pdo);
        break;
    
    // Parent management
    case 'get_parents':
        getParents($pdo);
        break;
    case 'delete_parent':
        deleteParent($pdo);
        break;
    
    // Attendance management
    case 'get_attendance':
        getAttendance($pdo);
        break;
    case 'delete_attendance':
        deleteAttendance($pdo);
        break;
    
    // Results management
    case 'get_results':
        getResults($pdo);
        break;
    case 'delete_result':
        deleteResult($pdo);
        break;
    
    // Fee management - Admin can only view fees
    case 'get_fees':
        getFees($pdo);
        break;
    
    // Announcement management
    case 'get_announcements':
        getAnnouncements($pdo);
        break;
    case 'add_announcement':
        addAnnouncement($pdo);
        break;
    case 'delete_announcement':
        deleteAnnouncement($pdo);
        break;
    
    default:
        echo json_encode(['success' => false, 'error' => 'Invalid action']);
        break;
}

// Dashboard function - Get summary statistics
function handleDashboard($pdo) {
    try {
        // Get total users
        $stmt = $pdo->query("SELECT COUNT(*) as count FROM users");
        $totalUsers = $stmt->fetch(PDO::FETCH_ASSOC)['count'];
        
        // Get total students
        $stmt = $pdo->query("SELECT COUNT(*) as count FROM students");
        $totalStudents = $stmt->fetch(PDO::FETCH_ASSOC)['count'];
        
        // Get total teachers
        $stmt = $pdo->query("SELECT COUNT(*) as count FROM teachers");
        $totalTeachers = $stmt->fetch(PDO::FETCH_ASSOC)['count'];
        
        // Get total courses
        $stmt = $pdo->query("SELECT COUNT(*) as count FROM courses");
        $totalCourses = $stmt->fetch(PDO::FETCH_ASSOC)['count'];
        
        // Get pending teacher requests
        $stmt = $pdo->query("SELECT COUNT(*) as count FROM teacher_subject_requests WHERE status = 'pending'");
        $pendingRequests = $stmt->fetch(PDO::FETCH_ASSOC)['count'];
        
        // Get unpaid fees
        $stmt = $pdo->query("SELECT COUNT(*) as count FROM fees WHERE status = 'unpaid'");
        $unpaidFees = $stmt->fetch(PDO::FETCH_ASSOC)['count'];
        
        echo json_encode([
            'success' => true,
            'data' => [
                'total_users' => $totalUsers,
                'total_students' => $totalStudents,
                'total_teachers' => $totalTeachers,
                'total_courses' => $totalCourses,
                'pending_requests' => $pendingRequests,
                'unpaid_fees' => $unpaidFees
            ]
        ]);
    } catch(Exception $e) {
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
    }
}

// Course Management Functions
function getCourses($pdo) {
    try {
        $stmt = $pdo->query("SELECT * FROM courses ORDER BY id DESC");
        $courses = $stmt->fetchAll(PDO::FETCH_ASSOC);
        echo json_encode(['success' => true, 'data' => $courses]);
    } catch(Exception $e) {
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
    }
}

function addCourse($pdo) {
    try {
        $input = json_decode(file_get_contents('php://input'), true);
        
        $courseName = trim($input['course_name'] ?? '');
        $courseCode = trim($input['course_code'] ?? '');
        $durationYears = (int)($input['duration_years'] ?? 3);
        
        if (empty($courseName) || empty($courseCode)) {
            throw new Exception('Course name and code are required');
        }
        
        // Check if course code already exists
        $stmt = $pdo->prepare("SELECT id FROM courses WHERE course_code = ?");
        $stmt->execute([$courseCode]);
        if ($stmt->fetch()) {
            throw new Exception('Course code already exists');
        }
        
        $stmt = $pdo->prepare("INSERT INTO courses (course_name, course_code, duration_years) VALUES (?, ?, ?)");
        $stmt->execute([$courseName, $courseCode, $durationYears]);
        
        echo json_encode(['success' => true, 'message' => 'Course added successfully', 'id' => $pdo->lastInsertId()]);
    } catch(Exception $e) {
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
    }
}

function deleteCourse($pdo) {
    try {
        $input = json_decode(file_get_contents('php://input'), true);
        $courseId = (int)($input['id'] ?? 0);
        
        if ($courseId <= 0) {
            throw new Exception('Invalid course ID');
        }
        
        // Check if course has associated records
        $stmt = $pdo->prepare("SELECT COUNT(*) as count FROM students WHERE course_id = ?");
        $stmt->execute([$courseId]);
        $studentCount = $stmt->fetch(PDO::FETCH_ASSOC)['count'];
        
        if ($studentCount > 0) {
            throw new Exception("Cannot delete course. It has $studentCount associated students.");
        }
        
        $stmt = $pdo->prepare("DELETE FROM courses WHERE id = ?");
        $stmt->execute([$courseId]);
        
        if ($stmt->rowCount() === 0) {
            throw new Exception('Course not found');
        }
        
        echo json_encode(['success' => true, 'message' => 'Course deleted successfully']);
    } catch(Exception $e) {
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
    }
}

// Subject Management Functions
function getSubjects($pdo) {
    try {
        $stmt = $pdo->query("
            SELECT s.*, c.course_name 
            FROM subjects s 
            LEFT JOIN courses c ON s.course_id = c.id 
            ORDER BY c.course_name, s.semester, s.subject_name
        ");
        $subjects = $stmt->fetchAll(PDO::FETCH_ASSOC);
        echo json_encode(['success' => true, 'data' => $subjects]);
    } catch(Exception $e) {
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
    }
}

function addSubject($pdo) {
    try {
        $input = json_decode(file_get_contents('php://input'), true);
        
        $subjectName = trim($input['subject_name'] ?? '');
        $subjectCode = trim($input['subject_code'] ?? '');
        $courseId = (int)($input['course_id'] ?? 0);
        $semester = (int)($input['semester'] ?? 1);
        
        if (empty($subjectName) || empty($subjectCode) || $courseId <= 0) {
            throw new Exception('All fields are required');
        }
        
        // Check if course exists
        $stmt = $pdo->prepare("SELECT id FROM courses WHERE id = ?");
        $stmt->execute([$courseId]);
        if (!$stmt->fetch()) {
            throw new Exception('Selected course does not exist');
        }
        
        // Check if subject code already exists
        $stmt = $pdo->prepare("SELECT id FROM subjects WHERE subject_code = ?");
        $stmt->execute([$subjectCode]);
        if ($stmt->fetch()) {
            throw new Exception('Subject code already exists');
        }
        
        $stmt = $pdo->prepare("INSERT INTO subjects (subject_name, subject_code, course_id, semester) VALUES (?, ?, ?, ?)");
        $stmt->execute([$subjectName, $subjectCode, $courseId, $semester]);
        
        echo json_encode(['success' => true, 'message' => 'Subject added successfully', 'id' => $pdo->lastInsertId()]);
    } catch(Exception $e) {
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
    }
}

function deleteSubject($pdo) {
    try {
        $input = json_decode(file_get_contents('php://input'), true);
        $subjectId = (int)($input['id'] ?? 0);
        
        if ($subjectId <= 0) {
            throw new Exception('Invalid subject ID');
        }
        
        $stmt = $pdo->prepare("DELETE FROM subjects WHERE id = ?");
        $stmt->execute([$subjectId]);
        
        if ($stmt->rowCount() === 0) {
            throw new Exception('Subject not found');
        }
        
        echo json_encode(['success' => true, 'message' => 'Subject deleted successfully']);
    } catch(Exception $e) {
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
    }
}

function getSubjectsByCourse($pdo) {
    try {
        $courseId = (int)($_GET['course_id'] ?? 0);
        
        if ($courseId <= 0) {
            throw new Exception('Invalid course ID');
        }
        
        $stmt = $pdo->prepare("SELECT * FROM subjects WHERE course_id = ? ORDER BY semester, subject_name");
        $stmt->execute([$courseId]);
        $subjects = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        echo json_encode(['success' => true, 'data' => $subjects]);
    } catch(Exception $e) {
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
    }
}

// User Management Functions
function getUsers($pdo) {
    try {
        $stmt = $pdo->query("SELECT id, name, email, role FROM users ORDER BY id DESC");
        $users = $stmt->fetchAll(PDO::FETCH_ASSOC);
        echo json_encode(['success' => true, 'data' => $users]);
    } catch(Exception $e) {
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
    }
}

function deleteUser($pdo) {
    try {
        $input = json_decode(file_get_contents('php://input'), true);
        $userId = (int)($input['id'] ?? 0);
        
        if ($userId <= 0) {
            throw new Exception('Invalid user ID');
        }
        
        // Check if user is admin
        $stmt = $pdo->prepare("SELECT role FROM users WHERE id = ?");
        $stmt->execute([$userId]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$user) {
            throw new Exception('User not found');
        }
        
        if ($user['role'] === 'admin') {
            throw new Exception('Cannot delete admin users');
        }
        
        $stmt = $pdo->prepare("DELETE FROM users WHERE id = ?");
        $stmt->execute([$userId]);
        
        echo json_encode(['success' => true, 'message' => 'User deleted successfully']);
    } catch(Exception $e) {
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
    }
}

// Student Management Functions
function getStudents($pdo) {
    try {
        $stmt = $pdo->query("
            SELECT s.*, u.name, u.email, c.course_name
            FROM students s 
            LEFT JOIN users u ON s.user_id = u.id 
            LEFT JOIN courses c ON s.course_id = c.id 
            ORDER BY s.id DESC
        ");
        $students = $stmt->fetchAll(PDO::FETCH_ASSOC);
        echo json_encode(['success' => true, 'data' => $students]);
    } catch(Exception $e) {
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
    }
}

function deleteStudent($pdo) {
    try {
        $input = json_decode(file_get_contents('php://input'), true);
        $studentId = (int)($input['id'] ?? 0);
        
        if ($studentId <= 0) {
            throw new Exception('Invalid student ID');
        }
        
        $pdo->beginTransaction();
        
        try {
            // Get user_id first
            $stmt = $pdo->prepare("SELECT user_id FROM students WHERE id = ?");
            $stmt->execute([$studentId]);
            $student = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if (!$student) {
                throw new Exception('Student not found');
            }
            
            // Delete student record (cascade will handle related records)
            $stmt = $pdo->prepare("DELETE FROM students WHERE id = ?");
            $stmt->execute([$studentId]);
            
            // Delete user account
            $stmt = $pdo->prepare("DELETE FROM users WHERE id = ?");
            $stmt->execute([$student['user_id']]);
            
            $pdo->commit();
            echo json_encode(['success' => true, 'message' => 'Student deleted successfully']);
        } catch(Exception $e) {
            $pdo->rollBack();
            throw $e;
        }
    } catch(Exception $e) {
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
    }
}

// Teacher Management Functions
function getTeachers($pdo) {
    try {
        $stmt = $pdo->query("
            SELECT t.*, u.name, u.email, c.course_name,
                   GROUP_CONCAT(DISTINCT s.subject_name ORDER BY s.subject_name SEPARATOR ', ') as subjects
            FROM teachers t 
            LEFT JOIN users u ON t.user_id = u.id 
            LEFT JOIN courses c ON t.course_id = c.id 
            LEFT JOIN teacher_subjects ts ON t.id = ts.teacher_id
            LEFT JOIN subjects s ON ts.subject_id = s.id
            GROUP BY t.id
            ORDER BY t.id DESC
        ");
        $teachers = $stmt->fetchAll(PDO::FETCH_ASSOC);
        echo json_encode(['success' => true, 'data' => $teachers]);
    } catch(Exception $e) {
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
    }
}

function deleteTeacher($pdo) {
    try {
        $input = json_decode(file_get_contents('php://input'), true);
        $teacherId = (int)($input['id'] ?? 0);
        
        if ($teacherId <= 0) {
            throw new Exception('Invalid teacher ID');
        }
        
        $pdo->beginTransaction();
        
        try {
            // Get user_id first
            $stmt = $pdo->prepare("SELECT user_id FROM teachers WHERE id = ?");
            $stmt->execute([$teacherId]);
            $teacher = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if (!$teacher) {
                throw new Exception('Teacher not found');
            }
            
            // Delete teacher record (cascade will handle related records)
            $stmt = $pdo->prepare("DELETE FROM teachers WHERE id = ?");
            $stmt->execute([$teacherId]);
            
            // Delete user account
            $stmt = $pdo->prepare("DELETE FROM users WHERE id = ?");
            $stmt->execute([$teacher['user_id']]);
            
            $pdo->commit();
            echo json_encode(['success' => true, 'message' => 'Teacher deleted successfully']);
        } catch(Exception $e) {
            $pdo->rollBack();
            throw $e;
        }
    } catch(Exception $e) {
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
    }
}

function getTeacherRequests($pdo) {
    try {
        $stmt = $pdo->query("
            SELECT tsr.*, u.name as teacher_name, u.email as teacher_email
            FROM teacher_subject_requests tsr
            LEFT JOIN users u ON tsr.user_id = u.id
            ORDER BY 
                CASE tsr.status 
                    WHEN 'pending' THEN 1 
                    WHEN 'approved' THEN 2 
                    WHEN 'rejected' THEN 3 
                END,
                tsr.requested_at DESC
        ");
        $requests = $stmt->fetchAll(PDO::FETCH_ASSOC);
        echo json_encode(['success' => true, 'data' => $requests]);
    } catch(Exception $e) {
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
    }
}

function approveTeacherRequest($pdo) {
    try {
        $input = json_decode(file_get_contents('php://input'), true);
        $requestId = (int)($input['request_id'] ?? 0);
        
        if ($requestId <= 0) {
            throw new Exception('Invalid request ID');
        }
        
        $pdo->beginTransaction();
        
        try {
            // Get request details
            $stmt = $pdo->prepare("SELECT * FROM teacher_subject_requests WHERE id = ?");
            $stmt->execute([$requestId]);
            $request = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if (!$request) {
                throw new Exception('Request not found');
            }
            
            if ($request['status'] !== 'pending') {
                throw new Exception('Request has already been processed');
            }
            
            // Check if teacher-subject combination already exists
            $stmt = $pdo->prepare("SELECT id FROM teacher_subjects WHERE teacher_id = ? AND subject_id = ?");
            $stmt->execute([$request['teacher_id'], $request['subject_id']]);
            if ($stmt->fetch()) {
                throw new Exception('Teacher is already assigned to this subject');
            }
            
            // Add to teacher_subjects table
            $stmt = $pdo->prepare("INSERT INTO teacher_subjects (teacher_id, subject_id) VALUES (?, ?)");
            $stmt->execute([$request['teacher_id'], $request['subject_id']]);
            
            // Update request status
            $stmt = $pdo->prepare("UPDATE teacher_subject_requests SET status = 'approved' WHERE id = ?");
            $stmt->execute([$requestId]);
            
            $pdo->commit();
            echo json_encode(['success' => true, 'message' => 'Teacher request approved successfully']);
        } catch(Exception $e) {
            $pdo->rollBack();
            throw $e;
        }
    } catch(Exception $e) {
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
    }
}

function rejectTeacherRequest($pdo) {
    try {
        $input = json_decode(file_get_contents('php://input'), true);
        $requestId = (int)($input['request_id'] ?? 0);
        
        if ($requestId <= 0) {
            throw new Exception('Invalid request ID');
        }
        
        // Check if request exists and is pending
        $stmt = $pdo->prepare("SELECT status FROM teacher_subject_requests WHERE id = ?");
        $stmt->execute([$requestId]);
        $request = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$request) {
            throw new Exception('Request not found');
        }
        
        if ($request['status'] !== 'pending') {
            throw new Exception('Request has already been processed');
        }
        
        $stmt = $pdo->prepare("UPDATE teacher_subject_requests SET status = 'rejected' WHERE id = ?");
        $stmt->execute([$requestId]);
        
        echo json_encode(['success' => true, 'message' => 'Teacher request rejected successfully']);
    } catch(Exception $e) {
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
    }
}

// Parent Management Functions
function getParents($pdo) {
    try {
        $stmt = $pdo->query("
            SELECT p.*, u.name as parent_name, u.email as parent_email, 
                   s.roll_no, st.name as student_name, c.course_name
            FROM parents p 
            LEFT JOIN users u ON p.user_id = u.id 
            LEFT JOIN students s ON p.student_id = s.id 
            LEFT JOIN users st ON s.user_id = st.id
            LEFT JOIN courses c ON s.course_id = c.id
            ORDER BY p.id DESC
        ");
        $parents = $stmt->fetchAll(PDO::FETCH_ASSOC);
        echo json_encode(['success' => true, 'data' => $parents]);
    } catch(Exception $e) {
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
    }
}

function deleteParent($pdo) {
    try {
        $input = json_decode(file_get_contents('php://input'), true);
        $parentId = (int)($input['id'] ?? 0);
        
        if ($parentId <= 0) {
            throw new Exception('Invalid parent ID');
        }
        
        $pdo->beginTransaction();
        
        try {
            // Get user_id first
            $stmt = $pdo->prepare("SELECT user_id FROM parents WHERE id = ?");
            $stmt->execute([$parentId]);
            $parent = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if (!$parent) {
                throw new Exception('Parent not found');
            }
            
            // Delete parent record
            $stmt = $pdo->prepare("DELETE FROM parents WHERE id = ?");
            $stmt->execute([$parentId]);
            
            // Delete user account
            $stmt = $pdo->prepare("DELETE FROM users WHERE id = ?");
            $stmt->execute([$parent['user_id']]);
            
            $pdo->commit();
            echo json_encode(['success' => true, 'message' => 'Parent deleted successfully']);
        } catch(Exception $e) {
            $pdo->rollBack();
            throw $e;
        }
    } catch(Exception $e) {
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
    }
}

// Attendance Management Functions
function getAttendance($pdo) {
    try {
        $courseId = (int)($_GET['course_id'] ?? 0);
        $subjectId = (int)($_GET['subject_id'] ?? 0);
        $startDate = $_GET['start_date'] ?? '';
        $endDate = $_GET['end_date'] ?? '';
        $limit = (int)($_GET['limit'] ?? 100);
        
        $whereClause = "WHERE 1=1";
        $params = [];
        
        if ($courseId > 0) {
            $whereClause .= " AND a.course_id = ?";
            $params[] = $courseId;
        }
        
        if ($subjectId > 0) {
            $whereClause .= " AND a.subject_id = ?";
            $params[] = $subjectId;
        }
        
        if (!empty($startDate)) {
            $whereClause .= " AND a.date >= ?";
            $params[] = $startDate;
        }
        
        if (!empty($endDate)) {
            $whereClause .= " AND a.date <= ?";
            $params[] = $endDate;
        }
        
        $stmt = $pdo->prepare("
            SELECT a.*, u.name as student_name, s.roll_no, 
                   c.course_name, sub.subject_name
            FROM attendance a 
            LEFT JOIN students s ON a.student_id = s.id 
            LEFT JOIN users u ON s.user_id = u.id
            LEFT JOIN courses c ON a.course_id = c.id
            LEFT JOIN subjects sub ON a.subject_id = sub.id
            $whereClause
            ORDER BY a.date DESC, c.course_name, s.roll_no
            LIMIT ?
        ");
        $params[] = $limit;
        $stmt->execute($params);
        $attendance = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        echo json_encode(['success' => true, 'data' => $attendance]);
    } catch(Exception $e) {
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
    }
}

function deleteAttendance($pdo) {
    try {
        $input = json_decode(file_get_contents('php://input'), true);
        $attendanceId = (int)($input['id'] ?? 0);
        
        if ($attendanceId <= 0) {
            throw new Exception('Invalid attendance ID');
        }
        
        $stmt = $pdo->prepare("DELETE FROM attendance WHERE id = ?");
        $stmt->execute([$attendanceId]);
        
        if ($stmt->rowCount() === 0) {
            throw new Exception('Attendance record not found');
        }
        
        echo json_encode(['success' => true, 'message' => 'Attendance record deleted successfully']);
    } catch(Exception $e) {
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
    }
}

// Results Management Functions
function getResults($pdo) {
    try {
        $courseId = (int)($_GET['course_id'] ?? 0);
        $subjectId = (int)($_GET['subject_id'] ?? 0);
        $examType = $_GET['exam_type'] ?? '';
        $limit = (int)($_GET['limit'] ?? 100);
        
        $whereClause = "WHERE 1=1";
        $params = [];
        
        if ($courseId > 0) {
            $whereClause .= " AND r.course_id = ?";
            $params[] = $courseId;
        }
        
        if ($subjectId > 0) {
            $whereClause .= " AND r.subject_id = ?";
            $params[] = $subjectId;
        }
        
        if (!empty($examType)) {
            $whereClause .= " AND r.exam_type = ?";
            $params[] = $examType;
        }
        
        $stmt = $pdo->prepare("
            SELECT r.*, u.name as student_name, s.roll_no, 
                   c.course_name, sub.subject_name
            FROM results r 
            LEFT JOIN students s ON r.student_id = s.id 
            LEFT JOIN users u ON s.user_id = u.id
            LEFT JOIN courses c ON r.course_id = c.id
            LEFT JOIN subjects sub ON r.subject_id = sub.id
            $whereClause
            ORDER BY c.course_name, s.roll_no, r.exam_type, sub.subject_name
            LIMIT ?
        ");
        $params[] = $limit;
        $stmt->execute($params);
        $results = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        echo json_encode(['success' => true, 'data' => $results]);
    } catch(Exception $e) {
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
    }
}

function deleteResult($pdo) {
    try {
        $input = json_decode(file_get_contents('php://input'), true);
        $resultId = (int)($input['id'] ?? 0);
        
        if ($resultId <= 0) {
            throw new Exception('Invalid result ID');
        }
        
        $stmt = $pdo->prepare("DELETE FROM results WHERE id = ?");
        $stmt->execute([$resultId]);
        
        if ($stmt->rowCount() === 0) {
            throw new Exception('Result record not found');
        }
        
        echo json_encode(['success' => true, 'message' => 'Result record deleted successfully']);
    } catch(Exception $e) {
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
    }
}

// Fee Management Functions - Admin can only view fees
function getFees($pdo) {
    try {
        $courseId = (int)($_GET['course_id'] ?? 0);
        $status = $_GET['status'] ?? '';
        $limit = (int)($_GET['limit'] ?? 100);
        
        $whereClause = "";
        $params = [];
        
        if ($courseId > 0) {
            $whereClause .= ($whereClause ? " AND " : "") . "f.course_id = ?";
            $params[] = $courseId;
        }
        
        if (!empty($status)) {
            $whereClause .= ($whereClause ? " AND " : "") . "f.status = ?";
            $params[] = $status;
        }
        
        $whereClause = $whereClause ? "WHERE " . $whereClause : "";
        
        $sql = "
            SELECT f.*, 
                   COALESCE(u.name, 'Unknown') as student_name, 
                   COALESCE(s.roll_no, 'N/A') as roll_no, 
                   COALESCE(c.course_name, 'N/A') as course_name
            FROM fees f 
            LEFT JOIN students s ON f.student_id = s.id 
            LEFT JOIN users u ON s.user_id = u.id
            LEFT JOIN courses c ON f.course_id = c.id
            $whereClause
            ORDER BY f.due_date DESC, f.status, s.roll_no
            LIMIT $limit
        ";
        
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $fees = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        echo json_encode(['success' => true, 'data' => $fees]);
    } catch(Exception $e) {
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
    }
}

// Announcement Management Functions
function getAnnouncements($pdo) {
    try {
        $courseId = (int)($_GET['course_id'] ?? 0);
        $limit = (int)($_GET['limit'] ?? 50);
        
        $whereClause = "";
        $params = [];
        
        if ($courseId > 0) {
            $whereClause = "WHERE a.course_id = ?";
            $params[] = $courseId;
        }
        
        $sql = "
            SELECT a.*, 
                   COALESCE(u.name, 'Admin') as teacher_name, 
                   c.course_name
            FROM announcements a 
            LEFT JOIN teachers t ON a.teacher_id = t.id
            LEFT JOIN users u ON t.user_id = u.id
            LEFT JOIN courses c ON a.course_id = c.id
            $whereClause
            ORDER BY a.created_at DESC
            LIMIT $limit
        ";
        
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $announcements = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        echo json_encode(['success' => true, 'data' => $announcements]);
    } catch(Exception $e) {
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
    }
}

function addAnnouncement($pdo) {
    try {
        $input = json_decode(file_get_contents('php://input'), true);
        
        // Admin posts announcements with teacher_id = 1
        $teacherId = 1; // Admin posts with teacher_id = 1
        $courseId = (int)($input['course_id'] ?? 0);
        $title = trim($input['title'] ?? '');
        $content = trim($input['content'] ?? '');
        
        if ($courseId <= 0 || empty($title) || empty($content)) {
            throw new Exception('Course, title, and content are required');
        }
        
        if (strlen($title) > 200) {
            throw new Exception('Title must not exceed 200 characters');
        }
        
        if (strlen($content) > 5000) {
            throw new Exception('Content must not exceed 5000 characters');
        }
        
        // Verify course exists
        $stmt = $pdo->prepare("SELECT id FROM courses WHERE id = ?");
        $stmt->execute([$courseId]);
        if (!$stmt->fetch()) {
            throw new Exception('Selected course does not exist');
        }
        
        $stmt = $pdo->prepare("
            INSERT INTO announcements (teacher_id, course_id, title, content, created_at) 
            VALUES (?, ?, ?, ?, NOW())
        ");
        $stmt->execute([$teacherId, $courseId, $title, $content]);
        
        echo json_encode(['success' => true, 'message' => 'Announcement added successfully', 'id' => $pdo->lastInsertId()]);
    } catch(Exception $e) {
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
    }
}

function deleteAnnouncement($pdo) {
    try {
        $input = json_decode(file_get_contents('php://input'), true);
        $announcementId = (int)($input['id'] ?? 0);
        
        if ($announcementId <= 0) {
            throw new Exception('Invalid announcement ID');
        }
        
        $stmt = $pdo->prepare("DELETE FROM announcements WHERE id = ?");
        $stmt->execute([$announcementId]);
        
        if ($stmt->rowCount() === 0) {
            throw new Exception('Announcement not found');
        }
        
        echo json_encode(['success' => true, 'message' => 'Announcement deleted successfully']);
    } catch(Exception $e) {
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
    }
}

// Error logging function
function logError($message, $context = []) {
    $logEntry = [
        'timestamp' => date('Y-m-d H:i:s'),
        'message' => $message,
        'context' => $context,
        'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown',
        'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? 'unknown'
    ];
    
    error_log(json_encode($logEntry) . "\n", 3, 'admin_errors.log');
}

// Sanitize output helper
function sanitizeOutput($data) {
    if (is_array($data)) {
        return array_map('sanitizeOutput', $data);
    }
    return htmlspecialchars($data ?? '', ENT_QUOTES, 'UTF-8');
}

?>