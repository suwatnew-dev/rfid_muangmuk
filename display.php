<?php
require_once 'config.php';

// ดึงข้อมูลการเข้าออกล่าสุดของวันนี้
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
    <title>หน้าจอแสดงผล - ระบบเข้าออกโรงเรียนเมืองมุกวิทยาคม</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Prompt:wght@300;400;500;600;700;800;900&display=swap" rel="stylesheet">
    <script src="https://unpkg.com/lucide@latest/dist/umd/lucide.js"></script>
    <style>
        body { 
            font-family: 'Prompt', sans-serif; 
            overflow: hidden;
        }
        .scroll-animation {
            animation: slideUp 0.5s ease-out;
        }
        @keyframes slideUp {
            from { transform: translateY(100px); opacity: 0; }
            to { transform: translateY(0); opacity: 1; }
        }
        .status-in {
            background: linear-gradient(135deg, #10b981, #059669);
            box-shadow: 0 4px 20px rgba(16, 185, 129, 0.3);
        }
        .status-out {
            background: linear-gradient(135deg, #ef4444, #dc2626);
            box-shadow: 0 4px 20px rgba(239, 68, 68, 0.3);
        }
        .row-item {
            background: linear-gradient(135deg, rgba(255,255,255,0.95), rgba(255,255,255,0.85));
            backdrop-filter: blur(10px);
            border: 1px solid rgba(255,255,255,0.2);
        }
    </style>
</head>
<body class="bg-gradient-to-br from-blue-600 via-purple-600 to-indigo-800 min-h-screen">
    <!-- Header -->
    <div class="bg-white/10 backdrop-blur-md border-b border-white/20 py-4">
        <div class="max-w-full mx-auto px-8">
            <div class="flex items-center justify-between">
                <div class="flex items-center">
                    <div class="w-16 h-16 bg-white/20 rounded-2xl flex items-center justify-center mr-6">
                        <i data-lucide="monitor" class="w-8 h-8 text-white"></i>
                    </div>
                    <div>
                        <h1 class="text-3xl font-bold text-white">หน้าจอแสดงผลการเข้าออก</h1>
                        <p class="text-white/70 text-lg">ระบบสแกน RFID โรงเรียนเมืองมุกวิทยาคม</p>
                    </div>
                </div>
                <div class="text-right">
                    <div class="text-2xl font-bold text-white" id="currentTime">
                        <?php echo thai_datetime(); ?>
                    </div>
                    <div class="text-lg text-white/80">
                        <?php echo thai_date(); ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Main Display -->
    <div class="h-[calc(100vh-120px)] overflow-hidden p-4">
        <div class="grid grid-rows-10 gap-3 h-full" id="displayGrid">
            <?php 
            $scans = [];
            while ($scan = mysqli_fetch_assoc($recent_scans)) {
                $scans[] = $scan;
            }
            
            // เติมแถวเปล่าให้ครบ 10 แถว
            for ($i = 0; $i < 10; $i++): 
                $scan = isset($scans[$i]) ? $scans[$i] : null;
            ?>
            <div class="row-item rounded-2xl shadow-xl flex items-center px-8 py-4 <?php echo $scan ? 'scroll-animation' : ''; ?>">
                <?php if ($scan): ?>
                <!-- รูปภาพ -->
                <div class="flex-shrink-0 mr-8">
                    <?php if ($scan['photo'] && file_exists(UPLOAD_PATH . 'students/' . $scan['photo'])): ?>
                    <img src="<?php echo UPLOAD_PATH . 'students/' . $scan['photo']; ?>" 
                         alt="<?php echo $scan['student_name']; ?>" 
                         class="w-20 h-20 rounded-2xl object-cover border-4 border-white shadow-lg">
                    <?php else: ?>
                    <div class="w-20 h-20 bg-gray-400 rounded-2xl flex items-center justify-center border-4 border-white shadow-lg">
                        <i data-lucide="user" class="w-10 h-10 text-white"></i>
                    </div>
                    <?php endif; ?>
                </div>

                <!-- รหัสนักเรียน -->
                <div class="flex-shrink-0 w-48 mr-8">
                    <div class="text-sm text-gray-500 font-medium">รหัสนักเรียน</div>
                    <div class="text-2xl font-bold text-gray-900"><?php echo $scan['student_code']; ?></div>
                </div>

                <!-- ชื่อ-สกุล -->
                <div class="flex-1 mr-8">
                    <div class="text-sm text-gray-500 font-medium">ชื่อ-สกุล</div>
                    <div class="text-2xl font-bold text-gray-900"><?php echo $scan['student_name']; ?></div>
                </div>

                <!-- ระดับชั้น -->
                <div class="flex-shrink-0 w-64 mr-8">
                    <div class="text-sm text-gray-500 font-medium">ระดับชั้น</div>
                    <div class="text-xl font-semibold text-gray-800"><?php echo $scan['department_name']; ?></div>
                </div>

                <!-- เวลา -->
                <div class="flex-shrink-0 w-48 mr-8">
                    <!-- <div class="text-sm text-gray-500 font-medium">เวลา</div> -->
                    <div class="text-2xl font-bold text-gray-900"><?php echo thai_time(strtotime($scan['scan_time'])); ?></div>
                    <div class="text-sm text-gray-600"><?php echo thai_date(strtotime($scan['scan_time'])); ?></div>
                </div>

                <!-- สถานะ -->
                <div class="flex-shrink-0">
                    <div class="<?php echo $scan['scan_type'] == 'IN' ? 'status-in' : 'status-out'; ?> text-white px-6 py-3 rounded-xl flex items-center">
                        <i data-lucide="<?php echo $scan['scan_type'] == 'IN' ? 'log-in' : 'log-out'; ?>" class="w-6 h-6 mr-3"></i>
                        <span class="text-2xl font-bold">
                            <?php echo $scan['scan_type'] == 'IN' ? 'เข้า' : 'ออก'; ?>
                        </span>
                    </div>
                </div>
                <?php else: ?>
                <!-- แถวเปล่า -->
                <div class="flex items-center justify-center w-full h-full">
                    <div class="text-center">
                        <i data-lucide="minus" class="w-8 h-8 text-gray-300 mx-auto mb-2"></i>
                        <div class="text-gray-400 text-lg">ว่าง</div>
                    </div>
                </div>
                <?php endif; ?>
            </div>
            <?php endfor; ?>
        </div>
    </div>

    <!-- Footer -->
    <div class="fixed bottom-0 left-0 right-0 bg-white/10 backdrop-blur-md border-t border-white/20 py-2">
        <div class="text-center text-white/80">
            <p class="text-sm">อัปเดตข้อมูลแบบ Realtime ทุก 10 วินาที • แสดงผล 10 รายการล่าสุดของวันนี้</p>
        </div>
    </div>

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

        // Auto-refresh page every 10 seconds for real-time updates
        setInterval(function() {
            window.location.reload();
        }, 10000);

        // Add animation to new entries
        function animateNewEntries() {
            const rows = document.querySelectorAll('.scroll-animation');
            rows.forEach((row, index) => {
                row.style.animationDelay = `${index * 0.1}s`;
            });
        }

        // Initialize animations
        animateNewEntries();

        // Prevent context menu and selection for kiosk mode
        document.addEventListener('contextmenu', function(e) {
            e.preventDefault();
        });

        document.addEventListener('selectstart', function(e) {
            e.preventDefault();
        });

        // Disable keyboard shortcuts
        document.addEventListener('keydown', function(e) {
            // Disable F12, Ctrl+Shift+I, Ctrl+U, etc.
            if (e.key === 'F12' || 
                (e.ctrlKey && e.shiftKey && e.key === 'I') ||
                (e.ctrlKey && e.key === 'u') ||
                (e.ctrlKey && e.key === 'r') ||
                e.key === 'F5') {
                e.preventDefault();
            }
        });
    </script>
</body>
</html>