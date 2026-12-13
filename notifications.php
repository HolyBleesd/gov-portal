<?php
require 'db.php';
if (!isLoggedIn()) { header("Location: auth.php?mode=login"); exit; }

$uid = (int)$_SESSION['user_id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && csrf_check($_POST['csrf'] ?? null)) {
    $act = $_POST['action'] ?? '';
    if ($act === 'mark_all') markAllNotificationsRead($pdo, $uid);
    if ($act === 'delete_all') { try { $pdo->prepare("DELETE FROM notifications WHERE user_id = ?")->execute([$uid]); } catch (PDOException $e) {} }
    header("Location: notifications.php"); exit;
}

// Old mail alerts were duplicated in the bell inbox. Mail now has its own
// mailbox and unread counter, so keep those legacy rows out of this screen.
if (isset($_GET['open'])) {
    $notificationId = filter_var($_GET['open'], FILTER_VALIDATE_INT);
    if ($notificationId && $notificationId > 0) {
        $openStmt = $pdo->prepare('SELECT link,body FROM notifications WHERE id=? AND user_id=? LIMIT 1');
        $openStmt->execute([$notificationId, $uid]);
        $openRow = $openStmt->fetch(PDO::FETCH_ASSOC) ?: [];
        $target = (string)($openRow['link'] ?? '');
        // Older complaint alerts accidentally stored their destination in body.
        if ($target === '' && preg_match('~^prosecutor_complaints\.php\?id=\d+$~D', (string)($openRow['body'] ?? ''))) {
            $target = (string)$openRow['body'];
        }
        if ($target !== '' && preg_match('~^[a-zA-Z0-9_-]+\.php(?:\?[a-zA-Z0-9_=&%-]*)?(?:#[a-zA-Z0-9_-]+)?$~D', $target)) {
            markNotificationRead($pdo, $notificationId, $uid);
            header('Location: ' . $target);
            exit;
        }
        if ($target === '') {
            markNotificationRead($pdo, $notificationId, $uid);
        }
    }
    header('Location: notifications.php');
    exit;
}

$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 25;
$offset = ($page - 1) * $perPage;

try {
    $stmt = $pdo->prepare("SELECT * FROM notifications WHERE user_id = ? AND type <> 'mail_received' ORDER BY created_at DESC LIMIT ? OFFSET ?");
    $stmt->bindValue(1, $uid, PDO::PARAM_INT);
    $stmt->bindValue(2, $perPage, PDO::PARAM_INT);
    $stmt->bindValue(3, $offset, PDO::PARAM_INT);
    $stmt->execute();
    $items = $stmt->fetchAll();

    $totalStmt = $pdo->prepare("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND type <> 'mail_received'");
    $totalStmt->execute([$uid]);
    $total = (int)$totalStmt->fetchColumn();
} catch (PDOException $e) {
    $items = [];
    $total = 0;
}

$pages = max(1, (int)ceil($total / $perPage));

$pageTitle = 'Сповіщення';
$active = 'notifications';
require 'includes/header.php';
?>

<style>
    .nt-page { max-width: 800px; margin: 2.5rem auto; padding: 0 1.5rem; }
    .nt-head { display: flex; justify-content: space-between; align-items: center; gap: 1rem; flex-wrap: wrap; margin-bottom: 1.5rem; }
    .nt-head h1 { font-size: 1.6rem; display: flex; align-items: center; gap: 0.6rem; margin: 0; }
    .nt-head h1 svg { width: 26px; height: 26px; stroke-width: 1.75; }
    .nt-head-actions { display: flex; gap: 0.5rem; }
    .nt-btn {
        display: inline-flex; align-items: center; gap: 0.4rem;
        padding: 0.55rem 1rem; border-radius: 8px;
        font-size: 0.85rem; font-weight: 500;
        background: var(--bg-card); color: var(--text-secondary);
        border: 1px solid var(--border-light); cursor: pointer;
        transition: all 0.2s; font-family: inherit;
    }
    .nt-btn:hover { color: var(--text-main); border-color: var(--border-hover); }
    .nt-btn svg { width: 16px; height: 16px; stroke-width: 1.75; }
    .nt-list { display: flex; flex-direction: column; gap: 0.5rem; }
    .nt-item {
        display: flex; gap: 0.9rem; align-items: flex-start;
        padding: 1rem 1.1rem;
        background: var(--bg-card);
        border: 1px solid var(--border-light);
        border-radius: 10px;
        text-decoration: none; color: inherit;
        transition: all 0.2s;
    }
    .nt-item:hover { border-color: var(--border-hover); transform: translateX(2px); }
    .nt-item.unread { border-left: 3px solid var(--accent-primary); background: var(--bg-surface); }
    .nt-icon {
        width: 38px; height: 38px; flex-shrink: 0;
        border-radius: 9px;
        background: var(--accent-soft-2);
        color: var(--accent-light);
        display: flex; align-items: center; justify-content: center;
    }
    .nt-body { flex: 1; min-width: 0; }
    .nt-title { font-size: 0.95rem; font-weight: 600; color: var(--text-main); margin-bottom: 0.2rem; }
    .nt-text { font-size: 0.85rem; color: var(--text-secondary); line-height: 1.45; }
    .nt-time { font-size: 0.72rem; color: var(--text-muted); margin-top: 0.4rem; font-family: var(--font-mono); }
    .nt-empty { padding: 3rem 1rem; text-align: center; color: var(--text-muted); background: var(--bg-card); border: 1px dashed var(--border-default); border-radius: 12px; }
    .nt-pagination { display: flex; justify-content: center; gap: 0.3rem; margin-top: 1.5rem; }
    .nt-pagination a, .nt-pagination span {
        padding: 0.4rem 0.75rem; border-radius: 6px;
        background: var(--bg-card); border: 1px solid var(--border-light);
        color: var(--text-secondary); text-decoration: none; font-size: 0.85rem;
    }
    .nt-pagination .current { background: var(--accent-primary); color: #fff; border-color: var(--accent-primary); }
    .nt-pagination .disabled { opacity: 0.4; pointer-events: none; }
</style>

<main class="nt-page">
    <div class="nt-head">
        <h1>
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round">
                <path d="M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9"/>
                <path d="M10.3 21a1.94 1.94 0 0 0 3.4 0"/>
            </svg>
            Сповіщення
        </h1>
        <div class="nt-head-actions">
            <form method="POST" style="display:inline;">
                <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
                <input type="hidden" name="action" value="mark_all">
                <button type="submit" class="nt-btn">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"><path d="M20 6 9 17l-5-5"/></svg>
                    Позначити всі
                </button>
            </form>
            <form method="POST" style="display:inline;" data-confirm="Видалити всі сповіщення?">
                <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
                <input type="hidden" name="action" value="delete_all">
                <button type="submit" class="nt-btn">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"><path d="M3 6h18M19 6v14a2 2 0 01-2 2H7a2 2 0 01-2-2V6"/></svg>
                    Очистити
                </button>
            </form>
        </div>
    </div>

    <?php if (empty($items)): ?>
        <div class="nt-empty">У вас поки що немає сповіщень.</div>
    <?php else: ?>
        <div class="nt-list">
            <?php foreach ($items as $n): ?>
                <?php
                    $notificationLink = (string)($n['link'] ?? '');
                    $notificationTitle = (string)($n['title'] ?? 'Сповіщення');
                    $notificationBody = (string)($n['body'] ?? '');
                    // Recover links from older prosecutor alerts saved with the wrong notifyMany arguments.
                    if ($notificationLink === '' && preg_match('~^prosecutor_complaints\.php\?id=\d+$~D', $notificationBody)) {
                        $notificationLink = $notificationBody;
                        $notificationBody = $notificationTitle;
                        $notificationTitle = 'Нова заява до прокуратури';
                    }
                    if ($notificationLink === '' || !preg_match('~^(?:[a-zA-Z0-9_-]+\.php(?:\?[a-zA-Z0-9_=&%-]*)?|notifications\.php)$~D', $notificationLink)) {
                        $notificationLink = 'notifications.php';
                    }
                ?>
                <a href="notifications.php?open=<?= (int)$n['id'] ?>" class="nt-item <?= $n['is_read'] ? '' : 'unread' ?>">
                    <div class="nt-icon"><?= notificationIconSvg($n['type'], 18) ?></div>
                    <div class="nt-body">
                        <div class="nt-title"><?= htmlspecialchars($notificationTitle) ?></div>
                        <?php if ($notificationBody !== ''): ?>
                            <div class="nt-text"><?= htmlspecialchars($notificationBody) ?></div>
                        <?php endif; ?>
                        <div class="nt-time"><?= date('d.m.Y H:i', strtotime($n['created_at'])) ?></div>
                    </div>
                </a>
            <?php endforeach; ?>
        </div>

        <?php if ($pages > 1): ?>
            <nav class="nt-pagination">
                <a href="?page=<?= max(1, $page-1) ?>" class="<?= $page <= 1 ? 'disabled' : '' ?>">←</a>
                <?php for ($i = 1; $i <= $pages; $i++): ?>
                    <?php if ($i === $page): ?>
                        <span class="current"><?= $i ?></span>
                    <?php elseif ($i <= 2 || $i > $pages - 2 || abs($i - $page) <= 1): ?>
                        <a href="?page=<?= $i ?>"><?= $i ?></a>
                    <?php elseif ($i === 3 || $i === $pages - 2): ?>
                        <span>…</span>
                    <?php endif; ?>
                <?php endfor; ?>
                <a href="?page=<?= min($pages, $page+1) ?>" class="<?= $page >= $pages ? 'disabled' : '' ?>">→</a>
            </nav>
        <?php endif; ?>
    <?php endif; ?>
</main>

<?php require 'includes/footer.php'; ?>
</body>
</html>
