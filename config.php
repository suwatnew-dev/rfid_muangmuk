<?php
// config.php - การตั้งค่าระบบ
session_start();

// ตั้งค่าฐานข้อมูล
define('DB_HOST', 'localhost');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_NAME', 'rfid_school_system');

// ตั้งค่าเขตเวลาไทย
date_default_timezone_set('Asia/Bangkok');

// ตั้งค่าภาษาไทย
setlocale(LC_TIME, 'th_TH.utf8');

// การเชื่อมต่อฐานข้อมูล
$connection = mysqli_connect(DB_HOST, DB_USER, DB_PASS, DB_NAME);

// ตรวจสอบการเชื่อมต่อ
if (!$connection) {
    die("การเชื่อมต่อฐานข้อมูลล้มเหลว: " . mysqli_connect_error());
}

// ตั้งค่า charset เป็น utf8mb4
mysqli_set_charset($connection, "utf8mb4");

// ฟังก์ชันแปลงวันที่เป็นภาษาไทย
function thai_date($timestamp = null) {
    if ($timestamp === null) {
        $timestamp = time();
    }
    
    $thai_months = array(
        1 => 'มกราคม', 2 => 'กุมภาพันธ์', 3 => 'มีนาคม', 
        4 => 'เมษายน', 5 => 'พฤษภาคม', 6 => 'มิถุนายน',
        7 => 'กรกฎาคม', 8 => 'สิงหาคม', 9 => 'กันยายน', 
        10 => 'ตุลาคม', 11 => 'พฤศจิกายน', 12 => 'ธันวาคม'
    );
    
    $day = date('d', $timestamp);
    $month = $thai_months[date('n', $timestamp)];
    $year = date('Y', $timestamp) + 543;
    
    return $day . ' ' . $month . ' พ.ศ. ' . $year;
}

// ฟังก์ชันแปลงวันที่และเวลาเป็นภาษาไทย
function thai_datetime($timestamp = null) {
    if ($timestamp === null) {
        $timestamp = time();
    }
    
    $time = date('H:i น.', $timestamp);
    return thai_date($timestamp) . ' เวลา ' . $time;
}

// ฟังก์ชันแปลงเวลา
function thai_time($timestamp = null) {
    if ($timestamp === null) {
        $timestamp = time();
    }
    return date('H:i น.', $timestamp);
}

// ฟังก์ชันตรวจสอบการล็อกอิน
function check_login($role = null) {
    if (!isset($_SESSION['user_id'])) {
        header('Location: login.php');
        exit();
    }
    
    if ($role && $_SESSION['user_role'] !== $role) {
        header('Location: index.php');
        exit();
    }
}

// ฟังก์ชันป้องกัน XSS
function clean_input($data) {
    return htmlspecialchars(trim($data), ENT_QUOTES, 'UTF-8');
}

// ฟังก์ชันสร้าง token CSRF
function generate_csrf_token() {
    if (!isset($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

// ฟังก์ชันตรวจสอบ token CSRF
function verify_csrf_token($token) {
    return isset($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
}

// ฟังก์ชันแสดงข้อความแจ้งเตือน
function set_message($message, $type = 'success') {
    $_SESSION['message'] = $message;
    $_SESSION['message_type'] = $type;
}

function get_message() {
    if (isset($_SESSION['message'])) {
        $message = $_SESSION['message'];
        $type = $_SESSION['message_type'] ?? 'success';
        unset($_SESSION['message']);
        unset($_SESSION['message_type']);
        return ['message' => $message, 'type' => $type];
    }
    return null;
}

// การตั้งค่าเพิ่มเติม
define('UPLOAD_PATH', 'uploads/');
define('MAX_FILE_SIZE', 5 * 1024 * 1024); // 5MB

// สร้างโฟลเดอร์ upload หากไม่มี
if (!file_exists(UPLOAD_PATH)) {
    mkdir(UPLOAD_PATH, 0755, true);
}
if (!file_exists(UPLOAD_PATH . 'students/')) {
    mkdir(UPLOAD_PATH . 'students/', 0755, true);
}

// การตั้งค่า Telegram Bot
$telegram_bot_token = '8335901560:AAHuXLuFht1Yz20VRVb-TQH4Ij14uc8Q_xQ';

// สำหรับ attendance_notifications.php (backward compatibility)
$db_host = DB_HOST;
$db_user = DB_USER;
$db_pass = DB_PASS;
$db_name = DB_NAME;

// ฟังก์ชันส่งข้อความไป Telegram (Global Function)
function sendTelegramToTeacher($teacher_chat_id, $message, $teacher_bot_token = null) {
    global $telegram_bot_token;
    
    // ใช้ bot token ของครู หากมี ถ้าไม่มีใช้ bot token หลัก
    $token = !empty($teacher_bot_token) ? $teacher_bot_token : $telegram_bot_token;
    
    if (empty($teacher_chat_id) || empty($token)) {
        return false;
    }
    
    $url = "https://api.telegram.org/bot{$token}/sendMessage";
    $data = [
        'chat_id' => $teacher_chat_id,
        'text' => $message,
        'parse_mode' => 'HTML'
    ];
    
    $options = [
        'http' => [
            'header' => "Content-type: application/x-www-form-urlencoded\r\n",
            'method' => 'POST',
            'content' => http_build_query($data),
            'timeout' => 10
        ]
    ];
    
    $context = stream_context_create($options);
    $result = @file_get_contents($url, false, $context);
    
    return $result !== false;
}

// ฟังก์ชันบันทึก Log การแจ้งเตือน
function logTelegramNotification($student_id, $scan_type, $teacher_chat_id, $success) {
    global $connection;
    
    $status = $success ? 'sent' : 'failed';
    $query = "INSERT INTO telegram_logs (student_id, scan_type, teacher_chat_id, status, sent_at) VALUES (?, ?, ?, ?, NOW())";
    $stmt = mysqli_prepare($connection, $query);
    
    if ($stmt) {
        mysqli_stmt_bind_param($stmt, "isss", $student_id, $scan_type, $teacher_chat_id, $status);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
    }
}

// ฟังก์ชันตรวจสอบและสร้างตาราง telegram_logs หากไม่มี
function ensureTelegramLogsTable() {
    global $connection;
    
    $query = "CREATE TABLE IF NOT EXISTS telegram_logs (
        id INT AUTO_INCREMENT PRIMARY KEY,
        student_id INT NOT NULL,
        scan_type ENUM('IN', 'OUT') NOT NULL,
        teacher_chat_id VARCHAR(255) NOT NULL,
        status ENUM('sent', 'failed') NOT NULL,
        sent_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_student_id (student_id),
        INDEX idx_sent_at (sent_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
    
    mysqli_query($connection, $query);
}

// เรียกใช้ฟังก์ชันเพื่อสร้างตาราง telegram_logs
ensureTelegramLogsTable();

// ฟังก์ชันสำหรับรับและประมวลผล Webhook จาก Telegram
function processTelegramWebhook($webhook_data) {
    global $connection;
    
    if (!isset($webhook_data['message'])) {
        return false;
    }
    
    $message = $webhook_data['message'];
    $chat_id = $message['chat']['id'];
    $text = $message['text'] ?? '';
    
    // ตรวจสอบว่าเป็นการขอข้อมูลสถิติหรือไม่
    if (strtolower(trim($text)) === '/status' || strtolower(trim($text)) === 'สถิติ') {
        // หาครูจาก chat_id
        $query = "SELECT id, name FROM teachers WHERE telegram_chat_id = ? AND is_active = 1";
        $stmt = mysqli_prepare($connection, $query);
        mysqli_stmt_bind_param($stmt, "s", $chat_id);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        $teacher = mysqli_fetch_assoc($result);
        
        if ($teacher) {
            // ดึงสถิติการเข้าออกของนักเรียนในห้องของครู
            $today = date('Y-m-d');
            $query = "SELECT 
                        COUNT(DISTINCT s.id) as total_students,
                        COUNT(DISTINCT CASE WHEN al.scan_type = 'IN' AND al.scan_date = ? THEN s.id END) as students_in_today,
                        COUNT(DISTINCT CASE WHEN al.scan_type = 'OUT' AND al.scan_date = ? THEN s.id END) as students_out_today
                      FROM students s 
                      LEFT JOIN attendance_logs al ON s.id = al.student_id 
                      WHERE s.teacher_id = ? AND s.is_active = 1";
            $stmt = mysqli_prepare($connection, $query);
            mysqli_stmt_bind_param($stmt, "ssi", $today, $today, $teacher['id']);
            mysqli_stmt_execute($stmt);
            $result = mysqli_stmt_get_result($stmt);
            $stats = mysqli_fetch_assoc($result);
            
            $response = "📊 <b>สถิติการเข้าออกวันนี้</b>\n\n";
            $response .= "👥 <b>จำนวนนักเรียนทั้งหมด:</b> {$stats['total_students']} คน\n";
            $response .= "🟢 <b>เข้าโรงเรียนแล้ว:</b> {$stats['students_in_today']} คน\n";
            $response .= "🔴 <b>ออกจากโรงเรียนแล้ว:</b> {$stats['students_out_today']} คน\n";
            $response .= "📅 <b>วันที่:</b> " . thai_date() . "\n";
            $response .= "⏰ <b>เวลาปัจจุบัน:</b> " . date('H:i') . " น.";
            
            // ดึง bot token ของครู
            $teacher_query = "SELECT telegram_bot_token FROM teachers WHERE id = ?";
            $teacher_stmt = mysqli_prepare($connection, $teacher_query);
            mysqli_stmt_bind_param($teacher_stmt, "i", $teacher['id']);
            mysqli_stmt_execute($teacher_stmt);
            $teacher_result = mysqli_stmt_get_result($teacher_stmt);
            $teacher_data = mysqli_fetch_assoc($teacher_result);
            
            sendTelegramToTeacher($chat_id, $response, $teacher_data['telegram_bot_token']);
            return true;
        }
    }
    
    return false;
}
?>