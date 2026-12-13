<?php
require 'db.php';
require_once __DIR__ . '/includes/court_docket.php';

if (!isLoggedIn()) { header("Location: login_citizen.php"); exit; }

$canAccess = canPostDecree($pdo, 'prosecutor') || canPostDecree($pdo, 'fib') || canPostDecree($pdo, 'court') 
          || canPostDecree($pdo, 'usss') || canPostDecree($pdo, 'lscsd') || canPostDecree($pdo, 'lspd') || isGovernor();
if (!$canAccess) { court_render_access_page('Немає доступу до архіву справ', 'Архів доступний лише працівникам із дозволом на перегляд кримінальних справ.', 403, 'cases.php', 'До справ'); }

// Фільтри
$searchQ    = trim($_GET['q'] ?? '');
$filterDate = $_GET['date'] ?? '';
$filterTime = $_GET['time'] ?? '';

// Базовий SQL — тільки закриті справи
$sql = "SELECT c.*, u.username FROM criminal_cases c JOIN users u ON c.author_id = u.id WHERE c.status = 'closed'";
$params = [];

// Пошук за назвою (номер справи, суб'єкт, об'єкт)
if ($searchQ !== '') {
    $sql .= " AND (c.case_number LIKE ? OR c.subject_name LIKE ? OR c.object_name LIKE ? OR c.object_org LIKE ?)";
    $like = '%' . $searchQ . '%';
    $params[] = $like; $params[] = $like; $params[] = $like; $params[] = $like;
}

// Фільтр по даті (від)
if ($filterDate !== '') {
    $sql .= " AND DATE(c.created_at) = ?";
    $params[] = $filterDate;
}

// Фільтр по часу (ранок/день/вечір/ніч)
if ($filterTime !== '') {
    if ($filterTime === 'morning')   $sql .= " AND HOUR(c.created_at) >= 6 AND HOUR(c.created_at) < 12";
    if ($filterTime === 'afternoon') $sql .= " AND HOUR(c.created_at) >= 12 AND HOUR(c.created_at) < 18";
    if ($filterTime === 'evening')   $sql .= " AND HOUR(c.created_at) >= 18 AND HOUR(c.created_at) < 24";
    if ($filterTime === 'night')     $sql .= " AND HOUR(c.created_at) >= 0 AND HOUR(c.created_at) < 6";
}

$sql .= " ORDER BY c.created_at DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$cases = $stmt->fetchAll();

$pageTitle = 'Архів кримінальних справ';
$active = 'cases';
require 'includes/header.php';
?>

<style>
    .archive-page { max-width: 1200px; margin: 2.5rem auto; padding: 0 1.5rem; }
    .archive-header { display: flex; justify-content: space-between; align-items: flex-end; flex-wrap: wrap; gap: 1rem; margin-bottom: 2rem; border-bottom: 1px solid var(--border-light); padding-bottom: 1.5rem; }
    .archive-header h1 { font-family: var(--font-heading); font-size: 2.2rem; font-weight: 600; color: var(--text-main); margin: 0 0 0.4rem; display: flex; align-items: center; gap: 0.8rem; }
    .archive-header h1 svg { width: 32px; height: 32px; stroke-width: 1.5; color: var(--text-main); }
    .archive-header p { color: var(--text-muted); font-size: 0.95rem; margin: 0; }

    .archive-filters {
        display: flex; gap: 1rem; flex-wrap: wrap; margin-bottom: 2rem;
        background: var(--bg-card); border: 1px solid var(--border-light);
        padding: 1.2rem; border-radius: var(--r-md); box-shadow: var(--shadow-sm);
    }
    .archive-filters input, .archive-filters select {
        padding: 0.6rem 1rem; background: var(--bg-input); border: 1px solid var(--border-default);
        border-radius: var(--r-sm); color: var(--text-main); font-family: inherit; font-size: 0.9rem; transition: 0.2s;
    }
    .archive-filters input:focus, .archive-filters select:focus { border-color: var(--accent-primary); outline: none; box-shadow: 0 0 0 3px var(--accent-ring); }
    .archive-filters input[type="text"] { flex: 1; min-width: 200px; }
    .archive-filters input[type="date"] { min-width: 150px; }
    .archive-filters select { min-width: 150px; }
    .archive-filters button {
        padding: 0.6rem 1.5rem; background: var(--accent-primary); color: #fff; border: none;
        border-radius: var(--r-sm); font-weight: 600; cursor: pointer; transition: 0.2s; font-family: inherit; font-size: 0.9rem;
    }
    .archive-filters button:hover { background: var(--accent-hover); }

    .archive-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(340px, 1fr)); gap: 1.2rem; }

    .archive-card {
        display: flex; flex-direction: column; justify-content: space-between;
        background: var(--bg-card); border: 1px solid var(--border-light);
        border-radius: var(--r-md); padding: 1.4rem; text-decoration: none; color: inherit;
        transition: all 0.25s; box-shadow: var(--shadow-sm); border-left: 4px solid var(--danger-primary);
    }
    .archive-card:hover { transform: translateY(-3px); box-shadow: var(--shadow-md); border-color: var(--border-hover); text-decoration: none; }

    .archive-card-top { display: flex; justify-content: space-between; align-items: flex-start; margin-bottom: 0.8rem; }
    .archive-card-number { font-family: var(--font-mono); font-size: 0.85rem; font-weight: 700; color: var(--text-muted); background: var(--bg-surface); padding: 0.2rem 0.6rem; border-radius: 4px; border: 1px solid var(--border-light); }
    .archive-card-status { font-size: 0.7rem; font-weight: 700; color: var(--danger-primary); background: var(--danger-soft); padding: 0.2rem 0.6rem; border-radius: 50px; text-transform: uppercase; letter-spacing: 0.5px; }

    .archive-card-title { font-family: var(--font-heading); font-size: 1.2rem; font-weight: 600; color: var(--text-main); margin: 0 0 0.5rem; line-height: 1.3; }
    .archive-card-desc { font-size: 0.85rem; color: var(--text-secondary); line-height: 1.5; margin-bottom: 1rem; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; }

    .archive-card-meta { display: flex; justify-content: space-between; align-items: center; padding-top: 0.8rem; border-top: 1px dashed var(--border-light); font-size: 0.75rem; color: var(--text-muted); }
    .archive-card-meta span { display: flex; align-items: center; gap: 0.4rem; }
    .archive-card-meta svg { width: 14px; height: 14px; stroke-width: 2; }

    .archive-empty { grid-column: 1/-1; text-align: center; padding: 4rem 1rem; background: var(--bg-card); border: 1px dashed var(--border-default); border-radius: var(--r-md); color: var(--text-muted); }

    @media (max-width: 768px) {
        .archive-header { flex-direction: column; align-items: flex-start; }
        .archive-filters { flex-direction: column; }
        .archive-filters input, .archive-filters select, .archive-filters button { width: 100%; }
    }
</style>

<main class="archive-page">
    <div class="archive-header">
        <div>
            <h1>
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M21 8v13H3V8"/>
                    <path d="M1 3h22v5H1z"/>
                    <path d="M10 12h4"/>
                </svg>
                Архів кримінальних справ
            </h1>
            <p>Реєстр закритих проваджень та вироків.</p>
        </div>
        <a href="cases.php" class="btn" style="background:var(--bg-surface); color:var(--text-main); border:1px solid var(--border-default); padding:0.6rem 1.2rem; border-radius:var(--r-sm); text-decoration:none; font-weight:500; display:inline-flex; align-items:center; gap:0.5rem;">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M19 12H5M12 19l-7-7 7-7"/></svg>
            До активних справ
        </a>
    </div>

    <form method="GET" class="archive-filters">
        <input type="text" name="q" value="<?= htmlspecialchars($searchQ) ?>" placeholder="Пошук за номером, суб'єктом або об'єктом...">
        <input type="date" name="date" value="<?= htmlspecialchars($filterDate) ?>" title="Фільтр за датою">
        <select name="time">
            <option value="">Будь-який час</option>
            <option value="morning" <?= $filterTime === 'morning' ? 'selected' : '' ?>>Ранок (06:00 - 12:00)</option>
            <option value="afternoon" <?= $filterTime === 'afternoon' ? 'selected' : '' ?>>День (12:00 - 18:00)</option>
            <option value="evening" <?= $filterTime === 'evening' ? 'selected' : '' ?>>Вечір (18:00 - 00:00)</option>
            <option value="night" <?= $filterTime === 'night' ? 'selected' : '' ?>>Ніч (00:00 - 06:00)</option>
        </select>
        <button type="submit">Знайти</button>
    </form>

    <div class="archive-grid">
        <?php if (empty($cases)): ?>
            <div class="archive-empty">
                <svg width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" style="margin-bottom:1rem; opacity:0.5;"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6"/><path d="M9 15h6"/></svg>
                <h3 style="color:var(--text-main); margin-bottom:0.5rem;">Архів порожній</h3>
                <p>За вказаними критеріями закритих справ не знайдено.</p>
            </div>
        <?php else: foreach ($cases as $c): ?>
            <a href="case_view.php?id=<?= $c['id'] ?>" class="archive-card">
                <div>
                    <div class="archive-card-top">
                        <span class="archive-card-number"><?= htmlspecialchars($c['case_number']) ?></span>
                        <span class="archive-card-status">Закрито</span>
                    </div>
                    <h3 class="archive-card-title"><?= htmlspecialchars($c['subject_name'] ?: 'Суб\'єкт не вказаний') ?></h3>
                    <div class="archive-card-desc">
                        <strong>Об'єкт:</strong> <?= htmlspecialchars($c['object_name'] ?: '—') ?>
                        <?php if ($c['object_org']): ?> (<?= htmlspecialchars($c['object_org']) ?>)<?php endif; ?>
                        <br>
                        <strong>Статті:</strong> <?= htmlspecialchars($c['articles'] ?: '—') ?>
                    </div>
                </div>
                <div class="archive-card-meta">
                    <span>
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"><circle cx="12" cy="8" r="4"/><path d="M4 21c0-4 4-6 8-6s8 2 8 6"/></svg>
                        <?= htmlspecialchars($c['username']) ?>
                    </span>
                    <span>
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"><rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/></svg>
                        <?= date('d.m.Y H:i', strtotime($c['created_at'])) ?>
                    </span>
                </div>
            </a>
        <?php endforeach; endif; ?>
    </div>
</main>

<?php require 'includes/footer.php'; ?>
</body>
</html>
