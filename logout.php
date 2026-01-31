<?php
require_once 'config.php';

// ล้างข้อมูล session
$_SESSION = array();

// ทำลาย session cookie
if (ini_get("session.use_cookies")) {
    $params = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000,
        $params["path"], $params["domain"],
        $params["secure"], $params["httponly"]
    );
}

// ทำลาย session
session_destroy();

// เปลี่ยนเส้นทางไปยังหน้าล็อกอิน
header('Location: login.php?logout=1');
exit();
?>