<?php
require 'db.php';
header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !isGovernor()) {
    echo json_encode(['success' => false, 'error' => 'Немає доступу']);
    exit;
}

if (!csrf_check($_POST['csrf'] ?? null)) {
    echo json_encode(['success' => false, 'error' => 'Помилка CSRF']);
    exit;
}

if (!isset($_FILES['file']) || $_FILES['file']['error'] !== UPLOAD_ERR_OK) {
    echo json_encode(['success' => false, 'error' => 'Файл не отримано']);
    exit;
}

try {
    $uploadPath = security_store_upload($_FILES['file'], ['jpg','jpeg','png','gif','webp','mp4','pdf','doc','docx'], 50 * 1024 * 1024, 'news');
    echo json_encode(['success' => true, 'file_path' => $uploadPath], JSON_UNESCAPED_UNICODE);
} catch (RuntimeException $e) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
}
