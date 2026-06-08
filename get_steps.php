<?php
// get_steps.php - Native PHP Endpoint
header('Content-Type: application/json; charset=utf-8');

// 1. الاتصال بقاعدة البيانات (استبدله بملف الـ Connection الخاص بمشروعك)
$conn = new mysqli("localhost", "root", "root", "agricultural");

if (isset($_GET['method_cd'])) {
    $method_cd = $_GET['method_cd']; // تأمين المدخلات مطلوب حسب معاييرك الأمنية

    // 2. الاستعلام وجلب الخطوات مرتبة تصاعدياً بناءً على رقم الخطوة step_num
    $query = "SELECT step_num, step_txt, svg_path 
              FROM planting_steps 
              WHERE planting_method_cd = ? 
              ORDER BY step_num ASC";

    $stmt = $conn->prepare($query);
    $stmt->bind_param("s", $method_cd);
    $stmt->execute();
    $result = $stmt->get_result();

    $steps = [];
    while ($row = $result->fetch_assoc()) {
        $steps[] = $row;
    }

    // 3. إرجاع النتيجة للـ JavaScript
    echo json_encode($steps, JSON_UNESCAPED_UNICODE);
} else {
    echo json_encode([]);
}
