<?php
require_once 'config.php';
check_login();

// --- ส่วนจัดการแสดงผลหลัง Redirect (PRG Pattern) ---
$scan_result = isset($_SESSION['scan_result']) ? $_SESSION['scan_result'] : null;
$error_message = isset($_SESSION['error_message']) ? $_SESSION['error_message'] : '';

// ล้างค่าใน Session
unset($_SESSION['scan_result']);
unset($_SESSION['error_message']);

// ฟังก์ชันส่งข้อความไป Telegram
function sendTelegramMessage($chat_id, $text, $bot_token = null) {
    global $telegram_bot_token;
    $token = !empty($bot_token) ? $bot_token : $telegram_bot_token;
    if (empty($chat_id) || empty($token)) return false;
    
    $url = "https://api.telegram.org/bot{$token}/sendMessage";
    $data = ['chat_id' => $chat_id, 'text' => $text, 'parse_mode' => 'HTML'];
    $options = [
        'http' => [
            'header' => "Content-type: application/x-www-form-urlencoded\r\n",
            'method' => 'POST',
            'content' => http_build_query($data),
            'timeout' => 5
        ]
    ];
    $context = stream_context_create($options);
    return @file_get_contents($url, false, $context) !== false;
}

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    // รับค่าจาก QR Code (ซึ่งจะเป็นรหัสนักเรียน)
    $qr_code_input = clean_input($_POST['qr_code_input']);
    
    $student = null;
    
    if (!empty($qr_code_input)) {
        // ค้นหาจากรหัสนักเรียน
        $query = "SELECT s.*, d.department_name, t.telegram_chat_id as teacher_telegram, t.telegram_bot_token as teacher_bot_token 
                  FROM students s 
                  JOIN departments d ON s.department_id = d.id 
                  LEFT JOIN teachers t ON s.teacher_id = t.id
                  WHERE s.student_code = ? AND s.is_active = 1";
        $stmt = mysqli_prepare($connection, $query);
        mysqli_stmt_bind_param($stmt, "s", $qr_code_input);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        $student = mysqli_fetch_assoc($result);
    }
    
    if ($student) {
        // --- Logic การบันทึกเวลา ---
        $current_time = date('H:i');
        $scan_type = 'IN';
        $status_text = 'เข้าโรงเรียน';
        $status_color = 'blue';
        $status_icon = 'check-circle';

        if ($current_time >= '06:00' && $current_time <= '08:09') {
            $scan_type = 'IN'; $status_text = 'เข้าโรงเรียน สำเร็จ'; $status_color = 'green'; $status_icon = 'log-in';
        } elseif ($current_time >= '08:10' && $current_time <= '15:29') {
            $scan_type = 'IN'; $status_text = 'มาโรงเรียนสาย'; $status_color = 'yellow'; $status_icon = 'clock';
        } elseif ($current_time >= '15:30' && $current_time <= '17:00') {
            $scan_type = 'OUT'; $status_text = 'ออกจากโรงเรียน สำเร็จ'; $status_color = 'red'; $status_icon = 'log-out';
        } else {
            if ($current_time > '17:00') {
                $scan_type = 'OUT'; $status_text = 'ออกจากโรงเรียน (นอกเวลา)'; $status_color = 'red'; $status_icon = 'log-out';
            } else {
                $scan_type = 'IN'; $status_text = 'เข้าโรงเรียน (นอกเวลา)'; $status_color = 'green'; $status_icon = 'log-in';
            }
        }
        
        $today = date('Y-m-d');
        
        // Auto Late Check
        if ($scan_type == 'OUT') {
            $check_in_query = "SELECT id FROM attendance_logs WHERE student_id = ? AND scan_date = ? AND scan_type = 'IN'";
            $check_in_stmt = mysqli_prepare($connection, $check_in_query);
            mysqli_stmt_bind_param($check_in_stmt, "is", $student['id'], $today);
            mysqli_stmt_execute($check_in_stmt);
            mysqli_stmt_store_result($check_in_stmt);
            
            if (mysqli_stmt_num_rows($check_in_stmt) == 0) {
                $auto_in_query = "INSERT INTO attendance_logs (student_id, scan_type, scan_time) VALUES (?, 'IN', NOW())";
                $auto_in_stmt = mysqli_prepare($connection, $auto_in_query);
                mysqli_stmt_bind_param($auto_in_stmt, "i", $student['id']);
                mysqli_stmt_execute($auto_in_stmt);
                $status_text .= " (บันทึกมาสายอัตโนมัติ)";
            }
        }

        // Duplicate Check
        $check_duplicate_query = "SELECT id FROM attendance_logs WHERE student_id = ? AND scan_date = ? AND scan_type = ?";
        $check_dup_stmt = mysqli_prepare($connection, $check_duplicate_query);
        mysqli_stmt_bind_param($check_dup_stmt, "iss", $student['id'], $today, $scan_type);
        mysqli_stmt_execute($check_dup_stmt);
        mysqli_stmt_store_result($check_dup_stmt);
        
        if (mysqli_stmt_num_rows($check_dup_stmt) > 0) {
            $action_name = ($scan_type == 'IN') ? 'เข้าโรงเรียน' : 'ออกจากโรงเรียน';
            $_SESSION['error_message'] = "⚠️ แจ้งเตือน: วันนี้บันทึกเวลา {$action_name} ไปแล้วครับ";
        } else {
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
                
                // Telegram Notification Logic
                if (!empty($student['teacher_telegram'])) {
                    $time_str = date('H:i', strtotime($_SESSION['scan_result']['scan_time']));
                    $thai_date = thai_date();
                    $emoji = ($status_icon == 'clock') ? '🟡' : (($scan_type === 'IN') ? '🟢' : '🔴');
                    
                    $message = "{$emoji} <b>แจ้งเตือน QR Code Scan</b>\n\n";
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
        $_SESSION['error_message'] = 'ไม่พบรหัสนักเรียนจาก QR Code นี้';
    }
    
    header("Location: scan_qr.php");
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
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>สแกน QR Code - ระบบเข้าออกโรงเรียน</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Prompt:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <script src="https://unpkg.com/lucide@latest/dist/umd/lucide.js"></script>
    <script src="https://unpkg.com/html5-qrcode" type="text/javascript"></script>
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
        /* Custom Camera Style - Fixed Height and Object Fit */
        #reader { 
            width: 100% !important;
            border-radius: 1rem; 
            overflow: hidden; 
            border: none !important; 
        }
        #reader video { 
            object-fit: cover; 
            border-radius: 1rem;
            width: 100% !important;
            height: 100% !important;
        }
    </style>
</head>
<body class="bg-gradient-to-br from-blue-50 to-indigo-100 min-h-screen pb-safe">
    
    <!-- Header (เหมือนหน้า scan_public.php) -->
    <header class="bg-white/80 backdrop-blur-sm shadow-sm border-b border-gray-200">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="flex items-center justify-between h-20">
                <div class="flex items-center">
                    <div class="flex items-center">
                        <i data-lucide="qr-code" class="w-10 h-10 text-blue-500 mr-4"></i>
                        <div>
                            <h1 class="text-2xl font-bold text-gray-900">ระบบสแกน QR Code</h1>
                            <p class="text-sm text-gray-600">ระบบเข้าออกโรงเรียน</p>
                        </div>
                    </div>
                </div>
                <div class="text-right">
                    <div class="flex items-center space-x-4">
                        <div class="hidden sm:flex items-center text-sm text-green-600 bg-green-50 px-3 py-1 rounded-lg">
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
        <div class="bg-white/90 backdrop-blur-sm rounded-3xl shadow-xl border border-white/50 p-6 sm:p-8 mb-8">
            
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-8">
                
                <!-- Left Column: Camera (Order 1) -->
                <div class="order-1">
                     <div class="text-center mb-6">
                        <h2 class="text-2xl font-bold text-gray-900 flex items-center justify-center gap-2 mb-2">
                            <i data-lucide="camera" class="w-6 h-6 text-blue-500"></i> ส่องกล้องที่นี่
                        </h2>
                        <p class="text-gray-600">นำ QR Code มาจ่อที่หน้ากล้องเพื่อบันทึกเวลา</p>
                    </div>

                    <div class="relative bg-gray-900 rounded-2xl overflow-hidden shadow-inner border-4 border-gray-200">
                        <!-- Camera Container - Fixed Height -->
                        <div id="reader" class="w-full h-[320px] sm:h-[400px] bg-black"></div>
                        
                        <!-- Switch Camera Button -->
                        <button id="switchCameraBtn" onclick="switchCamera()" class="hidden absolute top-4 right-4 z-20 bg-white/20 hover:bg-white/40 backdrop-blur-md p-2 rounded-full transition text-white border border-white/30 shadow-lg">
                            <i data-lucide="switch-camera" class="w-6 h-6"></i>
                        </button>
                        
                        <!-- Overlay กรอบสแกน -->
                        <div class="absolute inset-0 border-2 border-blue-500/30 pointer-events-none flex items-center justify-center">
                            <div class="w-64 h-64 border-2 border-blue-400 rounded-xl relative">
                                <div class="absolute top-0 left-0 w-4 h-4 border-t-4 border-l-4 border-blue-500 -mt-1 -ml-1"></div>
                                <div class="absolute top-0 right-0 w-4 h-4 border-t-4 border-r-4 border-blue-500 -mt-1 -mr-1"></div>
                                <div class="absolute bottom-0 left-0 w-4 h-4 border-b-4 border-l-4 border-blue-500 -mb-1 -ml-1"></div>
                                <div class="absolute bottom-0 right-0 w-4 h-4 border-b-4 border-r-4 border-blue-500 -mb-1 -mr-1"></div>
                            </div>
                        </div>
                    </div>

                    <!-- Manual Input Toggle -->
                    <div class="mt-6 text-center">
                        <button onclick="toggleManualInput()" class="text-blue-600 hover:text-blue-800 text-sm font-medium underline flex items-center justify-center mx-auto transition">
                            <i data-lucide="keyboard" class="w-4 h-4 mr-1"></i> กรอกรหัสด้วยตัวเอง
                        </button>
                    </div>

                    <!-- Hidden Form -->
                    <form method="POST" id="scanForm" class="hidden">
                        <input type="text" name="qr_code_input" id="qr_code_input">
                    </form>
                    
                    <!-- Manual Input Section -->
                    <div id="manualInputSection" class="hidden mt-4 p-4 bg-blue-50 rounded-xl border border-blue-100">
                         <div class="flex flex-col sm:flex-row gap-2">
                            <input type="text" id="manual_code" class="w-full px-4 py-3 border border-blue-200 rounded-xl focus:ring-2 focus:ring-blue-500 outline-none text-center sm:text-left text-lg" placeholder="กรอกรหัสนักเรียน...">
                            <button onclick="submitManual()" class="bg-blue-500 text-white w-full sm:w-auto px-6 py-3 rounded-xl hover:bg-blue-600 font-bold shadow-md transition">ยืนยัน</button>
                        </div>
                    </div>
                </div>

                <!-- Right Column: Result Display (Order 2) -->
                <div class="order-2 flex flex-col justify-center">
                    <?php if ($scan_result): 
                        $bg_color = isset($scan_result['display_color']) ? $scan_result['display_color'] : 'blue';
                        $icon_name = isset($scan_result['display_icon']) ? $scan_result['display_icon'] : 'check';
                        $status_text = isset($scan_result['display_text']) ? $scan_result['display_text'] : 'บันทึกสำเร็จ';
                        
                        // ปรับสีให้ตรงกับธีม Public
                        $text_color_class = "text-{$bg_color}-600";
                        $bg_color_class = "bg-{$bg_color}-100";
                        $border_color_class = "border-{$bg_color}-200";
                    ?>
                    <div class="result-enter text-center p-8 bg-white rounded-2xl border-2 <?php echo $border_color_class; ?> shadow-lg">
                        <div class="w-24 h-24 <?php echo $bg_color_class; ?> <?php echo $text_color_class; ?> rounded-full flex items-center justify-center mx-auto mb-6 scan-glow">
                            <i data-lucide="<?php echo $icon_name; ?>" class="w-12 h-12"></i>
                        </div>
                        
                        <h3 class="text-3xl font-bold <?php echo $text_color_class; ?> mb-2">
                            <?php echo $status_text; ?>
                        </h3>
                        <p class="text-gray-500 mb-6 text-lg"><?php echo thai_datetime(strtotime($scan_result['scan_time'])); ?></p>
                        
                        <div class="bg-gray-50 rounded-2xl p-6 border border-gray-100">
                            <?php if ($scan_result['student']['photo'] && file_exists(UPLOAD_PATH . 'students/' . $scan_result['student']['photo'])): ?>
                            <img src="<?php echo UPLOAD_PATH . 'students/' . $scan_result['student']['photo']; ?>" 
                                 class="w-32 h-32 rounded-2xl object-cover mx-auto mb-4 border-4 border-white shadow-md">
                            <?php else: ?>
                            <div class="w-32 h-32 bg-gray-200 rounded-2xl flex items-center justify-center mx-auto mb-4 border-4 border-white shadow-md">
                                <i data-lucide="user" class="w-16 h-16 text-gray-400"></i>
                            </div>
                            <?php endif; ?>
                            
                            <h4 class="text-2xl font-bold text-gray-900"><?php echo $scan_result['student']['name']; ?></h4>
                            <p class="text-xl text-gray-600 mb-2"><?php echo $scan_result['student']['student_code']; ?></p>
                            <span class="inline-block bg-white px-4 py-1 rounded-full text-sm text-gray-500 border border-gray-200 shadow-sm">
                                <?php echo $scan_result['student']['department_name']; ?>
                            </span>
                        </div>
                    </div>
                    <?php elseif ($error_message): ?>
                    <div class="result-enter text-center p-8 bg-red-50 rounded-2xl border-2 border-red-100 shadow-md">
                        <div class="w-20 h-20 bg-red-100 text-red-500 rounded-full flex items-center justify-center mx-auto mb-4">
                            <i data-lucide="alert-triangle" class="w-10 h-10"></i>
                        </div>
                        <h3 class="text-2xl font-bold text-red-600 mb-2">เกิดข้อผิดพลาด</h3>
                        <p class="text-lg text-gray-600"><?php echo $error_message; ?></p>
                    </div>
                    <?php else: ?>
                    <!-- Default State -->
                    <div class="hidden lg:flex text-center p-12 h-full flex-col justify-center items-center opacity-40">
                        <div class="scan-animation w-32 h-32 bg-blue-50 rounded-full flex items-center justify-center mb-6">
                            <i data-lucide="qr-code" class="w-16 h-16 text-blue-300"></i>
                        </div>
                        <h3 class="text-2xl font-bold text-gray-400">รอรับข้อมูลการสแกน...</h3>
                        <p class="text-gray-400 text-lg">ผลการบันทึกเวลาจะแสดงที่นี่</p>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Recent Activity -->
        <div class="bg-white/90 backdrop-blur-sm rounded-3xl shadow-xl border border-white/50 overflow-hidden">
            <div class="px-8 py-6 border-b border-gray-200 bg-gray-50/50 flex justify-between items-center">
                <div>
                    <h2 class="text-xl font-bold text-gray-900">การเข้าออกล่าสุดวันนี้</h2>
                    <p class="text-gray-600">แสดงผล 10 รายการล่าสุด - อัปเดตแบบ Realtime</p>
                </div>
            </div>
            
            <div class="divide-y divide-gray-100">
                <?php if (mysqli_num_rows($recent_scans) > 0): ?>
                    <?php while ($scan = mysqli_fetch_assoc($recent_scans)): ?>
                    <div class="flex items-center p-4 sm:p-6 hover:bg-blue-50/50 transition duration-150">
                        <div class="flex-shrink-0 mr-4 sm:mr-6">
                            <?php if ($scan['photo'] && file_exists(UPLOAD_PATH . 'students/' . $scan['photo'])): ?>
                            <img src="<?php echo UPLOAD_PATH . 'students/' . $scan['photo']; ?>" 
                                 class="w-12 h-12 sm:w-16 sm:h-16 rounded-2xl object-cover border border-gray-200 shadow-sm">
                            <?php else: ?>
                            <div class="w-12 h-12 sm:w-16 sm:h-16 bg-gray-100 rounded-2xl flex items-center justify-center border border-gray-200 shadow-sm">
                                <i data-lucide="user" class="w-6 h-6 sm:w-8 sm:h-8 text-gray-400"></i>
                            </div>
                            <?php endif; ?>
                        </div>
                        
                        <div class="flex-1 min-w-0">
                            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between mb-1">
                                <p class="text-lg font-bold text-gray-900 truncate"><?php echo $scan['student_name']; ?></p>
                                <div class="mt-1 sm:mt-0">
                                    <span class="inline-flex items-center px-3 py-1 rounded-lg text-sm font-bold <?php echo $scan['scan_type'] == 'IN' ? 'bg-green-100 text-green-800' : 'bg-red-100 text-red-800'; ?>">
                                        <i data-lucide="<?php echo $scan['scan_type'] == 'IN' ? 'log-in' : 'log-out'; ?>" class="w-4 h-4 mr-2"></i>
                                        <?php echo $scan['scan_type'] == 'IN' ? 'เข้า' : 'ออก'; ?>
                                    </span>
                                </div>
                            </div>
                            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between text-gray-600">
                                <p class="text-sm sm:text-base"><?php echo $scan['department_name']; ?></p>
                                <div class="flex items-center mt-1 sm:mt-0 text-sm sm:text-base font-medium">
                                    <i data-lucide="clock" class="w-4 h-4 mr-1 text-gray-400"></i>
                                    <?php echo thai_time(strtotime($scan['scan_time'])); ?> น.
                                </div>
                            </div>
                        </div>
                    </div>
                    <?php endwhile; ?>
                <?php else: ?>
                <div class="text-center py-16">
                    <i data-lucide="inbox" class="w-20 h-20 text-gray-400 mx-auto mb-6"></i>
                    <h3 class="text-2xl font-bold text-gray-500 mb-4">ยังไม่มีการเข้าออกวันนี้</h3>
                    <p class="text-lg text-gray-400">เริ่มสแกน QR Code เพื่อบันทึกการเข้าออก</p>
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
        setInterval(updateTime, 1000);
        updateTime(); // Run immediately

        // QR Code Scanner Logic
        let html5QrCode;
        let isScanning = false;
        let currentFacingMode = "environment"; // default to back camera

        function onScanSuccess(decodedText, decodedResult) {
            if (html5QrCode) {
                html5QrCode.stop().then(() => {
                    document.getElementById('qr_code_input').value = decodedText;
                    document.getElementById('scanForm').submit();
                });
            }
        }

        function onScanFailure(error) {
            // handle scan failure
        }

        function getQrBoxSize() {
            const width = window.innerWidth;
            if (width < 600) {
                return { width: 220, height: 220 }; // Mobile
            } else {
                return { width: 250, height: 250 }; // Desktop
            }
        }

        async function startScanner() {
            if(!html5QrCode) {
                html5QrCode = new Html5Qrcode("reader");
            }
            
            const config = { 
                fps: 10, 
                qrbox: getQrBoxSize(),
                aspectRatio: 1.0
            };

            try {
                // Check cameras first to show/hide button
                const devices = await Html5Qrcode.getCameras();
                if (devices && devices.length > 1) {
                    document.getElementById('switchCameraBtn').classList.remove('hidden');
                }

                await html5QrCode.start(
                    { facingMode: currentFacingMode }, 
                    config, 
                    onScanSuccess, 
                    onScanFailure
                );
                isScanning = true;
                
            } catch (err) {
                console.error("Error starting scanner", err);
            }
        }

        async function switchCamera() {
            if (html5QrCode && isScanning) {
                await html5QrCode.stop();
                currentFacingMode = currentFacingMode === "environment" ? "user" : "environment";
                await startScanner();
            }
        }

        // Start Scanner on load
        startScanner();

        // Manual Input Toggle
        function toggleManualInput() {
            const section = document.getElementById('manualInputSection');
            section.classList.toggle('hidden');
            if (!section.classList.contains('hidden')) {
                // Scroll to input on mobile
                section.scrollIntoView({ behavior: 'smooth', block: 'center' });
                document.getElementById('manual_code').focus();
            }
        }

        function submitManual() {
            const code = document.getElementById('manual_code').value;
            if (code) {
                document.getElementById('qr_code_input').value = code;
                document.getElementById('scanForm').submit();
            }
        }
        
        document.getElementById('manual_code').addEventListener('keypress', function(e) {
            if (e.key === 'Enter') submitManual();
        });

        // Hide result after 5 seconds
        <?php if ($scan_result || $error_message): ?>
        setTimeout(function() {
            const resultDiv = document.querySelector('.result-enter');
            if (resultDiv) {
                resultDiv.style.opacity = '0';
                resultDiv.style.transform = 'translateY(-20px)';
                setTimeout(function() {
                    location.href = 'scan_qr.php'; 
                }, 500);
            }
        }, 5000);
        <?php endif; ?>
    </script>
</body>
</html>