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


$test_result = '';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $action = $_POST['action'] ?? '';
    
    switch ($action) {
        case 'test_teacher':
            $teacher_id = (int)$_POST['teacher_id'];
            
            // ดึงข้อมูลครูและ chat_id
            $query = "SELECT name, telegram_chat_id, telegram_bot_token FROM teachers WHERE id = ? AND is_active = 1";
            $stmt = mysqli_prepare($connection, $query);
            mysqli_stmt_bind_param($stmt, "i", $teacher_id);
            mysqli_stmt_execute($stmt);
            $result = mysqli_stmt_get_result($stmt);
            $teacher = mysqli_fetch_assoc($result);
            
            if ($teacher && !empty($teacher['telegram_chat_id'])) {
                $test_message = "🧪 <b>ทดสอบระบบแจ้งเตือน</b>\n\n";
                $test_message .= "สวัสดีครู {$teacher['name']}\n";
                $test_message .= "นี่คือข้อความทดสอบจากระบบ RFID โรงเรียนเมืองมุกวิทยาคม\n\n";
                $test_message .= "📅 วันที่: " . thai_date() . "\n";
                $test_message .= "⏰ เวลา: " . date('H:i') . " น.\n\n";
                $test_message .= "🤖 ใช้ Bot: " . (!empty($teacher['telegram_bot_token']) ? 'Bot ของครู' : 'Bot หลักของระบบ') . "\n\n";
                $test_message .= "หากคุณได้รับข้อความนี้ แสดงว่าระบบทำงานปกติ ✅";
                
                $success = sendTelegramToTeacher($teacher['telegram_chat_id'], $test_message, $teacher['telegram_bot_token']);
                
                if ($success) {
                    $test_result = "ส่งข้อความทดสอบไปยังครู {$teacher['name']} สำเร็จ";
                } else {
                    $test_result = "ไม่สามารถส่งข้อความไปยังครู {$teacher['name']} ได้";
                }
            } else {
                $test_result = "ไม่พบข้อมูลครูหรือยังไม่ได้ตั้งค่า Telegram Chat ID";
            }
            break;
            
        case 'test_all':
            $sent_count = 0;
            $failed_count = 0;
            
            // ดึงครูทั้งหมดที่มี telegram_chat_id
            $query = "SELECT id, name, telegram_chat_id, telegram_bot_token FROM teachers WHERE telegram_chat_id IS NOT NULL AND telegram_chat_id != '' AND is_active = 1";
            $result = mysqli_query($connection, $query);
            
            while ($teacher = mysqli_fetch_assoc($result)) {
                $test_message = "🧪 <b>ทดสอบระบบแจ้งเตือนแบบกลุ่ม</b>\n\n";
                $test_message .= "สวัสดีครู {$teacher['name']}\n";
                $test_message .= "นี่คือข้อความทดสอบจากระบบ RFID โรงเรียนเมืองมุกวิทยาคม\n\n";
                $test_message .= "📅 วันที่: " . thai_date() . "\n";
                $test_message .= "⏰ เวลา: " . date('H:i') . " น.\n\n";
                $test_message .= "🤖 ใช้ Bot: " . (!empty($teacher['telegram_bot_token']) ? 'Bot ของครู' : 'Bot หลักของระบบ') . "\n\n";
                $test_message .= "หากคุณได้รับข้อความนี้ แสดงว่าระบบทำงานปกติ ✅";
                
                $success = sendTelegramToTeacher($teacher['telegram_chat_id'], $test_message, $teacher['telegram_bot_token']);
                
                if ($success) {
                    $sent_count++;
                } else {
                    $failed_count++;
                }
                
                // หน่วงเวลาเล็กน้อยเพื่อไม่ให้ส่งเร็วเกินไป
                usleep(500000); // 0.5 วินาที
            }
            
            $test_result = "ส่งข้อความทดสอบสำเร็จ: {$sent_count} ครู, ล้มเหลว: {$failed_count} ครู";
            break;
    }
}

// ดึงรายชื่อครูที่มี telegram_chat_id
$teachers_query = "SELECT id, name, teacher_code, telegram_chat_id, telegram_bot_token FROM teachers WHERE is_active = 1 ORDER BY name";
$teachers = mysqli_query($connection, $teachers_query);
?>

<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>ทดสอบระบบ Telegram - ระบบสแกน RFID โรงเรียนเมืองมุกวิทยาคม</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Prompt:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <script src="https://unpkg.com/lucide@latest/dist/umd/lucide.js"></script>
    <style>
        body { font-family: 'Prompt', sans-serif; }
    </style>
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
            
            <!-- เมนู สแกน QR Code -->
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
            
            <a href="get_chat_id.php" class="flex items-center px-6 py-3 text-gray-600 hover:bg-gray-50 hover:text-gray-900">
                <i data-lucide="message-circle" class="w-5 h-5 mr-3"></i>
                ค้นหา Chat ID
            </a>

            <a href="telegram_test.php" class="flex items-center px-6 py-3 text-blue-600 bg-blue-50 border-r-4 border-blue-600">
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

    <!-- Main Content -->
    <div class="lg:ml-64">
        <!-- Top Bar -->
        <header class="bg-white shadow-sm border-b border-gray-200">
            <div class="flex items-center justify-between px-6 py-4">
                <div class="flex items-center">
                    <button class="lg:hidden text-gray-500 hover:text-gray-700" onclick="toggleSidebar()">
                        <i data-lucide="menu" class="w-6 h-6"></i>
                    </button>
                    <h1 class="ml-4 lg:ml-0 text-2xl font-bold text-gray-900">ทดสอบระบบ Telegram</h1>
                </div>
            </div>
        </header>

        <!-- Page Content -->
        <main class="p-6">
            <!-- Test Result -->
            <?php if ($test_result): ?>
            <div class="mb-6 bg-green-50 border border-green-200 text-green-700 px-4 py-3 rounded-lg">
                <div class="flex items-center">
                    <i data-lucide="check-circle" class="w-5 h-5 mr-2"></i>
                    <?php echo $test_result; ?>
                </div>
            </div>
            <?php endif; ?>

            <!-- Test Forms -->
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                <!-- Test Individual Teacher -->
                <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-6">
                    <div class="flex items-center mb-6">
                        <div class="w-12 h-12 bg-blue-500 rounded-lg flex items-center justify-center mr-4">
                            <i data-lucide="user-check" class="w-6 h-6 text-white"></i>
                        </div>
                        <div>
                            <h2 class="text-xl font-bold text-gray-900">ทดสอบครูแต่ละคน</h2>
                            <p class="text-gray-600">ส่งข้อความทดสอบไปยังครูที่เลือก</p>
                        </div>
                    </div>

                    <form method="POST" class="space-y-4">
                        <input type="hidden" name="action" value="test_teacher">
                        
                        <div>
                            <label for="teacher_id" class="block text-sm font-medium text-gray-700 mb-2">เลือกครู</label>
                            <select id="teacher_id" name="teacher_id" required
                                    class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500 focus:border-transparent">
                                <option value="">-- เลือกครู --</option>
                                <?php while ($teacher = mysqli_fetch_assoc($teachers)): ?>
                                <option value="<?php echo $teacher['id']; ?>">
                                    <?php echo $teacher['name']; ?> (<?php echo $teacher['teacher_code']; ?>)
                                    <?php if (empty($teacher['telegram_chat_id'])): ?>
                                    - ⚠️ ยังไม่ได้ตั้งค่า Chat ID
                                    <?php elseif (empty($teacher['telegram_bot_token'])): ?>
                                    - ⚠️ ใช้ Bot หลัก
                                    <?php else: ?>
                                    - ✅ ใช้ Bot ของตัวเอง
                                    <?php endif; ?>
                                </option>
                                <?php endwhile; ?>
                            </select>
                        </div>

                        <button type="submit" 
                                class="w-full bg-blue-500 hover:bg-blue-600 text-white font-medium py-3 px-4 rounded-lg transition duration-200 flex items-center justify-center">
                            <i data-lucide="send" class="w-5 h-5 mr-2"></i>
                            ส่งข้อความทดสอบ
                        </button>
                    </form>
                </div>

                <!-- Test All Teachers -->
                <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-6">
                    <div class="flex items-center mb-6">
                        <div class="w-12 h-12 bg-green-500 rounded-lg flex items-center justify-center mr-4">
                            <i data-lucide="users" class="w-6 h-6 text-white"></i>
                        </div>
                        <div>
                            <h2 class="text-xl font-bold text-gray-900">ทดสอบครูทั้งหมด</h2>
                            <p class="text-gray-600">ส่งข้อความทดสอบไปยังครูทุกคนที่ตั้งค่า Telegram แล้ว</p>
                        </div>
                    </div>

                    <div class="mb-4 p-4 bg-yellow-50 border border-yellow-200 rounded-lg">
                        <div class="flex items-start">
                            <i data-lucide="alert-triangle" class="w-5 h-5 text-yellow-600 mr-2 mt-0.5"></i>
                            <div class="text-sm text-yellow-700">
                                <p class="font-semibold mb-1">คำเตือน:</p>
                                <p>การทดสอบนี้จะส่งข้อความไปยังครูทุกคนที่มี Telegram Chat ID พร้อมกัน กรุณาใช้อย่างระมัดระวัง</p>
                            </div>
                        </div>
                    </div>

                    <form method="POST" onsubmit="return confirm('คุณแน่ใจหรือไม่ที่จะส่งข้อความทดสอบไปยังครูทุกคน?')">
                        <input type="hidden" name="action" value="test_all">
                        
                        <button type="submit" 
                                class="w-full bg-green-500 hover:bg-green-600 text-white font-medium py-3 px-4 rounded-lg transition duration-200 flex items-center justify-center">
                            <i data-lucide="send" class="w-5 h-5 mr-2"></i>
                            ส่งข้อความทดสอบไปยังครูทุกคน
                        </button>
                    </form>
                </div>
            </div>

            <!-- Teacher Status -->
            <div class="mt-8 bg-white rounded-xl shadow-sm border border-gray-100">
                <div class="px-6 py-4 border-b border-gray-200">
                    <h2 class="text-lg font-semibold text-gray-900">สถานะการเชื่อมต่อ Telegram ของครู</h2>
                    <p class="text-sm text-gray-600">ตรวจสอบว่าครูใดบ้างที่ตั้งค่า Telegram Chat ID แล้ว</p>
                </div>
                
                <div class="p-6">
                    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
                        <?php 
                        // Reset pointer สำหรับ teachers query
                        mysqli_data_seek($teachers, 0);
                        while ($teacher = mysqli_fetch_assoc($teachers)): 
                        ?>
                        <div class="flex items-center p-4 border border-gray-200 rounded-lg">
                            <div class="flex-shrink-0 mr-4">
                                <?php if (!empty($teacher['telegram_chat_id']) && !empty($teacher['telegram_bot_token'])): ?>
                                <div class="w-10 h-10 bg-green-500 rounded-full flex items-center justify-center">
                                    <i data-lucide="check-circle" class="w-5 h-5 text-white"></i>
                                </div>
                                <?php elseif (!empty($teacher['telegram_chat_id'])): ?>
                                <div class="w-10 h-10 bg-yellow-500 rounded-full flex items-center justify-center">
                                    <i data-lucide="alert-triangle" class="w-5 h-5 text-white"></i>
                                </div>
                                <?php else: ?>
                                <div class="w-10 h-10 bg-gray-400 rounded-full flex items-center justify-center">
                                    <i data-lucide="x" class="w-5 h-5 text-white"></i>
                                </div>
                                <?php endif; ?>
                            </div>
                            
                            <div class="flex-1">
                                <p class="font-medium text-gray-900"><?php echo $teacher['name']; ?></p>
                                <p class="text-sm text-gray-600"><?php echo $teacher['teacher_code']; ?></p>
                                <?php if (!empty($teacher['telegram_chat_id']) && !empty($teacher['telegram_bot_token'])): ?>
                                <p class="text-xs text-green-600">เชื่อมต่อครบถ้วน (Bot ของตัวเอง)</p>
                                <?php elseif (!empty($teacher['telegram_chat_id'])): ?>
                                <p class="text-xs text-yellow-600">มี Chat ID (ใช้ Bot หลัก)</p>
                                <?php else: ?>
                                <p class="text-xs text-gray-500">ยังไม่ได้เชื่อมต่อ</p>
                                <?php endif; ?>
                            </div>
                        </div>
                        <?php endwhile; ?>
                    </div>
                </div>
            </div>

            <!-- Instructions -->
            <div class="mt-8 bg-blue-50 rounded-xl border border-blue-200 p-6">
                <div class="flex items-start">
                    <div class="w-8 h-8 bg-blue-500 rounded-lg flex items-center justify-center mr-4 mt-1">
                        <i data-lucide="info" class="w-4 h-4 text-white"></i>
                    </div>
                    <div>
                        <h3 class="text-lg font-bold text-blue-900 mb-3">วิธีการตั้งค่า Telegram สำหรับครู</h3>
                        <div class="space-y-2 text-blue-800">
                            <p><strong>1.</strong> สร้างกลุ่ม Telegram สำหรับแต่ละห้องเรียน</p>
                            <p><strong>2.</strong> สร้าง Bot ใหม่ผ่าน @BotFather (หรือใช้ Bot หลักของระบบ)</p>
                            <p><strong>3.</strong> เชิญ Bot เข้าร่วมกลุ่ม</p>
                            <p><strong>4.</strong> ค้นหา Chat ID ของกลุ่ม</p>
                            <p><strong>5.</strong> นำ Chat ID และ Bot Token ไปใส่ในหน้าจัดการครู</p>
                            <p><strong>6.</strong> ทดสอบการส่งข้อความด้วยหน้านี้</p>
                        </div>
                        
                        <div class="mt-4 space-y-2">
                            <div class="p-3 bg-blue-100 rounded-lg">
                                <p class="text-sm text-blue-700">
                                    <strong>Bot Token หลัก:</strong> <code class="bg-white px-2 py-1 rounded"><?php echo substr($telegram_bot_token, 0, 15) . '...'; ?></code>
                                </p>
                            </div>
                            <div class="p-3 bg-yellow-100 rounded-lg">
                                <p class="text-sm text-yellow-700">
                                    <strong>หมายเหตุ:</strong> ครูสามารถใช้ Bot ของตัวเองได้ โดยใส่ Bot Token ในช่องที่กำหนด หรือปล่อยว่างเพื่อใช้ Bot หลักของระบบ
                                </p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </main>
    </div>

    <!-- Mobile Sidebar Overlay -->
    <div class="fixed inset-0 z-40 bg-black bg-opacity-50 hidden" id="sidebarOverlay" onclick="toggleSidebar()"></div>

    <script>
        // Initialize Lucide icons
        lucide.createIcons();

        // Sidebar toggle function
        function toggleSidebar() {
            const sidebar = document.getElementById('sidebar');
            const overlay = document.getElementById('sidebarOverlay');
            
            sidebar.classList.toggle('-translate-x-full');
            overlay.classList.toggle('hidden');
        }
    </script>
</body>
</html>> ทดสอบการส่งข้อความด้วยหน้านี้</p>
                        </div>
                        
                        <div class="mt-4 p-3 bg-blue-100 rounded-lg">
                            <p class="text-sm text-blue-700">
                                <strong>Bot Token:</strong> <code class="bg-white px-2 py-1 rounded"><?php echo substr($telegram_bot_token, 0, 15) . '...'; ?></code>
                            </p>
                        </div>
                    </div>
                </div>
            </div>
        </main>
    </div>

    <!-- Mobile Sidebar Overlay -->
    <div class="fixed inset-0 z-40 bg-black bg-opacity-50 hidden" id="sidebarOverlay" onclick="toggleSidebar()"></div>

    <script>
        // Initialize Lucide icons
        lucide.createIcons();

        // Sidebar toggle function
        function toggleSidebar() {
            const sidebar = document.getElementById('sidebar');
            const overlay = document.getElementById('sidebarOverlay');
            
            sidebar.classList.toggle('-translate-x-full');
            overlay.classList.toggle('hidden');
        }
    </script>
</body>
</html>