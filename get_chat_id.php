<?php
require_once 'config.php';

if (!isset($_SESSION['user_role']) || !in_array($_SESSION['user_role'], ['admin', 'super_admin'])) {
    header("Location: index.php");
    exit();
}
// ------------------------------------------------

// --- แก้ไข: ดึงข้อมูลรูปโปรไฟล์ของ User ที่ Login อยู่ปัจจุบัน ---
$current_user_id = isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : 0;
$current_user_data = null;
if ($current_user_id > 0 && isset($connection)) {
    // ตรวจสอบ Role ว่าเป็น teacher หรือ admin เพื่อเลือกตารางที่จะดึงข้อมูล
    $table_name = (isset($_SESSION['user_role']) && $_SESSION['user_role'] == 'teacher') ? 'teachers' : 'admins';
    
    $c_query = mysqli_query($connection, "SELECT profile_image FROM $table_name WHERE id = $current_user_id");
    if ($c_query) {
        $current_user_data = mysqli_fetch_assoc($c_query);
    }
}
// --------------------------------------------------------

// กำหนด Token เริ่มต้น (ตามที่คุณระบุมา)
$default_token = '8335901560:AAHuXLuFht1Yz20VRVb-TQH4Ij14uc8Q_xQ';

$bot_token = $default_token;
$updates = [];
$error_message = '';
$success_message = '';

// ถ้ามีการส่งค่ามาใหม่ ให้ใช้ค่าที่ส่งมา
if ($_SERVER['REQUEST_METHOD'] == 'POST' && !empty($_POST['bot_token'])) {
    $bot_token = clean_input($_POST['bot_token']);
}

// ฟังก์ชันดึงข้อมูล
if (!empty($bot_token)) {
    $url = "https://api.telegram.org/bot{$bot_token}/getUpdates";
    $response = @file_get_contents($url);
    
    if ($response) {
        $data = json_decode($response, true);
        if (isset($data['ok']) && $data['ok']) {
            $updates = array_reverse($data['result']); // เรียงจากใหม่ไปเก่า
            if (empty($updates)) {
                $error_message = "เชื่อมต่อสำเร็จ แต่ยังไม่มีข้อความใหม่ (ลองพิมพ์ข้อความหาบอทแล้วกดค้นหาอีกครั้ง)";
            } else {
                $success_message = "ดึงข้อมูลสำเร็จ! พบ " . count($updates) . " รายการ";
            }
        } else {
            $error_message = "API Error: " . ($data['description'] ?? 'Unknown error');
        }
    } else {
        $error_message = "ไม่สามารถเชื่อมต่อกับ Telegram API ได้ (ตรวจสอบ Token หรืออินเทอร์เน็ต)";
    }
}
?>

<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>ค้นหา Telegram Chat ID - RFID System</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Prompt:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <script src="https://unpkg.com/lucide@latest/dist/umd/lucide.js"></script>
    <style> body { font-family: 'Prompt', sans-serif; } </style>
</head>
<body class="bg-gray-50">

    <!-- Sidebar -->
    <div class="fixed inset-y-0 left-0 z-50 w-64 bg-white shadow-lg transform -translate-x-full lg:translate-x-0 transition-transform duration-200 ease-in-out" id="sidebar">
        <div class="flex items-center justify-center h-16 bg-blue-500">
            <div class="flex items-center">
                <i data-lucide="credit-card" class="w-8 h-8 text-white mr-3"></i>
                <span class="text-white text-xl font-bold">RFID System</span>
            </div>
        </div>
        
        <nav class="mt-8">
            <div class="px-4 mb-4">
                <p class="text-xs font-semibold text-gray-400 uppercase tracking-wide">เมนูหลัก</p>
            </div>
            
            <a href="index.php" class="flex items-center px-6 py-3 text-gray-600 hover:bg-gray-50 hover:text-gray-900">
                <i data-lucide="home" class="w-5 h-5 mr-3"></i>
                หน้าแรก
            </a>
            
            <a href="scan.php" class="flex items-center px-6 py-3 text-gray-600 hover:bg-gray-50 hover:text-gray-900">
                <i data-lucide="scan" class="w-5 h-5 mr-3"></i>
                สแกน RFID
            </a>
            
            <a href="scan_qr.php" class="flex items-center px-6 py-3 text-gray-600 hover:bg-gray-50 hover:text-gray-900">
                <i data-lucide="qr-code" class="w-5 h-5 mr-3"></i>
                สแกน QR Code
            </a>
            
            <a href="search.php" class="flex items-center px-6 py-3 text-gray-600 hover:bg-gray-50 hover:text-gray-900">
                <i data-lucide="search" class="w-5 h-5 mr-3"></i>
                ค้นหานักเรียน
            </a>

            <div class="px-4 mt-8 mb-4">
                <p class="text-xs font-semibold text-gray-400 uppercase tracking-wide">จัดการระบบ</p>
            </div>
            
            <a href="manage_teachers.php" class="flex items-center px-6 py-3 text-gray-600 hover:bg-gray-50 hover:text-gray-900">
                <i data-lucide="users" class="w-5 h-5 mr-3"></i>
                จัดการครู
            </a>

            <!-- ไฮไลท์เมนูนี้ว่าเป็นเครื่องมือเสริม -->
            <a href="get_chat_id.php" class="flex items-center px-6 py-3 text-blue-600 bg-blue-50 border-r-4 border-blue-600">
                <i data-lucide="search" class="w-5 h-5 mr-3"></i>
                ค้นหา Chat ID
            </a>
            
            <a href="telegram_test.php" class="flex items-center px-6 py-3 text-gray-600 hover:bg-gray-50 hover:text-gray-900">
                <i data-lucide="message-circle" class="w-5 h-5 mr-3"></i>
                ทดสอบ Telegram
            </a>
        </nav>
        
        <!-- ส่วนแสดงโปรไฟล์ด้านล่าง Sidebar -->
        <div class="absolute bottom-0 w-full p-4">
            <div class="bg-gray-100 rounded-lg p-3">
                <div class="flex items-center">
                    <?php 
                        // ตรวจสอบว่ามีรูปโปรไฟล์หรือไม่
                        $currentUserImg = isset($current_user_data['profile_image']) ? $current_user_data['profile_image'] : null;
                        if (!empty($currentUserImg) && file_exists("uploads/" . $currentUserImg)): 
                    ?>
                        <img src="uploads/<?php echo $currentUserImg; ?>" alt="Profile" class="w-10 h-10 rounded-full object-cover border-2 border-white shadow-sm">
                    <?php else: ?>
                        <div class="w-10 h-10 bg-blue-500 rounded-full flex items-center justify-center shadow-sm">
                            <i data-lucide="user" class="w-5 h-5 text-white"></i>
                        </div>
                    <?php endif; ?>
                    
                    <div class="ml-3">
                        <p class="text-sm font-medium text-gray-900 truncate max-w-[120px]"><?php echo $_SESSION['user_name']; ?></p>
                        <p class="text-xs text-gray-500">
                            <?php 
                                if($_SESSION['user_role'] == 'student_committee') echo 'กรรมการนักเรียน';
                                elseif($_SESSION['user_role'] == 'super_admin') echo 'แอดมินหลัก';
                                else echo 'ผู้ดูแลระบบ'; 
                            ?>
                        </p>
                    </div>
                </div>
                <a href="logout.php" class="mt-3 w-full bg-red-500 hover:bg-red-600 text-white text-sm font-medium py-2 px-4 rounded-lg transition duration-200 flex items-center justify-center"><i data-lucide="log-out" class="w-4 h-4 mr-2"></i>ออกจากระบบ</a>
            </div>
        </div>
    </div>

    <!-- Main Content Wrapper -->
    <div class="lg:ml-64 min-h-screen flex flex-col">
        <!-- Top Bar -->
        <header class="bg-white shadow-sm border-b border-gray-200 sticky top-0 z-30">
            <div class="flex items-center justify-between px-6 py-4">
                <div class="flex items-center">
                    <button class="lg:hidden text-gray-500 hover:text-gray-700 mr-4" onclick="toggleSidebar()">
                        <i data-lucide="menu" class="w-6 h-6"></i>
                    </button>
                    <h1 class="text-2xl font-bold text-gray-900">ค้นหา Telegram Chat ID</h1>
                </div>
            </div>
        </header>

        <!-- Page Content -->
        <main class="p-6 flex-grow">
            
            <!-- Search Box -->
            <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-6 mb-6">
                <form method="POST" class="space-y-4">
                    <div>
                        <label for="bot_token" class="block text-sm font-medium text-gray-700 mb-2">Telegram Bot Token</label>
                        <div class="flex flex-col sm:flex-row gap-3">
                            <input type="text" id="bot_token" name="bot_token" value="<?php echo htmlspecialchars($bot_token); ?>" 
                                   class="flex-1 px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent font-mono text-sm"
                                   placeholder="123456789:ABCdefGHIjklMNOpqrs..." required>
                            <button type="submit" class="bg-blue-600 hover:bg-blue-700 text-white font-medium py-2 px-6 rounded-lg flex items-center justify-center transition">
                                <i data-lucide="search" class="w-4 h-4 mr-2"></i>
                                ค้นหา
                            </button>
                        </div>
                        <p class="text-xs text-gray-500 mt-2">
                            <i data-lucide="info" class="w-3 h-3 inline mr-1"></i>
                            ใช้ Token: <strong><?php echo substr($bot_token, 0, 15) . '...'; ?></strong> ในการตรวจสอบข้อความล่าสุด
                        </p>
                    </div>
                </form>

                <?php if ($error_message): ?>
                <div class="mt-4 p-4 bg-red-50 text-red-700 rounded-lg flex items-center border border-red-200">
                    <i data-lucide="alert-circle" class="w-5 h-5 mr-2 flex-shrink-0"></i>
                    <?php echo $error_message; ?>
                </div>
                <?php endif; ?>

                <?php if ($success_message): ?>
                <div class="mt-4 p-4 bg-green-50 text-green-700 rounded-lg flex items-center border border-green-200">
                    <i data-lucide="check-circle" class="w-5 h-5 mr-2 flex-shrink-0"></i>
                    <?php echo $success_message; ?>
                </div>
                <?php endif; ?>
            </div>

            <!-- Instructions (Show only if no updates) -->
            <?php if (empty($updates)): ?>
            <div class="bg-blue-50 rounded-xl border border-blue-200 p-6 mb-6">
                <h3 class="font-bold text-blue-900 mb-3 flex items-center">
                    <i data-lucide="help-circle" class="w-5 h-5 mr-2"></i> วิธีใช้งาน
                </h3>
                <ol class="list-decimal list-inside text-sm text-blue-800 space-y-2 ml-2">
                    <li>สร้างกลุ่ม Telegram ห้องเรียน หรือใช้กลุ่มเดิม</li>
                    <li>เชิญบอท <strong>@mmwscnotif_bot</strong> เข้าไปในกลุ่ม</li>
                    <li>พิมพ์ข้อความอะไรก็ได้ในกลุ่ม (เช่น "สวัสดีบอท")</li>
                    <li>กลับมาที่หน้านี้ แล้วกดปุ่ม <strong>"ค้นหา"</strong> ด้านบน</li>
                    <li>ระบบจะแสดงรายการข้อความล่าสุด ให้ดูคอลัมน์ <strong>Chat ID</strong> แล้วกดปุ่ม "คัดลอก"</li>
                    <li>นำ Chat ID ไปใส่ในเมนู <strong>"จัดการครู"</strong></li>
                </ol>
            </div>
            <?php endif; ?>

            <!-- Results Table -->
            <?php if (!empty($updates)): ?>
            <div class="bg-white rounded-xl shadow-sm border border-gray-200 overflow-hidden">
                <div class="px-6 py-4 border-b border-gray-200 bg-gray-50 flex justify-between items-center">
                    <h3 class="font-semibold text-gray-800">รายการข้อความล่าสุด</h3>
                    <span class="text-xs text-gray-500">อัปเดตเมื่อ: <?php echo date('H:i:s'); ?></span>
                </div>
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200">
                        <thead class="bg-gray-100">
                            <tr>
                                <th class="py-3 px-6 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">เวลา</th>
                                <th class="py-3 px-6 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">ชื่อกลุ่ม / ผู้ส่ง</th>
                                <th class="py-3 px-6 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">ประเภท</th>
                                <th class="py-3 px-6 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">ข้อความ</th>
                                <th class="py-3 px-6 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Chat ID</th>
                                <th class="py-3 px-6 text-center text-xs font-medium text-gray-500 uppercase tracking-wider">จัดการ</th>
                            </tr>
                        </thead>
                        <tbody class="bg-white divide-y divide-gray-200">
                            <?php foreach ($updates as $update): 
                                $msg = $update['message'] ?? $update['my_chat_member'] ?? $update['channel_post'] ?? null;
                                if (!$msg) continue;

                                $chat = $msg['chat'];
                                $chatId = $chat['id'];
                                $chatTitle = $chat['title'] ?? ($chat['first_name'] . ' ' . ($chat['last_name'] ?? ''));
                                $chatType = $chat['type'];
                                $text = $msg['text'] ?? '<em>(ไม่ใช่ข้อความ)</em>';
                                $date = isset($msg['date']) ? date('d/m/Y H:i:s', $msg['date']) : '-';
                                
                                // แก้ไข: ใช้ switch แทน match เพื่อรองรับ PHP < 8.0
                                $typeClass = 'bg-gray-100 text-gray-800';
                                $typeLabel = $chatType;

                                switch($chatType) {
                                    case 'private':
                                        $typeClass = 'bg-green-100 text-green-800';
                                        $typeLabel = 'ส่วนตัว';
                                        break;
                                    case 'group':
                                    case 'supergroup':
                                        $typeClass = 'bg-blue-100 text-blue-800';
                                        $typeLabel = 'กลุ่ม';
                                        break;
                                    case 'channel':
                                        $typeClass = 'bg-purple-100 text-purple-800';
                                        $typeLabel = 'Channel';
                                        break;
                                }
                            ?>
                            <tr class="hover:bg-gray-50 transition">
                                <td class="py-4 px-6 text-sm text-gray-500 whitespace-nowrap"><?php echo $date; ?></td>
                                <td class="py-4 px-6 text-sm font-medium text-gray-900"><?php echo htmlspecialchars($chatTitle); ?></td>
                                <td class="py-4 px-6 text-sm">
                                    <span class="px-2 py-1 rounded-full text-xs font-semibold <?php echo $typeClass; ?>">
                                        <?php echo $typeLabel; ?>
                                    </span>
                                </td>
                                <td class="py-4 px-6 text-sm text-gray-600 max-w-xs truncate" title="<?php echo htmlspecialchars(strip_tags($text)); ?>">
                                    <?php echo htmlspecialchars(mb_strimwidth($text, 0, 30, "...")); ?>
                                </td>
                                <td class="py-4 px-6 text-sm font-mono text-blue-600 font-bold">
                                    <?php echo $chatId; ?>
                                </td>
                                <td class="py-4 px-6 text-center">
                                    <button onclick="copyToClipboard('<?php echo $chatId; ?>')" 
                                            class="bg-white hover:bg-blue-50 text-gray-700 hover:text-blue-700 border border-gray-300 px-3 py-1 rounded-md text-sm transition flex items-center justify-center mx-auto shadow-sm">
                                        <i data-lucide="copy" class="w-4 h-4 mr-1"></i> คัดลอก
                                    </button>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
            <?php endif; ?>
        </main>
    </div>

    <!-- Mobile Sidebar Overlay -->
    <div class="fixed inset-0 z-40 bg-black bg-opacity-50 hidden" id="sidebarOverlay" onclick="toggleSidebar()"></div>

    <script>
        // Initialize Icons
        lucide.createIcons();

        // Toggle Sidebar Function
        function toggleSidebar() {
            const sidebar = document.getElementById('sidebar');
            const overlay = document.getElementById('sidebarOverlay');
            
            sidebar.classList.toggle('-translate-x-full');
            overlay.classList.toggle('hidden');
        }

        // Copy to Clipboard Function
        function copyToClipboard(text) {
            navigator.clipboard.writeText(text).then(function() {
                // สร้าง Toast Notification
                const toast = document.createElement('div');
                toast.className = 'fixed bottom-5 right-5 bg-gray-800 text-white px-4 py-2 rounded-lg shadow-lg z-50 flex items-center animate-bounce';
                toast.innerHTML = '<i data-lucide="check" class="w-4 h-4 mr-2"></i> คัดลอก ID แล้ว: ' + text;
                document.body.appendChild(toast);
                lucide.createIcons();
                
                setTimeout(() => {
                    toast.style.transition = 'opacity 0.5s ease';
                    toast.style.opacity = '0';
                    setTimeout(() => toast.remove(), 500);
                }, 3000);
            }, function(err) {
                console.error('Could not copy text: ', err);
                alert('ไม่สามารถคัดลอกได้ กรุณาคัดลอกด้วยตนเอง');
            });
        }
    </script>
</body>
</html>