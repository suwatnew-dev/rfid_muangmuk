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
            case 'import_csv':
                $academic_year_id = (int)$_POST['academic_year_id'];
                $department_id = (int)$_POST['department_id'];
                $teacher_id = (int)$_POST['teacher_id'];
                
                if (isset($_FILES['csv_file']) && $_FILES['csv_file']['error'] == 0) {
                    $file_path = $_FILES['csv_file']['tmp_name'];
                    
                    if (($handle = fopen($file_path, "r")) !== FALSE) {
                        $success_count = 0;
                        $error_count = 0;
                        $line_number = 0;
                        
                        while (($data = fgetcsv($handle, 1000, ",")) !== FALSE) {
                            $line_number++;
                            
                            // Skip header row
                            if ($line_number == 1) {
                                continue;
                            }
                            
                            if (count($data) >= 2) {
                                $student_code = trim($data[0]);
                                $name = trim($data[1]);
                                
                                if (!empty($student_code) && !empty($name)) {
                                    $query = "INSERT INTO students (student_code, name, academic_year_id, department_id, teacher_id) VALUES (?, ?, ?, ?, ?)";
                                    $stmt = mysqli_prepare($connection, $query);
                                    mysqli_stmt_bind_param($stmt, "ssiii", $student_code, $name, $academic_year_id, $department_id, $teacher_id);
                                    
                                    if (mysqli_stmt_execute($stmt)) {
                                        $success_count++;
                                    } else {
                                        $error_count++;
                                    }
                                }
                            }
                        }
                        fclose($handle);
                        
                        set_message("นำเข้าข้อมูลสำเร็จ {$success_count} รายการ" . ($error_count > 0 ? " มีข้อผิดพลาด {$error_count} รายการ" : ""), 'success');
                    } else {
                        set_message('ไม่สามารถอ่านไฟล์ CSV ได้', 'error');
                    }
                } else {
                    set_message('กรุณาเลือกไฟล์ CSV', 'error');
                }
                break;
                
            case 'add':
                $student_code = clean_input($_POST['student_code']);
                $name = clean_input($_POST['name']);
                $rfid_card = clean_input($_POST['rfid_card']);
                $academic_year_id = (int)$_POST['academic_year_id'];
                $department_id = (int)$_POST['department_id'];
                $teacher_id = (int)$_POST['teacher_id'];
                
                // ตรวจสอบข้อมูลที่จำเป็น
                if (empty($student_code) || empty($name) || $academic_year_id <= 0 || $department_id <= 0 || $teacher_id <= 0) {
                    set_message('กรุณากรอกข้อมูลที่จำเป็นให้ครบถ้วน', 'error');
                    break;
                }
                
                // ตรวจสอบรหัสนักเรียนซ้ำ
                $check_code_query = "SELECT id FROM students WHERE student_code = ?";
                $check_stmt = mysqli_prepare($connection, $check_code_query);
                mysqli_stmt_bind_param($check_stmt, "s", $student_code);
                mysqli_stmt_execute($check_stmt);
                $check_result = mysqli_stmt_get_result($check_stmt);
                
                if (mysqli_num_rows($check_result) > 0) {
                    set_message('รหัสนักเรียนนี้มีอยู่แล้ว กรุณาใช้รหัสอื่น', 'error');
                    break;
                }
                
                // ตรวจสอบ RFID ซ้ำ (ถ้ามีการกรอก)
                if (!empty($rfid_card)) {
                    $check_rfid_query = "SELECT id FROM students WHERE rfid_card = ?";
                    $check_rfid_stmt = mysqli_prepare($connection, $check_rfid_query);
                    mysqli_stmt_bind_param($check_rfid_stmt, "s", $rfid_card);
                    mysqli_stmt_execute($check_rfid_stmt);
                    $check_rfid_result = mysqli_stmt_get_result($check_rfid_stmt);
                    
                    if (mysqli_num_rows($check_rfid_result) > 0) {
                        set_message('RFID นี้มีอยู่แล้ว กรุณาใช้ RFID อื่น', 'error');
                        break;
                    }
                }
                
                // Handle photo upload
                $photo_name = '';
                if (isset($_FILES['photo']) && $_FILES['photo']['error'] == 0) {
                    $allowed_types = ['image/jpeg', 'image/png', 'image/gif'];
                    $file_type = $_FILES['photo']['type'];
                    $file_size = $_FILES['photo']['size'];
                    
                    if (in_array($file_type, $allowed_types) && $file_size <= MAX_FILE_SIZE) {
                        $extension = pathinfo($_FILES['photo']['name'], PATHINFO_EXTENSION);
                        $photo_name = $student_code . '_' . time() . '.' . $extension;
                        if (!move_uploaded_file($_FILES['photo']['tmp_name'], UPLOAD_PATH . 'students/' . $photo_name)) {
                            $photo_name = ''; // Reset if upload failed
                            set_message('ไม่สามารถอัปโหลดรูปภาพได้ แต่จะเพิ่มข้อมูลโดยไม่มีรูปภาพ', 'warning');
                        }
                    } else {
                        set_message('รูปภาพไม่ถูกต้อง (รองรับเฉพาะ JPG, PNG, GIF และขนาดไม่เกิน 5MB)', 'error');
                        break;
                    }
                }
                
                // Handle empty RFID card
                $rfid_value = !empty($rfid_card) ? $rfid_card : null;
                
                // เพิ่มข้อมูล - ต้องใส่ค่า is_active ด้วย
                $query = "INSERT INTO students (student_code, name, rfid_card, photo, academic_year_id, department_id, teacher_id, is_active) VALUES (?, ?, ?, ?, ?, ?, ?, ?)";
                $stmt = mysqli_prepare($connection, $query);
                $is_active = 1; // นักเรียนใหม่จะเป็น active โดยค่าเริ่มต้น
                mysqli_stmt_bind_param($stmt, "ssssiiii", $student_code, $name, $rfid_value, $photo_name, $academic_year_id, $department_id, $teacher_id, $is_active);
                
                if (mysqli_stmt_execute($stmt)) {
                    set_message('เพิ่มนักเรียนสำเร็จ', 'success');
                } else {
                    // Delete uploaded photo if database insert failed
                    if ($photo_name && file_exists(UPLOAD_PATH . 'students/' . $photo_name)) {
                        unlink(UPLOAD_PATH . 'students/' . $photo_name);
                    }
                    set_message('เกิดข้อผิดพลาดในการเพิ่มนักเรียน: ' . mysqli_error($connection), 'error');
                }
                break;
                
            case 'edit':
                $id = (int)$_POST['id'];
                $student_code = clean_input($_POST['student_code']);
                $name = clean_input($_POST['name']);
                $rfid_card = clean_input($_POST['rfid_card']);
                $academic_year_id = (int)$_POST['academic_year_id'];
                $department_id = (int)$_POST['department_id'];
                $teacher_id = (int)$_POST['teacher_id'];
                $is_active = isset($_POST['is_active']) ? 1 : 0;
                
                // Debug - ให้ดูข้อมูลที่ส่งมา
                error_log("Edit Debug - ID: $id, Code: $student_code, Name: $name, AY: $academic_year_id, Dept: $department_id, Teacher: $teacher_id, Active: $is_active");
                
                // ตรวจสอบว่ามี ID ที่ถูกต้องหรือไม่
                if ($id <= 0) {
                    set_message('ไม่พบข้อมูลนักเรียน (ID ไม่ถูกต้อง)', 'error');
                    break;
                }
                
                // ตรวจสอบข้อมูลที่จำเป็น
                if (empty($student_code) || empty($name) || $academic_year_id <= 0 || $department_id <= 0 || $teacher_id <= 0) {
                    set_message('กรุณากรอกข้อมูลที่จำเป็นให้ครบถ้วน', 'error');
                    break;
                }
                
                // ตรวจสอบว่ารหัสนักเรียนซ้ำหรือไม่ (ยกเว้นตัวเอง)
                $check_code_query = "SELECT id FROM students WHERE student_code = ? AND id != ?";
                $check_stmt = mysqli_prepare($connection, $check_code_query);
                
                if ($check_stmt === false) {
                    set_message('เกิดข้อผิดพลาดในการตรวจสอบรหัสนักเรียน: ' . mysqli_error($connection), 'error');
                    break;
                }
                
                mysqli_stmt_bind_param($check_stmt, "si", $student_code, $id);
                mysqli_stmt_execute($check_stmt);
                $check_result = mysqli_stmt_get_result($check_stmt);
                
                if (mysqli_num_rows($check_result) > 0) {
                    set_message('รหัสนักเรียนนี้มีอยู่แล้ว กรุณาใช้รหัสอื่น', 'error');
                    break;
                }
                
                // ตรวจสอบว่า RFID ซ้ำหรือไม่ (ถ้ามีการกรอก RFID และยกเว้นตัวเอง)
                if (!empty($rfid_card)) {
                    $check_rfid_query = "SELECT id FROM students WHERE rfid_card = ? AND id != ?";
                    $check_rfid_stmt = mysqli_prepare($connection, $check_rfid_query);
                    
                    if ($check_rfid_stmt === false) {
                        set_message('เกิดข้อผิดพลาดในการตรวจสอบ RFID: ' . mysqli_error($connection), 'error');
                        break;
                    }
                    
                    mysqli_stmt_bind_param($check_rfid_stmt, "si", $rfid_card, $id);
                    mysqli_stmt_execute($check_rfid_stmt);
                    $check_rfid_result = mysqli_stmt_get_result($check_rfid_stmt);
                    
                    if (mysqli_num_rows($check_rfid_result) > 0) {
                        set_message('RFID นี้มีอยู่แล้ว กรุณาใช้ RFID อื่น', 'error');
                        break;
                    }
                }
                
                // ดึงข้อมูลเดิมมาก่อน
                $current_photo_query = "SELECT photo FROM students WHERE id = ?";
                $current_stmt = mysqli_prepare($connection, $current_photo_query);
                
                if ($current_stmt === false) {
                    set_message('เกิดข้อผิดพลาดในการดึงข้อมูลเดิม: ' . mysqli_error($connection), 'error');
                    break;
                }
                
                mysqli_stmt_bind_param($current_stmt, "i", $id);
                mysqli_stmt_execute($current_stmt);
                $current_result = mysqli_stmt_get_result($current_stmt);
                
                if (mysqli_num_rows($current_result) == 0) {
                    set_message('ไม่พบข้อมูลนักเรียนในระบบ', 'error');
                    break;
                }
                
                $current = mysqli_fetch_assoc($current_result);
                $photo_name = $current['photo'];
                
                // Handle photo upload
                if (isset($_FILES['photo']) && $_FILES['photo']['error'] == 0) {
                    $allowed_types = ['image/jpeg', 'image/png', 'image/gif'];
                    $file_type = $_FILES['photo']['type'];
                    $file_size = $_FILES['photo']['size'];
                    
                    if (in_array($file_type, $allowed_types) && $file_size <= MAX_FILE_SIZE) {
                        // Delete old photo
                        if ($photo_name && file_exists(UPLOAD_PATH . 'students/' . $photo_name)) {
                            unlink(UPLOAD_PATH . 'students/' . $photo_name);
                        }
                        
                        $extension = pathinfo($_FILES['photo']['name'], PATHINFO_EXTENSION);
                        $photo_name = $student_code . '_' . time() . '.' . $extension;
                        if (!move_uploaded_file($_FILES['photo']['tmp_name'], UPLOAD_PATH . 'students/' . $photo_name)) {
                            $photo_name = $current['photo']; // Keep old photo if upload failed
                            set_message('ไม่สามารถอัปโหลดรูปภาพได้ แต่ข้อมูลอื่นได้รับการอัปเดตแล้ว', 'warning');
                        }
                    } else {
                        set_message('รูปภาพไม่ถูกต้อง (รองรับเฉพาะ JPG, PNG, GIF และขนาดไม่เกิน 5MB)', 'error');
                        break;
                    }
                }
                
                // Handle empty RFID card
                $rfid_value = !empty($rfid_card) ? $rfid_card : null;
                
                // อัปเดตข้อมูล - แก้ไข parameter binding ให้ถูกต้อง
                $query = "UPDATE students SET student_code = ?, name = ?, rfid_card = ?, photo = ?, academic_year_id = ?, department_id = ?, teacher_id = ?, is_active = ? WHERE id = ?";
                $stmt = mysqli_prepare($connection, $query);
                
                if ($stmt === false) {
                    set_message('เกิดข้อผิดพลาดในการเตรียม SQL: ' . mysqli_error($connection), 'error');
                    break;
                }
                
                // Debug - ให้ดูข้อมูลที่จะ bind
                error_log("Binding params - Code: $student_code, Name: $name, RFID: $rfid_value, Photo: $photo_name, AY: $academic_year_id, Dept: $department_id, Teacher: $teacher_id, Active: $is_active, ID: $id");
                
                // แก้ไข parameter binding - ต้องมี 9 parameters
                $bind_result = mysqli_stmt_bind_param($stmt, "ssssiiiii", $student_code, $name, $rfid_value, $photo_name, $academic_year_id, $department_id, $teacher_id, $is_active, $id);
                
                if ($bind_result === false) {
                    set_message('เกิดข้อผิดพลาดในการ bind parameters: ' . mysqli_stmt_error($stmt), 'error');
                    break;
                }
                
                $execute_result = mysqli_stmt_execute($stmt);
                
                if ($execute_result) {
                    // ตรวจสอบว่ามีการอัปเดตจริงหรือไม่
                    $affected_rows = mysqli_stmt_affected_rows($stmt);
                    error_log("Affected rows: $affected_rows");
                    
                    if ($affected_rows > 0) {
                        set_message('แก้ไขข้อมูลนักเรียนสำเร็จ', 'success');
                    } else {
                        set_message('ไม่มีการเปลี่ยนแปลงข้อมูล หรือข้อมูลเหมือนเดิม', 'info');
                    }
                } else {
                    // Log error for debugging
                    $error_msg = mysqli_stmt_error($stmt);
                    error_log("MySQL Execute Error: " . $error_msg);
                    set_message('เกิดข้อผิดพลาดในการแก้ไขข้อมูล: ' . $error_msg, 'error');
                }
                break;
                
            case 'delete':
                $id = (int)$_POST['id'];
                if ($id > 0) {
                    // Get photo to delete
                    $photo_query = "SELECT photo FROM students WHERE id = ?";
                    $stmt = mysqli_prepare($connection, $photo_query);
                    mysqli_stmt_bind_param($stmt, "i", $id);
                    mysqli_stmt_execute($stmt);
                    $result = mysqli_stmt_get_result($stmt);
                    $student = mysqli_fetch_assoc($result);
                    
                    $delete_query = "DELETE FROM students WHERE id = ?";
                    $stmt = mysqli_prepare($connection, $delete_query);
                    mysqli_stmt_bind_param($stmt, "i", $id);
                    
                    if (mysqli_stmt_execute($stmt)) {
                        // Delete photo file
                        if ($student['photo'] && file_exists(UPLOAD_PATH . 'students/' . $student['photo'])) {
                            unlink(UPLOAD_PATH . 'students/' . $student['photo']);
                        }
                        
                        set_message('ลบนักเรียนสำเร็จ', 'success');
                    } else {
                        set_message('เกิดข้อผิดพลาดในการลบนักเรียน', 'error');
                    }
                }
                break;
        }
    }
    
    header('Location: manage_students.php');
    exit();
}

// Get students with related data
$query = "SELECT s.*, d.department_name, ay.year_name, t.name as teacher_name,
                 COUNT(al.id) as attendance_count
          FROM students s 
          JOIN departments d ON s.department_id = d.id
          JOIN academic_years ay ON s.academic_year_id = ay.id
          JOIN teachers t ON s.teacher_id = t.id
          LEFT JOIN attendance_logs al ON s.id = al.student_id
          GROUP BY s.id
          ORDER BY s.student_code";
$students = mysqli_query($connection, $query);

// Get data for dropdowns
$years_query = "SELECT * FROM academic_years WHERE is_active = 1 ORDER BY year_name DESC";
$years = mysqli_query($connection, $years_query);

$departments_query = "SELECT * FROM departments WHERE is_active = 1 ORDER BY department_name";
$departments = mysqli_query($connection, $departments_query);

$teachers_query = "SELECT * FROM teachers WHERE is_active = 1 ORDER BY name";
$teachers = mysqli_query($connection, $teachers_query);
?>

<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>จัดการนักเรียน - ระบบสแกน RFID โรงเรียนเมืองมุกวิทยาคม</title>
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
            
            <a href="manage_teachers.php" class="flex items-center px-6 py-3 text-gray-600 hover:bg-gray-50 hover:text-gray-900">
                <i data-lucide="users" class="w-5 h-5 mr-3"></i>
                จัดการครู
            </a>
            
            <a href="manage_students.php" class="flex items-center px-6 py-3 text-blue-600 bg-blue-50 border-r-4 border-blue-600">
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
            <div class="flex flex-col sm:flex-row items-start sm:items-center justify-between px-6 py-4 space-y-3 sm:space-y-0">
                <div class="flex items-center">
                    <button class="lg:hidden text-gray-500 hover:text-gray-700" onclick="toggleSidebar()">
                        <i data-lucide="menu" class="w-6 h-6"></i>
                    </button>
                    <h1 class="ml-4 lg:ml-0 text-2xl font-bold text-gray-900">จัดการนักเรียน</h1>
                </div>
                <div class="flex space-x-3">
                    <button onclick="openImportModal()" class="bg-green-500 hover:bg-green-600 text-white font-medium py-2 px-4 rounded-lg transition duration-200 flex items-center">
                        <i data-lucide="upload" class="w-4 h-4 mr-2"></i>
                        นำเข้า CSV
                    </button>
                    <button onclick="openAddModal()" class="bg-blue-500 hover:bg-blue-600 text-white font-medium py-2 px-4 rounded-lg transition duration-200 flex items-center">
                        <i data-lucide="plus" class="w-4 h-4 mr-2"></i>
                        เพิ่มนักเรียน
                    </button>
                </div>
            </div>
        </header>

        <!-- Page Content -->
        <main class="p-6">
            <!-- Messages -->
            <?php
            $message = get_message();
            if ($message):
                $color_map = [
                    'success' => 'green',
                    'error' => 'red', 
                    'warning' => 'yellow',
                    'info' => 'blue'
                ];
                $color = $color_map[$message['type']] ?? 'blue';
                $icon_map = [
                    'success' => 'check-circle',
                    'error' => 'alert-circle',
                    'warning' => 'alert-triangle', 
                    'info' => 'info'
                ];
                $icon = $icon_map[$message['type']] ?? 'info';
            ?>
            <div class="mb-6 bg-<?php echo $color; ?>-50 border border-<?php echo $color; ?>-200 text-<?php echo $color; ?>-700 px-4 py-3 rounded-lg">
                <div class="flex items-center">
                    <i data-lucide="<?php echo $icon; ?>" class="w-5 h-5 mr-2"></i>
                    <?php echo $message['message']; ?>
                </div>
            </div>
            <?php endif; ?>

            <!-- Students Table -->
            <div class="bg-white rounded-xl shadow-sm border border-gray-100">
                <div class="px-6 py-4 border-b border-gray-200">
                    <h2 class="text-lg font-semibold text-gray-900">รายการนักเรียน</h2>
                </div>
                
                <div class="p-6">
                    <div class="overflow-x-auto">
                        <table id="studentsTable" class="min-w-full bg-white">
                            <thead class="bg-blue-50">
                                <tr>
                                    <th class="px-6 py-4 text-left text-sm font-semibold text-blue-800 uppercase tracking-wider">รูป</th>
                                    <th class="px-6 py-4 text-left text-sm font-semibold text-blue-800 uppercase tracking-wider">รหัส</th>
                                    <th class="px-6 py-4 text-left text-sm font-semibold text-blue-800 uppercase tracking-wider">ชื่อ-สกุล</th>
                                    <th class="px-6 py-4 text-left text-sm font-semibold text-blue-800 uppercase tracking-wider">RFID</th>
                                    <th class="px-6 py-4 text-left text-sm font-semibold text-blue-800 uppercase tracking-wider">ระดับชั้น</th>
                                    <th class="px-6 py-4 text-left text-sm font-semibold text-blue-800 uppercase tracking-wider">ปีการศึกษา</th>
                                    <th class="px-6 py-4 text-left text-sm font-semibold text-blue-800 uppercase tracking-wider">ครู</th>
                                    <th class="px-6 py-4 text-left text-sm font-semibold text-blue-800 uppercase tracking-wider">เข้าออก</th>
                                    <th class="px-6 py-4 text-left text-sm font-semibold text-blue-800 uppercase tracking-wider">สถานะ</th>
                                    <th class="px-6 py-4 text-left text-sm font-semibold text-blue-800 uppercase tracking-wider">การจัดการ</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-blue-100">
                                <?php while ($student = mysqli_fetch_assoc($students)): ?>
                                <tr class="hover:bg-blue-25 transition-colors">
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        <?php if ($student['photo'] && file_exists(UPLOAD_PATH . 'students/' . $student['photo'])): ?>
                                        <img src="<?php echo UPLOAD_PATH . 'students/' . $student['photo']; ?>" 
                                             alt="<?php echo $student['name']; ?>" 
                                             class="w-10 h-10 rounded-full object-cover border-2 border-blue-200">
                                        <?php else: ?>
                                        <div class="w-10 h-10 bg-blue-100 rounded-full flex items-center justify-center border-2 border-blue-200">
                                            <i data-lucide="user" class="w-5 h-5 text-blue-600"></i>
                                        </div>
                                        <?php endif; ?>
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        <div class="text-sm font-semibold text-blue-900"><?php echo $student['student_code']; ?></div>
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        <div class="text-sm text-blue-800"><?php echo $student['name']; ?></div>
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        <div class="text-sm text-blue-800"><?php echo $student['rfid_card'] ? $student['rfid_card'] : '-'; ?></div>
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        <div class="text-sm text-blue-800"><?php echo $student['department_name']; ?></div>
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        <div class="text-sm text-blue-800"><?php echo $student['year_name']; ?></div>
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        <div class="text-sm text-blue-800"><?php echo $student['teacher_name']; ?></div>
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        <span class="inline-flex items-center px-3 py-1 rounded-full text-sm font-medium bg-purple-100 text-purple-700 border border-purple-200">
                                            <i data-lucide="activity" class="w-4 h-4 mr-1"></i>
                                            <?php echo number_format($student['attendance_count']); ?> ครั้ง
                                        </span>
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        <span class="inline-flex items-center px-3 py-1 rounded-full text-sm font-medium <?php echo $student['is_active'] ? 'bg-green-100 text-green-700 border border-green-200' : 'bg-orange-100 text-orange-700 border border-orange-200'; ?>">
                                            <i data-lucide="<?php echo $student['is_active'] ? 'check-circle' : 'pause-circle'; ?>" class="w-4 h-4 mr-1"></i>
                                            <?php echo $student['is_active'] ? 'ใช้งาน' : 'ปิดใช้งาน'; ?>
                                        </span>
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap text-sm font-medium space-x-3">
                                        <button onclick="openEditModal(<?php echo htmlspecialchars(json_encode($student)); ?>)" 
                                                class="inline-flex items-center px-3 py-1 bg-blue-100 text-blue-700 rounded-lg hover:bg-blue-200 transition-colors">
                                            <i data-lucide="edit" class="w-4 h-4 mr-1"></i>
                                            แก้ไข
                                        </button>
                                        <button onclick="deleteStudent(<?php echo $student['id']; ?>)" 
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
            </div>
        </main>
    </div>

    <!-- Import CSV Modal -->
    <div id="importModal" class="fixed inset-0 bg-gray-600 bg-opacity-50 overflow-y-auto h-full w-full hidden">
        <div class="relative top-20 mx-auto p-5 border w-96 shadow-lg rounded-md bg-white">
            <div class="mt-3">
                <h3 class="text-lg font-bold text-gray-900 mb-4">นำเข้าข้อมูลจาก CSV</h3>
                <form id="importForm" method="POST" enctype="multipart/form-data">
                    <input type="hidden" name="action" value="import_csv">
                    
                    <div class="mb-4">
                        <label for="import_academic_year_id" class="block text-sm font-medium text-gray-700 mb-2">ปีการศึกษา</label>
                        <select id="import_academic_year_id" name="academic_year_id" 
                               class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500 focus:border-transparent" required>
                            <option value="">เลือกปีการศึกษา</option>
                            <?php 
                            mysqli_data_seek($years, 0);
                            while ($year = mysqli_fetch_assoc($years)): 
                            ?>
                            <option value="<?php echo $year['id']; ?>"><?php echo $year['year_name']; ?></option>
                            <?php endwhile; ?>
                        </select>
                    </div>
                    
                    <div class="mb-4">
                        <label for="import_department_id" class="block text-sm font-medium text-gray-700 mb-2">ระดับชั้น</label>
                        <select id="import_department_id" name="department_id" 
                               class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500 focus:border-transparent" required>
                            <option value="">เลือกระดับชั้น</option>
                            <?php 
                            mysqli_data_seek($departments, 0);
                            while ($dept = mysqli_fetch_assoc($departments)): 
                            ?>
                            <option value="<?php echo $dept['id']; ?>"><?php echo $dept['department_name']; ?></option>
                            <?php endwhile; ?>
                        </select>
                    </div>
                    
                    <div class="mb-4">
                        <label for="import_teacher_id" class="block text-sm font-medium text-gray-700 mb-2">ครูที่ปรึกษา</label>
                        <select id="import_teacher_id" name="teacher_id" 
                               class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500 focus:border-transparent" required>
                            <option value="">เลือกครู</option>
                            <?php 
                            mysqli_data_seek($teachers, 0);
                            while ($teacher = mysqli_fetch_assoc($teachers)): 
                            ?>
                            <option value="<?php echo $teacher['id']; ?>"><?php echo $teacher['name']; ?></option>
                            <?php endwhile; ?>
                        </select>
                    </div>
                    
                    <div class="mb-4">
                        <label for="csv_file" class="block text-sm font-medium text-gray-700 mb-2">ไฟล์ CSV</label>
                        <input type="file" id="csv_file" name="csv_file" accept=".csv" 
                               class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500 focus:border-transparent" required>
                        <p class="text-xs text-gray-500 mt-1">รูปแบบ: รหัสนักเรียน,ชื่อ-สกุล</p>
                    </div>
                    
                    <div class="flex justify-end space-x-3">
                        <button type="button" onclick="closeImportModal()" 
                                class="px-4 py-2 text-sm font-medium text-gray-700 bg-gray-200 rounded-md hover:bg-gray-300">
                            ยกเลิก
                        </button>
                        <button type="submit" 
                                class="px-4 py-2 text-sm font-medium text-white bg-green-500 rounded-md hover:bg-green-600">
                            นำเข้าข้อมูล
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Add/Edit Student Modal -->
    <div id="studentModal" class="fixed inset-0 bg-gray-600 bg-opacity-50 overflow-y-auto h-full w-full hidden">
        <div class="relative top-10 mx-auto p-5 border w-[500px] shadow-lg rounded-md bg-white">
            <div class="mt-3">
                <h3 class="text-lg font-bold text-gray-900 mb-4" id="modalTitle">เพิ่มนักเรียน</h3>
                <form id="studentForm" method="POST" enctype="multipart/form-data">
                    <input type="hidden" name="action" id="formAction" value="add">
                    <input type="hidden" name="id" id="studentId">
                    
                    <div class="grid grid-cols-2 gap-4 mb-4">
                        <div>
                            <label for="student_code" class="block text-sm font-medium text-gray-700 mb-2">รหัสนักเรียน</label>
                            <input type="text" id="student_code" name="student_code" 
                                   class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500 focus:border-transparent"
                                   placeholder="เช่น 65123456789" required>
                        </div>
                        
                        <div>
                            <label for="name" class="block text-sm font-medium text-gray-700 mb-2">ชื่อ-สกุล</label>
                            <input type="text" id="name" name="name" 
                                   class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500 focus:border-transparent"
                                   placeholder="ชื่อ-สกุลนักเรียน" required>
                        </div>
                    </div>
                    
                    <div class="mb-4">
                        <label for="rfid_card" class="block text-sm font-medium text-gray-700 mb-2">RFID Card</label>
                        <input type="text" id="rfid_card" name="rfid_card" 
                               class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500 focus:border-transparent"
                               placeholder="รหัสบัตร RFID (ถ้ามี)">
                    </div>
                    
                    <div class="mb-4">
                        <label for="photo" class="block text-sm font-medium text-gray-700 mb-2">รูปภาพ</label>
                        <input type="file" id="photo" name="photo" accept="image/*" 
                               class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500 focus:border-transparent">
                        <div id="currentPhoto" class="mt-2 hidden">
                            <p class="text-sm text-gray-600">รูปปัจจุบัน:</p>
                            <img id="currentPhotoImg" src="" alt="รูปปัจจุบัน" class="w-20 h-20 rounded-lg object-cover mt-1">
                        </div>
                    </div>
                    
                    <div class="grid grid-cols-3 gap-4 mb-4">
                        <div>
                            <label for="academic_year_id" class="block text-sm font-medium text-gray-700 mb-2">ปีการศึกษา</label>
                            <select id="academic_year_id" name="academic_year_id" 
                                   class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500 focus:border-transparent" required>
                                <option value="">เลือกปีการศึกษา</option>
                                <?php 
                                mysqli_data_seek($years, 0);
                                while ($year = mysqli_fetch_assoc($years)): 
                                ?>
                                <option value="<?php echo $year['id']; ?>"><?php echo $year['year_name']; ?></option>
                                <?php endwhile; ?>
                            </select>
                        </div>
                        
                        <div>
                            <label for="department_id" class="block text-sm font-medium text-gray-700 mb-2">ระดับชั้น</label>
                            <select id="department_id" name="department_id" 
                                   class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500 focus:border-transparent" required>
                                <option value="">เลือกระดับชั้น</option>
                                <?php 
                                mysqli_data_seek($departments, 0);
                                while ($dept = mysqli_fetch_assoc($departments)): 
                                ?>
                                <option value="<?php echo $dept['id']; ?>"><?php echo $dept['department_name']; ?></option>
                                <?php endwhile; ?>
                            </select>
                        </div>
                        
                        <div>
                            <label for="teacher_id" class="block text-sm font-medium text-gray-700 mb-2">ครูที่ปรึกษา</label>
                            <select id="teacher_id" name="teacher_id" 
                                   class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500 focus:border-transparent" required>
                                <option value="">เลือกครู</option>
                                <?php 
                                mysqli_data_seek($teachers, 0);
                                while ($teacher = mysqli_fetch_assoc($teachers)): 
                                ?>
                                <option value="<?php echo $teacher['id']; ?>"><?php echo $teacher['name']; ?></option>
                                <?php endwhile; ?>
                            </select>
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
            $('#studentsTable').DataTable({
                language: {
                    url: 'https://cdn.datatables.net/plug-ins/1.13.6/i18n/th.json'
                },
                order: [[1, 'asc']],
                columnDefs: [
                    { orderable: false, targets: [0, 9] }
                ],
                scrollX: true,
                responsive: true,
                "drawCallback": function() {
                    // Apply custom styling after table draw
                    $('.dataTables_wrapper .dataTables_length select').addClass('bg-blue-50 border-blue-200 text-blue-800');
                    $('.dataTables_wrapper .dataTables_filter input').addClass('bg-blue-50 border-blue-200 text-blue-800');
                    $('.dataTables_wrapper .dataTables_info').addClass('text-blue-700');
                    $('.dataTables_wrapper .dataTables_paginate .paginate_button').addClass('text-blue-700 hover:text-blue-900');
                    $('.dataTables_wrapper .dataTables_paginate .paginate_button.current').addClass('bg-blue-100 text-blue-800 border-blue-200');
                    
                    // Re-initialize Lucide icons after DataTable redraw
                    lucide.createIcons();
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

        // Import modal functions
        function openImportModal() {
            document.getElementById('importModal').classList.remove('hidden');
        }

        function closeImportModal() {
            document.getElementById('importModal').classList.add('hidden');
        }

        // Student modal functions
        function openAddModal() {
            document.getElementById('modalTitle').textContent = 'เพิ่มนักศึกษา';
            document.getElementById('formAction').value = 'add';
            document.getElementById('studentForm').reset();
            document.getElementById('studentId').value = '';
            document.getElementById('statusField').style.display = 'none';
            document.getElementById('currentPhoto').classList.add('hidden');
            document.getElementById('studentModal').classList.remove('hidden');
        }

        function openEditModal(student) {
            console.log('Opening edit modal for student:', student); // Debug log
            
            document.getElementById('modalTitle').textContent = 'แก้ไขนักเรียน';
            document.getElementById('formAction').value = 'edit';
            document.getElementById('studentId').value = student.id;
            document.getElementById('student_code').value = student.student_code;
            document.getElementById('name').value = student.name;
            document.getElementById('rfid_card').value = student.rfid_card || '';
            document.getElementById('academic_year_id').value = student.academic_year_id;
            document.getElementById('department_id').value = student.department_id;
            document.getElementById('teacher_id').value = student.teacher_id;
            document.getElementById('is_active').checked = student.is_active == 1;
            document.getElementById('statusField').style.display = 'block';
            
            // Show current photo if exists
            if (student.photo && student.photo.trim() !== '') {
                document.getElementById('currentPhoto').classList.remove('hidden');
                document.getElementById('currentPhotoImg').src = 'uploads/students/' + student.photo;
            } else {
                document.getElementById('currentPhoto').classList.add('hidden');
            }
            
            document.getElementById('studentModal').classList.remove('hidden');
        }

        function closeModal() {
            document.getElementById('studentModal').classList.add('hidden');
        }

        function deleteStudent(id) {
            if (confirm('คุณแน่ใจหรือไม่ที่จะลบนักเรียนนี้?\nข้อมูลการเข้าออกทั้งหมดจะถูกลบด้วย')) {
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

        // Close modals when clicking outside
        document.getElementById('importModal').addEventListener('click', function(e) {
            if (e.target === this) {
                closeImportModal();
            }
        });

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
                    document.getElementById('currentPhoto').classList.remove('hidden');
                    document.getElementById('currentPhotoImg').src = e.target.result;
                };
                reader.readAsDataURL(file);
            }
        });

        // Form validation
        document.getElementById('studentForm').addEventListener('submit', function(e) {
            const action = document.getElementById('formAction').value;
            const studentCode = document.getElementById('student_code').value.trim();
            const name = document.getElementById('name').value.trim();
            const academicYear = document.getElementById('academic_year_id').value;
            const department = document.getElementById('department_id').value;
            const teacher = document.getElementById('teacher_id').value;
            
            if (!studentCode || !name || !academicYear || !department || !teacher) {
                alert('กรุณากรอกข้อมูลที่จำเป็นให้ครบถ้วน');
                e.preventDefault();
                return;
            }
            
            if (action === 'edit') {
                const studentId = document.getElementById('studentId').value;
                if (!studentId || studentId === '') {
                    alert('ไม่พบรหัสนักเรียนที่ต้องการแก้ไข');
                    e.preventDefault();
                    return;
                }
                console.log('Submitting edit form for student ID:', studentId); // Debug log
            }
        });
    </script>
</body>
</html>