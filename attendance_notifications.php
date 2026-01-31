<?php
// attendance_notifications.php
// - CLI mode: php attendance_notifications.php morning|evening
// - Web mode: แสดงฟอร์มสแกน, บันทึก, แจ้งเข้า-ออก Realtime, รายการล่าสุด

require_once __DIR__ . '/config.php';
session_start();

// ฟังก์ชันส่งข้อความไป Telegram
function sendTelegram($chat_id, $text) {
    global $telegram_bot_token;
    $url = "https://api.telegram.org/bot{$telegram_bot_token}/sendMessage?"
         . http_build_query(['chat_id'=>$chat_id,'text'=>$text]);
    @file_get_contents($url);
}

// ถ้า CLI ให้ทำสรุปเช้า/เย็น แล้ว exit
if (php_sapi_name()==='cli') {
    global $connection;
    if (!isset($argv[1]) || !in_array($argv[1], ['morning','evening'])) {
        echo "Usage: php attendance_notifications.php [morning|evening]\n";
        exit;
    }
    $mode = $argv[1];
    $date = date('Y-m-d');
    $lateThreshold    = '07:50:00';
    $eveningThreshold = '20:00:00';

    // pools ข้อความสุ่ม
    $cuteArrivals = [
      'เยี่ยมมากที่มาทันเวลา! 🌟','สายลมพัดมา ก็พัดพาคุณมาเรียนทันเวลา! 🍃','มาสำเร็จ! ทุกก้าวคือชัยชนะเล็กๆ! 🏆'
    ];
    $cuteLates    = [
      'โอ๊ะ! สายแล้ว แต่ยังมาถึงนะ! 🚀','สายก็สาย แต่ใจยังตั้งใจ! 🎯'
    ];
    $cuteDepartures = [
      'ออกสำเร็จ! ดูแลตัวเองด้วยนะ! 💖','กลับบ้านอย่างมีความสุข! 🏡'
    ];

    // ดึงห้องทั้งหมด
    $res = mysqli_query($connection,
        "SELECT grade,section,chat_id FROM room_chats"
    );
    while ($room = mysqli_fetch_assoc($res)) {
        $g = $room['grade'];
        $s = $room['section'];
        $chat_id = $room['chat_id'];

        if ($mode==='morning') {
            // มาเช้า
            $row = mysqli_fetch_assoc(mysqli_query($connection,
              "SELECT COUNT(DISTINCT student_id) AS cnt
               FROM attendance
               WHERE DATE(scan_time)='$date'
                 AND grade='$g'
                 AND section='$s'
                 AND TIME(scan_time)<='$lateThreshold'"
            ));
            $on = (int)$row['cnt'];
            // มาสาย
            $row = mysqli_fetch_assoc(mysqli_query($connection,
              "SELECT COUNT(DISTINCT student_id) AS cnt
               FROM attendance
               WHERE DATE(scan_time)='$date'
                 AND grade='$g'
                 AND section='$s'
                 AND TIME(scan_time)>'$lateThreshold'"
            ));
            $late = (int)$row['cnt'];

            $msg  = "📌 สรุปเข้าเรียนวันที่ {$date} ห้อง {$g}/{$s}\n";
            $msg .= "✅ มาเช้า: {$on} คน\n";
            $msg .= "⌛️ มาสาย: {$late} คน\n";
            $msg .= $late>0
                   ? $cuteLates[array_rand($cuteLates)]
                   : $cuteArrivals[array_rand($cuteArrivals)];

        } else {
            // เย็น: ออกหลัง threshold
            $row = mysqli_fetch_assoc(mysqli_query($connection,
              "SELECT COUNT(DISTINCT student_id) AS cnt
               FROM departures
               WHERE DATE(exit_time)='$date'
                 AND grade='$g'
                 AND section='$s'
                 AND TIME(exit_time)>='$eveningThreshold'"
            ));
            $dep = (int)$row['cnt'];

            $msg  = "📌 สรุปออกโรงเรียนวันที่ {$date} ห้อง {$g}/{$s}\n";
            $msg .= "🕗 ออกหลัง {$eveningThreshold}: {$dep} คน\n";
            $msg .= $cuteDepartures[array_rand($cuteDepartures)];
        }

        sendTelegram($chat_id, $msg);
    }
    exit;
}

// ---------------
// Web UI: Scan page
// ---------------
check_login();  // จาก config.php
$scan_result = null;
$error_message = '';

if ($_SERVER['REQUEST_METHOD']==='POST') {
    // รับค่าจากฟอร์ม
    $rfid  = clean_input($_POST['rfid_input'] ?? '');
    $code  = clean_input($_POST['student_code_input'] ?? '');
    $student = null;

    // หา student
    if ($rfid) {
        $stmt = mysqli_prepare($connection,
          "SELECT * FROM students
           WHERE rfid_card=? AND is_active=1");
        mysqli_stmt_bind_param($stmt,"s",$rfid);
    } elseif ($code) {
        $stmt = mysqli_prepare($connection,
          "SELECT * FROM students
           WHERE student_code=? AND is_active=1");
        mysqli_stmt_bind_param($stmt,"s",$code);
    }
    if (isset($stmt)) {
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        $student = mysqli_fetch_assoc($res);
    }

    if ($student) {
        // หา scan_type ล่าสุด วันนี้
        $sid = $student['id'];
        $today = date('Y-m-d');
        $stmt = mysqli_prepare($connection,
          "SELECT scan_type FROM attendance_logs
           WHERE student_id=? AND DATE(scan_time)=?
           ORDER BY scan_time DESC LIMIT 1"
        );
        mysqli_stmt_bind_param($stmt,"is",$sid,$today);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        $last = mysqli_fetch_assoc($res);
        $scan_type = ($last && $last['scan_type']==='IN') ? 'OUT' : 'IN';

        // บันทึกลง attendance_logs + attendance/departures
        $now = date('Y-m-d H:i:s');
        $stmt = mysqli_prepare($connection,
          "INSERT INTO attendance_logs(student_id,scan_type,scan_time)
           VALUES(?,?,?)"
        );
        mysqli_stmt_bind_param($stmt,"iss",$sid,$scan_type,$now);
        mysqli_stmt_execute($stmt);

        if ($scan_type==='IN') {
            $stmt2 = mysqli_prepare($connection,
              "INSERT INTO attendance(student_id,scan_time,grade,section)
               VALUES(?,?,?,?)"
            );
        } else {
            $stmt2 = mysqli_prepare($connection,
              "INSERT INTO departures(student_id,exit_time,grade,section)
               VALUES(?,?,?,?)"
            );
        }
        mysqli_stmt_bind_param(
            $stmt2,
            "isss",
            $sid,
            $now,
            $student['grade'],
            $student['section']
        );
        mysqli_stmt_execute($stmt2);

        // เตรียมผลลัพธ์ UI
        $scan_result = [
            'student'   => $student,
            'scan_type' => $scan_type,
            'scan_time' => $now
        ];

        // ส่ง Telegram
        // ดึง chat_id ห้องนั้น
        $g = $student['grade'];
        $s = $student['section'];
        $r = mysqli_fetch_assoc(mysqli_query($connection,
            "SELECT chat_id FROM room_chats
             WHERE grade='$g' AND section='$s' LIMIT 1"
        ));
        if (!empty($r['chat_id'])) {
            $name = $student['name'];
            $time = date('H:i:s');
            $text = $scan_type==='IN'
                  ? "✅ นักเรียน {$name} สแกนเข้าเวลา {$time}"
                  : "⏰ นักเรียน {$name} สแกนออกเวลา {$time}";
            sendTelegram($r['chat_id'], $text);
        }

    } else {
        $error_message = 'ไม่พบข้อมูลนักเรียน';
    }
}

// ดึง 10 รายการล่าสุด จาก attendance_logs
$today = date('Y-m-d');
$sql = "
  SELECT al.scan_time,al.scan_type,
         s.name,s.student_code,s.photo,d.department_name
  FROM attendance_logs al
  JOIN students s ON s.id=al.student_id
  JOIN departments d ON d.id=s.department_id
  WHERE DATE(al.scan_time)='$today'
  ORDER BY al.scan_time DESC
  LIMIT 10
";
$recent_scans = mysqli_query($connection, $sql);

// --- HTML หน้า Scan ---
?><!DOCTYPE html>
<html lang="th">
<head>
  <meta charset="UTF-8">
  <title>Scan RFID & แจ้ง Telegram</title>
  <script src="https://cdn.tailwindcss.com"></script>
  <script src="https://unpkg.com/lucide@latest/dist/umd/lucide.js"></script>
  <style> body { font-family: sans-serif } </style>
</head>
<body class="bg-gray-50">

<div class="max-w-3xl mx-auto p-6">
  <h1 class="text-2xl mb-4">สแกน RFID โรงเรียน</h1>

  <form method="post" class="space-y-4 mb-6">
    <div>
      <label>สแกน RFID</label>
      <input type="text" name="rfid_input" autofocus
             class="w-full p-2 border"/>
    </div>
    <div>
      <label>หรือรหัสนักเรียน</label>
      <input type="text" name="student_code_input"
             class="w-full p-2 border"/>
    </div>
    <button type="submit"
      class="px-4 py-2 bg-blue-600 text-white rounded">บันทึก</button>
  </form>

  <?php if ($scan_result): ?>
    <div class="p-4 bg-green-50 rounded mb-6">
      <p class="font-bold text-lg">
        <?php echo $scan_result['scan_type']==='IN'?'เข้า':'ออก'?> สำเร็จ!
      </p>
      <p>ชื่อ: <?php echo $scan_result['student']['name'] ?></p>
      <p>เวลา: <?php echo $scan_result['scan_time'] ?></p>
    </div>
  <?php elseif ($error_message): ?>
    <div class="p-4 bg-red-50 rounded mb-6">
      <p class="text-red-600"><?php echo $error_message ?></p>
    </div>
  <?php endif; ?>

  <h2 class="text-xl mb-2">รายการสแกนล่าสุดวันนี้</h2>
  <ul class="space-y-2">
    <?php while($r = mysqli_fetch_assoc($recent_scans)): ?>
      <li class="p-3 bg-white border rounded flex justify-between">
        <div>
          <p><?= $r['name'] ?> (<?= $r['student_code'] ?>) — <?= $r['department_name'] ?></p>
        </div>
        <div class="text-right">
          <p><?= $r['scan_type']=='IN'?'เข้า':'ออก'?></p>
          <p class="text-sm text-gray-500"><?= date('H:i:s',strtotime($r['scan_time'])) ?></p>
        </div>
      </li>
    <?php endwhile; ?>
  </ul>
</div>

<script>lucide.createIcons()</script>
</body>
</html>
