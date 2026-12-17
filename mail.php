<?php
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/includes/court_docket.php';
if (!isLoggedIn()) { header('Location: auth.php?mode=login'); exit; }

set_exception_handler(static function (Throwable $exception): void {
    error_log('mail.php request failed: ' . $exception->getMessage() . ' at ' . $exception->getFile() . ':' . $exception->getLine());
    if (!headers_sent()) {
        http_response_code(503);
        header('Content-Type: text/html; charset=utf-8');
        echo '<!doctype html><html lang="uk"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Помилка пошти</title><link rel="stylesheet" href="style.css"><style>body{min-height:100vh;display:grid;place-items:center;padding:24px;background:var(--bg-base,#f4f6fa);color:var(--text-main,#17243a);font:16px system-ui,sans-serif}.mail-failure{max-width:720px;padding:32px;border:1px solid #d7dce5;border-radius:12px;background:var(--bg-panel,#fff);box-shadow:0 12px 36px #17243a12}.mail-failure h1{margin:0 0 12px;font-size:1.35rem}.mail-failure p{margin:0;color:var(--text-muted,#68768a);line-height:1.6}.mail-failure pre{max-width:100%;overflow:auto;white-space:pre-wrap;overflow-wrap:anywhere}</style></head><body><main class="mail-failure"><h1>Не вдалося завантажити пошту</h1><p>Виникла помилка під час обробки запиту.</p>';
        if (function_exists('isGovernor') && isGovernor()) {
            echo '<details style="margin-top:18px"><summary>Технічні дані для діагностики</summary><pre>' . htmlspecialchars(get_class($exception) . ': ' . $exception->getMessage() . "\n" . basename($exception->getFile()) . ':' . $exception->getLine(), ENT_QUOTES, 'UTF-8') . '</pre></details>';
        }
        echo '</main></body></html>';
    }
    exit;
});

$uid = (int)$_SESSION['user_id'];
try {
    // Keep DATETIME values written by MySQL timezone-independent (UTC).
    $pdo->exec("SET time_zone = '+00:00'");
} catch (Throwable $timezoneError) {
    error_log('Mail UTC session timezone could not be set: ' . $timezoneError->getMessage());
}
function mail_datetime(?string $value, string $format = 'd.m.Y H:i'): string {
    if (!$value) return '';
    try {
        return (new DateTimeImmutable($value, new DateTimeZone('UTC')))
            ->setTimezone(new DateTimeZone('Europe/Kyiv'))
            ->format($format);
    } catch (Throwable $dateError) {
        return '';
    }
}
try {
$pdo->exec("CREATE TABLE IF NOT EXISTS mail_messages (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    sender_id INT NOT NULL,
    subject VARCHAR(200) NOT NULL,
    body TEXT NOT NULL,
    sent_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_mail_sender (sender_id), INDEX idx_mail_sent (sent_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
$pdo->exec("CREATE TABLE IF NOT EXISTS mail_recipients (
    message_id INT UNSIGNED NOT NULL,
    user_id INT NOT NULL,
    is_read TINYINT(1) NOT NULL DEFAULT 0,
    PRIMARY KEY (message_id, user_id), INDEX idx_mail_recipient (user_id, is_read)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
$pdo->exec("CREATE TABLE IF NOT EXISTS mail_attachments (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    message_id INT UNSIGNED NOT NULL,
    original_name VARCHAR(255) NOT NULL,
    stored_name VARCHAR(80) NOT NULL,
    mime_type VARCHAR(150) NOT NULL,
    file_size INT UNSIGNED NOT NULL,
    INDEX idx_mail_attachment (message_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

// Idempotent mail feature migrations for installations created before these fields existed.
$mailColumns = [
    'mail_messages' => [
        'parent_id' => "INT UNSIGNED NULL",
        'thread_id' => "INT UNSIGNED NULL",
    ],
    'mail_recipients' => [
        'folder' => "VARCHAR(16) NOT NULL DEFAULT 'inbox'",
        'recipient_type' => "VARCHAR(8) NOT NULL DEFAULT 'to'",
        'is_important' => "TINYINT(1) NOT NULL DEFAULT 0",
        'delivered_at' => "DATETIME NULL",
        'read_at' => "DATETIME NULL",
    ],
    'mail_attachments' => [
        'watermarked' => "TINYINT(1) NOT NULL DEFAULT 0",
    ],
];
foreach ($mailColumns as $table => $columns) {
    foreach ($columns as $column => $definition) {
        $exists = $pdo->query("SHOW COLUMNS FROM `$table` LIKE " . $pdo->quote($column))->fetch();
        if (!$exists) $pdo->exec("ALTER TABLE `$table` ADD COLUMN `$column` $definition");
    }
}
$pdo->exec("CREATE TABLE IF NOT EXISTS mail_sender_state (
    message_id INT UNSIGNED NOT NULL,
    user_id INT NOT NULL,
    folder VARCHAR(16) NOT NULL DEFAULT 'sent',
    is_important TINYINT(1) NOT NULL DEFAULT 0,
    PRIMARY KEY (message_id, user_id), INDEX idx_mail_sender_folder (user_id, folder, is_important)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
$pdo->exec("CREATE TABLE IF NOT EXISTS mail_drafts (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    subject VARCHAR(200) NOT NULL DEFAULT '',
    body TEXT NOT NULL,
    recipient_ids TEXT NOT NULL,
    decree_ids TEXT NULL,
    bcc_recipient_ids TEXT NULL,
    parent_id INT UNSIGNED NULL,
    thread_id INT UNSIGNED NULL,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_mail_drafts_user (user_id, updated_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
$draftColumns = ['parent_id' => 'INT UNSIGNED NULL', 'thread_id' => 'INT UNSIGNED NULL', 'decree_ids' => 'TEXT NULL', 'bcc_recipient_ids' => 'TEXT NULL'];
foreach ($draftColumns as $column => $definition) {
    $exists = $pdo->query("SHOW COLUMNS FROM mail_drafts LIKE " . $pdo->quote($column))->fetch();
    if (!$exists) $pdo->exec("ALTER TABLE mail_drafts ADD COLUMN `$column` $definition");
}
$pdo->exec("CREATE TABLE IF NOT EXISTS mail_settings (
    user_id INT NOT NULL PRIMARY KEY,
    notifications_enabled TINYINT(1) NOT NULL DEFAULT 1,
    highlight_important TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
$pdo->exec("CREATE TABLE IF NOT EXISTS mail_decree_links (
    message_id INT UNSIGNED NOT NULL,
    decree_id INT NOT NULL,
    PRIMARY KEY (message_id, decree_id), INDEX idx_mail_decree (decree_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
$pdo->exec("UPDATE mail_messages SET thread_id=id WHERE thread_id IS NULL");
$pdo->exec("UPDATE mail_recipients r JOIN mail_messages m ON m.id=r.message_id SET r.delivered_at=m.sent_at WHERE r.delivered_at IS NULL");
$pdo->exec("INSERT IGNORE INTO mail_sender_state (message_id, user_id, folder) SELECT id, sender_id, 'sent' FROM mail_messages");
} catch (PDOException $e) {
    throw $e;
}

$mailDir = __DIR__ . '/uploads/mail';
$mailStorageReady = is_dir($mailDir) || (mkdir($mailDir, 0750, true) && is_dir($mailDir));
if ($mailStorageReady && !file_exists($mailDir . '/.htaccess')) {
    $mailStorageReady = file_put_contents($mailDir . '/.htaccess', "Require all denied\nDeny from all\n") !== false;
}
if (!$mailStorageReady) {
    error_log('Mail attachments unavailable: cannot initialize private storage at ' . $mailDir);
}

if (isset($_GET['preview'])) {
    $attachmentId = filter_var($_GET['preview'], FILTER_VALIDATE_INT);
    $stmt = $pdo->prepare("SELECT a.* FROM mail_attachments a JOIN mail_messages m ON m.id=a.message_id
        LEFT JOIN mail_recipients r ON r.message_id=m.id AND r.user_id=? AND r.folder<>'deleted' WHERE a.id=? AND (EXISTS (SELECT 1 FROM mail_sender_state ss WHERE ss.message_id=m.id AND ss.user_id=? AND ss.folder<>'deleted') OR r.user_id IS NOT NULL)");
    $stmt->execute([$uid, $attachmentId ?: 0, $uid]);
    $file = $stmt->fetch();
    $path = $file ? $mailDir . '/' . basename($file['stored_name']) : '';
    $imageInfo = $path && is_file($path) ? @getimagesize($path) : false;
    $safeImageTypes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
    $imageMime = $imageInfo['mime'] ?? '';
    if (!$file || !$imageInfo || !in_array($imageMime, $safeImageTypes, true)) {
        http_response_code(404); exit('Зображення не знайдено.');
    }
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header("Content-Security-Policy: default-src 'none'; sandbox");
    header('Cache-Control: private, no-store');
    header('Content-Type: ' . $imageMime);
    header('Content-Length: ' . filesize($path));
    header("Content-Disposition: inline; filename*=UTF-8''" . rawurlencode($file['original_name']));
    readfile($path); exit;
}

if (($_GET['download'] ?? '') !== '') {
    $attachmentId = filter_var($_GET['download'], FILTER_VALIDATE_INT);
    $stmt = $pdo->prepare("SELECT a.* FROM mail_attachments a JOIN mail_messages m ON m.id=a.message_id
        LEFT JOIN mail_recipients r ON r.message_id=m.id AND r.user_id=? AND r.folder<>'deleted' WHERE a.id=? AND (EXISTS (SELECT 1 FROM mail_sender_state ss WHERE ss.message_id=m.id AND ss.user_id=? AND ss.folder<>'deleted') OR r.user_id IS NOT NULL)");
    $stmt->execute([$uid, $attachmentId ?: 0, $uid]);
    $file = $stmt->fetch();
    $path = $file ? $mailDir . '/' . basename($file['stored_name']) : '';
    if (!$file || !is_file($path)) { http_response_code(404); exit('Файл не знайдено.'); }
    header('X-Content-Type-Options: nosniff');
    header('Content-Type: application/octet-stream');
    header("Content-Disposition: attachment; filename*=UTF-8''" . rawurlencode($file['original_name']));
    header('Content-Length: ' . filesize($path));
    readfile($path); exit;
}

$error = '';
$success = '';
$viewId = filter_var($_GET['id'] ?? 0, FILTER_VALIDATE_INT) ?: 0;
$allowedBoxes = ['inbox', 'sent', 'important', 'trash', 'drafts', 'settings'];
$box = in_array($_GET['box'] ?? 'inbox', $allowedBoxes, true) ? $_GET['box'] : 'inbox';
$boxTitles = ['inbox' => 'Вхідні', 'sent' => 'Надіслані', 'important' => 'Важливі', 'drafts' => 'Чернетки', 'trash' => 'Кошик', 'settings' => 'Налаштування'];
$boxTitle = $boxTitles[$box];
$searchTerm = trim($_GET['q'] ?? '');
$senderFilter = trim($_GET['sender'] ?? '');
$dateFrom = trim($_GET['date_from'] ?? '');
$dateTo = trim($_GET['date_to'] ?? '');
$requestedDraftId = filter_var($_GET['draft'] ?? 0, FILTER_VALIDATE_INT) ?: 0;

$settingsStmt = $pdo->prepare('SELECT highlight_important FROM mail_settings WHERE user_id=?');
$settingsStmt->execute([$uid]);
$mailSettings = $settingsStmt->fetch() ?: ['highlight_important' => 1];
$draft = null;
if ($requestedDraftId) {
    $draftStmt = $pdo->prepare('SELECT * FROM mail_drafts WHERE id=? AND user_id=?');
    $draftStmt->execute([$requestedDraftId, $uid]);
    $draft = $draftStmt->fetch() ?: null;
}
$draftRecipientsForForm = $draft ? (json_decode($draft['recipient_ids'], true) ?: []) : [];
$draftBccRecipientsForForm = $draft ? (json_decode($draft['bcc_recipient_ids'] ?? '[]', true) ?: []) : [];
$draftDecreeIdsForForm = $draft ? (json_decode($draft['decree_ids'] ?? '[]', true) ?: []) : [];
$formSubject = $_POST['subject'] ?? ($draft['subject'] ?? '');
$formBody = $_POST['body'] ?? ($draft['body'] ?? '');
$presetRecipientId = filter_var($_GET['to'] ?? 0, FILTER_VALIDATE_INT) ?: 0;
$formRecipients = $_POST['recipients'] ?? ($draft ? $draftRecipientsForForm : ($presetRecipientId > 0 ? [$presetRecipientId] : []));
$formBccRecipients = $_POST['bcc_recipients'] ?? ($draft ? $draftBccRecipientsForForm : []);
$formDecreeIds = $_POST['decree_ids'] ?? $draftDecreeIdsForForm;
$formParentId = filter_var($_POST['parent_id'] ?? ($draft['parent_id'] ?? 0), FILTER_VALIDATE_INT) ?: 0;
$formDraftId = $draft ? (int)$draft['id'] : 0;
$savedDraft = isset($_GET['saved']) && $_GET['saved'] === '1' && $draft !== null;
$openCompose = (($_GET['compose'] ?? '') === '1') || ($draft !== null) || ($_SERVER['REQUEST_METHOD'] === 'POST' && $error);
$decreesForCompose = [];
try {
    $decreesForCompose = $pdo->query("SELECT id, title, number FROM decrees WHERE classification='public' ORDER BY created_at DESC LIMIT 100")->fetchAll();
} catch (PDOException $e) {
    error_log('Mail public decree list unavailable: ' . $e->getMessage());
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_check($_POST['csrf'] ?? null)) {
        $error = 'Сесія застаріла. Оновіть сторінку та спробуйте ще раз.';
    } elseif (($_POST['action'] ?? '') === 'save_settings') {
        $pdo->prepare("INSERT INTO mail_settings (user_id, highlight_important) VALUES (?, ?)
            ON DUPLICATE KEY UPDATE highlight_important=VALUES(highlight_important)")
            ->execute([$uid, isset($_POST['highlight_important']) ? 1 : 0]);
        header('Location: mail.php?box=' . urlencode($_POST['return_box'] ?? 'inbox') . '&settings=1'); exit;
    } elseif (in_array(($_POST['action'] ?? ''), ['save_draft', 'autosave_draft'], true)) {
        $isAutosave = ($_POST['action'] ?? '') === 'autosave_draft';
        $draftId = filter_var($_POST['draft_id'] ?? 0, FILTER_VALIDATE_INT) ?: 0;
        $draftSubject = mb_substr(trim($_POST['subject'] ?? ''), 0, 200);
        $draftBody = mb_substr(trim($_POST['body'] ?? ''), 0, 20000);
        $draftRecipients = array_values(array_unique(array_filter(array_map('intval', $_POST['recipients'] ?? []), fn($id) => $id > 0 && $id !== $uid)));
        $draftBccRecipients = array_values(array_unique(array_filter(array_map('intval', $_POST['bcc_recipients'] ?? []), fn($id) => $id > 0 && $id !== $uid)));
        $draftBccRecipients = array_values(array_diff($draftBccRecipients, $draftRecipients));
        $draftDecrees = array_values(array_unique(array_filter(array_map('intval', $_POST['decree_ids'] ?? []), fn($id) => $id > 0)));
        if ($draftDecrees) {
            $marks = implode(',', array_fill(0, count($draftDecrees), '?'));
            $publicDraftDocs = $pdo->prepare("SELECT id FROM decrees WHERE classification='public' AND id IN ($marks)");
            $publicDraftDocs->execute($draftDecrees);
            $draftDecrees = array_map('intval', $publicDraftDocs->fetchAll(PDO::FETCH_COLUMN));
        }
        $draftParentId = filter_var($_POST['parent_id'] ?? 0, FILTER_VALIDATE_INT) ?: 0;
        $draftThreadId = 0;
        if ($draftParentId) {
            $parentCheck = $pdo->prepare("SELECT m.thread_id FROM mail_messages m WHERE m.id=? AND
                (EXISTS (SELECT 1 FROM mail_sender_state ss WHERE ss.message_id=m.id AND ss.user_id=? AND ss.folder<>'deleted') OR EXISTS (SELECT 1 FROM mail_recipients mr WHERE mr.message_id=m.id AND mr.user_id=? AND mr.folder<>'deleted'))");
            $parentCheck->execute([$draftParentId, $uid, $uid]);
            $draftThreadId = (int)($parentCheck->fetchColumn() ?: 0);
            if (!$draftThreadId) $draftParentId = 0;
        }
        if ($draftRecipients) {
            $allDraftRecipients = array_values(array_unique(array_merge($draftRecipients, $draftBccRecipients)));
            $marks = implode(',', array_fill(0, count($allDraftRecipients), '?'));
            $valid = $pdo->prepare("SELECT id FROM users WHERE id IN ($marks)");
            $valid->execute($allDraftRecipients);
            $validIds = array_map('intval', $valid->fetchAll(PDO::FETCH_COLUMN));
            $draftRecipients = array_values(array_intersect($draftRecipients, $validIds));
            $draftBccRecipients = array_values(array_intersect($draftBccRecipients, $validIds));
        } elseif ($draftBccRecipients) {
            $marks = implode(',', array_fill(0, count($draftBccRecipients), '?'));
            $valid = $pdo->prepare("SELECT id FROM users WHERE id IN ($marks)");
            $valid->execute($draftBccRecipients);
            $draftBccRecipients = array_map('intval', $valid->fetchAll(PDO::FETCH_COLUMN));
        }
        $payload = json_encode($draftRecipients, JSON_UNESCAPED_UNICODE);
        $bccPayload = json_encode($draftBccRecipients, JSON_UNESCAPED_UNICODE);
        if ($draftId) {
            $stmt = $pdo->prepare('UPDATE mail_drafts SET subject=?, body=?, recipient_ids=?, bcc_recipient_ids=?, decree_ids=?, parent_id=?, thread_id=? WHERE id=? AND user_id=?');
            $stmt->execute([$draftSubject, $draftBody, $payload, $bccPayload, json_encode($draftDecrees), $draftParentId ?: null, $draftThreadId ?: null, $draftId, $uid]);
            $ownerCheck = $pdo->prepare('SELECT id FROM mail_drafts WHERE id=? AND user_id=?');
            $ownerCheck->execute([$draftId, $uid]);
            if (!$ownerCheck->fetchColumn()) $draftId = 0;
        }
        if (!$draftId) {
            $pdo->prepare('INSERT INTO mail_drafts (user_id, subject, body, recipient_ids, bcc_recipient_ids, decree_ids, parent_id, thread_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?)')->execute([$uid, $draftSubject, $draftBody, $payload, $bccPayload, json_encode($draftDecrees), $draftParentId ?: null, $draftThreadId ?: null]);
            $draftId = (int)$pdo->lastInsertId();
        }
        if ($isAutosave) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok' => true, 'draft_id' => $draftId]);
            exit;
        }
        header('Location: mail.php?box=drafts&draft=' . $draftId . '&saved=1'); exit;
    } elseif (($_POST['action'] ?? '') === 'delete_draft') {
        $draftId = filter_var($_POST['draft_id'] ?? 0, FILTER_VALIDATE_INT) ?: 0;
        $pdo->prepare('DELETE FROM mail_drafts WHERE id=? AND user_id=?')->execute([$draftId, $uid]);
        header('Location: mail.php?box=drafts'); exit;
    } elseif (in_array(($_POST['action'] ?? ''), ['move_trash', 'restore_mail', 'delete_mail', 'toggle_important'], true)) {
        $mailId = filter_var($_POST['message_id'] ?? 0, FILTER_VALIDATE_INT) ?: 0;
        $actionThreadId = filter_var($_POST['thread_id'] ?? 0, FILTER_VALIDATE_INT) ?: 0;
        if (!$actionThreadId && $mailId) {
            $threadLookup = $pdo->prepare('SELECT thread_id FROM mail_messages WHERE id=?');
            $threadLookup->execute([$mailId]);
            $actionThreadId = (int)$threadLookup->fetchColumn();
        }
        $action = $_POST['action'];
        if ($actionThreadId > 0) {
            $threadAccess = $pdo->prepare("SELECT 1 FROM mail_messages m WHERE m.thread_id=? AND (EXISTS (SELECT 1 FROM mail_recipients r WHERE r.message_id=m.id AND r.user_id=? AND r.folder<>'deleted') OR EXISTS (SELECT 1 FROM mail_sender_state s WHERE s.message_id=m.id AND s.user_id=? AND s.folder<>'deleted')) LIMIT 1");
            $threadAccess->execute([$actionThreadId, $uid, $uid]);
            if ($threadAccess->fetchColumn()) {
                $threadMessages = 'SELECT id FROM mail_messages WHERE thread_id=?';
                if ($action === 'move_trash') {
                    $pdo->prepare("UPDATE mail_recipients SET folder='trash' WHERE user_id=? AND folder<>'deleted' AND message_id IN ($threadMessages)")->execute([$uid, $actionThreadId]);
                    $pdo->prepare("UPDATE mail_sender_state SET folder='trash' WHERE user_id=? AND folder<>'deleted' AND message_id IN ($threadMessages)")->execute([$uid, $actionThreadId]);
                } elseif ($action === 'restore_mail') {
                    $pdo->prepare("UPDATE mail_recipients SET folder='inbox' WHERE user_id=? AND folder='trash' AND message_id IN ($threadMessages)")->execute([$uid, $actionThreadId]);
                    $pdo->prepare("UPDATE mail_sender_state SET folder='sent' WHERE user_id=? AND folder='trash' AND message_id IN ($threadMessages)")->execute([$uid, $actionThreadId]);
                } elseif ($action === 'delete_mail') {
                    $pdo->prepare("UPDATE mail_recipients SET folder='deleted' WHERE user_id=? AND folder='trash' AND message_id IN ($threadMessages)")->execute([$uid, $actionThreadId]);
                    $pdo->prepare("UPDATE mail_sender_state SET folder='deleted' WHERE user_id=? AND folder='trash' AND message_id IN ($threadMessages)")->execute([$uid, $actionThreadId]);
                } else {
                    $stateStmt = $pdo->prepare("SELECT MAX(is_important) FROM (SELECT is_important FROM mail_recipients WHERE user_id=? AND message_id IN ($threadMessages) UNION ALL SELECT is_important FROM mail_sender_state WHERE user_id=? AND message_id IN ($threadMessages)) thread_flags");
                    $stateStmt->execute([$uid, $actionThreadId, $uid, $actionThreadId]);
                    $newImportant = $stateStmt->fetchColumn() ? 0 : 1;
                    $pdo->prepare("UPDATE mail_recipients SET is_important=? WHERE user_id=? AND message_id IN ($threadMessages)")->execute([$newImportant, $uid, $actionThreadId]);
                    $pdo->prepare("UPDATE mail_sender_state SET is_important=? WHERE user_id=? AND message_id IN ($threadMessages)")->execute([$newImportant, $uid, $actionThreadId]);
                }
            }
        } elseif ($action === 'move_trash') {
            $pdo->prepare("UPDATE mail_recipients SET folder='trash' WHERE message_id=? AND user_id=?")->execute([$mailId, $uid]);
            $pdo->prepare("UPDATE mail_sender_state SET folder='trash' WHERE message_id=? AND user_id=?")->execute([$mailId, $uid]);
        } elseif ($action === 'restore_mail') {
            $pdo->prepare("UPDATE mail_recipients SET folder='inbox' WHERE message_id=? AND user_id=? AND folder='trash'")->execute([$mailId, $uid]);
            $pdo->prepare("UPDATE mail_sender_state SET folder='sent' WHERE message_id=? AND user_id=? AND folder='trash'")->execute([$mailId, $uid]);
        } elseif ($action === 'delete_mail') {
            $pdo->prepare("UPDATE mail_recipients SET folder='deleted' WHERE message_id=? AND user_id=? AND folder='trash'")->execute([$mailId, $uid]);
            $pdo->prepare("UPDATE mail_sender_state SET folder='deleted' WHERE message_id=? AND user_id=? AND folder='trash'")->execute([$mailId, $uid]);
        } else {
            $pdo->prepare('UPDATE mail_recipients SET is_important=1-is_important WHERE message_id=? AND user_id=?')->execute([$mailId, $uid]);
            $pdo->prepare('UPDATE mail_sender_state SET is_important=1-is_important WHERE message_id=? AND user_id=?')->execute([$mailId, $uid]);
        }
        $returnBox = in_array($_POST['return_box'] ?? '', ['inbox','sent','important','trash'], true) ? $_POST['return_box'] : 'inbox';
        header('Location: mail.php?box=' . $returnBox); exit;
    } elseif (($_POST['action'] ?? '') === 'send') {
        $subject = trim($_POST['subject'] ?? '');
        $body = trim($_POST['body'] ?? '');
        $draftId = filter_var($_POST['draft_id'] ?? 0, FILTER_VALIDATE_INT) ?: 0;
        $parentId = filter_var($_POST['parent_id'] ?? 0, FILTER_VALIDATE_INT) ?: 0;
        $threadId = 0;
        $decreeIds = array_values(array_unique(array_filter(array_map('intval', $_POST['decree_ids'] ?? []), fn($id) => $id > 0)));
        $toRecipientIds = array_values(array_unique(array_filter(array_map('intval', $_POST['recipients'] ?? []), fn($id) => $id > 0 && $id !== $uid)));
        $bccRecipientIds = array_values(array_unique(array_filter(array_map('intval', $_POST['bcc_recipients'] ?? []), fn($id) => $id > 0 && $id !== $uid)));
        $bccRecipientIds = array_values(array_diff($bccRecipientIds, $toRecipientIds));
        $recipientIds = array_values(array_unique(array_merge($toRecipientIds, $bccRecipientIds)));
        if ($subject === '' || mb_strlen($subject) > 200) $error = 'Вкажіть тему листа (до 200 символів).';
        elseif ($body === '' || mb_strlen($body) > 20000) $error = 'Вкажіть текст листа (до 20 000 символів).';
        elseif (!$recipientIds || count($recipientIds) > 50) $error = 'Виберіть від одного до 50 адресатів у полях «Кому» або «Прихована копія».';

        if (!$error && $parentId) {
            $parentCheck = $pdo->prepare("SELECT m.thread_id FROM mail_messages m WHERE m.id=? AND
                (EXISTS (SELECT 1 FROM mail_sender_state ss WHERE ss.message_id=m.id AND ss.user_id=? AND ss.folder<>'deleted') OR EXISTS (SELECT 1 FROM mail_recipients mr WHERE mr.message_id=m.id AND mr.user_id=? AND mr.folder<>'deleted'))");
            $parentCheck->execute([$parentId, $uid, $uid]);
            $threadId = (int)($parentCheck->fetchColumn() ?: 0);
            if (!$threadId) $error = 'Ланцюжок листів недоступний.';
        }

        if (!$error && $decreeIds) {
            if (count($decreeIds) > 10) $error = 'Можна прикріпити не більше 10 постанов.';
            else {
                $marks = implode(',', array_fill(0, count($decreeIds), '?'));
                $publicCheck = $pdo->prepare("SELECT id FROM decrees WHERE classification='public' AND id IN ($marks)");
                $publicCheck->execute($decreeIds);
                $decreeIds = array_map('intval', $publicCheck->fetchAll(PDO::FETCH_COLUMN));
                if (!$decreeIds) $error = 'Посилання доступні лише на публічні постанови.';
            }
        }

        if (!$error && $threadId) {
            $participantsStmt = $pdo->prepare("SELECT DISTINCT participant_id FROM (
                SELECT m.sender_id AS participant_id FROM mail_messages m JOIN mail_sender_state ss ON ss.message_id=m.id AND ss.user_id=m.sender_id WHERE m.thread_id=? AND ss.folder<>'deleted'
                UNION SELECT r.user_id AS participant_id FROM mail_recipients r JOIN mail_messages m ON m.id=r.message_id WHERE m.thread_id=? AND r.folder<>'deleted'
            ) thread_participants");
            $participantsStmt->execute([$threadId, $threadId]);
            $participants = array_map('intval', $participantsStmt->fetchAll(PDO::FETCH_COLUMN));
            if (array_diff($recipientIds, $participants)) $error = 'Відповідати в цьому ланцюжку можна лише його учасникам.';
        }

        $uploaded = [];
        if (!$error && isset($_FILES['attachments']) && is_array($_FILES['attachments']['name'])) {
            $count = count($_FILES['attachments']['name']);
            if ($count > 0 && !$mailStorageReady) $error = 'Сховище вкладень недоступне. Лист без файлів можна надіслати пізніше.';
            if ($count > 5) $error = 'Можна прикріпити не більше 5 файлів.';
            $totalSize = 0;
            for ($i = 0; !$error && $i < $count; $i++) {
                $err = $_FILES['attachments']['error'][$i] ?? UPLOAD_ERR_NO_FILE;
                if ($err === UPLOAD_ERR_NO_FILE) continue;
                if ($err !== UPLOAD_ERR_OK) { $error = 'Не вдалося завантажити один із файлів.'; break; }
                $size = (int)$_FILES['attachments']['size'][$i];
                $totalSize += $size;
                if ($size < 1 || $size > 10 * 1024 * 1024 || $totalSize > 20 * 1024 * 1024) { $error = 'Один файл має бути до 10 МБ, загальний розмір — до 20 МБ.'; break; }
                $tmp = $_FILES['attachments']['tmp_name'][$i];
                if (!is_uploaded_file($tmp)) { $error = 'Некоректний файл вкладення.'; break; }
                $name = trim(str_replace(["\0", "\r", "\n"], '', basename($_FILES['attachments']['name'][$i])));
                if ($name === '') $name = 'attachment';
                $mime = 'application/octet-stream';
                if (class_exists('finfo')) { $fi = new finfo(FILEINFO_MIME_TYPE); $mime = $fi->file($tmp) ?: $mime; }
                $stored = bin2hex(random_bytes(24));
                if (!move_uploaded_file($tmp, $mailDir . '/' . $stored)) { $error = 'Не вдалося зберегти вкладення.'; break; }
                $isWatermarked = isset($_POST['watermark_applied']) && $_POST['watermark_applied'] === '1' && in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true);
                $uploaded[] = ['name' => mb_substr($name, 0, 255), 'stored' => $stored, 'mime' => $mime, 'size' => $size, 'watermarked' => $isWatermarked ? 1 : 0];
            }
        }

        if (!$error) {
            $placeholders = implode(',', array_fill(0, count($recipientIds), '?'));
            $check = $pdo->prepare("SELECT id FROM users WHERE id IN ($placeholders)");
            $check->execute($recipientIds);
            if (count($check->fetchAll(PDO::FETCH_COLUMN)) !== count($recipientIds)) $error = 'Один або кілька одержувачів не знайдені.';
        }
        if (!$error) {
            try {
                $pdo->beginTransaction();
                $pdo->prepare('INSERT INTO mail_messages (sender_id, subject, body, parent_id, thread_id) VALUES (?, ?, ?, ?, ?)')
                    ->execute([$uid, $subject, $body, $parentId ?: null, $threadId ?: null]);
                $messageId = (int)$pdo->lastInsertId();
                if (!$threadId) $pdo->prepare('UPDATE mail_messages SET thread_id=? WHERE id=?')->execute([$messageId, $messageId]);
                $recipientInsert = $pdo->prepare('INSERT INTO mail_recipients (message_id, user_id, recipient_type, delivered_at) VALUES (?, ?, ?, NOW())');
                foreach ($toRecipientIds as $recipientId) $recipientInsert->execute([$messageId, $recipientId, 'to']);
                foreach ($bccRecipientIds as $recipientId) $recipientInsert->execute([$messageId, $recipientId, 'bcc']);
                $pdo->prepare("INSERT INTO mail_sender_state (message_id, user_id, folder) VALUES (?, ?, 'sent')")->execute([$messageId, $uid]);
                $attachmentInsert = $pdo->prepare('INSERT INTO mail_attachments (message_id, original_name, stored_name, mime_type, file_size, watermarked) VALUES (?, ?, ?, ?, ?, ?)');
                foreach ($uploaded as $attachment) $attachmentInsert->execute([$messageId, $attachment['name'], $attachment['stored'], $attachment['mime'], $attachment['size'], $attachment['watermarked']]);
                $decreeInsert = $pdo->prepare('INSERT INTO mail_decree_links (message_id, decree_id) VALUES (?, ?)');
                foreach ($decreeIds as $decreeId) $decreeInsert->execute([$messageId, $decreeId]);
                if ($draftId) $pdo->prepare('DELETE FROM mail_drafts WHERE id=? AND user_id=?')->execute([$draftId, $uid]);
                $pdo->commit();
                header('Location: mail.php?box=sent&sent=1'); exit;
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                foreach ($uploaded as $attachment) @unlink($mailDir . '/' . $attachment['stored']);
                $error = 'Не вдалося надіслати лист. Спробуйте ще раз.';
            }
        }
        if ($error) foreach ($uploaded as $attachment) @unlink($mailDir . '/' . $attachment['stored']);
    }
}
if (isset($_GET['sent'])) $success = 'Лист надіслано.';
if ($savedDraft) $success = 'Чернетку збережено. Можна продовжити редагування або повернутися до неї пізніше.';

$message = null;
if ($viewId) {
        $stmt = $pdo->prepare("SELECT m.*, mine.is_read, mine.is_important, mine.folder AS recipient_folder, mine.read_at, mine.delivered_at, u.username AS sender_name FROM mail_messages m JOIN users u ON u.id=m.sender_id
        LEFT JOIN mail_recipients mine ON mine.message_id=m.id AND mine.user_id=? AND mine.folder<>'deleted' WHERE m.id=? AND (EXISTS (SELECT 1 FROM mail_sender_state ss WHERE ss.message_id=m.id AND ss.user_id=? AND ss.folder<>'deleted') OR mine.user_id IS NOT NULL) LIMIT 1");
    $stmt->execute([$uid, $viewId, $uid]);
    $message = $stmt->fetch();
    if (!$message) { http_response_code(404); $viewId = 0; $error = 'Лист не знайдено.'; }
    else {
        $senderStateStmt = $pdo->prepare('SELECT folder, is_important FROM mail_sender_state WHERE message_id=? AND user_id=?');
        $senderStateStmt->execute([$viewId, $uid]);
        $senderState = $senderStateStmt->fetch() ?: null;
        $currentMailFolder = $senderState['folder'] ?? ($message['recipient_folder'] ?? 'inbox');
        $currentMailImportant = (int)($senderState['is_important'] ?? $message['is_important'] ?? 0);
        $message['thread_root'] = (int)($message['thread_id'] ?: $message['id']);
        $threadStmt = $pdo->prepare("SELECT m.*, u.username AS sender_name FROM mail_messages m JOIN users u ON u.id=m.sender_id WHERE (m.thread_id=? OR m.id=?) AND (EXISTS (SELECT 1 FROM mail_sender_state ss WHERE ss.message_id=m.id AND ss.user_id=? AND ss.folder<>'deleted') OR EXISTS (SELECT 1 FROM mail_recipients mr WHERE mr.message_id=m.id AND mr.user_id=? AND mr.folder<>'deleted')) ORDER BY m.sent_at ASC, m.id ASC");
        $threadStmt->execute([$message['thread_root'], $message['thread_root'], $uid, $uid]);
        $threadMessages = $threadStmt->fetchAll();
        if ((int)$message['sender_id'] !== $uid && $threadMessages) {
            $threadIdsForRead = array_map('intval', array_column($threadMessages, 'id'));
            $readMarks = implode(',', array_fill(0, count($threadIdsForRead), '?'));
            $readStmt = $pdo->prepare("UPDATE mail_recipients SET is_read=1, read_at=COALESCE(read_at,NOW()) WHERE user_id=? AND message_id IN ($readMarks)");
            $readStmt->execute(array_merge([$uid], $threadIdsForRead));
            $message['is_read'] = 1;
        }
        $threadMessageIds = array_map('intval', array_column($threadMessages, 'id'));
        $messageAttachmentsById = $recipientDetailsById = $decreeLinksById = [];
        if ($threadMessageIds) {
            $marks = implode(',', array_fill(0, count($threadMessageIds), '?'));
            $attStmt = $pdo->prepare("SELECT id, message_id, original_name, mime_type, file_size, watermarked FROM mail_attachments WHERE message_id IN ($marks) ORDER BY id");
            $attStmt->execute($threadMessageIds);
            foreach ($attStmt->fetchAll() as $row) $messageAttachmentsById[$row['message_id']][] = $row;
            $recipientStmt = $pdo->prepare("SELECT r.message_id, r.user_id, r.recipient_type, r.is_read, r.delivered_at, r.read_at, r.folder, u.username FROM mail_recipients r JOIN users u ON u.id=r.user_id WHERE r.message_id IN ($marks) ORDER BY u.username");
            $recipientStmt->execute($threadMessageIds);
            $threadSenderById = [];
            foreach ($threadMessages as $threadMessageRow) $threadSenderById[(int)$threadMessageRow['id']] = (int)$threadMessageRow['sender_id'];
            foreach ($recipientStmt->fetchAll() as $row) {
                $isSender = ($threadSenderById[(int)$row['message_id']] ?? 0) === $uid;
                $isOwnHiddenCopy = (int)$row['user_id'] === $uid && $row['recipient_type'] === 'bcc';
                if ($row['recipient_type'] === 'bcc' && !$isSender && !$isOwnHiddenCopy) continue;
                $recipientDetailsById[$row['message_id']][] = $row;
            }
            $linkStmt = $pdo->prepare("SELECT ml.message_id, d.id, d.title, d.number FROM mail_decree_links ml JOIN decrees d ON d.id=ml.decree_id WHERE ml.message_id IN ($marks) AND d.classification='public' ORDER BY d.id DESC");
            $linkStmt->execute($threadMessageIds);
            foreach ($linkStmt->fetchAll() as $row) $decreeLinksById[$row['message_id']][] = $row;
        }
    }
}

$usersEmailColumn = $pdo->query("SHOW COLUMNS FROM users LIKE 'email'")->fetch();
$usersEmailSelect = !empty($portalEmailSchemaReady)
    ? ($usersEmailColumn ? 'COALESCE(portal_email, email) AS email' : 'portal_email AS email')
    : ($usersEmailColumn ? 'email' : 'NULL AS email');
$users = $pdo->query("SELECT id, username, $usersEmailSelect FROM users ORDER BY username")->fetchAll();
if (!$viewId) {
    if ($box === 'drafts') {
        $draftListStmt = $pdo->prepare('SELECT * FROM mail_drafts WHERE user_id=? ORDER BY updated_at DESC LIMIT 100');
        $draftListStmt->execute([$uid]);
        $draftList = $draftListStmt->fetchAll();
        $mailList = [];
    } elseif ($box === 'settings') {
        $draftList = [];
        $mailList = [];
    } else {
        $folderSide = static function (string $side, string $folder, bool $importantOnly = false): array {
            if ($side === 'received') {
                $sql = "SELECT m.id,m.thread_id,m.subject,m.body,m.sent_at,u.username AS sender_name,u.username AS other_names,
                    (SELECT MIN(ur.is_read) FROM mail_recipients ur JOIN mail_messages um ON um.id=ur.message_id WHERE ur.user_id=r.user_id AND ur.folder=r.folder AND um.thread_id=m.thread_id) AS is_read,
                    r.read_at,(SELECT MAX(ui.is_important) FROM mail_recipients ui JOIN mail_messages um ON um.id=ui.message_id WHERE ui.user_id=r.user_id AND um.thread_id=m.thread_id) AS is_important,r.delivered_at,'received' AS mailbox_side,
                    (SELECT COUNT(*) FROM mail_recipients rc WHERE rc.message_id=m.id) AS recipient_count,
                    (SELECT COUNT(*) FROM mail_recipients rc WHERE rc.message_id=m.id AND rc.is_read=1) AS read_count,
                    (SELECT COUNT(*) FROM mail_attachments a JOIN mail_messages am ON am.id=a.message_id WHERE am.thread_id=m.thread_id) AS attachment_count,
                    (SELECT COUNT(*) FROM mail_messages tc WHERE tc.thread_id=m.thread_id) AS thread_count
                    FROM mail_recipients r JOIN mail_messages m ON m.id=r.message_id JOIN users u ON u.id=m.sender_id
                    WHERE r.user_id=? AND r.folder=? AND NOT EXISTS (SELECT 1 FROM mail_messages newer JOIN mail_recipients nr ON nr.message_id=newer.id AND nr.user_id=r.user_id AND nr.folder=r.folder WHERE newer.thread_id=m.thread_id AND newer.id>m.id" . ($importantOnly ? ' AND nr.is_important=1' : '') . ')'. ($importantOnly ? ' AND r.is_important=1' : '');
            } else {
                $sql = "SELECT m.id,m.thread_id,m.subject,m.body,m.sent_at,u.username AS sender_name,
                    (SELECT GROUP_CONCAT(ru.username ORDER BY ru.username SEPARATOR ', ') FROM mail_recipients rr JOIN users ru ON ru.id=rr.user_id WHERE rr.message_id=m.id) AS other_names,
                    1 AS is_read,NULL AS read_at,(SELECT MAX(si.is_important) FROM mail_sender_state si JOIN mail_messages im ON im.id=si.message_id WHERE si.user_id=ss.user_id AND im.thread_id=m.thread_id) AS is_important,NULL AS delivered_at,'sent' AS mailbox_side,
                    (SELECT COUNT(*) FROM mail_recipients rc WHERE rc.message_id=m.id) AS recipient_count,
                    (SELECT COUNT(*) FROM mail_recipients rc WHERE rc.message_id=m.id AND rc.is_read=1) AS read_count,
                    (SELECT COUNT(*) FROM mail_attachments a JOIN mail_messages am ON am.id=a.message_id WHERE am.thread_id=m.thread_id) AS attachment_count,
                    (SELECT COUNT(*) FROM mail_messages tc WHERE tc.thread_id=m.thread_id) AS thread_count
                    FROM mail_sender_state ss JOIN mail_messages m ON m.id=ss.message_id JOIN users u ON u.id=m.sender_id
                    WHERE ss.user_id=? AND ss.folder=? AND NOT EXISTS (SELECT 1 FROM mail_messages newer JOIN mail_sender_state ns ON ns.message_id=newer.id AND ns.user_id=ss.user_id AND ns.folder=ss.folder WHERE newer.thread_id=m.thread_id AND newer.id>m.id" . ($importantOnly ? ' AND ns.is_important=1' : '') . ')'. ($importantOnly ? ' AND ss.is_important=1' : '');
            }
            return [$sql, [$GLOBALS['uid'], $folder]];
        };
        $conditions = [];
        $filterParams = [];
        $recipientNamesSql = "(SELECT GROUP_CONCAT(ru.username ORDER BY ru.username SEPARATOR ', ') FROM mail_recipients rr JOIN users ru ON ru.id=rr.user_id WHERE rr.message_id=m.id)";
        if ($searchTerm !== '') {
            $conditions[] = "(m.subject LIKE ? OR m.body LIKE ? OR u.username LIKE ? OR COALESCE($recipientNamesSql,'') LIKE ?)";
            $like = '%' . $searchTerm . '%';
            array_push($filterParams, $like, $like, $like, $like);
        }
        if ($senderFilter !== '') {
            $conditions[] = "(u.username LIKE ? OR COALESCE($recipientNamesSql,'') LIKE ?)";
            $likeSender = '%' . $senderFilter . '%';
            array_push($filterParams, $likeSender, $likeSender);
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFrom)) { $conditions[] = 'DATE(m.sent_at)>=?'; $filterParams[] = $dateFrom; } else $dateFrom = '';
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateTo)) { $conditions[] = 'DATE(m.sent_at)<=?'; $filterParams[] = $dateTo; } else $dateTo = '';

        if ($box === 'sent') {
            $folderSides = [['sent', 'sent', false]];
        } elseif ($box === 'important') {
            $folderSides = [['received', 'inbox', true], ['sent', 'sent', true]];
        } elseif ($box === 'trash') {
            $folderSides = [['received', 'trash', false], ['sent', 'trash', false]];
        } else {
            $folderSides = [['received', 'inbox', false]];
        }

        $queries = [];
        $params = [];
        foreach ($folderSides as [$side, $folder, $importantOnly]) {
            [$sideSql, $sideParams] = $folderSide($side, $folder, $importantOnly);
            if ($conditions) $sideSql .= ' AND (' . implode(' AND ', $conditions) . ')';
            $queries[] = $sideSql;
            $params = array_merge($params, $sideParams, $filterParams);
        }
        $sql = implode(' UNION ALL ', $queries) . ' ORDER BY sent_at DESC LIMIT 100';
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $mailList = $stmt->fetchAll();
        if (in_array($box, ['important', 'trash'], true)) {
            $threadRows = [];
            foreach ($mailList as $item) {
                $threadKey = (int)($item['thread_id'] ?: $item['id']);
                if (!isset($threadRows[$threadKey])) $threadRows[$threadKey] = $item;
            }
            $mailList = array_values($threadRows);
        }
        foreach ($mailList as &$threadItem) {
            if ((int)($threadItem['thread_count'] ?? 0) > 1) {
                $threadItem['subject'] .= ' · у темі ' . (int)$threadItem['thread_count'];
            }
        }
        unset($threadItem);
    }
}

$unreadCount = $pdo->prepare("SELECT COUNT(DISTINCT m.thread_id) FROM mail_recipients r JOIN mail_messages m ON m.id=r.message_id WHERE r.user_id=? AND r.is_read=0 AND r.folder NOT IN ('trash','deleted')");
$unreadCount->execute([$uid]);
$unreadCount = (int)$unreadCount->fetchColumn();
$folderCounts = ['important' => 0, 'trash' => 0, 'drafts' => 0];
$countStmt = $pdo->prepare("SELECT (SELECT COUNT(*) FROM (SELECT m.thread_id FROM mail_recipients r JOIN mail_messages m ON m.id=r.message_id WHERE r.user_id=? AND r.is_important=1 AND r.folder NOT IN ('trash','deleted') UNION SELECT m.thread_id FROM mail_sender_state s JOIN mail_messages m ON m.id=s.message_id WHERE s.user_id=? AND s.is_important=1 AND s.folder NOT IN ('trash','deleted')) important_threads) AS important_count,
    (SELECT COUNT(*) FROM (SELECT m.thread_id FROM mail_recipients r JOIN mail_messages m ON m.id=r.message_id WHERE r.user_id=? AND r.folder='trash' UNION SELECT m.thread_id FROM mail_sender_state s JOIN mail_messages m ON m.id=s.message_id WHERE s.user_id=? AND s.folder='trash') trash_threads) AS trash_count,
    (SELECT COUNT(*) FROM mail_drafts WHERE user_id=?) AS draft_count");
$countStmt->execute([$uid,$uid,$uid,$uid,$uid]);
$folderCountRow = $countStmt->fetch();
$folderCounts = ['important'=>(int)$folderCountRow['important_count'],'trash'=>(int)$folderCountRow['trash_count'],'drafts'=>(int)$folderCountRow['draft_count']];
$mailAgencySlug = agency_slug_for_user($pdo, $uid);
$mailAgencySeal = agency_meta($mailAgencySlug)['seal'] ?? agency_meta('government')['seal'];
$currentMailAddress = '';
try {
    if (!empty($portalEmailSchemaReady)) {
        $addressStmt = $pdo->prepare('SELECT portal_email FROM users WHERE id=? LIMIT 1');
    } else {
        $addressStmt = $pdo->prepare('SELECT email FROM users WHERE id=? LIMIT 1');
    }
    $addressStmt->execute([$uid]);
    $currentMailAddress = trim((string)($addressStmt->fetchColumn() ?: ''));
} catch (Throwable $addressError) {
    error_log('PEC mailbox address lookup failed: '.$addressError->getMessage());
}
function render_mail_body(string $body): string {
    $formatted = htmlspecialchars($body, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $formatted = preg_replace('/\[code\](.*?)\[\/code\]/is', '<pre class="mail-formatted-code"><code>$1</code></pre>', $formatted);
    $formatted = preg_replace('/\[b\](.*?)\[\/b\]/is', '<strong>$1</strong>', $formatted);
    $formatted = preg_replace('/\[i\](.*?)\[\/i\]/is', '<em>$1</em>', $formatted);
    $formatted = preg_replace('/\[u\](.*?)\[\/u\]/is', '<u>$1</u>', $formatted);
    $formatted = preg_replace('/\[quote\](.*?)\[\/quote\]/is', '<blockquote class="mail-formatted-quote">$1</blockquote>', $formatted);
    $formatted = preg_replace_callback('~(?<!["=])\b((?:https?://[^\s<>]+)|(?:(?:court_(?:evidence|document|docket)|case_view|prosecutor_complaints)\.php\?[^\s<>]+))~iu', static function(array $match): string {
        $matchedUrl = rtrim($match[1], '.,;:!?)]');
        $tail = substr($match[1], strlen($matchedUrl));
        $url = html_entity_decode($matchedUrl, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $external = preg_match('~^https?://~i', $url) === 1;
        if ($external && !court_valid_evidence_url($url)) return $matchedUrl . $tail;
        $href = $external ? 'evidence_link.php?url=' . rawurlencode($url) : $url;
        $escapedUrl = htmlspecialchars($href, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $lowerUrl = strtolower($url);
        $label = $external ? $url : (str_starts_with($lowerUrl, 'court_document.php?') ? 'Переглянути постанову' : (str_starts_with($lowerUrl, 'court_docket.php?') ? 'Відкрити судову справу' : (str_starts_with($lowerUrl, 'case_view.php?') ? 'Відкрити кримінальну справу' : (str_starts_with($lowerUrl, 'prosecutor_complaints.php?') ? 'Відкрити скаргу прокуратури' : 'Переглянути доказ'))));
        return '<a class="mail-document-link" href="' . $escapedUrl . '"' . ($external ? ' target="_blank" rel="noopener noreferrer"' : '') . '>' . $label . '</a>' . $tail;
    }, $formatted) ?? $formatted;
    return $formatted;
}
function mail_preview_text(string $body): string {
    $labels = [
        'court_document.php?' => 'Постанова',
        'court_docket.php?' => 'Судова справа',
        'case_view.php?' => 'Кримінальна справа',
        'prosecutor_complaints.php?' => 'Скарга прокуратури',
        'court_evidence.php?' => 'Доказ у справі',
    ];
    $preview = preg_replace_callback('~\b((?:court_(?:evidence|document|docket)|case_view|prosecutor_complaints)\.php\?[^\s<>]+)~iu', static function (array $match) use ($labels): string {
        foreach ($labels as $prefix => $label) {
            if (str_starts_with(strtolower($match[1]), $prefix)) return '[' . $label . ']';
        }
        return '[Документ справи]';
    }, $body) ?? $body;
    return mb_substr(trim($preview), 0, 150);
}
$pageTitle = 'Емейли'; $active = 'mail'; $extraHead = '<link rel="stylesheet" href="mail-ui.css?v=20261217-1"><link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Manrope:wght@400;500;600;700;800&display=swap">'; require __DIR__ . '/includes/header.php';
?>
<main class="mail-page" style="--mail-role-seal: url('<?= htmlspecialchars($mailAgencySeal, ENT_QUOTES, 'UTF-8') ?>')">
<header class="mail-top"><div class="mail-brand"><span class="mail-brand-mark" aria-hidden="true"><svg viewBox="0 0 24 24"><rect x="3" y="5" width="18" height="14" rx="1"/><path d="m3 7 9 6 9-6"/></svg></span><div><span class="mail-kicker">OFFICIAL CORRESPONDENCE · PEC</span><h1>Захищена пошта</h1><p>Внутрішня офіційна кореспонденція державного порталу</p></div></div><div class="mail-head-actions"><span class="mail-account-chip"><svg viewBox="0 0 24 24"><circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/></svg><strong><?= htmlspecialchars($_SESSION['username'] ?? 'Обліковий запис') ?></strong><small>PEC MAILBOX</small><span class="mail-pec-address"><?= htmlspecialchars($currentMailAddress ?: 'Адресу не призначено') ?></span></span><button class="ui-btn ui-btn-primary" type="button" onclick="openMailCompose()"><svg viewBox="0 0 24 24"><path d="M12 5v14M5 12h14"/></svg>Новий лист</button></div></header>
<div class="mail-pec-disclaimer"><strong>PEC PORTAL</strong><span>Внутрішня поштова система порталу з журналом доставки та прочитання. Вона не є зовнішнім юридично сертифікованим email-сервісом.</span></div>
<?php if ($error): ?><div class="mail-alert error" role="alert"><?= htmlspecialchars($error) ?></div><?php endif; ?>
<?php if ($success): ?><div class="mail-alert success" role="status"><?= htmlspecialchars($success) ?></div><?php endif; ?>
<?php if (!$mailStorageReady): ?><div class="mail-alert error" role="status">Папка для вкладень недоступна на сервері. Перевірте права запису для uploads/mail.</div><?php endif; ?>
<section id="compose" class="mail-panel mail-compose" <?= $openCompose ? '' : 'hidden' ?>><div class="mail-panel-head"><div class="mail-panel-title"><h2><?= $formParentId ? 'Відповідь у ланцюжку' : ($formDraftId ? 'Продовжити чернетку' : 'Новий лист') ?></h2><span class="mail-panel-count">PEC · захищена внутрішня доставка з фіксацією часу вручення та прочитання</span></div><button class="ui-btn mail-quiet" type="button" onclick="document.getElementById('compose').hidden=true">Закрити</button></div>
<form class="mail-form" method="post" enctype="multipart/form-data"><input type="hidden" name="csrf" value="<?= htmlspecialchars(csrf_token()) ?>"><input type="hidden" name="draft_id" value="<?= $formDraftId ?>"><input id="parentIdInput" type="hidden" name="parent_id" value="<?= $formParentId ?>"><input id="watermarkApplied" type="hidden" name="watermark_applied" value="0">
<fieldset class="mail-field mail-recipient-field"><legend>Кому</legend><div class="mail-recipient-heading"><label for="recipientSearch">Одержувачі</label><span id="recipientCount" class="mail-selection-count">Не вибрано</span></div><label class="mail-recipient-search-wrap"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-4-4"/></svg><input id="recipientSearch" class="mail-recipient-search" type="search" placeholder="Ім’я або електронна адреса" aria-label="Знайти одержувача"></label><div id="selectedRecipients" class="mail-selected-recipients" aria-live="polite"></div><div class="mail-recipient-list" role="group" aria-label="Список користувачів"><?php foreach ($users as $user): if ((int)$user['id'] === $uid) continue; $recipientSelected = in_array((int)$user['id'], array_map('intval', $formRecipients), true); ?><label class="mail-recipient-option" data-search="<?= htmlspecialchars(mb_strtolower($user['username'] . ' ' . ($user['email'] ?? '')), ENT_QUOTES, 'UTF-8') ?>"><input type="checkbox" name="recipients[]" value="<?= (int)$user['id'] ?>" <?= $recipientSelected ? 'checked' : '' ?>><span class="mail-recipient-avatar" aria-hidden="true"><?= htmlspecialchars(mb_strtoupper(mb_substr($user['username'], 0, 1))) ?></span><span class="mail-recipient-copy"><strong><?= htmlspecialchars($user['username']) ?></strong><small><?= !empty($user['email']) ? htmlspecialchars($user['email']) : 'PEC-адреса не призначена' ?></small></span><span class="mail-recipient-check" aria-hidden="true">✓</span></label><?php endforeach; ?></div><small class="mail-recipient-hint">Можна вибрати кількох одержувачів. Вибір збережеться під час пошуку.</small></fieldset>
<div class="mail-field"><label for="subject">Тема листа</label><input id="subject" name="subject" maxlength="200" required placeholder="Наприклад: Повідомлення про засідання комісії" value="<?= htmlspecialchars($formSubject) ?>"></div><div class="mail-field"><label for="body">Текст повідомлення</label><textarea id="body" name="body" rows="9" maxlength="20000" required placeholder="Напишіть текст офіційного повідомлення…"><?= htmlspecialchars($formBody) ?></textarea><small class="mail-character-hint">До 20 000 символів</small></div><div class="mail-field mail-attachment-field"><small>Чернетка зберігає текст, адресатів і посилання на постанови. Файли додаються під час надсилання.</small><div class="mail-label-row"><label>Файли та фото</label><span class="mail-selection-count">До 5 файлів</span></div><label class="mail-dropzone" for="attachments"><input id="attachments" type="file" name="attachments[]" multiple accept="image/jpeg,image/png,image/gif,image/webp,.pdf,.doc,.docx,.xls,.xlsx,.txt"><span class="mail-drop-icon"><svg viewBox="0 0 24 24"><path d="M12 16V4M7 9l5-5 5 5"/><path d="M4 16v4h16v-4"/></svg></span><span class="mail-drop-copy"><strong>Додайте документи або фото</strong><small>Натисніть, щоб вибрати файли з пристрою</small></span><span class="mail-drop-action">Вибрати файли</span></label><div id="mailFileList" class="mail-selected-files" aria-live="polite"></div><small>До 5 файлів · 10 МБ на файл · 20 МБ загалом. Для JPEG, PNG і WebP штамп GOVERNMENT додається до файлу перед надсиланням; GIF позначається під час перегляду.</small></div><div class="mail-field"><label for="decreeLinks">Публічні постанови (необов’язково)</label><select id="decreeLinks" name="decree_ids[]" multiple size="4"><?php foreach ($decreesForCompose as $publicDecree): ?><option value="<?= (int)$publicDecree["id"] ?>" <?= in_array((int)$publicDecree["id"], array_map("intval", $formDecreeIds), true) ? "selected" : "" ?>><?= htmlspecialchars(($publicDecree["number"] ? $publicDecree["number"] . " · " : "") . $publicDecree["title"]) ?></option><?php endforeach; ?></select><small>У лист вкладається безпечне посилання на постанову, доступну лише з порталу. У списку — тільки публічні документи.</small></div><div class="mail-compose-footer"><span>Перевірте одержувачів і тему перед надсиланням.</span><?php if ($formDraftId): ?><button class="ui-btn" type="submit" name="action" value="delete_draft" formnovalidate data-confirm-click="Видалити цю чернетку?">Видалити</button><?php endif; ?><button class="ui-btn" type="submit" name="action" value="save_draft" formnovalidate>Зберегти чернетку</button><button class="ui-btn ui-btn-primary" type="submit" name="action" value="send"><svg viewBox="0 0 24 24"><path d="m22 2-7 20-4-9-9-4Z"/><path d="M22 2 11 13"/></svg>Надіслати лист</button></div></form></section>
<div class="mail-workspace"><nav class="mail-nav" aria-label="Папки пошти">
<div class="mail-folder-label">Поштова скринька</div>
<a href="<?= htmlspecialchars('mail.php?box=inbox') ?>" class="<?= $box==='inbox'?'active':'' ?>" <?= $box==='inbox'?'aria-current="page"':'' ?>><svg viewBox="0 0 24 24"><path d="M4 4h16v16H4z"/><path d="M4 13h4l2 3h4l2-3h4"/></svg>Вхідні <span class="mail-count"><?= $unreadCount ?: '' ?></span></a>
<a href="<?= htmlspecialchars('mail.php?box=sent') ?>" class="<?= $box==='sent'?'active':'' ?>" <?= $box==='sent'?'aria-current="page"':'' ?>><svg viewBox="0 0 24 24"><path d="M22 2 11 13"/><path d="M22 2 15 22l-4-9-9-4Z"/></svg>Надіслані</a>
<a href="<?= htmlspecialchars('mail.php?box=important') ?>" class="<?= $box==='important'?'active':'' ?>" <?= $box==='important'?'aria-current="page"':'' ?>><svg viewBox="0 0 24 24"><path d="m12 3 2.8 5.7 6.2.9-4.5 4.4 1.1 6.2-5.6-3-5.6 3 1.1-6.2L3 9.6l6.2-.9Z"/></svg>Важливі <span class="mail-count"><?= $folderCounts['important'] ?: '' ?></span></a>
<a href="<?= htmlspecialchars('mail.php?box=drafts') ?>" class="<?= $box==='drafts'?'active':'' ?>" <?= $box==='drafts'?'aria-current="page"':'' ?>><svg viewBox="0 0 24 24"><path d="M4 4h16v16H4z"/><path d="M8 8h8M8 12h8M8 16h5"/></svg>Чернетки <span class="mail-count"><?= $folderCounts['drafts'] ?: '' ?></span></a>
<a href="<?= htmlspecialchars('mail.php?box=trash') ?>" class="<?= $box==='trash'?'active':'' ?>" <?= $box==='trash'?'aria-current="page"':'' ?>><svg viewBox="0 0 24 24"><path d="M3 6h18M8 6V4h8v2m3 0-1 14H6L5 6m4 4v6m6-6v6"/></svg>Кошик <span class="mail-count"><?= $folderCounts['trash'] ?: '' ?></span></a>
<a href="<?= htmlspecialchars('mail.php?box=settings') ?>" class="mail-settings-link <?= $box==='settings'?'active':'' ?>" <?= $box==='settings'?'aria-current="page"':'' ?>>Налаштування пошти</a>
<div class="mail-folder-foot">Листи зберігаються у вашому обліковому записі порталу.</div></nav>
<section class="mail-panel">
<?php if ($box === 'settings'): ?>
<div class="mail-panel-head"><div class="mail-panel-title"><h2>Налаштування пошти</h2><span class="mail-panel-count">Сповіщення та вигляд папок</span></div></div>
<form class="mail-settings-form" method="post"><input type="hidden" name="csrf" value="<?= htmlspecialchars(csrf_token()) ?>"><input type="hidden" name="action" value="save_settings"><input type="hidden" name="return_box" value="settings"><label><span><strong>Важливі листи</strong><small>Підсвічувати важливі листи у списках.</small></span><input type="checkbox" name="highlight_important" value="1" <?= $mailSettings['highlight_important'] ? 'checked' : '' ?>></label><div class="mail-settings-submit"><button class="ui-btn ui-btn-primary" type="submit">Зберегти налаштування</button></div></form>
<?php elseif ($message): ?><div class="mail-panel-head"><div class="mail-panel-title"><h2><?= htmlspecialchars($message['subject']) ?></h2><?php if ((int)$message['sender_id'] === $uid): ?><span class="mail-status is-read">Надіслано</span><?php else: ?><span class="mail-status <?= !empty($message['is_read'])?'is-read':'is-unread' ?>"><?= !empty($message['is_read'])?'Прочитано':'Нове' ?></span><?php endif; ?></div><a class="ui-btn" href="mail.php?box=<?= $box ?><?= $searchTerm!==''?'&q='.urlencode($searchTerm):'' ?>">← До листів</a></div>
<?php
$threadParticipantIds = [];
foreach ($threadMessages as $threadMessage) {
    $threadParticipantIds[] = (int)$threadMessage['sender_id'];
    foreach (($recipientDetailsById[(int)$threadMessage['id']] ?? []) as $threadRecipient) {
        if ($threadRecipient['folder'] !== 'deleted') $threadParticipantIds[] = (int)$threadRecipient['user_id'];
    }
}
$replyRecipientIds = array_values(array_unique(array_filter($threadParticipantIds, fn($id) => $id > 0 && $id !== $uid)));
?>
<div class="mail-message-tools">
<form class="mail-message-action-form" method="post"><input type="hidden" name="csrf" value="<?= htmlspecialchars(csrf_token()) ?>"><input type="hidden" name="message_id" value="<?= $viewId ?>"><input type="hidden" name="return_box" value="<?= htmlspecialchars($box) ?>">
<button class="ui-btn" type="submit" name="action" value="toggle_important" aria-label="Позначити лист важливим"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m12 3 2.8 5.7 6.2.9-4.5 4.4 1.1 6.2-5.6-3-5.6 3 1.1-6.2L3 9.6l6.2-.9Z"/></svg><?= $currentMailImportant ? 'Важливе' : 'Позначити важливим' ?></button>
<?php if ($currentMailFolder === 'trash'): ?><button class="ui-btn" type="submit" name="action" value="restore_mail"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 12a9 9 0 1 0 2.64-6.36L3 8"/><path d="M3 3v5h5"/><path d="M12 7v5l3 2"/></svg>Відновити</button><button class="ui-btn ui-btn-danger" type="submit" name="action" value="delete_mail" data-confirm-click="Видалити лист лише з вашої скриньки назавжди?"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 6h18M8 6V4h8v2m3 0-1 14H6L5 6"/><path d="M10 11v5m4-5v5"/></svg>Видалити</button><?php else: ?><button class="ui-btn" type="submit" name="action" value="move_trash"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 6h18M8 6V4h8v2m3 0-1 14H6L5 6"/><path d="M10 11v5m4-5v5"/></svg>До кошика</button><?php endif; ?>
</form>
<?php if ((int)$message['sender_id'] !== $uid): ?><button class="ui-btn ui-btn-primary" type="button" onclick="replyTo(<?= (int)$message['sender_id'] ?>, this.dataset.subject, <?= $viewId ?>)" data-subject="<?= htmlspecialchars(mb_strtolower(mb_substr($message['subject'], 0, 3)) === 're:' ? $message['subject'] : 'Re: ' . $message['subject'], ENT_QUOTES, 'UTF-8') ?>"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m9 14-5-5 5-5"/><path d="M4 9h10a6 6 0 0 1 6 6v4"/></svg>Відповісти</button><?php endif; ?>
<?php if ($replyRecipientIds): ?><button class="ui-btn" type="button" onclick="replyToAll(this.dataset.recipients,this.dataset.subject,<?= $viewId ?>)" data-recipients="<?= htmlspecialchars(json_encode($replyRecipientIds), ENT_QUOTES, 'UTF-8') ?>" data-subject="<?= htmlspecialchars(mb_strtolower(mb_substr($message['subject'], 0, 3)) === 're:' ? $message['subject'] : 'Re: ' . $message['subject'], ENT_QUOTES, 'UTF-8') ?>"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m9 14-5-5 5-5"/><path d="M4 9h10a6 6 0 0 1 6 6v4"/><path d="M17 7h4M19 5v4"/></svg>Відповісти всім</button><?php endif; ?>
</div>
<section class="mail-thread-chain" aria-label="Ланцюжок листів">
<?php foreach ($threadMessages as $threadMessage):
    $threadMessageId = (int)$threadMessage['id'];
    $threadRecipients = $recipientDetailsById[$threadMessageId] ?? [];
    $threadToRecipients = array_values(array_filter($threadRecipients, static fn($recipient) => ($recipient['recipient_type'] ?? 'to') === 'to'));
    $threadBccRecipients = array_values(array_filter($threadRecipients, static fn($recipient) => ($recipient['recipient_type'] ?? 'to') === 'bcc'));
    $threadReadCount = count(array_filter($threadRecipients, static fn($recipient) => !empty($recipient['is_read'])));
    $threadAttachments = $messageAttachmentsById[$threadMessageId] ?? [];
    $threadDecrees = $decreeLinksById[$threadMessageId] ?? [];
    $threadReplyIds = array_values(array_unique(array_filter(array_merge(
        [(int)$threadMessage['sender_id']],
        array_map('intval', array_column(array_filter($threadRecipients, static fn($recipient) => $recipient['folder'] !== 'deleted'), 'user_id'))
    ), static fn($id) => $id > 0 && $id !== $uid)));
    $threadReplySubject = preg_match('/^re:/i', (string)$threadMessage['subject']) ? $threadMessage['subject'] : 'Re: ' . $threadMessage['subject'];
?>
<article class="mail-thread-item <?= (int)$threadMessage['sender_id'] === $uid ? 'is-own' : 'is-incoming' ?>"><header class="mail-thread-head"><div><strong><?= htmlspecialchars($threadMessage['sender_name']) ?></strong><span>Кому: <?= htmlspecialchars(implode(', ', array_column($threadToRecipients, 'username')) ?: '—') ?></span><?php if ((int)$threadMessage['sender_id'] === $uid && $threadBccRecipients): ?><span class="mail-bcc-visible">Прихована копія: <?= htmlspecialchars(implode(', ', array_column($threadBccRecipients, 'username'))) ?></span><?php elseif (array_filter($threadBccRecipients, static fn($recipient) => (int)$recipient['user_id'] === $uid)): ?><span class="mail-bcc-visible">Прихована копія: ви</span><?php endif; ?></div><time datetime="<?= htmlspecialchars(mail_datetime($threadMessage['sent_at'], 'c')) ?>"><?= htmlspecialchars(mail_datetime($threadMessage['sent_at'])) ?></time></header>
<?php if ((int)$threadMessage['sender_id'] === $uid && $threadRecipients): ?><?php if (count($threadRecipients) >= 3): ?><details class="mail-recipient-status"><summary>Одержувачі · <?= count($threadRecipients) ?> · Прочитали <?= $threadReadCount ?> · Очікують <?= count($threadRecipients)-$threadReadCount ?></summary><div class="mail-recipient-status-list"><?php foreach ($threadRecipients as $recipient): ?><div class="mail-recipient-status-row"><strong><?= htmlspecialchars($recipient['username']) ?></strong><span class="mail-recipient-type"><?= ($recipient['recipient_type'] ?? 'to') === 'bcc' ? 'Прихована копія' : 'Кому' ?></span><span class="mail-status <?= $recipient['is_read'] ? 'is-read' : 'is-unread' ?>"><?= !empty($recipient['is_read']) ? (!empty($recipient['read_at']) ? 'Прочитано ' . htmlspecialchars(mail_datetime($recipient['read_at'])) : 'Прочитано') : ('Очікує прочитання · доставлено ' . (!empty($recipient['delivered_at']) ? htmlspecialchars(mail_datetime($recipient['delivered_at'])) : '—')) ?></span></div><?php endforeach; ?></div></details><?php else: ?><div class="mail-read-statuses" aria-label="Статус прочитання адресатами"><?php foreach ($threadRecipients as $recipient): ?><span class="mail-status <?= $recipient['is_read'] ? 'is-read' : 'is-unread' ?>"><?= htmlspecialchars($recipient['username']) ?> · <?= !empty($recipient['is_read']) ? (!empty($recipient['read_at']) ? 'Прочитано ' . htmlspecialchars(mail_datetime($recipient['read_at'])) : 'Прочитано') : ('Очікує прочитання · доставлено ' . (!empty($recipient['delivered_at']) ? htmlspecialchars(mail_datetime($recipient['delivered_at'])) : '—')) ?></span><?php endforeach; ?></div><?php endif; ?><?php endif; ?>
<div class="mail-body"><?= render_mail_body((string)$threadMessage['body']) ?></div>
<div class="mail-message-actions"><span>Відповісти на це повідомлення</span><div>
<?php if ((int)$threadMessage['sender_id'] !== $uid): ?><button class="ui-btn ui-btn-primary" type="button" onclick="replyTo(<?= (int)$threadMessage['sender_id'] ?>, this.dataset.subject, <?= $threadMessageId ?>)" data-subject="<?= htmlspecialchars($threadReplySubject, ENT_QUOTES, 'UTF-8') ?>"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m9 14-5-5 5-5"/><path d="M4 9h10a6 6 0 0 1 6 6v4"/></svg>Відповісти</button><?php endif; ?>
<?php if ($threadReplyIds): ?><button class="ui-btn" type="button" onclick="replyToAll(this.dataset.recipients, this.dataset.subject, <?= $threadMessageId ?>)" data-recipients="<?= htmlspecialchars(json_encode($threadReplyIds), ENT_QUOTES, 'UTF-8') ?>" data-subject="<?= htmlspecialchars($threadReplySubject, ENT_QUOTES, 'UTF-8') ?>"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m9 14-5-5 5-5"/><path d="M4 9h10a6 6 0 0 1 6 6v4"/><path d="M17 7h4M19 5v4"/></svg>Відповісти всім</button><?php endif; ?>
</div></div>
<?php if ($threadDecrees): ?><div class="mail-linked-documents"><strong>Документи порталу</strong><?php foreach ($threadDecrees as $linkedDoc): ?><a href="decree_view.php?id=<?= (int)$linkedDoc['id'] ?>" target="_blank" rel="noopener"><?= htmlspecialchars(($linkedDoc['number'] ? $linkedDoc['number'] . ' · ' : '') . $linkedDoc['title']) ?><span>Відкрити постанову ↗</span></a><?php endforeach; ?></div><?php endif; ?>
<?php if ($threadAttachments): ?><div class="mail-files"><?php foreach ($threadAttachments as $attachment): ?><?php if (in_array($attachment['mime_type'], ['image/jpeg','image/png','image/gif','image/webp'], true)): ?><figure class="mail-image-card"><div class="mail-image-stage"><img src="mail.php?preview=<?= (int)$attachment['id'] ?>" alt="<?= htmlspecialchars($attachment['original_name']) ?>" loading="lazy"><?php if (empty($attachment['watermarked'])): ?><span class="mail-image-watermark">GOVERNMENT</span><?php endif; ?></div><figcaption class="mail-file-caption"><span><strong><?= htmlspecialchars($attachment['original_name']) ?></strong><small><?= number_format((int)$attachment['file_size']/1024, 0) ?> КБ</small></span><a class="ui-btn mail-download-btn" href="mail.php?download=<?= (int)$attachment['id'] ?>">Завантажити</a></figcaption></figure><?php else: ?><a class="mail-file" href="mail.php?download=<?= (int)$attachment['id'] ?>"><span class="mail-file-icon"><?= htmlspecialchars(strtoupper(pathinfo($attachment['original_name'], PATHINFO_EXTENSION) ?: 'FILE')) ?></span><span class="mail-file-text"><strong><?= htmlspecialchars($attachment['original_name']) ?></strong><small><?= number_format((int)$attachment['file_size']/1024, 0) ?> КБ · Завантажити</small></span></a><?php endif; ?><?php endforeach; ?></div><?php endif; ?></article>
<?php endforeach; ?></section>

<?php else: ?><div class="mail-panel-head"><div class="mail-panel-title"><h2><?= htmlspecialchars($boxTitle) ?></h2><span class="mail-panel-count"><?= count($mailList) ?> <?= count($mailList) === 1 ? 'лист' : 'листів' ?></span></div></div><div class="mail-toolbar"><form class="mail-search" method="get" action="mail.php" role="search"><input type="hidden" name="box" value="<?= htmlspecialchars($box) ?>"><svg viewBox="0 0 24 24"><circle cx="11" cy="11" r="7"/><path d="m20 20-4-4"/></svg><input type="search" name="q" value="<?= htmlspecialchars($searchTerm) ?>" placeholder="Пошук за темою, текстом або адресатом" aria-label="Пошук у пошті"><button type="submit" aria-label="Шукати">↵</button></form><span class="mail-search-status"><?= $searchTerm!==''?'Результати пошуку':($box==='sent'?'Вихідна кореспонденція':($box==='inbox'?'Останні повідомлення':'Папка «' . htmlspecialchars($boxTitle) . '»')) ?></span></div>
<?php if ($box !== 'drafts'): ?><form class="mail-filter-form" method="get"><input type="hidden" name="box" value="<?= htmlspecialchars($box) ?>"><input type="search" name="sender" value="<?= htmlspecialchars($senderFilter) ?>" placeholder="Відправник / адресат"><label>Від <input type="date" name="date_from" value="<?= htmlspecialchars($dateFrom) ?>"></label><label>До <input type="date" name="date_to" value="<?= htmlspecialchars($dateTo) ?>"></label><button class="ui-btn" type="submit">Фільтрувати</button></form><?php endif; ?><?php if ($box==='drafts'): ?>
<?php if (!$draftList): ?><div class="mail-empty"><strong>Чернеток ще немає</strong><span>Збережіть лист, щоб продовжити його пізніше.</span></div><?php else: ?><div class="mail-draft-list"><?php foreach ($draftList as $draftItem): $draftTo = json_decode($draftItem['recipient_ids'], true) ?: []; ?><article class="mail-draft-row"><a href="mail.php?box=drafts&draft=<?= (int)$draftItem['id'] ?>"><strong><?= htmlspecialchars($draftItem['subject'] ?: 'Без теми') ?></strong><span><?= htmlspecialchars(mb_substr($draftItem['body'],0,150) ?: 'Порожня чернетка') ?></span><small><?= count($draftTo) ?> одержувачів · Змінено <?= htmlspecialchars(mail_datetime($draftItem['updated_at'])) ?></small></a><form method="post"><input type="hidden" name="csrf" value="<?= htmlspecialchars(csrf_token()) ?>"><input type="hidden" name="action" value="delete_draft"><input type="hidden" name="draft_id" value="<?= (int)$draftItem['id'] ?>"><button class="ui-btn" type="submit" data-confirm-click="Видалити цю чернетку?">Видалити</button></form></article><?php endforeach; ?></div><?php endif; ?><?php elseif (!$mailList): ?><div class="mail-empty"><span class="mail-empty-mark" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M4 5h16v14H4z"/><path d="m4 7 8 6 8-6"/></svg></span><strong><?= $searchTerm!==''?'Нічого не знайдено':'Тут поки немає листів' ?></strong><span><?= $searchTerm!==''?'Змініть пошуковий запит і спробуйте ще раз.':'Коли ви отримаєте або надішлете лист, він з’явиться тут.' ?></span></div><?php else: ?><div class="mail-table-wrap"><table class="mail-table"><thead><tr><th><?= $box==='sent'?'Одержувачі':'Відправник' ?></th><th>Тема та повідомлення</th><th><?= $box==='sent'?'Прочитання':'Дата' ?></th></tr></thead><tbody>
<?php foreach ($mailList as $item):     $isUnread = $box === 'inbox' && empty($item['is_read']);     $openUrl = 'mail.php?box=' . $box . '&id=' . (int)$item['id'] . ($searchTerm !== '' ? '&q=' . urlencode($searchTerm) : ''); ?> <tr class="<?= $mailSettings['highlight_important'] && !empty($item['is_important']) ? 'mail-important-row' : '' ?>"> <td class="<?= $isUnread ? 'unread' : '' ?>"> <a href="<?= htmlspecialchars($openUrl) ?>"><span class="mail-sender"><?= htmlspecialchars($box === 'sent' ? $item['recipient_count'] . ' адресат(и)' : $item['sender_name']) ?></span> <?php if ($box === 'sent'): ?><span class="mail-progress"><span class="mail-progress-track"><span style="width:<?= (int)$item['recipient_count'] ? round(((int)$item['read_count'] / (int)$item['recipient_count']) * 100) : 0 ?>%"></span></span><?= (int)$item['read_count'] ?>/<?= (int)$item['recipient_count'] ?> прочитали</span><?php endif; ?> </a> </td> <td><a class="<?= $isUnread ? 'unread' : '' ?>" href="<?= htmlspecialchars($openUrl) ?>"><span class="mail-subject"><?php if ($isUnread): ?><span class="mail-unread-dot" aria-label="Непрочитано"></span><?php endif; ?><?= htmlspecialchars($item['subject']) ?><?php if (!empty($item['attachment_count'])): ?><span class="mail-row-icon" title="Є вкладення"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m21.4 11.1-8.5 8.5a5 5 0 0 1-7.1-7.1l9.2-9.2a3.3 3.3 0 0 1 4.7 4.7l-9.2 9.2a1.7 1.7 0 0 1-2.4-2.4l8.5-8.5"/></svg></span><?php endif; ?></span><span class="mail-preview"><?= htmlspecialchars(mail_preview_text((string)$item['body'])) ?></span></a></td> <td><span class="mail-row-meta"><?php if ($box === 'sent'): ?><span class="mail-status <?= (int)$item['recipient_count'] === (int)$item['read_count'] && (int)$item['recipient_count'] > 0 ? 'is-read' : 'is-unread' ?>"><?= (int)$item['read_count'] === (int)$item['recipient_count'] && (int)$item['recipient_count'] > 0 ? 'Прочитано' : 'Надіслано' ?></span><span class="mail-row-date"><?= htmlspecialchars(mail_datetime($item['sent_at'])) ?></span><?php else: ?><?= htmlspecialchars(mail_datetime($item['sent_at'])) ?><?php endif; ?></span> <form class="mail-row-actions" method="post"><input type="hidden" name="csrf" value="<?= htmlspecialchars(csrf_token()) ?>"><input type="hidden" name="message_id" value="<?= (int)$item['id'] ?>"><input type="hidden" name="return_box" value="<?= htmlspecialchars($box) ?>"> <button type="submit" name="action" value="toggle_important" title="Позначити важливим" aria-label="Позначити важливим"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m12 3 2.8 5.7 6.2.9-4.5 4.4 1.1 6.2-5.6-3-5.6 3 1.1-6.2L3 9.6l6.2-.9Z" <?= !empty($item['is_important']) ? 'fill="currentColor"' : '' ?>/></svg></button> <?php if ($box === 'trash'): ?><button type="submit" name="action" value="restore_mail" title="Відновити" aria-label="Відновити"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 12a9 9 0 1 0 2.64-6.36L3 8"/><path d="M3 3v5h5"/><path d="M12 7v5l3 2"/></svg></button><button type="submit" name="action" value="delete_mail" title="Видалити назавжди" aria-label="Видалити назавжди" data-confirm-click="Видалити лист лише з вашої скриньки назавжди?"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 6h18M8 6V4h8v2m3 0-1 14H6L5 6"/><path d="M10 11v5m4-5v5"/></svg></button><?php else: ?><button type="submit" name="action" value="move_trash" title="До кошика" aria-label="До кошика"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 6h18M8 6V4h8v2m3 0-1 14H6L5 6"/><path d="M10 11v5m4-5v5"/></svg></button><?php endif; ?></form></td> </tr> <?php endforeach; ?>
</tbody></table></div><?php endif; ?><?php endif; ?>
</section></div></main>
<script>
const mailBccSelectedOnLoad = <?= json_encode(array_values(array_map('intval', $formBccRecipients)), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
const mailRecipientCount = document.getElementById('recipientCount');
const mailRecipientSearch = document.getElementById('recipientSearch');
const mailRecipientOptions = Array.from(document.querySelectorAll('.mail-recipient-option'));
const mailSelectedRecipients = document.getElementById('selectedRecipients');
let mailRecipientMode = 'to';
const mailRecipientModeBar = document.createElement('div');
mailRecipientModeBar.className = 'mail-recipient-mode';
mailRecipientModeBar.setAttribute('role', 'group');
mailRecipientModeBar.setAttribute('aria-label', 'Тип адресата');
const mailRecipientModeButtons = {};
[['to', 'Кому · видно всім'], ['bcc', 'Прихована копія']].forEach(([mode, label]) => {
    const button = document.createElement('button');
    button.type = 'button'; button.dataset.mode = mode; button.textContent = label;
    button.setAttribute('aria-pressed', mode === mailRecipientMode ? 'true' : 'false');
    button.addEventListener('click', () => {
        mailRecipientMode = mode;
        Object.entries(mailRecipientModeButtons).forEach(([key, item]) => item.setAttribute('aria-pressed', String(key === mode)));
        mailRecipientSearch?.setAttribute('placeholder', mode === 'bcc' ? 'Знайти адресата для прихованої копії' : 'Знайти видимого адресата');
    });
    mailRecipientModeButtons[mode] = button; mailRecipientModeBar.appendChild(button);
});
document.querySelector('.mail-recipient-heading')?.after(mailRecipientModeBar);
const mailBccIds = new Set(mailBccSelectedOnLoad.map(Number));
mailRecipientOptions.forEach(option => {
    const input = option.querySelector('input');
    if (mailBccIds.has(Number(input.value))) { input.checked = true; input.name = 'bcc_recipients[]'; input.dataset.recipientKind = 'bcc'; }
    else input.dataset.recipientKind = input.name === 'bcc_recipients[]' ? 'bcc' : 'to';
});
function updateMailRecipients() {
    const selected = mailRecipientOptions.filter(option => option.querySelector('input').checked);
    const toCount = selected.filter(option => option.querySelector('input').dataset.recipientKind !== 'bcc').length;
    const bccCount = selected.length - toCount;
    if (mailRecipientCount) mailRecipientCount.textContent = selected.length ? `${selected.length} вибрано · ${toCount} видимих${bccCount ? ` · ${bccCount} приховано` : ''}` : 'Не вибрано';
    if (mailSelectedRecipients) {
        mailSelectedRecipients.replaceChildren();
        selected.forEach(option => {
            const checkbox = option.querySelector('input');
            const chip = document.createElement('span');
            chip.className = `mail-recipient-chip ${checkbox.dataset.recipientKind === 'bcc' ? 'is-bcc' : 'is-to'}`;
            const name = document.createElement('span');
            name.textContent = option.querySelector('.mail-recipient-copy strong').textContent;
            const kind = document.createElement('small');
            kind.textContent = checkbox.dataset.recipientKind === 'bcc' ? 'BCC' : 'Кому';
            const move = document.createElement('button');
            move.type = 'button';
            move.setAttribute('aria-label', `Перемістити ${name.textContent} ${checkbox.dataset.recipientKind === 'bcc' ? 'у поле Кому' : 'у приховану копію'}`);
            const moveIcon = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
            moveIcon.setAttribute('viewBox', '0 0 24 24'); moveIcon.setAttribute('aria-hidden', 'true');
            const movePath = document.createElementNS('http://www.w3.org/2000/svg', 'path');
            movePath.setAttribute('d', 'M8 3 4 7l4 4M4 7h16m-4 14 4-4-4-4m4 4H4'); moveIcon.appendChild(movePath); move.appendChild(moveIcon);
            move.addEventListener('click', () => {
                checkbox.dataset.recipientKind = checkbox.dataset.recipientKind === 'bcc' ? 'to' : 'bcc';
                checkbox.name = checkbox.dataset.recipientKind === 'bcc' ? 'bcc_recipients[]' : 'recipients[]';
                updateMailRecipients();
                document.dispatchEvent(new Event('mailRecipientSelectionChanged'));
            });
            const remove = document.createElement('button');
            remove.type = 'button';
            remove.setAttribute('aria-label', `Прибрати ${name.textContent}`);
            const removeIcon = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
            removeIcon.setAttribute('viewBox', '0 0 24 24'); removeIcon.setAttribute('aria-hidden', 'true');
            const removePath = document.createElementNS('http://www.w3.org/2000/svg', 'path');
            removePath.setAttribute('d', 'm18 6-12 12M6 6l12 12'); removeIcon.appendChild(removePath); remove.appendChild(removeIcon);
            remove.addEventListener('click', () => { checkbox.checked = false; updateMailRecipients(); });
            chip.append(name, kind, move, remove);
            mailSelectedRecipients.appendChild(chip);
        });
    }
}
mailRecipientOptions.forEach(option => option.querySelector('input').addEventListener('change', event => {
    if (event.target.checked) {
        event.target.dataset.recipientKind = mailRecipientMode;
        event.target.name = mailRecipientMode === 'bcc' ? 'bcc_recipients[]' : 'recipients[]';
    }
    updateMailRecipients();
}));
mailRecipientSearch?.addEventListener('input', () => {
    const query = mailRecipientSearch.value.trim().toLocaleLowerCase();
    mailRecipientOptions.forEach(option => { option.hidden = query !== '' && !option.dataset.search.includes(query); });
});
updateMailRecipients();

// WYSIWYG editor: formatting is visible while writing; saved content remains safe BBCode.
const mailBodyEditor = document.getElementById('body');
const mailBodyHint = document.querySelector('.mail-character-hint');
if (mailBodyEditor) {
    const form = mailBodyEditor.closest('form');
    const toolbar = document.createElement('div');
    toolbar.className = 'mail-editor-toolbar';
    toolbar.setAttribute('role', 'toolbar');
    toolbar.setAttribute('aria-label', 'Форматування тексту листа');
    const richEditor = document.createElement('div');
    richEditor.className = 'mail-rich-editor';
    richEditor.contentEditable = 'true';
    richEditor.setAttribute('role', 'textbox');
    richEditor.setAttribute('aria-multiline', 'true');
    richEditor.setAttribute('aria-label', 'Текст повідомлення');
    richEditor.setAttribute('aria-required', 'true');
    richEditor.setAttribute('spellcheck', 'true');
    richEditor.dataset.placeholder = 'Напишіть текст офіційного повідомлення…';
    const editorTools = [
        {label:'Жирний', command:'bold', path:'M7 5h6a4 4 0 0 1 0 8H7zM7 13h7a4 4 0 0 1 0 8H7z'},
        {label:'Курсив', command:'italic', path:'M19 4h-9M14 20H4M15 4 9 20'},
        {label:'Підкреслення', command:'underline', path:'M6 4v6a6 6 0 0 0 12 0V4M4 20h16'},
        {label:'Цитата', command:'formatBlock', value:'blockquote', path:'M10 11H5a2 2 0 0 0-2 2v5h7v-7Zm11 0h-5a2 2 0 0 0-2 2v5h7v-7Z'},
        {label:'Список', command:'insertUnorderedList', path:'M9 6h12M9 12h12M9 18h12M4 6h.01M4 12h.01M4 18h.01'},
        {label:'Блок коду', command:'formatBlock', value:'pre', path:'m8 8-4 4 4 4m8-8 4 4-4 4m-3-10-2 12'}
    ];
    editorTools.forEach((tool, index) => {
        if (index === 4) {
            const divider = document.createElement('span'); divider.className = 'mail-editor-divider'; divider.setAttribute('aria-hidden', 'true'); toolbar.appendChild(divider);
        }
        const button = document.createElement('button');
        button.type = 'button'; button.className = 'mail-editor-tool'; button.title = tool.label; button.setAttribute('aria-label', tool.label);
        button.setAttribute('data-command', tool.command);
        const icon = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
        icon.setAttribute('viewBox', '0 0 24 24'); icon.setAttribute('aria-hidden', 'true');
        const path = document.createElementNS('http://www.w3.org/2000/svg', 'path'); path.setAttribute('d', tool.path); icon.appendChild(path); button.appendChild(icon);
        button.addEventListener('mousedown', event => event.preventDefault());
        button.addEventListener('click', () => {
            richEditor.focus();
            document.execCommand(tool.command, false, tool.value || null);
            syncMailEditor();
        });
        toolbar.appendChild(button);
    });
    const escapeMailHtml = value => value.replace(/[&<>"']/g, char => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#039;'}[char]));
    const savedMarkup = escapeMailHtml(mailBodyEditor.value)
        .replace(/\[code\]([\s\S]*?)\[\/code\]/gi, '<pre>$1</pre>')
        .replace(/\[b\]([\s\S]*?)\[\/b\]/gi, '<strong>$1</strong>')
        .replace(/\[i\]([\s\S]*?)\[\/i\]/gi, '<em>$1</em>')
        .replace(/\[u\]([\s\S]*?)\[\/u\]/gi, '<u>$1</u>')
        .replace(/\[quote\]([\s\S]*?)\[\/quote\]/gi, '<blockquote>$1</blockquote>')
        .replace(/\n/g, '<br>');
    richEditor.innerHTML = savedMarkup;
    document.querySelector('label[for="body"]')?.after(toolbar);
    toolbar.after(richEditor);
    mailBodyEditor.hidden = true;
    mailBodyEditor.required = false;
    const serializeMailNode = node => {
        if (node.nodeType === Node.TEXT_NODE) return node.nodeValue || '';
        if (node.nodeType !== Node.ELEMENT_NODE) return '';
        const tag = node.tagName.toLowerCase();
        if (tag === 'br') return '\n';
        if (tag === 'pre') return `[code]\n${node.textContent || ''}\n[/code]\n`;
        const children = Array.from(node.childNodes).map(serializeMailNode).join('');
        if (tag === 'strong' || tag === 'b') return `[b]${children}[/b]`;
        if (tag === 'em' || tag === 'i') return `[i]${children}[/i]`;
        if (tag === 'u') return `[u]${children}[/u]`;
        if (tag === 'blockquote') return `[quote]\n${children.trim()}\n[/quote]\n`;
        if (tag === 'ul' || tag === 'ol') return Array.from(node.children).map((item, index) => `${tag === 'ol' ? `${index + 1}. ` : '• '}${Array.from(item.childNodes).map(serializeMailNode).join('').trim()}`).join('\n') + '\n';
        if (tag === 'li') return children;
        return ['div','p'].includes(tag) ? `${children}\n` : children;
    };
    function syncMailEditor() {
        const serialized = Array.from(richEditor.childNodes).map(serializeMailNode).join('').replace(/\n{3,}/g, '\n\n').trim();
        mailBodyEditor.value = serialized;
        const visibleText = (richEditor.innerText || richEditor.textContent || '').trim();
        richEditor.dataset.empty = visibleText ? 'false' : 'true';
        if (mailBodyHint) mailBodyHint.textContent = `${visibleText.length.toLocaleString('uk-UA')} / 20 000 символів`;
        richEditor.removeAttribute('aria-invalid');
    }
    richEditor.addEventListener('input', syncMailEditor);
    richEditor.addEventListener('paste', event => {
        event.preventDefault();
        const plainText = event.clipboardData?.getData('text/plain') || '';
        document.execCommand('insertText', false, plainText);
        syncMailEditor();
    });
    richEditor.addEventListener('keydown', event => {
        if ((event.ctrlKey || event.metaKey) && ['b','i'].includes(event.key.toLowerCase())) {
            event.preventDefault(); document.execCommand(event.key.toLowerCase() === 'b' ? 'bold' : 'italic'); syncMailEditor();
        }
    });
    form?.addEventListener('submit', event => {
        syncMailEditor();
        const visibleText = (richEditor.innerText || richEditor.textContent || '').trim();
        if (!visibleText || visibleText.length > 20000) {
            event.preventDefault(); richEditor.setAttribute('aria-invalid', 'true'); richEditor.focus();
            if (mailBodyHint) mailBodyHint.textContent = visibleText ? 'Ліміт тексту — 20 000 символів' : 'Напишіть текст повідомлення';
        }
    });
    syncMailEditor();
}

// Keep the mailbox query and advanced PEC filters together when either form is submitted.
const mailSearchForm = document.querySelector('.mail-search');
const mailFilterForm = document.querySelector('.mail-filter-form');
const preserveMailFilter = (form, name, value) => {
    if (!form || form.querySelector(`[name="${name}"]`)) return;
    const field = document.createElement('input');
    field.type = 'hidden'; field.name = name; field.value = value;
    form.appendChild(field);
};
preserveMailFilter(mailSearchForm, 'sender', <?= json_encode($senderFilter, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>);
preserveMailFilter(mailSearchForm, 'date_from', <?= json_encode($dateFrom) ?>);
preserveMailFilter(mailSearchForm, 'date_to', <?= json_encode($dateTo) ?>);
preserveMailFilter(mailFilterForm, 'q', <?= json_encode($searchTerm, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>);
const mailRetainedFilters = { q: <?= json_encode($searchTerm, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>, sender: <?= json_encode($senderFilter, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>, date_from: <?= json_encode($dateFrom) ?>, date_to: <?= json_encode($dateTo) ?> };
document.querySelectorAll('.mail-table a, .mail-panel-head > a.ui-btn').forEach(link => {
    const target = new URL(link.href, window.location.href);
    Object.entries(mailRetainedFilters).forEach(([name, value]) => { if (value && !target.searchParams.has(name)) target.searchParams.set(name, value); });
    link.href = target.toString();
});

const mailAttachmentInput = document.getElementById('attachments');
const mailAttachmentList = document.getElementById('mailFileList');
const mailPreviewTypes = new Set(['image/jpeg', 'image/png', 'image/gif', 'image/webp']);
if (mailAttachmentInput && mailAttachmentList) {
    let mailObjectUrls = [];
    mailAttachmentInput.addEventListener('change', () => {
        mailObjectUrls.forEach(URL.revokeObjectURL);
        mailObjectUrls = [];
        mailAttachmentList.replaceChildren();
        Array.from(mailAttachmentInput.files).forEach(file => {
            const item = document.createElement('div');
            item.className = 'mail-selected-file';
            if (mailPreviewTypes.has(file.type)) {
                const image = document.createElement('img');
                image.alt = '';
                image.src = URL.createObjectURL(file);
                mailObjectUrls.push(image.src);
                item.appendChild(image);
            }
            const name = document.createElement('span');
            name.textContent = `${file.name} · ${(file.size / 1024).toFixed(0)} КБ`;
            item.appendChild(name);
            mailAttachmentList.appendChild(item);
        });
    });
}

function setMailComposeOpen(open) {
    const compose = document.getElementById('compose');
    if (!compose) return;
    compose.hidden = !open;
    document.body.classList.toggle('mail-compose-open', open);
    if (open) document.getElementById('recipientSearch')?.focus({ preventScroll: true });
}
function openMailCompose() { setMailComposeOpen(true); }
document.querySelector('.mail-compose .mail-quiet')?.addEventListener('click', () => setMailComposeOpen(false));
if (!document.getElementById('compose')?.hidden) document.body.classList.add('mail-compose-open');

const portalMailHeader = document.querySelector('body > nav');
document.body.classList.add('mail-page-active');
const setMailHeaderHeight = () => {
    if (portalMailHeader) document.documentElement.style.setProperty('--mail-portal-header-height', `${Math.ceil(portalMailHeader.getBoundingClientRect().height)}px`);
};
setMailHeaderHeight();
if (portalMailHeader && 'ResizeObserver' in window) new ResizeObserver(setMailHeaderHeight).observe(portalMailHeader);
window.addEventListener('resize', setMailHeaderHeight, { passive: true });
const mailForm = document.querySelector('.mail-form');
const watermarkApplied = document.getElementById('watermarkApplied');
if (mailForm) {
    const draftIdField = mailForm.querySelector('input[name="draft_id"]');
    const draftStatus = mailForm.querySelector('.mail-compose-footer > span');
    let draftTimer = 0;
    let draftSaveQueue = Promise.resolve();
    const announceDraft = (message, isError = false) => {
        if (!draftStatus) return;
        draftStatus.textContent = message;
        draftStatus.setAttribute('role', isError ? 'alert' : 'status');
    };
    const saveDraftRequest = (manual = false) => {
        const saveTask = async () => {
            const subject = mailForm.querySelector('[name="subject"]')?.value.trim() || '';
            const body = mailForm.querySelector('[name="body"]')?.value.trim() || '';
            const hasRecipients = mailForm.querySelector('[name="recipients[]"]:checked, [name="bcc_recipients[]"]:checked');
            const parent = mailForm.querySelector('[name="parent_id"]')?.value || '';
            if (!manual && !subject && !body && !hasRecipients && !parent) return true;
            const data = new FormData(mailForm);
            data.delete('attachments[]');
            data.set('action', 'autosave_draft');
            announceDraft('Зберігаю чернетку…');
            try {
                const response = await fetch(window.location.href, { method: 'POST', body: data, credentials: 'same-origin', headers: { 'X-Requested-With': 'fetch' } });
                const result = await response.json();
                if (!response.ok || !result.ok) throw new Error('Не вдалося зберегти чернетку.');
                if (draftIdField) draftIdField.value = String(result.draft_id);
                const time = new Intl.DateTimeFormat('uk-UA', { hour: '2-digit', minute: '2-digit' }).format(new Date());
                announceDraft(`Чернетку збережено о ${time}`);
                return true;
            } catch (error) {
                announceDraft(error.message || 'Не вдалося зберегти чернетку. Перевірте з’єднання.', true);
                return false;
            }
        };
        draftSaveQueue = draftSaveQueue.then(saveTask, saveTask);
        return draftSaveQueue;
    };
    const queueDraftSave = () => {
        window.clearTimeout(draftTimer);
        draftTimer = window.setTimeout(() => saveDraftRequest(false), 1200);
    };
    mailForm.querySelector('[name="subject"]')?.addEventListener('input', queueDraftSave);
    mailForm.querySelector('[name="body"]')?.addEventListener('input', queueDraftSave);
    mailForm.querySelector('[name="decree_ids[]"]')?.addEventListener('change', queueDraftSave);
    mailRecipientOptions.forEach(option => option.querySelector('input')?.addEventListener('change', queueDraftSave));
    document.addEventListener('mailRecipientSelectionChanged', queueDraftSave);
    mailForm.addEventListener('submit', event => {
        if (event.submitter?.value !== 'save_draft') return;
        event.preventDefault();
        window.clearTimeout(draftTimer);
        saveDraftRequest(true).then(saved => {
            if (!saved) return;
            const notice = document.createElement('div');
            notice.className = 'mail-alert success mail-draft-notice';
            notice.setAttribute('role', 'status');
            notice.textContent = 'Чернетку збережено. Вона доступна у папці «Чернетки».';
            document.querySelector('.mail-top')?.after(notice);
            setMailComposeOpen(false);
        });
    });
}
let mailStampInProgress = false;
let mailStampReady = false;
if (mailForm && mailAttachmentInput && watermarkApplied) {
    mailForm.addEventListener('submit', async (event) => {
        if (mailStampReady) { mailStampReady = false; return; }
        if (event.submitter?.value !== 'send' || mailStampInProgress) return;
        const files = Array.from(mailAttachmentInput.files || []);
        const stampable = files.filter(file => ['image/jpeg', 'image/png', 'image/webp'].includes(file.type));
        if (!stampable.length) return;
        event.preventDefault();
        mailStampInProgress = true;
        const submitter = event.submitter;
        if (submitter) { submitter.disabled = true; submitter.textContent = 'Накладаю гриф…'; }
        const failClosed = (message) => {
            let note = document.getElementById('mailStampError');
            if (!note) { note = document.createElement('div'); note.id = 'mailStampError'; note.className = 'mail-alert error'; mailForm.prepend(note); }
            note.textContent = message;
            mailStampInProgress = false;
            if (submitter) { submitter.disabled = false; submitter.textContent = 'Надіслати лист'; }
        };
        try {
            if (typeof createImageBitmap !== 'function' || typeof DataTransfer !== 'function') throw new Error('Браузер не підтримує обробку фото.');
            const stampedFiles = [];
            for (const file of files) {
                if (!['image/jpeg', 'image/png', 'image/webp'].includes(file.type)) { stampedFiles.push(file); continue; }
                const bitmap = await createImageBitmap(file);
                const canvas = document.createElement('canvas');
                canvas.width = bitmap.width; canvas.height = bitmap.height;
                const context = canvas.getContext('2d');
                if (!context) throw new Error('Не вдалося накласти гриф на фото.');
                context.drawImage(bitmap, 0, 0);
                bitmap.close?.();
                const fontSize = Math.max(18, Math.round(canvas.width * 0.035));
                const pad = Math.round(fontSize * 0.65);
                context.font = `800 ${fontSize}px Arial, sans-serif`;
                context.textBaseline = 'middle';
                const label = 'GOVERNMENT';
                const textWidth = context.measureText(label).width;
                const x = canvas.width - textWidth - pad * 2 - Math.round(canvas.width * .035);
                const y = canvas.height - fontSize - pad * 2 - Math.round(canvas.height * .035);
                context.fillStyle = 'rgba(15, 27, 48, .72)';
                context.fillRect(x, y, textWidth + pad * 2, fontSize + pad * 2);
                context.strokeStyle = 'rgba(255,255,255,.82)'; context.lineWidth = Math.max(1, fontSize * .045);
                context.strokeRect(x, y, textWidth + pad * 2, fontSize + pad * 2);
                context.fillStyle = '#fff'; context.fillText(label, x + pad, y + pad + fontSize / 2);
                const blob = await new Promise(resolve => canvas.toBlob(resolve, file.type, .92));
                if (!blob) throw new Error('Не вдалося зберегти фото з грифом.');
                stampedFiles.push(new File([blob], file.name, { type: file.type, lastModified: file.lastModified }));
            }
            const transfer = new DataTransfer();
            stampedFiles.forEach(file => transfer.items.add(file));
            mailAttachmentInput.files = transfer.files;
            watermarkApplied.value = '1';
            mailAttachmentInput.dispatchEvent(new Event('change', { bubbles: true }));
            mailStampReady = true;
            mailStampInProgress = false;
            mailForm.requestSubmit(submitter || undefined);
        } catch (error) {
            failClosed(error.message || 'Не вдалося накласти гриф. Спробуйте фото у форматі JPG або PNG.');
        }
    });
}
function replyToAll(recipientsJson, subject, parentId) {
    const recipientIds = JSON.parse(recipientsJson || '[]').map(Number);
    for (const option of mailRecipientOptions) { const input = option.querySelector('input'); input.checked = recipientIds.includes(Number(input.value)); if (input.checked) { input.name = 'recipients[]'; input.dataset.recipientKind = 'to'; } }
    mailRecipientMode = 'to'; Object.entries(mailRecipientModeButtons).forEach(([key, item]) => item.setAttribute('aria-pressed', String(key === 'to')));
    updateMailRecipients();
    document.getElementById('subject').value = subject;
    document.getElementById('parentIdInput').value = String(parentId);
    openMailCompose();
}
function replyTo(userId, subject, parentId) {
    for (const option of mailRecipientOptions) { const input = option.querySelector('input'); input.checked = Number(input.value) === Number(userId); if (input.checked) { input.name = 'recipients[]'; input.dataset.recipientKind = 'to'; } }
    mailRecipientMode = 'to'; Object.entries(mailRecipientModeButtons).forEach(([key, item]) => item.setAttribute('aria-pressed', String(key === 'to')));
    updateMailRecipients();
    document.getElementById('subject').value = subject;
    document.getElementById('parentIdInput').value = String(parentId);
    openMailCompose();
}
</script>
<?php require __DIR__ . '/includes/footer.php'; ?>
