<?php
/**
 * includes/notifications.php — CRUD + хелпери для сповіщень.
 */

if (!function_exists('notify')) {

function notify(PDO $pdo, int $userId, string $type, string $title, ?string $body = null, ?string $link = null): void {
    try {
        $stmt = $pdo->prepare("INSERT INTO notifications (user_id, type, title, body, link) VALUES (?, ?, ?, ?, ?)");
        $stmt->execute([$userId, $type, $title, $body, $link]);
    } catch (PDOException $e) { /* silent */ }
}

function notifyMany(PDO $pdo, array $userIds, string $type, string $title, ?string $body = null, ?string $link = null): void {
    $userIds = array_unique(array_filter(array_map('intval', $userIds)));
    if (empty($userIds)) return;
    try {
        $stmt = $pdo->prepare("INSERT INTO notifications (user_id, type, title, body, link) VALUES (?, ?, ?, ?, ?)");
        foreach ($userIds as $uid) $stmt->execute([$uid, $type, $title, $body, $link]);
    } catch (PDOException $e) { /* silent */ }
}

function usersWithPermission(PDO $pdo, string $permission): array {
    try {
        $stmt = $pdo->prepare("
            SELECT DISTINCT u.id
            FROM users u
            LEFT JOIN user_roles ur ON ur.user_id = u.id
            LEFT JOIN roles r ON r.id = ur.role_id
            LEFT JOIN roles r2 ON r2.id = u.role_id
            WHERE r.{$permission} = 1 OR r2.{$permission} = 1 OR u.role = 'governor'
        ");
        $stmt->execute();
        return array_map('intval', array_column($stmt->fetchAll(), 'id'));
    } catch (PDOException $e) { return []; }
}

function unreadNotificationsCount(PDO $pdo, int $userId): int {
    try {
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0 AND type <> 'mail_received'");
        $stmt->execute([$userId]);
        return (int)$stmt->fetchColumn();
    } catch (PDOException $e) { return 0; }
}

function getRecentNotifications(PDO $pdo, int $userId, int $limit = 10): array {
    try {
        $stmt = $pdo->prepare("SELECT * FROM notifications WHERE user_id = ? AND type <> 'mail_received' ORDER BY created_at DESC LIMIT ?");
        $stmt->bindValue(1, $userId, PDO::PARAM_INT);
        $stmt->bindValue(2, $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    } catch (PDOException $e) { return []; }
}

function markNotificationRead(PDO $pdo, int $notifId, int $userId): void {
    try {
        $pdo->prepare("UPDATE notifications SET is_read = 1 WHERE id = ? AND user_id = ?")
            ->execute([$notifId, $userId]);
    } catch (PDOException $e) {}
}

function markAllNotificationsRead(PDO $pdo, int $userId): void {
    try {
        $pdo->prepare("UPDATE notifications SET is_read = 1 WHERE user_id = ? AND type <> 'mail_received'")->execute([$userId]);
    } catch (PDOException $e) {}
}

function notificationIcon(string $type): string {
    return match ($type) {
        'petition_new'      => 'message-square',
        'petition_answered' => 'message-square-check',
        'case_new'          => 'folder-search',
        'case_judge'        => 'scale',
        'case_message'      => 'message-circle',
        'hearing_new'       => 'calendar',
        'warrant_request'   => 'file-warning',
        'warrant_status'    => 'file-check',
        'decree_sign'       => 'file-signature',
        'role_changed'      => 'shield-user',
        'system'            => 'info',
        default             => 'bell',
    };
}

function notificationIconSvg(string $type, int $size = 20): string {
    $key = notificationIcon($type);
    $paths = [
        'message-square'       => '<path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/>',
        'message-square-check' => '<path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/><path d="m9 10 2 2 4-4"/>',
        'folder-search'        => '<path d="M10.7 20H4a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h3.93a2 2 0 0 1 1.66.9l.82 1.2a2 2 0 0 0 1.66.9H20a2 2 0 0 1 2 2v4"/><circle cx="18" cy="18" r="3"/><path d="m22 22-1.9-1.9"/>',
        'scale'                => '<path d="m16 16 3-8 3 8c-.87.65-1.92 1-3 1s-2.13-.35-3-1Z"/><path d="m2 16 3-8 3 8c-.87.65-1.92 1-3 1s-2.13-.35-3-1Z"/><path d="M7 21h10"/><path d="M12 3v18"/><path d="M3 7h2c2 0 5-1 7-2 2 1 5 2 7 2h2"/>',
        'message-circle'       => '<path d="M7.9 20A9 9 0 1 0 4 16.1L2 22Z"/>',
        'calendar'             => '<rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/>',
        'file-warning'         => '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6"/><path d="M12 9v4"/><path d="M12 17h.01"/>',
        'file-check'           => '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6"/><path d="m9 15 2 2 4-4"/>',
        'file-signature'       => '<path d="M20 19.5v.5a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1v-4.5"/><path d="M18 2l4 4-9.5 9.5H8v-4.5z"/>',
        'shield-user'          => '<path d="M20 13c0 5-3.5 7.5-7.66 8.95a1 1 0 0 1-.67-.01C7.5 20.5 4 18 4 13V6a1 1 0 0 1 1-1c2 0 4.5-1.2 6.24-2.72a1.17 1.17 0 0 1 1.52 0C14.51 3.81 17 5 19 5a1 1 0 0 1 1 1z"/><circle cx="12" cy="10" r="2"/><path d="M8.5 15a4 4 0 0 1 7 0"/>',
        'info'                 => '<circle cx="12" cy="12" r="10"/><path d="M12 16v-4"/><path d="M12 8h.01"/>',
        'bell'                 => '<path d="M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9"/><path d="M10.3 21a1.94 1.94 0 0 0 3.4 0"/>',
    ];
    $inner = $paths[$key] ?? $paths['bell'];
    return '<svg viewBox="0 0 24 24" width="'.$size.'" height="'.$size.'" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">'.$inner.'</svg>';
}

}
