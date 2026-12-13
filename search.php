<?php
require 'db.php';

$q           = trim($_GET['q'] ?? '');
$kind        = $_GET['kind'] ?? '';
$authorQ     = trim($_GET['author'] ?? '');
$dateFrom    = $_GET['from'] ?? '';
$dateTo      = $_GET['to'] ?? '';
$classification = $_GET['class'] ?? '';
$page        = max(1, (int)($_GET['page'] ?? 1));
$perPage     = 20;
$exportCsv   = isset($_GET['export']) && $_GET['export'] === 'csv';

$kindsAllowed = ['news','law','decree','petition','case','user'];
$results = [];
$total = 0;

if ($q !== '' && mb_strlen($q) >= 2) {
    $like = '%' . $q . '%';
    $queries = [];
    $params  = [];

    if ($kind === '' || $kind === 'news') {
        $sql = "SELECT 'news' AS kind, n.id, n.title, SUBSTRING(COALESCE(n.description, n.content), 1, 200) AS snippet, n.created_at, u.username AS author, 0 AS extra FROM news n JOIN users u ON n.author_id = u.id WHERE (n.title LIKE ? OR n.description LIKE ? OR n.content LIKE ?)";
        $queries[] = $sql;
        $params[] = $like; $params[] = $like; $params[] = $like;
    }
    if ($kind === '' || $kind === 'law') {
        $sql = "SELECT 'law' AS kind, l.id, l.title, SUBSTRING(l.content, 1, 200) AS snippet, l.created_at, '' AS author, 0 AS extra FROM law_posts l WHERE (l.title LIKE ? OR l.content LIKE ?)";
        $queries[] = $sql;
        $params[] = $like; $params[] = $like;
    }
    if ($kind === '' || $kind === 'decree') {
        $sql = "SELECT 'decree' AS kind, d.id, d.title, SUBSTRING(d.body, 1, 200) AS snippet, d.created_at, u.username AS author, 0 AS extra FROM decrees d JOIN users u ON d.author_id = u.id WHERE (d.title LIKE ? OR d.body LIKE ?) AND d.classification IN ('public'";
        $paramsDec = [$like, $like];
        if (isGovernor() || canViewCases()) { $sql .= ",'internal'"; }
        if (isGovernor()) { $sql .= ",'secret'"; }
        $sql .= ")";
        if (in_array($classification, ['public','internal','secret'], true)) {
            $sql .= " AND d.classification = ?";
            $paramsDec[] = $classification;
        }
        $queries[] = $sql;
        $params = array_merge($params, $paramsDec);
    }
    if ($kind === '' || $kind === 'petition') {
        $myId = isLoggedIn() ? (int)$_SESSION['user_id'] : 0;
        $sql = "SELECT 'petition' AS kind, p.id, p.subject AS title, SUBSTRING(p.body, 1, 200) AS snippet, p.created_at, u.username AS author, 0 AS extra FROM petitions p JOIN users u ON p.user_id = u.id WHERE (p.subject LIKE ? OR p.body LIKE ?) AND (p.is_public = 1 OR p.user_id = ?)";
        $queries[] = $sql;
        $params[] = $like; $params[] = $like; $params[] = $myId;
    }
    if (($kind === '' || $kind === 'case') && canViewCases()) {
        $sql = "SELECT 'case' AS kind, c.id, CONCAT(c.case_number, ' — ', c.subject_name) AS title, SUBSTRING(c.fabula, 1, 200) AS snippet, c.created_at, u.username AS author, 0 AS extra FROM criminal_cases c JOIN users u ON c.author_id = u.id WHERE (c.case_number LIKE ? OR c.subject_name LIKE ? OR c.object_name LIKE ?)";
        $queries[] = $sql;
        $params[] = $like; $params[] = $like; $params[] = $like;
    }

    if (!empty($queries)) {
        $unionSql = implode(" UNION ALL ", $queries);

        if ($authorQ !== '') {
            $unionSql = "SELECT * FROM ($unionSql) u WHERE author LIKE ?";
            $params[] = '%' . $authorQ . '%';
        }
        if ($dateFrom !== '') {
            $unionSql = "SELECT * FROM ($unionSql) u WHERE created_at >= ?";
            $params[] = $dateFrom . ' 00:00:00';
        }
        if ($dateTo !== '') {
            $unionSql = "SELECT * FROM ($unionSql) u WHERE created_at <= ?";
            $params[] = $dateTo . ' 23:59:59';
        }

        try {
            $countStmt = $pdo->prepare("SELECT COUNT(*) FROM ($unionSql) c");
            $countStmt->execute($params);
            $total = (int)$countStmt->fetchColumn();
        } catch (PDOException $e) { $total = 0; }

        if ($exportCsv && $total > 0) {
            $stmt = $pdo->prepare("SELECT * FROM ($unionSql) u ORDER BY created_at DESC");
            $stmt->execute($params);
            $rows = $stmt->fetchAll();

            header('Content-Type: text/csv; charset=utf-8');
            header('Content-Disposition: attachment; filename="search_' . date('Y-m-d_H-i') . '.csv"');
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Тип', 'ID', 'Назва', 'Автор', 'Дата', 'Фрагмент']);
            foreach ($rows as $r) {
                fputcsv($out, [$r['kind'], $r['id'], $r['title'], $r['author'], $r['created_at'], $r['snippet']]);
            }
            fclose($out);
            exit;
        }

        $offset = ($page - 1) * $perPage;
        try {
            $stmt = $pdo->prepare("SELECT * FROM ($unionSql) u ORDER BY created_at DESC LIMIT $perPage OFFSET $offset");
            $stmt->execute($params);
            $results = $stmt->fetchAll();
        } catch (PDOException $e) { $results = []; }
    }
}

$pages = max(1, (int)ceil($total / $perPage));

$links = [
    'news'     => 'view.php?id=',
    'law'      => 'law_view.php?id=',
    'decree'   => 'decree_view.php?id=',
    'petition' => 'petition_view.php?id=',
    'case'     => 'case_view.php?id=',
];
$kindLabels = [
    'news'     => 'Новина',
    'law'      => 'Закон',
    'decree'   => 'Постанова',
    'petition' => 'Звернення',
    'case'     => 'Справа',
];

$pageTitle = $q !== '' ? "Пошук: $q" : 'Пошук';
$active = '';
require 'includes/header.php';
?>

<style>
    /* ================= СТОРІНКА ================= */
    .search-page { max-width: 1100px; margin: 3rem auto; padding: 0 1.5rem; }
    
    /* ================= ШАПКА ================= */
    .search-header { margin-bottom: 2rem; text-align: center; }
    .search-header h1 { 
        display: inline-flex; align-items: center; gap: 0.8rem; 
        font-family: var(--font-heading); font-size: 2.2rem; font-weight: 700; 
        color: var(--text-main); margin: 0 0 0.5rem; 
    }
    .search-header h1 svg { width: 32px; height: 32px; color: var(--accent-primary); stroke-width: 2; }
    .search-header p { color: var(--text-muted); font-size: 1rem; margin: 0; }
    .search-header p strong { color: var(--text-main); font-weight: 600; background: var(--bg-surface); padding: 0.1rem 0.5rem; border-radius: 4px; }

    /* ================= ПАНЕЛЬ ФІЛЬТРІВ ================= */
    .filter-panel { 
        background: var(--bg-card); border: 1px solid var(--border-light); 
        border-radius: var(--r-lg); padding: 1.5rem; margin-bottom: 2.5rem; 
        box-shadow: var(--shadow-sm); 
    }
    .filter-grid { 
        display: grid; grid-template-columns: 1fr 1fr; gap: 1rem; margin-bottom: 1rem; 
    }
    @media (max-width: 768px) { .filter-grid { grid-template-columns: 1fr; } }

    .input-wrapper { position: relative; display: flex; flex-direction: column; gap: 0.4rem; }
    .input-wrapper label { font-size: 0.8rem; font-weight: 600; color: var(--text-muted); text-transform: uppercase; letter-spacing: 0.5px; }
    
    .search-input-group { position: relative; display: flex; align-items: center; }
    .search-input-group svg { position: absolute; left: 1rem; color: var(--text-muted); width: 18px; height: 18px; pointer-events: none; }
    .search-input-group input { 
        width: 100%; padding: 0.8rem 1rem 0.8rem 2.8rem; 
        background: var(--bg-input); border: 1px solid var(--border-default); 
        border-radius: var(--r-sm); color: var(--text-main); font-family: inherit; font-size: 0.95rem; transition: all 0.2s;
    }
    .search-input-group input:focus { border-color: var(--accent-primary); outline: none; box-shadow: 0 0 0 3px var(--accent-ring); }

    .filter-row-bottom { display: flex; gap: 1rem; align-items: flex-end; flex-wrap: wrap; }
    .filter-row-bottom > * { flex: 1; min-width: 150px; }

    .filter-panel select, .filter-panel input[type="date"], .filter-panel input[type="text"] {
        width: 100%; padding: 0.7rem 1rem; background: var(--bg-input); 
        border: 1px solid var(--border-default); border-radius: var(--r-sm); 
        color: var(--text-main); font-family: inherit; font-size: 0.9rem; 
    }
    .filter-panel select:focus, .filter-panel input:focus { border-color: var(--accent-primary); outline: none; }

    .filter-actions { display: flex; gap: 0.8rem; margin-top: 1.5rem; padding-top: 1.5rem; border-top: 1px solid var(--border-light); }
    .btn-search { 
        padding: 0.8rem 2rem; background: var(--accent-primary); color: #fff; 
        border: none; border-radius: var(--r-sm); font-weight: 600; font-size: 0.95rem; 
        cursor: pointer; transition: 0.2s; display: inline-flex; align-items: center; gap: 0.5rem; 
    }
    .btn-search:hover { background: var(--accent-hover); transform: translateY(-1px); box-shadow: 0 4px 12px rgba(65,105,225,0.3); }
    
    .btn-export { 
        padding: 0.8rem 1.5rem; background: var(--bg-surface); color: var(--text-main); 
        border: 1px solid var(--border-default); border-radius: var(--r-sm); 
        font-weight: 600; font-size: 0.95rem; cursor: pointer; transition: 0.2s; 
        text-decoration: none; display: inline-flex; align-items: center; gap: 0.5rem; 
    }
    .btn-export:hover { background: var(--bg-card); border-color: var(--border-hover); text-decoration: none; color: var(--text-main); }

    /* ================= РЕЗУЛЬТАТИ ================= */
    .results-list { display: flex; flex-direction: column; gap: 1rem; }

    .result-card {
        display: flex; gap: 1.5rem; padding: 1.5rem;
        background: var(--bg-card); border: 1px solid var(--border-light);
        border-radius: var(--r-md); text-decoration: none; color: inherit;
        transition: all 0.25s ease; box-shadow: var(--shadow-sm);
        position: relative; overflow: hidden;
    }
    .result-card:hover { 
        transform: translateX(4px); box-shadow: var(--shadow-md); 
        border-color: var(--border-hover); text-decoration: none; 
    }

    /* Кольорова смужка для типів */
    .result-card::before { content: ''; position: absolute; top: 0; left: 0; bottom: 0; width: 4px; }
    .result-card.type-news::before { background: var(--accent-primary); }
    .result-card.type-law::before { background: #8b5cf6; }
    .result-card.type-decree::before { background: #3b82f6; }
    .result-card.type-petition::before { background: #10b981; }
    .result-card.type-case::before { background: #f59e0b; }

    .result-icon {
        width: 48px; height: 48px; border-radius: 10px;
        display: flex; align-items: center; justify-content: center;
        flex-shrink: 0; background: var(--bg-surface);
    }
    .result-icon svg { width: 24px; height: 24px; stroke-width: 1.5; }
    .type-news .result-icon { color: var(--accent-primary); }
    .type-law .result-icon { color: #8b5cf6; }
    .type-decree .result-icon { color: #3b82f6; }
    .type-petition .result-icon { color: #10b981; }
    .type-case .result-icon { color: #f59e0b; }

    .result-body { flex: 1; min-width: 0; }
    .result-type { 
        display: inline-block; font-size: 0.7rem; font-weight: 700; 
        text-transform: uppercase; letter-spacing: 0.5px; padding: 0.2rem 0.6rem; 
        border-radius: 4px; margin-bottom: 0.5rem; 
    }
    .type-news .result-type { background: var(--accent-soft-2); color: var(--accent-light); }
    .type-law .result-type { background: rgba(139,92,246,0.15); color: #8b5cf6; }
    .type-decree .result-type { background: rgba(59,130,246,0.15); color: #3b82f6; }
    .type-petition .result-type { background: rgba(16,185,129,0.15); color: #10b981; }
    .type-case .result-type { background: rgba(245,158,11,0.15); color: #f59e0b; }

    .result-title { 
        font-family: var(--font-heading); font-size: 1.2rem; font-weight: 600; 
        color: var(--text-main); margin: 0 0 0.4rem; line-height: 1.3; 
    }
    .result-snippet { 
        font-size: 0.85rem; color: var(--text-secondary); line-height: 1.5; 
        margin-bottom: 0.8rem; display: -webkit-box; -webkit-line-clamp: 2; 
        -webkit-box-orient: vertical; overflow: hidden; 
    }
    .result-meta { 
        display: flex; align-items: center; gap: 1.5rem; 
        font-size: 0.75rem; color: var(--text-muted); font-family: var(--font-mono); 
    }
    .result-meta span { display: flex; align-items: center; gap: 0.3rem; }
    .result-meta svg { width: 12px; height: 12px; stroke-width: 2; opacity: 0.7; }

    /* ================= ПОРОЖНІЙ СТАН ================= */
    .empty-state { 
        text-align: center; padding: 5rem 2rem; background: var(--bg-card); 
        border: 2px dashed var(--border-light); border-radius: var(--r-lg); 
        display: flex; flex-direction: column; align-items: center; 
    }
    .empty-icon { 
        width: 80px; height: 80px; background: var(--bg-surface); border-radius: 50%; 
        display: flex; align-items: center; justify-content: center; 
        margin-bottom: 1.5rem; color: var(--text-muted); 
    }
    .empty-icon svg { width: 36px; height: 36px; stroke-width: 1.5; }
    .empty-state h3 { font-family: var(--font-heading); font-size: 1.5rem; color: var(--text-main); margin: 0 0 0.5rem; }
    .empty-state p { color: var(--text-muted); font-size: 0.95rem; max-width: 400px; margin: 0 0 2rem; line-height: 1.5; }

    /* ================= ПАГІНАЦІЯ ================= */
    .pagination { display: flex; justify-content: center; gap: 0.5rem; margin-top: 2.5rem; }
    .pagination a, .pagination span { 
        display: inline-flex; align-items: center; justify-content: center; 
        min-width: 36px; height: 36px; padding: 0 0.8rem; border-radius: var(--r-sm); 
        background: var(--bg-card); border: 1px solid var(--border-light); 
        color: var(--text-secondary); text-decoration: none; font-size: 0.85rem; font-weight: 500; 
        transition: 0.2s; 
    }
    .pagination a:hover { border-color: var(--border-hover); color: var(--text-main); text-decoration: none; }
    .pagination .current { background: var(--accent-primary); color: #fff; border-color: var(--accent-primary); }
</style>

<main class="search-page">
    <div class="search-header">
        <h1>
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round">
                <circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/>
            </svg>
            Розширений пошук
        </h1>
        <?php if ($q !== ''): ?>
            <p>За запитом <strong>«<?= htmlspecialchars($q) ?>»</strong> знайдено <strong><?= $total ?></strong> результатів.</p>
        <?php else: ?>
            <p>Введіть запит для пошуку по всьому порталу.</p>
        <?php endif; ?>
    </div>

    <form method="GET" class="filter-panel">
        <div class="filter-grid">
            <div class="input-wrapper">
                <label>Пошуковий запит</label>
                <div class="search-input-group">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/></svg>
                    <input type="search" name="q" value="<?= htmlspecialchars($q) ?>" placeholder="Що шукаємо?" autofocus>
                </div>
            </div>
            <div class="input-wrapper">
                <label>Тип документу</label>
                <select name="kind">
                    <option value="">Всі типи</option>
                    <?php foreach ($kindsAllowed as $k): ?>
                        <option value="<?= $k ?>" <?= $kind === $k ? 'selected' : '' ?>><?= $kindLabels[$k] ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>

        <div class="filter-row-bottom">
            <div class="input-wrapper">
                <label>Автор</label>
                <input type="text" name="author" value="<?= htmlspecialchars($authorQ) ?>" placeholder="Ім'я користувача">
            </div>
            <div class="input-wrapper">
                <label>Від дати</label>
                <input type="date" name="from" value="<?= htmlspecialchars($dateFrom) ?>">
            </div>
            <div class="input-wrapper">
                <label>До дати</label>
                <input type="date" name="to" value="<?= htmlspecialchars($dateTo) ?>">
            </div>
            <div class="input-wrapper">
                <label>Гриф</label>
                <select name="class">
                    <option value="">Будь-який гриф</option>
                    <option value="public" <?= $classification === 'public' ? 'selected' : '' ?>>Публічний</option>
                    <option value="internal" <?= $classification === 'internal' ? 'selected' : '' ?>>ДСК</option>
                    <option value="secret" <?= $classification === 'secret' ? 'selected' : '' ?>>Таємно</option>
                </select>
            </div>
        </div>

        <div class="filter-actions">
            <button type="submit" class="btn-search">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/></svg>
                Знайти
            </button>
            <?php if ($q !== '' && $total > 0): ?>
                <a href="?<?= htmlspecialchars(http_build_query(array_merge($_GET, ['export' => 'csv']))) ?>" class="btn-export">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
                    Експорт CSV
                </a>
            <?php endif; ?>
        </div>
    </form>

    <?php if ($q === '' || $total === 0): ?>
        <div class="empty-state">
            <div class="empty-icon">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round">
                    <circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/>
                </svg>
            </div>
            <h3><?= $q === '' ? 'Почніть пошук' : 'Нічого не знайдено' ?></h3>
            <p><?= $q === '' ? 'Введіть ключові слова у полі вище, щоб знайти новини, закони, справи та інше.' : 'За вашим запитом нічого не знайдено. Спробуйте змінити фільтри або введіть інший запит.' ?></p>
        </div>
    <?php else: ?>
        <div class="results-list">
            <?php foreach ($results as $r): 
                $k = htmlspecialchars($r['kind']);
                $link = ($links[$r['kind']] ?? '#') . (int)$r['id'];
                
                $iconPath = match($r['kind']) {
                    'news' => '<path d="M20 2H4c-1.1 0-2 .9-2 2v18l4-4h14c1.1 0 2-.9 2-2V4c0-1.1-.9-2-2-2z"/>',
                    'law' => '<path d="M12 7v14"/><path d="M3 18a1 1 0 0 1-1-1V4a1 1 0 0 1 1-1h5a4 4 0 0 1 4 4 4 4 0 0 1 4-4h5a1 1 0 0 1 1 1v13a1 1 0 0 1-1 1h-6a3 3 0 0 0-3 3 3 3 0 0 0-3-3z"/>',
                    'decree' => '<path d="M8 3h10a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H8"/><path d="M8 21H6a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h2"/><path d="M12 7h6M12 11h6M12 15h6"/>',
                    'petition' => '<path d="M3.85 8.62a4 4 0 0 1 4.78-4.77 4 4 0 0 1 6.74 0 4 4 0 0 1 4.78 4.78 4 4 0 0 1 0 6.74 4 4 0 0 1-4.77 4.78 4 4 0 0 1-6.75 0 4 4 0 0 1-4.78-4.77 4 4 0 0 1 0-6.76Z"/><path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3"/><line x1="12" y1="17" x2="12.01" y2="17"/>',
                    'case' => '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/>',
                    default => '<circle cx="12" cy="12" r="10"/>'
                };
            ?>
                <a href="<?= htmlspecialchars($link) ?>" class="result-card type-<?= $k ?>">
                    <div class="result-icon">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><?= $iconPath ?></svg>
                    </div>
                    <div class="result-body">
                        <span class="result-type"><?= $kindLabels[$r['kind']] ?? $r['kind'] ?></span>
                        <h3 class="result-title"><?= htmlspecialchars($r['title']) ?></h3>
                        <div class="result-snippet"><?= htmlspecialchars($r['snippet']) ?></div>
                        <div class="result-meta">
                            <?php if (!empty($r['author'])): ?>
                                <span>
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"><circle cx="12" cy="8" r="4"/><path d="M4 21c0-4 4-6 8-6s8 2 8 6"/></svg>
                                    <?= htmlspecialchars($r['author']) ?>
                                </span>
                            <?php endif; ?>
                            <span>
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"><rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
                                <?= date('d.m.Y H:i', strtotime($r['created_at'])) ?>
                            </span>
                        </div>
                    </div>
                </a>
            <?php endforeach; ?>
        </div>

        <?php if ($pages > 1): ?>
            <nav class="pagination">
                <?php
                $baseParams = $_GET;
                for ($i = 1; $i <= $pages; $i++):
                    if ($i === $page): ?>
                        <span class="current"><?= $i ?></span>
                    <?php elseif ($i <= 2 || $i > $pages - 2 || abs($i - $page) <= 1):
                        $baseParams['page'] = $i; ?>
                        <a href="?<?= htmlspecialchars(http_build_query($baseParams)) ?>"><?= $i ?></a>
                    <?php elseif ($i === 3 || $i === $pages - 2): ?>
                        <span>…</span>
                    <?php endif;
                endfor; ?>
            </nav>
        <?php endif; ?>
    <?php endif; ?>
</main>

<?php require 'includes/footer.php'; ?>
</body>
</html>