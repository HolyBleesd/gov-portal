<?php
require 'db.php';
require_once __DIR__ . '/includes/court_docket.php';

if (!isset($_GET['id'])) { header("Location: petitions.php"); exit; }
$id = (int)$_GET['id'];

/* ====== ВІДПОВІДЬ ГУБЕРНАТОРА ====== */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && csrf_check($_POST['csrf'] ?? null) && canAnswerPetitions()) {
    $action = $_POST['action'] ?? '';
    if ($action === 'answer') {
        $answer    = trim($_POST['answer'] ?? '');
        $status    = $_POST['status'] ?? 'answered';
        $isPublic  = isset($_POST['is_public']) ? 1 : 0;

        if (in_array($status, ['pending','answered','rejected'], true)) {
            $pdo->prepare("UPDATE petitions SET answer = ?, status = ?, is_public = ?, answered_at = NOW() WHERE id = ?")
                ->execute([$answer, $status, $isPublic, $id]);
            log_activity($pdo, $_SESSION['user_id'], 'answered', $id, 'Звернення #' . $id);

            // Notification для автора
            $pStmt = $pdo->prepare("SELECT user_id, subject FROM petitions WHERE id = ?");
            $pStmt->execute([$id]);
            $pRow = $pStmt->fetch();
            if ($pRow) {
                notify($pdo, (int)$pRow['user_id'], 'petition_answered', 'Відповідь на звернення', $pRow['subject'], 'petition_view.php?id=' . $id);
            }

            header("Location: petition_view.php?id=" . $id); exit;
        }
    }
}

/* ====== ДАНІ ====== */
$stmt = $pdo->prepare("SELECT p.*, u.username FROM petitions p JOIN users u ON p.user_id = u.id WHERE p.id = ?");
$stmt->execute([$id]);
$p = $stmt->fetch();

if (!$p) { die("Звернення не знайдено."); }

$isAuthor = isLoggedIn() && ($_SESSION['user_id'] == $p['user_id']);
if (!$p['is_public'] && !canAnswerPetitions() && !$isAuthor) {
    court_render_access_page('Доступ до звернення обмежено', 'Це звернення доступне автору та працівникам, яким надано право його розглядати.', 403, 'index.php', 'На головну');
}

/* Підпис губернатора — з users */
$governorSignature = null;
$gStmt = $pdo->prepare("SELECT signature FROM users WHERE role = 'governor' LIMIT 1");
$gStmt->execute();
$governorSignature = $gStmt->fetchColumn() ?: null;
$hasSignature = $governorSignature && file_exists($governorSignature);

$docDate = $p['answered_at'] ? date('d.m.Y', strtotime($p['answered_at'])) : date('d.m.Y');

$pageTitle = 'Звернення #' . $p['id'];
$active = 'petitions';
require 'includes/header.php';
?>

<style>
    .official-document {
        background: #ffffff; color: #0E1A33;
        padding: 4rem 5rem; border-radius: 4px;
        box-shadow: 0 15px 40px rgba(0,0,0,0.1), 0 0 0 1px rgba(0,0,0,0.05);
        position: relative; font-family: Georgia, 'Times New Roman', serif;
        max-width: 850px; margin: 0 auto 2rem;
    }
    .official-document::before { content: ''; position: absolute; inset: 20px; border: 1px solid #C8D1DE; pointer-events: none; }
    .doc-header-main { display: flex; justify-content: space-between; align-items: flex-start; margin-bottom: 2rem; position: relative; z-index: 1; }
    .doc-header-main .emblem { width: 80px; height: 80px; color: #0F1E3D; }
    .doc-header-main .register { text-align: right; font-size: 0.9rem; color: #5A667E; line-height: 1.5; margin-top: 0.5rem; }
    .doc-header-main .register strong { color: #0F1E3D; font-weight: bold; text-transform: uppercase; letter-spacing: 1px; }
    .doc-header-line { height: 2px; background: linear-gradient(90deg, transparent, #C9962B, transparent); margin-bottom: 2.5rem; position: relative; z-index: 1; }
    .doc-title-block { text-align: center; margin-bottom: 3rem; position: relative; z-index: 1; }
    .doc-title-block h1 { font-family: 'Source Serif 4', serif; font-size: 1.8rem; text-transform: uppercase; letter-spacing: 1.5px; color: #0F1E3D; margin: 0 0 0.5rem 0; font-weight: 700; }
    .doc-title-block h2 { font-size: 1.1rem; color: #5A667E; font-weight: normal; margin: 0; letter-spacing: 1px; }
    .doc-body-text { font-size: 1.1rem; line-height: 1.8; text-align: justify; margin-bottom: 2rem; position: relative; z-index: 1; }
    .doc-body-text p { margin-bottom: 1.2rem; color: #0E1A33; }
    .doc-reply-box { background: #F8F9FA; border-left: 4px solid #C9962B; padding: 1.5rem; margin: 2rem 0; font-style: italic; font-size: 1.1rem; color: #36435E; position: relative; border-radius: 0 4px 4px 0; }
    .doc-footer-signatures { display: flex; justify-content: space-between; align-items: flex-end; margin-top: 4rem; padding-top: 2rem; border-top: 1px solid #E0E6ED; position: relative; z-index: 1; }
    .signature-area { text-align: center; width: 280px; }
    .signature-area .position-title { font-size: 0.9rem; color: #5A667E; margin-bottom: 0.5rem; font-family: Arial, sans-serif; }
    .signature-image { max-height: 80px; max-width: 100%; object-fit: contain; display: block; margin: 0 auto 0.5rem; }
    .doc-stamp { width: 130px; height: 130px; opacity: 0.95; transform: rotate(-10deg); }
    :root[data-theme="dark"] .official-document { background: #131E33; color: #E8EDF6; box-shadow: 0 15px 40px rgba(0,0,0,0.5); }
    :root[data-theme="dark"] .official-document::before { border-color: #2E4166; }
    :root[data-theme="dark"] .doc-header-main .emblem { color: #8FB1F2; }
    :root[data-theme="dark"] .doc-header-main .register strong,
    :root[data-theme="dark"] .doc-title-block h1,
    :root[data-theme="dark"] .doc-body-text p { color: #E8EDF6; }
    :root[data-theme="dark"] .doc-title-block h2,
    :root[data-theme="dark"] .doc-header-main .register { color: #8B98B2; }
    :root[data-theme="dark"] .doc-reply-box { background: #0F192C; color: #BFC9DC; }
    :root[data-theme="dark"] .doc-footer-signatures { border-top-color: #223250; }
</style>

<main class="container" style="max-width: 900px;">
    <nav class="breadcrumbs" style="display:flex; align-items:center; gap:0.5rem; margin-bottom:1.5rem; font-size:0.9rem;">
        <a href="index.php" style="color:var(--text-muted);">Головна</a>
        <span style="color:var(--text-disabled);">›</span>
        <a href="petitions.php" style="color:var(--text-muted);">Звернення</a>
        <span style="color:var(--text-disabled);">›</span>
        <span style="color:var(--text-main); font-weight:600;">#<?= $p['id'] ?></span>
    </nav>

    <!-- Саме звернення -->
    <div style="background: var(--bg-card); border: 1px solid var(--border-light); border-radius: var(--r-md); padding: 1.5rem; margin-bottom: 2rem;">
        <div style="display:flex; justify-content:space-between; align-items:flex-start; margin-bottom:1rem; flex-wrap:wrap; gap:1rem;">
            <div>
                <h1 style="font-size: 1.4rem; margin-bottom: 0.3rem;"><?= htmlspecialchars($p['subject']) ?></h1>
                <div style="font-size: 0.85rem; color: var(--text-muted);">
                    Від: <strong style="color:var(--text-main);"><?= htmlspecialchars($p['username']) ?></strong> ·
                    Дата: <?= date('d.m.Y H:i', strtotime($p['created_at'])) ?>
                </div>
            </div>
            <span class="status-badge status-<?= $p['status'] ?>" style="padding: 0.3rem 0.8rem; font-size: 0.8rem;">
                <?= ['pending'=>'На розгляді','answered'=>'Відповідь надано','rejected'=>'Відхилено'][$p['status']] ?? $p['status'] ?>
            </span>
        </div>
        <div style="background: var(--bg-surface); padding: 1.2rem; border-radius: var(--r-sm); font-size: 0.95rem; line-height: 1.6; color: var(--text-secondary);">
            <?= nl2br(htmlspecialchars($p['body'])) ?>
        </div>
    </div>

    <!-- Офіційна відповідь -->
    <?php if ($p['answer']): ?>
        <div class="official-document">
            <div class="doc-header-main">
                <svg class="emblem" viewBox="0 0 24 24"><path d="M12 2L1 7v2h22V7L12 2zm-8 9v7h2v-7H4zm4 0v7h2v-7H8zm4 0v7h2v-7h-2zm4 0v7h2v-7h-2zm4 0v7h2v-7h-2zM2 20v2h20v-2H2z"/></svg>
                <div class="register">
                    <strong>San Andreas Register</strong><br>
                    № Res-<?= date('Y', strtotime($p['created_at'])) ?>-<?= $p['id'] ?>
                </div>
            </div>
            <div class="doc-header-line"></div>
            <div class="doc-title-block">
                <h1>The San-Andreas State Administration</h1>
                <h2>Офіційна відповідь</h2>
            </div>
            <div class="doc-body-text">
                <div style="margin-bottom: 1.5rem; font-size: 1rem;">
                    <strong>На звернення № <?= $p['id'] ?></strong>
                    <span style="margin: 0 0.5rem;">від</span>
                    <strong><?= $docDate ?></strong>
                </div>
                <p>Розглянувши Ваше звернення щодо <strong>«<?= htmlspecialchars($p['subject']) ?>»</strong>, Адміністрація Штату Сан-Андреас повідомляє наступне:</p>
                <div class="doc-reply-box">
                    <?= nl2br(htmlspecialchars($p['answer'])) ?>
                </div>
                <p>Цей документ є офіційною відповіддю та набуває чинності з моменту публікації.</p>
            </div>
            <div class="doc-footer-signatures">
                <div class="signature-area" style="text-align: left;">
                    <div style="font-size: 0.9rem; margin-bottom: 0.3rem; color: #5A667E;">Дата</div>
                    <div style="font-size: 1rem; font-weight: bold; font-family: monospace; color: #0F1E3D;"><?= $docDate ?></div>
                </div>
                <div class="signature-area">
                    <div class="position-title">Апарат Губернатора Штата Сан-Андреас</div>
                    <?php if ($hasSignature): ?>
                        <img src="<?= htmlspecialchars($governorSignature) ?>?v=<?= time() ?>" alt="Підпис" class="signature-image">
                    <?php else: ?>
                        <div style="font-size: 0.9rem; color: #8A94A8; font-style: italic; margin-top: 1rem;">(Підпис відсутній)</div>
                    <?php endif; ?>
                </div>
                <svg class="doc-stamp" viewBox="0 0 120 120">
                    <circle cx="60" cy="60" r="56" fill="none" stroke="#1F4690" stroke-width="2"/>
                    <circle cx="60" cy="60" r="52" fill="none" stroke="#1F4690" stroke-width="1"/>
                    <text x="60" y="56" text-anchor="middle" font-size="10" font-family="Arial" font-weight="bold" fill="#1F4690">STATE OF</text>
                    <text x="60" y="70" text-anchor="middle" font-size="10" font-family="Arial" font-weight="bold" fill="#1F4690">SAN ANDREAS</text>
                </svg>
            </div>
        </div>
    <?php endif; ?>

    <!-- Форма відповіді -->
    <?php if (canAnswerPetitions()): ?>
        <div style="background: var(--bg-card); border: 1px solid var(--border-light); border-radius: var(--r-md); padding: 2rem; box-shadow: var(--shadow-sm); margin-top: 2rem;">
            <h3 style="margin-bottom: 1rem;">Надати офіційну відповідь</h3>
            <form method="POST">
                <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
                <input type="hidden" name="action" value="answer">

                <div class="input-group">
                    <label>Текст відповіді</label>
                    <textarea name="answer" rows="4" required><?= htmlspecialchars($p['answer'] ?? '') ?></textarea>
                </div>

                <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 1rem;">
                    <label class="custom-checkbox" style="margin:0;">
                        <input type="checkbox" name="is_public" <?= $p['is_public'] ? 'checked' : '' ?>>
                        Опублікувати на порталі
                    </label>
                    <div style="display:flex; gap: 0.5rem; align-items:center;">
                        <select name="status" style="padding: 0.5rem; border-radius: var(--r-sm); border: 1px solid var(--border-default); background: var(--bg-input); color: var(--text-main);">
                            <option value="answered" <?= $p['status']==='answered'?'selected':'' ?>>Відповідь надано</option>
                            <option value="rejected" <?= $p['status']==='rejected'?'selected':'' ?>>Відхилено</option>
                            <option value="pending"  <?= $p['status']==='pending' ?'selected':'' ?>>На розгляді</option>
                        </select>
                        <button type="submit" class="btn">Зберегти</button>
                    </div>
                </div>
            </form>
        </div>
    <?php endif; ?>
</main>

<?php require 'includes/footer.php'; ?>
</body>
</html>
