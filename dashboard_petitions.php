<?php
require 'db.php';
if (!isGovernor()) { header("Location: index.php"); exit; }

$msg = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && csrf_check($_POST['csrf'] ?? null)) {
    $action = $_POST['action'] ?? '';
    
    if ($action === 'answer') {
        $id = (int)$_POST['id'];
        $answer = trim($_POST['answer'] ?? '');
        $status = $_POST['status'] ?? 'answered';
        $is_public = isset($_POST['is_public']) ? 1 : 0;
        
        if (in_array($status, ['pending', 'answered', 'rejected'])) {
            $stmt = $pdo->prepare("UPDATE petitions SET answer = ?, status = ?, is_public = ?, answered_at = NOW() WHERE id = ?");
            $stmt->execute([$answer, $status, $is_public, $id]);
            log_activity($pdo, $_SESSION['user_id'], 'answered', $id, 'Звернення #' . $id);
            $msg = 'Відповідь збережено!';
        }
    }
    
    if ($action === 'delete') {
        $id = (int)$_POST['id'];
        $pdo->prepare("DELETE FROM petitions WHERE id = ?")->execute([$id]);
        $msg = 'Звернення видалено.';
    }
}

$petitions = $pdo->query("SELECT p.*, u.username FROM petitions p JOIN users u ON p.user_id = u.id ORDER BY p.status = 'pending' DESC, p.created_at DESC")->fetchAll();
?>
<!DOCTYPE html>
<html lang="uk">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
<link rel="stylesheet" href="style.css">
<title>Звернення громадян — Адмін</title>
<style>
    .petition-admin-card { background: var(--bg-card); border: 1px solid var(--border-light); border-radius: var(--r-md); padding: 1.5rem; margin-bottom: 1rem; border-left: 4px solid var(--border-default); }
    .petition-admin-card.status-pending  { border-left-color: var(--gold-primary); }
    .petition-admin-card.status-answered { border-left-color: var(--success-primary); }
    .petition-admin-card.status-rejected { border-left-color: var(--danger-primary); }

    .pet-head { display: flex; justify-content: space-between; align-items: flex-start; gap: 1rem; margin-bottom: 1rem; flex-wrap: wrap; }
    .pet-title { font-size: 1.2rem; font-weight: 600; color: var(--text-main); margin-bottom: 0.3rem; }
    .pet-meta { font-size: 0.85rem; color: var(--text-muted); display: flex; gap: 1rem; flex-wrap: wrap; }
    .pet-body { background: var(--bg-surface); padding: 1rem; border-radius: var(--r-sm); font-size: 0.95rem; color: var(--text-secondary); margin-bottom: 1rem; border: 1px solid var(--border-light); }
    .pet-answer-form { background: rgba(37, 99, 235, 0.03); border: 1px dashed var(--border-hover); padding: 1rem; border-radius: var(--r-sm); }
    .answer-actions { display: flex; justify-content: space-between; align-items: center; gap: 1rem; margin-top: 1rem; flex-wrap: wrap; }
    
    .toggle-switch { position: relative; display: inline-block; width: 46px; height: 26px; }
    .toggle-switch input { opacity: 0; width: 0; height: 0; }
    .toggle-slider { position: absolute; cursor: pointer; top: 0; left: 0; right: 0; bottom: 0; background-color: var(--border-default); transition: .3s; border-radius: 34px; }
    .toggle-slider:before { position: absolute; content: ""; height: 18px; width: 18px; left: 4px; bottom: 4px; background-color: white; transition: .3s; border-radius: 50%; box-shadow: 0 2px 4px rgba(0,0,0,0.2); }
    .toggle-switch input:checked + .toggle-slider { background-color: var(--accent-primary); }
    .toggle-switch input:checked + .toggle-slider:before { transform: translateX(20px); }
</style>
</head>
<body>

<nav>
    <a href="index.php" class="logo" style="text-decoration:none;"><svg class="svg-icon logo-emblem" viewBox="0 0 24 24"><path d="M12 2L1 7v2h22V7L12 2zm-8 9v7h2v-7H4zm4 0v7h2v-7H8zm4 0v7h2v-7h-2zm4 0v7h2v-7h-2zm4 0v7h2v-7h-2zM2 20v2h20v-2H2z"/></svg>GOVERNMENT</a>
    <div class="menu"><a href="admin.php"><svg class="svg-icon" viewBox="0 0 24 24"><path d="M20 11H7.83l5.59-5.59L12 4l-8 8 8 8 1.41-1.41L7.83 13H20v-2z"/></svg>До панелі</a></div>
</nav>

<main class="container" style="max-width: 900px;">
    <div class="page-header">
        <h1><svg class="svg-icon" viewBox="0 0 24 24"><path d="M20 2H4c-1.1 0-2 .9-2 2v18l4-4h14c1.1 0 2-.9 2-2V4c0-1.1-.9-2-2-2z"/></svg> Звернення громадян</h1>
        <p class="page-desc">Розгляд та відповіді на скарги.</p>
    </div>

    <?php if ($msg): ?><div class="alert success"><?= htmlspecialchars($msg) ?></div><?php endif; ?>

    <?php if (empty($petitions)): ?>
        <div class="empty-news"><p>Звернень ще немає.</p></div>
    <?php else: ?>
        <?php foreach ($petitions as $p): ?>
            <div class="petition-admin-card status-<?= $p['status'] ?>">
                <div class="pet-head">
                    <div>
                        <div class="pet-title">#<?= $p['id'] ?> · <?= htmlspecialchars($p['subject']) ?></div>
                        <div class="pet-meta">
                            <span><strong>Від:</strong> <?= htmlspecialchars($p['username']) ?></span>
                            <span><strong>Категорія:</strong> <?= htmlspecialchars($p['category']) ?></span>
                            <span><strong>Дата:</strong> <?= date('d.m.Y H:i', strtotime($p['created_at'])) ?></span>
                        </div>
                    </div>
                    <div>
                        <span class="status-badge status-<?= $p['status'] ?>"><?= ['pending'=>'На розгляді','answered'=>'Відповідь надано','rejected'=>'Відхилено'][$p['status']] ?></span>
                    </div>
                </div>

                <div class="pet-body"><?= nl2br(htmlspecialchars($p['body'])) ?></div>

                <form method="POST" class="pet-answer-form">
                    <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
                    <input type="hidden" name="action" value="answer">
                    <input type="hidden" name="id" value="<?= $p['id'] ?>">
                    
                    <div class="input-group">
                        <label>Текст відповіді (потрапить на офіційний бланк)</label>
                        <textarea name="answer" rows="3" placeholder="Введіть офіційну відповідь..."><?= htmlspecialchars($p['answer'] ?? '') ?></textarea>
                    </div>

                    <div class="answer-actions">
                        <div style="display:flex; align-items:center; gap: 0.5rem;">
                            <label class="toggle-switch">
                                <input type="checkbox" name="is_public" <?= $p['is_public'] ? 'checked' : '' ?>>
                                <span class="toggle-slider"></span>
                            </label>
                            <span style="font-size: 0.85rem; color: var(--text-muted);">Публічне</span>
                        </div>

                        <div style="display:flex; gap: 0.5rem; align-items:center;">
                            <div class="custom-select" style="min-width: 160px;">
                                <select name="status" style="padding: 0.5rem 2rem 0.5rem 0.8rem; font-size: 0.85rem;">
                                    <option value="pending" <?= $p['status']==='pending'?'selected':'' ?>>На розгляді</option>
                                    <option value="answered" <?= $p['status']==='answered'?'selected':'' ?>>Відповідь надано</option>
                                    <option value="rejected" <?= $p['status']==='rejected'?'selected':'' ?>>Відхилено</option>
                                </select>
                                <svg class="svg-icon select-icon" viewBox="0 0 24 24"><path d="M7 10l5 5 5-5z"/></svg>
                            </div>
                            <button type="submit" class="btn-publish" style="padding: 0.5rem 1rem;"><svg class="svg-icon" viewBox="0 0 24 24"><path d="M9 16.17L4.83 12l-1.42 1.41L9 19 21 7l-1.41-1.41z"/></svg> Зберегти</button>
                        </div>
                    </div>
                </form>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>
</main>

<footer><p>&copy; <?= date('Y') ?> Government State of San-Andreas.</p></footer>
</body>
</html>