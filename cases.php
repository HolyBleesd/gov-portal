<?php
require 'db.php';
require_once __DIR__ . '/includes/court_docket.php';
require_once __DIR__ . '/includes/criminal_case_workflow.php';
ensureCriminalCaseWorkflowSchema($pdo);

$canAccess = canPostDecree($pdo, 'prosecutor') || canPostDecree($pdo, 'fib') || canPostDecree($pdo, 'court') 
          || canPostDecree($pdo, 'usss') || canPostDecree($pdo, 'lscsd') || canPostDecree($pdo, 'lspd') || isGovernor();
if (!$canAccess) { court_render_access_page('Немає доступу до справ', 'Вашій ролі не надано дозволу на перегляд кримінальних справ.', 403, 'index.php', 'На головну'); }

// ==========================================
// ФІЛЬТРИ ТА СПИСОК
// ==========================================
$filterStatus = $_GET['status'] ?? 'active';
$searchQ = trim($_GET['q'] ?? '');

$sql = "SELECT c.*, u.username, d.docket_no AS petition_no FROM criminal_cases c JOIN users u ON c.author_id = u.id LEFT JOIN court_dockets d ON d.id=c.court_docket_id WHERE 1=1";
$params = [];

if ($filterStatus === 'active') {
    $sql .= " AND c.status != 'closed'";
} elseif ($filterStatus === 'closed') {
    $sql .= " AND c.status = 'closed'";
}

if ($searchQ !== '') {
    $sql .= " AND (c.case_number LIKE ? OR c.subject_name LIKE ? OR c.object_name LIKE ?)";
    $like = '%' . $searchQ . '%';
    $params[] = $like; $params[] = $like; $params[] = $like;
}

$sql .= " ORDER BY c.created_at DESC";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$cases = $stmt->fetchAll();

$pageTitle = 'Кримінальні справи';
$active = 'cases';
require 'includes/header.php';
?>

<style>
    /* ================= ЗАГАЛЬНІ СТИЛІ СТОРІНКИ ================= */
    .page-wrapper {
        max-width: 1200px;
        margin: 3rem auto;
        padding: 0 1.5rem;
        font-family: var(--font-main);
    }
    body .page-wrapper { width:100%; max-width:none; margin:0; padding:clamp(16px,2vw,30px); box-sizing:border-box; }

    /* ================= ШАПКА ================= */
    .page-header {
        display: flex;
        justify-content: space-between;
        align-items: flex-end;
        flex-wrap: wrap;
        gap: 1.5rem;
        margin-bottom: 2.5rem;
        padding-bottom: 1.5rem;
        border-bottom: 1px solid var(--border-light);
    }
    .page-header-left h1 {
        display: flex;
        align-items: center;
        gap: 0.8rem;
        font-family: var(--font-heading);
        font-size: 2.4rem;
        font-weight: 700;
        color: var(--text-main);
        margin: 0 0 0.5rem;
        letter-spacing: -0.5px;
    }
    .page-header-left h1 svg {
        width: 36px;
        height: 36px;
        color: var(--accent-primary);
        stroke-width: 1.75;
    }
    .page-header-left p {
        color: var(--text-muted);
        font-size: 1rem;
        margin: 0;
    }
    .page-header-actions {
        display: flex;
        gap: 0.8rem;
        align-items: center;
        flex-wrap: wrap;
    }

    /* Кнопки */
    .btn-archive {
        display: inline-flex;
        align-items: center;
        gap: 0.5rem;
        background: var(--bg-surface);
        color: var(--text-secondary);
        padding: 0.7rem 1.4rem;
        border-radius: var(--r-sm);
        font-weight: 600;
        font-size: 0.9rem;
        text-decoration: none;
        transition: all 0.2s;
        border: 1px solid var(--border-default);
    }
    .btn-archive:hover {
        background: var(--bg-card);
        border-color: var(--border-hover);
        color: var(--text-main);
        text-decoration: none;
        transform: translateY(-2px);
    }
    
    .btn-start-case {
        display: inline-flex;
        align-items: center;
        gap: 0.6rem;
        background: linear-gradient(135deg, var(--accent-primary), #2563eb);
        color: #fff;
        padding: 0.7rem 1.6rem;
        border-radius: var(--r-sm);
        font-weight: 600;
        font-size: 0.9rem;
        text-decoration: none;
        transition: all 0.3s;
        border: none;
        box-shadow: 0 4px 15px rgba(65, 105, 225, 0.3);
    }
    .btn-start-case:hover {
        transform: translateY(-2px);
        box-shadow: 0 8px 25px rgba(65, 105, 225, 0.5);
        color: #fff;
        text-decoration: none;
    }

    /* ================= ПАНЕЛЬ ФІЛЬТРІВ ================= */
    .filters-panel {
        display: flex;
        justify-content: space-between;
        align-items: center;
        flex-wrap: wrap;
        gap: 1rem;
        margin-bottom: 2rem;
        background: var(--bg-card);
        padding: 0.8rem 1.2rem;
        border-radius: var(--r-md);
        border: 1px solid var(--border-light);
        box-shadow: var(--shadow-sm);
    }

    .status-tabs {
        display: flex;
        gap: 0.4rem;
        background: var(--bg-base);
        padding: 0.3rem;
        border-radius: var(--r-sm);
        border: 1px solid var(--border-light);
    }
    .status-tab {
        padding: 0.5rem 1.2rem;
        border-radius: 6px;
        font-size: 0.85rem;
        font-weight: 600;
        text-decoration: none;
        color: var(--text-muted);
        transition: all 0.2s;
    }
    .status-tab:hover {
        color: var(--text-main);
        text-decoration: none;
    }
    .status-tab.active {
        background: var(--bg-card);
        color: var(--accent-primary);
        box-shadow: 0 1px 3px rgba(0,0,0,0.1);
    }

    .search-form {
        display: flex;
        gap: 0.5rem;
        flex: 1;
        max-width: 400px;
        position: relative;
    }
    .search-form input {
        width: 100%;
        padding: 0.6rem 1rem 0.6rem 2.5rem;
        background: var(--bg-base);
        border: 1px solid var(--border-default);
        border-radius: var(--r-sm);
        color: var(--text-main);
        font-family: inherit;
        font-size: 0.9rem;
        transition: 0.2s;
    }
    .search-form input:focus {
        border-color: var(--accent-primary);
        outline: none;
        box-shadow: 0 0 0 3px var(--accent-ring);
    }
    .search-form .search-icon {
        position: absolute;
        left: 0.8rem;
        top: 50%;
        transform: translateY(-50%);
        width: 16px;
        height: 16px;
        color: var(--text-muted);
        pointer-events: none;
    }
    .search-form button {
        padding: 0.6rem 1.2rem;
        background: var(--bg-surface);
        color: var(--text-main);
        border: 1px solid var(--border-default);
        border-radius: var(--r-sm);
        font-weight: 600;
        cursor: pointer;
        font-size: 0.9rem;
        transition: 0.2s;
    }
    .search-form button:hover {
        background: var(--border-light);
    }

    /* ================= СІТКА СПРАВ ================= */
    .cases-grid {
        display: grid;
        grid-template-columns: repeat(auto-fill, minmax(360px, 1fr));
        gap: 1.2rem;
    }

    .case-card {
        display: flex;
        flex-direction: column;
        background: var(--bg-card);
        border: 1px solid var(--border-light);
        border-radius: var(--r-md);
        text-decoration: none;
        color: inherit;
        transition: all 0.3s cubic-bezier(0.25, 0.8, 0.25, 1);
        box-shadow: 0 2px 8px rgba(0,0,0,0.02);
        position: relative;
        overflow: hidden;
    }
    .case-card:hover {
        transform: translateY(-4px);
        box-shadow: 0 12px 30px rgba(0,0,0,0.08);
        border-color: var(--border-hover);
        text-decoration: none;
    }

    /* Верхня смужка статусу */
    .case-card::before {
        content: '';
        position: absolute;
        top: 0; left: 0; right: 0;
        height: 4px;
        background: var(--accent-primary);
    }
    .case-card.status-open::before { background: var(--success-primary); }
    .case-card.status-court::before { background: #f59e0b; }
    .case-card.status-closed::before { background: var(--danger-primary); }
    .case-card.status-closed { opacity: 0.85; }
    .case-card.status-closed:hover { opacity: 1; }

    .case-card-header {
        padding: 1.5rem 1.5rem 1rem;
        display: flex;
        justify-content: space-between;
        align-items: flex-start;
        border-bottom: 1px solid var(--border-light);
    }
    .case-number {
        font-family: var(--font-mono);
        font-size: 0.85rem;
        font-weight: 700;
        color: var(--text-muted);
        background: var(--bg-surface);
        padding: 0.2rem 0.6rem;
        border-radius: 4px;
    }
    .case-status {
        font-size: 0.7rem;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.5px;
        padding: 0.25rem 0.75rem;
        border-radius: 50px;
        border: 1px solid;
    }
    .case-status.open { color: var(--success-primary); background: var(--success-soft); border-color: var(--success-line); }
    .case-status.court { color: #f59e0b; background: rgba(245,158,11,0.1); border-color: rgba(245,158,11,0.3); }
    .case-status.closed { color: var(--danger-primary); background: var(--danger-soft); border-color: var(--danger-line); }

    .case-card-body {
        padding: 1.5rem;
        flex: 1;
    }
    .case-title {
        font-family: var(--font-heading);
        font-size: 1.25rem;
        font-weight: 700;
        color: var(--text-main);
        margin: 0 0 0.75rem;
        line-height: 1.3;
    }
    .case-detail {
        font-size: 0.85rem;
        color: var(--text-secondary);
        margin-bottom: 0.4rem;
        display: flex;
        gap: 0.4rem;
    }
    .case-detail strong {
        color: var(--text-main);
        font-weight: 600;
    }

    .case-card-footer {
        padding: 1rem 1.5rem;
        background: var(--bg-surface);
        border-top: 1px solid var(--border-light);
        display: flex;
        justify-content: space-between;
        align-items: center;
        font-size: 0.8rem;
        color: var(--text-muted);
    }
    .case-meta {
        display: flex;
        align-items: center;
        gap: 1rem;
    }
    .case-meta span {
        display: flex;
        align-items: center;
        gap: 0.3rem;
    }
    .case-meta svg {
        width: 14px;
        height: 14px;
        stroke-width: 2;
        opacity: 0.7;
    }

    /* Кнопка закриття */
    .btn-close-case {
        display: inline-flex;
        align-items: center;
        gap: 0.4rem;
        padding: 0.4rem 0.8rem;
        border-radius: 6px;
        background: var(--danger-soft);
        color: var(--danger-primary);
        border: 1px solid var(--danger-line);
        font-weight: 600;
        font-size: 0.75rem;
        cursor: pointer;
        transition: all 0.2s;
    }
    .btn-close-case:hover {
        background: var(--danger-primary);
        color: #fff;
    }
    .btn-close-case svg { width: 14px; height: 14px; }

    /* ================= ПОРОЖНІЙ СТАН ================= */
    .empty-state {
        text-align: center;
        padding: 5rem 2rem;
        background: var(--bg-card);
        border: 2px dashed var(--border-light);
        border-radius: var(--r-lg);
        display: flex;
        flex-direction: column;
        align-items: center;
        justify-content: center;
        grid-column: 1 / -1;
    }
    .empty-state-icon {
        width: 80px;
        height: 80px;
        background: var(--bg-surface);
        border-radius: 50%;
        display: flex;
        align-items: center;
        justify-content: center;
        margin-bottom: 1.5rem;
        color: var(--text-muted);
    }
    .empty-state-icon svg {
        width: 36px;
        height: 36px;
        stroke-width: 1.5;
    }
    .empty-state h3 {
        font-family: var(--font-heading);
        font-size: 1.5rem;
        color: var(--text-main);
        margin: 0 0 0.5rem;
    }
    .empty-state p {
        color: var(--text-muted);
        font-size: 0.95rem;
        max-width: 400px;
        margin: 0 0 2rem;
        line-height: 1.5;
    }

    @media (max-width: 768px) {
        .filters-panel { flex-direction: column; align-items: stretch; }
        .search-form { max-width: none; }
        .page-header { flex-direction: column; align-items: flex-start; }
    }
</style>

<main class="page-wrapper">
    <?php if ($flashMsg): ?>
        <div style="padding:1rem; background:<?= $flashMsg['type'] === 'success' ? 'var(--success-soft)' : 'var(--danger-soft)' ?>; border:1px solid <?= $flashMsg['type'] === 'success' ? 'var(--success-line)' : 'var(--danger-line)' ?>; color:<?= $flashMsg['type'] === 'success' ? 'var(--success-primary)' : 'var(--danger-primary)' ?>; border-radius:var(--r-sm); margin-bottom:1.5rem; font-size:0.9rem; display:flex; align-items:center; gap:0.5rem;">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><?= $flashMsg['type'] === 'success' ? '<path d="M20 6 9 17l-5-5"/>' : '<circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/>' ?></svg>
            <?= htmlspecialchars($flashMsg['text']) ?>
        </div>
    <?php endif; ?>

    <div class="page-header">
        <div class="page-header-left">
            <h1>
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>
                    <path d="M14 2v6h6"/>
                    <path d="M16 13H8M16 17H8"/>
                </svg>
                Кримінальні справи
            </h1>
            <p>Реєстр розслідувань та офіційних проваджень штату.</p>
        </div>
        <div class="page-header-actions">
            <a href="cases_archive.php" class="btn-archive">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 8v13H3V8"/><path d="M1 3h22v5H1z"/><path d="M10 12h4"/></svg>
                Архів
            </a>
            <a href="case_create.php" class="btn-start-case">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 5v14M5 12h14"/></svg>
                Розпочати справу
            </a>
        </div>
    </div>

    <div class="filters-panel">
        <div class="status-tabs">
            <a href="?status=active" class="status-tab <?= $filterStatus === 'active' ? 'active' : '' ?>">Активні</a>
            <a href="?status=closed" class="status-tab <?= $filterStatus === 'closed' ? 'active' : '' ?>">Закриті</a>
            <a href="?status=all" class="status-tab <?= $filterStatus === 'all' ? 'active' : '' ?>">Всі</a>
        </div>
        <form method="GET" class="search-form">
            <input type="hidden" name="status" value="<?= htmlspecialchars($filterStatus) ?>">
            <svg class="search-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/></svg>
            <input type="text" name="q" value="<?= htmlspecialchars($searchQ) ?>" placeholder="Пошук за номером, суб'єктом...">
            <button type="submit">Знайти</button>
        </form>
    </div>

    <div class="cases-grid">
        <?php if (empty($cases)): ?>
            <div class="empty-state">
                <div class="empty-state-icon">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>
                        <path d="M14 2v6h6"/>
                        <path d="M9 15h6"/>
                    </svg>
                </div>
                <h3>Справ не знайдено</h3>
                <p>За вказаними критеріями немає жодної справи. Спробуйте змінити фільтри або створіть нову справу.</p>
            </div>
        <?php else: foreach ($cases as $c): ?>
            <a href="case_view.php?id=<?= $c['id'] ?>" class="case-card status-<?= $c['status'] ?>">
                <div class="case-card-header">
                    <span class="case-number"><?= htmlspecialchars($c['case_number']) ?></span>
                    <span class="case-status <?= $c['status'] ?>">
                        <?= $c['status'] === 'open' ? 'Відкрито' : ($c['status'] === 'court' ? 'В суді' : 'Закрито') ?>
                    </span>
                </div>
                <div class="case-card-body">
                    <h3 class="case-title"><?= htmlspecialchars($c['subject_name'] ?: 'Суб\'єкт не вказаний') ?></h3>
                    <div class="case-detail"><strong>Об'єкт:</strong> <?= htmlspecialchars($c['object_name'] ?: '—') ?> <?= $c['object_org'] ? '('.htmlspecialchars($c['object_org']).')' : '' ?></div>
                    <div class="case-detail"><strong>Статті:</strong> <?= htmlspecialchars($c['articles'] ?: '—') ?></div>
                    <?php if (!empty($c['petition_no'])): ?><div class="case-detail"><strong>Позов:</strong> <?= htmlspecialchars($c['petition_no']) ?></div><?php endif; ?>
                </div>
                <div class="case-card-footer">
                    <div class="case-meta">
                        <span>
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"><circle cx="12" cy="8" r="4"/><path d="M4 21c0-4 4-6 8-6s8 2 8 6"/></svg>
                            <?= htmlspecialchars($c['username']) ?>
                        </span>
                        <span>
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"><rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/></svg>
                            <?= date('d.m.Y', strtotime($c['created_at'])) ?>
                        </span>
                    </div>
                    
                </div>
            </a>
        <?php endforeach; endif; ?>
    </div>
</main>

<?php require 'includes/footer.php'; ?>
</body>
</html>
