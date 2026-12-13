<?php
require 'db.php';

// target_type може бути відсутнім у старій схемі — робимо безпечний SELECT
try {
    $items = $pdo->query("SELECT a.*, u.username FROM activity_log a JOIN users u ON a.user_id = u.id ORDER BY a.created_at DESC LIMIT 100")->fetchAll();
} catch (PDOException $e) {
    $items = [];
}

function activity_link(array $a): ?string {
    if (empty($a['target_id'])) return null;
    $type = $a['target_type'] ?? 'news';
    $map = [
        'news'     => 'view.php?id=',
        'decree'   => 'decree_view.php?id=',
        'law'      => 'law_view.php?id=',
        'case'     => 'case_view.php?id=',
        'petition' => 'petition_view.php?id=',
    ];
    return ($map[$type] ?? 'view.php?id=') . (int)$a['target_id'];
}

$pageTitle = 'Стрічка активності';
require 'includes/header.php';
?>

<style>
    .timeline { position: relative; max-width: 800px; margin: 0 auto; padding-left: 2rem; }
    .timeline::before { content: ''; position: absolute; top: 0; bottom: 0; left: 1.4rem; width: 2px; background: var(--border-light); border-radius: 2px; }
    .timeline-item { position: relative; margin-bottom: 1.5rem; }
    .timeline-item:last-child { margin-bottom: 0; }
    .timeline-icon { position: absolute; left: -2rem; top: 0.2rem; width: 36px; height: 36px; background: var(--bg-card); border: 2px solid var(--border-default); border-radius: 50%; display: flex; align-items: center; justify-content: center; color: var(--text-muted); z-index: 2; transition: all 0.2s; }
    .timeline-icon .svg-icon { width: 1rem; height: 1rem; }
    .timeline-content { background: var(--bg-card); border: 1px solid var(--border-light); border-radius: var(--r-md); padding: 1rem 1.25rem; box-shadow: var(--shadow-sm); transition: all 0.2s; }
    .timeline-item:hover .timeline-content { border-color: var(--border-hover); box-shadow: var(--shadow-md); transform: translateX(4px); }
    .timeline-item:hover .timeline-icon { border-color: var(--accent-primary); color: var(--accent-light); background: var(--accent-soft); }
    .timeline-title { font-size: 0.95rem; color: var(--text-secondary); margin-bottom: 0.3rem; line-height: 1.5; }
    .timeline-title strong { color: var(--text-main); font-weight: 600; }
    .timeline-title a { color: var(--accent-light); text-decoration: none; font-weight: 500; }
    .timeline-title a:hover { text-decoration: underline; }
    .timeline-time { font-family: var(--font-mono); font-size: 0.75rem; color: var(--text-muted); display: flex; align-items: center; gap: 0.3rem; }
    .timeline-time .svg-icon { width: 0.85rem; height: 0.85rem; }
</style>

<main class="container">
    <div class="page-header">
        <h1><svg class="svg-icon" viewBox="0 0 24 24"><path d="M13 3a9 9 0 0 0-9 9H1l3.89 3.89.07.14L9 12H6c0-3.87 3.13-7 7-7s7 3.13 7 7-3.13 7-7 7c-1.93 0-3.68-.79-4.94-2.06l-1.42 1.42A8.954 8.954 0 0 0 13 21a9 9 0 0 0 0-18z"/></svg> Стрічка активності</h1>
        <p class="page-desc">Журнал останніх дій на порталі.</p>
    </div>

    <?php if (empty($items)): ?>
        <div class="empty-news" style="text-align:center;padding:3rem;background:var(--bg-card);border:1px dashed var(--border-default);border-radius:var(--r-lg);"><p>Поки що порожньо.</p></div>
    <?php else: ?>
        <div class="timeline">
            <?php foreach ($items as $a): $link = activity_link($a); ?>
                <div class="timeline-item">
                    <div class="timeline-icon">
                        <svg class="svg-icon" viewBox="0 0 24 24"><?= activity_icon($a['action']) ?></svg>
                    </div>
                    <div class="timeline-content">
                        <div class="timeline-title">
                            <strong><?= htmlspecialchars($a['username']) ?></strong> <?= activity_text($a['action']) ?>
                            <?php if ($link): ?>
                                <a href="<?= htmlspecialchars($link) ?>">«<?= htmlspecialchars($a['target_title']) ?>»</a>
                            <?php elseif (!empty($a['target_title'])): ?>
                                <span><?= htmlspecialchars($a['target_title']) ?></span>
                            <?php endif; ?>
                        </div>
                        <div class="timeline-time">
                            <svg class="svg-icon" viewBox="0 0 24 24"><path d="M11.99 2C6.47 2 2 6.48 2 12s4.47 10 9.99 10C17.52 22 22 17.52 22 12S17.52 2 11.99 2zM12 20c-4.42 0-8-3.58-8-8s3.58-8 8-8 8 3.58 8 8-3.58 8-8 8z"/></svg>
                            <?= date('d.m.Y H:i', strtotime($a['created_at'])) ?>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</main>

<?php require 'includes/footer.php'; ?>
</body>
</html>