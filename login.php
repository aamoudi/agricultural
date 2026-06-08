<?php
require_once 'config.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = trim($_POST['password'] ?? '');

    // التحقق من اسم المستخدم ومطابقة كلمة المرور المشفرة
    if ($username === ADMIN_USER && password_verify($password, ADMIN_HASH)) {
        // نجاح تسجيل الدخول - نفتح لك الجلسة كمسؤول
        $_SESSION['is_admin'] = true;
        $_SESSION['admin_user'] = ADMIN_USER;
        
        // إعادة توجيهك للصفحة الرئيسية للموقع لتجد أزرار التحكم قد ظهرت
        header("Location: index.php");
        exit;
    } else {
        $error = "بيانات الدخول غير صحيحة!";
    }
}
?>