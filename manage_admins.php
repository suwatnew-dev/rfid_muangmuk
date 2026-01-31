<?php
require_once 'config.php';

// --- ส่วนที่แก้ไข ---
// ใช้การตรวจสอบสิทธิ์แบบ Manual เพื่อให้มั่นใจว่า Super Admin เข้าได้แน่นอน
if (!isset($_SESSION['user_role']) || !in_array($_SESSION['user_role'], ['admin', 'super_admin'])) {
    header("Location: index.php");
    exit();
}
// ------------------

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


// ฟังก์ชันสำหรับอัปโหลดรูปภาพ
function uploadProfileImage($file) {
    $target_dir = "uploads/";
    // สร้างโฟลเดอร์ถ้ายังไม่มี
    if (!file_exists($target_dir)) {
        mkdir($target_dir, 0777, true);
    }
    
    $file_extension = strtolower(pathinfo($file["name"], PATHINFO_EXTENSION));
    $allowed_extensions = ['jpg', 'jpeg', 'png', 'gif'];
    
    if (in_array($file_extension, $allowed_extensions)) {
        // ตั้งชื่อไฟล์ใหม่ด้วยเวลาเพื่อไม่ให้ซ้ำ
        $new_filename = uniqid() . '.' . $file_extension;
        $target_file = $target_dir . $new_filename;
        
        if (move_uploaded_file($file["tmp_name"], $target_file)) {
            return $new_filename;
        }
    }
    return null;
}

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (isset($_POST['action'])) {
        switch ($_POST['action']) {
            case 'add':
                $name = clean_input($_POST['name']);
                $username = clean_input($_POST['username']);
                $password = clean_input($_POST['password']);
                $role = isset($_POST['role']) ? clean_input($_POST['role']) : 'admin';
                
                if (!in_array($role, ['admin', 'student_committee'])) {
                    $role = 'admin'; 
                }
                
                if (!empty($name) && !empty($username) && !empty($password)) {
                    // เช็ค username ซ้ำ
                    $check = mysqli_query($connection, "SELECT id FROM admins WHERE username = '$username'");
                    if (mysqli_num_rows($check) > 0) {
                        set_message('ชื่อผู้ใช้นี้มีอยู่ในระบบแล้ว', 'error');
                    } else {
                        // จัดการรูปภาพ
                        $profile_image = null;
                        if (isset($_FILES['profile_image']) && $_FILES['profile_image']['error'] == 0) {
                            $profile_image = uploadProfileImage($_FILES['profile_image']);
                        }

                        $query = "INSERT INTO admins (name, username, password, role, profile_image) VALUES (?, ?, MD5(?), ?, ?)";
                        $stmt = mysqli_prepare($connection, $query);
                        mysqli_stmt_bind_param($stmt, "sssss", $name, $username, $password, $role, $profile_image);
                        
                        if (mysqli_stmt_execute($stmt)) {
                            set_message('เพิ่มผู้ใช้งานสำเร็จ', 'success');
                        } else {
                            set_message('เกิดข้อผิดพลาด: ' . mysqli_error($connection), 'error');
                        }
                    }
                }
                break;
                
            case 'edit':
                $id = (int)$_POST['id'];
                $name = clean_input($_POST['name']);
                $username = clean_input($_POST['username']);
                $role = isset($_POST['role']) ? clean_input($_POST['role']) : 'admin';
                
                if (!in_array($role, ['admin', 'student_committee'])) { $role = 'admin'; }
                
                // ตรวจสอบสิทธิ์การแก้ไข Super Admin
                $check_role = mysqli_fetch_assoc(mysqli_query($connection, "SELECT role, username, profile_image FROM admins WHERE id = $id"));
                
                if ($id > 0) {
                    if ($check_role['role'] == 'super_admin') {
                        if ($username !== $check_role['username']) {
                             set_message('ไม่สามารถเปลี่ยนชื่อผู้ใช้ของแอดมินหลักได้', 'error');
                             break;
                        }
                        $role = 'super_admin'; 
                    }

                    // จัดการรูปภาพ (ถ้ามีการอัปโหลดใหม่)
                    $image_sql_part = "";
                    $params = [$name, $username, $role];
                    $types = "sss";
                    
                    if (isset($_FILES['profile_image']) && $_FILES['profile_image']['error'] == 0) {
                        $new_image = uploadProfileImage($_FILES['profile_image']);
                        if ($new_image) {
                            $image_sql_part = ", profile_image = ?";
                            $params[] = $new_image;
                            $types .= "s";
                            
                            // ลบรูปเก่า (ถ้ามี)
                            if (!empty($check_role['profile_image']) && file_exists("uploads/" . $check_role['profile_image'])) {
                                unlink("uploads/" . $check_role['profile_image']);
                            }
                        }
                    }
                    
                    $params[] = $id;
                    $types .= "i";

                    $query = "UPDATE admins SET name = ?, username = ?, role = ? $image_sql_part WHERE id = ?";
                    $stmt = mysqli_prepare($connection, $query);
                    mysqli_stmt_bind_param($stmt, $types, ...$params);
                    
                    if (mysqli_stmt_execute($stmt)) {
                        set_message('แก้ไขข้อมูลสำเร็จ', 'success');
                    } else {
                        set_message('เกิดข้อผิดพลาด', 'error');
                    }
                }
                break;

            case 'reset_password':
                $id = (int)$_POST['id'];
                $new_password = clean_input($_POST['new_password']);
                
                $check_role = mysqli_fetch_assoc(mysqli_query($connection, "SELECT role FROM admins WHERE id = $id"));
                
                if ($check_role['role'] == 'super_admin') {
                    set_message('ไม่สามารถรีเซ็ทรหัสผ่านของแอดมินหลักผ่านหน้านี้ได้', 'error');
                } else {
                    if (!empty($new_password)) {
                        $query = "UPDATE admins SET password = MD5(?) WHERE id = ?";
                        $stmt = mysqli_prepare($connection, $query);
                        mysqli_stmt_bind_param($stmt, "si", $new_password, $id);
                        if (mysqli_stmt_execute($stmt)) set_message('รีเซ็ทรหัสผ่านสำเร็จ', 'success');
                        else set_message('เกิดข้อผิดพลาด', 'error');
                    }
                }
                break;
                
            case 'delete':
                $id = (int)$_POST['id'];
                $check_role = mysqli_fetch_assoc(mysqli_query($connection, "SELECT role, profile_image FROM admins WHERE id = $id"));
                
                if ($check_role['role'] == 'super_admin') {
                    set_message('ไม่สามารถลบแอดมินหลักได้', 'error');
                } elseif ($id == $_SESSION['user_id']) {
                    set_message('ไม่สามารถลบบัญชีที่กำลังใช้งานอยู่ได้', 'error');
                } else {
                    $delete_query = "DELETE FROM admins WHERE id = ?";
                    $stmt = mysqli_prepare($connection, $delete_query);
                    mysqli_stmt_bind_param($stmt, "i", $id);
                    
                    if (mysqli_stmt_execute($stmt)) {
                        // ลบรูปภาพด้วยถ้ามี
                        if (!empty($check_role['profile_image']) && file_exists("uploads/" . $check_role['profile_image'])) {
                            unlink("uploads/" . $check_role['profile_image']);
                        }
                        set_message('ลบผู้ใช้งานสำเร็จ', 'success');
                    } else {
                        set_message('เกิดข้อผิดพลาดในการลบ', 'error');
                    }
                }
                break;
        }
    }
    header('Location: manage_admins.php');
    exit();
}

$query = "SELECT * FROM admins ORDER BY role DESC, name ASC"; 
$admins = mysqli_query($connection, $query);
?>

<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>จัดการแอดมิน - ระบบสแกน RFID โรงเรียนเมืองมุกวิทยาคม</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Prompt:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <script src="https://unpkg.com/lucide@latest/dist/umd/lucide.js"></script>
    <link rel="stylesheet" type="text/css" href="https://cdn.datatables.net/1.13.6/css/jquery.dataTables.min.css">
    <script src="https://code.jquery.com/jquery-3.7.0.min.js"></script>
    <script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>
    <style>
        body { font-family: 'Prompt', sans-serif; }
        .dataTables_wrapper { background: white; border-radius: 12px; }
        .dataTables_wrapper .dataTables_length select, .dataTables_wrapper .dataTables_filter input {
            background-color: #dbeafe !important; border: 1px solid #bfdbfe !important; color: #1e40af !important; border-radius: 6px; padding: 4px 8px;
        }
        table.dataTable thead th { border-bottom: 2px solid #93c5fd !important; }
        table.dataTable tbody tr { border-bottom: 1px solid #dbeafe !important; }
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
            <div class="px-4 mb-4"><p class="text-xs font-semibold text-gray-400 uppercase tracking-wide">เมนูหลัก</p></div>
            <a href="index.php" class="flex items-center px-6 py-3 text-gray-600 hover:bg-gray-50 hover:text-gray-900"><i data-lucide="home" class="w-5 h-5 mr-3"></i>หน้าแรก</a>
            <a href="scan.php" class="flex items-center px-6 py-3 text-gray-600 hover:bg-gray-50 hover:text-gray-900"><i data-lucide="scan" class="w-5 h-5 mr-3"></i>สแกน RFID</a>
            <a href="scan_qr.php" class="flex items-center px-6 py-3 text-gray-600 hover:bg-gray-50 hover:text-gray-900"><i data-lucide="qr-code" class="w-5 h-5 mr-3"></i>สแกน QR Code</a>
            <a href="search.php" class="flex items-center px-6 py-3 text-gray-600 hover:bg-gray-50 hover:text-gray-900"><i data-lucide="search" class="w-5 h-5 mr-3"></i>ค้นหานักเรียน</a>
            
            <?php if ($_SESSION['user_role'] == 'admin' || $_SESSION['user_role'] == 'super_admin'): ?>
            <div class="px-4 mt-8 mb-4"><p class="text-xs font-semibold text-gray-400 uppercase tracking-wide">จัดการระบบ</p></div>
            <a href="manage_years.php" class="flex items-center px-6 py-3 text-gray-600 hover:bg-gray-50 hover:text-gray-900"><i data-lucide="calendar" class="w-5 h-5 mr-3"></i>จัดการปีการศึกษา</a>
            <a href="manage_departments.php" class="flex items-center px-6 py-3 text-gray-600 hover:bg-gray-50 hover:text-gray-900"><i data-lucide="building" class="w-5 h-5 mr-3"></i>จัดการระดับชั้น</a>
            <a href="manage_teachers.php" class="flex items-center px-6 py-3 text-gray-600 hover:bg-gray-50 hover:text-gray-900"><i data-lucide="users" class="w-5 h-5 mr-3"></i>จัดการครู</a>
            <a href="manage_students.php" class="flex items-center px-6 py-3 text-gray-600 hover:bg-gray-50 hover:text-gray-900"><i data-lucide="user-check" class="w-5 h-5 mr-3"></i>จัดการนักเรียน</a>
            <a href="manage_qr.php" class="flex items-center px-6 py-3 text-gray-600 hover:bg-gray-50 hover:text-gray-900"><i data-lucide="qr-code" class="w-5 h-5 mr-3"></i>จัดการ QR Code</a>
            <a href="manage_admins.php" class="flex items-center px-6 py-3 text-blue-600 bg-blue-50 border-r-4 border-blue-600"><i data-lucide="shield" class="w-5 h-5 mr-3"></i>จัดการแอดมิน</a>
            <?php endif; ?>
            
            <div class="px-4 mt-8 mb-4"><p class="text-xs font-semibold text-gray-400 uppercase tracking-wide">รายงาน</p></div>
            <a href="reports.php" class="flex items-center px-6 py-3 text-gray-600 hover:bg-gray-50 hover:text-gray-900"><i data-lucide="bar-chart-3" class="w-5 h-5 mr-3"></i>รายงานต่างๆ</a>
        </nav>
        
        <!-- Sidebar Footer Profile Section (Updated) -->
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
        <header class="bg-white shadow-sm border-b border-gray-200">
            <div class="flex items-center justify-between px-6 py-4">
                <div class="flex items-center">
                    <button class="lg:hidden text-gray-500 hover:text-gray-700" onclick="toggleSidebar()"><i data-lucide="menu" class="w-6 h-6"></i></button>
                    <h1 class="ml-4 lg:ml-0 text-2xl font-bold text-gray-900">จัดการผู้ใช้งานระบบ</h1>
                </div>
                <button onclick="openAddModal()" class="bg-blue-500 hover:bg-blue-600 text-white font-medium py-2 px-4 rounded-lg transition duration-200 flex items-center">
                    <i data-lucide="plus" class="w-4 h-4 mr-2"></i> เพิ่มผู้ใช้งาน
                </button>
            </div>
        </header>

        <main class="p-6">
            <?php $message = get_message(); if ($message): ?>
            <div class="mb-6 bg-<?php echo $message['type'] == 'success' ? 'green' : 'red'; ?>-50 border border-<?php echo $message['type'] == 'success' ? 'green' : 'red'; ?>-200 text-<?php echo $message['type'] == 'success' ? 'green' : 'red'; ?>-700 px-4 py-3 rounded-lg">
                <div class="flex items-center"><i data-lucide="<?php echo $message['type'] == 'success' ? 'check-circle' : 'alert-circle'; ?>" class="w-5 h-5 mr-2"></i><?php echo $message['message']; ?></div>
            </div>
            <?php endif; ?>

            <div class="bg-white rounded-xl shadow-sm border border-gray-100">
                <div class="p-6">
                    <table id="adminsTable" class="min-w-full bg-white">
                        <thead class="bg-blue-50">
                            <tr>
                                <th class="px-6 py-4 text-left text-sm font-semibold text-blue-800 uppercase tracking-wider">โปรไฟล์</th>
                                <th class="px-6 py-4 text-left text-sm font-semibold text-blue-800 uppercase tracking-wider">ชื่อ-นามสกุล</th>
                                <th class="px-6 py-4 text-left text-sm font-semibold text-blue-800 uppercase tracking-wider">ชื่อผู้ใช้</th>
                                <th class="px-6 py-4 text-left text-sm font-semibold text-blue-800 uppercase tracking-wider">บทบาท</th>
                                <th class="px-6 py-4 text-left text-sm font-semibold text-blue-800 uppercase tracking-wider">การจัดการ</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-blue-100">
                            <?php while ($admin = mysqli_fetch_assoc($admins)): ?>
                            <tr class="hover:bg-blue-25 transition-colors">
                                <td class="px-6 py-4 whitespace-nowrap">
                                    <?php if (!empty($admin['profile_image'])): ?>
                                        <img src="uploads/<?php echo $admin['profile_image']; ?>" alt="Profile" class="w-10 h-10 rounded-full object-cover border border-gray-200">
                                    <?php else: ?>
                                        <div class="w-10 h-10 rounded-full bg-blue-100 flex items-center justify-center text-blue-600">
                                            <i data-lucide="user" class="w-5 h-5"></i>
                                        </div>
                                    <?php endif; ?>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap">
                                    <div class="text-sm font-semibold text-gray-900"><?php echo $admin['name']; ?></div>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap">
                                    <div class="text-sm text-gray-600"><?php echo $admin['username']; ?></div>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap">
                                    <?php if ($admin['role'] == 'super_admin'): ?>
                                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-purple-100 text-purple-800 border border-purple-200">
                                            <i data-lucide="crown" class="w-3 h-3 mr-1"></i> แอดมินหลัก
                                        </span>
                                    <?php elseif ($admin['role'] == 'student_committee'): ?>
                                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-green-100 text-green-800 border border-green-200">
                                            <i data-lucide="user" class="w-3 h-3 mr-1"></i> กรรมการนักเรียน
                                        </span>
                                    <?php else: ?>
                                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-blue-100 text-blue-800 border border-blue-200">
                                            <i data-lucide="shield" class="w-3 h-3 mr-1"></i> แอดมินทั่วไป
                                        </span>
                                    <?php endif; ?>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm font-medium space-x-2">
                                    <button onclick="openEditModal(<?php echo htmlspecialchars(json_encode($admin)); ?>)" 
                                            class="inline-flex items-center px-3 py-1 bg-blue-100 text-blue-700 rounded-lg hover:bg-blue-200 transition-colors">
                                        <i data-lucide="edit" class="w-4 h-4 mr-1"></i> แก้ไข
                                    </button>
                                    
                                    <?php if ($admin['role'] != 'super_admin'): ?>
                                        <button onclick="openResetModal(<?php echo $admin['id']; ?>, '<?php echo $admin['name']; ?>')"
                                                class="inline-flex items-center px-3 py-1 bg-yellow-100 text-yellow-700 rounded-lg hover:bg-yellow-200 transition-colors">
                                            <i data-lucide="key" class="w-4 h-4 mr-1"></i> รีเซ็ต
                                        </button>

                                        <button onclick="deleteAdmin(<?php echo $admin['id']; ?>)" 
                                                class="inline-flex items-center px-3 py-1 bg-red-100 text-red-700 rounded-lg hover:bg-red-200 transition-colors">
                                            <i data-lucide="trash-2" class="w-4 h-4 mr-1"></i> ลบ
                                        </button>
                                    <?php endif; ?>
                                </td>
                            </tr>
                            <?php endwhile; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </main>
    </div>

    <!-- Add/Edit Modal (With Image Upload) -->
    <div id="adminModal" class="fixed inset-0 bg-gray-600 bg-opacity-50 overflow-y-auto h-full w-full hidden z-50">
        <div class="relative top-10 mx-auto p-5 border w-96 shadow-lg rounded-md bg-white">
            <h3 class="text-lg font-bold text-gray-900 mb-4" id="modalTitle">เพิ่มผู้ใช้งาน</h3>
            
            <!-- เพิ่ม enctype เพื่อรองรับการอัปโหลดไฟล์ -->
            <form id="adminForm" method="POST" enctype="multipart/form-data">
                <input type="hidden" name="action" id="formAction" value="add">
                <input type="hidden" name="id" id="adminId">
                
                <!-- ส่วนอัปโหลดรูปภาพ -->
                <div class="mb-4 text-center">
                    <div class="relative w-24 h-24 mx-auto mb-2">
                        <img id="imagePreview" src="https://via.placeholder.com/150?text=Profile" alt="Preview" class="w-24 h-24 rounded-full object-cover border-2 border-gray-200">
                        <label for="profile_image" class="absolute bottom-0 right-0 bg-blue-500 rounded-full p-1 cursor-pointer hover:bg-blue-600 text-white border-2 border-white">
                            <i data-lucide="camera" class="w-4 h-4"></i>
                        </label>
                    </div>
                    <input type="file" id="profile_image" name="profile_image" accept="image/*" class="hidden" onchange="previewImage(this)">
                    <p class="text-xs text-gray-500">คลิกที่ไอคอนกล้องเพื่อเปลี่ยนรูป (Optional)</p>
                </div>

                <div class="mb-4">
                    <label class="block text-sm font-medium text-gray-700 mb-2">ชื่อ-นามสกุล</label>
                    <input type="text" id="name" name="name" class="w-full px-3 py-2 border rounded-md focus:ring-blue-500 focus:border-blue-500" required>
                </div>
                <div class="mb-4">
                    <label class="block text-sm font-medium text-gray-700 mb-2">ชื่อผู้ใช้</label>
                    <input type="text" id="username" name="username" class="w-full px-3 py-2 border rounded-md focus:ring-blue-500 focus:border-blue-500" required>
                </div>
                
                <div class="mb-4">
                    <label class="block text-sm font-medium text-gray-700 mb-2">บทบาท</label>
                    <select id="role" name="role" class="w-full px-3 py-2 border rounded-md focus:ring-blue-500 focus:border-blue-500">
                        <option value="admin">แอดมินทั่วไป (Full Access)</option>
                        <option value="student_committee">กรรมการนักเรียน (Scan + Reports Only)</option>
                    </select>
                </div>

                <div class="mb-6" id="passwordField">
                    <label class="block text-sm font-medium text-gray-700 mb-2">รหัสผ่าน</label>
                    <input type="password" id="password" name="password" class="w-full px-3 py-2 border rounded-md focus:ring-blue-500 focus:border-blue-500" required>
                </div>
                
                <div class="flex justify-end space-x-3">
                    <button type="button" onclick="closeModal('adminModal')" class="px-4 py-2 bg-gray-200 rounded-md hover:bg-gray-300">ยกเลิก</button>
                    <button type="submit" class="px-4 py-2 text-white bg-blue-500 rounded-md hover:bg-blue-600">บันทึก</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Reset Password Modal (Same as before) -->
    <div id="resetModal" class="fixed inset-0 bg-gray-600 bg-opacity-50 overflow-y-auto h-full w-full hidden z-50">
        <div class="relative top-20 mx-auto p-5 border w-96 shadow-lg rounded-md bg-white">
            <h3 class="text-lg font-bold text-gray-900 mb-4">รีเซ็ทรหัสผ่าน</h3>
            <p class="text-sm text-gray-600 mb-4">กำลังรีเซ็ทรหัสผ่านสำหรับ: <span id="resetAdminName" class="font-bold"></span></p>
            <form method="POST">
                <input type="hidden" name="action" value="reset_password">
                <input type="hidden" name="id" id="resetAdminId">
                <div class="mb-6">
                    <label class="block text-sm font-medium text-gray-700 mb-2">รหัสผ่านใหม่</label>
                    <input type="password" name="new_password" class="w-full px-3 py-2 border rounded-md focus:ring-yellow-500 focus:border-yellow-500" required placeholder="กรอกรหัสผ่านใหม่">
                </div>
                <div class="flex justify-end space-x-3">
                    <button type="button" onclick="closeModal('resetModal')" class="px-4 py-2 bg-gray-200 rounded-md hover:bg-gray-300">ยกเลิก</button>
                    <button type="submit" class="px-4 py-2 text-white bg-yellow-500 rounded-md hover:bg-yellow-600">ยืนยันการรีเซ็ต</button>
                </div>
            </form>
        </div>
    </div>

    <script>
        lucide.createIcons();
        
        $(document).ready(function() {
            $('#adminsTable').DataTable({
                language: { url: 'https://cdn.datatables.net/plug-ins/1.13.6/i18n/th.json' },
                responsive: true
            });
        });

        function toggleSidebar() {
            document.getElementById('sidebar').classList.toggle('-translate-x-full');
        }

        // ฟังก์ชัน Preview รูปภาพ
        function previewImage(input) {
            if (input.files && input.files[0]) {
                var reader = new FileReader();
                reader.onload = function(e) {
                    document.getElementById('imagePreview').src = e.target.result;
                }
                reader.readAsDataURL(input.files[0]);
            }
        }

        function openAddModal() {
            document.getElementById('modalTitle').textContent = 'เพิ่มผู้ใช้งาน';
            document.getElementById('formAction').value = 'add';
            document.getElementById('adminForm').reset();
            
            // รีเซ็ตรูปภาพ Preview
            document.getElementById('imagePreview').src = 'https://via.placeholder.com/150?text=Profile';
            
            const pwField = document.getElementById('passwordField');
            pwField.style.display = 'block';
            document.getElementById('password').required = true;
            
            const roleSelect = document.getElementById('role');
            roleSelect.disabled = false;
            for (let i = 0; i < roleSelect.options.length; i++) {
                if (roleSelect.options[i].value === 'super_admin') {
                    roleSelect.remove(i);
                    break;
                }
            }
            roleSelect.value = 'admin';
            
            document.getElementById('adminModal').classList.remove('hidden');
        }

        function openEditModal(admin) {
            document.getElementById('modalTitle').textContent = 'แก้ไขข้อมูลผู้ใช้งาน';
            document.getElementById('formAction').value = 'edit';
            document.getElementById('adminId').value = admin.id;
            document.getElementById('name').value = admin.name;
            document.getElementById('username').value = admin.username;
            
            // ตั้งค่ารูปภาพ Preview จากข้อมูลเดิม
            if (admin.profile_image) {
                document.getElementById('imagePreview').src = 'uploads/' + admin.profile_image;
            } else {
                document.getElementById('imagePreview').src = 'https://via.placeholder.com/150?text=Profile';
            }
            
            document.getElementById('passwordField').style.display = 'none';
            document.getElementById('password').required = false;
            
            const roleSelect = document.getElementById('role');
            for (let i = 0; i < roleSelect.options.length; i++) {
                if (roleSelect.options[i].value === 'super_admin') {
                    roleSelect.remove(i);
                    break;
                }
            }

            if (admin.role === 'super_admin') {
                let opt = document.createElement('option');
                opt.value = 'super_admin';
                opt.innerHTML = 'แอดมินหลัก';
                roleSelect.appendChild(opt);
                roleSelect.value = 'super_admin';
                roleSelect.disabled = true;
            } else {
                roleSelect.value = admin.role;
                roleSelect.disabled = false;
            }
            
            document.getElementById('adminModal').classList.remove('hidden');
        }

        function openResetModal(id, name) {
            document.getElementById('resetAdminId').value = id;
            document.getElementById('resetAdminName').textContent = name;
            document.getElementById('resetModal').classList.remove('hidden');
        }

        function closeModal(modalId) {
            document.getElementById(modalId).classList.add('hidden');
        }

        function deleteAdmin(id) {
            if(confirm('คุณแน่ใจหรือไม่ที่จะลบผู้ใช้นี้?')) {
                const form = document.createElement('form');
                form.method = 'POST';
                form.innerHTML = `<input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="${id}">`;
                document.body.appendChild(form);
                form.submit();
            }
        }
        
        window.onclick = function(event) {
            if (event.target.id === 'adminModal') closeModal('adminModal');
            if (event.target.id === 'resetModal') closeModal('resetModal');
        }
    </script>
</body>
</html>