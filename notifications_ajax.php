<?php
require 'db.php';
header('Content-Type: application/json');

if (!isLoggedIn()) { echo json_encode(['success' => false, 'error' => 'auth']); exit; }

$action = $_GET['action'] ?? $_POST['action'] ?? '';
$uid = (int)$_SESSION['user_id'];

if ($action === 'unread') {
    echo json_encode(['success' => true, 'count' => unreadNotificationsCount($pdo, $uid)]);
    exit;
}

if ($action === 'list') {
    $items = getRecentNotifications($pdo, $uid, 10);
    $out = [];
    foreach ($items as $n) {
        $title=(string)$n['title'];
        $body=(string)($n['body']??'');
        $link=(string)($n['link']??'');
        if($link===''&&preg_match('~^prosecutor_complaints\.php\?id=\d+$~D',$body)){
            $link=$body;
            $body=$title;
            $title='Нова заява до прокуратури';
        }
        $out[] = [
            'id'      => (int)$n['id'],
            'type'    => $n['type'],
            'title'   => $title,
            'body'    => $body,
            // Opening an alert marks it read before following its stored link.
            'link'    => 'notifications.php?open=' . (int)$n['id'],
            'is_read' => (int)$n['is_read'],
            'time'    => date('d.m H:i', strtotime($n['created_at'])),
            'icon'    => notificationIconSvg($n['type'], 18),
        ];
    }
    echo json_encode(['success' => true, 'items' => $out]);
    exit;
}

if ($action === 'mark_read' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_check($_POST['csrf'] ?? null)) { echo json_encode(['success' => false]); exit; }
    $id = (int)($_POST['id'] ?? 0);
    if ($id > 0) markNotificationRead($pdo, $id, $uid);
    echo json_encode(['success' => true, 'count' => unreadNotificationsCount($pdo, $uid)]);
    exit;
}

if ($action === 'mark_all' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_check($_POST['csrf'] ?? null)) { echo json_encode(['success' => false]); exit; }
    markAllNotificationsRead($pdo, $uid);
    echo json_encode(['success' => true, 'count' => 0]);
    exit;
}

echo json_encode(['success' => false, 'error' => 'unknown_action']);
