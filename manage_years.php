<?php
require_once 'config.php';

if (!isset($_SESSION['user_role']) || !in_array($_SESSION['user_role'], ['admin', 'super_admin'])) {
    header("Location: index.php");
    exit();
}
// 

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
            case 'add':
                $year_name = clean_input($_POST['year_name']);
                $start_date = clean_input($_POST['start_date']);
                $end_date = clean_input($_POST['end_date']);
                
                if (!empty($year_name) && !empty($start_date) && !empty($end_date)) {
                    $query = "INSERT INTO academic_years (year_name, start_date, end_date) VALUES (?, ?, ?)";
                    $stmt = mysqli_prepare($connection, $query);
                    mysqli_stmt_bind_param($stmt, "sss", $year_name, $start_date, $end_date);
                    
                    if (mysqli_stmt_execute($stmt)) {
                        set_message('เพิ่มปีการศึกษาสำเร็จ', 'success');
                    } else {
                        set_message('เกิดข้อผิดพลาดในการเพิ่มปีการศึกษา', 'error');
                    }
                }
                break;
                
            case 'edit':
                $id = (int)$_POST['id'];
                $year_name = clean_input($_POST['year_name']);
                $start_date = clean_input($_POST['start_date']);
                $end_date = clean_input($_POST['end_date']);
                $is_active = isset($_POST['is_active']) ? 1 : 0;
                
                if ($id > 0) {
                    $query = "UPDATE academic_years SET year_name = ?, start_date = ?, end_date = ?, is_active = ? WHERE id = ?";
                    $stmt = mysqli_prepare($connection, $query);
                    mysqli_stmt_bind_param($stmt, "sssii", $year_name, $start_date, $end_date, $is_active, $id);
                    
                    if (mysqli_stmt_execute($stmt)) {
                        set_message('แก้ไขปีการศึกษาสำเร็จ', 'success');
                    } else {
                        set_message('เกิดข้อผิดพลาดในการแก้ไขปีการศึกษา', 'error');
                    }
                }
                break;
                
            case 'delete':
                $id = (int)$_POST['id'];
                if ($id > 0) {
                    // ตรวจสอบว่าไม่มีนักเรียนใช้ปีการศึกษานี้
                    $check_query = "SELECT COUNT(*) as count FROM students WHERE academic_year_id = ?";
                    $stmt = mysqli_prepare($connection, $check_query);
                    mysqli_stmt_bind_param($stmt, "i", $id);
                    mysqli_stmt_execute($stmt);
                    $result = mysqli_stmt_get_result($stmt);
                    $check = mysqli_fetch_assoc($result);
                    
                    if ($check['count'] > 0) {
                        set_message('ไม่สามารถลบปีการศึกษานี้ได้ เนื่องจากมีนักเรียนใช้งานอยู่', 'error');
                    } else {
                        $delete_query = "DELETE FROM academic_years WHERE id = ?";
                        $stmt = mysqli_prepare($connection, $delete_query);
                        mysqli_stmt_bind_param($stmt, "i", $id);
                        
                        if (mysqli_stmt_execute($stmt)) {
                            set_message('ลบปีการศึกษาสำเร็จ', 'success');
                        } else {
                            set_message('เกิดข้อผิดพลาดในการลบปีการศึกษา', 'error');
                        }
                    }
                }
                break;
        }
    }
    
    header('Location: manage_years.php');
    exit();
}

// Get academic years
$query = "SELECT * FROM academic_years ORDER BY year_name DESC";
$years = mysqli_query($connection, $query);
?>

<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>จัดการปีการศึกษา - ระบบสแกน RFID โรงเรียนเมืองมุกวิทยาคม</title>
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
        
        /* DataTables Custom Styling */
        .dataTables_wrapper {
            background: white;
            border-radius: 12px;
        }
        
        .dataTables_wrapper .dataTables_length,
        .dataTables_wrapper .dataTables_filter {
            margin-bottom: 1rem;
        }
        
        .dataTables_wrapper .dataTables_length select {
            background-color: #dbeafe !important;
            border: 1px solid #bfdbfe !important;
            color: #1e40af !important;
            border-radius: 6px;
            padding: 4px 8px;
        }
        
        .dataTables_wrapper .dataTables_filter input {
            background-color: #dbeafe !important;
            border: 1px solid #bfdbfe !important;
            color: #1e40af !important;
            border-radius: 6px;
            padding: 6px 12px;
        }
        
        .dataTables_wrapper .dataTables_info {
            color: #1d4ed8 !important;
            font-weight: 500;
        }
        
        .dataTables_wrapper .dataTables_paginate .paginate_button {
            color: #1d4ed8 !important;
            border: 1px solid #bfdbfe !important;
            background: white !important;
            margin: 0 2px;
            border-radius: 6px;
            padding: 6px 12px;
        }
        
        .dataTables_wrapper .dataTables_paginate .paginate_button:hover {
            color: #1e40af !important;
            background: #f0f9ff !important;
            border-color: #93c5fd !important;
        }
        
        .dataTables_wrapper .dataTables_paginate .paginate_button.current {
            color: #1e40af !important;
            background: #dbeafe !important;
            border-color: #93c5fd !important;
            font-weight: 600;
        }
        
        .dataTables_wrapper .dataTables_paginate .paginate_button.disabled {
            color: #bfdbfe !important;
            background: #f0f9ff !important;
            border-color: #dbeafe !important;
        }
        
        /* Override all gray colors */
        .dataTables_wrapper .dataTables_length label,
        .dataTables_wrapper .dataTables_filter label {
            color: #1d4ed8 !important;
            font-weight: 500;
        }
        
        .dataTables_wrapper .dataTables_processing {
            background: #dbeafe !important;
            color: #1e40af !important;
            border-color: #93c5fd !important;
        }
        
        table.dataTable thead th {
            border-bottom: 2px solid #93c5fd !important;
        }
        
        table.dataTable tbody tr {
            border-bottom: 1px solid #dbeafe !important;
        }
        
        table.dataTable tbody tr:hover {
            background-color: #f0f9ff !important;
        }
        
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
            
            <a href="manage_years.php" class="flex items-center px-6 py-3 text-blue-600 bg-blue-50 border-r-4 border-blue-600">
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
                    <h1 class="ml-4 lg:ml-0 text-2xl font-bold text-gray-900">จัดการปีการศึกษา</h1>
                </div>
                <button onclick="openAddModal()" class="bg-blue-500 hover:bg-blue-600 text-white font-medium py-2 px-4 rounded-lg transition duration-200 flex items-center">
                    <i data-lucide="plus" class="w-4 h-4 mr-2"></i>
                    เพิ่มปีการศึกษา
                </button>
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

            <!-- Years Table -->
            <div class="bg-white rounded-xl shadow-sm border border-gray-100">
                <div class="px-6 py-4 border-b border-gray-200">
                    <h2 class="text-lg font-semibold text-gray-900">รายการปีการศึกษา</h2>
                </div>
                
                <div class="p-6">
                    <table id="yearsTable" class="min-w-full bg-white">
                        <thead class="bg-blue-50">
                            <tr>
                                <th class="px-6 py-4 text-left text-sm font-semibold text-blue-800 uppercase tracking-wider">ปีการศึกษา</th>
                                <th class="px-6 py-4 text-left text-sm font-semibold text-blue-800 uppercase tracking-wider">วันที่เริ่ม</th>
                                <th class="px-6 py-4 text-left text-sm font-semibold text-blue-800 uppercase tracking-wider">วันที่สิ้นสุด</th>
                                <th class="px-6 py-4 text-left text-sm font-semibold text-blue-800 uppercase tracking-wider">สถานะ</th>
                                <th class="px-6 py-4 text-left text-sm font-semibold text-blue-800 uppercase tracking-wider">การจัดการ</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-blue-100">
                            <?php while ($year = mysqli_fetch_assoc($years)): ?>
                            <tr class="hover:bg-blue-25 transition-colors">
                                <td class="px-6 py-4 whitespace-nowrap">
                                    <div class="text-sm font-semibold text-blue-900"><?php echo $year['year_name']; ?></div>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap">
                                    <div class="text-sm text-blue-800"><?php echo thai_date(strtotime($year['start_date'])); ?></div>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap">
                                    <div class="text-sm text-blue-800"><?php echo thai_date(strtotime($year['end_date'])); ?></div>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap">
                                    <span class="inline-flex items-center px-3 py-1 rounded-full text-sm font-medium <?php echo $year['is_active'] ? 'bg-green-100 text-green-700 border border-green-200' : 'bg-orange-100 text-orange-700 border border-orange-200'; ?>">
                                        <i data-lucide="<?php echo $year['is_active'] ? 'check-circle' : 'pause-circle'; ?>" class="w-4 h-4 mr-1"></i>
                                        <?php echo $year['is_active'] ? 'ใช้งาน' : 'ปิดใช้งาน'; ?>
                                    </span>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm font-medium space-x-3">
                                    <button onclick="openEditModal(<?php echo htmlspecialchars(json_encode($year)); ?>)" 
                                            class="inline-flex items-center px-3 py-1 bg-blue-100 text-blue-700 rounded-lg hover:bg-blue-200 transition-colors">
                                        <i data-lucide="edit" class="w-4 h-4 mr-1"></i>
                                        แก้ไข
                                    </button>
                                    <button onclick="deleteYear(<?php echo $year['id']; ?>)" 
                                            class="inline-flex items-center px-3 py-1 bg-red-100 text-red-700 rounded-lg hover:bg-red-200 transition-colors">
                                        <i data-lucide="trash-2" class="w-4 h-4 mr-1"></i>
                                        ลบ
                                    </button>
                                </td>
                            </tr>
                            <?php endwhile; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </main>
    </div>

    <!-- Add/Edit Modal -->
    <div id="yearModal" class="fixed inset-0 bg-gray-600 bg-opacity-50 overflow-y-auto h-full w-full hidden">
        <div class="relative top-20 mx-auto p-5 border w-96 shadow-lg rounded-md bg-white">
            <div class="mt-3">
                <h3 class="text-lg font-bold text-gray-900 mb-4" id="modalTitle">เพิ่มปีการศึกษา</h3>
                <form id="yearForm" method="POST">
                    <input type="hidden" name="action" id="formAction" value="add">
                    <input type="hidden" name="id" id="yearId">
                    
                    <div class="mb-4">
                        <label for="year_name" class="block text-sm font-medium text-gray-700 mb-2">ปีการศึกษา</label>
                        <input type="text" id="year_name" name="year_name" 
                               class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500 focus:border-transparent"
                               placeholder="เช่น 2567" required>
                    </div>
                    
                    <div class="mb-4">
                        <label for="start_date" class="block text-sm font-medium text-gray-700 mb-2">วันที่เริ่ม</label>
                        <input type="date" id="start_date" name="start_date" 
                               class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500 focus:border-transparent" required>
                    </div>
                    
                    <div class="mb-4">
                        <label for="end_date" class="block text-sm font-medium text-gray-700 mb-2">วันที่สิ้นสุด</label>
                        <input type="date" id="end_date" name="end_date" 
                               class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500 focus:border-transparent" required>
                    </div>
                    
                    <div class="mb-6" id="statusField" style="display: none;">
                        <label class="flex items-center">
                            <input type="checkbox" id="is_active" name="is_active" class="rounded border-gray-300 text-blue-600 focus:ring-blue-500">
                            <span class="ml-2 text-sm text-gray-700">ใช้งาน</span>
                        </label>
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
            $('#yearsTable').DataTable({
                language: {
                    url: 'https://cdn.datatables.net/plug-ins/1.13.6/i18n/th.json'
                },
                order: [[0, 'desc']],
                columnDefs: [
                    { orderable: false, targets: 4 }
                ],
                "drawCallback": function() {
                    // Apply custom styling after table draw
                    $('.dataTables_wrapper .dataTables_length select').addClass('bg-blue-50 border-blue-200 text-blue-800');
                    $('.dataTables_wrapper .dataTables_filter input').addClass('bg-blue-50 border-blue-200 text-blue-800');
                    $('.dataTables_wrapper .dataTables_info').addClass('text-blue-700');
                    $('.dataTables_wrapper .dataTables_paginate .paginate_button').addClass('text-blue-700 hover:text-blue-900');
                    $('.dataTables_wrapper .dataTables_paginate .paginate_button.current').addClass('bg-blue-100 text-blue-800 border-blue-200');
                }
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
        function openAddModal() {
            document.getElementById('modalTitle').textContent = 'เพิ่มปีการศึกษา';
            document.getElementById('formAction').value = 'add';
            document.getElementById('yearForm').reset();
            document.getElementById('statusField').style.display = 'none';
            document.getElementById('yearModal').classList.remove('hidden');
        }

        function openEditModal(year) {
            document.getElementById('modalTitle').textContent = 'แก้ไขปีการศึกษา';
            document.getElementById('formAction').value = 'edit';
            document.getElementById('yearId').value = year.id;
            document.getElementById('year_name').value = year.year_name;
            document.getElementById('start_date').value = year.start_date;
            document.getElementById('end_date').value = year.end_date;
            document.getElementById('is_active').checked = year.is_active == 1;
            document.getElementById('statusField').style.display = 'block';
            document.getElementById('yearModal').classList.remove('hidden');
        }

        function closeModal() {
            document.getElementById('yearModal').classList.add('hidden');
        }

        function deleteYear(id) {
            if (confirm('คุณแน่ใจหรือไม่ที่จะลบปีการศึกษานี้?')) {
                const form = document.createElement('form');
                form.method = 'POST';
                form.innerHTML = `
                    <input type="hidden" name="action" value="delete">
                    <input type="hidden" name="id" value="${id}">
                `;
                document.body.appendChild(form);
                form.submit();
            }
        }

        // Close modal when clicking outside
        document.getElementById('yearModal').addEventListener('click', function(e) {
            if (e.target === this) {
                closeModal();
            }
        });
    </script>
</body>
</html>