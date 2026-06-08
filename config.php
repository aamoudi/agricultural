<?php
// 1. بدء الجلسة الآمنة في النظام
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// 2. إعدادات الاتصال بقاعدة البيانات MySQL
define('DB_HOST', '127.0.0.1');
define('DB_USER', 'root');
define('DB_PASS', 'root');
define('DB_NAME', 'agricultural');

try {
    $pdo = new PDO("mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=utf8mb4", DB_USER, DB_PASS);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (PDOException $e) {
    die("فشل الاتصال بقاعدة البيانات: " . $e->getMessage());
}

// 3. بيانات حساب الآدمن الوحيد (ثابتة في الكود ومحمية)
define('ADMIN_USER', 'admin'); // اسم المستخدم الخاص بك

// هذه هي كلمة المرور مفرومة ومشفرة بدالة (PASSWORD_HASH) للأمان
// كلمة المرور الأصلية في هذا المثال هي: "MySecret2026" (يمكنك تغييرها لاحقاً)
define('ADMIN_HASH', '$2y$10$mRz7vLNZ1hUuXWJmS.gPReWJbZq9O5W2iBlrU6iVw7BxtKjKGeI2W'); 

// دالة برمجية بسيطة للتحقق هل أنت مسجل دخولك كآدمن أم لا
function isAdmin() {
    return isset($_SESSION['is_admin']) && $_SESSION['is_admin'] === true;
}
?>