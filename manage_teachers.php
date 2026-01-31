<?php
require_once 'config.php';

if (!isset($_SESSION['user_role']) || !in_array($_SESSION['user_role'], ['admin', 'super_admin'])) {
    header("Location: index.php");
    exit();
}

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
        
        // ฟังก์ชันอัปโหลดรูปภาพ
        function uploadProfileImage($file) {
            if (isset($file) && $file['error'] == 0) {
                $allowed = ['jpg', 'jpeg', 'png', 'gif'];
                $filename = $file['name'];
                $filetype = pathinfo($filename, PATHINFO_EXTENSION);
                if (in_array(strtolower($filetype), $allowed)) {
                    $new_filename = uniqid() . '.' . $filetype;
                    $upload_path = 'uploads/' . $new_filename;
                    
                    // สร้างโฟลเดอร์ถ้ายังไม่มี
                    if (!file_exists('uploads')) {
                        mkdir('uploads', 0777, true);
                    }

                    if (move_uploaded_file($file['tmp_name'], $upload_path)) {
                        return $new_filename;
                    }
                }
            }
            return null;
        }

        switch ($_POST['action']) {
            case 'add':
                $teacher_code = clean_input($_POST['teacher_code']);
                $name = clean_input($_POST['name']);
                $email = clean_input($_POST['email']);
                $phone = clean_input($_POST['phone']);
                $telegram_chat_id = clean_input($_POST['telegram_chat_id']);
                $telegram_bot_token = clean_input($_POST['telegram_bot_token']);
                $username = clean_input($_POST['username']);
                $password = clean_input($_POST['password']);
                
                // จัดการรูปภาพ
                $profile_image = uploadProfileImage($_FILES['profile_image']);
                
                if (!empty($teacher_code) && !empty($name) && !empty($username) && !empty($password)) {
                    $query = "INSERT INTO teachers (teacher_code, name, email, phone, telegram_chat_id, telegram_bot_token, username, password, profile_image) VALUES (?, ?, ?, ?, ?, ?, ?, MD5(?), ?)";
                    $stmt = mysqli_prepare($connection, $query);
                    mysqli_stmt_bind_param($stmt, "sssssssss", $teacher_code, $name, $email, $phone, $telegram_chat_id, $telegram_bot_token, $username, $password, $profile_image);
                    
                    if (mysqli_stmt_execute($stmt)) {
                        set_message('เพิ่มครูสำเร็จ', 'success');
                    } else {
                        set_message('เกิดข้อผิดพลาดในการเพิ่มครู หรือรหัสครู/ชื่อผู้ใช้ซ้ำ', 'error');
                    }
                }
                break;
                
            case 'edit':
                $id = (int)$_POST['id'];
                $teacher_code = clean_input($_POST['teacher_code']);
                $name = clean_input($_POST['name']);
                $email = clean_input($_POST['email']);
                $phone = clean_input($_POST['phone']);
                $telegram_chat_id = clean_input($_POST['telegram_chat_id']);
                $telegram_bot_token = clean_input($_POST['telegram_bot_token']);
                $username = clean_input($_POST['username']);
                $password = clean_input($_POST['password']);
                $is_active = isset($_POST['is_active']) ? 1 : 0;
                
                // จัดการรูปภาพ (ถ้ามีการอัปโหลดใหม่)
                $new_image = uploadProfileImage($_FILES['profile_image']);
                $image_sql_part = "";
                $params = [];
                $types = "";

                // สร้าง Query พื้นฐาน
                $sql = "UPDATE teachers SET teacher_code=?, name=?, email=?, phone=?, telegram_chat_id=?, telegram_bot_token=?, username=?, is_active=?";
                $params = [$teacher_code, $name, $email, $phone, $telegram_chat_id, $telegram_bot_token, $username, $is_active];
                $types = "sssssssi";

                // ถ้ามีการเปลี่ยนรหัสผ่าน
                if (!empty($password)) {
                    $sql .= ", password=MD5(?)";
                    $params[] = $password;
                    $types .= "s";
                }

                // ถ้ามีการอัปโหลดรูปใหม่
                if ($new_image) {
                    $sql .= ", profile_image=?";
                    $params[] = $new_image;
                    $types .= "s";
                    
                    // ลบรูปเก่า (Optional: เพิ่มโค้ดลบไฟล์เก่าที่นี่ถ้าต้องการ)
                }

                $sql .= " WHERE id=?";
                $params[] = $id;
                $types .= "i";

                if ($id > 0) {
                    $stmt = mysqli_prepare($connection, $sql);
                    mysqli_stmt_bind_param($stmt, $types, ...$params);
                    
                    if (mysqli_stmt_execute($stmt)) {
                        set_message('แก้ไขครูสำเร็จ', 'success');
                    } else {
                        set_message('เกิดข้อผิดพลาดในการแก้ไขครู หรือรหัสครู/ชื่อผู้ใช้ซ้ำ', 'error');
                    }
                }
                break;
                
            case 'delete':
                $id = (int)$_POST['id'];
                if ($id > 0) {
                    // ตรวจสอบว่าไม่มีนักเรียนใช้ครู
                    $check_query = "SELECT COUNT(*) as count FROM students WHERE teacher_id = ?";
                    $stmt = mysqli_prepare($connection, $check_query);
                    mysqli_stmt_bind_param($stmt, "i", $id);
                    mysqli_stmt_execute($stmt);
                    $result = mysqli_stmt_get_result($stmt);
                    $check = mysqli_fetch_assoc($result);
                    
                    if ($check['count'] > 0) {
                        set_message('ไม่สามารถลบครูนี้ได้ เนื่องจากมีนักเรียนใช้งานอยู่', 'error');
                    } else {
                        // ดึงชื่อไฟล์รูปเพื่อลบ
                        $img_query = mysqli_query($connection, "SELECT profile_image FROM teachers WHERE id = $id");
                        $img_data = mysqli_fetch_assoc($img_query);
                        if ($img_data['profile_image'] && file_exists('uploads/' . $img_data['profile_image'])) {
                            unlink('uploads/' . $img_data['profile_image']);
                        }

                        $delete_query = "DELETE FROM teachers WHERE id = ?";
                        $stmt = mysqli_prepare($connection, $delete_query);
                        mysqli_stmt_bind_param($stmt, "i", $id);
                        
                        if (mysqli_stmt_execute($stmt)) {
                            set_message('ลบครูสำเร็จ', 'success');
                        } else {
                            set_message('เกิดข้อผิดพลาดในการลบครู', 'error');
                        }
                    }
                }
                break;
        }
    }
    
    header('Location: manage_teachers.php');
    exit();
}

// Get teachers with student count
$query = "SELECT t.*, COUNT(s.id) as student_count 
          FROM teachers t 
          LEFT JOIN students s ON t.id = s.teacher_id AND s.is_active = 1
          GROUP BY t.id 
          ORDER BY t.name";
$teachers = mysqli_query($connection, $query);

if (!$teachers) {
    error_log("Query error: " . mysqli_error($connection));
}
?>

<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>จัดการครู - ระบบสแกน RFID โรงเรียนเมืองมุกวิทยาคม</title>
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
            
            <a href="manage_years.php" class="flex items-center px-6 py-3 text-gray-600 hover:bg-gray-50 hover:text-gray-900">
                <i data-lucide="calendar" class="w-5 h-5 mr-3"></i>
                จัดการปีการศึกษา
            </a>
            
            <a href="manage_departments.php" class="flex items-center px-6 py-3 text-gray-600 hover:bg-gray-50 hover:text-gray-900">
                <i data-lucide="building" class="w-5 h-5 mr-3"></i>
                จัดการระดับชั้น
            </a>
            
            <a href="manage_teachers.php" class="flex items-center px-6 py-3 text-blue-600 bg-blue-50 border-r-4 border-blue-600">
                <i data-lucide="users" class="w-5 h-5 mr-3"></i>
                จัดการครู
            </a>
            
            <a href="get_chat_id.php" class="flex items-center px-6 py-3 text-gray-600 hover:bg-gray-50 hover:text-gray-900">
                <i data-lucide="message-circle" class="w-5 h-5 mr-3"></i>
                ค้นหา Chat ID
            </a>

            <a href="telegram_test.php" class="flex items-center px-6 py-3 text-gray-600 hover:bg-gray-50 hover:text-gray-900">
                <i data-lucide="message-circle" class="w-5 h-5 mr-3"></i>
                ทดสอบ Telegram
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
                    <h1 class="ml-4 lg:ml-0 text-2xl font-bold text-gray-900">จัดการครู</h1>
                </div>
                <button onclick="openAddModal()" class="bg-blue-500 hover:bg-blue-600 text-white font-medium py-2 px-4 rounded-lg transition duration-200 flex items-center">
                    <i data-lucide="plus" class="w-4 h-4 mr-2"></i>
                    เพิ่มครู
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

            <!-- Teachers Table -->
            <div class="bg-white rounded-xl shadow-sm border border-gray-100">
                <div class="px-6 py-4 border-b border-gray-200">
                    <h2 class="text-lg font-semibold text-gray-900">รายการครู</h2>
                </div>
                
                <div class="p-6">
                    <table id="teachersTable" class="min-w-full bg-white">
                        <thead class="bg-blue-50">
                            <tr>
                                <th class="px-6 py-4 text-left text-sm font-semibold text-blue-800 uppercase tracking-wider">รูป</th>
                                <th class="px-6 py-4 text-left text-sm font-semibold text-blue-800 uppercase tracking-wider">รหัสครู</th>
                                <th class="px-6 py-4 text-left text-sm font-semibold text-blue-800 uppercase tracking-wider">ชื่อ-สกุล</th>
                                <th class="px-6 py-4 text-left text-sm font-semibold text-blue-800 uppercase tracking-wider">ชื่อผู้ใช้</th>
                                <th class="px-6 py-4 text-left text-sm font-semibold text-blue-800 uppercase tracking-wider">ติดต่อ</th>
                                <th class="px-6 py-4 text-left text-sm font-semibold text-blue-800 uppercase tracking-wider">Telegram</th>
                                <th class="px-6 py-4 text-left text-sm font-semibold text-blue-800 uppercase tracking-wider">จำนวนนักเรียน</th>
                                <th class="px-6 py-4 text-left text-sm font-semibold text-blue-800 uppercase tracking-wider">สถานะ</th>
                                <th class="px-6 py-4 text-left text-sm font-semibold text-blue-800 uppercase tracking-wider">การจัดการ</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-blue-100">
                            <?php while ($teacher = mysqli_fetch_assoc($teachers)): ?>
                            <tr class="hover:bg-blue-25 transition-colors">
                                <td class="px-6 py-4 whitespace-nowrap">
                                    <?php if (!empty($teacher['profile_image']) && file_exists('uploads/' . $teacher['profile_image'])): ?>
                                        <img src="uploads/<?php echo $teacher['profile_image']; ?>" alt="Profile" class="w-10 h-10 rounded-full object-cover border border-gray-200">
                                    <?php else: ?>
                                        <div class="w-10 h-10 rounded-full bg-blue-100 flex items-center justify-center text-blue-500">
                                            <i data-lucide="user" class="w-6 h-6"></i>
                                        </div>
                                    <?php endif; ?>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap">
                                    <div class="text-sm font-semibold text-blue-900"><?php echo $teacher['teacher_code']; ?></div>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap">
                                    <div class="text-sm font-semibold text-blue-900"><?php echo $teacher['name']; ?></div>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap">
                                    <div class="text-sm text-blue-800"><?php echo $teacher['username']; ?></div>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap">
                                    <div class="text-sm text-blue-800">
                                        <?php if ($teacher['email']): ?>
                                        <div class="flex items-center mb-1">
                                            <i data-lucide="mail" class="w-3 h-3 mr-1 text-blue-600"></i>
                                            <?php echo $teacher['email']; ?>
                                        </div>
                                        <?php endif; ?>
                                        <?php if ($teacher['phone']): ?>
                                        <div class="flex items-center">
                                            <i data-lucide="phone" class="w-3 h-3 mr-1 text-blue-600"></i>
                                            <?php echo $teacher['phone']; ?>
                                        </div>
                                        <?php endif; ?>
                                    </div>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap">
                                    <?php if ($teacher['telegram_chat_id'] && $teacher['telegram_bot_token']): ?>
                                    <span class="inline-flex items-center px-2 py-1 rounded-full text-xs font-medium bg-green-100 text-green-800 border border-green-200">
                                        <i data-lucide="message-circle" class="w-3 h-3 mr-1"></i>
                                        เชื่อมต่อครบถ้วน
                                    </span>
                                    <?php elseif ($teacher['telegram_chat_id'] || $teacher['telegram_bot_token']): ?>
                                    <span class="inline-flex items-center px-2 py-1 rounded-full text-xs font-medium bg-yellow-100 text-yellow-800 border border-yellow-200">
                                        <i data-lucide="alert-triangle" class="w-3 h-3 mr-1"></i>
                                        ไม่ครบถ้วน
                                    </span>
                                    <?php else: ?>
                                    <span class="inline-flex items-center px-2 py-1 rounded-full text-xs font-medium bg-gray-100 text-gray-800 border border-gray-200">
                                        <i data-lucide="message-circle-off" class="w-3 h-3 mr-1"></i>
                                        ยังไม่เชื่อมต่อ
                                    </span>
                                    <?php endif; ?>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap">
                                    <span class="inline-flex items-center px-3 py-1 rounded-full text-sm font-medium bg-blue-100 text-blue-800 border border-blue-200">
                                        <i data-lucide="users" class="w-4 h-4 mr-1"></i>
                                        <?php echo number_format($teacher['student_count']); ?> คน
                                    </span>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap">
                                    <span class="inline-flex items-center px-3 py-1 rounded-full text-sm font-medium <?php echo $teacher['is_active'] ? 'bg-green-100 text-green-700 border border-green-200' : 'bg-orange-100 text-orange-700 border border-orange-200'; ?>">
                                        <i data-lucide="<?php echo $teacher['is_active'] ? 'check-circle' : 'pause-circle'; ?>" class="w-4 h-4 mr-1"></i>
                                        <?php echo $teacher['is_active'] ? 'ใช้งาน' : 'ปิดใช้งาน'; ?>
                                    </span>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm font-medium space-x-3">
                                    <button onclick='openEditModal(<?php echo htmlspecialchars(json_encode($teacher), ENT_QUOTES, 'UTF-8'); ?>)' 
                                            class="inline-flex items-center px-3 py-1 bg-blue-100 text-blue-700 rounded-lg hover:bg-blue-200 transition-colors">
                                        <i data-lucide="edit" class="w-4 h-4 mr-1"></i>
                                        แก้ไข
                                    </button>
                                    <button onclick="deleteTeacher(<?php echo $teacher['id']; ?>)" 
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
    <div id="teacherModal" class="fixed inset-0 bg-gray-600 bg-opacity-50 overflow-y-auto h-full w-full hidden z-[60]">
        <div class="relative top-10 mx-auto p-5 border w-96 shadow-lg rounded-md bg-white mb-10">
            <div class="mt-3">
                <h3 class="text-lg font-bold text-gray-900 mb-4" id="modalTitle">เพิ่มครู</h3>
                <form id="teacherForm" method="POST" enctype="multipart/form-data">
                    <input type="hidden" name="action" id="formAction" value="add">
                    <input type="hidden" name="id" id="teacherId">
                    
                    <div class="grid grid-cols-2 gap-4 mb-4">
                        <div>
                            <label for="teacher_code" class="block text-sm font-medium text-gray-700 mb-2">รหัสครู</label>
                            <input type="text" id="teacher_code" name="teacher_code" 
                                   class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500 focus:border-transparent"
                                   placeholder="เช่น T001" required>
                        </div>
                        
                        <div>
                            <label for="name" class="block text-sm font-medium text-gray-700 mb-2">ชื่อ-สกุล</label>
                            <input type="text" id="name" name="name" 
                                   class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500 focus:border-transparent"
                                   placeholder="ชื่อ-สกุลครู" required>
                        </div>
                    </div>
                    
                    <div class="grid grid-cols-2 gap-4 mb-4">
                        <div>
                            <label for="email" class="block text-sm font-medium text-gray-700 mb-2">อีเมล</label>
                            <input type="email" id="email" name="email" 
                                   class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500 focus:border-transparent"
                                   placeholder="email@example.com">
                        </div>
                        
                        <div>
                            <label for="phone" class="block text-sm font-medium text-gray-700 mb-2">โทรศัพท์</label>
                            <input type="text" id="phone" name="phone" 
                                   class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500 focus:border-transparent"
                                   placeholder="081-234-5678">
                        </div>
                    </div>

                    <!-- เพิ่มส่วนอัปโหลดรูปภาพ -->
                    <div class="mb-4">
                        <label for="profile_image" class="block text-sm font-medium text-gray-700 mb-2">รูปโปรไฟล์</label>
                        <input type="file" id="profile_image" name="profile_image" accept="image/*"
                               class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500 focus:border-transparent text-sm">
                        <div id="imagePreview" class="mt-2 hidden">
                            <img src="" alt="Preview" class="w-16 h-16 rounded-full object-cover border border-gray-300">
                        </div>
                    </div>
                    
                    <div class="mb-4">
                        <label for="telegram_chat_id" class="block text-sm font-medium text-gray-700 mb-2">
                            <i data-lucide="message-circle" class="w-4 h-4 inline mr-1"></i>
                            Telegram Chat ID
                        </label>
                        <input type="text" id="telegram_chat_id" name="telegram_chat_id" 
                               class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500 focus:border-transparent"
                               placeholder="เช่น -1002871852391">
                        <p class="text-xs text-gray-500 mt-1">Chat ID ของกลุ่ม Telegram สำหรับแจ้งเตือนการเข้าออกของนักเรียน</p>
                    </div>
                    
                    <div class="mb-4">
                        <label for="telegram_bot_token" class="block text-sm font-medium text-gray-700 mb-2">
                            <i data-lucide="bot" class="w-4 h-4 inline mr-1"></i>
                            Telegram Bot Token
                        </label>
                        <input type="text" id="telegram_bot_token" name="telegram_bot_token" 
                               class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500 focus:border-transparent"
                               placeholder="เช่น 123456789:ABC-DEF...">
                        <p class="text-xs text-gray-500 mt-1">Bot Token จาก @BotFather สำหรับส่งข้อความ (หากต้องการใช้ Bot ของตัวเอง)</p>
                    </div>
                    
                    <div class="grid grid-cols-2 gap-4 mb-4">
                        <div>
                            <label for="username" class="block text-sm font-medium text-gray-700 mb-2">ชื่อผู้ใช้</label>
                            <input type="text" id="username" name="username" 
                                   class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500 focus:border-transparent"
                                   placeholder="username" required>
                        </div>
                        
                        <div>
                            <label for="password" class="block text-sm font-medium text-gray-700 mb-2">รหัสผ่าน</label>
                            <input type="password" id="password" name="password" 
                                   class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500 focus:border-transparent"
                                   placeholder="รหัสผ่าน">
                            <p class="text-xs text-gray-500 mt-1" id="passwordHint">ปล่อยว่างหากไม่ต้องการเปลี่ยน</p>
                        </div>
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
            $('#teachersTable').DataTable({
                language: {
                    url: 'https://cdn.datatables.net/plug-ins/1.13.6/i18n/th.json'
                },
                order: [[1, 'asc']],
                columnDefs: [
                    { orderable: false, targets: 0 },
                    { orderable: false, targets: 8 }
                ],
                "drawCallback": function() {
                    $('.dataTables_wrapper .dataTables_length select').addClass('bg-blue-50 border-blue-200 text-blue-800');
                    $('.dataTables_wrapper .dataTables_filter input').addClass('bg-blue-50 border-blue-200 text-blue-800');
                    $('.dataTables_wrapper .dataTables_info').addClass('text-blue-700');
                    $('.dataTables_wrapper .dataTables_paginate .paginate_button').addClass('text-blue-700 hover:text-blue-900');
                    $('.dataTables_wrapper .dataTables_paginate .paginate_button.current').addClass('bg-blue-100 text-blue-800 border-blue-200');
                    lucide.createIcons(); // Re-init icons after draw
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

        // Image Preview
        document.getElementById('profile_image').onchange = function(evt) {
            const [file] = this.files;
            if (file) {
                const preview = document.querySelector('#imagePreview img');
                preview.src = URL.createObjectURL(file);
                document.getElementById('imagePreview').classList.remove('hidden');
            }
        };

        // Modal functions
        function openAddModal() {
            document.getElementById('modalTitle').textContent = 'เพิ่มครู';
            document.getElementById('formAction').value = 'add';
            document.getElementById('teacherForm').reset();
            document.getElementById('statusField').style.display = 'none';
            document.getElementById('passwordHint').style.display = 'none';
            document.getElementById('password').required = true;
            document.getElementById('imagePreview').classList.add('hidden');
            document.getElementById('teacherModal').classList.remove('hidden');
        }

        function openEditModal(teacher) {
            document.getElementById('modalTitle').textContent = 'แก้ไขครู';
            document.getElementById('formAction').value = 'edit';
            document.getElementById('teacherId').value = teacher.id;
            document.getElementById('teacher_code').value = teacher.teacher_code || '';
            document.getElementById('name').value = teacher.name || '';
            document.getElementById('email').value = teacher.email || '';
            document.getElementById('phone').value = teacher.phone || '';
            document.getElementById('telegram_chat_id').value = teacher.telegram_chat_id || '';
            document.getElementById('telegram_bot_token').value = teacher.telegram_bot_token || '';
            document.getElementById('username').value = teacher.username || '';
            document.getElementById('password').value = '';
            document.getElementById('is_active').checked = teacher.is_active == 1;
            document.getElementById('statusField').style.display = 'block';
            document.getElementById('passwordHint').style.display = 'block';
            document.getElementById('password').required = false;
            
            // Show current image preview if exists
            if (teacher.profile_image) {
                const preview = document.querySelector('#imagePreview img');
                preview.src = 'uploads/' + teacher.profile_image;
                document.getElementById('imagePreview').classList.remove('hidden');
            } else {
                document.getElementById('imagePreview').classList.add('hidden');
            }
            
            document.getElementById('teacherModal').classList.remove('hidden');
        }

        function closeModal() {
            document.getElementById('teacherModal').classList.add('hidden');
        }

        function deleteTeacher(id) {
            if (confirm('คุณแน่ใจหรือไม่ที่จะลบครูนี้?')) {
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

        // Form validation
        document.getElementById('teacherForm').addEventListener('submit', function(e) {
            const action = document.getElementById('formAction').value;
            const teacherCode = document.getElementById('teacher_code').value.trim();
            const name = document.getElementById('name').value.trim();
            const username = document.getElementById('username').value.trim();
            const password = document.getElementById('password').value.trim();
            
            if (!teacherCode || !name || !username) {
                alert('กรุณากรอกข้อมูลที่จำเป็นให้ครบถ้วน (รหัสครู, ชื่อ-สกุล, ชื่อผู้ใช้)');
                e.preventDefault();
                return;
            }
            
            if (action === 'add' && !password) {
                alert('กรุณากรอกรหัสผ่านสำหรับครูใหม่');
                e.preventDefault();
                return;
            }
            
            if (action === 'edit') {
                const teacherId = document.getElementById('teacherId').value;
                if (!teacherId || teacherId === '') {
                    alert('ไม่พบรหัสครูที่ต้องการแก้ไข');
                    e.preventDefault();
                    return;
                }
            }
        });

        // Close modal when clicking outside
        document.getElementById('teacherModal').addEventListener('click', function(e) {
            if (e.target === this) {
                closeModal();
            }
        });
    </script>
</body>
</html>