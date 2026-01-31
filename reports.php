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

// Helper function for full Thai date format
// รูปแบบ d/m/Y (เช่น 01/01/2568)
function thai_date_full($date) {
    $timestamp = strtotime($date);
    $year = date('Y', $timestamp) + 543;
    return date('d/m/', $timestamp) . $year;
}

// ---------------------------------------------------------
// EXPORT PDF FUNCTIONALITY (Print Friendly Mode)
// ---------------------------------------------------------
if (isset($_GET['export']) && $_GET['export'] == 'pdf') {
    $report_type = isset($_GET['report_type']) ? clean_input($_GET['report_type']) : 'attendance';
    $start_date = isset($_GET['start_date']) ? clean_input($_GET['start_date']) : date('Y-m-d');
    $end_date = isset($_GET['end_date']) ? clean_input($_GET['end_date']) : date('Y-m-d');
    
    $department_id = isset($_GET['department_id']) ? (int)$_GET['department_id'] : 0;
    $teacher_id = isset($_GET['teacher_id']) ? (int)$_GET['teacher_id'] : 0;

    // Determine Report Title
    $report_title = "";
    switch ($report_type) {
        case 'attendance': $report_title = "รายงานการเข้าออกรายวัน"; break;
        case 'summary': $report_title = "รายงานสรุปการเข้าออก"; break;
        case 'late': $report_title = "รายงานการมาสายรายวัน"; break;
        case 'late_summary': $report_title = "รายงานสรุปการมาสาย"; break;
    }

    $date_range_text = "ช่วงวันที่ " . thai_date_full($start_date) . " - " . thai_date_full($end_date);
    ?>
    <!DOCTYPE html>
    <html lang="th">
    <head>
        <meta charset="UTF-8">
        <title><?php echo $report_title; ?></title>
        <!-- Use Sarabun font for best Thai PDF printing -->
        <link href="https://fonts.googleapis.com/css2?family=Sarabun:wght@400;700&display=swap" rel="stylesheet">
        <style>
            body {
                font-family: 'Sarabun', sans-serif;
                font-size: 14px;
                color: #000;
                background: #fff;
            }
            @page {
                size: A4 portrait;
                margin: 1.5cm;
                @top-right {
                    content: "หน้า " counter(page);
                    font-family: 'Sarabun', sans-serif;
                    font-size: 12px;
                }
            }
            .header { text-align: center; margin-bottom: 20px; }
            .header h1 { margin: 0; font-size: 20px; font-weight: bold; }
            .header p { margin: 5px 0 0; font-size: 16px; }
            table { width: 100%; border-collapse: collapse; margin-bottom: 20px; }
            th, td { border: 1px solid #000; padding: 6px 8px; text-align: left; vertical-align: top; }
            th { background-color: #f0f0f0; font-weight: bold; text-align: center; }
            thead { display: table-header-group; }
            tr { page-break-inside: avoid; }
            .text-center { text-align: center; }
            .text-right { text-align: right; }
            .text-red { color: red; }
            @media print {
                .no-print { display: none; }
            }
        </style>
    </head>
    <body onload="window.print()">
        
        <div class="no-print" style="position: fixed; top: 20px; right: 20px; background: #fff; padding: 10px; border: 1px solid #ccc; box-shadow: 0 2px 5px rgba(0,0,0,0.2); border-radius: 5px;">
            <button onclick="window.print()" style="cursor: pointer; padding: 5px 15px; font-size: 14px; background: #2563eb; color: white; border: none; border-radius: 4px;">พิมพ์ / บันทึกเป็น PDF</button>
            <button onclick="window.close()" style="cursor: pointer; padding: 5px 15px; font-size: 14px; background: #dc2626; color: white; border: none; border-radius: 4px; margin-left: 5px;">ปิดหน้าต่าง</button>
        </div>

        <div class="header">
            <h1><?php echo $report_title; ?></h1>
            <p><?php echo $date_range_text; ?></p>
        </div>

        <?php
        switch ($report_type) {
            case 'attendance':
                echo '<table>';
                echo '<thead><tr>
                        <th style="width: 15%">รหัสนักเรียน</th>
                        <th style="width: 25%">ชื่อ-สกุล</th>
                        <th style="width: 15%">ระดับชั้น</th>
                        <th style="width: 15%">วันที่</th>
                        <th style="width: 10%">เวลาเข้า</th>
                        <th style="width: 10%">เวลาออก</th>
                        <th style="width: 10%">สถานะ</th>
                      </tr></thead><tbody>';
                
                $query = "SELECT s.student_code, s.name, d.department_name, 
                                DATE(al.scan_time) as scan_date,
                                MIN(CASE WHEN al.scan_type = 'IN' THEN TIME(al.scan_time) END) as time_in,
                                MAX(CASE WHEN al.scan_type = 'OUT' THEN TIME(al.scan_time) END) as time_out
                          FROM attendance_logs al
                          JOIN students s ON al.student_id = s.id
                          JOIN departments d ON s.department_id = d.id
                          WHERE DATE(al.scan_time) BETWEEN ? AND ?";
                
                if ($_SESSION['user_role'] == 'teacher') {
                    $query .= " AND s.teacher_id = " . $_SESSION['user_id'];
                } elseif ($department_id > 0) {
                    $query .= " AND s.department_id = " . $department_id;
                }
                if ($teacher_id > 0) {
                    $query .= " AND s.teacher_id = " . $teacher_id;
                }
                
                $query .= " GROUP BY s.id, DATE(al.scan_time) ORDER BY scan_date DESC, s.student_code";
                
                $stmt = mysqli_prepare($connection, $query);
                mysqli_stmt_bind_param($stmt, "ss", $start_date, $end_date);
                mysqli_stmt_execute($stmt);
                $result = mysqli_stmt_get_result($stmt);
                
                while ($row = mysqli_fetch_assoc($result)) {
                    $status = 'ไม่มีข้อมูล';
                    $cutoff_late = '08:10:00';
                    $is_late = ($row['time_in'] && $row['time_in'] > $cutoff_late);

                    if ($row['time_in'] && $row['time_out']) {
                        $status = $is_late ? 'มาสาย' : 'ปกติ';
                    } elseif ($row['time_in']) {
                        $status = $is_late ? 'มาสาย (ยังไม่ออก)' : 'ยังไม่ออก';
                    } elseif ($row['time_out']) {
                        $status = 'มาสาย (ไม่เช็คเข้า)';
                    }
                    
                    echo '<tr>';
                    echo '<td class="text-center">' . $row['student_code'] . '</td>';
                    echo '<td>' . $row['name'] . '</td>';
                    echo '<td class="text-center">' . $row['department_name'] . '</td>';
                    echo '<td class="text-center">' . thai_date_full($row['scan_date']) . '</td>';
                    echo '<td class="text-center">' . ($row['time_in'] ? date('H:i', strtotime($row['time_in'])) : '-') . '</td>';
                    echo '<td class="text-center">' . ($row['time_out'] ? date('H:i', strtotime($row['time_out'])) : '-') . '</td>';
                    
                    $status_style = '';
                    if (strpos($status, 'มาสาย') !== false) {
                        $status_style = 'color: #d97706; font-weight: bold;';
                    } elseif ($status == 'ปกติ') {
                         $status_style = 'color: #059669;';
                    } elseif ($status == 'มาสาย (ไม่เช็คเข้า)') {
                         $status_style = 'color: #dc2626; font-weight: bold;';
                    }
                    
                    echo '<td class="text-center" style="' . $status_style . '">' . $status . '</td>';
                    echo '</tr>';
                }
                echo '</tbody></table>';
                break;
                
            case 'summary':
                // ... (Logic summary เดิม) ...
                echo '<table>';
                echo '<thead><tr>
                        <th>รหัสนักเรียน</th>
                        <th>ชื่อ-สกุล</th>
                        <th>ระดับชั้น</th>
                        <th>วันที่มา(วัน)</th>
                        <th>ครั้งที่เข้า</th>
                        <th>ครั้งที่ออก</th>
                      </tr></thead><tbody>';
                
                $query = "SELECT s.student_code, s.name, d.department_name,
                                COUNT(DISTINCT DATE(al.scan_time)) as days_count,
                                COUNT(CASE WHEN al.scan_type = 'IN' THEN 1 END) as in_count,
                                COUNT(CASE WHEN al.scan_type = 'OUT' THEN 1 END) as out_count
                          FROM students s
                          JOIN departments d ON s.department_id = d.id
                          LEFT JOIN attendance_logs al ON s.id = al.student_id 
                              AND DATE(al.scan_time) BETWEEN ? AND ?
                          WHERE s.is_active = 1";
                
                if ($_SESSION['user_role'] == 'teacher') {
                    $query .= " AND s.teacher_id = " . $_SESSION['user_id'];
                } elseif ($department_id > 0) {
                    $query .= " AND s.department_id = " . $department_id;
                }
                if ($teacher_id > 0) {
                    $query .= " AND s.teacher_id = " . $teacher_id;
                }
                
                $query .= " GROUP BY s.id ORDER BY s.student_code";
                
                $stmt = mysqli_prepare($connection, $query);
                mysqli_stmt_bind_param($stmt, "ss", $start_date, $end_date);
                mysqli_stmt_execute($stmt);
                $result = mysqli_stmt_get_result($stmt);
                
                while ($row = mysqli_fetch_assoc($result)) {
                    echo '<tr>';
                    echo '<td class="text-center">' . $row['student_code'] . '</td>';
                    echo '<td>' . $row['name'] . '</td>';
                    echo '<td class="text-center">' . $row['department_name'] . '</td>';
                    echo '<td class="text-center">' . $row['days_count'] . '</td>';
                    echo '<td class="text-center">' . $row['in_count'] . '</td>';
                    echo '<td class="text-center">' . $row['out_count'] . '</td>';
                    echo '</tr>';
                }
                echo '</tbody></table>';
                break;
    
            case 'late':
                // ปรับปรุง: ใช้การ Group เพื่อหาคนที่มีแต่เวลาออกด้วย
                echo '<table>';
                echo '<thead><tr>
                            <th>รหัสนักเรียน</th>
                            <th>ชื่อ-สกุล</th>
                            <th>ระดับชั้น</th>
                            <th>วันที่</th>
                            <th>เวลาที่มาถึง</th>
                            <th>สถานะ</th>
                        </tr></thead><tbody>';
                
                $query = "SELECT s.student_code, s.name, d.department_name, 
                                 DATE(al.scan_time) as scan_date,
                                 MIN(CASE WHEN al.scan_type = 'IN' THEN TIME(al.scan_time) END) as time_in,
                                 MAX(CASE WHEN al.scan_type = 'OUT' THEN TIME(al.scan_time) END) as time_out
                          FROM attendance_logs al
                          JOIN students s ON al.student_id = s.id
                          JOIN departments d ON s.department_id = d.id
                          WHERE DATE(al.scan_time) BETWEEN ? AND ?";
                
                if ($_SESSION['user_role'] == 'teacher') {
                    $query .= " AND s.teacher_id = " . $_SESSION['user_id'];
                } elseif ($department_id > 0) {
                    $query .= " AND s.department_id = " . $department_id;
                }
                if ($teacher_id > 0) {
                    $query .= " AND s.teacher_id = " . $teacher_id;
                }
                
                // กรองเอาเฉพาะ มาสาย (>08:10) หรือ ไม่มีเวลาเข้าแต่มีเวลาออก
                $query .= " GROUP BY s.id, DATE(al.scan_time) 
                            HAVING (time_in > '08:10:00') OR (time_in IS NULL AND time_out IS NOT NULL)
                            ORDER BY scan_date DESC, s.student_code";
                
                $stmt = mysqli_prepare($connection, $query);
                mysqli_stmt_bind_param($stmt, "ss", $start_date, $end_date);
                mysqli_stmt_execute($stmt);
                $result = mysqli_stmt_get_result($stmt);
                
                while ($row = mysqli_fetch_assoc($result)) {
                    $is_no_in = empty($row['time_in']) && !empty($row['time_out']);
                    $status_text = $is_no_in ? 'มาสาย (ไม่เช็คเข้า)' : 'มาสาย';
                    // ปรับปรุง: ถ้าไม่มีเวลาเข้า ให้ใช้เวลาออกแสดงแทน
                    $time_display = $is_no_in ? date('H:i:s', strtotime($row['time_out'])) : date('H:i:s', strtotime($row['time_in']));
                    
                    echo '<tr>';
                    echo '<td class="text-center">' . $row['student_code'] . '</td>';
                    echo '<td>' . $row['name'] . '</td>';
                    echo '<td class="text-center">' . $row['department_name'] . '</td>';
                    echo '<td class="text-center">' . thai_date_full($row['scan_date']) . '</td>';
                    echo '<td class="text-center">' . $time_display . '</td>';
                    echo '<td class="text-center text-red">' . $status_text . '</td>';
                    echo '</tr>';
                }
                echo '</tbody></table>';
                break;
    
            case 'late_summary':
                // ปรับปรุง: นับรวมคนที่ไม่มีเวลาเข้าด้วย
                echo '<table>';
                echo '<thead><tr>
                            <th>รหัสนักเรียน</th>
                            <th>ชื่อ-สกุล</th>
                            <th>ระดับชั้น</th>
                            <th>จำนวนครั้งที่มาสาย</th>
                        </tr></thead><tbody>';
                
                // ใช้ Derived Table เพื่อหาจำนวนครั้งที่มาสาย (รวมเคสไม่มีเวลาเข้า)
                $query = "SELECT s.student_code, s.name, d.department_name,
                                 SUM(CASE 
                                    WHEN daily.time_in_val > '08:10:00' THEN 1
                                    WHEN daily.time_in_val IS NULL AND daily.time_out_val IS NOT NULL THEN 1
                                    ELSE 0 
                                 END) as late_count
                          FROM students s
                          JOIN departments d ON s.department_id = d.id
                          JOIN (
                              SELECT student_id, DATE(scan_time) as s_date,
                                     MIN(CASE WHEN scan_type = 'IN' THEN TIME(scan_time) END) as time_in_val,
                                     MAX(CASE WHEN scan_type = 'OUT' THEN TIME(scan_time) END) as time_out_val
                              FROM attendance_logs
                              WHERE DATE(scan_time) BETWEEN ? AND ?
                              GROUP BY student_id, DATE(scan_time)
                          ) daily ON s.id = daily.student_id
                          WHERE s.is_active = 1";
                
                if ($_SESSION['user_role'] == 'teacher') {
                    $query .= " AND s.teacher_id = " . $_SESSION['user_id'];
                } elseif ($department_id > 0) {
                    $query .= " AND s.department_id = " . $department_id;
                }
                if ($teacher_id > 0) {
                    $query .= " AND s.teacher_id = " . $teacher_id;
                }
                
                $query .= " GROUP BY s.id HAVING late_count > 0 ORDER BY late_count DESC, s.student_code";
                
                $stmt = mysqli_prepare($connection, $query);
                mysqli_stmt_bind_param($stmt, "ss", $start_date, $end_date);
                mysqli_stmt_execute($stmt);
                $result = mysqli_stmt_get_result($stmt);
                
                while ($row = mysqli_fetch_assoc($result)) {
                    echo '<tr>';
                    echo '<td class="text-center">' . $row['student_code'] . '</td>';
                    echo '<td>' . $row['name'] . '</td>';
                    echo '<td class="text-center">' . $row['department_name'] . '</td>';
                    echo '<td class="text-center">' . number_format($row['late_count']) . '</td>';
                    echo '</tr>';
                }
                echo '</tbody></table>';
                break;
        }
        ?>
        
    </body>
    </html>
    <?php
    exit();
}

// ---------------------------------------------------------
// EXPORT EXCEL FUNCTIONALITY
// ---------------------------------------------------------
if (isset($_GET['export']) && $_GET['export'] == 'excel') {
    $report_type = isset($_GET['report_type']) ? clean_input($_GET['report_type']) : 'attendance';
    $start_date = isset($_GET['start_date']) ? clean_input($_GET['start_date']) : date('Y-m-d');
    $end_date = isset($_GET['end_date']) ? clean_input($_GET['end_date']) : date('Y-m-d');
    
    $department_id = isset($_GET['department_id']) ? (int)$_GET['department_id'] : 0;
    $teacher_id = isset($_GET['teacher_id']) ? (int)$_GET['teacher_id'] : 0;
    
    $filename = 'report_' . $report_type . '_' . date('Y-m-d') . '.xls';
    
    header('Content-Type: application/vnd.ms-excel');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Pragma: no-cache');
    header('Expires: 0');
    
    echo '<html xmlns:o="urn:schemas-microsoft-com:office:office" xmlns:x="urn:schemas-microsoft-com:office:excel" xmlns="http://www.w3.org/TR/REC-html40">';
    echo '<head><meta http-equiv="Content-Type" content="text/html; charset=utf-8"></head>';
    echo '<body>';
    
    switch ($report_type) {
        case 'attendance':
            echo '<table border="1">';
            echo '<tr>
                    <th>รหัสนักเรียน</th>
                    <th>ชื่อ-สกุล</th>
                    <th>ระดับชั้น</th>
                    <th>วันที่</th>
                    <th>เวลาเข้า</th>
                    <th>เวลาออก</th>
                    <th>สถานะ</th>
                  </tr>';
            
            $query = "SELECT s.student_code, s.name, d.department_name, 
                            DATE(al.scan_time) as scan_date,
                            MIN(CASE WHEN al.scan_type = 'IN' THEN TIME(al.scan_time) END) as time_in,
                            MAX(CASE WHEN al.scan_type = 'OUT' THEN TIME(al.scan_time) END) as time_out
                      FROM attendance_logs al
                      JOIN students s ON al.student_id = s.id
                      JOIN departments d ON s.department_id = d.id
                      WHERE DATE(al.scan_time) BETWEEN ? AND ?";
            
            if ($_SESSION['user_role'] == 'teacher') {
                $query .= " AND s.teacher_id = " . $_SESSION['user_id'];
            } elseif ($department_id > 0) {
                $query .= " AND s.department_id = " . $department_id;
            }
            if ($teacher_id > 0) {
                $query .= " AND s.teacher_id = " . $teacher_id;
            }
            
            $query .= " GROUP BY s.id, DATE(al.scan_time) ORDER BY scan_date DESC, s.student_code";
            
            $stmt = mysqli_prepare($connection, $query);
            mysqli_stmt_bind_param($stmt, "ss", $start_date, $end_date);
            mysqli_stmt_execute($stmt);
            $result = mysqli_stmt_get_result($stmt);
            
            while ($row = mysqli_fetch_assoc($result)) {
                $status = 'ไม่มีข้อมูล';
                $cutoff_late = '08:10:00';
                $is_late = ($row['time_in'] && $row['time_in'] > $cutoff_late);

                if ($row['time_in'] && $row['time_out']) {
                    $status = $is_late ? 'มาสาย' : 'ปกติ';
                } elseif ($row['time_in']) {
                    $status = $is_late ? 'มาสาย (ยังไม่ออก)' : 'ยังไม่ออก';
                } elseif ($row['time_out']) {
                    $status = 'มาสาย (ไม่เช็คเข้า)';
                }
                
                $color_style = '';
                if (strpos($status, 'มาสาย') !== false) {
                     $color_style = 'color: #FFA500; font-weight: bold;';
                     if ($status == 'มาสาย (ไม่เช็คเข้า)') {
                        $color_style = 'color: #FF0000; font-weight: bold;';
                     }
                } elseif ($status == 'ปกติ') {
                     $color_style = 'color: #008000;';
                }
                
                echo '<tr>';
                echo '<td>' . $row['student_code'] . '</td>';
                echo '<td>' . $row['name'] . '</td>';
                echo '<td>' . $row['department_name'] . '</td>';
                echo '<td>' . thai_date(strtotime($row['scan_date'])) . '</td>';
                echo '<td>' . ($row['time_in'] ? date('H:i', strtotime($row['time_in'])) : '-') . '</td>';
                echo '<td>' . ($row['time_out'] ? date('H:i', strtotime($row['time_out'])) : '-') . '</td>';
                echo '<td style="' . $color_style . '">' . $status . '</td>';
                echo '</tr>';
            }
            echo '</table>';
            break;
            
        case 'summary':
            echo '<table border="1">';
            echo '<tr>
                    <th>รหัสนักเรียน</th>
                    <th>ชื่อ-สกุล</th>
                    <th>ระดับชั้น</th>
                    <th>วันที่มา(วัน)</th>
                    <th>ครั้งที่เข้า</th>
                    <th>ครั้งที่ออก</th>
                  </tr>';
            
            $query = "SELECT s.student_code, s.name, d.department_name,
                            COUNT(DISTINCT DATE(al.scan_time)) as days_count,
                            COUNT(CASE WHEN al.scan_type = 'IN' THEN 1 END) as in_count,
                            COUNT(CASE WHEN al.scan_type = 'OUT' THEN 1 END) as out_count
                      FROM students s
                      JOIN departments d ON s.department_id = d.id
                      LEFT JOIN attendance_logs al ON s.id = al.student_id 
                          AND DATE(al.scan_time) BETWEEN ? AND ?
                      WHERE s.is_active = 1";
            
            if ($_SESSION['user_role'] == 'teacher') {
                $query .= " AND s.teacher_id = " . $_SESSION['user_id'];
            } elseif ($department_id > 0) {
                $query .= " AND s.department_id = " . $department_id;
            }
            if ($teacher_id > 0) {
                $query .= " AND s.teacher_id = " . $teacher_id;
            }
            
            $query .= " GROUP BY s.id ORDER BY s.student_code";
            
            $stmt = mysqli_prepare($connection, $query);
            mysqli_stmt_bind_param($stmt, "ss", $start_date, $end_date);
            mysqli_stmt_execute($stmt);
            $result = mysqli_stmt_get_result($stmt);
            
            while ($row = mysqli_fetch_assoc($result)) {
                echo '<tr>';
                echo '<td>' . $row['student_code'] . '</td>';
                echo '<td>' . $row['name'] . '</td>';
                echo '<td>' . $row['department_name'] . '</td>';
                echo '<td>' . $row['days_count'] . '</td>';
                echo '<td>' . $row['in_count'] . '</td>';
                echo '<td>' . $row['out_count'] . '</td>';
                echo '</tr>';
            }
            echo '</table>';
            break;

        case 'late':
            // ปรับปรุง: ใช้การ Group เพื่อหาคนที่มีแต่เวลาออกด้วย
            echo '<table border="1">';
            echo '<tr>
                    <th>รหัสนักเรียน</th>
                    <th>ชื่อ-สกุล</th>
                    <th>ระดับชั้น</th>
                    <th>วันที่</th>
                    <th>เวลาที่มาถึง</th>
                    <th>สถานะ</th>
                  </tr>';
            
            $query = "SELECT s.student_code, s.name, d.department_name, 
                             DATE(al.scan_time) as scan_date,
                             MIN(CASE WHEN al.scan_type = 'IN' THEN TIME(al.scan_time) END) as time_in,
                             MAX(CASE WHEN al.scan_type = 'OUT' THEN TIME(al.scan_time) END) as time_out
                      FROM attendance_logs al
                      JOIN students s ON al.student_id = s.id
                      JOIN departments d ON s.department_id = d.id
                      WHERE DATE(al.scan_time) BETWEEN ? AND ?";
            
            if ($_SESSION['user_role'] == 'teacher') {
                $query .= " AND s.teacher_id = " . $_SESSION['user_id'];
            } elseif ($department_id > 0) {
                $query .= " AND s.department_id = " . $department_id;
            }
            if ($teacher_id > 0) {
                $query .= " AND s.teacher_id = " . $teacher_id;
            }
            
            $query .= " GROUP BY s.id, DATE(al.scan_time) 
                        HAVING (time_in > '08:10:00') OR (time_in IS NULL AND time_out IS NOT NULL)
                        ORDER BY scan_date DESC, s.student_code";
            
            $stmt = mysqli_prepare($connection, $query);
            mysqli_stmt_bind_param($stmt, "ss", $start_date, $end_date);
            mysqli_stmt_execute($stmt);
            $result = mysqli_stmt_get_result($stmt);
            
            while ($row = mysqli_fetch_assoc($result)) {
                $is_no_in = empty($row['time_in']) && !empty($row['time_out']);
                $status_text = $is_no_in ? 'มาสาย (ไม่เช็คเข้า)' : 'มาสาย';
                // ปรับปรุง: ถ้าไม่มีเวลาเข้า ให้ใช้เวลาออกแสดงแทน
                $time_display = $is_no_in ? date('H:i:s', strtotime($row['time_out'])) : date('H:i:s', strtotime($row['time_in']));
                $color_style = 'color: red;';
                
                echo '<tr>';
                echo '<td>' . $row['student_code'] . '</td>';
                echo '<td>' . $row['name'] . '</td>';
                echo '<td>' . $row['department_name'] . '</td>';
                echo '<td>' . thai_date(strtotime($row['scan_date'])) . '</td>';
                echo '<td>' . $time_display . '</td>';
                echo '<td style="' . $color_style . '">' . $status_text . '</td>';
                echo '</tr>';
            }
            echo '</table>';
            break;

        case 'late_summary':
             // ปรับปรุง: นับรวมคนที่ไม่มีเวลาเข้าด้วย
            echo '<table border="1">';
            echo '<tr>
                    <th>รหัสนักเรียน</th>
                    <th>ชื่อ-สกุล</th>
                    <th>ระดับชั้น</th>
                    <th>จำนวนครั้งที่มาสาย</th>
                  </tr>';
            
            $query = "SELECT s.student_code, s.name, d.department_name,
                             SUM(CASE 
                                WHEN daily.time_in_val > '08:10:00' THEN 1
                                WHEN daily.time_in_val IS NULL AND daily.time_out_val IS NOT NULL THEN 1
                                ELSE 0 
                             END) as late_count
                      FROM students s
                      JOIN departments d ON s.department_id = d.id
                      JOIN (
                          SELECT student_id, DATE(scan_time) as s_date,
                                 MIN(CASE WHEN scan_type = 'IN' THEN TIME(scan_time) END) as time_in_val,
                                 MAX(CASE WHEN scan_type = 'OUT' THEN TIME(scan_time) END) as time_out_val
                          FROM attendance_logs
                          WHERE DATE(scan_time) BETWEEN ? AND ?
                          GROUP BY student_id, DATE(scan_time)
                      ) daily ON s.id = daily.student_id
                      WHERE s.is_active = 1";
            
            if ($_SESSION['user_role'] == 'teacher') {
                $query .= " AND s.teacher_id = " . $_SESSION['user_id'];
            } elseif ($department_id > 0) {
                $query .= " AND s.department_id = " . $department_id;
            }
            if ($teacher_id > 0) {
                $query .= " AND s.teacher_id = " . $teacher_id;
            }
            
            $query .= " GROUP BY s.id HAVING late_count > 0 ORDER BY late_count DESC, s.student_code";
            
            $stmt = mysqli_prepare($connection, $query);
            mysqli_stmt_bind_param($stmt, "ss", $start_date, $end_date);
            mysqli_stmt_execute($stmt);
            $result = mysqli_stmt_get_result($stmt);
            
            while ($row = mysqli_fetch_assoc($result)) {
                echo '<tr>';
                echo '<td>' . $row['student_code'] . '</td>';
                echo '<td>' . $row['name'] . '</td>';
                echo '<td>' . $row['department_name'] . '</td>';
                echo '<td>' . number_format($row['late_count']) . '</td>';
                echo '</tr>';
            }
            echo '</table>';
            break;
    }
    
    echo '</body></html>';
    exit();
}

// Get filters
$start_date = isset($_GET['start_date']) ? clean_input($_GET['start_date']) : date('Y-m-01');
$end_date = isset($_GET['end_date']) ? clean_input($_GET['end_date']) : date('Y-m-d');
$department_id = isset($_GET['department_id']) ? (int)$_GET['department_id'] : 0;
$teacher_id = isset($_GET['teacher_id']) ? (int)$_GET['teacher_id'] : 0;
$report_type = isset($_GET['report_type']) ? clean_input($_GET['report_type']) : 'attendance';

// Get data for dropdowns
$departments_query = "SELECT * FROM departments WHERE is_active = 1 ORDER BY department_name";
$departments = mysqli_query($connection, $departments_query);

$teachers_query = "SELECT * FROM teachers WHERE is_active = 1 ORDER BY name";
$teachers = mysqli_query($connection, $teachers_query);

// Build reports based on type
$report_data = [];
if ($report_type == 'attendance') {
    $query = "SELECT s.student_code, s.name, d.department_name, t.name as teacher_name,
                     DATE(al.scan_time) as scan_date,
                     MIN(CASE WHEN al.scan_type = 'IN' THEN TIME(al.scan_time) END) as time_in,
                     MAX(CASE WHEN al.scan_type = 'OUT' THEN TIME(al.scan_time) END) as time_out
              FROM attendance_logs al
              JOIN students s ON al.student_id = s.id
              JOIN departments d ON s.department_id = d.id
              JOIN teachers t ON s.teacher_id = t.id
              WHERE DATE(al.scan_time) BETWEEN ? AND ?";
    
    if ($_SESSION['user_role'] == 'teacher') {
        $query .= " AND s.teacher_id = " . $_SESSION['user_id'];
    } elseif ($department_id > 0) {
        $query .= " AND s.department_id = " . $department_id;
    }
    if ($teacher_id > 0) {
        $query .= " AND s.teacher_id = " . $teacher_id;
    }
    
    $query .= " GROUP BY s.id, DATE(al.scan_time) ORDER BY scan_date DESC, s.student_code";
    
    $stmt = mysqli_prepare($connection, $query);
    mysqli_stmt_bind_param($stmt, "ss", $start_date, $end_date);
    mysqli_stmt_execute($stmt);
    $report_data = mysqli_stmt_get_result($stmt);
    
} elseif ($report_type == 'summary') {
    $query = "SELECT s.student_code, s.name, d.department_name, t.name as teacher_name,
                     COUNT(DISTINCT DATE(al.scan_time)) as days_count,
                     COUNT(CASE WHEN al.scan_type = 'IN' THEN 1 END) as in_count,
                     COUNT(CASE WHEN al.scan_type = 'OUT' THEN 1 END) as out_count
              FROM students s
              JOIN departments d ON s.department_id = d.id
              JOIN teachers t ON s.teacher_id = t.id
              LEFT JOIN attendance_logs al ON s.id = al.student_id 
                  AND DATE(al.scan_time) BETWEEN ? AND ?
              WHERE s.is_active = 1";
    
    if ($_SESSION['user_role'] == 'teacher') {
        $query .= " AND s.teacher_id = " . $_SESSION['user_id'];
    } elseif ($department_id > 0) {
        $query .= " AND s.department_id = " . $department_id;
    }
    if ($teacher_id > 0) {
        $query .= " AND s.teacher_id = " . $teacher_id;
    }
    
    $query .= " GROUP BY s.id ORDER BY s.student_code";
    
    $stmt = mysqli_prepare($connection, $query);
    mysqli_stmt_bind_param($stmt, "ss", $start_date, $end_date);
    mysqli_stmt_execute($stmt);
    $report_data = mysqli_stmt_get_result($stmt);

} elseif ($report_type == 'late') {
    // ปรับปรุง: ใช้การ Group เพื่อหาคนที่มีแต่เวลาออกด้วยใน HTML View
    $query = "SELECT s.student_code, s.name, d.department_name, t.name as teacher_name,
                     DATE(al.scan_time) as scan_date,
                     MIN(CASE WHEN al.scan_type = 'IN' THEN TIME(al.scan_time) END) as time_in,
                     MAX(CASE WHEN al.scan_type = 'OUT' THEN TIME(al.scan_time) END) as time_out
              FROM attendance_logs al
              JOIN students s ON al.student_id = s.id
              JOIN departments d ON s.department_id = d.id
              JOIN teachers t ON s.teacher_id = t.id
              WHERE DATE(al.scan_time) BETWEEN ? AND ?";
    
    if ($_SESSION['user_role'] == 'teacher') {
        $query .= " AND s.teacher_id = " . $_SESSION['user_id'];
    } elseif ($department_id > 0) {
        $query .= " AND s.department_id = " . $department_id;
    }
    if ($teacher_id > 0) {
        $query .= " AND s.teacher_id = " . $teacher_id;
    }
    
    $query .= " GROUP BY s.id, DATE(al.scan_time) 
                HAVING (time_in > '08:10:00') OR (time_in IS NULL AND time_out IS NOT NULL)
                ORDER BY scan_date DESC, s.student_code";
    
    $stmt = mysqli_prepare($connection, $query);
    mysqli_stmt_bind_param($stmt, "ss", $start_date, $end_date);
    mysqli_stmt_execute($stmt);
    $report_data = mysqli_stmt_get_result($stmt);

} elseif ($report_type == 'late_summary') {
    // ปรับปรุง: นับรวมคนที่ไม่มีเวลาเข้าด้วยใน HTML View
    $query = "SELECT s.student_code, s.name, d.department_name, t.name as teacher_name,
                     SUM(CASE 
                        WHEN daily.time_in_val > '08:10:00' THEN 1
                        WHEN daily.time_in_val IS NULL AND daily.time_out_val IS NOT NULL THEN 1
                        ELSE 0 
                     END) as late_count
              FROM students s
              JOIN departments d ON s.department_id = d.id
              JOIN teachers t ON s.teacher_id = t.id
              JOIN (
                  SELECT student_id, DATE(scan_time) as s_date,
                         MIN(CASE WHEN scan_type = 'IN' THEN TIME(scan_time) END) as time_in_val,
                         MAX(CASE WHEN scan_type = 'OUT' THEN TIME(scan_time) END) as time_out_val
                  FROM attendance_logs
                  WHERE DATE(scan_time) BETWEEN ? AND ?
                  GROUP BY student_id, DATE(scan_time)
              ) daily ON s.id = daily.student_id
              WHERE s.is_active = 1";
    
    if ($_SESSION['user_role'] == 'teacher') {
        $query .= " AND s.teacher_id = " . $_SESSION['user_id'];
    } elseif ($department_id > 0) {
        $query .= " AND s.department_id = " . $department_id;
    }
    if ($teacher_id > 0) {
        $query .= " AND s.teacher_id = " . $teacher_id;
    }
    
    $query .= " GROUP BY s.id HAVING late_count > 0 ORDER BY late_count DESC, s.student_code";
    
    $stmt = mysqli_prepare($connection, $query);
    mysqli_stmt_bind_param($stmt, "ss", $start_date, $end_date);
    mysqli_stmt_execute($stmt);
    $report_data = mysqli_stmt_get_result($stmt);
}
?>

<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>รายงาน - ระบบสแกน RFID โรงเรียนเมืองมุกวิทยาคม</title>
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
            
            <div class="px-4 mt-8 mb-4">
                <p class="text-xs font-semibold text-gray-400 uppercase tracking-wide">รายงาน</p>
            </div>
            
            <a href="reports.php" class="flex items-center px-6 py-3 text-blue-600 bg-blue-50 border-r-4 border-blue-600">
                <i data-lucide="bar-chart-3" class="w-5 h-5 mr-3"></i>
                รายงานต่างๆ
            </a>
        </nav>
        
        <!-- Sidebar Footer Profile Section -->
        <div class="absolute bottom-0 w-full p-4">
            <div class="bg-gray-100 rounded-lg p-3">
                <div class="flex items-center">
                    <?php 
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
                                if($_SESSION['user_role'] == 'admin' || $_SESSION['user_role'] == 'super_admin') echo 'ผู้ดูแลระบบ';
                                elseif($_SESSION['user_role'] == 'student_committee') echo 'กรรมการนักเรียน';
                                else echo 'ครู'; 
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
                    <h1 class="ml-4 lg:ml-0 text-2xl font-bold text-gray-900">รายงาน</h1>
                </div>
            </div>
        </header>

        <!-- Page Content -->
        <main class="p-6">
            <!-- Filters -->
            <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-6 mb-6">
                <h2 class="text-lg font-semibold text-gray-900 mb-4">ตัวกรองรายงาน</h2>
                
                <form method="GET" class="space-y-4">
                    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4">
                        <div>
                            <label for="report_type" class="block text-sm font-medium text-gray-700 mb-2">ประเภทรายงาน</label>
                            <select id="report_type" name="report_type" 
                                   class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500 focus:border-transparent">
                                <option value="attendance" <?php echo $report_type == 'attendance' ? 'selected' : ''; ?>>รายงานการเข้าออกรายวัน</option>
                                <option value="late" <?php echo $report_type == 'late' ? 'selected' : ''; ?>>รายงานการมาสายรายวัน</option>
                                <option value="late_summary" <?php echo $report_type == 'late_summary' ? 'selected' : ''; ?>>รายงานสรุปการมาสาย</option>
                                <option value="summary" <?php echo $report_type == 'summary' ? 'selected' : ''; ?>>รายงานสรุปการเข้าออก</option>
                            </select>
                        </div>
                        
                        <div>
                            <label for="start_date" class="block text-sm font-medium text-gray-700 mb-2">วันที่เริ่ม</label>
                            <input type="date" id="start_date" name="start_date" value="<?php echo $start_date; ?>"
                                   class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500 focus:border-transparent">
                        </div>
                        
                        <div>
                            <label for="end_date" class="block text-sm font-medium text-gray-700 mb-2">วันที่สิ้นสุด</label>
                            <input type="date" id="end_date" name="end_date" value="<?php echo $end_date; ?>"
                                   class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500 focus:border-transparent">
                        </div>
                        
                        <?php if ($_SESSION['user_role'] == 'admin' || $_SESSION['user_role'] == 'super_admin' || $_SESSION['user_role'] == 'student_committee'): ?>
                        <div>
                            <label for="department_id" class="block text-sm font-medium text-gray-700 mb-2">ระดับชั้น</label>
                            <select id="department_id" name="department_id" 
                                   class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500 focus:border-transparent">
                                <option value="0">ทุกระดับชั้น</option>
                                <?php while ($dept = mysqli_fetch_assoc($departments)): ?>
                                <option value="<?php echo $dept['id']; ?>" <?php echo $department_id == $dept['id'] ? 'selected' : ''; ?>>
                                    <?php echo $dept['department_name']; ?>
                                </option>
                                <?php endwhile; ?>
                            </select>
                        </div>
                        <?php endif; ?>
                    </div>
                    
                    <?php if ($_SESSION['user_role'] == 'admin' || $_SESSION['user_role'] == 'super_admin' || $_SESSION['user_role'] == 'student_committee'): ?>
                    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4">
                        <div>
                            <label for="teacher_id" class="block text-sm font-medium text-gray-700 mb-2">ครู</label>
                            <select id="teacher_id" name="teacher_id" 
                                   class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500 focus:border-transparent">
                                <option value="0">ทุกครู</option>
                                <?php while ($teacher = mysqli_fetch_assoc($teachers)): ?>
                                <option value="<?php echo $teacher['id']; ?>" <?php echo $teacher_id == $teacher['id'] ? 'selected' : ''; ?>>
                                    <?php echo $teacher['name']; ?>
                                </option>
                                <?php endwhile; ?>
                            </select>
                        </div>
                    </div>
                    <?php endif; ?>
                    
                    <div class="flex space-x-3">
                        <button type="submit" 
                                class="bg-blue-500 hover:bg-blue-600 text-white font-medium py-2 px-4 rounded-lg transition duration-200 flex items-center">
                            <i data-lucide="search" class="w-4 h-4 mr-2"></i>
                            สร้างรายงาน
                        </button>
                        
                        <?php if (mysqli_num_rows($report_data) > 0): ?>
                        <a href="<?php echo '?' . http_build_query(array_merge($_GET, ['export' => 'excel'])); ?>" 
                           class="bg-green-500 hover:bg-green-600 text-white font-medium py-2 px-4 rounded-lg transition duration-200 flex items-center">
                            <i data-lucide="download" class="w-4 h-4 mr-2"></i>
                            Export Excel
                        </a>
                        <a href="<?php echo '?' . http_build_query(array_merge($_GET, ['export' => 'pdf'])); ?>" 
                           target="_blank"
                           class="bg-red-500 hover:bg-red-600 text-white font-medium py-2 px-4 rounded-lg transition duration-200 flex items-center">
                            <i data-lucide="printer" class="w-4 h-4 mr-2"></i>
                            Export PDF
                        </a>
                        <?php endif; ?>
                    </div>
                </form>
            </div>

            <!-- Report Results -->
            <?php if (mysqli_num_rows($report_data) > 0): ?>
            <div class="bg-white rounded-xl shadow-sm border border-gray-100">
                <div class="px-6 py-4 border-b border-gray-200">
                    <div class="flex items-center justify-between">
                        <div>
                            <h2 class="text-lg font-semibold text-gray-900">
                                <?php 
                                if ($report_type == 'attendance') echo 'รายงานการเข้าออกรายวัน';
                                elseif ($report_type == 'late') echo 'รายงานการมาสายรายวัน';
                                elseif ($report_type == 'late_summary') echo 'รายงานสรุปการมาสาย';
                                else echo 'รายงานสรุปการเข้าออก'; 
                                ?>
                            </h2>
                            <p class="text-sm text-gray-600">
                                ช่วงวันที่ <?php echo thai_date(strtotime($start_date)); ?> - <?php echo thai_date(strtotime($end_date)); ?>
                            </p>
                        </div>
                        <div class="text-sm text-gray-500">
                            จำนวน <?php echo mysqli_num_rows($report_data); ?> รายการ
                        </div>
                    </div>
                </div>
                
                <div class="p-6">
                    <?php if ($report_type == 'attendance'): ?>
                    <!-- Daily Attendance Report -->
                    <table id="reportTable" class="min-w-full bg-white">
                        <thead class="bg-blue-50">
                            <tr>
                                <th class="px-6 py-4 text-left text-sm font-semibold text-blue-800 uppercase tracking-wider">รหัสนักเรียน</th>
                                <th class="px-6 py-4 text-left text-sm font-semibold text-blue-800 uppercase tracking-wider">ชื่อ-สกุล</th>
                                <th class="px-6 py-4 text-left text-sm font-semibold text-blue-800 uppercase tracking-wider">ระดับชั้น</th>
                                <?php if ($_SESSION['user_role'] == 'admin' || $_SESSION['user_role'] == 'super_admin' || $_SESSION['user_role'] == 'student_committee'): ?>
                                <th class="px-6 py-4 text-left text-sm font-semibold text-blue-800 uppercase tracking-wider">ครู</th>
                                <?php endif; ?>
                                <th class="px-6 py-4 text-left text-sm font-semibold text-blue-800 uppercase tracking-wider">วันที่</th>
                                <th class="px-6 py-4 text-left text-sm font-semibold text-blue-800 uppercase tracking-wider">เวลาเข้า</th>
                                <th class="px-6 py-4 text-left text-sm font-semibold text-blue-800 uppercase tracking-wider">เวลาออก</th>
                                <th class="px-6 py-4 text-left text-sm font-semibold text-blue-800 uppercase tracking-wider">สถานะ</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-blue-100">
                            <?php while ($row = mysqli_fetch_assoc($report_data)): ?>
                            <tr class="hover:bg-blue-25 transition-colors">
                                <td class="px-6 py-4 whitespace-nowrap text-sm font-semibold text-blue-900">
                                    <?php echo $row['student_code']; ?>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-blue-800">
                                    <?php echo $row['name']; ?>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-blue-800">
                                    <?php echo $row['department_name']; ?>
                                </td>
                                <?php if ($_SESSION['user_role'] == 'admin' || $_SESSION['user_role'] == 'super_admin' || $_SESSION['user_role'] == 'student_committee'): ?>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-blue-800">
                                    <?php echo $row['teacher_name']; ?>
                                </td>
                                <?php endif; ?>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-blue-800">
                                    <?php echo thai_date(strtotime($row['scan_date'])); ?>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-blue-800">
                                    <?php echo $row['time_in'] ? thai_time(strtotime($row['time_in'])) : '-'; ?>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-blue-800">
                                    <?php echo $row['time_out'] ? thai_time(strtotime($row['time_out'])) : '-'; ?>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap">
                                    <?php 
                                    $status_text = '';
                                    $status_class = '';
                                    $icon = '';
                                    $cutoff_late = '08:10:00';
                                    $is_late = ($row['time_in'] && $row['time_in'] > $cutoff_late);

                                    if ($row['time_in'] && $row['time_out']) {
                                        if ($is_late) {
                                            $status_text = 'มาสาย';
                                            $status_class = 'bg-yellow-100 text-yellow-700 border border-yellow-200';
                                            $icon = 'alert-circle';
                                        } else {
                                            $status_text = 'ปกติ';
                                            $status_class = 'bg-green-100 text-green-700 border border-green-200';
                                            $icon = 'check-circle';
                                        }
                                    } elseif ($row['time_in']) {
                                        if ($is_late) {
                                            $status_text = 'มาสาย (ยังไม่ออก)';
                                            $status_class = 'bg-yellow-100 text-yellow-700 border border-yellow-200';
                                            $icon = 'clock';
                                        } else {
                                            $status_text = 'ยังไม่ออก';
                                            $status_class = 'bg-blue-100 text-blue-700 border border-blue-200';
                                            $icon = 'clock';
                                        }
                                    } elseif ($row['time_out']) {
                                        $status_text = 'มาสาย (ไม่เช็คเข้า)';
                                        $status_class = 'bg-red-100 text-red-700 border border-red-200';
                                        $icon = 'alert-triangle';
                                    } else {
                                        $status_text = 'ไม่มีข้อมูล';
                                        $status_class = 'bg-gray-100 text-gray-700 border border-gray-200';
                                        $icon = 'x-circle';
                                    }
                                    ?>
                                    <span class="inline-flex items-center px-3 py-1 rounded-full text-sm font-medium <?php echo $status_class; ?>">
                                        <i data-lucide="<?php echo $icon; ?>" class="w-4 h-4 mr-1"></i>
                                        <?php echo $status_text; ?>
                                    </span>
                                </td>
                            </tr>
                            <?php endwhile; ?>
                        </tbody>
                    </table>

                    <?php elseif ($report_type == 'late'): ?>
                    <!-- Daily Late Report -->
                    <table id="reportTable" class="min-w-full bg-white">
                        <thead class="bg-blue-50">
                            <tr>
                                <th class="px-6 py-4 text-left text-sm font-semibold text-blue-800 uppercase tracking-wider">รหัสนักเรียน</th>
                                <th class="px-6 py-4 text-left text-sm font-semibold text-blue-800 uppercase tracking-wider">ชื่อ-สกุล</th>
                                <th class="px-6 py-4 text-left text-sm font-semibold text-blue-800 uppercase tracking-wider">ระดับชั้น</th>
                                <?php if ($_SESSION['user_role'] == 'admin' || $_SESSION['user_role'] == 'super_admin' || $_SESSION['user_role'] == 'student_committee'): ?>
                                <th class="px-6 py-4 text-left text-sm font-semibold text-blue-800 uppercase tracking-wider">ครู</th>
                                <?php endif; ?>
                                <th class="px-6 py-4 text-left text-sm font-semibold text-blue-800 uppercase tracking-wider">วันที่</th>
                                <th class="px-6 py-4 text-left text-sm font-semibold text-blue-800 uppercase tracking-wider">เวลาที่มาถึง</th>
                                <th class="px-6 py-4 text-left text-sm font-semibold text-blue-800 uppercase tracking-wider">สถานะ</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-blue-100">
                            <?php while ($row = mysqli_fetch_assoc($report_data)): ?>
                            <?php
                                $is_no_in = empty($row['time_in']) && !empty($row['time_out']);
                            ?>
                            <tr class="hover:bg-blue-25 transition-colors">
                                <td class="px-6 py-4 whitespace-nowrap text-sm font-semibold text-blue-900">
                                    <?php echo $row['student_code']; ?>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-blue-800">
                                    <?php echo $row['name']; ?>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-blue-800">
                                    <?php echo $row['department_name']; ?>
                                </td>
                                <?php if ($_SESSION['user_role'] == 'admin' || $_SESSION['user_role'] == 'super_admin' || $_SESSION['user_role'] == 'student_committee'): ?>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-blue-800">
                                    <?php echo $row['teacher_name']; ?>
                                </td>
                                <?php endif; ?>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-blue-800">
                                    <?php echo thai_date(strtotime($row['scan_date'])); ?>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-red-600 font-bold">
                                    <?php 
                                        // ปรับปรุง: ถ้าไม่มีเวลาเข้า ให้ใช้เวลาออกแสดงแทน
                                        if ($is_no_in) {
                                            echo thai_time(strtotime($row['time_out']));
                                        } else {
                                            echo thai_time(strtotime($row['time_in']));
                                        }
                                    ?>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap">
                                    <?php if ($is_no_in): ?>
                                    <span class="inline-flex items-center px-3 py-1 rounded-full text-sm font-medium bg-red-100 text-red-800 border border-red-200">
                                        <i data-lucide="alert-triangle" class="w-4 h-4 mr-1"></i>
                                        มาสาย (ไม่เช็คเข้า)
                                    </span>
                                    <?php else: ?>
                                    <span class="inline-flex items-center px-3 py-1 rounded-full text-sm font-medium bg-yellow-100 text-yellow-800 border border-yellow-200">
                                        <i data-lucide="clock" class="w-4 h-4 mr-1"></i>
                                        มาสาย
                                    </span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                            <?php endwhile; ?>
                        </tbody>
                    </table>

                    <?php elseif ($report_type == 'late_summary'): ?>
                    <!-- Late Summary Report -->
                    <table id="reportTable" class="min-w-full bg-white">
                        <thead class="bg-blue-50">
                            <tr>
                                <th class="px-6 py-4 text-left text-sm font-semibold text-blue-800 uppercase tracking-wider">รหัสนักเรียน</th>
                                <th class="px-6 py-4 text-left text-sm font-semibold text-blue-800 uppercase tracking-wider">ชื่อ-สกุล</th>
                                <th class="px-6 py-4 text-left text-sm font-semibold text-blue-800 uppercase tracking-wider">ระดับชั้น</th>
                                <?php if ($_SESSION['user_role'] == 'admin' || $_SESSION['user_role'] == 'super_admin' || $_SESSION['user_role'] == 'student_committee'): ?>
                                <th class="px-6 py-4 text-left text-sm font-semibold text-blue-800 uppercase tracking-wider">ครู</th>
                                <?php endif; ?>
                                <th class="px-6 py-4 text-left text-sm font-semibold text-blue-800 uppercase tracking-wider">จำนวนครั้งที่มาสาย</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-blue-100">
                            <?php while ($row = mysqli_fetch_assoc($report_data)): ?>
                            <tr class="hover:bg-blue-25 transition-colors">
                                <td class="px-6 py-4 whitespace-nowrap text-sm font-semibold text-blue-900">
                                    <?php echo $row['student_code']; ?>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-blue-800">
                                    <?php echo $row['name']; ?>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-blue-800">
                                    <?php echo $row['department_name']; ?>
                                </td>
                                <?php if ($_SESSION['user_role'] == 'admin' || $_SESSION['user_role'] == 'super_admin' || $_SESSION['user_role'] == 'student_committee'): ?>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-blue-800">
                                    <?php echo $row['teacher_name']; ?>
                                </td>
                                <?php endif; ?>
                                <td class="px-6 py-4 whitespace-nowrap">
                                    <span class="inline-flex items-center px-3 py-1 rounded-full text-sm font-medium <?php echo $row['late_count'] > 0 ? 'bg-red-100 text-red-800 border border-red-200' : 'bg-green-100 text-green-800 border border-green-200'; ?>">
                                        <i data-lucide="<?php echo $row['late_count'] > 0 ? 'alert-triangle' : 'check-circle'; ?>" class="w-4 h-4 mr-1"></i>
                                        <?php echo number_format($row['late_count']); ?> ครั้ง
                                    </span>
                                </td>
                            </tr>
                            <?php endwhile; ?>
                        </tbody>
                    </table>
                    
                    <?php else: ?>
                    <!-- Summary Report -->
                    <table id="reportTable" class="min-w-full bg-white">
                        <thead class="bg-blue-50">
                            <tr>
                                <th class="px-6 py-4 text-left text-sm font-semibold text-blue-800 uppercase tracking-wider">รหัสนักเรียน</th>
                                <th class="px-6 py-4 text-left text-sm font-semibold text-blue-800 uppercase tracking-wider">ชื่อ-สกุล</th>
                                <th class="px-6 py-4 text-left text-sm font-semibold text-blue-800 uppercase tracking-wider">ระดับชั้น</th>
                                <?php if ($_SESSION['user_role'] == 'admin' || $_SESSION['user_role'] == 'super_admin' || $_SESSION['user_role'] == 'student_committee'): ?>
                                <th class="px-6 py-4 text-left text-sm font-semibold text-blue-800 uppercase tracking-wider">ครู</th>
                                <?php endif; ?>
                                <th class="px-6 py-4 text-left text-sm font-semibold text-blue-800 uppercase tracking-wider">วันที่มา</th>
                                <th class="px-6 py-4 text-left text-sm font-semibold text-blue-800 uppercase tracking-wider">ครั้งที่เข้า</th>
                                <th class="px-6 py-4 text-left text-sm font-semibold text-blue-800 uppercase tracking-wider">ครั้งที่ออก</th>
                                <th class="px-6 py-4 text-left text-sm font-semibold text-blue-800 uppercase tracking-wider">สถิติ</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-blue-100">
                            <?php while ($row = mysqli_fetch_assoc($report_data)): ?>
                            <tr class="hover:bg-blue-25 transition-colors">
                                <td class="px-6 py-4 whitespace-nowrap text-sm font-semibold text-blue-900">
                                    <?php echo $row['student_code']; ?>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-blue-800">
                                    <?php echo $row['name']; ?>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-blue-800">
                                    <?php echo $row['department_name']; ?>
                                </td>
                                <?php if ($_SESSION['user_role'] == 'admin' || $_SESSION['user_role'] == 'super_admin' || $_SESSION['user_role'] == 'student_committee'): ?>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-blue-800">
                                    <?php echo $row['teacher_name']; ?>
                                </td>
                                <?php endif; ?>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-blue-800">
                                    <span class="inline-flex items-center px-3 py-1 rounded-full text-sm font-medium bg-blue-100 text-blue-700 border border-blue-200">
                                        <i data-lucide="calendar" class="w-4 h-4 mr-1"></i>
                                        <?php echo number_format($row['days_count']); ?> วัน
                                    </span>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-blue-800">
                                    <span class="inline-flex items-center px-3 py-1 rounded-full text-sm font-medium bg-green-100 text-green-700 border border-green-200">
                                        <i data-lucide="log-in" class="w-4 h-4 mr-1"></i>
                                        <?php echo number_format($row['in_count']); ?> ครั้ง
                                    </span>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-blue-800">
                                    <span class="inline-flex items-center px-3 py-1 rounded-full text-sm font-medium bg-red-100 text-red-700 border border-red-200">
                                        <i data-lucide="log-out" class="w-4 h-4 mr-1"></i>
                                        <?php echo number_format($row['out_count']); ?> ครั้ง
                                    </span>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap">
                                    <?php 
                                    $completion_rate = $row['in_count'] > 0 ? ($row['out_count'] / $row['in_count']) * 100 : 0;
                                    if ($completion_rate >= 90): 
                                    ?>
                                    <span class="inline-flex items-center px-3 py-1 rounded-full text-sm font-medium bg-green-100 text-green-700 border border-green-200">
                                        <i data-lucide="star" class="w-4 h-4 mr-1"></i>
                                        ดีเยี่ยม
                                    </span>
                                    <?php elseif ($completion_rate >= 70): ?>
                                    <span class="inline-flex items-center px-3 py-1 rounded-full text-sm font-medium bg-yellow-100 text-yellow-700 border border-yellow-200">
                                        <i data-lucide="alert-triangle" class="w-4 h-4 mr-1"></i>
                                        พอใช้
                                    </span>
                                    <?php else: ?>
                                    <span class="inline-flex items-center px-3 py-1 rounded-full text-sm font-medium bg-red-100 text-red-700 border border-red-200">
                                        <i data-lucide="x-circle" class="w-4 h-4 mr-1"></i>
                                        ต้องปรับปรุง
                                    </span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                            <?php endwhile; ?>
                        </tbody>
                    </table>
                    <?php endif; ?>
                </div>
            </div>
            
            <?php elseif ($_GET): ?>
            <!-- No Data Found -->
            <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-12">
                <div class="text-center">
                    <i data-lucide="inbox" class="w-16 h-16 text-gray-400 mx-auto mb-4"></i>
                    <h3 class="text-lg font-medium text-gray-900 mb-2">ไม่พบข้อมูล</h3>
                    <p class="text-gray-600">ไม่มีข้อมูลในช่วงวันที่ที่เลือก กรุณาเลือกช่วงวันที่ใหม่</p>
                </div>
            </div>
            
            <?php else: ?>
            <!-- Welcome Message -->
            <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-12">
                <div class="text-center">
                    <i data-lucide="bar-chart-3" class="w-16 h-16 text-blue-500 mx-auto mb-4"></i>
                    <h3 class="text-lg font-medium text-gray-900 mb-2">ระบบรายงาน</h3>
                    <p class="text-gray-600">เลือกตัวกรองและกดสร้างรายงานเพื่อดูข้อมูลการเข้าออก</p>
                </div>
            </div>
            <?php endif; ?>
        </main>
    </div>

    <!-- Mobile Sidebar Overlay -->
    <div class="fixed inset-0 z-40 bg-black bg-opacity-50 hidden" id="sidebarOverlay" onclick="toggleSidebar()"></div>

    <script>
        // Initialize Lucide icons
        lucide.createIcons();

        // Initialize DataTable
        $(document).ready(function() {
            if ($('#reportTable').length) {
                $('#reportTable').DataTable({
                    language: {
                        url: 'https://cdn.datatables.net/plug-ins/1.13.6/i18n/th.json'
                    },
                    order: [[<?php echo $report_type == 'attendance' || $report_type == 'late' ? (in_array($_SESSION['user_role'], ['admin', 'super_admin', 'student_committee']) ? '4' : '3') : '0'; ?>, '<?php echo $report_type == 'attendance' || $report_type == 'late' ? 'desc' : 'asc'; ?>']],
                    scrollX: true,
                    pageLength: 25,
                    "drawCallback": function() {
                        // Apply custom styling after table draw
                        $('.dataTables_wrapper .dataTables_length select').addClass('bg-blue-50 border-blue-200 text-blue-800');
                        $('.dataTables_wrapper .dataTables_filter input').addClass('bg-blue-50 border-blue-200 text-blue-800');
                        $('.dataTables_wrapper .dataTables_info').addClass('text-blue-700');
                        $('.dataTables_wrapper .dataTables_paginate .paginate_button').addClass('text-blue-700 hover:text-blue-900');
                        $('.dataTables_wrapper .dataTables_paginate .paginate_button.current').addClass('bg-blue-100 text-blue-800 border-blue-200');
                    }
                });
            }
        });

        // Sidebar toggle function
        function toggleSidebar() {
            const sidebar = document.getElementById('sidebar');
            const overlay = document.getElementById('sidebarOverlay');
            
            sidebar.classList.toggle('-translate-x-full');
            overlay.classList.toggle('hidden');
        }

        // Auto-set end date when start date changes
        document.getElementById('start_date').addEventListener('change', function() {
            const startDate = new Date(this.value);
            const endDateInput = document.getElementById('end_date');
            const endDate = new Date(endDateInput.value);
            
            if (endDate < startDate) {
                endDateInput.value = this.value;
            }
        });
    </script>
</body>
</html>