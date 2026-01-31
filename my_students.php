<?php
require_once 'config.php';
check_login('teacher');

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


// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (isset($_POST['action'])) {
        switch ($_POST['action']) {
            case 'edit':
                $id = (int)$_POST['id'];
                $rfid_card = clean_input($_POST['rfid_card']);
                
                // Get current photo
                $current_photo_query = "SELECT photo FROM students WHERE id = ? AND teacher_id = ?";
                $stmt = mysqli_prepare($connection, $current_photo_query);
                mysqli_stmt_bind_param($stmt, "ii", $id, $_SESSION['user_id']);
                mysqli_stmt_execute($stmt);
                $result = mysqli_stmt_get_result($stmt);
                $current = mysqli_fetch_assoc($result);
                
                if ($current) {
                    $photo_name = $current['photo'];
                    
                    // Handle photo upload
                    if (isset($_FILES['photo']) && $_FILES['photo']['error'] == 0) {
                        $allowed_types = ['image/jpeg', 'image/png', 'image/gif'];
                        if (in_array($_FILES['photo']['type'], $allowed_types)) {
                            // Delete old photo
                            if ($photo_name && file_exists(UPLOAD_PATH . 'students/' . $photo_name)) {
                                unlink(UPLOAD_PATH . 'students/' . $photo_name);
                            }
                            
                            // Get student code for filename
                            $code_query = "SELECT student_code FROM students WHERE id = ?";
                            $stmt = mysqli_prepare($connection, $code_query);
                            mysqli_stmt_bind_param($stmt, "i", $id);
                            mysqli_stmt_execute($stmt);
                            $code_result = mysqli_stmt_get_result($stmt);
                            $code_data = mysqli_fetch_assoc($code_result);
                            
                            $extension = pathinfo($_FILES['photo']['name'], PATHINFO_EXTENSION);
                            $photo_name = $code_data['student_code'] . '_' . time() . '.' . $extension;
                            move_uploaded_file($_FILES['photo']['tmp_name'], UPLOAD_PATH . 'students/' . $photo_name);
                        }
                    }
                    
                    // Handle empty RFID card
                    $rfid_value = !empty($rfid_card) ? $rfid_card : null;
                    
                    $query = "UPDATE students SET rfid_card = ?, photo = ? WHERE id = ? AND teacher_id = ?";
                    $stmt = mysqli_prepare($connection, $query);
                    mysqli_stmt_bind_param($stmt, "ssii", $rfid_value, $photo_name, $id, $_SESSION['user_id']);
                    
                    if (mysqli_stmt_execute($stmt)) {
                        set_message('แก้ไขข้อมูลนักเรียนสำเร็จ', 'success');
                    } else {
                        set_message('เกิดข้อผิดพลาดในการแก้ไขข้อมูล หรือรหัส RFID ซ้ำ', 'error');
                    }
                } else {
                    set_message('ไม่พบข้อมูลนักเรียน', 'error');
                }
                break;
        }
    }
    
    header('Location: my_students.php');
    exit();
}

// Get students for this teacher
$query = "SELECT s.*, d.department_name, ay.year_name,
                 COUNT(al.id) as attendance_count,
                 MAX(al.scan_time) as last_scan
          FROM students s 
          JOIN departments d ON s.department_id = d.id
          JOIN academic_years ay ON s.academic_year_id = ay.id
          LEFT JOIN attendance_logs al ON s.id = al.student_id
          WHERE s.teacher_id = ? AND s.is_active = 1
          GROUP BY s.id
          ORDER BY s.student_code";
$stmt = mysqli_prepare($connection, $query);
mysqli_stmt_bind_param($stmt, "i", $_SESSION['user_id']);
mysqli_stmt_execute($stmt);
$students = mysqli_stmt_get_result($stmt);
?>

<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>นักเรียนของฉัน - ระบบสแกน RFID โรงเรียนเมืองมุกวิทยาคม</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Prompt:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <script src="https://unpkg.com/lucide@latest/dist/umd/lucide.js"></script>
    <link rel="stylesheet" type="text/css" href="https://cdn.datatables.net/1.13.6/css/jquery.dataTables.min.css">
    <script src="https://code.jquery.com/jquery-3.7.0.min.js"></script>
    <script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>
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
                <p class="text-xs font-semibold text-gray-400 uppercase tracking-wide">จัดการข้อมูล</p>
            </div>
            
            <a href="my_students.php" class="flex items-center px-6 py-3 text-blue-600 bg-blue-50 border-r-4 border-blue-600">
                <i data-lucide="user-check" class="w-5 h-5 mr-3"></i>
                นักเรียนของฉัน
            </a>
            
            <div class="px-4 mt-8 mb-4">
                <p class="text-xs font-semibold text-gray-400 uppercase tracking-wide">รายงาน</p>
            </div>
            
            <a href="reports.php" class="flex items-center px-6 py-3 text-gray-600 hover:bg-gray-50 hover:text-gray-900">
                <i data-lucide="bar-chart-3" class="w-5 h-5 mr-3"></i>
                รายงานต่างๆ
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
                    <h1 class="ml-4 lg:ml-0 text-2xl font-bold text-gray-900">นักเรียนของฉัน</h1>
                </div>
                <div class="text-sm text-gray-500">
                    <?php 
                    // Reset result pointer to count rows
                    mysqli_data_seek($students, 0);
                    echo mysqli_num_rows($students); 
                    ?> คน
                </div>
            </div>
        </header>

        <!-- Page Content -->
        <main class="p-6">
            <!-- Messages -->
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

            <!-- Students Table -->
            <div class="bg-white rounded-xl shadow-sm border border-gray-100">
                <div class="px-6 py-4 border-b border-gray-200">
                    <h2 class="text-lg font-semibold text-gray-900">รายการนักเรียน</h2>
                    <p class="text-sm text-gray-600">สามารถแก้ไขรูปภาพและ RFID Card ได้</p>
                </div>
                
                <div class="p-6">
                    <?php if (mysqli_num_rows($students) > 0): ?>
                    <div class="overflow-x-auto">
                        <table id="studentsTable" class="min-w-full bg-white">
                            <thead class="bg-gray-50">
                                <tr>
                                    <th class="px-6 py-4 text-left text-sm font-semibold text-gray-700 uppercase tracking-wider">รูป</th>
                                    <th class="px-6 py-4 text-left text-sm font-semibold text-gray-700 uppercase tracking-wider">รหัส</th>
                                    <th class="px-6 py-4 text-left text-sm font-semibold text-gray-700 uppercase tracking-wider">ชื่อ-สกุล</th>
                                    <th class="px-6 py-4 text-left text-sm font-semibold text-gray-700 uppercase tracking-wider">RFID</th>
                                    <th class="px-6 py-4 text-left text-sm font-semibold text-gray-700 uppercase tracking-wider">ระดับชั้น</th>
                                    <th class="px-6 py-4 text-left text-sm font-semibold text-gray-700 uppercase tracking-wider">ปีการศึกษา</th>
                                    <th class="px-6 py-4 text-left text-sm font-semibold text-gray-700 uppercase tracking-wider">เข้าออก</th>
                                    <th class="px-6 py-4 text-left text-sm font-semibold text-gray-700 uppercase tracking-wider">ล่าสุด</th>
                                    <th class="px-6 py-4 text-left text-sm font-semibold text-gray-700 uppercase tracking-wider">การจัดการ</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-200">
                                <?php while ($student = mysqli_fetch_assoc($students)): ?>
                                <tr class="hover:bg-gray-50 transition-colors">
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        <?php if ($student['photo'] && file_exists(UPLOAD_PATH . 'students/' . $student['photo'])): ?>
                                        <img src="<?php echo UPLOAD_PATH . 'students/' . $student['photo']; ?>" 
                                             alt="<?php echo $student['name']; ?>" 
                                             class="w-12 h-12 rounded-full object-cover border-2 border-gray-200">
                                        <?php else: ?>
                                        <div class="w-12 h-12 bg-gray-300 rounded-full flex items-center justify-center border-2 border-gray-200">
                                            <i data-lucide="user" class="w-6 h-6 text-gray-600"></i>
                                        </div>
                                        <?php endif; ?>
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        <div class="text-sm font-semibold text-gray-900"><?php echo $student['student_code']; ?></div>
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        <div class="text-sm font-medium text-gray-900"><?php echo $student['name']; ?></div>
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        <?php if ($student['rfid_card']): ?>
                                        <span class="inline-flex items-center px-3 py-1 rounded-full text-sm font-medium bg-green-100 text-green-800 border border-green-200">
                                            <i data-lucide="credit-card" class="w-4 h-4 mr-1"></i>
                                            <?php echo $student['rfid_card']; ?>
                                        </span>
                                        <?php else: ?>
                                        <span class="inline-flex items-center px-3 py-1 rounded-full text-sm font-medium bg-gray-100 text-gray-800 border border-gray-200">
                                            <i data-lucide="x-circle" class="w-4 h-4 mr-1"></i>
                                            ยังไม่มี
                                        </span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        <div class="text-sm text-gray-900"><?php echo $student['department_name']; ?></div>
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        <div class="text-sm text-gray-900"><?php echo $student['year_name']; ?></div>
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        <span class="inline-flex items-center px-3 py-1 rounded-full text-sm font-medium bg-blue-100 text-blue-800 border border-blue-200">
                                            <i data-lucide="activity" class="w-4 h-4 mr-1"></i>
                                            <?php echo number_format($student['attendance_count']); ?> ครั้ง
                                        </span>
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        <?php if ($student['last_scan']): ?>
                                        <div class="text-sm text-gray-900"><?php echo thai_datetime(strtotime($student['last_scan'])); ?></div>
                                        <?php else: ?>
                                        <span class="text-sm text-gray-500">ยังไม่เคยเข้า</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap text-sm font-medium">
                                        <button onclick='openEditModal(<?php echo htmlspecialchars(json_encode($student), ENT_QUOTES, 'UTF-8'); ?>)' 
                                                class="inline-flex items-center px-3 py-1 bg-blue-100 text-blue-700 rounded-lg hover:bg-blue-200 transition-colors">
                                            <i data-lucide="edit" class="w-4 h-4 mr-1"></i>
                                            แก้ไข
                                        </button>
                                    </td>
                                </tr>
                                <?php endwhile; ?>
                            </tbody>
                        </table>
                    </div>
                    <?php else: ?>
                    <div class="text-center py-12">
                        <i data-lucide="users" class="w-16 h-16 text-gray-400 mx-auto mb-4"></i>
                        <p class="text-lg text-gray-500 mb-2">ยังไม่มีนักเรียน</p>
                        <p class="text-sm text-gray-400">ติดต่อผู้ดูแลระบบเพื่อเพิ่มนักเรียนให้กับคุณ</p>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
        </main>
    </div>

    <!-- Edit Student Modal -->
    <div id="studentModal" class="fixed inset-0 bg-gray-600 bg-opacity-50 overflow-y-auto h-full w-full hidden">
        <div class="relative top-20 mx-auto p-5 border w-96 shadow-lg rounded-md bg-white">
            <div class="mt-3">
                <h3 class="text-lg font-bold text-gray-900 mb-4">แก้ไขข้อมูลนักเรียน</h3>
                <form id="studentForm" method="POST" enctype="multipart/form-data">
                    <input type="hidden" name="action" value="edit">
                    <input type="hidden" name="id" id="studentId">
                    
                    <div class="mb-4">
                        <label class="block text-sm font-medium text-gray-700 mb-2">ข้อมูลนักเรียน</label>
                        <div class="bg-gray-50 rounded-lg p-3">
                            <div class="flex items-center space-x-3">
                                <div id="currentPhoto">
                                    <img id="currentPhotoImg" src="" alt="รูปนักเรียน" class="w-16 h-16 rounded-full object-cover border-2 border-gray-200">
                                </div>
                                <div>
                                    <p class="font-medium text-gray-900" id="studentName"></p>
                                    <p class="text-sm text-gray-600" id="studentCode"></p>
                                    <p class="text-sm text-gray-600" id="studentInfo"></p>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <div class="mb-4">
                        <label for="rfid_card" class="block text-sm font-medium text-gray-700 mb-2">RFID Card</label>
                        <input type="text" id="rfid_card" name="rfid_card" 
                               class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500 focus:border-transparent"
                               placeholder="สแกนหรือกรอกรหัสบัตร RFID">
                        <p class="text-xs text-gray-500 mt-1">ปล่อยว่างหากต้องการลบรหัส RFID</p>
                    </div>
                    
                    <div class="mb-6">
                        <label for="photo" class="block text-sm font-medium text-gray-700 mb-2">รูปภาพใหม่</label>
                        <input type="file" id="photo" name="photo" accept="image/*" 
                               class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500 focus:border-transparent">
                        <p class="text-xs text-gray-500 mt-1">เลือกไฟล์หากต้องการเปลี่ยนรูป</p>
                    </div>
                    
                    <div class="flex justify-end space-x-3">
                        <button type="button" onclick="closeModal()" 
                                class="px-4 py-2 text-sm font-medium text-gray-700 bg-gray-200 rounded-md hover:bg-gray-300">
                            ยกเลิก
                        </button>
                        <button type="submit" 
                                class="px-4 py-2 text-sm font-medium text-white bg-blue-500 rounded-md hover:bg-blue-600">
                            บันทึก
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Mobile Sidebar Overlay -->
    <div class="fixed inset-0 z-40 bg-black bg-opacity-50 hidden" id="sidebarOverlay" onclick="toggleSidebar()"></div>

    <script>
        // Initialize Lucide icons
        lucide.createIcons();

        // Initialize DataTable
        $(document).ready(function() {
            $('#studentsTable').DataTable({
                language: {
                    url: 'https://cdn.datatables.net/plug-ins/1.13.6/i18n/th.json'
                },
                order: [[1, 'asc']],
                columnDefs: [
                    { orderable: false, targets: [0, 8] }
                ],
                scrollX: true,
                responsive: true
            });
        });

        // Sidebar toggle function
        function toggleSidebar() {
            const sidebar = document.getElementById('sidebar');
            const overlay = document.getElementById('sidebarOverlay');
            
            sidebar.classList.toggle('-translate-x-full');
            overlay.classList.toggle('hidden');
        }

        // Modal functions
        function openEditModal(student) {
            document.getElementById('studentId').value = student.id;
            document.getElementById('studentName').textContent = student.name;
            document.getElementById('studentCode').textContent = student.student_code;
            document.getElementById('studentInfo').textContent = student.department_name + ' • ' + student.year_name;
            document.getElementById('rfid_card').value = student.rfid_card || '';
            
            // Set photo
            if (student.photo && student.photo.trim() !== '') {
                document.getElementById('currentPhotoImg').src = 'uploads/students/' + student.photo;
            } else {
                // Default placeholder image
                document.getElementById('currentPhotoImg').src = 'data:image/svg+xml;base64,PHN2ZyB3aWR0aD0iNjQiIGhlaWdodD0iNjQiIHZpZXdCb3g9IjAgMCA2NCA2NCIgZmlsbD0ibm9uZSIgeG1sbnM9Imh0dHA6Ly93d3cudzMub3JnLzIwMDAvc3ZnIj4KPHJlY3Qgd2lkdGg9IjY0IiBoZWlnaHQ9IjY0IiByeD0iMzIiIGZpbGw9IiNEMUQ1REIiLz4KPHN2ZyB4PSIxNiIgeT0iMTYiIHdpZHRoPSIzMiIgaGVpZ2h0PSIzMiIgdmlld0JveD0iMCAwIDI0IDI0IiBmaWxsPSJub25lIiBzdHJva2U9IiM2QjcyODAiIHN0cm9rZS13aWR0aD0iMiIgc3Ryb2tlLWxpbmVjYXA9InJvdW5kIiBzdHJva2UtbGluZWpvaW49InJvdW5kIj4KPHBhdGggZD0ibTMgOSAzIDMgMy0zIDMgMyAzLTMgMy0zaDQiLz4KPGNpcmNsZSBjeD0iOSIgY3k9IjkiIHI9IjIiLz4KPHBhdGggZD0ibTIxIDEyLTgtOGEyIDIgMCAwIDAtMyAwbC0xIDEiLz4KPC9zdmc+Cg==';
            }
            
            document.getElementById('studentModal').classList.remove('hidden');
        }

        function closeModal() {
            document.getElementById('studentModal').classList.add('hidden');
        }

        // Close modal when clicking outside
        document.getElementById('studentModal').addEventListener('click', function(e) {
            if (e.target === this) {
                closeModal();
            }
        });

        // Photo preview
        document.getElementById('photo').addEventListener('change', function(e) {
            const file = e.target.files[0];
            if (file) {
                const reader = new FileReader();
                reader.onload = function(e) {
                    document.getElementById('currentPhotoImg').src = e.target.result;
                };
                reader.readAsDataURL(file);
            }
        });

        // Auto-focus RFID input when modal opens
        document.getElementById('studentModal').addEventListener('transitionend', function() {
            if (!this.classList.contains('hidden')) {
                document.getElementById('rfid_card').focus();
            }
        });
    </script>
</body>
</html>