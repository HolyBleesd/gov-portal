<?php
if (!function_exists('csrf_token')) {

function csrf_token(): string {
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_check(?string $token): bool {
    return !empty($token) && hash_equals($_SESSION['csrf'] ?? '', $token);
}

function log_activity(PDO $pdo, int $userId, string $action, ?int $targetId = null, ?string $targetTitle = null, string $targetType = 'news'): void {
    try {
        $stmt = $pdo->prepare("INSERT INTO activity_log (user_id, action, target_id, target_title, target_type) VALUES (?, ?, ?, ?, ?)");
        $stmt->execute([$userId, $action, $targetId, $targetTitle, $targetType]);
    } catch (PDOException $e) {
        // silent — сумісність зі старою схемою без target_type
        try {
            $stmt = $pdo->prepare("INSERT INTO activity_log (user_id, action, target_id, target_title) VALUES (?, ?, ?, ?)");
            $stmt->execute([$userId, $action, $targetId, $targetTitle]);
        } catch (PDOException $e2) { /* silent */ }
    }
}

function mark_read(PDO $pdo, int $userId, int $newsId): void {
    try {
        $stmt = $pdo->prepare("INSERT IGNORE INTO read_marks (user_id, news_id) VALUES (?, ?)");
        $stmt->execute([$userId, $newsId]);
    } catch (PDOException $e) { /* silent */ }
}

function contains_profanity(string $text): bool {
    $bad = [
        'хуй','хуя','хує','хуи','хер','пизд','пізд','їб','йоб','йоп',
        'бля','сука','сук','муда','муди','гандон','гівно','говно',
        'дерьм','лайно','жоп','срак','долбо','далбо','підар','пидар',
        'педік','педик','уеб','уйоб','уїб','наху','наїб','заїб',
        'fuck','shit','bitch','asshole','bastard','dick','pussy','cunt','whore','slut',
        'пнх',
    ];

    $norm = mb_strtolower($text, 'UTF-8');
    $norm = strtr($norm, ['0'=>'о','@'=>'а','4'=>'ч','3'=>'з','$'=>'с','1'=>'і','ё'=>'е','ї'=>'і','є'=>'е']);
    $norm = preg_replace('/[^\p{L}]+/u', '', $norm);
    if ($norm === '') return false;

    foreach ($bad as $word) {
        if (mb_strpos($norm, $word) !== false) return true;
    }
    return false;
}

function activity_text(string $action): string {
    return match($action) {
        'created'         => 'опублікував',
        'updated'         => 'відредагував',
        'deleted'         => 'видалив',
        'pinned'          => 'закріпив',
        'unpinned'        => 'відкріпив',
        'version'         => 'завантажив нову версію',
        'answered'        => 'відповів на звернення',
        'maintenance_on'  => 'увімкнув режим ТО',
        'maintenance_off' => 'вимкнув режим ТО',
        'banned'          => 'заблокував користувача',
        'unbanned'        => 'розблокував користувача',
        'invite_created'  => 'створив запрошення',
        'role_changed'    => 'змінив ролі користувача',
        default           => 'виконав дію з',
    };
}

function activity_icon(string $action): string {
    return match($action) {
        'created'         => '<path d="M19 13h-6v6h-2v-6H5v-2h6V5h2v6h6v2z"/>',
        'updated'         => '<path d="M3 17.25V21h3.75L17.81 9.94l-3.75-3.75L3 17.25zM20.71 7.04c.39-.39.39-1.02 0-1.41l-2.34-2.34c-.39-.39-1.02-.39-1.41 0l-1.83 1.83 3.75 3.75 1.83-1.83z"/>',
        'deleted'         => '<path d="M6 19c0 1.1.9 2 2 2h8c1.1 0 2-.9 2-2V7H6v12zM19 4h-3.5l-1-1h-5l-1 1H5v2h14V4z"/>',
        'pinned'          => '<path d="M14 4v5h1v2h-1v9h-2v-9H11V9h1V4h2z"/>',
        'unpinned'        => '<path d="M14 4v5h1v2h-1v9h-2v-9H11V9h1V4h2z" opacity="0.4"/>',
        'version'         => '<path d="M14 2H6c-1.1 0-1.99.9-1.99 2L4 20c0 1.1.89 2 1.99 2H18c1.1 0 2-.9 2-2V8l-6-6z"/>',
        'answered'        => '<path d="M20 2H4c-1.1 0-2 .9-2 2v18l4-4h14c1.1 0 2-.9 2-2V4c0-1.1-.9-2-2-2z"/>',
        'maintenance_on'  => '<path d="M22.7 19l-9.1-9.1c.9-2.3.4-5-1.5-6.9-2-2-5-2.4-7.4-1.3L9 6 6 9 1.6 4.7C.4 7.1.9 10.1 2.9 12.1c1.9 1.9 4.6 2.4 6.9 1.5l9.1 9.1c.4.4 1 .4 1.4 0l2.3-2.3c.5-.4.5-1.1.1-1.4z"/>',
        'maintenance_off' => '<path d="M9 16.17L4.83 12l-1.42 1.41L9 19 21 7l-1.41-1.41z"/>',
        'banned'          => '<circle cx="12" cy="12" r="10"/><path d="M4.93 4.93l14.14 14.14"/>',
        'unbanned'        => '<path d="M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zm-2 15l-5-5 1.41-1.41L10 14.17l7.59-7.59L19 8l-9 9z"/>',
        'invite_created'  => '<path d="M19 13h-6v6h-2v-6H5v-2h6V5h2v6h6v2z"/>',
        'role_changed'    => '<path d="M12 1L3 5v6c0 5.55 3.84 10.74 9 12 5.16-1.26 9-6.45 9-12V5l-9-4z"/>',
        default           => '<path d="M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2z"/>',
    };
}

}