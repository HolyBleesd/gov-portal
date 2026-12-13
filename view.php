<?php
require 'db.php';

if (!isset($_GET['id'])) { header("Location: index.php"); exit; }
$id = (int)$_GET['id'];

$stmt = $pdo->prepare("SELECT n.*, u.username, u.id AS uid, u.avatar FROM news n JOIN users u ON n.author_id = u.id WHERE n.id = ?");
$stmt->execute([$id]);
$item = $stmt->fetch();
if (!$item) { die("Матеріал не знайдено."); }

// Лічильник переглядів
$seenKey = 'viewed_' . $id;
if (empty($_SESSION[$seenKey])) {
    try {
        $pdo->prepare("UPDATE news SET views = views + 1 WHERE id = ?")->execute([$id]);
        $item['views'] = (int)$item['views'] + 1;
        $_SESSION[$seenKey] = 1;
    } catch (PDOException $e) {}
}

if (isLoggedIn()) mark_read($pdo, $_SESSION['user_id'], $id);

// Версії
$versions = [];
try {
    $vs = $pdo->prepare("SELECT version, file_path, created_at FROM news_versions WHERE news_id = ? ORDER BY version DESC");
    $vs->execute([$id]);
    $versions = $vs->fetchAll();
} catch (PDOException $e) {}

$currentFilePath = $item['file_path'];
$currentVersion = null;
if (!empty($_GET['v']) && $versions) {
    foreach ($versions as $v) {
        if ((int)$v['version'] === (int)$_GET['v']) {
            $currentFilePath = $v['file_path'];
            $currentVersion = (int)$v['version'];
            break;
        }
    }
}

$file_ext = $currentFilePath ? strtolower(pathinfo($currentFilePath, PATHINFO_EXTENSION)) : '';
$is_image    = in_array($file_ext, ['jpg','jpeg','png','gif','webp']);
$is_video    = ($file_ext === 'mp4');
$is_document = in_array($file_ext, ['pdf','doc','docx']);

$crumbs = [['Головна', 'index.php']];
if (!empty($item['category'])) {
    $crumbs[] = [htmlspecialchars($item['category']), 'index.php?cat=' . urlencode($item['category'])];
} else {
    $typeMap = ['news' => 'Новини', 'document' => 'Документи', 'video' => 'Відео'];
    $crumbs[] = [$typeMap[$item['type']] ?? 'Публікації', 'index.php?type=' . urlencode($item['type'])];
}
$crumbs[] = [htmlspecialchars($item['title']), null];

$pageTitle = $item['title'];
$active = 'home';
require 'includes/header.php';
?>

<style>
    .container-wide { width: 100%; max-width: 1400px; margin: 2rem auto; padding: 0 2rem; flex: 1; }
    .article-view { max-width: 1000px; margin: 0 auto; background: var(--bg-card); border: 1px solid var(--border-light); border-radius: var(--r-lg); box-shadow: var(--shadow-lg); overflow: hidden; position: relative; }
    .article-view::before { content: ''; position: absolute; top: 0; left: 0; right: 0; height: 6px; background: linear-gradient(90deg, var(--navy), var(--brass), var(--navy)); z-index: 10; }
    .article-header { padding: 3.5rem 3rem 2rem; border-bottom: 1px solid var(--border-light); background: linear-gradient(180deg, rgba(201, 150, 43, 0.03) 0%, transparent 100%); }
    .article-badge { display: inline-flex; align-items: center; gap: 0.4rem; padding: 0.4rem 1rem; border-radius: 50px; font-size: 0.8rem; font-weight: 700; text-transform: uppercase; letter-spacing: 1px; margin-bottom: 1.5rem; }
    .badge-news { background: var(--accent-soft-2); color: var(--accent-light); border: 1px solid var(--accent-soft-2); }
    .badge-document { background: var(--gold-soft); color: var(--gold-primary); border: 1px solid var(--gold-line); }
    .badge-video { background: var(--danger-soft); color: var(--danger-primary); border: 1px solid var(--danger-line); }
    .badge-pinned { background: var(--gold-soft); color: var(--gold-primary); border: 1px solid var(--gold-line); }
    .article-title { font-family: var(--font-heading); font-size: 3rem; font-weight: 800; line-height: 1.15; color: var(--text-main); margin-bottom: 1.5rem; letter-spacing: -0.02em; }
    .article-meta { display: flex; align-items: center; flex-wrap: wrap; gap: 2rem; font-size: 0.9rem; color: var(--text-muted); }
    .meta-author { display: flex; align-items: center; gap: 0.8rem; color: var(--text-secondary); font-weight: 600; text-decoration: none; transition: color var(--t); }
    .meta-author:hover { color: var(--accent-light); }
    .meta-avatar { width: 36px; height: 36px; border-radius: 50%; background: var(--bg-surface); border: 1px solid var(--border-light); display: flex; align-items: center; justify-content: center; overflow: hidden; color: var(--accent-light); }
    .meta-avatar img { width: 100%; height: 100%; object-fit: cover; }
    .meta-avatar .svg-icon { width: 1.2rem; height: 1.2rem; }
    .meta-info { display: flex; align-items: center; gap: 0.5rem; font-family: var(--font-mono); }
    .meta-info .svg-icon { width: 1.1rem; height: 1.1rem; color: var(--accent-primary); }
    .article-body { padding: 3rem; }
    .article-body p { font-size: 1.15rem; line-height: 1.8; color: var(--text-secondary); white-space: pre-wrap; margin-bottom: 1.5rem; font-family: var(--font-main); }
    .article-media-container { margin: 2rem 0; border-radius: var(--r-md); overflow: hidden; background: var(--bg-surface); border: 1px solid var(--border-light); }
    .article-media-container img, .article-media-container video { width: 100%; height: auto; max-height: 800px; object-fit: contain; display: block; background: #000; }
    .download-card { display: flex; align-items: center; gap: 1.5rem; padding: 1.5rem; background: var(--bg-surface); border: 1px solid var(--border-default); border-radius: var(--r-md); text-decoration: none; color: inherit; transition: all var(--t); margin-bottom: 2rem; }
    .download-card:hover { border-color: var(--accent-light); background: var(--accent-soft); transform: translateY(-2px); box-shadow: var(--shadow-md); text-decoration: none; }
    .download-icon { width: 60px; height: 60px; border-radius: 12px; background: var(--navy); color: var(--brass); display: flex; align-items: center; justify-content: center; flex-shrink: 0; }
    .download-icon .svg-icon { width: 2rem; height: 2rem; }
    .download-title { font-size: 1.2rem; font-weight: 700; color: var(--text-main); margin-bottom: 0.2rem; }
    .download-subtitle { font-size: 0.9rem; color: var(--text-muted); }
    .official-stamp-wrapper { display: flex; justify-content: flex-end; margin-top: 3rem; padding-top: 2rem; border-top: 1px dashed var(--border-light); }
    .official-stamp { width: 140px; height: 140px; color: var(--gold-primary); opacity: 0.8; transform: rotate(-12deg); animation: stampIn 0.6s cubic-bezier(0.2, 1.3, 0.4, 1) 0.3s both; }
    .stamp-svg { width: 100%; height: 100%; }
    @keyframes stampIn { from { transform: rotate(-30deg) scale(1.5); opacity: 0; } to { transform: rotate(-12deg) scale(1); opacity: 0.8; } }
    .versions-block { padding: 2rem 3rem; border-top: 1px solid var(--border-light); background: var(--bg-surface); }
    .versions-block h3 { display: flex; align-items: center; gap: 0.6rem; font-size: 1.1rem; margin-bottom: 1rem; color: var(--text-main); }
    .versions-list { display: flex; flex-direction: column; gap: 0.5rem; }
    .version-item { display: flex; align-items: center; gap: 0.8rem; padding: 0.8rem 1rem; background: var(--bg-card); border: 1px solid var(--border-light); border-radius: var(--r-sm); color: var(--text-secondary); text-decoration: none; transition: border-color var(--t); }
    .version-item:hover { border-color: var(--accent-primary); text-decoration: none; }
    .version-item.active { border-color: var(--accent-primary); background: var(--accent-soft); color: var(--text-main); font-weight: 600; }
    @media (max-width: 768px) {
        .container-wide { padding: 0 1rem; margin: 1rem auto; }
        .article-header { padding: 2rem 1.5rem; }
        .article-title { font-size: 2rem; }
        .article-body { padding: 1.5rem; }
        .article-meta { flex-direction: column; align-items: flex-start; gap: 1rem; }
    }
</style>

<main class="container-wide">
    <nav class="breadcrumbs" style="max-width: 1000px; margin: 0 auto 1.5rem; display:flex; align-items:center; gap:0.5rem; flex-wrap:wrap;">
        <?php foreach ($crumbs as $i => $c): ?>
            <?php if ($i > 0): ?><span style="color:var(--text-disabled);">›</span><?php endif; ?>
            <?php if ($c[1]): ?>
                <a href="<?= $c[1] ?>" style="color:var(--text-muted);"><?= $c[0] ?></a>
            <?php else: ?>
                <span style="color:var(--text-main); font-weight:600;"><?= $c[0] ?></span>
            <?php endif; ?>
        <?php endforeach; ?>
    </nav>

    <article class="article-view">
        <header class="article-header">
            <div style="display:flex; gap:0.5rem; flex-wrap:wrap;">
                <?php
                    $badge_class = 'badge-news'; $badge_text = 'Новина';
                    $badge_icon = '<path d="M20 2H4c-1.1 0-2 .9-2 2v18l4-4h14c1.1 0 2-.9 2-2V4c0-1.1-.9-2-2-2z"/>';
                    if ($item['type'] === 'document') { $badge_class = 'badge-document'; $badge_text = 'Документ'; $badge_icon = '<path d="M14 2H6c-1.1 0-1.99.9-1.99 2L4 20c0 1.1.89 2 1.99 2H18c1.1 0 2-.9 2-2V8l-6-6z"/>'; }
                    if ($item['type'] === 'video')    { $badge_class = 'badge-video'; $badge_text = 'Відео'; $badge_icon = '<path d="M17 10.5V7c0-.55-.45-1-1-1H4c-.55 0-1 .45-1 1v10c0 .55.45 1 1 1h12c.55 0 1-.45 1-1v-3.5l4 4v-11l-4 4z"/>'; }
                ?>
                <span class="article-badge <?= $badge_class ?>"><svg class="svg-icon" viewBox="0 0 24 24"><?= $badge_icon ?></svg><?= $badge_text ?></span>
                <?php if ($item['is_pinned']): ?>
                    <span class="article-badge badge-pinned"><svg class="svg-icon" viewBox="0 0 24 24"><path d="M14 4v5h1v2h-1v9h-2v-9H11V9h1V4h2z"/></svg>Закріплено</span>
                <?php endif; ?>
            </div>

            <h1 class="article-title"><?= htmlspecialchars($item['title']) ?></h1>

            <div class="article-meta">
                <a href="user.php?id=<?= (int)$item['uid'] ?>" class="meta-author">
                    <div class="meta-avatar">
                        <?php if (!empty($item['avatar'])): ?>
                            <img src="<?= htmlspecialchars($item['avatar']) ?>" alt="Аватар">
                        <?php else: ?>
                            <svg class="svg-icon" viewBox="0 0 24 24"><path d="M12 12c2.21 0 4-1.79 4-4s-1.79-4-4-4-4 1.79-4 4 1.79 4 4 4zm0 2c-2.67 0-8 1.34-8 4v2h16v-2c0-2.66-5.33-4-8-4z"/></svg>
                        <?php endif; ?>
                    </div>
                    <span><?= htmlspecialchars($item['username']) ?></span>
                </a>
                <div class="meta-info">
                    <svg class="svg-icon" viewBox="0 0 24 24"><path d="M11.99 2C6.47 2 2 6.48 2 12s4.47 10 9.99 10C17.52 22 22 17.52 22 12S17.52 2 11.99 2zM12 20c-4.42 0-8-3.58-8-8s3.58-8 8-8 8 3.58 8 8-3.58 8-8 8zm.5-13H11v6l5.25 3.15.75-1.23-4.5-2.67z"/></svg>
                    <span><?= date('d.m.Y H:i', strtotime($item['created_at'])) ?></span>
                </div>
                <div class="meta-info">
                    <svg class="svg-icon" viewBox="0 0 24 24"><path d="M12 4.5C7 4.5 2.73 7.61 1 12c1.73 4.39 6 7.5 11 7.5s9.27-3.11 11-7.5c-1.73-4.39-6-7.5-11-7.5zM12 17a5 5 0 1 1 0-10 5 5 0 0 1 0 10z"/></svg>
                    <span><?= (int)$item['views'] ?> переглядів</span>
                </div>
            </div>
        </header>

        <div class="article-body">
            <?php if ($currentFilePath): ?>
                <div class="article-media-container">
                    <?php if ($is_image): ?>
                        <img src="<?= htmlspecialchars($currentFilePath) ?>" alt="Зображення">
                    <?php elseif ($is_video): ?>
                        <video controls><source src="<?= htmlspecialchars($currentFilePath) ?>" type="video/mp4">Ваш браузер не підтримує відео.</video>
                    <?php else: ?>
                        <a href="<?= htmlspecialchars($currentFilePath) ?>" download class="download-card">
                            <div class="download-icon"><svg class="svg-icon" viewBox="0 0 24 24"><path d="M19 9h-4V3H9v6H5l7 7 7-7zM5 18v2h14v-2H5z"/></svg></div>
                            <div>
                                <div class="download-title">Завантажити документ<?= $currentVersion ? " (версія {$currentVersion})" : '' ?></div>
                                <div class="download-subtitle">Формат: <?= strtoupper($file_ext) ?> • Натисніть, щоб зберегти</div>
                            </div>
                        </a>
                    <?php endif; ?>
                </div>
            <?php endif; ?>

            <div style="max-width: 800px; margin: 0 auto;">
                <p><?= nl2br(htmlspecialchars($item['description'] ?? $item['content'])) ?></p>
            </div>

            <?php if ($item['type'] === 'document' && $currentFilePath): ?>
                <div class="official-stamp-wrapper">
                    <div class="official-stamp" title="Офіційний документ">
                        <svg viewBox="0 0 120 120" class="stamp-svg">
                            <defs><path id="stamp-arc" d="M 60,60 m -45,0 a 45,45 0 1,1 90,0" /></defs>
                            <circle cx="60" cy="60" r="56" fill="none" stroke="currentColor" stroke-width="2" stroke-dasharray="4 3"/>
                            <circle cx="60" cy="60" r="48" fill="none" stroke="currentColor" stroke-width="1"/>
                            <text font-size="8" font-family="Outfit, sans-serif" font-weight="700" fill="currentColor" letter-spacing="2">
                                <textPath href="#stamp-arc" startOffset="50%" text-anchor="middle">GOVERNMENT · SAN-ANDREAS · OFFICIAL</textPath>
                            </text>
                            <text x="60" y="56" text-anchor="middle" font-size="10" font-family="Outfit, sans-serif" font-weight="800" fill="currentColor">OFFICIAL</text>
                            <text x="60" y="70" text-anchor="middle" font-size="9" font-family="Outfit, sans-serif" font-weight="600" fill="currentColor"><?= date('d.m.Y', strtotime($item['created_at'])) ?></text>
                        </svg>
                    </div>
                </div>
            <?php endif; ?>
        </div>

        <?php if (count($versions) > 1): ?>
            <div class="versions-block">
                <h3><svg class="svg-icon" viewBox="0 0 24 24"><path d="M12 8c-2.21 0-4 1.79-4 4s1.79 4 4 4 4-1.79 4-4-1.79-4-4-4zm8.94 3A8.994 8.994 0 0 0 13 3.06V1h-2v2.06A8.994 8.994 0 0 0 3.06 11H1v2h2.06A8.994 8.994 0 0 0 11 20.94V23h2v-2.06A8.994 8.994 0 0 0 20.94 13H23v-2h-2.06zM12 19c-3.87 0-7-3.13-7-7s3.13-7 7-7 7 3.13 7 7-3.13 7-7 7z"/></svg>Історія версій</h3>
                <div class="versions-list">
                    <?php foreach ($versions as $v): ?>
                        <a href="?id=<?= $id ?>&v=<?= $v['version'] ?>" class="version-item <?= $currentVersion === (int)$v['version'] || (!$currentVersion && $v['version'] == max(array_column($versions,'version'))) ? 'active' : '' ?>">
                            <svg class="svg-icon" viewBox="0 0 24 24" style="width:1.1rem;height:1.1rem;"><path d="M14 2H6c-1.1 0-1.99.9-1.99 2L4 20c0 1.1.89 2 1.99 2H18c1.1 0 2-.9 2-2V8l-6-6z"/></svg>
                            <span>Версія <?= $v['version'] ?></span>
                            <span style="margin-left:auto; font-size:0.8rem; opacity:0.7; font-family:monospace;"><?= date('d.m.Y H:i', strtotime($v['created_at'])) ?></span>
                        </a>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endif; ?>
    </article>
</main>

<?php require 'includes/footer.php'; ?>
</body>
</html>