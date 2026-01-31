<?php
require_once 'config.php';
check_login();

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

// ดึงข้อมูลสถิติ
$stats = array();

// นักเรียนทั้งหมด
$query = "SELECT COUNT(*) as total FROM students WHERE is_active = 1";
if (isset($_SESSION['user_role']) && $_SESSION['user_role'] == 'teacher') {
    $query .= " AND teacher_id = " . $_SESSION['user_id'];
}
$result = mysqli_query($connection, $query);
$stats['total_students'] = mysqli_fetch_assoc($result)['total'];

// นักเรียนที่เข้าวันนี้
$today = date('Y-m-d');
$query = "SELECT COUNT(DISTINCT student_id) as total FROM attendance_logs 
          WHERE scan_date = '$today' AND scan_type = 'IN'";
if (isset($_SESSION['user_role']) && $_SESSION['user_role'] == 'teacher') {
    $query .= " AND student_id IN (SELECT id FROM students WHERE teacher_id = " . $_SESSION['user_id'] . ")";
}
$result = mysqli_query($connection, $query);
$stats['students_in_today'] = mysqli_fetch_assoc($result)['total'];

// นักเรียนที่ออกโรงเรียนแล้ววันนี้
$query = "SELECT COUNT(DISTINCT student_id) as total FROM attendance_logs 
          WHERE scan_date = '$today' AND scan_type = 'OUT'";
if (isset($_SESSION['user_role']) && $_SESSION['user_role'] == 'teacher') {
    $query .= " AND student_id IN (SELECT id FROM students WHERE teacher_id = " . $_SESSION['user_id'] . ")";
}
$result = mysqli_query($connection, $query);
$stats['students_out_today'] = mysqli_fetch_assoc($result)['total'];

// นักเรียนที่ยังไม่ออกวันนี้ (เข้า แต่ยังไม่มี record ออก)
$query = "SELECT COUNT(DISTINCT a1.student_id) as total FROM attendance_logs a1 
          WHERE a1.scan_date = '$today' AND a1.scan_type = 'IN'
          AND NOT EXISTS (
              SELECT 1 FROM attendance_logs a2 
              WHERE a2.student_id = a1.student_id 
              AND a2.scan_date = '$today' 
              AND a2.scan_type = 'OUT'
          )";
if (isset($_SESSION['user_role']) && $_SESSION['user_role'] == 'teacher') {
    $query .= " AND a1.student_id IN (SELECT id FROM students WHERE teacher_id = " . $_SESSION['user_id'] . ")";
}
$result = mysqli_query($connection, $query);
$stats['students_still_in'] = mysqli_fetch_assoc($result)['total'];

// ระดับชั้นทั้งหมด (สำหรับ admin)
if (isset($_SESSION['user_role']) && ($_SESSION['user_role'] == 'admin' || $_SESSION['user_role'] == 'super_admin')) {
    $query = "SELECT COUNT(*) as total FROM departments WHERE is_active = 1";
    $result = mysqli_query($connection, $query);
    $stats['total_departments'] = mysqli_fetch_assoc($result)['total'];
}

// ดึงข้อมูลการเข้าออกล่าสุด (ระบุ al.scan_type ชัดเจน)
$query = "SELECT al.scan_type, al.scan_time, s.student_code, s.name as student_name, s.photo, 
                 d.department_name
          FROM attendance_logs al
          JOIN students s ON al.student_id = s.id
          JOIN departments d ON s.department_id = d.id
          WHERE al.scan_date = '$today'";
if (isset($_SESSION['user_role']) && $_SESSION['user_role'] == 'teacher') {
    $query .= " AND s.teacher_id = " . $_SESSION['user_id'];
}
$query .= " ORDER BY al.scan_time DESC LIMIT 10";
$recent_logs = mysqli_query($connection, $query);
?>

<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>หน้าแรก - ระบบสแกน RFID โรงเรียนเมืองมุกวิทยาคม</title>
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
            
            <a href="index.php" class="flex items-center px-6 py-3 text-blue-600 bg-blue-50 border-r-4 border-blue-600">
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
            
            <!-- เมนูจัดการระบบ (แสดงเฉพาะ Admin/Super Admin เท่านั้น) -->
            <?php if ($_SESSION['user_role'] == 'admin' || $_SESSION['user_role'] == 'super_admin'): ?>
            <div class="px-4 mt-8 mb-4">
                <p class="text-xs font-semibold text-gray-400 uppercase tracking-wide">จัดการระบบ</p>
            </div>
            
            <a href="manage_years.php" class="flex items-center px-6 py-3 text-gray-600 hover:bg-gray-50 hover:text-gray-900">
                <i data-lucide="calendar" class="w-5 h-5 mr-3"></i>
                จัดการปีการศึกษา
            </a>
            
            <a href="manage_departments.php" class="flex items-center px-6 py-3 text-gray-600 hover:bg-gray-50 hover:text-gray-900">
                <i data-lucide="building" class="w-5 h-5 mr-3"></i>
                จัดการระดับชั้น
            </a>
            
            <a href="manage_teachers.php" class="flex items-center px-6 py-3 text-gray-600 hover:bg-gray-50 hover:text-gray-900">
                <i data-lucide="users" class="w-5 h-5 mr-3"></i>
                จัดการครู
            </a>
            
            <a href="manage_students.php" class="flex items-center px-6 py-3 text-gray-600 hover:bg-gray-50 hover:text-gray-900">
                <i data-lucide="user-check" class="w-5 h-5 mr-3"></i>
                จัดการนักเรียน
            </a>

            <a href="manage_qr.php" class="flex items-center px-6 py-3 text-gray-600 hover:bg-gray-50 hover:text-gray-900">
                <i data-lucide="qr-code" class="w-5 h-5 mr-3"></i>
                จัดการ QR Code
            </a>

            <a href="manage_admins.php" class="flex items-center px-6 py-3 text-gray-600 hover:bg-gray-50 hover:text-gray-900">
                <i data-lucide="shield" class="w-5 h-5 mr-3"></i>
                จัดการแอดมิน
            </a>

            <?php elseif ($_SESSION['user_role'] == 'teacher'): ?>
            <div class="px-4 mt-8 mb-4">
                <p class="text-xs font-semibold text-gray-400 uppercase tracking-wide">จัดการข้อมูล</p>
            </div>
            
            <a href="my_students.php" class="flex items-center px-6 py-3 text-gray-600 hover:bg-gray-50 hover:text-gray-900">
                <i data-lucide="user-check" class="w-5 h-5 mr-3"></i>
                นักเรียนของฉัน
            </a>
            <?php endif; ?>
            
            <!-- เมนูรายงาน (ทุกคนเข้าถึงได้) -->
            <div class="px-4 mt-8 mb-4">
                <p class="text-xs font-semibold text-gray-400 uppercase tracking-wide">รายงาน</p>
            </div>
            
            <a href="reports.php" class="flex items-center px-6 py-3 text-gray-600 hover:bg-gray-50 hover:text-gray-900">
                <i data-lucide="bar-chart-3" class="w-5 h-5 mr-3"></i>
                รายงานต่างๆ
            </a>
        </nav>
        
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
                            if ($_SESSION['user_role'] == 'admin' || $_SESSION['user_role'] == 'super_admin') {
                                echo 'ผู้ดูแลระบบ';
                            } elseif ($_SESSION['user_role'] == 'student_committee') {
                                echo 'กรรมการนักเรียน';
                            } else {
                                echo 'ครู';
                            }
                            ?>
                        </p>
                    </div>
                </div>
                <a href="logout.php" class="mt-3 w-full bg-red-500 hover:bg-red-600 text-white text-sm font-medium py-2 px-4 rounded-lg transition duration-200 flex items-center justify-center">
                    <i data-lucide="log-out" class="w-4 h-4 mr-2"></i>
                    ออกจากระบบ
                </a>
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
                    <h1 class="ml-4 lg:ml-0 text-2xl font-bold text-gray-900">หน้าแรก</h1>
                </div>
                <div class="text-sm text-gray-500" id="currentTime">
                    <?php echo thai_datetime(); ?>
                </div>
            </div>
        </header>

        <!-- Page Content -->
        <main class="p-6">
            <!-- Welcome Message -->
            <?php
            $message = get_message();
            if ($message):
            ?>
            <div class="mb-6 bg-<?php echo $message['type'] == 'success' ? 'green' : 'red'; ?>-50 border border-<?php echo $message['type'] == 'success' ? 'green' : 'red'; ?>-200 text-<?php echo $message['type'] == 'success' ? 'green' : 'red'; ?>-700 px-4 py-3 rounded-lg">
                <div class="flex items-center">
                    <i data-lucide="<?php echo $message['type'] == 'success' ? 'check-circle' : 'alert-circle'; ?>" class="w-5 h-5 mr-2"></i>
                    <?php echo $message['message']; ?>
                </div>
            </div>
            <?php endif; ?>

            <!-- Stats Cards -->
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6 mb-8">
                <!-- 1. Total Students -->
                <div class="bg-white rounded-xl shadow-sm p-6 border border-gray-100">
                    <div class="flex items-center">
                        <div class="p-3 bg-blue-100 rounded-lg">
                            <i data-lucide="users" class="w-6 h-6 text-blue-600"></i>
                        </div>
                        <div class="ml-4">
                            <p class="text-sm font-medium text-gray-600">นักเรียนทั้งหมด</p>
                            <p class="text-2xl font-bold text-gray-900"><?php echo number_format($stats['total_students']); ?></p>
                        </div>
                    </div>
                </div>

                <!-- 2. Students In -->
                <div class="bg-white rounded-xl shadow-sm p-6 border border-gray-100">
                    <div class="flex items-center">
                        <div class="p-3 bg-green-100 rounded-lg">
                            <i data-lucide="user-check" class="w-6 h-6 text-green-600"></i>
                        </div>
                        <div class="ml-4">
                            <p class="text-sm font-medium text-gray-600">เข้าแล้ววันนี้</p>
                            <p class="text-2xl font-bold text-gray-900"><?php echo number_format($stats['students_in_today']); ?></p>
                        </div>
                    </div>
                </div>

                <!-- 3. Still In -->
                <div class="bg-white rounded-xl shadow-sm p-6 border border-gray-100">
                    <div class="flex items-center">
                        <div class="p-3 bg-yellow-100 rounded-lg">
                            <i data-lucide="clock" class="w-6 h-6 text-yellow-600"></i>
                        </div>
                        <div class="ml-4">
                            <p class="text-sm font-medium text-gray-600">ยังอยู่ในโรงเรียน</p>
                            <p class="text-2xl font-bold text-gray-900"><?php echo number_format($stats['students_still_in']); ?></p>
                        </div>
                    </div>
                </div>
                
                <!-- 4. Students Out (New) -->
                <div class="bg-white rounded-xl shadow-sm p-6 border border-gray-100">
                    <div class="flex items-center">
                        <div class="p-3 bg-red-100 rounded-lg">
                            <i data-lucide="log-out" class="w-6 h-6 text-red-600"></i>
                        </div>
                        <div class="ml-4">
                            <p class="text-sm font-medium text-gray-600">ออกแล้ววันนี้</p>
                            <p class="text-2xl font-bold text-gray-900"><?php echo number_format($stats['students_out_today']); ?></p>
                        </div>
                    </div>
                </div>

                <?php if (isset($_SESSION['user_role']) && ($_SESSION['user_role'] == 'admin' || $_SESSION['user_role'] == 'super_admin')): ?>
                <div class="bg-white rounded-xl shadow-sm p-6 border border-gray-100">
                    <div class="flex items-center">
                        <div class="p-3 bg-purple-100 rounded-lg">
                            <i data-lucide="building" class="w-6 h-6 text-purple-600"></i>
                        </div>
                        <div class="ml-4">
                            <p class="text-sm font-medium text-gray-600">ระดับชั้นทั้งหมด</p>
                            <p class="text-2xl font-bold text-gray-900"><?php echo number_format($stats['total_departments']); ?></p>
                        </div>
                    </div>
                </div>
                <?php endif; ?>
            </div>

            <!-- Recent Activity -->
            <div class="bg-white rounded-xl shadow-sm border border-gray-100">
                <div class="px-6 py-4 border-b border-gray-200">
                    <h2 class="text-lg font-semibold text-gray-900">กิจกรรมล่าสุดวันนี้</h2>
                    <p class="text-sm text-gray-600">การเข้าออกล่าสุด 10 รายการ</p>
                </div>
                
                <div class="p-6">
                    <?php if (mysqli_num_rows($recent_logs) > 0): ?>
                    <div class="space-y-4">
                        <?php while ($log = mysqli_fetch_assoc($recent_logs)): ?>
                        <div class="flex items-center p-4 bg-gray-50 rounded-lg">
                            <div class="flex-shrink-0">
                                <?php if ($log['photo'] && file_exists(UPLOAD_PATH . 'students/' . $log['photo'])): ?>
                                <img src="<?php echo UPLOAD_PATH . 'students/' . $log['photo']; ?>" 
                                     alt="<?php echo $log['student_name']; ?>" 
                                     class="w-12 h-12 rounded-full object-cover">
                                <?php else: ?>
                                <div class="w-12 h-12 bg-blue-500 rounded-full flex items-center justify-center">
                                    <i data-lucide="user" class="w-6 h-6 text-white"></i>
                                </div>
                                <?php endif; ?>
                            </div>
                            
                            <div class="ml-4 flex-1">
                                <div class="flex items-center justify-between">
                                    <div>
                                        <p class="text-sm font-medium text-gray-900"><?php echo $log['student_name']; ?></p>
                                        <p class="text-xs text-gray-500"><?php echo $log['student_code']; ?> • <?php echo $log['department_name']; ?></p>
                                    </div>
                                    <div class="text-right">
                                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium <?php echo $log['scan_type'] == 'IN' ? 'bg-green-100 text-green-800' : 'bg-red-100 text-red-800'; ?>">
                                            <i data-lucide="<?php echo $log['scan_type'] == 'IN' ? 'log-in' : 'log-out'; ?>" class="w-3 h-3 mr-1"></i>
                                            <?php echo $log['scan_type'] == 'IN' ? 'เข้า' : 'ออก'; ?>
                                        </span>
                                        <p class="text-xs text-gray-500 mt-1"><?php echo thai_time(strtotime($log['scan_time'])); ?></p>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <?php endwhile; ?>
                    </div>
                    <?php else: ?>
                    <div class="text-center py-8">
                        <i data-lucide="inbox" class="w-12 h-12 text-gray-400 mx-auto mb-4"></i>
                        <p class="text-gray-500">ยังไม่มีกิจกรรมการเข้าออกวันนี้</p>
                    </div>
                    <?php endif; ?>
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
    </script>
</body>
</html>