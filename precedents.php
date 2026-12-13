<?php
require 'db.php';

$filterArticle = trim($_GET['article'] ?? '');
$filterVerdict = $_GET['verdict'] ?? '';
$searchQ       = trim($_GET['q'] ?? '');

$sql = "SELECT p.*, u.username AS judge_name, c.case_number
        FROM precedents p
        JOIN users u ON p.judge_id = u.id
        LEFT JOIN criminal_cases c ON p.case_id = c.id
        WHERE p.is_active = 1";
$params = [];

if ($filterArticle !== '') {
    $sql .= " AND p.articles LIKE ?";
    $params[] = '%' . $filterArticle . '%';
}
if (in_array($filterVerdict, ['guilty','not_guilty','mixed'], true)) {
    $sql .= " AND p.verdict = ?";
    $params[] = $filterVerdict;
}
if ($searchQ !== '') {
    $sql .= " AND (p.title LIKE ? OR p.summary LIKE ?)";
    $params[] = '%' . $searchQ . '%';
    $params[] = '%' . $searchQ . '%';
}
$sql .= " ORDER BY p.created_at DESC LIMIT 100";

try {
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $precedents = $stmt->fetchAll();
} catch (PDOException $e) {
    $precedents = [];
}

$pageTitle = 'Судові прецеденти';
$active = 'precedents';
require 'includes/header.php';
?>

<style>
    .prec-page { max-width: 1120px; margin: 2.75rem auto 4rem; padding: 0 1.5rem; }
    .prec-head { margin-bottom: 2rem; display: flex; justify-content: space-between; align-items: flex-end; flex-wrap: wrap; gap: 1rem; }
    .prec-head h1 { display: flex; align-items: center; gap: 0.7rem; font-size: clamp(1.7rem,3vw,2.25rem); margin: 0 0 0.45rem; }
    .prec-head h1 svg { width: 28px; height: 28px; stroke-width: 1.75; color: var(--accent-primary); }
    .prec-head p { color: var(--text-muted); font-size: 0.95rem; margin: 0; }

    .prec-filters {
        display: grid; grid-template-columns: minmax(220px,1.5fr) minmax(150px,.8fr) minmax(160px,.8fr) auto; gap: 0.65rem; align-items:center;
        background: var(--bg-card); border: 1px solid var(--border-light);
        padding: .8rem; border-radius: 14px; margin-bottom: 1.6rem; box-shadow: 0 12px 30px rgba(0,0,0,.12);
    }
    .prec-filters input, .prec-filters select {
        width:100%; min-height:44px; padding: 0.65rem 0.9rem;
        background: var(--bg-input); border: 1px solid var(--border-default);
        border-radius: 8px; color: var(--text-main); font-family: inherit;
        font-size: 0.87rem;
    }
    .prec-filters input { flex: 1; min-width: 180px; }
    .prec-filters select { min-width: 140px; }
    .prec-filters button {
        min-height:44px; padding: 0.65rem 1.1rem; background: var(--accent-primary); color: #fff;
        border: 1px solid transparent; border-radius: 9px; font-weight: 650; cursor: pointer;
        font-size: 0.87rem; font-family: inherit; display:inline-flex; align-items:center; justify-content:center; gap:.5rem;
    }
    .prec-filters button:hover { filter:brightness(1.08); transform:translateY(-1px); }
    .prec-filters button svg,.prec-item-meta svg,.prec-item-open svg { width:16px;height:16px;stroke:currentColor;fill:none;stroke-width:1.8;stroke-linecap:round;stroke-linejoin:round;flex:none; }

    .prec-list { display: flex; flex-direction: column; gap: 0.65rem; }
    .prec-item {
        display: flex; justify-content: space-between; align-items: flex-start;
        gap: 1.5rem; padding: 1.2rem 1.35rem;
        background: var(--bg-card); border: 1px solid var(--border-light);
        border-radius: 13px; text-decoration: none; color: inherit;
        transition: border-color .2s,transform .2s,background .2s; box-shadow:0 6px 18px rgba(0,0,0,.08);
    }
    .prec-item:hover,.prec-item:focus-visible { border-color: var(--accent-primary); transform: translateY(-2px); text-decoration: none; outline:none; }
    .prec-item-body { flex: 1; min-width: 0; }
    .prec-item-title { font-size: 1.08rem; font-weight: 700; color: var(--text-main); margin-bottom: 0.45rem; }
    .prec-item-meta { font-size: 0.8rem; color: var(--text-muted); display: flex; gap: 1rem; flex-wrap: wrap; margin-bottom: 0.5rem; }
    .prec-item-meta span { display:inline-flex;align-items:center;gap:.38rem; }
    .prec-item-meta svg { color:var(--accent-primary); }
    .prec-item-summary { font-size: 0.85rem; color: var(--text-secondary); line-height: 1.5; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; }
    .prec-item-side { display:flex;flex-direction:column;align-items:flex-end;gap:1.15rem; }
    .prec-item-open { display:inline-flex;align-items:center;gap:.35rem;color:var(--accent-primary);font-size:.78rem;font-weight:650; }
    .prec-verdict {
        padding: 0.35rem 0.75rem; border-radius: 50px;
        font-size: 0.72rem; font-weight: 700; text-transform: uppercase;
        white-space: nowrap; flex-shrink: 0;
    }
    .prec-verdict.guilty { background: rgba(239,68,68,0.12); color: #ef4444; }
    .prec-verdict.not_guilty { background: rgba(16,185,129,0.12); color: #10b981; }
    .prec-verdict.mixed { background: rgba(245,158,11,0.12); color: #f59e0b; }

    .prec-empty { padding: 4rem 1rem; text-align: center; color: var(--text-muted); background: var(--bg-card); border: 1px dashed var(--border-default); border-radius: 12px; }
    .prec-result-label { color:var(--text-muted);font-size:.82rem;margin:0 0 .75rem .2rem; }
    @media(max-width:760px){.prec-filters{grid-template-columns:1fr 1fr}.prec-filters input[name=q]{grid-column:1/-1}.prec-filters button{grid-column:1/-1}.prec-item{padding:1rem;gap:.8rem}.prec-item-meta{gap:.55rem .8rem}.prec-item-side{gap:.7rem}.prec-verdict{white-space:normal;text-align:center}}
    @media(max-width:480px){.prec-page{padding:0 1rem;margin-top:1.5rem}.prec-item{flex-direction:column}.prec-item-side{width:100%;align-items:flex-start;flex-direction:row;justify-content:space-between}}
</style>

<main class="prec-page">
    <div class="prec-head">
        <div>
            <h1>
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"/>
                    <path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"/>
                    <path d="M10 2v8l3-3 3 3V2"/>
                </svg>
                Судові прецеденти
            </h1>
            <p>Рішення суду, що мають обов'язкову силу для подібних справ.</p>
        </div>
    </div>

    <form method="GET" class="prec-filters">
        <input type="text" name="q" value="<?= htmlspecialchars($searchQ) ?>" placeholder="Пошук за назвою або текстом...">
        <input type="text" name="article" value="<?= htmlspecialchars($filterArticle) ?>" placeholder="Стаття (напр. 12.8)">
        <select name="verdict">
            <option value="">Всі вироки</option>
            <option value="guilty"     <?= $filterVerdict === 'guilty'     ? 'selected' : '' ?>>Обвинувальний</option>
            <option value="not_guilty" <?= $filterVerdict === 'not_guilty' ? 'selected' : '' ?>>Виправдувальний</option>
            <option value="mixed"      <?= $filterVerdict === 'mixed'      ? 'selected' : '' ?>>Змішаний</option>
        </select>
        <button type="submit"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-4-4"/></svg>Знайти</button>
    </form>

    <?php if (empty($precedents)): ?>
        <div class="prec-empty"><svg style="width:36px;height:36px;stroke:var(--accent-primary);fill:none;stroke-width:1.5;margin-bottom:.75rem" viewBox="0 0 24 24" aria-hidden="true"><path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2Z"/></svg><br>За заданими параметрами прецедентів не знайдено.</div>
    <?php else: ?>
        <p class="prec-result-label">Знайдено прецедентів: <?= count($precedents) ?></p>
        <div class="prec-list">
            <?php foreach ($precedents as $p): ?>
                <a href="precedent_view.php?id=<?= (int)$p['id'] ?>" class="prec-item">
                    <div class="prec-item-body">
                        <div class="prec-item-title"><?= htmlspecialchars($p['title']) ?></div>
                        <div class="prec-item-meta">
                            <?php if (!empty($p['articles'])): ?><span><svg viewBox="0 0 24 24"><path d="M5 4.5A2.5 2.5 0 0 1 7.5 2H20v20H7.5A2.5 2.5 0 0 1 5 19.5z"/><path d="M5 5v15M9 7h7M9 11h7"/></svg><?= htmlspecialchars($p['articles']) ?></span><?php endif; ?>
                            <?php if (!empty($p['case_number'])): ?><span><svg viewBox="0 0 24 24"><path d="M4 7h16v14H4zM8 7V4h8v3M8 12h8M8 16h5"/></svg><?= htmlspecialchars($p['case_number']) ?></span><?php endif; ?>
                            <span><svg viewBox="0 0 24 24"><path d="M12 3v18M5 6h14M7 6l-3 7h6L7 6Zm10 0-3 7h6l-3-7ZM7 21h10"/></svg><?= htmlspecialchars($p['judge_name']) ?></span>
                            <span><svg viewBox="0 0 24 24"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M16 3v4M8 3v4M3 10h18"/></svg><?= date('d.m.Y', strtotime($p['created_at'])) ?></span>
                            <span><svg viewBox="0 0 24 24"><path d="M8 7h12M8 12h12M8 17h8"/><path d="M4 7h.01M4 12h.01M4 17h.01"/></svg><?= (int)$p['citation_count'] ?> цитувань</span>
                        </div>
                        <div class="prec-item-summary"><?= htmlspecialchars($p['summary']) ?></div>
                    </div>
                    <span class="prec-item-side">
                        <span class="prec-verdict <?= htmlspecialchars($p['verdict']) ?>">
                            <?= ['guilty'=>'Винний','not_guilty'=>'Невинний','mixed'=>'Змішаний'][$p['verdict']] ?? 'Рішення' ?>
                        </span>
                        <span class="prec-item-open">Відкрити акт <svg viewBox="0 0 24 24"><path d="M5 12h14M13 6l6 6-6 6"/></svg></span>
                    </span>
                </a>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</main>

<?php require 'includes/footer.php'; ?>
</body>
</html>
