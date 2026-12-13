<?php
require 'db.php';

$pageTitle = 'Звернення громадян';
$active = 'petitions';

// Фільтр: власні або публічні
$showMine = isLoggedIn() && isset($_GET['mine']);
$onlyPublic = !isLoggedIn() || !$showMine;

$sql = "SELECT p.*, u.username FROM petitions p JOIN users u ON p.user_id = u.id WHERE ";
$params = [];

if ($showMine) {
    $sql .= "p.user_id = ?";
    $params[] = $_SESSION['user_id'];
} else {
    $sql .= "p.is_public = 1 AND p.status IN ('answered','pending')";
}

$sql .= " ORDER BY p.status = 'pending' DESC, p.created_at DESC LIMIT 100";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$petitions = $stmt->fetchAll();

require 'includes/header.php';
?>

<style>
    .pet-list { display: flex; flex-direction: column; gap: 1rem; }
    .pet-card {
        display: flex; justify-content: space-between; align-items: flex-start; gap: 1.5rem;
        padding: 1.25rem 1.5rem;
        background: var(--bg-card); border: 1px solid var(--border-light);
        border-left: 4px solid var(--border-default); border-radius: var(--r-md);
        text-decoration: none; color: inherit; transition: all 0.25s;
    }
    .pet-card:hover { border-color: var(--border-hover); transform: translateX(4px); box-shadow: var(--shadow-md); text-decoration: none; }
    .pet-card.status-pending  { border-left-color: #f59e0b; }
    .pet-card.status-answered { border-left-color: #10b981; }
    .pet-card.status-rejected { border-left-color: #ef4444; }
    .pet-card h3 { margin: 0 0 0.4rem; font-size: 1.1rem; }
    .pet-card .meta { font-size: 0.85rem; color: var(--text-muted); display: flex; gap: 1rem; flex-wrap: wrap; }
    .pet-badge { padding: 0.3rem 0.8rem; border-radius: 50px; font-size: 0.75rem; font-weight: 700; text-transform: uppercase; }
    .pet-badge.pending  { background: rgba(245,158,11,0.15); color: #f59e0b; }
    .pet-badge.answered { background: rgba(16,185,129,0.15); color: #10b981; }
    .pet-badge.rejected { background: rgba(239,68,68,0.15); color: #ef4444; }
</style>

<main class="container">
    <div class="page-header" style="display:flex; justify-content:space-between; align-items:flex-end; flex-wrap:wrap; gap:1rem;">
        <div>
            <h1>
                <svg class="svg-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/>
                </svg>
                Звернення громадян
            </h1>
            <p class="page-desc">Публічні звернення та відповіді адміністрації.</p>
        </div>

        <div style="display:flex; gap: 0.5rem;">
            <?php if (isLoggedIn()): ?>
                <a href="petitions.php" class="btn <?= !$showMine ? '' : 'btn-ghost' ?>" style="<?= !$showMine ? 'background:var(--accent-primary); color:#fff;' : 'border:1px solid var(--border-default);' ?>">Публічні</a>
                <a href="petitions.php?mine=1" class="btn" style="<?= $showMine ? 'background:var(--accent-primary); color:#fff;' : 'border:1px solid var(--border-default);' ?>">Мої</a>
            <?php endif; ?>
            <a href="petition_create.php" class="btn" style="background:var(--accent-primary); color:#fff;">
                <svg class="svg-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 5v14M5 12h14"/></svg>
                Подати звернення
            </a>
        </div>
    </div>

    <?php if (empty($petitions)): ?>
        <div class="empty-news" style="text-align:center; padding:3rem; background:var(--bg-card); border:1px dashed var(--border-default); border-radius:var(--r-lg);">
            <h3>Звернень поки немає</h3>
            <p><?= $showMine ? 'Ви ще не подавали звернень.' : 'Тут з\'являться публічні звернення громадян.' ?></p>
        </div>
    <?php else: ?>
        <div class="pet-list">
            <?php foreach ($petitions as $p): ?>
                <a href="petition_view.php?id=<?= (int)$p['id'] ?>" class="pet-card status-<?= htmlspecialchars($p['status']) ?>">
                    <div style="flex: 1; min-width: 0;">
                        <h3><?= htmlspecialchars($p['subject']) ?></h3>
                        <div class="meta">
                            <span>Від: <strong><?= htmlspecialchars($p['username']) ?></strong></span>
                            <span><?= date('d.m.Y H:i', strtotime($p['created_at'])) ?></span>
                            <?php if (!empty($p['category'])): ?>
                                <span>Категорія: <?= htmlspecialchars($p['category']) ?></span>
                            <?php endif; ?>
                        </div>
                    </div>
                    <span class="pet-badge <?= htmlspecialchars($p['status']) ?>">
                        <?= ['pending'=>'На розгляді','answered'=>'Відповідь надано','rejected'=>'Відхилено'][$p['status']] ?? $p['status'] ?>
                    </span>
                </a>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</main>

<?php require 'includes/footer.php'; ?>
</body>
</html>