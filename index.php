<?php
require 'db.php';

// ==========================================
// ВИЗНАЧЕННЯ ФРАКЦІЇ КОРИСТУВАЧА
// ==========================================
$userAgencySlug = $_SESSION['agency_slug'] ?? null;
$userAgencyMeta = null;
$userAgencyLogo = null;

if ($userAgencySlug && isLoggedIn()) {
    $userAgencyMeta = agency_meta($userAgencySlug);
    $userAgencyLogo = $userAgencyMeta['seal'];
}

/* ============================================================
   ДІЇ ГУБЕРНАТОРА (створення / редагування / видалення / пін)
   ============================================================ */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isGovernor() && csrf_check($_POST['csrf'] ?? null)) {
    $action = $_POST['action'] ?? '';

    if ($action === 'create') {
        $title       = trim($_POST['title'] ?? '');
        $type        = $_POST['type'] ?? 'news';
        $category    = trim($_POST['category'] ?? '') ?: null;
        $description = trim($_POST['description'] ?? '');
        $file_path   = $_POST['uploaded_file_path'] ?? null;
        if ($file_path && !security_is_upload_reference((string)$file_path, ['jpg','jpeg','png','gif','webp','mp4','pdf','doc','docx'])) $file_path = null;
        $agency_slug = trim($_POST['agency_slug'] ?? '') ?: null;

        if (!$file_path && isset($_FILES['file']) && $_FILES['file']['error'] == 0) {
            try { $file_path = security_store_upload($_FILES['file'], ['jpg','jpeg','png','gif','webp','mp4','pdf','doc','docx'], 50 * 1024 * 1024, 'news'); }
            catch (RuntimeException $e) { $_SESSION['flash_msg'] = ['type'=>'error','text'=>$e->getMessage()]; }
        }

        if ($title !== '') {
            $stmt = $pdo->prepare("INSERT INTO news (title, content, type, category, description, file_path, author_id, agency_slug) VALUES (?,?,?,?,?,?,?,?)");
            $stmt->execute([$title, $description, $type, $category, $description, $file_path, $_SESSION['user_id'], $agency_slug]);
            $newId = (int)$pdo->lastInsertId();
            if ($file_path) {
                $pdo->prepare("INSERT INTO news_versions (news_id, file_path, version) VALUES (?,?,1)")->execute([$newId, $file_path]);
            }
            log_activity($pdo, $_SESSION['user_id'], 'created', $newId, $title);
        }
    }

    if ($action === 'update') {
        $id          = (int)$_POST['id'];
        $title       = trim($_POST['title'] ?? '');
        $type        = $_POST['type'] ?? 'news';
        $category    = trim($_POST['category'] ?? '') ?: null;
        $description = trim($_POST['description'] ?? '');
        $file_path   = $_POST['uploaded_file_path'] ?? null;
        $agency_slug = trim($_POST['agency_slug'] ?? '') ?: null;
        $newUploaded = false;

        $check = $pdo->prepare("SELECT file_path FROM news WHERE id = ? AND author_id = ?");
        $check->execute([$id, $_SESSION['user_id']]);
        $existing = $check->fetch();

        if ($file_path && !security_is_upload_reference((string)$file_path, ['jpg','jpeg','png','gif','webp','mp4','pdf','doc','docx'])) $file_path = null;
        if ($existing && $title !== '') {
            if (!$file_path) $file_path = $existing['file_path'];
            else $newUploaded = $file_path !== $existing['file_path'];

            if (!$newUploaded && isset($_FILES['file']) && $_FILES['file']['error'] == 0) {
                try { $file_path = security_store_upload($_FILES['file'], ['jpg','jpeg','png','gif','webp','mp4','pdf','doc','docx'], 50 * 1024 * 1024, 'news'); $newUploaded = true; }
                catch (RuntimeException $e) { $_SESSION['flash_msg'] = ['type'=>'error','text'=>$e->getMessage()]; }
            }

            $stmt = $pdo->prepare("UPDATE news SET title=?, content=?, type=?, category=?, description=?, file_path=?, agency_slug=? WHERE id=? AND author_id=?");
            $stmt->execute([$title, $description, $type, $category, $description, $file_path, $agency_slug, $id, $_SESSION['user_id']]);

            if ($newUploaded) {
                $maxV = $pdo->prepare("SELECT MAX(version) FROM news_versions WHERE news_id = ?");
                $maxV->execute([$id]); $next = ((int)$maxV->fetchColumn()) + 1;
                $pdo->prepare("INSERT INTO news_versions (news_id, file_path, version) VALUES (?,?,?)")->execute([$id, $file_path, $next]);
                log_activity($pdo, $_SESSION['user_id'], 'version', $id, $title);
            } else {
                log_activity($pdo, $_SESSION['user_id'], 'updated', $id, $title);
            }
        }
    }

    if ($action === 'delete') {
        $id = (int)$_POST['id'];
        $check = $pdo->prepare("SELECT title, file_path FROM news WHERE id = ? AND author_id = ?");
        $check->execute([$id, $_SESSION['user_id']]);
        $row = $check->fetch();
        if ($row) {
            if ($row['file_path'] && security_is_upload_reference($row['file_path'])) unlink($row['file_path']);
            try { $pdo->prepare("DELETE FROM news_versions WHERE news_id = ?")->execute([$id]); } catch (PDOException $e) {}
            try { $pdo->prepare("DELETE FROM read_marks WHERE news_id = ?")->execute([$id]); } catch (PDOException $e) {}
            $pdo->prepare("DELETE FROM news WHERE id = ? AND author_id = ?")->execute([$id, $_SESSION['user_id']]);
            log_activity($pdo, $_SESSION['user_id'], 'deleted', null, $row['title']);
        }
    }

    if ($action === 'pin' || $action === 'unpin') {
        $id  = (int)$_POST['id'];
        $val = $action === 'pin' ? 1 : 0;
        $check = $pdo->prepare("SELECT title FROM news WHERE id = ? AND author_id = ?");
        $check->execute([$id, $_SESSION['user_id']]);
        $row = $check->fetch();
        if ($row) {
            $pdo->prepare("UPDATE news SET is_pinned = ? WHERE id = ? AND author_id = ?")->execute([$val, $id, $_SESSION['user_id']]);
            log_activity($pdo, $_SESSION['user_id'], $action === 'pin' ? 'pinned' : 'unpinned', $id, $row['title']);
        }
    }

    header("Location: index.php"); exit;
}

/* ============================================================
   ФІЛЬТРИ
   ============================================================ */
$q            = trim($_GET['q'] ?? '');
$typeFilter   = $_GET['type'] ?? '';
$sort         = $_GET['sort'] ?? 'new';
$catFilter    = $_GET['cat'] ?? '';
$agencyFilter = $_GET['agency'] ?? '';

$sql    = "SELECT n.*, u.username FROM news n JOIN users u ON n.author_id = u.id WHERE 1=1";
$params = [];
if ($q !== '') {
    $sql .= " AND (n.title LIKE ? OR n.description LIKE ? OR n.content LIKE ?)";
    $like = '%' . $q . '%'; $params[] = $like; $params[] = $like; $params[] = $like;
}
if (in_array($typeFilter, ['news','document','video'])) { $sql .= " AND n.type = ?"; $params[] = $typeFilter; }
if ($catFilter !== '') { $sql .= " AND n.category = ?"; $params[] = $catFilter; }
if ($agencyFilter !== '') { $sql .= " AND n.agency_slug = ?"; $params[] = $agencyFilter; }
switch ($sort) {
    case 'old':   $sql .= " ORDER BY n.is_pinned DESC, n.created_at ASC"; break;
    case 'views': $sql .= " ORDER BY n.is_pinned DESC, n.views DESC, n.created_at DESC"; break;
    default:      $sql .= " ORDER BY n.is_pinned DESC, n.created_at DESC";
}
$stmt = $pdo->prepare($sql); $stmt->execute($params); $news = $stmt->fetchAll();

$readIds = [];
if (isLoggedIn()) {
    $rs = $pdo->prepare("SELECT news_id FROM read_marks WHERE user_id = ?");
    $rs->execute([$_SESSION['user_id']]);
    $readIds = array_column($rs->fetchAll(), 'news_id');
}

$categories = $pdo->query("SELECT DISTINCT category FROM news WHERE category IS NOT NULL AND category <> '' ORDER BY category")->fetchAll(PDO::FETCH_COLUMN);
$agencyList = $pdo->query("SELECT slug, title FROM decree_agencies WHERE is_active = 1 ORDER BY sort_order")->fetchAll();
$agencyMap  = [];
foreach ($agencyList as $ag) { $agencyMap[$ag['slug']] = $ag['title']; }

$totalNews  = (int)$pdo->query("SELECT COUNT(*) FROM news")->fetchColumn();
$totalLaws  = (int)$pdo->query("SELECT COUNT(*) FROM law_posts")->fetchColumn();
$totalUsers = (int)$pdo->query("SELECT COUNT(*) FROM users")->fetchColumn();
$totalPet   = (int)$pdo->query("SELECT COUNT(*) FROM petitions")->fetchColumn();

$pageTitle = 'Головна';
$active    = 'home';
require 'includes/header.php';
?>
<style>
    /* Динамічний фон-водяний знак для співробітників */
    body {
        position: relative;
        min-height: 100vh;
    }
    <?php if ($userAgencyLogo): ?>
    body::before {
        content: '';
        position: fixed;
        top: 50%;
        left: 50%;
        transform: translate(-50%, -50%);
        width: 70vw;
        height: 70vh;
        background-image: url('<?= htmlspecialchars($userAgencyLogo) ?>');
        background-size: contain;
        background-position: center;
        background-repeat: no-repeat;
        opacity: 0.03; /* Дуже прозорий, як на постановах */
        pointer-events: none;
        z-index: -1;
        filter: grayscale(100%) contrast(120%);
    }
    :root[data-theme="dark"] body::before {
        opacity: 0.05;
        filter: grayscale(100%) invert(100%) contrast(80%); /* Інверсія для темної теми */
    }
    @media (prefers-color-scheme: dark) {
        :root:not([data-theme="light"]) body::before {
            opacity: 0.05;
            filter: grayscale(100%) invert(100%) contrast(80%);
        }
    }
    <?php endif; ?>

    .nav-search input { padding-left: 2.6rem !important; background-color: var(--bg-surface) !important; }
    .nav-search .search-icon { left: 0.9rem !important; z-index: 10 !important; pointer-events: none !important; }
    .search-wrap input { padding-left: 2.6rem !important; }
    .search-wrap .search-icon { left: 0.9rem !important; z-index: 10 !important; pointer-events: none !important; }

    .upload-progress-wrap { display:none; margin-top:.5rem; background:var(--bg-surface); border-radius:var(--r-sm); overflow:hidden; height:8px; }
    .upload-progress-bar { height:100%; background:var(--accent-primary); width:0%; transition:width .2s; }
    .upload-status-text { font-size:.8rem; color:var(--accent-light); margin-top:.3rem; display:none; }
    .current-file-info { display:flex; align-items:center; gap:.5rem; padding:.6rem .8rem; background:var(--bg-surface); border:1px solid var(--border-light); border-radius:var(--r-sm); margin-bottom:.5rem; font-size:.85rem; color:var(--text-secondary); }
    .current-file-info .svg-icon { color:var(--accent-light); }
    .delete-icon-wrapper { width:56px; height:56px; border-radius:50%; background:var(--danger-soft); border:2px solid var(--danger-line); display:flex; align-items:center; justify-content:center; color:var(--danger-primary); margin:0 auto 1rem; }
    .delete-icon-wrapper .svg-icon { width:1.5rem; height:1.5rem; }
    .delete-title { font-size:1.25rem; margin-bottom:.4rem; text-align:center; }
    .delete-desc { color:var(--text-muted); font-size:.9rem; margin-bottom:1.2rem; text-align:center; }
    .modal-content-small { max-width:400px; }
    .modal-header-center { justify-content:center; border-bottom:none; padding-bottom:0; }
    .delete-actions { display:flex; gap:.6rem; }
    .delete-actions > * { flex:1; }

    .card-agency-badge {
        display:inline-flex; align-items:center; gap:.3rem;
        margin-top:.35rem;
        font-size:.7rem; font-weight:700;
        padding:.2rem .6rem; border-radius:50px;
        background:var(--accent-soft-2); color:var(--accent-light);
        border:1px solid var(--accent-soft-2);
        text-transform:uppercase; letter-spacing:.05em;
    }
    .card-agency-badge .svg-icon { width:.8rem; height:.8rem; }
</style>

<!-- HERO -->
<section class="hero">
    <div class="hero-inner">
        <span class="hero-eyebrow">Офіційний портал · San-Andreas</span>
        <h1>Прозора влада для кожного громадянина</h1>
        <p class="hero-lead">Офіційні новини, документи та відеозвернення. Подавайте петиції, читайте закони та слідкуйте за рішеннями уряду штату в одному місці.</p>
        <div class="hero-actions">
            <a href="petitions.php" class="btn">
                <svg class="svg-icon" viewBox="0 0 24 24"><path d="M20 2H4c-1.1 0-2 .9-2 2v18l4-4h14c1.1 0 2-.9 2-2V4c0-1.1-.9-2-2-2z"/></svg> Подати звернення
            </a>
            <a href="laws.php" class="btn btn-ghost">
                <svg class="svg-icon" viewBox="0 0 24 24"><path d="M14 2H6c-1.1 0-1.99.9-1.99 2L4 20c0 1.1.89 2 1.99 2H18c1.1 0 2-.9 2-2V8l-6-6z"/></svg> Довідник законів
            </a>
        </div>

        <div class="quick-links">
            <a href="index.php?type=news" class="quick-link">
                <svg class="svg-icon" viewBox="0 0 24 24"><path d="M20 2H4c-1.1 0-2 .9-2 2v18l4-4h14c1.1 0 2-.9 2-2V4c0-1.1-.9-2-2-2z"/></svg>
                <div><strong>Новини</strong><small><?= $totalNews ?> публікацій</small></div>
            </a>
            <a href="laws.php" class="quick-link">
                <svg class="svg-icon" viewBox="0 0 24 24"><path d="M14 2H6c-1.1 0-1.99.9-1.99 2L4 20c0 1.1.89 2 1.99 2H18c1.1 0 2-.9 2-2V8l-6-6z"/></svg>
                <div><strong>Закони</strong><small><?= $totalLaws ?> документів</small></div>
            </a>
            <a href="petitions.php" class="quick-link">
                <svg class="svg-icon" viewBox="0 0 24 24"><path d="M20 2H4c-1.1 0-2 .9-2 2v18l4-4h14c1.1 0 2-.9 2-2V4c0-1.1-.9-2-2-2z"/></svg>
                <div><strong>Звернення</strong><small><?= $totalPet ?> надіслано</small></div>
            </a>
        </div>

        <div class="stats-strip">
            <div class="stat-mini">
                <svg class="svg-icon" viewBox="0 0 24 24"><path d="M16 11c1.66 0 2.99-1.34 2.99-3S17.66 5 16 5c-1.66 0-3 1.34-3 3s1.34 3 3 3zm-8 0c1.66 0 2.99-1.34 2.99-3S9.66 5 8 5C6.34 5 5 6.34 5 8s1.34 3 3 3z"/></svg>
                <div><strong><?= $totalUsers ?></strong><small>Громадян</small></div>
            </div>
            <div class="stat-mini">
                <svg class="svg-icon" viewBox="0 0 24 24"><path d="M20 2H4c-1.1 0-2 .9-2 2v18l4-4h14c1.1 0 2-.9 2-2V4c0-1.1-.9-2-2-2z"/></svg>
                <div><strong><?= $totalNews ?></strong><small>Новин</small></div>
            </div>
            <div class="stat-mini">
                <svg class="svg-icon" viewBox="0 0 24 24"><path d="M14 2H6c-1.1 0-1.99.9-1.99 2L4 20c0 1.1.89 2 1.99 2H18c1.1 0 2-.9 2-2V8l-6-6z"/></svg>
                <div><strong><?= $totalLaws ?></strong><small>Законів</small></div>
            </div>
            <div class="stat-mini">
                <svg class="svg-icon" viewBox="0 0 24 24"><path d="M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zm1 15h-2v-6h2v6zm0-8h-2V7h2v2z"/></svg>
                <div><strong><?= $totalPet ?></strong><small>Звернень</small></div>
            </div>
        </div>
    </div>
</section>

<main class="container">
    <div class="page-header" style="display:flex;justify-content:space-between;align-items:flex-end;flex-wrap:wrap;gap:1rem;">
        <div>
            <h2 style="margin-bottom:.4rem;display:flex;align-items:center;gap:.6rem;">
                <svg class="svg-icon" style="width:1.4rem;height:1.4rem;color:var(--accent-primary);" viewBox="0 0 24 24"><path d="M3 13h8V3H3v10zm0 8h8v-6H3v6zm10 0h8V11h-8v10zm0-18v6h8V3h-8z"/></svg>
                Стрічка публікацій
            </h2>
            <p class="page-desc">Офіційні заяви, документи та відеозвернення влади.</p>
        </div>
        <?php if (isGovernor()): ?>
            <button class="btn-create" onclick="openModal('createModal')">
                <svg class="svg-icon" viewBox="0 0 24 24"><path d="M19 13h-6v6h-2v-6H5v-2h6V5h2v6h6v2z"/></svg> Створити новину
            </button>
        <?php endif; ?>
    </div>

    <form method="GET" class="filters-panel">
        <div class="filter-search-row">
            <div class="search-wrap">
                <svg class="svg-icon search-icon" viewBox="0 0 24 24" style="position:absolute; left:14px; z-index:10; pointer-events:none; color:var(--text-muted);"><path d="M15.5 14h-.79l-.28-.27a6.5 6.5 0 1 0-.7.7l.27.28v.79l5 4.99L20.49 19l-4.99-5zm-6 0A4.5 4.5 0 1 1 14 9.5 4.5 4.5 0 0 1 9.5 14z"/></svg>
                <input type="text" name="q" value="<?= htmlspecialchars($q) ?>" placeholder="Пошук по заголовку або тексту..." style="padding-left: 40px;">
            </div>
            <button type="submit" class="btn-search-submit">Знайти</button>
        </div>

        <div class="filter-controls-row">
            <div class="filter-tabs">
                <a href="?<?= http_build_query(array_filter(['q'=>$q,'sort'=>$sort,'cat'=>$catFilter,'agency'=>$agencyFilter])) ?>" class="filter-tab <?= $typeFilter===''?'active':'' ?>">
                    <svg class="svg-icon" viewBox="0 0 24 24"><path d="M3 13h8V3H3v10zm0 8h8v-6H3v6zm10 0h8V11h-8v10zm0-18v6h8V3h-8z"/></svg>Усі
                </a>
                <a href="?<?= http_build_query(array_filter(['q'=>$q,'sort'=>$sort,'cat'=>$catFilter,'agency'=>$agencyFilter,'type'=>'news'])) ?>" class="filter-tab <?= $typeFilter==='news'?'active':'' ?>">
                    <svg class="svg-icon" viewBox="0 0 24 24"><path d="M20 2H4c-1.1 0-2 .9-2 2v18l4-4h14c1.1 0 2-.9 2-2V4c0-1.1-.9-2-2-2z"/></svg>Новини
                </a>
                <a href="?<?= http_build_query(array_filter(['q'=>$q,'sort'=>$sort,'cat'=>$catFilter,'agency'=>$agencyFilter,'type'=>'document'])) ?>" class="filter-tab <?= $typeFilter==='document'?'active':'' ?>">
                    <svg class="svg-icon" viewBox="0 0 24 24"><path d="M14 2H6c-1.1 0-1.99.9-1.99 2L4 20c0 1.1.89 2 1.99 2H18c1.1 0 2-.9 2-2V8l-6-6z"/></svg>Документи
                </a>
                <a href="?<?= http_build_query(array_filter(['q'=>$q,'sort'=>$sort,'cat'=>$catFilter,'agency'=>$agencyFilter,'type'=>'video'])) ?>" class="filter-tab <?= $typeFilter==='video'?'active':'' ?>">
                    <svg class="svg-icon" viewBox="0 0 24 24"><path d="M17 10.5V7c0-.55-.45-1-1-1H4c-.55 0-1 .45-1 1v10c0 .55.45 1 1 1h12c.55 0 1-.45 1-1v-3.5l4 4v-11l-4 4z"/></svg>Відео
                </a>
            </div>
            <div class="filter-selects">
                <div class="custom-select" style="min-width:150px;">
                    <select name="sort" onchange="this.form.submit()">
                        <option value="new" <?= $sort==='new'?'selected':'' ?>>Спочатку нові</option>
                        <option value="old" <?= $sort==='old'?'selected':'' ?>>Спочатку старі</option>
                        <option value="views" <?= $sort==='views'?'selected':'' ?>>Популярні</option>
                    </select>
                    <svg class="svg-icon select-icon" viewBox="0 0 24 24"><path d="M7 10l5 5 5-5z"/></svg>
                </div>
                <?php if ($categories): ?>
                    <div class="custom-select" style="min-width:150px;">
                        <select name="cat" onchange="this.form.submit()">
                            <option value="">Всі категорії</option>
                            <?php foreach ($categories as $c): ?>
                                <option value="<?= htmlspecialchars($c) ?>" <?= $catFilter===$c?'selected':'' ?>><?= htmlspecialchars($c) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <svg class="svg-icon select-icon" viewBox="0 0 24 24"><path d="M7 10l5 5 5-5z"/></svg>
                    </div>
                <?php endif; ?>
                <?php if ($agencyList): ?>
                    <div class="custom-select" style="min-width:170px;">
                        <select name="agency" onchange="this.form.submit()">
                            <option value="">Всі відділи</option>
                            <?php foreach ($agencyList as $ag): ?>
                                <option value="<?= htmlspecialchars($ag['slug']) ?>" <?= $agencyFilter===$ag['slug']?'selected':'' ?>><?= htmlspecialchars($ag['title']) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <svg class="svg-icon select-icon" viewBox="0 0 24 24"><path d="M7 10l5 5 5-5z"/></svg>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </form>

    <div class="portal-grid">
        <?php if (empty($news)): ?>
            <div class="empty-news" style="grid-column:1/-1;text-align:center;padding:2.5rem;background:var(--bg-card);border:1px dashed var(--border-default);border-radius:var(--r-lg);">
                <svg class="svg-icon" style="width:2.5rem;height:2.5rem;color:var(--text-disabled);margin-bottom:.8rem;" viewBox="0 0 24 24"><path d="M19 3H5c-1.1 0-2 .9-2 2v14c0 1.1.9 2 2 2h14c1.1 0 2-.9 2-2V5c0-1.1-.9-2-2-2zm-5 14H7v-2h7v2zm3-4H7v-2h10v2zm0-4H7V7h10v2z"/></svg>
                <h3>Нічого не знайдено</h3>
                <p><?= $q !== '' ? 'За запитом «' . htmlspecialchars($q) . '» нічого немає.' : 'Наразі немає офіційних публікацій.' ?></p>
            </div>
        <?php else: foreach ($news as $item):
            $card_class = 'type-news';
            $icon_svg = '<path d="M20 2H4c-1.1 0-2 .9-2 2v18l4-4h14c1.1 0 2-.9 2-2V4c0-1.1-.9-2-2-2z"/>';
            if ($item['type'] == 'document') { $card_class = 'type-document'; $icon_svg = '<path d="M14 2H6c-1.1 0-1.99.9-1.99 2L4 20c0 1.1.89 2 1.99 2H18c1.1 0 2-.9 2-2V8l-6-6zm2 16H8v-2h8v2zm0-4H8v-2h8v2zm-3-5V3.5L18.5 9H13z"/>'; }
            if ($item['type'] == 'video')    { $card_class = 'type-video';    $icon_svg = '<path d="M17 10.5V7c0-.55-.45-1-1-1H4c-.55 0-1 .45-1 1v10c0 .55.45 1 1 1h12c.55 0 1-.45 1-1v-3.5l4 4v-11l-4 4z"/>'; }
            $isOwner = isGovernor() && (int)$item['author_id'] === (int)$_SESSION['user_id'];
            $isRead  = in_array($item['id'], $readIds);
            $agTitle = $item['agency_slug'] && isset($agencyMap[$item['agency_slug']]) ? $agencyMap[$item['agency_slug']] : null;
        ?>
            <div class="portal-card-wrapper">
                <a href="view.php?id=<?= $item['id'] ?>" class="portal-card <?= $card_class ?> <?= $isRead ? 'is-read' : '' ?> <?= $item['is_pinned'] ? 'is-pinned' : '' ?>">
                    <div class="card-top-badge">
                        <span class="card-label">
                            <?php if ($item['is_pinned']): ?>
                                <svg class="svg-icon" viewBox="0 0 24 24"><path d="M14 4v5h1v2h-1v9h-2v-9H11V9h1V4h2z"/></svg> Закріплено
                            <?php else: ?>
                                <svg class="svg-icon" viewBox="0 0 24 24"><?= $icon_svg ?></svg>
                                <?= $item['type'] === 'news' ? 'Новина' : ($item['type'] === 'document' ? 'Документ' : 'Відео') ?>
                            <?php endif; ?>
                        </span>
                        <?php if ($agTitle): ?>
                            <span class="card-agency-badge">
                                <svg class="svg-icon" viewBox="0 0 24 24"><path d="M12 1L3 5v6c0 5.55 3.84 10.74 9 12 5.16-1.26 9-6.45 9-12V5l-9-4z"/></svg>
                                <?= htmlspecialchars($agTitle) ?>
                            </span>
                        <?php endif; ?>
                    </div>
                    <div class="card-preview-new">
                        <?php if ($item['file_path'] && in_array(pathinfo($item['file_path'], PATHINFO_EXTENSION), ['jpg','jpeg','png','gif'])): ?>
                            <img src="<?= htmlspecialchars($item['file_path'], ENT_QUOTES, 'UTF-8') ?>" alt="Прев'ю">
                        <?php endif; ?>
                    </div>
                    <div class="card-info-new">
                        <h3><?= htmlspecialchars($item['title']) ?></h3>
                        <p><?= htmlspecialchars(mb_strimwidth($item['description'] ?? $item['content'], 0, 100, "...")) ?></p>
                        <div class="card-footer-new">
                            <span><svg class="svg-icon" viewBox="0 0 24 24"><path d="M12 12c2.21 0 4-1.79 4-4s-1.79-4-4-4-4 1.79-4 4 1.79 4 4 4z"/></svg><?= htmlspecialchars($item['username']) ?></span>
                            <span><svg class="svg-icon" viewBox="0 0 24 24"><path d="M11.99 2C6.47 2 2 6.48 2 12s4.47 10 9.99 10C17.52 22 22 17.52 22 12S17.52 2 11.99 2zM12 20c-4.42 0-8-3.58-8-8s3.58-8 8-8 8 3.58 8 8-3.58 8-8 8z"/></svg><?= date('d.m.Y', strtotime($item['created_at'])) ?></span>
                            <span><svg class="svg-icon" viewBox="0 0 24 24"><path d="M12 4.5C7 4.5 2.73 7.61 1 12c1.73 4.39 6 7.5 11 7.5s9.27-3.11 11-7.5c-1.73-4.39-6-7.5-11-7.5zM12 17a5 5 0 1 1 0-10 5 5 0 0 1 0 10z"/></svg><?= (int)$item['views'] ?></span>
                        </div>
                    </div>
                </a>
                <?php if ($isOwner): ?>
                    <div class="owner-actions">
                        <button type="button" class="owner-btn" title="<?= $item['is_pinned'] ? 'Відкріпити' : 'Закріпити' ?>" onclick="submitHidden(<?= $item['id'] ?>, '<?= $item['is_pinned'] ? 'unpin' : 'pin' ?>')">
                            <svg class="svg-icon" viewBox="0 0 24 24"><path d="M14 4v5h1v2h-1v9h-2v-9H11V9h1V4h2z"/></svg>
                        </button>
                        <button type="button" class="owner-btn edit-btn" title="Редагувати" onclick='openEditModal(<?= htmlspecialchars(json_encode([
                            'id'=>$item['id'],'title'=>$item['title'],'type'=>$item['type'],
                            'category'=>$item['category'],'description'=>$item['description'] ?? $item['content'],
                            'has_file'=>!empty($item['file_path']),'file_name'=>$item['file_path']?basename($item['file_path']):'',
                            'agency_slug'=>$item['agency_slug'] ?? ''
                        ]), ENT_QUOTES, 'UTF-8') ?>)'>
                            <svg class="svg-icon" viewBox="0 0 24 24"><path d="M3 17.25V21h3.75L17.81 9.94l-3.75-3.75L3 17.25zM20.71 7.04c.39-.39.39-1.02 0-1.41l-2.34-2.34c-.39-.39-1.02-.39-1.41 0l-1.83 1.83 3.75 3.75 1.83-1.83z"/></svg>
                        </button>
                        <button type="button" class="owner-btn delete-btn" title="Видалити" onclick="openDeleteModal(<?= $item['id'] ?>, <?= htmlspecialchars(json_encode($item['title']), ENT_QUOTES, 'UTF-8') ?>)">
                            <svg class="svg-icon" viewBox="0 0 24 24"><path d="M6 19c0 1.1.9 2 2 2h8c1.1 0 2-.9 2-2V7H6v12zM19 4h-3.5l-1-1h-5l-1 1H5v2h14V4z"/></svg>
                        </button>
                    </div>
                <?php endif; ?>
            </div>
        <?php endforeach; endif; ?>
    </div>
</main>

<?php require 'includes/footer.php'; ?>

<?php if (isGovernor()): ?>
<!-- МОДАЛКА СТВОРЕННЯ -->
<div id="createModal" class="modal-overlay">
    <div class="modal-content">
        <div class="modal-header">
            <h2><svg class="svg-icon" viewBox="0 0 24 24"><path d="M5 16L3 5l5.5 5L12 4l3.5 6L21 5l-2 11H5zm14 3c0 .6-.4 1-1 1H6c-.6 0-1-.4-1-1v-1h14v1z"/></svg>Нова публікація</h2>
            <button type="button" class="modal-close" onclick="closeModal('createModal')" aria-label="Закрити"><svg class="svg-icon" viewBox="0 0 24 24"><path d="M19 6.41L17.59 5 12 10.59 6.41 5 5 6.41 10.59 12 5 17.59 6.41 19 12 13.41 17.59 19 19 17.59 13.41 12z"/></svg></button>
        </div>
        <form method="POST" enctype="multipart/form-data" class="modal-form" id="createForm">
            <input type="hidden" name="action" value="create">
            <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
            <input type="hidden" name="uploaded_file_path" id="createUploadedFilePath" value="">
            <div class="input-group">
                <label>Тип публікації</label>
                <div class="select-wrapper">
                    <select name="type" id="typeSelect" onchange="toggleFileInput('typeSelect','fileUploadGroup')">
                        <option value="news">Звичайна новина / Заява</option>
                        <option value="document">Офіційний документ (PDF, DOC)</option>
                        <option value="video">Відеозвернення (MP4)</option>
                    </select>
                    <svg class="svg-icon select-icon" viewBox="0 0 24 24"><path d="M7 10l5 5 5-5z"/></svg>
                </div>
            </div>
            <div class="input-group">
                <label>Відділ (необов'язково)</label>
                <div class="select-wrapper">
                    <select name="agency_slug">
                        <option value="">— Загальнодержавна публікація —</option>
                        <?php foreach ($agencyList as $ag): ?>
                            <option value="<?= htmlspecialchars($ag['slug']) ?>"><?= htmlspecialchars($ag['title']) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <svg class="svg-icon select-icon" viewBox="0 0 24 24"><path d="M7 10l5 5 5-5z"/></svg>
                </div>
            </div>
            <div class="input-group">
                <label>Категорія (необов'язково)</label>
                <input type="text" name="category" placeholder="Наприклад: Укази, Бюджет, Безпека...">
            </div>
            <div class="input-group">
                <label>Заголовок</label>
                <input type="text" name="title" placeholder="Коротка назва (наприклад: Указ №42)" required>
            </div>
            <div class="input-group">
                <label>Опис / Текст</label>
                <textarea name="description" rows="4" placeholder="Детальний опис події або документу..." required></textarea>
            </div>
            <div class="input-group" id="fileUploadGroup" style="display:none;">
                <label>Завантажити файл</label>
                <div class="file-upload-wrapper">
                    <input type="file" id="fileInput" accept=".pdf,.doc,.docx,.mp4,.jpg,.png" class="file-input" onchange="handleFileSelect(this, 'create')">
                    <label for="fileInput" class="file-label">
                        <svg class="svg-icon" viewBox="0 0 24 24"><path d="M9 16h6v-6h4l-7-7-7 7h4zm-4 2h14v2H5z"/></svg>
                        <span id="create-file-name-display">Оберіть файл...</span>
                    </label>
                </div>
                <div class="upload-progress-wrap" id="createProgressWrap"><div class="upload-progress-bar" id="createProgressBar"></div></div>
                <div class="upload-status-text" id="createStatusText">Завантаження...</div>
            </div>
            <div class="modal-actions">
                <button type="button" class="btn-cancel" onclick="closeModal('createModal')">Скасувати</button>
                <button type="submit" class="btn-publish" id="createSubmitBtn"><svg class="svg-icon" viewBox="0 0 24 24"><path d="M2.01 21L23 12 2.01 3 2 10l15 2-15 2z"/></svg>Опублікувати</button>
            </div>
        </form>
    </div>
</div>

<!-- МОДАЛКА РЕДАГУВАННЯ -->
<div id="editModal" class="modal-overlay">
    <div class="modal-content">
        <div class="modal-header">
            <h2><svg class="svg-icon" viewBox="0 0 24 24"><path d="M3 17.25V21h3.75L17.81 9.94l-3.75-3.75L3 17.25zM20.71 7.04c.39-.39.39-1.02 0-1.41l-2.34-2.34c-.39-.39-1.02-.39-1.41 0l-1.83 1.83 3.75 3.75 1.83-1.83z"/></svg>Редагувати</h2>
            <button type="button" class="modal-close" onclick="closeModal('editModal')" aria-label="Закрити"><svg class="svg-icon" viewBox="0 0 24 24"><path d="M19 6.41L17.59 5 12 10.59 6.41 5 5 6.41 10.59 12 5 17.59 6.41 19 12 13.41 17.59 19 19 17.59 13.41 12z"/></svg></button>
        </div>
        <form method="POST" enctype="multipart/form-data" class="modal-form" id="editForm">
            <input type="hidden" name="action" value="update">
            <input type="hidden" name="id" id="editId">
            <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
            <input type="hidden" name="uploaded_file_path" id="editUploadedFilePath" value="">
            <div class="input-group">
                <label>Тип публікації</label>
                <div class="select-wrapper">
                    <select name="type" id="editType" onchange="toggleFileInput('editType','editFileUploadGroup')">
                        <option value="news">Звичайна новина / Заява</option>
                        <option value="document">Офіційний документ (PDF, DOC)</option>
                        <option value="video">Відеозвернення (MP4)</option>
                    </select>
                    <svg class="svg-icon select-icon" viewBox="0 0 24 24"><path d="M7 10l5 5 5-5z"/></svg>
                </div>
            </div>
            <div class="input-group">
                <label>Відділ</label>
                <div class="select-wrapper">
                    <select name="agency_slug" id="editAgency">
                        <option value="">— Загальнодержавна публікація —</option>
                        <?php foreach ($agencyList as $ag): ?>
                            <option value="<?= htmlspecialchars($ag['slug']) ?>"><?= htmlspecialchars($ag['title']) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <svg class="svg-icon select-icon" viewBox="0 0 24 24"><path d="M7 10l5 5 5-5z"/></svg>
                </div>
            </div>
            <div class="input-group">
                <label>Категорія</label>
                <input type="text" name="category" id="editCategory">
            </div>
            <div class="input-group">
                <label>Заголовок</label>
                <input type="text" name="title" id="editTitle" required>
            </div>
            <div class="input-group">
                <label>Опис / Текст</label>
                <textarea name="description" id="editDescription" rows="4" required></textarea>
            </div>
            <div class="input-group" id="editFileUploadGroup">
                <label>Файл</label>
                <div class="current-file-info" id="currentFileInfo" style="display:none;">
                    <svg class="svg-icon" viewBox="0 0 24 24"><path d="M14 2H6c-1.1 0-1.99.9-1.99 2L4 20c0 1.1.89 2 1.99 2H18c1.1 0 2-.9 2-2V8l-6-6z"/></svg>
                    <span id="currentFileName"></span>
                </div>
                <div class="file-upload-wrapper">
                    <input type="file" id="editFileInput" accept=".pdf,.doc,.docx,.mp4,.jpg,.png" class="file-input" onchange="handleFileSelect(this, 'edit')">
                    <label for="editFileInput" class="file-label">
                        <svg class="svg-icon" viewBox="0 0 24 24"><path d="M9 16h6v-6h4l-7-7-7 7h4zm-4 2h14v2H5z"/></svg>
                        <span id="edit-file-name-display">Замінити файл (необов'язково)</span>
                    </label>
                </div>
                <div class="upload-progress-wrap" id="editProgressWrap"><div class="upload-progress-bar" id="editProgressBar"></div></div>
                <div class="upload-status-text" id="editStatusText">Завантаження...</div>
            </div>
            <div class="modal-actions">
                <button type="button" class="btn-cancel" onclick="closeModal('editModal')">Скасувати</button>
                <button type="submit" class="btn-publish" id="editSubmitBtn"><svg class="svg-icon" viewBox="0 0 24 24"><path d="M9 16.17L4.83 12l-1.42 1.41L9 19 21 7l-1.41-1.41z"/></svg>Зберегти</button>
            </div>
        </form>
    </div>
</div>

<!-- МОДАЛКА ВИДАЛЕННЯ -->
<div id="deleteModal" class="modal-overlay">
    <div class="modal-content modal-content-small">
        <div class="modal-header modal-header-center">
            <div class="delete-icon-wrapper"><svg class="svg-icon" viewBox="0 0 24 24"><path d="M6 19c0 1.1.9 2 2 2h8c1.1 0 2-.9 2-2V7H6v12zM19 4h-3.5l-1-1h-5l-1 1H5v2h14V4z"/></svg></div>
        </div>
        <div class="delete-body">
            <h2 class="delete-title">Видалити публікацію?</h2>
            <p class="delete-desc">Ви впевнені, що хочете видалити <strong id="deleteItemTitle"></strong>? Цю дію неможливо скасувати.</p>
        </div>
        <form method="POST" class="delete-actions">
            <input type="hidden" name="action" value="delete">
            <input type="hidden" name="id" id="deleteId">
            <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
            <button type="button" class="btn-cancel" onclick="closeModal('deleteModal')">Скасувати</button>
            <button type="submit" class="btn-danger">Видалити</button>
        </form>
    </div>
</div>

<form method="POST" id="pinForm" style="display:none;">
    <input type="hidden" name="action" id="pinAction">
    <input type="hidden" name="id" id="pinId">
    <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
</form>

<script>
function openModal(id){document.getElementById(id).classList.add('active');document.body.style.overflow='hidden';}
function closeModal(id){document.getElementById(id).classList.remove('active');document.body.style.overflow='';}
['createModal','editModal','deleteModal'].forEach(id=>{document.getElementById(id)?.addEventListener('click',function(e){if(e.target===this)closeModal(id);});});
document.addEventListener('keydown',e=>{if(e.key==='Escape')['createModal','editModal','deleteModal'].forEach(id=>{const el=document.getElementById(id);if(el&&el.classList.contains('active'))closeModal(id);});});
function toggleFileInput(selectId,groupId){const t=document.getElementById(selectId).value;document.getElementById(groupId).style.display=(t==='document'||t==='video')?'block':'none';}
function openDeleteModal(id,title){document.getElementById('deleteId').value=id;document.getElementById('deleteItemTitle').textContent='«'+title+'»';openModal('deleteModal');}
function submitHidden(id,action){document.getElementById('pinId').value=id;document.getElementById('pinAction').value=action;document.getElementById('pinForm').submit();}
function openEditModal(data){
    document.getElementById('editId').value=data.id;
    document.getElementById('editTitle').value=data.title;
    document.getElementById('editType').value=data.type;
    document.getElementById('editCategory').value=data.category||'';
    document.getElementById('editDescription').value=data.description;
    document.getElementById('editUploadedFilePath').value='';
    const ag = document.getElementById('editAgency');
    if (ag) ag.value = data.agency_slug || '';
    const info=document.getElementById('currentFileInfo');
    if(data.has_file){info.style.display='flex';document.getElementById('currentFileName').textContent='Поточний файл: '+data.file_name;}
    else info.style.display='none';
    toggleFileInput('editType','editFileUploadGroup');
    openModal('editModal');
}
const MAX_FILE_SIZE = 500 * 1024 * 1024;
function handleFileSelect(input, mode) {
    if (!input.files || input.files.length === 0) return;
    const file = input.files[0];
    const progressWrap = document.getElementById(mode + 'ProgressWrap');
    const progressBar = document.getElementById(mode + 'ProgressBar');
    const statusText = document.getElementById(mode + 'StatusText');
    const submitBtn = document.getElementById(mode + 'SubmitBtn');
    const hiddenInput = document.getElementById(mode + 'UploadedFilePath');
    const nameDisplay = document.getElementById(mode + '-file-name-display');
    if (file.size > MAX_FILE_SIZE) {
        const sizeMB = (file.size / 1024 / 1024).toFixed(1);
        alert(`Файл занадто великий. Ваш файл: ${sizeMB} МБ. Максимум: 500 МБ.`);
        input.value = ''; if (nameDisplay) nameDisplay.textContent = 'Оберіть файл...'; return;
    }
    nameDisplay.textContent = file.name;
    progressWrap.style.display = 'block';
    statusText.style.display = 'block';
    statusText.textContent = 'Підготовка до завантаження...';
    statusText.style.color = 'var(--accent-light)';
    progressBar.style.width = '0%';
    progressBar.style.background = 'var(--accent-primary)';
    submitBtn.disabled = true; submitBtn.style.opacity = '0.5'; submitBtn.style.cursor = 'not-allowed';
    const formData = new FormData();
    formData.append('file', file); formData.append('mode', mode); formData.append('csrf', '<?= csrf_token() ?>');
    const xhr = new XMLHttpRequest();
    xhr.open('POST', 'upload_ajax.php', true);
    xhr.upload.onprogress = function(e) {
        if (e.lengthComputable) {
            const percent = (e.loaded / e.total) * 100;
            progressBar.style.width = percent + '%';
            statusText.textContent = `Завантаження: ${Math.round(percent)}% (${(e.loaded/1048576).toFixed(1)} / ${(e.total/1048576).toFixed(1)} МБ)`;
        }
    };
    xhr.onload = function() {
        if (xhr.status === 200) {
            try {
                const response = JSON.parse(xhr.responseText);
                if (response.success) {
                    statusText.textContent = '✓ Файл успішно завантажено!';
                    statusText.style.color = 'var(--success-primary)';
                    progressBar.style.background = 'var(--success-primary)';
                    hiddenInput.value = response.file_path;
                    submitBtn.disabled = false; submitBtn.style.opacity = '1'; submitBtn.style.cursor = 'pointer';
                } else { alert('Помилка: ' + response.error); resetUpload(mode); }
            } catch (e) { alert('Помилка обробки відповіді сервера.'); resetUpload(mode); }
        } else { alert('Помилка сервера: ' + xhr.status); resetUpload(mode); }
    };
    xhr.onerror = function() { alert('Помилка мережі при завантаженні файлу.'); resetUpload(mode); };
    xhr.send(formData);
}
function resetUpload(mode) {
    document.getElementById(mode + 'ProgressWrap').style.display = 'none';
    document.getElementById(mode + 'StatusText').style.display = 'none';
    document.getElementById(mode + 'ProgressBar').style.width = '0%';
    document.getElementById(mode + 'ProgressBar').style.background = 'var(--accent-primary)';
    const sb = document.getElementById(mode + 'SubmitBtn');
    sb.disabled = false; sb.style.opacity = '1'; sb.style.cursor = 'pointer';
    document.getElementById(mode + 'UploadedFilePath').value = '';
    const fi = document.getElementById(mode + 'FileInput'); if (fi) fi.value = '';
    const nd = document.getElementById(mode + '-file-name-display'); if (nd) nd.textContent = 'Оберіть файл...';
}
</script>
<?php endif; ?>
</body>
</html>
