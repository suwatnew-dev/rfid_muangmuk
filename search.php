<?php
require_once 'config.php';

$search_result = null;
$error_message = '';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $student_code = clean_input($_POST['student_code']);
    
    if (!empty($student_code)) {
        // ค้นหาข้อมูลนักเรียน
        $query = "SELECT s.*, d.department_name, ay.year_name, t.name as teacher_name 
                  FROM students s 
                  JOIN departments d ON s.department_id = d.id
                  JOIN academic_years ay ON s.academic_year_id = ay.id
                  JOIN teachers t ON s.teacher_id = t.id
                  WHERE s.student_code = ? AND s.is_active = 1";
        $stmt = mysqli_prepare($connection, $query);
        mysqli_stmt_bind_param($stmt, "s", $student_code);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        $student = mysqli_fetch_assoc($result);
        
        if ($student) {
            // ดึงข้อมูลการเข้าออกล่าสุด 10 รายการ
            $attendance_query = "SELECT scan_type, scan_time, scan_date 
                               FROM attendance_logs 
                               WHERE student_id = ? 
                               ORDER BY scan_time DESC 
                               LIMIT 10";
            $stmt2 = mysqli_prepare($connection, $attendance_query);
            mysqli_stmt_bind_param($stmt2, "i", $student['id']);
            mysqli_stmt_execute($stmt2);
            $attendance_result = mysqli_stmt_get_result($stmt2);
            $attendance_logs = [];
            while ($log = mysqli_fetch_assoc($attendance_result)) {
                $attendance_logs[] = $log;
            }
            
            // ดึงข้อมูลสถิติเดือนนี้
            $current_month = date('Y-m');
            $stats_query = "SELECT 
                           COUNT(DISTINCT scan_date) as days_present,
                           COUNT(CASE WHEN scan_type = 'IN' THEN 1 END) as total_in,
                           COUNT(CASE WHEN scan_type = 'OUT' THEN 1 END) as total_out
                           FROM attendance_logs 
                           WHERE student_id = ? 
                           AND DATE_FORMAT(scan_time, '%Y-%m') = ?";
            $stmt3 = mysqli_prepare($connection, $stats_query);
            mysqli_stmt_bind_param($stmt3, "is", $student['id'], $current_month);
            mysqli_stmt_execute($stmt3);
            $stats_result = mysqli_stmt_get_result($stmt3);
            $stats = mysqli_fetch_assoc($stats_result);
            
            $search_result = [
                'student' => $student,
                'attendance_logs' => $attendance_logs,
                'stats' => $stats
            ];
        } else {
            $error_message = 'ไม่พบข้อมูลนักเรียน';
        }
    } else {
        $error_message = 'กรุณากรอกรหัสนักเรียน';
    }
}
?>

<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>ค้นหานักเรียน - ระบบสแกน RFID โรงเรียนเมืองมุกวิทยาคม</title>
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
    <!-- Header for Public Access -->
    <header class="bg-white shadow-sm border-b border-gray-200">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="flex items-center justify-between h-16">
                <div class="flex items-center">
                    <div class="flex items-center">
                        <i data-lucide="credit-card" class="w-8 h-8 text-blue-500 mr-3"></i>
                        <span class="text-xl font-bold text-gray-900">ระบบค้นหานักเรียน</span>
                    </div>
                </div>
                <div class="text-sm text-gray-500" id="currentTime">
                    <?php echo thai_datetime(); ?>
                </div>
            </div>
        </div>
    </header>

    <!-- Main Content -->
    <main class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8">
        <!-- Search Section -->
        <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-6 mb-8">
            <div class="text-center mb-6">
                <div class="w-16 h-16 bg-blue-500 rounded-full flex items-center justify-center mx-auto mb-4">
                    <i data-lucide="search" class="w-8 h-8 text-white"></i>
                </div>
                <h1 class="text-2xl font-bold text-gray-900 mb-2">ค้นหาข้อมูลนักเรียน</h1>
                <p class="text-gray-600">สำหรับผู้ปกครองและนักเรียน</p>
            </div>

            <form method="POST" class="max-w-md mx-auto">
                <div class="relative">
                    <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                        <i data-lucide="hash" class="w-5 h-5 text-gray-400"></i>
                    </div>
                    <input type="text" id="student_code" name="student_code" 
                           class="block w-full pl-10 pr-3 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent text-center text-lg"
                           placeholder="กรอกรหัสนักเรียน" 
                           value="<?php echo isset($_POST['student_code']) ? clean_input($_POST['student_code']) : ''; ?>" 
                           required autofocus>
                </div>
                
                <button type="submit" 
                        class="w-full mt-4 bg-blue-500 hover:bg-blue-600 text-white font-medium py-3 px-4 rounded-lg transition duration-200 flex items-center justify-center">
                    <i data-lucide="search" class="w-5 h-5 mr-2"></i>
                    ค้นหา
                </button>
            </form>

            <?php if ($error_message): ?>
            <div class="mt-6 bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded-lg">
                <div class="flex items-center justify-center">
                    <i data-lucide="alert-circle" class="w-5 h-5 mr-2"></i>
                    <?php echo $error_message; ?>
                </div>
            </div>
            <?php endif; ?>
        </div>

        <!-- Search Results -->
        <?php if ($search_result): ?>
        <div class="space-y-6">
            <!-- Student Info -->
            <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-6">
                <h2 class="text-lg font-semibold text-gray-900 mb-6">ข้อมูลนักเรียน</h2>
                
                <div class="flex flex-col md:flex-row items-center md:items-start space-y-4 md:space-y-0 md:space-x-6">
                    <div class="flex-shrink-0">
                        <?php if ($search_result['student']['photo'] && file_exists(UPLOAD_PATH . 'students/' . $search_result['student']['photo'])): ?>
                        <img src="<?php echo UPLOAD_PATH . 'students/' . $search_result['student']['photo']; ?>" 
                             alt="<?php echo $search_result['student']['name']; ?>" 
                             class="w-32 h-32 rounded-xl object-cover">
                        <?php else: ?>
                        <div class="w-32 h-32 bg-blue-500 rounded-xl flex items-center justify-center">
                            <i data-lucide="user" class="w-16 h-16 text-white"></i>
                        </div>
                        <?php endif; ?>
                    </div>
                    
                    <div class="flex-1 text-center md:text-left">
                        <h3 class="text-xl font-bold text-gray-900 mb-2"><?php echo $search_result['student']['name']; ?></h3>
                        
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4 text-sm">
                            <div class="bg-gray-50 rounded-lg p-3">
                                <div class="flex items-center">
                                    <i data-lucide="hash" class="w-4 h-4 text-gray-500 mr-2"></i>
                                    <span class="text-gray-600">รหัสนักเรียน:</span>
                                </div>
                                <p class="font-medium text-gray-900 mt-1"><?php echo $search_result['student']['student_code']; ?></p>
                            </div>
                            
                            <div class="bg-gray-50 rounded-lg p-3">
                                <div class="flex items-center">
                                    <i data-lucide="building" class="w-4 h-4 text-gray-500 mr-2"></i>
                                    <span class="text-gray-600">ระดับชั้น:</span>
                                </div>
                                <p class="font-medium text-gray-900 mt-1"><?php echo $search_result['student']['department_name']; ?></p>
                            </div>
                            
                            <div class="bg-gray-50 rounded-lg p-3">
                                <div class="flex items-center">
                                    <i data-lucide="calendar" class="w-4 h-4 text-gray-500 mr-2"></i>
                                    <span class="text-gray-600">ปีการศึกษา:</span>
                                </div>
                                <p class="font-medium text-gray-900 mt-1"><?php echo $search_result['student']['year_name']; ?></p>
                            </div>
                            
                            <div class="bg-gray-50 rounded-lg p-3">
                                <div class="flex items-center">
                                    <i data-lucide="user" class="w-4 h-4 text-gray-500 mr-2"></i>
                                    <span class="text-gray-600">ครูที่ปรึกษา:</span>
                                </div>
                                <p class="font-medium text-gray-900 mt-1"><?php echo $search_result['student']['teacher_name']; ?></p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Statistics -->
            <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-6">
                <h2 class="text-lg font-semibold text-gray-900 mb-6">สถิติเดือนนี้</h2>
                
                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                    <div class="bg-blue-50 rounded-lg p-4 text-center">
                        <div class="w-12 h-12 bg-blue-500 rounded-lg flex items-center justify-center mx-auto mb-3">
                            <i data-lucide="calendar-days" class="w-6 h-6 text-white"></i>
                        </div>
                        <p class="text-2xl font-bold text-blue-600"><?php echo $search_result['stats']['days_present']; ?></p>
                        <p class="text-sm text-blue-600">วันที่มาเรียน</p>
                    </div>
                    
                    <div class="bg-green-50 rounded-lg p-4 text-center">
                        <div class="w-12 h-12 bg-green-500 rounded-lg flex items-center justify-center mx-auto mb-3">
                            <i data-lucide="log-in" class="w-6 h-6 text-white"></i>
                        </div>
                        <p class="text-2xl font-bold text-green-600"><?php echo $search_result['stats']['total_in']; ?></p>
                        <p class="text-sm text-green-600">ครั้งที่เข้า</p>
                    </div>
                    
                    <div class="bg-red-50 rounded-lg p-4 text-center">
                        <div class="w-12 h-12 bg-red-500 rounded-lg flex items-center justify-center mx-auto mb-3">
                            <i data-lucide="log-out" class="w-6 h-6 text-white"></i>
                        </div>
                        <p class="text-2xl font-bold text-red-600"><?php echo $search_result['stats']['total_out']; ?></p>
                        <p class="text-sm text-red-600">ครั้งที่ออก</p>
                    </div>
                </div>
            </div>

            <!-- Recent Activity -->
            <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-6">
                <h2 class="text-lg font-semibold text-gray-900 mb-6">กิจกรรมล่าสุด</h2>
                
                <?php if (!empty($search_result['attendance_logs'])): ?>
                <div class="space-y-3">
                    <?php foreach ($search_result['attendance_logs'] as $log): ?>
                    <div class="flex items-center justify-between p-4 bg-gray-50 rounded-lg">
                        <div class="flex items-center">
                            <div class="w-10 h-10 bg-<?php echo $log['scan_type'] == 'IN' ? 'green' : 'red'; ?>-500 rounded-full flex items-center justify-center">
                                <i data-lucide="<?php echo $log['scan_type'] == 'IN' ? 'log-in' : 'log-out'; ?>" class="w-5 h-5 text-white"></i>
                            </div>
                            <div class="ml-4">
                                <p class="font-medium text-gray-900">
                                    <?php echo $log['scan_type'] == 'IN' ? 'เข้าโรงเรียน' : 'ออกจากโรงเรียน'; ?>
                                </p>
                                <p class="text-sm text-gray-600"><?php echo thai_date(strtotime($log['scan_date'])); ?></p>
                            </div>
                        </div>
                        <div class="text-right">
                            <p class="font-medium text-gray-900"><?php echo thai_time(strtotime($log['scan_time'])); ?></p>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
                <?php else: ?>
                <div class="text-center py-8">
                    <i data-lucide="inbox" class="w-12 h-12 text-gray-400 mx-auto mb-4"></i>
                    <p class="text-gray-500">ยังไม่มีประวัติการเข้าออก</p>
                </div>
                <?php endif; ?>
            </div>
        </div>
        <?php endif; ?>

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
    </script>
</body>
</html>