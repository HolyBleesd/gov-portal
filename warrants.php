<?php
require 'db.php';
require_once __DIR__ . '/includes/court_docket.php';

if (!isLoggedIn()) { header("Location: auth.php?mode=login"); exit; }

$canRequest = canPostDecree($pdo, 'prosecutor') || canPostDecree($pdo, 'fib') || canPostDecree($pdo, 'lspd') || canPostDecree($pdo, 'lscsd') || isGovernor();
$canApprove = canPostDecree($pdo, 'prosecutor') || isGovernor();
$canJudge   = isCourtJudge() || isGovernor();

if (!$canRequest && !$canApprove && !$canJudge) { court_render_access_page('Немає доступу до реєстру ордерів', 'Перегляд і подання запитів на ордери доступні лише уповноваженим посадовим особам.', 403, 'index.php', 'На головну'); }

$filterStatus = $_GET['status'] ?? '';
$filterType   = $_GET['type'] ?? '';
$searchQ      = trim($_GET['q'] ?? '');

$sql = "SELECT w.*, u1.username AS req_name, u2.username AS pros_name, u3.username AS judge_name
        FROM warrants w
        LEFT JOIN users u1 ON w.requested_by = u1.id
        LEFT JOIN users u2 ON w.prosecutor_id = u2.id
        LEFT JOIN users u3 ON w.judge_id = u3.id
        WHERE 1=1";
$params = [];

if (in_array($filterStatus, ['pending','approved','rejected','executed','expired'], true)) {
    $sql .= " AND w.status = ?";
    $params[] = $filterStatus;
}
if (in_array($filterType, ['search','arrest','arrest_search','immunity'], true)) {
    $sql .= " AND w.type = ?";
    $params[] = $filterType;
}
if ($searchQ !== '') {
    $sql .= " AND (w.target_name LIKE ? OR w.reason LIKE ?)";
    $params[] = "%$searchQ%";
    $params[] = "%$searchQ%";
}
$sql .= " ORDER BY w.status = 'pending' DESC, w.id DESC LIMIT 100";

try {
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $warrants = $stmt->fetchAll();
} catch (PDOException $e) { $warrants = []; }

$pageTitle = 'Реєстр ордерів';
$active = 'warrants';
require 'includes/header.php';
?>

<style>
    /* ================= СТОРІНКА ТА ШАПКА ================= */
    .w-page { max-width: 1200px; margin: 3rem auto; padding: 0 1.5rem; font-family: var(--font-main); }
    body .w-page { width:100%;max-width:none;margin:0;padding:clamp(16px,2vw,30px);box-sizing:border-box }
    
    .w-header { display: flex; justify-content: space-between; align-items: flex-end; flex-wrap: wrap; gap: 1.5rem; margin-bottom: 2.5rem; border-bottom: 1px solid var(--border-light); padding-bottom: 1.5rem; }
    .w-header-left h1 { display: flex; align-items: center; gap: 0.8rem; font-family: var(--font-heading); font-size: 2.2rem; font-weight: 600; color: var(--text-main); margin: 0 0 0.4rem; letter-spacing: -0.5px; }
    .w-header-left h1 svg { width: 32px; height: 32px; stroke-width: 1.5; color: var(--text-main); }
    .w-header-left p { color: var(--text-muted); font-size: 0.95rem; margin: 0; max-width: 500px; }
    
    .w-btn-new { 
        display: inline-flex; align-items: center; gap: 0.6rem; padding: 0.7rem 1.4rem; 
        border-radius: 4px; font-size: 0.9rem; font-weight: 500; text-decoration: none; 
        background: var(--text-main); color: var(--bg-base); 
        transition: all 0.2s; border: 1px solid var(--text-main);
    }
    .w-btn-new:hover { background: var(--bg-base); color: var(--text-main); text-decoration: none; }
    .w-page .w-btn-new,.w-page .w-btn-search,.w-page button,.w-page .w-tab { min-height:36px;padding:.5rem .75rem;font-size:.8rem; }

    /* ================= ФІЛЬТРИ (ВКЛАДКИ) ================= */
    .w-tabs { display: flex; gap: 2rem; border-bottom: 1px solid var(--border-light); margin-bottom: 1.5rem; overflow-x: auto; scrollbar-width: none; }
    .w-tabs::-webkit-scrollbar { display: none; }
    .w-tab {
        display: inline-flex; align-items: center; gap: 0.5rem; padding: 0.8rem 0;
        font-size: 0.95rem; font-weight: 500; color: var(--text-muted);
        text-decoration: none; border-bottom: 2px solid transparent; margin-bottom: -1px;
        transition: all 0.2s; white-space: nowrap;
    }
    .w-tab:hover { color: var(--text-main); text-decoration: none; }
    .w-tab.active { color: var(--text-main); border-bottom-color: var(--text-main); font-weight: 600; }
    .w-tab-count { font-size: 0.75rem; background: var(--bg-surface); padding: 0.1rem 0.4rem; border-radius: 4px; color: var(--text-secondary); border: 1px solid var(--border-light); }

    /* ================= ПАНЕЛЬ ПОШУКУ ================= */
    .w-toolbar { display: flex; justify-content: space-between; align-items: center; gap: 1rem; margin-bottom: 2rem; flex-wrap: wrap; }
    .w-search-form { display: flex; gap: 0.5rem; flex: 1; max-width: 600px; }
    .w-search-input { 
        flex: 1; padding: 0.6rem 1rem; background: var(--bg-card); 
        border: 1px solid var(--border-default); border-radius: 4px; 
        color: var(--text-main); font-family: inherit; font-size: 0.9rem; transition: 0.2s;
    }
    .w-search-input:focus { border-color: var(--text-main); outline: none; }
    .w-search-select { 
        padding: 0.6rem 1rem; background: var(--bg-card); 
        border: 1px solid var(--border-default); border-radius: 4px; 
        color: var(--text-main); font-family: inherit; font-size: 0.9rem; cursor: pointer;
    }
    .w-btn-search { 
        padding: 0.6rem 1.2rem; background: var(--bg-surface); color: var(--text-main); 
        border: 1px solid var(--border-default); border-radius: 4px; 
        font-weight: 500; cursor: pointer; font-family: inherit; font-size: 0.9rem; transition: 0.2s;
    }
    .w-btn-search:hover { background: var(--border-light); }

    /* ================= СІТКА КАРТОК ================= */
    .w-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(360px, 1fr)); gap: 1rem; }
    .w-card {
        display: flex; flex-direction: column;
        background: var(--bg-card); border: 1px solid var(--border-light);
        border-radius: 6px; text-decoration: none; color: inherit;
        transition: border-color 0.2s, box-shadow 0.2s;
        box-shadow: 0 1px 3px rgba(0,0,0,0.02);
    }
    .w-card:hover { border-color: var(--border-hover); box-shadow: var(--shadow-md); text-decoration: none; }

    /* Верхня частина картки */
    .w-card-head { 
        padding: 1rem 1.2rem; border-bottom: 1px solid var(--border-light); 
        display: flex; justify-content: space-between; align-items: center; 
        background: var(--bg-surface); border-radius: 6px 6px 0 0;
    }
    .w-card-type { 
        font-size: 0.75rem; font-weight: 700; color: var(--text-secondary); 
        text-transform: uppercase; letter-spacing: 0.5px; 
        display: flex; align-items: center; gap: 0.4rem;
    }
    .w-card-type svg { width: 14px; height: 14px; stroke-width: 2; color: var(--text-muted); }
    
    /* Статуси (крапка + текст) */
    .w-status { display: flex; align-items: center; gap: 0.4rem; font-size: 0.75rem; font-weight: 600; text-transform: uppercase; letter-spacing: 0.5px; color: var(--text-secondary); }
    .w-dot { width: 6px; height: 6px; border-radius: 50%; }
    .w-status.pending .w-dot { background: #d97706; } /* Стриманий бурштиновий */
    .w-status.approved .w-dot { background: #059669; } /* Стриманий смарагдовий */
    .w-status.executed .w-dot { background: #2563eb; } /* Класичний синій */
    .w-status.rejected .w-dot, .w-status.expired .w-dot { background: #dc2626; } /* Стриманий червоний */

    /* Тіло картки */
    .w-card-body { padding: 1.2rem; display: flex; flex-direction: column; gap: 0.5rem; flex: 1; }
    .w-card-title { font-family: var(--font-heading); font-size: 1.25rem; font-weight: 600; color: var(--text-main); margin: 0; line-height: 1.3; }
    .w-card-desc { font-size: 0.9rem; color: var(--text-muted); line-height: 1.5; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; }
    
    /* Підвал картки */
    .w-card-footer { 
        padding: 0.8rem 1.2rem; border-top: 1px dashed var(--border-light); 
        display: flex; justify-content: space-between; align-items: center; 
        font-size: 0.8rem; color: var(--text-muted); background: var(--bg-base);
        border-radius: 0 0 6px 6px;
    }
    .w-meta { display: flex; gap: 1rem; align-items: center; }
    .w-meta-item { display: flex; align-items: center; gap: 0.3rem; }
    .w-meta-item svg { width: 12px; height: 12px; stroke-width: 2; }
    .w-card-id { font-family: var(--font-mono); font-size: 0.75rem; color: var(--text-secondary); background: var(--bg-surface); padding: 0.1rem 0.4rem; border-radius: 4px; border: 1px solid var(--border-light); }

    .w-empty { grid-column: 1/-1; padding: 4rem 1rem; text-align: center; color: var(--text-muted); border: 1px dashed var(--border-default); border-radius: 6px; }
</style>

<main class="w-page">
    <div class="w-header">
        <div class="w-header-left">
            <h1>
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6"/><path d="M12 9v4"/><path d="M12 17h.01"/>
                </svg>
                Реєстр ордерів
            </h1>
            <p>Офіційний реєстр судових рішень, запитів на обшук та ордерів на арешт.</p>
        </div>
        <?php if ($canRequest): ?>
            <a href="warrant_request.php" class="w-btn-new">
                <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 5v14M5 12h14"/></svg>
                Створити запит
            </a>
        <?php endif; ?>
    </div>

    <!-- Вкладки статусів -->
    <div class="w-tabs">
        <a href="warrants.php?type=<?= $filterType ?>&q=<?= urlencode($searchQ) ?>" class="w-tab <?= empty($filterStatus) ? 'active' : '' ?>">Всі документи</a>
        <a href="warrants.php?status=pending&type=<?= $filterType ?>&q=<?= urlencode($searchQ) ?>" class="w-tab <?= $filterStatus === 'pending' ? 'active' : '' ?>">
            На розгляді
        </a>
        <a href="warrants.php?status=approved&type=<?= $filterType ?>&q=<?= urlencode($searchQ) ?>" class="w-tab <?= $filterStatus === 'approved' ? 'active' : '' ?>">
            Затверджені
        </a>
        <a href="warrants.php?status=executed&type=<?= $filterType ?>&q=<?= urlencode($searchQ) ?>" class="w-tab <?= $filterStatus === 'executed' ? 'active' : '' ?>">
            Виконані
        </a>
        <a href="warrants.php?status=rejected&type=<?= $filterType ?>&q=<?= urlencode($searchQ) ?>" class="w-tab <?= $filterStatus === 'rejected' ? 'active' : '' ?>">
            Відхилені
        </a>
        <a href="warrants.php?status=expired&type=<?= $filterType ?>&q=<?= urlencode($searchQ) ?>" class="w-tab <?= $filterStatus === 'expired' ? 'active' : '' ?>">
            Прострочені
        </a>
    </div>

    <!-- Пошук та фільтри -->
    <div class="w-toolbar">
        <form method="GET" class="w-search-form">
            <input type="hidden" name="status" value="<?= htmlspecialchars($filterStatus) ?>">
            <input type="text" name="q" value="<?= htmlspecialchars($searchQ) ?>" placeholder="Пошук за ціллю або обґрунтуванням..." class="w-search-input">
            <select name="type" class="w-search-select">
                <option value="">Всі типи</option>
                <option value="search" <?= $filterType === 'search' ? 'selected' : '' ?>>Обшук</option>
                <option value="arrest" <?= $filterType === 'arrest' ? 'selected' : '' ?>>Арешт</option>
                <option value="arrest_search" <?= $filterType === 'arrest_search' ? 'selected' : '' ?>>Арешт + обшук</option>
                <option value="immunity" <?= $filterType === 'immunity' ? 'selected' : '' ?>>Зняття імунітету</option>
            </select>
            <button type="submit" class="w-btn-search">Знайти</button>
        </form>
    </div>

    <!-- Сітка -->
    <div class="w-grid">
        <?php if (empty($warrants)): ?>
            <div class="w-empty">
                <p>За вказаними критеріями документів не знайдено.</p>
            </div>
        <?php else: foreach ($warrants as $w): 
            $typeIcon = match($w['type']) {
                'search' => '<path d="M21 21l-4.3-4.3M11 19a8 8 0 1 0 0-16 8 8 0 0 0 0 16z"/>',
                'arrest' => '<circle cx="12" cy="12" r="10"/><path d="M4.93 4.93l14.14 14.14"/>',
                'arrest_search' => '<circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/><path d="M8 11h6"/>',
                'immunity' => '<path d="M12 1L3 5v6c0 5.55 3.84 10.74 9 12 5.16-1.26 9-6.45 9-12V5l-9-4z"/>',
                default => '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>'
            };
        ?>
            <a href="warrant_view.php?id=<?= $w['id'] ?>" class="w-card">
                <div class="w-card-head">
                    <span class="w-card-type">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><?= $typeIcon ?></svg>
                        <?= ['search'=>'Обшук','arrest'=>'Арешт','arrest_search'=>'Арешт + Обшук','immunity'=>'Імунітет'][$w['type']] ?? 'Ордер' ?>
                    </span>
                    <span class="w-status <?= $w['status'] ?>">
                        <span class="w-dot"></span>
                        <?= ['pending'=>'На розгляді','approved'=>'Затверджено','rejected'=>'Відхилено','executed'=>'Виконано','expired'=>'Прострочено'][$w['status']] ?>
                    </span>
                </div>
                
                <div class="w-card-body">
                    <h3 class="w-card-title"><?= htmlspecialchars($w['target_name']) ?></h3>
                    <div class="w-card-desc"><?= htmlspecialchars($w['reason']) ?></div>
                </div>
                
                <div class="w-card-footer">
                    <div class="w-meta">
                        <span class="w-meta-item">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"><circle cx="12" cy="8" r="4"/><path d="M4 21c0-4 4-6 8-6s8 2 8 6"/></svg> 
                            <?= htmlspecialchars($w['req_name']) ?>
                        </span>
                        <span class="w-meta-item">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"><rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/></svg> 
                            <?= date('d.m.Y', strtotime($w['created_at'])) ?>
                        </span>
                    </div>
                    <span class="w-card-id">№ <?= str_pad($w['id'], 4, '0', STR_PAD_LEFT) ?></span>
                </div>
            </a>
        <?php endforeach; endif; ?>
    </div>
</main>

<?php require 'includes/footer.php'; ?>
</body>
</html>
