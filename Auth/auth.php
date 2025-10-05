<?php
session_start();
header('Content-Type: application/json');
error_reporting(E_ALL);
ini_set('display_errors', 0);
ini_set('log_errors', 1);

// Database connection
$conn = mysqli_connect("localhost", "root", "", "student");
if (!$conn) {
    echo json_encode([
        'status' => 'error', 
        'message' => 'Database connection failed: ' . mysqli_connect_error()
    ]);
    exit;
}

mysqli_set_charset($conn, 'utf8');
mysqli_autocommit($conn, FALSE);

$action = $_POST['action'] ?? '';

// HARDCODED ADMIN CREDENTIALS
define('ADMIN_EMAIL', 'nikhilmishra2511@gmail.com');
define('ADMIN_PASSWORD', 'Zxcv@#12');

/**
 * Sanitize input
 */
function sanitizeInput($data) {
    return htmlspecialchars(trim($data), ENT_QUOTES, 'UTF-8');
}

/**
 * Log security events
 */
function logSecurityEvent($event, $details = '') {
    $logFile = 'security_logs.txt';
    $timestamp = date('Y-m-d H:i:s');
    $ip = $_SERVER['REMOTE_ADDR'] ?? 'Unknown';
    
    $logEntry = "[$timestamp] $event | IP: $ip | Details: $details\n";
    error_log($logEntry, 3, $logFile);
}

// ===============================================
// ADMIN VERIFICATION HANDLER (HARDCODED)
// ===============================================

if ($action === 'verify_admin_credentials') {
    $email = sanitizeInput($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        echo json_encode([
            'status' => 'error',
            'message' => 'Invalid email format.'
        ]);
        exit;
    }
    
    // Rate limiting
    $rateLimitKey = 'admin_verify_' . $_SERVER['REMOTE_ADDR'];
    if (isset($_SESSION[$rateLimitKey]) && $_SESSION[$rateLimitKey] >= 5) {
        logSecurityEvent('Admin verification blocked - too many attempts', "Email: $email");
        echo json_encode([
            'status' => 'error',
            'message' => 'Too many failed attempts. Please try again later.'
        ]);
        exit;
    }
    
    // Check hardcoded credentials
    if ($email === ADMIN_EMAIL && $password === ADMIN_PASSWORD) {
        // Clear rate limiting on success
        unset($_SESSION[$rateLimitKey]);
        
        // Set admin verification in session
        $_SESSION['admin_verified'] = true;
        $_SESSION['admin_email'] = $email;
        $_SESSION['admin_verification_time'] = time();
        
        logSecurityEvent('Admin credentials verified successfully', "Email: $email");
        
        echo json_encode([
            'status' => 'success',
            'message' => 'Admin credentials verified! You can now create your admin account.'
        ]);
    } else {
        // Increment failed attempts
        $_SESSION[$rateLimitKey] = ($_SESSION[$rateLimitKey] ?? 0) + 1;
        
        logSecurityEvent('Admin verification failed - wrong credentials', "Email: $email");
        
        echo json_encode([
            'status' => 'error',
            'message' => 'Invalid admin credentials. Access denied.'
        ]);
    }
    exit;
}

// ===============================================
// USER REGISTRATION HANDLER
// ===============================================

if ($action === 'signup') {
    $name = sanitizeInput($_POST['name'] ?? '');
    $email = sanitizeInput($_POST['email'] ?? '');
    $password_raw = $_POST['password'] ?? '';
    $role = sanitizeInput($_POST['role'] ?? '');

    // Basic validation
    if (!$name || !$email || !$password_raw || !$role) {
        echo json_encode([
            'status' => 'error',
            'message' => 'All required fields must be filled.'
        ]);
        exit;
    }

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        echo json_encode([
            'status' => 'error',
            'message' => 'Please enter a valid email address.'
        ]);
        exit;
    }

    if (strlen($password_raw) < 8) {
        echo json_encode([
            'status' => 'error',
            'message' => 'Password must be at least 8 characters long.'
        ]);
        exit;
    }

    if (!in_array($role, ['student', 'teacher', 'admin', 'parent'])) {
        echo json_encode([
            'status' => 'error',
            'message' => 'Invalid role selected.'
        ]);
        exit;
    }

    // Admin role verification
    if ($role === 'admin') {
        // Check if admin credentials were verified
        if (!isset($_SESSION['admin_verified']) || $_SESSION['admin_verified'] !== true) {
            logSecurityEvent('Unauthorized admin registration attempt', "Email: $email");
            echo json_encode([
                'status' => 'error',
                'message' => 'Admin credentials verification required first.'
            ]);
            exit;
        }
        
        // Check if the email matches the verified admin email
        if (!isset($_SESSION['admin_email']) || $_SESSION['admin_email'] !== ADMIN_EMAIL) {
            logSecurityEvent('Admin registration with wrong email', "Attempted: $email, Required: " . ADMIN_EMAIL);
            echo json_encode([
                'status' => 'error',
                'message' => 'Only the verified admin email can create admin accounts.'
            ]);
            exit;
        }
        
        // Check if verification is still valid (30 minutes)
        if (!isset($_SESSION['admin_verification_time']) || 
            time() - $_SESSION['admin_verification_time'] > 1800) {
            
            unset($_SESSION['admin_verified']);
            unset($_SESSION['admin_email']);
            unset($_SESSION['admin_verification_time']);
            
            echo json_encode([
                'status' => 'error',
                'message' => 'Admin verification has expired. Please verify again.'
            ]);
            exit;
        }
        
        // Ensure only the specific admin email can be used
        if ($email !== ADMIN_EMAIL) {
            logSecurityEvent('Admin registration attempt with different email', "Attempted: $email");
            echo json_encode([
                'status' => 'error',
                'message' => 'Admin account can only be created with the authorized email address.'
            ]);
            exit;
        }
    }

    try {
        mysqli_begin_transaction($conn);

        // Check existing email
        $stmt = mysqli_prepare($conn, "SELECT id FROM users WHERE email = ? LIMIT 1");
        mysqli_stmt_bind_param($stmt, "s", $email);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_store_result($stmt);
        
        if (mysqli_stmt_num_rows($stmt) > 0) {
            mysqli_stmt_close($stmt);
            throw new Exception('An account with this email already exists.');
        }
        mysqli_stmt_close($stmt);

       // Insert user with plain text password
$stmt = mysqli_prepare($conn, "INSERT INTO users (name, email, password, role) VALUES (?, ?, ?, ?)");
mysqli_stmt_bind_param($stmt, "ssss", $name, $email, $password_raw, $role);

        
        if (!mysqli_stmt_execute($stmt)) {
            throw new Exception('Failed to create user account: ' . mysqli_stmt_error($stmt));
        }
        
        $userId = mysqli_stmt_insert_id($stmt);
        mysqli_stmt_close($stmt);

        $roleMessage = '';

        // Role-specific handling
        if ($role === 'teacher') {
            $courseId = intval($_POST['course_id'] ?? 0);
            $subjectId = intval($_POST['subject_id'] ?? 0);

            if ($courseId <= 0 || $subjectId <= 0) {
                throw new Exception('Course and subject are required for teacher registration.');
            }

            // Verify course exists
            $stmt = mysqli_prepare($conn, "SELECT id FROM courses WHERE id = ?");
            mysqli_stmt_bind_param($stmt, "i", $courseId);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_store_result($stmt);
            if (mysqli_stmt_num_rows($stmt) === 0) {
                mysqli_stmt_close($stmt);
                throw new Exception('Selected course does not exist.');
            }
            mysqli_stmt_close($stmt);

            // Verify subject
            $stmt = mysqli_prepare($conn, "SELECT id FROM subjects WHERE id = ? AND course_id = ?");
            mysqli_stmt_bind_param($stmt, "ii", $subjectId, $courseId);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_store_result($stmt);
            if (mysqli_stmt_num_rows($stmt) === 0) {
                mysqli_stmt_close($stmt);
                throw new Exception('Selected subject does not belong to the course.');
            }
            mysqli_stmt_close($stmt);

            // Insert teacher
            $stmt = mysqli_prepare($conn, "INSERT INTO teachers (user_id, course_id) VALUES (?, ?)");
            mysqli_stmt_bind_param($stmt, "ii", $userId, $courseId);
            if (!mysqli_stmt_execute($stmt)) {
                throw new Exception('Failed to create teacher record.');
            }
            $teacherId = mysqli_stmt_insert_id($stmt);
            mysqli_stmt_close($stmt);

            // Insert teacher-subject mapping
            $stmt = mysqli_prepare($conn, "INSERT INTO teacher_subjects (teacher_id, subject_id) VALUES (?, ?)");
            mysqli_stmt_bind_param($stmt, "ii", $teacherId, $subjectId);
            if (!mysqli_stmt_execute($stmt)) {
                throw new Exception('Failed to assign subject to teacher.');
            }
            mysqli_stmt_close($stmt);

            $roleMessage = ' Teaching assignment configured successfully.';
        }
        elseif ($role === 'student') {
            $courseId = intval($_POST['course_id'] ?? 0);
            $year = intval($_POST['year'] ?? 1);

            if ($courseId <= 0 || $year <= 0) {
                throw new Exception('Course and year are required for student registration.');
            }

            // Get course details
            $stmt = mysqli_prepare($conn, "SELECT course_code, course_name, duration_years FROM courses WHERE id = ?");
            mysqli_stmt_bind_param($stmt, "i", $courseId);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_store_result($stmt);
            if (mysqli_stmt_num_rows($stmt) === 0) {
                mysqli_stmt_close($stmt);
                throw new Exception('Selected course does not exist.');
            }
            mysqli_stmt_bind_result($stmt, $courseCode, $courseName, $maxYears);
            mysqli_stmt_fetch($stmt);
            mysqli_stmt_close($stmt);

            if ($year > $maxYears) {
                throw new Exception("Year $year exceeds course duration of $maxYears years.");
            }

            // Generate roll number
            $currentYear = date('Y');
            $rollPrefix = strtoupper($courseCode) . $currentYear . '-';
            
            $stmt = mysqli_prepare($conn, "SELECT roll_no FROM students WHERE course_id = ? AND roll_no LIKE ? ORDER BY roll_no DESC LIMIT 1");
            $likePattern = $rollPrefix . '%';
            mysqli_stmt_bind_param($stmt, "is", $courseId, $likePattern);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_store_result($stmt);
            
            $nextNumber = 1;
            if (mysqli_stmt_num_rows($stmt) > 0) {
                mysqli_stmt_bind_result($stmt, $lastRollNo);
                mysqli_stmt_fetch($stmt);
                $lastNumber = str_replace($rollPrefix, '', $lastRollNo);
                if (is_numeric($lastNumber)) {
                    $nextNumber = intval($lastNumber) + 1;
                }
            }
            mysqli_stmt_close($stmt);
            
            $rollNo = $rollPrefix . str_pad($nextNumber, 3, '0', STR_PAD_LEFT);

            // Insert student
            $stmt = mysqli_prepare($conn, "INSERT INTO students (user_id, roll_no, course_id, year) VALUES (?, ?, ?, ?)");
            mysqli_stmt_bind_param($stmt, "isii", $userId, $rollNo, $courseId, $year);
            if (!mysqli_stmt_execute($stmt)) {
                throw new Exception('Failed to create student record.');
            }
            mysqli_stmt_close($stmt);

            $roleMessage = " Roll number assigned: $rollNo";
        }
        elseif ($role === 'parent') {
            $studentId = intval($_POST['student_id'] ?? 0);
            $relation = sanitizeInput($_POST['relation'] ?? 'guardian');
            $phone = sanitizeInput($_POST['phone'] ?? '');
            $address = sanitizeInput($_POST['address'] ?? '');

            if ($studentId <= 0) {
                throw new Exception('Valid student ID is required.');
            }

            if (!in_array($relation, ['father', 'mother', 'guardian'])) {
                $relation = 'guardian';
            }

            // Verify student exists
            $stmt = mysqli_prepare($conn, "SELECT id FROM students WHERE id = ?");
            mysqli_stmt_bind_param($stmt, "i", $studentId);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_store_result($stmt);
            if (mysqli_stmt_num_rows($stmt) === 0) {
                mysqli_stmt_close($stmt);
                throw new Exception('Student ID does not exist.');
            }
            mysqli_stmt_close($stmt);

            // Insert parent
            $stmt = mysqli_prepare($conn, "INSERT INTO parents (user_id, student_id, relation, phone, address) VALUES (?, ?, ?, ?, ?)");
            mysqli_stmt_bind_param($stmt, "iisss", $userId, $studentId, $relation, $phone, $address);
            if (!mysqli_stmt_execute($stmt)) {
                throw new Exception('Failed to create parent record.');
            }
            mysqli_stmt_close($stmt);

            $roleMessage = " Linked to student ID: $studentId";
        }
        elseif ($role === 'admin') {
            logSecurityEvent('Admin account created successfully', "Email: $email, Name: $name");
            $roleMessage = ' Admin privileges granted.';
        }

        mysqli_commit($conn);

        // Clear admin verification session
        if ($role === 'admin') {
            unset($_SESSION['admin_verified']);
            unset($_SESSION['admin_email']);
            unset($_SESSION['admin_verification_time']);
        }

        // Set session
        $_SESSION['user_id'] = $userId;
        $_SESSION['user_name'] = $name;
        $_SESSION['user_role'] = $role;
        $_SESSION['login_time'] = time();

        $redirectUrls = [
            'admin' => '../main/admin/index.html',
            'teacher' => '../main/teacher/index.html',
            'parent' => '../main/parent/index.html',
            'student' => '../main/student/index.html'
        ];

        echo json_encode([
            'status' => 'success',
            'message' => "Account created successfully!$roleMessage Redirecting...",
            'redirect' => $redirectUrls[$role] ?? '../main/student/index.html',
            'role' => $role
        ]);

    } catch (Exception $e) {
        mysqli_rollback($conn);
        echo json_encode([
            'status' => 'error',
            'message' => $e->getMessage()
        ]);
    }
    exit;
}

// ===============================================
// LOGIN HANDLER
// ===============================================

if ($action === 'login') {
    $email = sanitizeInput($_POST['email'] ?? '');
    $password_raw = $_POST['password'] ?? '';

    if (!$email || !$password_raw) {
        echo json_encode([
            'status' => 'error',
            'message' => 'Email and password are required.'
        ]);
        exit;
    }

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        echo json_encode([
            'status' => 'error',
            'message' => 'Please enter a valid email address.'
        ]);
        exit;
    }

    try {
        // Rate limiting
        $rateLimitKey = 'login_attempts_' . $_SERVER['REMOTE_ADDR'];
        if (isset($_SESSION[$rateLimitKey]) && $_SESSION[$rateLimitKey] >= 5) {
            echo json_encode([
                'status' => 'error',
                'message' => 'Too many login attempts. Please try again later.'
            ]);
            exit;
        }

        $stmt = mysqli_prepare($conn, "SELECT id, name, password, role FROM users WHERE email = ? LIMIT 1");
        mysqli_stmt_bind_param($stmt, "s", $email);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_store_result($stmt);
        
        if (mysqli_stmt_num_rows($stmt) === 0) {
            mysqli_stmt_close($stmt);
            $_SESSION[$rateLimitKey] = ($_SESSION[$rateLimitKey] ?? 0) + 1;
            echo json_encode([
                'status' => 'error',
                'message' => 'Invalid email or password.'
            ]);
            exit;
        }

        mysqli_stmt_bind_result($stmt, $id, $name, $hashedPassword, $role);
        mysqli_stmt_fetch($stmt);
        mysqli_stmt_close($stmt);

        if ($password_raw === $hashedPassword) {
            unset($_SESSION[$rateLimitKey]);
            
            $_SESSION['user_id'] = $id;
            $_SESSION['user_name'] = $name;
            $_SESSION['user_role'] = $role;
            $_SESSION['login_time'] = time();

            if ($role === 'admin') {
                logSecurityEvent('Admin login successful', "Email: $email");
            }

            $redirectUrls = [
                'admin' => '../main/admin/index.html',
                'teacher' => '../main/teacher/index.html',
                'parent' => '../main/parent/index.html',
                'student' => '../main/student/index.html'
            ];

            echo json_encode([
                'status' => 'success',
                'message' => 'Login successful! Redirecting...',
                'redirect' => $redirectUrls[$role] ?? '../main/student/index.html',
                'role' => $role
            ]);
        } else {
            $_SESSION[$rateLimitKey] = ($_SESSION[$rateLimitKey] ?? 0) + 1;
            echo json_encode([
                'status' => 'error',
                'message' => 'Invalid email or password.'
            ]);
        }
    } catch (Exception $e) {
        echo json_encode([
            'status' => 'error',
            'message' => 'Login failed: ' . $e->getMessage()
        ]);
    }
    exit;
}

// ===============================================
// DATA RETRIEVAL HANDLERS
// ===============================================

if ($action === 'get_courses_subjects') {
    try {
        $courses = [];
        $subjects = [];

        $result = mysqli_query($conn, "SELECT id, course_name, course_code, duration_years FROM courses ORDER BY course_name");
        if ($result) {
            while ($row = mysqli_fetch_assoc($result)) {
                $courses[] = [
                    'id' => $row['id'],
                    'name' => $row['course_name'],
                    'code' => $row['course_code'],
                    'duration_years' => $row['duration_years']
                ];
            }
        }

        $result = mysqli_query($conn, "SELECT id, subject_name FROM subjects ORDER BY subject_name");
        if ($result) {
            while ($row = mysqli_fetch_assoc($result)) {
                $subjects[] = [
                    'id' => $row['id'],
                    'name' => $row['subject_name']
                ];
            }
        }

        echo json_encode([
            'status' => 'success',
            'courses' => $courses,
            'subjects' => $subjects
        ]);
    } catch (Exception $e) {
        echo json_encode([
            'status' => 'error',
            'message' => 'Failed to fetch data: ' . $e->getMessage()
        ]);
    }
    exit;
}

if ($action === 'get_subjects_by_course') {
    $courseId = intval($_POST['course_id'] ?? 0);
    
    if ($courseId <= 0) {
        echo json_encode([
            'status' => 'error',
            'message' => 'Invalid course ID.'
        ]);
        exit;
    }

    try {
        $subjects = [];
        $stmt = mysqli_prepare($conn, "SELECT id, subject_name FROM subjects WHERE course_id = ? ORDER BY subject_name");
        mysqli_stmt_bind_param($stmt, "i", $courseId);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        
        while ($row = mysqli_fetch_assoc($result)) {
            $subjects[] = [
                'id' => $row['id'],
                'name' => $row['subject_name']
            ];
        }
        mysqli_stmt_close($stmt);

        echo json_encode([
            'status' => 'success',
            'subjects' => $subjects
        ]);
    } catch (Exception $e) {
        echo json_encode([
            'status' => 'error',
            'message' => 'Failed to fetch subjects: ' . $e->getMessage()
        ]);
    }
    exit;
}

// ===============================================
// INVALID ACTION
// ===============================================

echo json_encode([
    'status' => 'error',
    'message' => 'Invalid action specified.'
]);

mysqli_close($conn);
?>