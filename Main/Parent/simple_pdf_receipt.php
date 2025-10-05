<?php

// time will be default timezone , which may not be in IST.

session_start();
error_reporting(E_ALL);
ini_set('display_errors', 1);
 

// Database configuration
$host = 'localhost';
$dbname = 'student';
$username = 'root';
$password = '';

// Connect to database
try {
    $pdo = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8", $username, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch(PDOException $e) {
    die('Database connection failed');
}

// Check if fee_id is provided
if (!isset($_GET['fee_id']) || !is_numeric($_GET['fee_id'])) {
    die('Invalid fee ID');
}

$fee_id = $_GET['fee_id'];
$user_id = $_SESSION['user_id'] ?? 0;

// Get fee details
$feeQuery = "
    SELECT f.*, u.name as student_name, c.course_name, 
           pu.name as parent_name, pu.email as parent_email, 
           p.phone, p.address, s.roll_no,
           DATE_FORMAT(f.due_date, '%d %b %Y') as due_date_formatted,
           DATE_FORMAT(f.payment_date, '%d %b %Y') as payment_date_formatted
    FROM fees f
    JOIN students s ON f.student_id = s.id
    JOIN users u ON s.user_id = u.id
    JOIN courses c ON f.course_id = c.id
    JOIN parents p ON p.student_id = s.id
    JOIN users pu ON p.user_id = pu.id
    WHERE f.id = ? AND p.user_id = ?
";
$feeStmt = $pdo->prepare($feeQuery);
$feeStmt->execute([$fee_id, $user_id]);
$fee = $feeStmt->fetch(PDO::FETCH_ASSOC);

if (!$fee || $fee['status'] !== 'paid') {
    die('Receipt not found or fee not paid');
}

// Check if logo exists and convert to base64
$logoPath = __DIR__ . '/logo.webp';
$logoBase64 = '';

if (file_exists($logoPath)) {
    $logoData = file_get_contents($logoPath);
    $logoBase64 = 'data:image/webp;base64,' . base64encode($logoData);
}

?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <title>Payment Receipt - Print to PDF</title>
    <style>
        @page {
            size: A4;
            margin: 0.75in;
        }
        body {
            font-family: Arial, sans-serif;
            margin: 0;
            padding: 20px;
            color: #333;
            line-height: 1.4;
        }
        .receipt-container {
            max-width: 800px;
            margin: 0 auto;
            border: 2px solid #2c5364;
            border-radius: 10px;
            padding: 30px;
        }
        .header {
            text-align: center;
            margin-bottom: 30px;
            padding-bottom: 20px;
            border-bottom: 2px solid #2c5364;
        }
        .logo img {
            width: 80px;
            height: 80px;
            margin-bottom: 10px;
        }
        .company-name {
            font-size: 1.8rem;
            font-weight: bold;
            color: #2c5364;
            margin: 10px 0;
        }
        .receipt-title {
            font-size: 1.5rem;
            color: #2c5364;
            margin: 20px 0 10px 0;
        }
        .receipt-number {
            font-size: 1rem;
            color: #666;
            margin-bottom: 10px;
        }
        .details-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 30px;
            margin: 30px 0;
        }
        .detail-section {
            background: #f8f9fa;
            padding: 20px;
            border-radius: 8px;
            border: 1px solid #e9ecef;
        }
        .detail-section h3 {
            color: #2c5364;
            margin-bottom: 15px;
            font-size: 1.1rem;
            border-bottom: 1px solid #2c5364;
            padding-bottom: 5px;
        }
        .detail-row {
            display: flex;
            justify-content: space-between;
            margin: 10px 0;
            padding: 8px 0;
            border-bottom: 1px dotted #ccc;
        }
        .detail-row:last-child {
            border-bottom: none;
        }
        .detail-label {
            font-weight: 600;
            color: #555;
        }
        .detail-value {
            font-weight: bold;
            color: #333;
        }
        .amount-section {
            background: linear-gradient(135deg, #4caf50, #45a049);
            color: white;
            padding: 25px;
            border-radius: 10px;
            text-align: center;
            margin: 30px 0;
        }
        .amount-label {
            font-size: 1.2rem;
            margin-bottom: 10px;
        }
        .amount {
            font-size: 2.5rem;
            font-weight: bold;
        }
        .footer {
            text-align: center;
            margin-top: 40px;
            padding-top: 20px;
            border-top: 1px solid #ccc;
            font-size: 0.9rem;
            color: #666;
        }
        .footer p {
            margin: 5px 0;
        }
        .status-badge {
            display: inline-block;
            padding: 5px 15px;
            background: #4caf50;
            color: white;
            border-radius: 20px;
            font-size: 0.9rem;
            font-weight: bold;
            text-transform: uppercase;
        }
        .print-instructions {
            background: #fff3cd;
            border: 1px solid #ffeaa7;
            border-radius: 8px;
            padding: 15px;
            margin-bottom: 20px;
            text-align: center;
            color: #856404;
        }
        @media print {
            .print-instructions {
                display: none;
            }
            body { 
                -webkit-print-color-adjust: exact;
                color-adjust: exact;
            }
            .receipt-container {
                border: 2px solid #2c5364;
            }
        }
        @media screen {
            .auto-print-btn {
                background: #007bff;
                color: white;
                padding: 10px 20px;
                border: none;
                border-radius: 5px;
                cursor: pointer;
                font-size: 16px;
                margin: 0 10px;
            }
        }
    </style>
    <script>
        function printReceipt() {
            window.print();
        }
        
        // Auto print dialog after page loads
        window.onload = function() {
            setTimeout(function() {
                window.print();
            }, 1000);
        };
    </script>
</head>
<body>
    <div class="print-instructions">
        <h3>📄 Print to PDF Instructions</h3>
        <p>To save this receipt as a PDF:</p>
        <p><strong>1.</strong> Use Ctrl+P (Windows) or Cmd+P (Mac) to open print dialog</p>
        <p><strong>2.</strong> Select "Save as PDF" or "Microsoft Print to PDF" as destination</p>
        <p><strong>3.</strong> Click "Save" and choose your download location</p>
        <button class="auto-print-btn" onclick="printReceipt()">🖨️ Print / Save as PDF</button>
    </div>

    <div class="receipt-container">
        <div class="header">
            <div class="logo">
                <?php if ($logoBase64): ?>
                    <img src="<?= $logoBase64 ?>" alt="Logo">
                <?php endif; ?>
            </div>
            <div class="company-name">Student Management System</div>
            <div class="receipt-title">Payment Receipt</div>
            <div class="receipt-number">Receipt No: SMS-<?= str_pad($fee['id'], 6, '0', STR_PAD_LEFT) ?></div>
        </div>
        
        <div class="details-grid">
            <div class="detail-section">
                <h3>Student Information</h3>
                <div class="detail-row">
                    <span class="detail-label">Student Name:</span>
                    <span class="detail-value"><?= htmlspecialchars($fee['student_name']) ?></span>
                </div>
                <div class="detail-row">
                    <span class="detail-label">Roll Number:</span>
                    <span class="detail-value"><?= htmlspecialchars($fee['roll_no']) ?></span>
                </div>
                <div class="detail-row">
                    <span class="detail-label">Course:</span>
                    <span class="detail-value"><?= htmlspecialchars($fee['course_name']) ?></span>
                </div>
            </div>
            
            <div class="detail-section">
                <h3>Parent Information</h3>
                <div class="detail-row">
                    <span class="detail-label">Parent Name:</span>
                    <span class="detail-value"><?= htmlspecialchars($fee['parent_name']) ?></span>
                </div>
                <div class="detail-row">
                    <span class="detail-label">Email:</span>
                    <span class="detail-value"><?= htmlspecialchars($fee['parent_email']) ?></span>
                </div>
                <div class="detail-row">
                    <span class="detail-label">Phone:</span>
                    <span class="detail-value"><?= htmlspecialchars($fee['phone'] ?: 'N/A') ?></span>
                </div>
            </div>
        </div>
        
        <div class="detail-section">
            <h3>Payment Details</h3>
            <div class="detail-row">
                <span class="detail-label">Due Date:</span>
                <span class="detail-value"><?= htmlspecialchars($fee['due_date_formatted']) ?></span>
            </div>
            <div class="detail-row">
                <span class="detail-label">Payment Date:</span>
                <span class="detail-value"><?= htmlspecialchars($fee['payment_date_formatted'] ?: 'N/A') ?></span>
            </div>
            <div class="detail-row">
                <span class="detail-label">Payment Status:</span>
                <span class="detail-value"><span class="status-badge"><?= htmlspecialchars($fee['status']) ?></span></span>
            </div>
        </div>
        
        <div class="amount-section">
            <div class="amount-label">Amount Paid</div>
            <div class="amount">₹<?= number_format($fee['amount'], 2) ?></div>
        </div>
        
        <div class="footer">
            <p><strong>Thank you for your payment!</strong></p>
            <p>Generated on: <?= date('d/m/Y H:i:s') ?></p>
            <p>This is a computer generated receipt and does not require signature.</p>
            <p style="margin-top: 20px; font-size: 0.8rem;">For any queries regarding this receipt, please contact the administration office.</p>
        </div>
    </div>
</body>
</html>