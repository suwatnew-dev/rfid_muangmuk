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


// --- 2. ค้นหาและกรองข้อมูล (สำหรับแสดงผลในตาราง) ---
$search = isset($_GET['search']) ? clean_input($_GET['search']) : '';
$dept_id = isset($_GET['dept_id']) ? intval($_GET['dept_id']) : 0; 

$where = "WHERE s.is_active = 1";
if ($search) {
    $where .= " AND (s.student_code LIKE '%$search%' OR s.name LIKE '%$search%')";
}
if ($dept_id > 0) {
    $where .= " AND s.department_id = $dept_id";
}

// Query หลัก
$query = "SELECT s.*, d.department_name 
          FROM students s 
          JOIN departments d ON s.department_id = d.id 
          $where 
          ORDER BY d.department_name ASC, s.student_code ASC"; 
$students = mysqli_query($connection, $query);

// --- 3. ดึงข้อมูลทั้งหมดเพื่อเตรียมทำ Bulk Download (JS จะนำไปใช้) ---
$all_students_query = "SELECT s.student_code, s.name, d.department_name, s.department_id 
                       FROM students s 
                       JOIN departments d ON s.department_id = d.id 
                       WHERE s.is_active = 1 
                       ORDER BY d.department_name ASC, s.student_code ASC";
$all_students_res = mysqli_query($connection, $all_students_query);
$all_students_data = [];
while($row = mysqli_fetch_assoc($all_students_res)) {
    $all_students_data[] = $row;
}

// Query สำหรับ Dropdown ห้องเรียน
$dept_query = "SELECT * FROM departments ORDER BY department_name ASC";
$departments = mysqli_query($connection, $dept_query);
$departments_for_modal = []; 
while($row = mysqli_fetch_assoc($departments)) {
    $departments_for_modal[] = $row;
}
?>

<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>จัดการ QR Code - ระบบเข้าออกโรงเรียน</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Prompt:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <script src="https://unpkg.com/lucide@latest/dist/umd/lucide.js"></script>
    
    <!-- Libraries -->
    <script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf/2.5.1/jspdf.umd.min.js"></script>
    <script src="https://html2canvas.hertzen.com/dist/html2canvas.min.js"></script>
    <!-- เพิ่ม JSZip และ FileSaver สำหรับ Bulk Download -->
    <script src="https://cdnjs.cloudflare.com/ajax/libs/jszip/3.10.1/jszip.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/FileSaver.js/2.0.5/FileSaver.min.js"></script>

    <style>
        body { font-family: 'Prompt', sans-serif; }
        @media print {
            body * { visibility: hidden; }
            #printArea, #printArea * { visibility: visible; }
            #printArea { position: absolute; left: 0; top: 0; width: 100%; }
            .no-print { display: none !important; }
        }
        .card-preview {
            background-image: linear-gradient(135deg, #ffffff 0%, #f3f4f6 100%);
            border: 2px solid #e5e7eb;
        }
        /* Sticky Column Right - ไม่ได้ใช้แล้วแต่เก็บไว้เผื่อ */
        .sticky-col {
            position: sticky;
            top: 240px; 
            height: fit-content;
        }
        /* Hidden Generator Card Style - For High Quality Export */
        #generatorCard {
            width: 350px;
            height: 525px;
            background: white;
            padding: 2rem;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: space-between;
            text-align: center;
            position: relative;
            overflow: hidden;
            font-family: 'Prompt', sans-serif;
            border: 1px solid #ddd;
        }
        #generatorCard h4 { font-size: 1.25rem; font-weight: bold; color: #1f2937; }
        #generatorCard p { font-size: 0.875rem; color: #6b7280; }
        #generatorCard h2 { 
            font-size: 1.5rem; 
            font-weight: bold; 
            color: #1e3a8a; 
            margin-bottom: 0.25rem; 
            line-height: 1.2;
            word-wrap: break-word; /* ให้ตัดคำ */
            white-space: normal; /* ให้ขึ้นบรรทัดใหม่ */
            padding: 0 10px;
        }
        #generatorCard .code-text { font-family: monospace; font-size: 1.1rem; background-color: #f3f4f6; padding: 0.25rem 0.75rem; border-radius: 0.25rem; border: 1px solid #e5e7eb; color: #374151; }
        #generatorCard .dept-badge { background-color: #dbeafe; color: #1e40af; font-size: 0.85rem; padding: 0.25rem 0.75rem; border-radius: 9999px; font-weight: 600; margin-top: 0.5rem; display: inline-block; }
    </style>
</head>
<body class="bg-gray-50 min-h-screen">
    
    <!-- Sidebar -->
    <div class="fixed inset-y-0 left-0 z-50 w-64 bg-white shadow-lg transform -translate-x-full lg:translate-x-0 transition-transform duration-200 ease-in-out no-print" id="sidebar">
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
            <a href="index.php" class="flex items-center px-6 py-3 text-gray-600 hover:bg-gray-50 hover:text-gray-900"><i data-lucide="home" class="w-5 h-5 mr-3"></i>หน้าแรก</a>
            <a href="scan.php" class="flex items-center px-6 py-3 text-gray-600 hover:bg-gray-50 hover:text-gray-900"><i data-lucide="scan" class="w-5 h-5 mr-3"></i>สแกน RFID</a>
            <a href="scan_qr.php" class="flex items-center px-6 py-3 text-gray-600 hover:bg-gray-50 hover:text-gray-900"><i data-lucide="qr-code" class="w-5 h-5 mr-3"></i>สแกน QR Code</a>
            <a href="search.php" class="flex items-center px-6 py-3 text-gray-600 hover:bg-gray-50 hover:text-gray-900"><i data-lucide="search" class="w-5 h-5 mr-3"></i>ค้นหานักเรียน</a>
            
            <?php 
            // แก้ไข: ตรวจสอบทั้ง admin และ super_admin
            if ($_SESSION['user_role'] == 'admin' || $_SESSION['user_role'] == 'super_admin'): 
            ?>
            <div class="px-4 mt-8 mb-4"><p class="text-xs font-semibold text-gray-400 uppercase tracking-wide">จัดการระบบ</p></div>
            <a href="manage_years.php" class="flex items-center px-6 py-3 text-gray-600 hover:bg-gray-50 hover:text-gray-900"><i data-lucide="calendar" class="w-5 h-5 mr-3"></i>จัดการปีการศึกษา</a>
            <a href="manage_departments.php" class="flex items-center px-6 py-3 text-gray-600 hover:bg-gray-50 hover:text-gray-900"><i data-lucide="building" class="w-5 h-5 mr-3"></i>จัดการระดับชั้น</a>
            <a href="manage_teachers.php" class="flex items-center px-6 py-3 text-gray-600 hover:bg-gray-50 hover:text-gray-900"><i data-lucide="users" class="w-5 h-5 mr-3"></i>จัดการครู</a>
            <a href="manage_students.php" class="flex items-center px-6 py-3 text-gray-600 hover:bg-gray-50 hover:text-gray-900"><i data-lucide="user-check" class="w-5 h-5 mr-3"></i>จัดการนักเรียน</a>
            <a href="manage_qr.php" class="flex items-center px-6 py-3 text-blue-600 bg-blue-50 border-r-4 border-blue-600"><i data-lucide="qr-code" class="w-5 h-5 mr-3"></i>จัดการ QR Code</a>
            <a href="manage_admins.php" class="flex items-center px-6 py-3 text-gray-600 hover:bg-gray-50 hover:text-gray-900"><i data-lucide="shield" class="w-5 h-5 mr-3"></i>จัดการแอดมิน</a>
            <?php else: ?>
            <div class="px-4 mt-8 mb-4"><p class="text-xs font-semibold text-gray-400 uppercase tracking-wide">จัดการข้อมูล</p></div>
            <a href="my_students.php" class="flex items-center px-6 py-3 text-gray-600 hover:bg-gray-50 hover:text-gray-900"><i data-lucide="user-check" class="w-5 h-5 mr-3"></i>นักเรียนของฉัน</a>
            <?php endif; ?>
            
            <div class="px-4 mt-8 mb-4"><p class="text-xs font-semibold text-gray-400 uppercase tracking-wide">รายงาน</p></div>
            <a href="reports.php" class="flex items-center px-6 py-3 text-gray-600 hover:bg-gray-50 hover:text-gray-900"><i data-lucide="bar-chart-3" class="w-5 h-5 mr-3"></i>รายงานต่างๆ</a>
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
    <div class="lg:ml-64 w-auto transition-all duration-200">
        <header class="bg-white shadow-sm border-b no-print sticky top-0 z-30 w-full">
            <div class="px-6 py-4 w-full"> 
                <div class="flex items-center justify-between">
                    <div class="flex items-center">
                        <button class="lg:hidden text-gray-500 hover:text-gray-700 mr-4" onclick="toggleSidebar()"><i data-lucide="menu" class="w-6 h-6"></i></button>
                        <i data-lucide="qr-code" class="w-8 h-8 text-blue-600 mr-3"></i>
                        <div>
                            <h1 class="text-xl font-bold text-gray-900">จัดการ QR Code</h1>
                            <p class="text-sm text-gray-500">สร้างและพิมพ์บัตรประจำตัวนักเรียน</p>
                        </div>
                    </div>
                    <div class="flex space-x-2">
                        <button onclick="openBulkDownloadModal()" class="flex items-center px-4 py-2 bg-green-600 text-white rounded-lg hover:bg-green-700 transition shadow-sm whitespace-nowrap">
                            <i data-lucide="download" class="w-4 h-4 mr-2"></i> ดาวน์โหลดชุด
                        </button>
                    </div>
                </div>
            </div>
        </header>

        <div class="p-6 w-full">
            <div class="w-full">
                <!-- Filter Section -->
                <div class="bg-white rounded-xl shadow-sm p-6 mb-8 no-print border border-gray-100 sticky top-[65px] z-20">
                    <form method="GET" class="flex flex-col lg:flex-row gap-4 items-end">
                        <div class="w-full lg:w-1/4">
                            <label class="block text-sm font-medium text-gray-700 mb-1">เลือกห้องเรียน</label>
                            <div class="relative">
                                <select name="dept_id" onchange="this.form.submit()" class="block w-full border-gray-300 rounded-lg focus:ring-blue-500 focus:border-blue-500 py-2 pl-3 pr-8 border appearance-none">
                                    <option value="0">ทั้งหมด</option>
                                    <?php foreach ($departments_for_modal as $dept): ?>
                                    <option value="<?php echo $dept['id']; ?>" <?php echo $dept_id == $dept['id'] ? 'selected' : ''; ?>>
                                        <?php echo $dept['department_name']; ?>
                                    </option>
                                    <?php endforeach; ?>
                                </select>
                                <div class="pointer-events-none absolute inset-y-0 right-0 flex items-center px-2 text-gray-700"><i data-lucide="chevron-down" class="w-4 h-4"></i></div>
                            </div>
                        </div>
                        <div class="flex-1 w-full lg:w-auto">
                            <label class="block text-sm font-medium text-gray-700 mb-1">ค้นหา</label>
                            <div class="relative">
                                <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none"><i data-lucide="search" class="w-5 h-5 text-gray-400"></i></div>
                                <input type="text" name="search" value="<?php echo $search; ?>" class="block w-full pl-10 pr-3 py-2 border border-gray-300 rounded-lg focus:ring-blue-500 focus:border-blue-500" placeholder="ชื่อ หรือ รหัสนักเรียน...">
                            </div>
                        </div>
                        <div class="w-full lg:w-auto">
                            <button type="submit" class="w-full bg-blue-600 text-white px-6 py-2 rounded-lg hover:bg-blue-700 font-medium transition flex justify-center items-center shadow-sm whitespace-nowrap">
                                <i data-lucide="filter" class="w-4 h-4 mr-2"></i> กรองข้อมูล
                            </button>
                        </div>
                    </form>
                </div>

                <!-- ปรับ Layout: ลบ Grid ออก เพื่อให้ตารางเต็มหน้าจอ และลบส่วน Preview ด้านขวาออก -->
                <div class="w-full no-print">
                    <div class="bg-white rounded-xl shadow-sm overflow-hidden border border-gray-100">
                        <div class="px-6 py-4 border-b border-gray-100 flex justify-between items-center bg-gray-50/50">
                            <h2 class="font-bold text-gray-800">รายชื่อนักเรียน</h2>
                            <span class="text-sm text-gray-500">แสดง <?php echo mysqli_num_rows($students); ?> รายการ</span>
                        </div>
                        <div class="overflow-x-auto">
                            <table class="min-w-full divide-y divide-gray-200">
                                <thead class="bg-gray-50">
                                    <tr>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider w-24">รหัส</th>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">ชื่อ-สกุล</th>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider w-32">ห้อง</th>
                                        <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider w-32">จัดการ</th>
                                    </tr>
                                </thead>
                                <tbody class="bg-white divide-y divide-gray-200">
                                    <?php if (mysqli_num_rows($students) > 0): ?>
                                        <?php while ($row = mysqli_fetch_assoc($students)): ?>
                                        <tr class="hover:bg-gray-50 transition-colors">
                                            <td class="px-6 py-4 whitespace-nowrap text-sm font-medium text-blue-600"><?php echo $row['student_code']; ?></td>
                                            <td class="px-6 py-4 text-sm text-gray-700 font-medium"><?php echo $row['name']; ?></td>
                                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                                                <span class="bg-gray-100 text-gray-600 px-2 py-1 rounded text-xs"><?php echo $row['department_name']; ?></span>
                                            </td>
                                            <td class="px-6 py-4 whitespace-nowrap text-right text-sm font-medium space-x-2">
                                                <button onclick="previewQR('<?php echo $row['student_code']; ?>', '<?php echo $row['name']; ?>', '<?php echo $row['department_name']; ?>')" 
                                                        class="text-blue-600 hover:text-blue-900 bg-blue-50 hover:bg-blue-100 px-3 py-1.5 rounded-md transition text-xs font-bold inline-flex items-center">
                                                    <i data-lucide="eye" class="w-3 h-3 mr-1"></i> ดูตัวอย่างบัตร
                                                </button>
                                            </td>
                                        </tr>
                                        <?php endwhile; ?>
                                    <?php else: ?>
                                        <tr><td colspan="4" class="px-6 py-10 text-center text-gray-500">ไม่พบข้อมูลนักเรียน</td></tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

            </div>
        </div>
    </div>

    <!-- Preview Modal (เพิ่มใหม่: สำหรับแสดงบัตรแบบป๊อปอัพ) -->
    <div id="previewModal" class="fixed inset-0 z-50 bg-black bg-opacity-60 hidden flex items-center justify-center p-4 backdrop-blur-sm" onclick="if(event.target === this) closePreviewModal()">
        <div class="bg-white rounded-xl shadow-2xl w-full max-w-lg p-6 relative transform transition-all scale-100">
            
            <!-- Close Button -->
            <button onclick="closePreviewModal()" class="absolute top-4 right-4 text-gray-400 hover:text-gray-600 bg-gray-100 hover:bg-gray-200 rounded-full p-1 transition">
                <i data-lucide="x" class="w-6 h-6"></i>
            </button>
            
            <h3 class="font-bold text-gray-900 mb-6 text-xl text-center flex items-center justify-center">
                <i data-lucide="credit-card" class="w-6 h-6 mr-2 text-blue-600"></i>
                ตัวอย่างบัตรนักเรียน
            </h3>

            <!-- Card Display Area -->
            <div class="flex justify-center mb-6">
                <div id="cardContent" class="w-[280px] h-[420px] card-preview rounded-xl p-6 flex flex-col items-center justify-between text-center relative overflow-hidden shadow-lg bg-white">
                    <div class="absolute top-0 left-0 w-full h-3 bg-blue-600"></div>
                    <div class="absolute bottom-0 left-0 w-full h-3 bg-blue-600"></div>
                    <div class="mt-4 w-full">
                        <h4 class="text-lg font-bold text-gray-800">บัตรประจำตัวนักเรียน</h4>
                        <p class="text-xs text-gray-500">โรงเรียนเมืองมุกวิทยาคม</p>
                        <div class="w-16 h-1 bg-blue-100 mx-auto mt-2 rounded-full"></div>
                    </div>
                    <div class="bg-white p-3 rounded-xl border border-gray-100 shadow-inner">
                        <div id="qrcode"></div>
                    </div>
                    <div class="mb-4 w-full px-4">
                        <h2 id="cardName" class="text-lg font-bold text-blue-900 mb-1 leading-tight break-words whitespace-normal">ชื่อ นักเรียน</h2>
                        <p id="cardCode" class="text-gray-600 font-mono text-base bg-gray-50 inline-block px-3 py-0.5 rounded border border-gray-200">STD-00000</p>
                        <div class="mt-2">
                            <span id="cardDept" class="inline-block bg-blue-100 text-blue-800 text-xs px-2 py-1 rounded-full font-semibold">ชั้นเรียน</span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Action Buttons -->
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                <button onclick="downloadOnlyQR()" class="bg-indigo-600 text-white font-medium py-2 px-3 rounded-lg flex items-center justify-center hover:bg-indigo-700 transition text-sm">
                    <i data-lucide="qr-code" class="w-4 h-4 mr-2"></i> โหลด QR
                </button>
                <button onclick="downloadCurrentCard('png')" class="bg-green-600 text-white font-medium py-2 px-3 rounded-lg flex items-center justify-center hover:bg-green-700 transition text-sm">
                    <i data-lucide="image" class="w-4 h-4 mr-2"></i> โหลด PNG
                </button>
                <button onclick="downloadCurrentCard('pdf')" class="bg-red-600 text-white font-medium py-2 px-3 rounded-lg flex items-center justify-center hover:bg-red-700 transition text-sm">
                    <i data-lucide="file-text" class="w-4 h-4 mr-2"></i> โหลด PDF
                </button>
            </div>
        </div>
    </div>

    <!-- Hidden Template (สำหรับ Generate คุณภาพสูง) -->
    <div style="position: fixed; left: -9999px; top: 0;">
        <div id="generatorCard">
            <div style="position:absolute; top:0; left:0; width:100%; height:12px; background:#2563EB;"></div>
            <div style="position:absolute; bottom:0; left:0; width:100%; height:12px; background:#2563EB;"></div>
            <div style="width:100%; margin-top:1.5rem;">
                <h4>บัตรประจำตัวนักเรียน</h4>
                <p>โรงเรียนเมืองมุกวิทยาคม</p>
                <div style="width:64px; height:4px; background:#DBEAFE; margin:0.5rem auto; border-radius:999px;"></div>
            </div>
            <div style="background:white; padding:1rem; border-radius:1rem; border:1px solid #E5E7EB; box-shadow: inset 0 2px 4px 0 rgba(0, 0, 0, 0.06);">
                <div id="genQrcode"></div>
            </div>
            <div style="width:100%; margin-bottom:1rem; padding: 0 10px;">
                <h2 id="genName">ชื่อ นักเรียน</h2>
                <span id="genCode" class="code-text">STD-00000</span>
                <br>
                <span id="genDept" class="dept-badge">ชั้นเรียน</span>
            </div>
        </div>
    </div>

    <!-- Bulk Download Modal -->
    <div id="bulkModal" class="fixed inset-0 z-50 bg-black bg-opacity-50 hidden" id="sidebarOverlay" onclick="toggleSidebar()"></div>
    
    <!-- Real Bulk Modal Content -->
    <div id="bulkModalContent" class="fixed inset-0 bg-black/50 z-[60] hidden flex items-center justify-center p-4 backdrop-blur-sm">
        <div class="bg-white rounded-2xl shadow-xl w-full max-w-md overflow-hidden transform transition-all">
            <div class="px-6 py-4 border-b border-gray-100 bg-gray-50 flex justify-between items-center">
                <h3 class="text-lg font-bold text-gray-800 flex items-center"><i data-lucide="layers" class="w-5 h-5 mr-2 text-blue-600"></i> ดาวน์โหลดเป็นชุด</h3>
                <button onclick="closeBulkModal()" class="text-gray-400 hover:text-gray-600" id="closeModalBtn"><i data-lucide="x" class="w-5 h-5"></i></button>
            </div>
            
            <div class="p-6 space-y-4" id="bulkConfigStep">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-2">เลือกกลุ่มเป้าหมาย</label>
                    <select id="bulkScope" class="w-full border-gray-300 rounded-lg focus:ring-blue-500 focus:border-blue-500 px-3 py-2 border">
                        <option value="all">นักเรียนทั้งหมด</option>
                        <option value="dept">เลือกตามห้องเรียน</option>
                    </select>
                </div>
                <div id="deptSelectGroup" class="hidden">
                    <label class="block text-sm font-medium text-gray-700 mb-2">เลือกห้องเรียน</label>
                    <select id="bulkDept" class="w-full border-gray-300 rounded-lg focus:ring-blue-500 focus:border-blue-500 px-3 py-2 border">
                        <?php foreach ($departments_for_modal as $dept): ?>
                            <option value="<?php echo $dept['id']; ?>"><?php echo $dept['department_name']; ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-2">รูปแบบไฟล์</label>
                    <div class="grid grid-cols-3 gap-3">
                        <button onclick="selectFormat('qr-only')" id="fmt-qr-only" class="fmt-btn border-2 border-indigo-600 bg-indigo-50 text-indigo-700 rounded-lg py-2 font-medium flex flex-col items-center justify-center transition">
                            <i data-lucide="qr-code" class="w-4 h-4 mb-1"></i>
                            <span class="text-xs">เฉพาะ QR</span>
                        </button>
                        <button onclick="selectFormat('png')" id="fmt-png" class="fmt-btn border border-gray-200 text-gray-600 rounded-lg py-2 font-medium flex flex-col items-center justify-center transition">
                            <i data-lucide="image" class="w-4 h-4 mb-1"></i>
                            <span class="text-xs">บัตร PNG</span>
                        </button>
                        <button onclick="selectFormat('pdf')" id="fmt-pdf" class="fmt-btn border border-gray-200 text-gray-600 rounded-lg py-2 font-medium flex flex-col items-center justify-center transition">
                            <i data-lucide="file-text" class="w-4 h-4 mb-1"></i>
                            <span class="text-xs">รวมเล่ม PDF</span>
                        </button>
                    </div>
                    <input type="hidden" id="selectedFormat" value="qr-only">
                </div>
                <div class="bg-blue-50 text-blue-800 text-xs p-3 rounded-lg flex items-start"><i data-lucide="info" class="w-4 h-4 mr-2 flex-shrink-0 mt-0.5"></i><span>ข้อมูลทั้งหมด <b><?php echo count($all_students_data); ?></b> คน จะถูกประมวลผลบน Browser ของคุณ</span></div>
            </div>

            <div class="p-6 space-y-4 hidden" id="bulkProgressStep">
                <div class="text-center">
                    <div class="w-16 h-16 border-4 border-blue-100 border-t-blue-600 rounded-full animate-spin mx-auto mb-4"></div>
                    <h4 class="font-bold text-gray-900 text-lg mb-1">กำลังสร้างไฟล์...</h4>
                    <p class="text-sm text-gray-500" id="progressText">กรุณารอสักครู่ (0/0)</p>
                </div>
                <div class="w-full bg-gray-200 rounded-full h-2.5"><div class="bg-blue-600 h-2.5 rounded-full" style="width: 0%" id="progressBar"></div></div>
                <p class="text-xs text-red-500 text-center mt-2">ห้ามปิดหน้าต่างนี้จนกว่าจะเสร็จสิ้น</p>
            </div>

            <div class="px-6 py-4 bg-gray-50 text-right" id="bulkFooter">
                <button onclick="closeBulkModal()" class="px-4 py-2 text-gray-600 hover:text-gray-800 mr-2 font-medium">ยกเลิก</button>
                <button onclick="processBulkDownload()" class="px-6 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700 font-medium shadow-sm">เริ่มดาวน์โหลด</button>
            </div>
        </div>
    </div>

    <!-- Mobile Sidebar Overlay -->
    <div class="fixed inset-0 z-40 bg-black bg-opacity-50 hidden" id="sidebarOverlay" onclick="toggleSidebar()"></div>

    <script>
        lucide.createIcons();

        function toggleSidebar() {
            const sidebar = document.getElementById('sidebar');
            const overlay = document.getElementById('sidebarOverlay');
            sidebar.classList.toggle('-translate-x-full');
            overlay.classList.toggle('hidden');
        }

        const allStudents = <?php echo json_encode($all_students_data); ?>;

        function previewQR(code, name, dept) {
            document.getElementById('cardName').textContent = name;
            document.getElementById('cardCode').textContent = code;
            document.getElementById('cardDept').textContent = dept;
            document.getElementById('qrcode').innerHTML = "";
            
            new QRCode(document.getElementById("qrcode"), {
                text: code, width: 160, height: 160,
                colorDark : "#000000", colorLight : "#ffffff",
                correctLevel : QRCode.CorrectLevel.H
            });
            
            // เปิด Modal แทนการแสดงด้านข้าง
            document.getElementById('previewModal').classList.remove('hidden');
        }

        // ฟังก์ชันปิด Preview Modal
        function closePreviewModal() {
            document.getElementById('previewModal').classList.add('hidden');
        }

        // ฟังก์ชันใหม่: ดาวน์โหลดเฉพาะ QR Code (1:1 Aspect Ratio)
        function downloadOnlyQR() {
            const name = document.getElementById('cardName').textContent;
            const code = document.getElementById('cardCode').textContent;
            const qrCanvas = document.querySelector("#qrcode canvas");
            const qrImg = document.querySelector("#qrcode img");

            let dataUrl = "";
            if (qrCanvas) {
                dataUrl = qrCanvas.toDataURL("image/png");
            } else if (qrImg) {
                dataUrl = qrImg.src;
            }

            if (dataUrl) {
                const link = document.createElement('a');
                link.download = `${code} ${name}.png`; 
                link.href = dataUrl;
                link.click();
            } else {
                alert("ไม่พบ QR Code กรุณาลองใหม่อีกครั้ง");
            }
        }

        async function downloadCurrentCard(type) {
            const card = document.getElementById('cardContent');
            const name = document.getElementById('cardName').textContent;
            const options = { scale: 4, useCORS: true };

            if(type === 'png') {
                html2canvas(card, options).then(canvas => {
                    const link = document.createElement('a');
                    link.download = `Card_${name}.png`;
                    link.href = canvas.toDataURL();
                    link.click();
                });
            } else if (type === 'pdf') {
                const { jsPDF } = window.jspdf;
                const doc = new jsPDF('p', 'mm', 'a4');
                const canvas = await html2canvas(card, options);
                const imgData = canvas.toDataURL('image/png');
                const imgProps = doc.getImageProperties(imgData);
                const pdfWidth = doc.internal.pageSize.getWidth();
                const pdfHeight = (imgProps.height * 70) / imgProps.width; 
                doc.addImage(imgData, 'PNG', (pdfWidth - 70) / 2, 20, 70, pdfHeight);
                doc.save(`Card_${name}.pdf`);
            }
        }

        const bulkModal = document.getElementById('bulkModalContent');
        const bulkScope = document.getElementById('bulkScope');
        const deptSelectGroup = document.getElementById('deptSelectGroup');

        function openBulkDownloadModal() {
            bulkModal.classList.remove('hidden');
            document.getElementById('bulkConfigStep').classList.remove('hidden');
            document.getElementById('bulkFooter').classList.remove('hidden');
            document.getElementById('bulkProgressStep').classList.add('hidden');
            document.getElementById('closeModalBtn').disabled = false;
        }

        function closeBulkModal() {
            bulkModal.classList.add('hidden');
        }

        bulkScope.addEventListener('change', function() {
            if(this.value === 'dept') {
                deptSelectGroup.classList.remove('hidden');
            } else {
                deptSelectGroup.classList.add('hidden');
            }
        });

        function selectFormat(fmt) {
            document.getElementById('selectedFormat').value = fmt;
            document.querySelectorAll('.fmt-btn').forEach(btn => {
                // Reset styles
                btn.classList.remove('border-indigo-600', 'bg-indigo-50', 'text-indigo-700', 'border-blue-600', 'bg-blue-50', 'text-blue-700');
                btn.classList.add('border-gray-200', 'text-gray-600');
            });
            const activeBtn = document.getElementById('fmt-' + fmt);
            activeBtn.classList.remove('border-gray-200', 'text-gray-600');
            // Use different color for emphasis
            if (fmt === 'qr-only') {
                activeBtn.classList.add('border-indigo-600', 'bg-indigo-50', 'text-indigo-700');
            } else {
                activeBtn.classList.add('border-blue-600', 'bg-blue-50', 'text-blue-700');
            }
        }

        async function processBulkDownload() {
            const scope = bulkScope.value;
            const deptId = document.getElementById('bulkDept').value;
            const format = document.getElementById('selectedFormat').value;

            let targetStudents = allStudents;
            if (scope === 'dept') {
                targetStudents = allStudents.filter(s => s.department_id == deptId);
            }

            if (targetStudents.length === 0) {
                alert('ไม่พบข้อมูลนักเรียนในกลุ่มที่เลือก');
                return;
            }

            document.getElementById('bulkConfigStep').classList.add('hidden');
            document.getElementById('bulkFooter').classList.add('hidden');
            document.getElementById('bulkProgressStep').classList.remove('hidden');
            document.getElementById('closeModalBtn').disabled = true;

            const total = targetStudents.length;
            const progressBar = document.getElementById('progressBar');
            const progressText = document.getElementById('progressText');
            
            const zip = new JSZip();
            const { jsPDF } = window.jspdf;
            const pdf = (format === 'pdf') ? new jsPDF('p', 'mm', 'a4') : null;
            
            // ใช้ generatorCard สำหรับการ์ด, genQrcode สำหรับ QR Only
            const generatorCard = document.getElementById('generatorCard');
            const generatorQR = document.getElementById('genQrcode');
            
            const canvasOptions = { scale: 4, useCORS: true, logging: false, backgroundColor: "#ffffff" };

            for (let i = 0; i < total; i++) {
                const s = targetStudents[i];
                const pct = Math.round(((i + 1) / total) * 100);
                progressBar.style.width = pct + '%';
                progressText.innerText = `กำลังประมวลผล ${s.name} (${i + 1}/${total})`;

                // Update data
                document.getElementById('genName').textContent = s.name;
                document.getElementById('genCode').textContent = s.student_code;
                document.getElementById('genDept').textContent = s.department_name;
                document.getElementById('genQrcode').innerHTML = "";
                
                // Generate
                new QRCode(document.getElementById("genQrcode"), {
                    text: s.student_code, width: 200, height: 200,
                    colorDark : "#000000", colorLight : "#ffffff",
                    correctLevel : QRCode.CorrectLevel.H
                });

                await new Promise(r => setTimeout(r, 100)); 

                try {
                    let imgData = "";
                    let fileName = `${s.student_code} ${s.name}`;

                    if (format === 'qr-only') {
                        // ดึงภาพจาก Canvas ของ QR Code โดยตรง
                        const qrCanvas = generatorQR.querySelector('canvas');
                        if (qrCanvas) {
                            imgData = qrCanvas.toDataURL('image/png');
                            const base64Data = imgData.replace(/^data:image\/(png|jpg);base64,/, "");
                            zip.file(`${fileName}.png`, base64Data, {base64: true});
                        }
                    } else {
                        // Capture ทั้งการ์ด
                        const canvas = await html2canvas(generatorCard, canvasOptions);
                        imgData = canvas.toDataURL('image/png');

                        if (format === 'png') {
                            const base64Data = imgData.replace(/^data:image\/(png|jpg);base64,/, "");
                            zip.file(`${fileName}.png`, base64Data, {base64: true});
                        } else {
                            if (i > 0) pdf.addPage();
                            const imgProps = pdf.getImageProperties(imgData);
                            const pdfWidth = pdf.internal.pageSize.getWidth();
                            const pdfHeight = (imgProps.height * 70) / imgProps.width; 
                            pdf.addImage(imgData, 'PNG', (pdfWidth - 70) / 2, 20, 70, pdfHeight);
                        }
                    }
                } catch (err) {
                    console.error("Error generating for", s.name, err);
                }
            }

            progressText.innerText = "กำลังสร้างไฟล์ดาวน์โหลด...";
            
            if (format === 'png' || format === 'qr-only') {
                const zipName = format === 'qr-only' ? "QR_Only_Bundle.zip" : "QR_Cards_Bundle.zip";
                const content = await zip.generateAsync({type:"blob"});
                saveAs(content, zipName);
            } else {
                pdf.save("QR_Codes_All.pdf");
            }

            alert("ดาวน์โหลดเสร็จสิ้น!");
            closeBulkModal();
        }
    </script>
</body>
</html>