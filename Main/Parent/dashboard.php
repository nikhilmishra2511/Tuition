<?php
session_start();
header('Content-Type: application/json');
error_reporting(E_ALL);
ini_set('display_errors', 1);

$host = 'localhost';
$dbname = 'student';
$username = 'root';
$password = '';

try {
    $pdo = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8", $username, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch(PDOException $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Database connection failed: ' . $e->getMessage()]);
    exit();
}

function checkAuth() {
    if (!isset($_SESSION['user_id']) || !isset($_SESSION['user_role'])) {
        http_response_code(401);
        echo json_encode(['success' => false, 'message' => 'Unauthorized access. Please login first.', 'redirect' => '../../index.html']);
        exit();
    }
    if ($_SESSION['user_role'] !== 'parent') {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'Access denied. Parent role required.']);
        exit();
    }
}

function getParentId($pdo, $user_id) {
    $query = "SELECT id FROM parents WHERE user_id = ? LIMIT 1";
    $stmt = $pdo->prepare($query);
    $stmt->execute([$user_id]);
    $parent = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$parent) {
        throw new Exception('Parent record not found. Please contact administrator.');
    }
    return $parent['id'];
}

$action = $_GET['action'] ?? 'dashboard';

try {
    switch($action) {
        case 'dashboard':
            checkAuth();
            getDashboardData($pdo, getParentId($pdo, $_SESSION['user_id']), $_SESSION['user_id']);
            break;
        case 'student_details':
            checkAuth();
            if (!isset($_GET['student_id']) || !is_numeric($_GET['student_id'])) {
                throw new Exception('Invalid student ID');
            }
            getStudentDetails($pdo, $_GET['student_id'], $_SESSION['user_id']);
            break;
        case 'payment_details':
            checkAuth();
            if (!isset($_GET['fee_id']) || !is_numeric($_GET['fee_id'])) {
                throw new Exception('Invalid fee ID');
            }
            getPaymentDetails($pdo, $_GET['fee_id'], $_SESSION['user_id']);
            break;
        case 'mark_paid':
            checkAuth();
            markFeePaid($pdo, $_SESSION['user_id']);
            break;
        case 'download_receipt':
            checkAuth();
            if (!isset($_GET['fee_id']) || !is_numeric($_GET['fee_id'])) {
                throw new Exception('Invalid fee ID');
            }
            downloadReceiptPDF($pdo, $_GET['fee_id'], $_SESSION['user_id']);
            break;
        case 'add_child':
            checkAuth();
            addChild($pdo, $_SESSION['user_id']);
            break;
        case 'logout':
            session_destroy();
            echo json_encode(['success' => true, 'message' => 'Logged out successfully']);
            break;
        default:
            throw new Exception('Invalid action');
    }
} catch(Exception $e) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}

function getDashboardData($pdo, $parent_id, $user_id) {
    try {
        $parentQuery = "SELECT u.name, u.email, p.phone, p.address, p.relation FROM parents p JOIN users u ON p.user_id = u.id WHERE p.id = ? LIMIT 1";
        $parentStmt = $pdo->prepare($parentQuery);
        $parentStmt->execute([$parent_id]);
        $parent = $parentStmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$parent) {
            throw new Exception('Parent profile not found');
        }

        // Get ALL unique students linked to this parent's user_id
        $studentsQuery = "SELECT s.id, u.name, s.roll_no, s.year, c.course_name, c.course_code, s.course_id 
                          FROM students s 
                          JOIN users u ON s.user_id = u.id 
                          JOIN courses c ON s.course_id = c.id 
                          WHERE s.id IN (SELECT DISTINCT student_id FROM parents WHERE user_id = ?)
                          GROUP BY s.id
                          ORDER BY u.name";
        $studentsStmt = $pdo->prepare($studentsQuery);
        $studentsStmt->execute([$user_id]);
        $students = $studentsStmt->fetchAll(PDO::FETCH_ASSOC);

        if (empty($students)) {
            echo json_encode(['success' => true, 'parent' => $parent, 'students' => [], 'fees' => [], 'announcements' => [], 'attendance_summary' => [], 'results_summary' => []]);
            return;
        }

        $studentIds = array_column($students, 'id');
        $studentIds = array_unique($studentIds);
        $courseIds = array_unique(array_column($students, 'course_id'));
        $fees = getFeeData($pdo, $studentIds);
        $announcements = getAnnouncementData($pdo, $courseIds);
        $attendance_summary = getAttendanceData($pdo, $studentIds);
        $results_summary = getResultsData($pdo, $studentIds);

        echo json_encode(['success' => true, 'parent' => $parent, 'students' => $students, 'fees' => $fees, 'announcements' => $announcements, 'attendance_summary' => $attendance_summary, 'results_summary' => $results_summary]);
    } catch(Exception $e) {
        throw new Exception('Failed to load dashboard: ' . $e->getMessage());
    }
}

function getFeeData($pdo, $studentIds) {
    if (empty($studentIds)) return [];
    
    // Remove duplicates and re-index
    $studentIds = array_values(array_unique($studentIds));
    
    $placeholders = str_repeat('?,', count($studentIds) - 1) . '?';
    
    // Use GROUP BY f.id to ensure each fee record appears only once
    $feesQuery = "SELECT f.id, f.student_id, f.course_id, f.amount, f.status, 
                  DATE_FORMAT(f.due_date, '%Y-%m-%d') as due_date, 
                  DATE_FORMAT(f.payment_date, '%Y-%m-%d') as payment_date,
                  u.name as student_name, 
                  c.course_name
                  FROM fees f 
                  JOIN students s ON f.student_id = s.id 
                  JOIN users u ON s.user_id = u.id 
                  JOIN courses c ON f.course_id = c.id 
                  WHERE f.student_id IN ($placeholders)
                  GROUP BY f.id
                  ORDER BY f.due_date DESC";
    
    $feesStmt = $pdo->prepare($feesQuery);
    $feesStmt->execute($studentIds);
    $fees = $feesStmt->fetchAll(PDO::FETCH_ASSOC);
    
    return $fees;
}

function getAnnouncementData($pdo, $courseIds) {
    if (empty($courseIds)) return [];
    $coursePlaceholders = str_repeat('?,', count($courseIds) - 1) . '?';
    $announcementsQuery = "SELECT a.*, u.name as teacher_name, DATE_FORMAT(a.created_at, '%d %b %Y %H:%i') as created_at FROM announcements a JOIN teachers t ON a.teacher_id = t.id JOIN users u ON t.user_id = u.id WHERE a.course_id IN ($coursePlaceholders) ORDER BY a.created_at DESC LIMIT 10";
    $announcementsStmt = $pdo->prepare($announcementsQuery);
    $announcementsStmt->execute($courseIds);
    return $announcementsStmt->fetchAll(PDO::FETCH_ASSOC);
}

function getAttendanceData($pdo, $studentIds) {
    if (empty($studentIds)) return [];
    $placeholders = str_repeat('?,', count($studentIds) - 1) . '?';
    $attendanceQuery = "SELECT s.id as student_id, u.name as student_name, subj.subject_name, COUNT(*) as total_days, SUM(CASE WHEN a.status = 'present' THEN 1 ELSE 0 END) as present_days, ROUND((SUM(CASE WHEN a.status = 'present' THEN 1 ELSE 0 END) * 100.0 / COUNT(*)), 2) as percentage FROM attendance a JOIN students s ON a.student_id = s.id JOIN users u ON s.user_id = u.id JOIN subjects subj ON a.subject_id = subj.id WHERE a.student_id IN ($placeholders) GROUP BY s.id, subj.id ORDER BY u.name, subj.subject_name";
    $attendanceStmt = $pdo->prepare($attendanceQuery);
    $attendanceStmt->execute($studentIds);
    return $attendanceStmt->fetchAll(PDO::FETCH_ASSOC);
}

function getResultsData($pdo, $studentIds) {
    if (empty($studentIds)) return [];
    $placeholders = str_repeat('?,', count($studentIds) - 1) . '?';
    $resultsQuery = "SELECT u.name as student_name, subj.subject_name, r.marks, r.grade, r.exam_type FROM results r JOIN students s ON r.student_id = s.id JOIN users u ON s.user_id = u.id JOIN subjects subj ON r.subject_id = subj.id WHERE r.student_id IN ($placeholders) ORDER BY u.name, subj.subject_name, r.exam_type";
    $resultsStmt = $pdo->prepare($resultsQuery);
    $resultsStmt->execute($studentIds);
    return $resultsStmt->fetchAll(PDO::FETCH_ASSOC);
}

function getStudentDetails($pdo, $student_id, $user_id) {
    $validationQuery = "SELECT COUNT(*) as count FROM parents p WHERE p.user_id = ? AND p.student_id = ?";
    $validationStmt = $pdo->prepare($validationQuery);
    $validationStmt->execute([$user_id, $student_id]);
    $validation = $validationStmt->fetch(PDO::FETCH_ASSOC);
    
    if ($validation['count'] == 0) {
        throw new Exception('You do not have permission to view this student\'s details');
    }

    $studentQuery = "SELECT s.*, u.name, c.course_name, c.course_code, c.duration_years FROM students s JOIN users u ON s.user_id = u.id JOIN courses c ON s.course_id = c.id WHERE s.id = ?";
    $studentStmt = $pdo->prepare($studentQuery);
    $studentStmt->execute([$student_id]);
    $student = $studentStmt->fetch(PDO::FETCH_ASSOC);

    if (!$student) {
        throw new Exception('Student not found');
    }

    $attendanceQuery = "SELECT subj.subject_name, COUNT(*) as total_days, SUM(CASE WHEN a.status = 'present' THEN 1 ELSE 0 END) as present_days, ROUND((SUM(CASE WHEN a.status = 'present' THEN 1 ELSE 0 END) * 100.0 / COUNT(*)), 2) as percentage FROM attendance a JOIN subjects subj ON a.subject_id = subj.id WHERE a.student_id = ? GROUP BY subj.id ORDER BY subj.subject_name";
    $attendanceStmt = $pdo->prepare($attendanceQuery);
    $attendanceStmt->execute([$student_id]);
    $attendance = $attendanceStmt->fetchAll(PDO::FETCH_ASSOC);

    $resultsQuery = "SELECT subj.subject_name, r.marks, r.grade, r.exam_type FROM results r JOIN subjects subj ON r.subject_id = subj.id WHERE r.student_id = ? ORDER BY subj.subject_name, r.exam_type";
    $resultsStmt = $pdo->prepare($resultsQuery);
    $resultsStmt->execute([$student_id]);
    $results = $resultsStmt->fetchAll(PDO::FETCH_ASSOC);

    echo json_encode(['success' => true, 'student' => $student, 'attendance' => $attendance, 'results' => $results]);
}

function getPaymentDetails($pdo, $fee_id, $user_id) {
    $feeQuery = "SELECT f.*, u.name as student_name, c.course_name, 
                 DATE_FORMAT(f.due_date, '%d %b %Y') as due_date_formatted, 
                 DATE_FORMAT(f.payment_date, '%d %b %Y') as payment_date_formatted 
                 FROM fees f 
                 JOIN students s ON f.student_id = s.id 
                 JOIN users u ON s.user_id = u.id 
                 JOIN courses c ON f.course_id = c.id 
                 WHERE f.id = ? 
                 AND EXISTS (SELECT 1 FROM parents p WHERE p.student_id = s.id AND p.user_id = ?)
                 LIMIT 1";
    $feeStmt = $pdo->prepare($feeQuery);
    $feeStmt->execute([$fee_id, $user_id]);
    $fee = $feeStmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$fee) {
        throw new Exception('Fee record not found or you do not have permission to view it');
    }

    echo json_encode(['success' => true, 'fee' => $fee]);
}

function markFeePaid($pdo, $user_id) {
    $input = json_decode(file_get_contents('php://input'), true);
    
    if (!isset($input['fee_id']) || !is_numeric($input['fee_id'])) {
        throw new Exception('Invalid fee ID provided');
    }
    
    $fee_id = $input['fee_id'];
    
    $validationQuery = "SELECT f.id, f.status 
                        FROM fees f 
                        JOIN students s ON f.student_id = s.id 
                        WHERE f.id = ? 
                        AND EXISTS (SELECT 1 FROM parents p WHERE p.student_id = s.id AND p.user_id = ?)
                        LIMIT 1";
    $validationStmt = $pdo->prepare($validationQuery);
    $validationStmt->execute([$fee_id, $user_id]);
    $feeData = $validationStmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$feeData) {
        throw new Exception('Fee record not found or you do not have permission to modify it');
    }
    
    if ($feeData['status'] === 'paid') {
        throw new Exception('This fee has already been paid');
    }

    $updateQuery = "UPDATE fees SET status = 'paid', payment_date = CURDATE() WHERE id = ?";
    $updateStmt = $pdo->prepare($updateQuery);
    $updateStmt->execute([$fee_id]);

    if ($updateStmt->rowCount() === 0) {
        throw new Exception('Failed to update payment status');
    }

    echo json_encode(['success' => true, 'message' => 'Payment has been marked as successful']);
}

function addChild($pdo, $user_id) {
    $input = json_decode(file_get_contents('php://input'), true);
    
    if (!isset($input['student_id']) || !is_numeric($input['student_id'])) {
        throw new Exception('Invalid student ID provided');
    }
    
    if (!isset($input['relation']) || !in_array($input['relation'], ['father', 'mother', 'guardian'])) {
        throw new Exception('Invalid relation provided');
    }
    
    $student_id = $input['student_id'];
    $relation = $input['relation'];
    
    $studentQuery = "SELECT id FROM students WHERE id = ?";
    $studentStmt = $pdo->prepare($studentQuery);
    $studentStmt->execute([$student_id]);
    $student = $studentStmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$student) {
        throw new Exception('Student not found with the provided ID');
    }
    
    // Check if this student is already linked to ANY parent
    $existingLinkQuery = "SELECT COUNT(*) as count FROM parents WHERE student_id = ?";
    $existingLinkStmt = $pdo->prepare($existingLinkQuery);
    $existingLinkStmt->execute([$student_id]);
    $existingLink = $existingLinkStmt->fetch(PDO::FETCH_ASSOC);
    
    if ($existingLink['count'] > 0) {
        // Check if it's linked to current user
        $checkCurrentUserQuery = "SELECT COUNT(*) as count FROM parents WHERE user_id = ? AND student_id = ?";
        $checkCurrentUserStmt = $pdo->prepare($checkCurrentUserQuery);
        $checkCurrentUserStmt->execute([$user_id, $student_id]);
        $currentUserLink = $checkCurrentUserStmt->fetch(PDO::FETCH_ASSOC);
        
        if ($currentUserLink['count'] > 0) {
            throw new Exception('This child is already linked to your account');
        } else {
            throw new Exception('This student is already linked to another parent account');
        }
    }
    
    $parentQuery = "SELECT id, phone, address FROM parents WHERE user_id = ? LIMIT 1";
    $parentStmt = $pdo->prepare($parentQuery);
    $parentStmt->execute([$user_id]);
    $parent = $parentStmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$parent) {
        throw new Exception('Parent record not found');
    }
    
    $insertQuery = "INSERT INTO parents (user_id, student_id, relation, phone, address) VALUES (?, ?, ?, ?, ?)";
    $insertStmt = $pdo->prepare($insertQuery);
    $insertStmt->execute([$user_id, $student_id, $relation, $parent['phone'], $parent['address']]);
    
    if ($insertStmt->rowCount() === 0) {
        throw new Exception('Failed to add child');
    }
    
    echo json_encode(['success' => true, 'message' => 'Child added successfully']);
}

function downloadReceiptPDF($pdo, $fee_id, $user_id) {
    $feeQuery = "SELECT f.*, u.name as student_name, c.course_name, 
                 pu.name as parent_name, pu.email as parent_email, 
                 p.phone, p.address, s.roll_no, 
                 DATE_FORMAT(f.due_date, '%d %b %Y') as due_date_formatted, 
                 DATE_FORMAT(f.payment_date, '%d %b %Y') as payment_date_formatted 
                 FROM fees f 
                 JOIN students s ON f.student_id = s.id 
                 JOIN users u ON s.user_id = u.id 
                 JOIN courses c ON f.course_id = c.id 
                 JOIN parents p ON p.student_id = s.id AND p.user_id = ?
                 JOIN users pu ON p.user_id = pu.id 
                 WHERE f.id = ?
                 LIMIT 1";
    $feeStmt = $pdo->prepare($feeQuery);
    $feeStmt->execute([$user_id, $fee_id]);
    $fee = $feeStmt->fetch(PDO::FETCH_ASSOC);

    if (!$fee) {
        http_response_code(404);
        echo json_encode(['success' => false, 'message' => 'Receipt not found or access denied']);
        return;
    }
    
    if ($fee['status'] !== 'paid') {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Cannot generate receipt for unpaid fees']);
        return;
    }

    generatePrintableReceipt($fee);
}

function generatePrintableReceipt($fee) {
    $logoPath = __DIR__ . '/logo.webp';
    $logoHtml = '';
    
    if (file_exists($logoPath)) {
        $logoData = file_get_contents($logoPath);
        if ($logoData !== false) {
            $logoBase64 = 'data:image/webp;base64,' . base64_encode($logoData);
            $logoHtml = '<img src="' . $logoBase64 . '" alt="Logo" style="width:80px;height:80px;margin-bottom:10px">';
        }
    }
    
    header('Content-Type: text/html; charset=utf-8');
    header('Content-Disposition: inline; filename="receipt_' . $fee['id'] . '.html"');
    
    echo '<!DOCTYPE html><html><head><meta charset="UTF-8"><title>Payment Receipt</title><style>@page{size:A4;margin:0.75in}body{font-family:Arial,sans-serif;margin:0;padding:20px;color:#333;line-height:1.4}.receipt-container{max-width:800px;margin:0 auto;border:2px solid #2c5364;border-radius:10px;padding:30px}.header{text-align:center;margin-bottom:30px;padding-bottom:20px;border-bottom:2px solid #2c5364}.company-name{font-size:1.8rem;font-weight:bold;color:#2c5364;margin:10px 0}.receipt-title{font-size:1.5rem;color:#2c5364;margin:20px 0 10px 0}.receipt-number{font-size:1rem;color:#666;margin-bottom:10px}.details-grid{display:grid;grid-template-columns:1fr 1fr;gap:30px;margin:30px 0}.detail-section{background:#f8f9fa;padding:20px;border-radius:8px;border:1px solid #e9ecef}.detail-section h3{color:#2c5364;margin-bottom:15px;font-size:1.1rem;border-bottom:1px solid #2c5364;padding-bottom:5px}.detail-row{display:flex;justify-content:space-between;margin:10px 0;padding:8px 0;border-bottom:1px dotted #ccc}.detail-row:last-child{border-bottom:none}.detail-label{font-weight:600;color:#555}.detail-value{font-weight:bold;color:#333}.amount-section{background:linear-gradient(135deg,#4caf50,#45a049);color:white;padding:25px;border-radius:10px;text-align:center;margin:30px 0}.amount-label{font-size:1.2rem;margin-bottom:10px}.amount{font-size:2.5rem;font-weight:bold}.footer{text-align:center;margin-top:40px;padding-top:20px;border-top:1px solid #ccc;font-size:0.9rem;color:#666}.footer p{margin:5px 0}.status-badge{display:inline-block;padding:5px 15px;background:#4caf50;color:white;border-radius:20px;font-size:0.9rem;font-weight:bold;text-transform:uppercase}.print-instructions{background:#fff3cd;border:1px solid #ffeaa7;border-radius:8px;padding:15px;margin-bottom:20px;text-align:center;color:#856404}@media print{.print-instructions{display:none}body{-webkit-print-color-adjust:exact;color-adjust:exact}}@media screen{.auto-print-btn{background:#007bff;color:white;padding:10px 20px;border:none;border-radius:5px;cursor:pointer;font-size:16px;margin:0 10px}}</style><script>function printReceipt(){window.print()}window.onload=function(){setTimeout(function(){window.print()},1000)}</script></head><body><div class="print-instructions"><h3>Print to PDF Instructions</h3><p>To save this receipt as a PDF:</p><p><strong>1.</strong> Use Ctrl+P (Windows) or Cmd+P (Mac) to open print dialog</p><p><strong>2.</strong> Select "Save as PDF" or "Microsoft Print to PDF" as destination</p><p><strong>3.</strong> Click "Save" and choose your download location</p><button class="auto-print-btn" onclick="printReceipt()">Print / Save as PDF</button></div><div class="receipt-container"><div class="header"><div class="logo">' . $logoHtml . '</div><div class="company-name">Apex Achiever</div><div class="receipt-title">Payment Receipt</div><div class="receipt-number">Receipt No: SMS-' . str_pad($fee['id'], 6, '0', STR_PAD_LEFT) . '</div></div><div class="details-grid"><div class="detail-section"><h3>Student Information</h3><div class="detail-row"><span class="detail-label">Student Name:</span><span class="detail-value">' . htmlspecialchars($fee['student_name']) . '</span></div><div class="detail-row"><span class="detail-label">Roll Number:</span><span class="detail-value">' . htmlspecialchars($fee['roll_no']) . '</span></div><div class="detail-row"><span class="detail-label">Course:</span><span class="detail-value">' . htmlspecialchars($fee['course_name']) . '</span></div></div><div class="detail-section"><h3>Parent Information</h3><div class="detail-row"><span class="detail-label">Parent Name:</span><span class="detail-value">' . htmlspecialchars($fee['parent_name']) . '</span></div><div class="detail-row"><span class="detail-label">Email:</span><span class="detail-value">' . htmlspecialchars($fee['parent_email']) . '</span></div><div class="detail-row"><span class="detail-label">Phone:</span><span class="detail-value">' . htmlspecialchars($fee['phone'] ?: 'N/A') . '</span></div></div></div><div class="detail-section"><h3>Payment Details</h3><div class="detail-row"><span class="detail-label">Due Date:</span><span class="detail-value">' . htmlspecialchars($fee['due_date_formatted']) . '</span></div><div class="detail-row"><span class="detail-label">Payment Date:</span><span class="detail-value">' . htmlspecialchars($fee['payment_date_formatted'] ?: 'N/A') . '</span></div><div class="detail-row"><span class="detail-label">Payment Status:</span><span class="detail-value"><span class="status-badge">' . htmlspecialchars($fee['status']) . '</span></span></div></div><div class="amount-section"><div class="amount-label">Amount Paid</div><div class="amount">₹' . number_format($fee['amount'], 2) . '</div></div><div class="footer"><p><strong>Thank you for your payment!</strong></p><p>Generated on: ' . date('d/m/Y H:i:s') . '</p><p>This is a computer generated receipt and does not require signature.</p><p style="margin-top:20px;font-size:0.8rem">For any queries regarding this receipt, please contact the administration office.</p></div></div></body></html>';
}
?>