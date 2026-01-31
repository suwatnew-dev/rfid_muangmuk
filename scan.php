<?php
require_once 'config.php';
check_login(); // เพิ่มการตรวจสอบสิทธิ์การเข้าใช้งาน

// --- ส่วนจัดการแสดงผลหลัง Redirect (PRG Pattern) ---
$scan_result = isset($_SESSION['scan_result']) ? $_SESSION['scan_result'] : null;
$error_message = isset($_SESSION['error_message']) ? $_SESSION['error_message'] : '';

// ล้างค่าใน Session ทันที
unset($_SESSION['scan_result']);
unset($_SESSION['error_message']);
// ----------------------------------------------

// ฟังก์ชันส่งข้อความไป Telegram
function sendTelegramMessage($chat_id, $text, $bot_token = null) {
    global $telegram_bot_token;
    
    $token = !empty($bot_token) ? $bot_token : $telegram_bot_token;
    
    if (empty($chat_id) || empty($token)) {
        return false;
    }
    
    $url = "https://api.telegram.org/bot{$token}/sendMessage";
    $data = [
        'chat_id' => $chat_id,
        'text' => $text,
        'parse_mode' => 'HTML'
    ];
    
    $options = [
        'http' => [
            'header' => "Content-type: application/x-www-form-urlencoded\r\n",
            'method' => 'POST',
            'content' => http_build_query($data),
            'timeout' => 5
        ]
    ];
    
    $context = stream_context_create($options);
    $result = @file_get_contents($url, false, $context);
    
    return $result !== false;
}

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $rfid_input = clean_input($_POST['rfid_input']);
    $student_code_input = clean_input($_POST['student_code_input']);
    
    $student = null;
    
    // ค้นหานักเรียน
    if (!empty($rfid_input)) {
        $query = "SELECT s.*, d.department_name, t.telegram_chat_id as teacher_telegram, t.telegram_bot_token as teacher_bot_token 
                  FROM students s 
                  JOIN departments d ON s.department_id = d.id 
                  LEFT JOIN teachers t ON s.teacher_id = t.id
                  WHERE s.rfid_card = ? AND s.is_active = 1";
        $stmt = mysqli_prepare($connection, $query);
        mysqli_stmt_bind_param($stmt, "s", $rfid_input);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        $student = mysqli_fetch_assoc($result);
    } elseif (!empty($student_code_input)) {
        $query = "SELECT s.*, d.department_name, t.telegram_chat_id as teacher_telegram, t.telegram_bot_token as teacher_bot_token 
                  FROM students s 
                  JOIN departments d ON s.department_id = d.id 
                  LEFT JOIN teachers t ON s.teacher_id = t.id
                  WHERE s.student_code = ? AND s.is_active = 1";
        $stmt = mysqli_prepare($connection, $query);
        mysqli_stmt_bind_param($stmt, "s", $student_code_input);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        $student = mysqli_fetch_assoc($result);
    }
    
    if ($student) {
        // --- 1. กำหนดช่วงเวลาและการกระทำ ---
        $current_time = date('H:i');
        
        // ค่าเริ่มต้น
        $scan_type = 'IN';
        $status_text = 'เข้าโรงเรียน';
        $status_color = 'blue';
        $status_icon = 'check-circle';

        if ($current_time >= '06:00' && $current_time <= '08:09') {
            // ช่วงเช้า (มาทันเวลา)
            $scan_type = 'IN';
            $status_text = 'เข้าโรงเรียน สำเร็จ';
            $status_color = 'green';
            $status_icon = 'log-in';
        } elseif ($current_time >= '08:10' && $current_time <= '15:29') {
            // ช่วงสาย (มาสาย)
            $scan_type = 'IN'; 
            $status_text = 'มาโรงเรียนสาย';
            $status_color = 'red'; 
            $status_icon = 'clock';
        } elseif ($current_time >= '15:30' && $current_time <= '17:00') {
            // ช่วงเย็น (กลับบ้าน)
            $scan_type = 'OUT';
            $status_text = 'ออกจากโรงเรียน สำเร็จ';
            $status_color = 'red';
            $status_icon = 'log-out';
        } else {
            // นอกเหนือเวลาที่กำหนด
            if ($current_time > '17:00') {
                $scan_type = 'OUT';
                $status_text = 'ออกจากโรงเรียน (นอกเวลา)';
                $status_color = 'red';
                $status_icon = 'log-out';
            } else {
                $scan_type = 'IN';
                $status_text = 'เข้าโรงเรียน (นอกเวลา)';
                $status_color = 'green';
                $status_icon = 'log-in';
            }
        }
        
        $today = date('Y-m-d');
        $auto_late_msg = "";

        // --- 2. เงื่อนไขพิเศษ: แตะออก (OUT) แต่ไม่พบการแตะเข้า (IN) ---
        if ($scan_type == 'OUT') {
            // เช็คว่ามีประวัติการเข้าวันนี้หรือยัง
            $check_in_query = "SELECT id FROM attendance_logs WHERE student_id = ? AND scan_date = ? AND scan_type = 'IN'";
            $check_in_stmt = mysqli_prepare($connection, $check_in_query);
            mysqli_stmt_bind_param($check_in_stmt, "is", $student['id'], $today);
            mysqli_stmt_execute($check_in_stmt);
            mysqli_stmt_store_result($check_in_stmt);
            
            // ถ้าไม่มีการเข้า ให้บันทึกว่าเข้า (มาสาย) ก่อน
            if (mysqli_stmt_num_rows($check_in_stmt) == 0) {
                $auto_in_query = "INSERT INTO attendance_logs (student_id, scan_type, scan_time) VALUES (?, 'IN', NOW())";
                $auto_in_stmt = mysqli_prepare($connection, $auto_in_query);
                mysqli_stmt_bind_param($auto_in_stmt, "i", $student['id']);
                mysqli_stmt_execute($auto_in_stmt);
                
                $auto_late_msg = "(ระบบบันทึกว่ามาเรียนสายให้อัตโนมัติ)";
                $status_text .= " " . $auto_late_msg;
            }
        }

        // --- 3. ตรวจสอบการสแกนซ้ำ (Duplicate Check) ---
        $check_duplicate_query = "SELECT id FROM attendance_logs WHERE student_id = ? AND scan_date = ? AND scan_type = ?";
        $check_dup_stmt = mysqli_prepare($connection, $check_duplicate_query);
        mysqli_stmt_bind_param($check_dup_stmt, "iss", $student['id'], $today, $scan_type);
        mysqli_stmt_execute($check_dup_stmt);
        mysqli_stmt_store_result($check_dup_stmt);
        
        if (mysqli_stmt_num_rows($check_dup_stmt) > 0) {
            // ถ้ามีข้อมูลอยู่แล้ว ให้แจ้งเตือน
            $action_name = ($scan_type == 'IN') ? 'เข้าโรงเรียน' : 'ออกจากโรงเรียน';
            $_SESSION['error_message'] = "⚠️ แจ้งเตือน: วันนี้บันทึกเวลา {$action_name} ไปแล้วครับ";
        } else {
            // ถ้ายังไม่มี ให้บันทึกข้อมูล
            $query = "INSERT INTO attendance_logs (student_id, scan_type) VALUES (?, ?)";
            $stmt = mysqli_prepare($connection, $query);
            mysqli_stmt_bind_param($stmt, "is", $student['id'], $scan_type);
            
            if (mysqli_stmt_execute($stmt)) {
                $_SESSION['scan_result'] = array(
                    'success' => true,
                    'student' => $student,
                    'scan_type' => $scan_type,
                    'scan_time' => date('Y-m-d H:i:s'),
                    'display_text' => $status_text,
                    'display_color' => $status_color,
                    'display_icon' => $status_icon
                );
                
                // ส่ง Telegram
                if (!empty($student['teacher_telegram'])) {
                    $time_str = date('H:i', strtotime($_SESSION['scan_result']['scan_time']));
                    $thai_date = thai_date();
                    
                    // เลือก Emoji
                    if ($status_icon == 'clock') {
                        $emoji = '🟡';
                    } elseif ($scan_type === 'IN') {
                        $emoji = '🟢';
                    } else {
                        $emoji = '🔴';
                    }
                    
                    $message = "{$emoji} <b>แจ้งเตือนการเข้าออก</b>\n\n";
                    $message .= "👤 <b>นักเรียน:</b> {$student['name']}\n";
                    $message .= "🆔 <b>รหัส:</b> {$student['student_code']}\n";
                    $message .= "🏫 <b>ระดับชั้น:</b> {$student['department_name']}\n";
                    $message .= "📅 <b>วันที่:</b> {$thai_date}\n";
                    $message .= "⏰ <b>เวลา:</b> {$time_str}\n";
                    $message .= "📍 <b>สถานะ:</b> {$status_text}";
                    
                    sendTelegramMessage($student['teacher_telegram'], $message, $student['teacher_bot_token']);
                }
            } else {
                $_SESSION['error_message'] = 'เกิดข้อผิดพลาดในการบันทึกข้อมูล';
            }
        }
    } else {
        $_SESSION['error_message'] = 'ไม่พบข้อมูลนักเรียน';
    }
    
    // Redirect กลับไปหน้าเดิม
    header("Location: scan.php");
    exit();
}

// ดึงข้อมูลการเข้าออกล่าสุด
$today = date('Y-m-d');
$query = "SELECT al.*, s.student_code, s.name as student_name, s.photo, 
                 d.department_name, al.scan_time, al.scan_type
          FROM attendance_logs al
          JOIN students s ON al.student_id = s.id
          JOIN departments d ON s.department_id = d.id
          WHERE al.scan_date = '$today'
          ORDER BY al.scan_time DESC LIMIT 10";
$recent_scans = mysqli_query($connection, $query);
?>

<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>สแกน RFID - ระบบเข้าออกโรงเรียนเมืองมุกวิทยาคม</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Prompt:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <script src="https://unpkg.com/lucide@latest/dist/umd/lucide.js"></script>
    <style>
        body { font-family: 'Prompt', sans-serif; }
        .scan-animation {
            animation: pulse 2s cubic-bezier(0.4, 0, 0.6, 1) infinite;
        }
        .scan-glow {
            box-shadow: 0 0 30px rgba(59, 130, 246, 0.3);
            animation: glow 2s ease-in-out infinite alternate;
        }
        @keyframes glow {
            from { box-shadow: 0 0 20px rgba(59, 130, 246, 0.2); }
            to { box-shadow: 0 0 40px rgba(59, 130, 246, 0.6); }
        }
        .result-enter {
            animation: slideInUp 0.5s ease-out;
        }
        @keyframes slideInUp {
            from { transform: translateY(100px); opacity: 0; }
            to { transform: translateY(0); opacity: 1; }
        }
    </style>
</head>
<body class="bg-gradient-to-br from-blue-50 to-indigo-100 min-h-screen">
    <!-- Header -->
    <header class="bg-white/80 backdrop-blur-sm shadow-sm border-b border-gray-200">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="flex items-center justify-between h-20">
                <div class="flex items-center">
                    <div class="flex items-center">
                        <i data-lucide="credit-card" class="w-10 h-10 text-blue-500 mr-4"></i>
                        <div>
                            <h1 class="text-2xl font-bold text-gray-900">ระบบสแกน RFID</h1>
                            <p class="text-sm text-gray-600">ระบบเข้าออกโรงเรียน</p>
                        </div>
                    </div>
                </div>
                <div class="text-right">
                    <div class="flex items-center space-x-4">
                        <div class="flex items-center text-sm text-green-600 bg-green-50 px-3 py-1 rounded-lg">
                            <i data-lucide="message-circle" class="w-4 h-4 mr-2"></i>
                            <span>แจ้งเตือนครูอัตโนมัติ</span>
                        </div>
                        <div>
                            <div class="text-lg font-semibold text-gray-900" id="currentTime">
                                <?php echo thai_datetime(); ?>
                            </div>
                            <div class="text-sm text-gray-600">
                                <?php echo thai_date(); ?>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </header>

    <!-- Main Content -->
    <main class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8">
        <!-- Scan Section -->
        <div class="bg-white/90 backdrop-blur-sm rounded-3xl shadow-xl border border-white/50 p-8 mb-8">
            <div class="text-center mb-8">
                <div class="scan-animation scan-glow w-24 h-24 bg-blue-500 rounded-full flex items-center justify-center mx-auto mb-6">
                    <i data-lucide="scan" class="w-12 h-12 text-white"></i>
                </div>
                <h2 class="text-3xl font-bold text-gray-900 mb-4">สแกนบัตร RFID</h2>
                <p class="text-gray-600 text-lg">แตะบัตรที่เครื่องอ่าน หรือกรอกรหัสนักเรียน</p>
                <div class="mt-4 p-3 bg-green-50 rounded-xl">
                    <div class="flex items-center justify-center text-sm text-green-600">
                        <i data-lucide="message-circle-check" class="w-4 h-4 mr-2"></i>
                        <span>ระบบจะแจ้งเตือนครูที่ปรึกษาอัตโนมัติผ่าน Telegram</span>
                    </div>
                </div>
            </div>

            <form method="POST" class="max-w-4xl mx-auto">
                <div class="grid grid-cols-1 md:grid-cols-2 gap-6 mb-8">
                    <div>
                        <label for="rfid_input" class="block text-lg font-medium text-gray-700 mb-3">
                            <i data-lucide="credit-card" class="w-5 h-5 inline mr-2"></i>
                            สแกน RFID
                        </label>
                        <input type="text" id="rfid_input" name="rfid_input" 
                               class="block w-full px-6 py-4 text-xl border border-gray-300 rounded-xl focus:ring-4 focus:ring-blue-500/20 focus:border-blue-500 transition-all"
                               placeholder="แตะบัตร RFID" autofocus>
                    </div>

                    <div>
                        <label for="student_code_input" class="block text-lg font-medium text-gray-700 mb-3">
                            <i data-lucide="hash" class="w-5 h-5 inline mr-2"></i>
                            รหัสนักเรียน
                        </label>
                        <input type="text" id="student_code_input" name="student_code_input" 
                               class="block w-full px-6 py-4 text-xl border border-gray-300 rounded-xl focus:ring-4 focus:ring-blue-500/20 focus:border-blue-500 transition-all"
                               placeholder="กรอกรหัสนักเรียน">
                    </div>
                </div>

                <div class="text-center">
                    <button type="submit" 
                            class="bg-blue-500 hover:bg-blue-600 text-white font-bold py-4 px-8 rounded-xl transition duration-200 flex items-center justify-center mx-auto text-lg shadow-lg hover:shadow-xl">
                        <i data-lucide="scan" class="w-6 h-6 mr-3"></i>
                        บันทึกการเข้าออก
                    </button>
                </div>
            </form>

            <!-- Scan Result -->
            <?php if ($scan_result || $error_message): 
                // Prepare display values
                if ($scan_result) {
                    $bg_color = isset($scan_result['display_color']) ? $scan_result['display_color'] : 'blue';
                    $icon_name = isset($scan_result['display_icon']) ? $scan_result['display_icon'] : 'check';
                    $status_text = isset($scan_result['display_text']) ? $scan_result['display_text'] : 'บันทึกสำเร็จ';
                    
                    $text_color_class = "text-{$bg_color}-600";
                    $bg_color_class = "bg-{$bg_color}-500";
                    $border_color_class = "border-{$bg_color}-200";
                    $bg_light_class = "bg-{$bg_color}-50";
                } else {
                    $text_color_class = "text-red-600";
                    $bg_color_class = "bg-red-500";
                    $border_color_class = "border-red-200";
                    $bg_light_class = "bg-red-50";
                }
            ?>
            <div class="result-enter mt-8 p-6 rounded-2xl border-2 <?php echo $border_color_class . ' ' . $bg_light_class; ?>">
                <?php if ($scan_result): ?>
                <div class="text-center">
                    <div class="w-20 h-20 <?php echo $bg_color_class; ?> rounded-full flex items-center justify-center mx-auto mb-4">
                        <i data-lucide="<?php echo $icon_name; ?>" class="w-10 h-10 text-white"></i>
                    </div>
                    
                    <h3 class="text-2xl font-bold <?php echo $text_color_class; ?> mb-4">
                        <?php echo $status_text; ?>
                    </h3>
                    
                    <div class="flex items-center justify-center space-x-6">
                        <div class="flex-shrink-0">
                            <?php if ($scan_result['student']['photo'] && file_exists(UPLOAD_PATH . 'students/' . $scan_result['student']['photo'])): ?>
                            <img src="<?php echo UPLOAD_PATH . 'students/' . $scan_result['student']['photo']; ?>" 
                                 alt="<?php echo $scan_result['student']['name']; ?>" 
                                 class="w-24 h-24 rounded-2xl object-cover border-4 border-white shadow-lg">
                            <?php else: ?>
                            <div class="w-24 h-24 bg-blue-500 rounded-2xl flex items-center justify-center border-4 border-white shadow-lg">
                                <i data-lucide="user" class="w-12 h-12 text-white"></i>
                            </div>
                            <?php endif; ?>
                        </div>
                        
                        <div class="text-left">
                            <p class="text-xl font-bold text-gray-900"><?php echo $scan_result['student']['name']; ?></p>
                            <p class="text-lg text-gray-600"><?php echo $scan_result['student']['student_code']; ?></p>
                            <p class="text-lg text-gray-600"><?php echo $scan_result['student']['department_name']; ?></p>
                            <p class="text-sm text-gray-500 mt-2"><?php echo thai_datetime(strtotime($scan_result['scan_time'])); ?></p>
                            <?php if (!empty($scan_result['student']['teacher_telegram'])): ?>
                            <div class="mt-3 flex items-center text-sm text-green-600">
                                <i data-lucide="message-circle-check" class="w-4 h-4 mr-2"></i>
                                <span>แจ้งเตือนครูแล้ว</span>
                            </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
                <?php else: ?>
                <div class="text-center">
                    <div class="w-20 h-20 bg-red-500 rounded-full flex items-center justify-center mx-auto mb-4">
                        <i data-lucide="alert-circle" class="w-10 h-10 text-white"></i>
                    </div>
                    <h3 class="text-2xl font-bold text-red-600 mb-2">เกิดข้อผิดพลาด</h3>
                    <p class="text-lg text-red-600"><?php echo $error_message; ?></p>
                </div>
                <?php endif; ?>
            </div>
            <?php endif; ?>
        </div>

        <!-- Recent Activity -->
        <div class="bg-white/90 backdrop-blur-sm rounded-3xl shadow-xl border border-white/50">
            <div class="px-8 py-6 border-b border-gray-200">
                <h2 class="text-2xl font-bold text-gray-900">การเข้าออกล่าสุดวันนี้</h2>
                <p class="text-gray-600">แสดงผล 10 รายการล่าสุด - อัปเดตแบบ Realtime</p>
            </div>
            
            <div class="p-8">
                <?php if (mysqli_num_rows($recent_scans) > 0): ?>
                <div class="space-y-4">
                    <?php while ($scan = mysqli_fetch_assoc($recent_scans)): ?>
                    <div class="flex items-center p-6 bg-gray-50/50 rounded-2xl border border-gray-100 hover:bg-gray-50 transition-all">
                        <div class="flex-shrink-0 mr-6">
                            <?php if ($scan['photo'] && file_exists(UPLOAD_PATH . 'students/' . $scan['photo'])): ?>
                            <img src="<?php echo UPLOAD_PATH . 'students/' . $scan['photo']; ?>" 
                                 alt="<?php echo $scan['student_name']; ?>" 
                                 class="w-20 h-20 rounded-2xl object-cover border-2 border-white shadow-md">
                            <?php else: ?>
                            <div class="w-20 h-20 bg-blue-500 rounded-2xl flex items-center justify-center border-2 border-white shadow-md">
                                <i data-lucide="user" class="w-10 h-10 text-white"></i>
                            </div>
                            <?php endif; ?>
                        </div>
                        
                        <div class="flex-1">
                            <div class="flex items-center justify-between">
                                <div>
                                    <p class="text-xl font-bold text-gray-900"><?php echo $scan['student_name']; ?></p>
                                    <p class="text-lg text-gray-600"><?php echo $scan['student_code']; ?></p>
                                    <p class="text-lg text-gray-600"><?php echo $scan['department_name']; ?></p>
                                </div>
                                <div class="text-right">
                                    <div class="mb-3">
                                        <span class="inline-flex items-center px-4 py-2 rounded-xl text-lg font-bold <?php echo $scan['scan_type'] == 'IN' ? 'bg-green-100 text-green-800' : 'bg-red-100 text-red-800'; ?>">
                                            <i data-lucide="<?php echo $scan['scan_type'] == 'IN' ? 'log-in' : 'log-out'; ?>" class="w-5 h-5 mr-2"></i>
                                            <?php echo $scan['scan_type'] == 'IN' ? 'เข้า' : 'ออก'; ?>
                                        </span>
                                    </div>
                                    <p class="text-lg font-semibold text-gray-900"><?php echo thai_time(strtotime($scan['scan_time'])); ?></p>
                                    <p class="text-sm text-gray-500"><?php echo thai_date(strtotime($scan['scan_time'])); ?></p>
                                </div>
                            </div>
                        </div>
                    </div>
                    <?php endwhile; ?>
                </div>
                <?php else: ?>
                <div class="text-center py-16">
                    <i data-lucide="inbox" class="w-20 h-20 text-gray-400 mx-auto mb-6"></i>
                    <h3 class="text-2xl font-bold text-gray-500 mb-4">ยังไม่มีการเข้าออกวันนี้</h3>
                    <p class="text-lg text-gray-400">เริ่มสแกนบัตร RFID เพื่อบันทึกการเข้าออก</p>
                </div>
                <?php endif; ?>
            </div>
        </div>
        
        <!-- Back to Dashboard Link -->
        <div class="text-center mt-8 pb-8">
            <a href="index.php" class="inline-flex items-center text-blue-600 hover:text-blue-700 font-medium bg-white px-6 py-3 rounded-full shadow-sm hover:shadow-md transition-all">
                <i data-lucide="arrow-left" class="w-5 h-5 mr-2"></i>
                กลับไปหน้าแรก
            </a>
        </div>
    </main>

    <script>
        // Initialize Lucide icons
        lucide.createIcons();

        // Update current time
        function updateTime() {
            const now = new Date();
            const options = {
                year: 'numeric',
                month: 'long',
                day: 'numeric',
                hour: '2-digit',
                minute: '2-digit',
                second: '2-digit',
                timeZone: 'Asia/Bangkok'
            };
            
            const thaiTime = now.toLocaleDateString('th-TH', options);
            document.getElementById('currentTime').textContent = thaiTime;
        }

        // Update time every second
        setInterval(updateTime, 1000);
        updateTime();

        // Auto-refresh page every 30 seconds for real-time updates
        setInterval(function() {
            // Only refresh if no form data is being entered
            const rfidInput = document.getElementById('rfid_input');
            const codeInput = document.getElementById('student_code_input');
            
            if (!rfidInput.value && !codeInput.value && !document.querySelector('.result-enter')) {
                location.reload();
            }
        }, 30000);

        // Clear inputs when scan is successful
        <?php if ($scan_result): ?>
        document.getElementById('rfid_input').value = '';
        document.getElementById('student_code_input').value = '';
        document.getElementById('rfid_input').focus();
        <?php endif; ?>

        // Auto-focus RFID input
        document.getElementById('rfid_input').focus();

        // Clear other input when typing in one
        document.getElementById('rfid_input').addEventListener('input', function() {
            if (this.value) {
                document.getElementById('student_code_input').value = '';
            }
        });

        document.getElementById('student_code_input').addEventListener('input', function() {
            if (this.value) {
                document.getElementById('rfid_input').value = '';
            }
        });

        // Auto-submit when RFID is scanned (typically ends with Enter)
        document.getElementById('rfid_input').addEventListener('keypress', function(e) {
            if (e.key === 'Enter' && this.value.length >= 8) {
                this.form.submit();
            }
        });

        // Hide result after 5 seconds
        <?php if ($scan_result || $error_message): ?>
        setTimeout(function() {
            const resultDiv = document.querySelector('.result-enter');
            if (resultDiv) {
                resultDiv.style.opacity = '0';
                resultDiv.style.transform = 'translateY(-20px)';
                setTimeout(function() {
                    resultDiv.style.display = 'none';
                }, 500);
            }
        }, 5000);
        <?php endif; ?>
    </script>
</body>
</html>