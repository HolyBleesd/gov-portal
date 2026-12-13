<?php
require 'db.php';
require_once __DIR__ . '/includes/criminal_case_workflow.php';
ensureCriminalCaseWorkflowSchema($pdo);
if (!isLoggedIn()) { header("Location: auth.php?mode=login"); exit; }

$uid = (int)$_SESSION['user_id'];

/* ====== ДІЯ ПІДПИСУ ====== */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && csrf_check($_POST['csrf'] ?? null)) {
    $sigId  = (int)($_POST['signature_id'] ?? 0);
    $action = $_POST['action'] ?? '';
    $comment = trim($_POST['comment'] ?? '');

    if (in_array($action, ['signed', 'rejected'], true)) {
        $signatureCaseStmt=$pdo->prepare("SELECT s.document_type,s.document_id,c.id AS case_id,c.author_id FROM document_signatures s LEFT JOIN criminal_cases c ON s.document_type='case' AND c.id=s.document_id WHERE s.id=? AND s.signer_id=?");
        $signatureCaseStmt->execute([$sigId,$uid]); $signatureTarget=$signatureCaseStmt->fetch(PDO::FETCH_ASSOC);
        if ($signatureTarget && $signatureTarget['document_type'] === 'decree') { $linked=$pdo->prepare('SELECT c.id,c.author_id FROM decrees d JOIN criminal_cases c ON c.id=d.criminal_case_id WHERE d.id=?'); $linked->execute([(int)$signatureTarget['document_id']]); $linkedTarget=$linked->fetch(PDO::FETCH_ASSOC); if ($linkedTarget) $signatureTarget=array_merge($signatureTarget,$linkedTarget); }
        $canActOnSignature=!($signatureTarget&&!empty($signatureTarget['case_id'])&&userIsFormerCaseCreator($pdo,$signatureTarget,$uid));
        if ($canActOnSignature && signature_action($pdo, $sigId, $uid, $action, $comment)) {
            $stmt = $pdo->prepare("SELECT document_type, document_id FROM document_signatures WHERE id = ?");
            $stmt->execute([$sigId]);
            $row = $stmt->fetch();
            if ($row) {
                signature_sync_document($pdo, $row['document_type'], (int)$row['document_id']);

                if ($row['document_type'] === 'case') recordCriminalCaseDocument($pdo, (int)$row['document_id'], $action === 'signed' ? 'case_signed' : 'case_signature_rejected', $action === 'signed' ? 'Підпис у матеріалах справи' : 'Відмова від підпису у справі', ($action === 'signed' ? 'Уповноважена особа підписала документ справи.' : 'Уповноважена особа відмовилася підписати документ справи.') . ($comment !== '' ? ' Коментар: ' . $comment : ''), $uid, 'Сторони провадження');

                if ($row['document_type'] === 'decree') {
                    $dStmt = $pdo->prepare("SELECT author_id, title, criminal_case_id, number FROM decrees WHERE id = ?");
                    $dStmt->execute([$row['document_id']]);
                    $d = $dStmt->fetch();
                    if ($d) {
                        if (!empty($d['criminal_case_id'])) recordCriminalCaseDocument($pdo, (int)$d['criminal_case_id'], $action === 'signed' ? 'linked_decree_signed' : 'linked_decree_rejected', $action === 'signed' ? 'Підписано документ у справі' : 'Відхилено документ у справі', 'Документ «' . $d['title'] . '» № ' . $d['number'] . ($action === 'signed' ? ' підписано.' : ' відхилено.') . ($comment !== '' ? ' Коментар: ' . $comment : ''), $uid, 'Учасники провадження', 'decree', (int)$row['document_id']);
                        $title = $action === 'signed' ? 'Документ підписано' : 'Документ відхилено';
                        notify($pdo, (int)$d['author_id'], 'decree_sign', $title, $d['title'], 'decree_view.php?id=' . (int)$row['document_id']);
                    }
                }
            }
        }
    }
    header("Location: signature_flow.php"); exit;
}

/* ====== ОТРИМАТИ ЧЕРГУ ====== */
$queue = [];
try {
    $stmt = $pdo->prepare("
        SELECT s.*, 
            CASE 
                WHEN s.document_type = 'decree' THEN d.title
                WHEN s.document_type = 'case' THEN c.case_number
                ELSE 'Документ'
            END AS doc_title,
            CASE 
                WHEN s.document_type = 'decree' THEN CONCAT('decree_view.php?id=', s.document_id)
                WHEN s.document_type = 'case' THEN CONCAT('case_view.php?id=', s.document_id)
                ELSE '#'
            END AS doc_link
        FROM document_signatures s
        LEFT JOIN decrees d ON s.document_type = 'decree' AND s.document_id = d.id
        LEFT JOIN criminal_cases c ON s.document_type = 'case' AND s.document_id = c.id
        WHERE s.signer_id = ? AND s.status = 'pending'
        ORDER BY s.created_at DESC
    ");
    $stmt->execute([$uid]);
    $queue = $stmt->fetchAll();
} catch (PDOException $e) {}

/* ====== ІСТОРІЯ (останні 30) ====== */
$history = [];
try {
    $stmt = $pdo->prepare("
        SELECT s.*, 
            CASE 
                WHEN s.document_type = 'decree' THEN d.title
                WHEN s.document_type = 'case' THEN c.case_number
                ELSE 'Документ'
            END AS doc_title
        FROM document_signatures s
        LEFT JOIN decrees d ON s.document_type = 'decree' AND s.document_id = d.id
        LEFT JOIN criminal_cases c ON s.document_type = 'case' AND s.document_id = c.id
        WHERE s.signer_id = ? AND s.status != 'pending'
        ORDER BY s.signed_at DESC LIMIT 30
    ");
    $stmt->execute([$uid]);
    $history = $stmt->fetchAll();
} catch (PDOException $e) {}

$pageTitle = 'Черга підписів';
$active = 'signature_flow';
require 'includes/header.php';
?>

<style>
    .sf-page { max-width: 900px; margin: 2.5rem auto; padding: 0 1.5rem; }
    .sf-head { display: flex; justify-content: space-between; align-items: flex-end; flex-wrap: wrap; gap: 1rem; margin-bottom: 2rem; }
    .sf-head h1 { display: flex; align-items: center; gap: 0.7rem; font-size: 1.7rem; margin: 0 0 0.4rem; }
    .sf-head h1 svg { width: 26px; height: 26px; stroke-width: 1.75; color: var(--accent-primary); }
    .sf-head p { color: var(--text-muted); font-size: 0.95rem; margin: 0; }

    .sf-section { margin-bottom: 2rem; }
    .sf-section-title { font-size: 1rem; font-weight: 700; color: var(--text-main); margin-bottom: 0.8rem; display: flex; align-items: center; gap: 0.5rem; }
    .sf-section-title .badge { background: var(--accent-primary); color: #fff; font-size: 0.72rem; padding: 0.15rem 0.55rem; border-radius: 50px; font-weight: 700; }

    .sf-card {
        background: var(--bg-card); border: 1px solid var(--border-light);
        border-radius: 12px; padding: 1.2rem 1.4rem; margin-bottom: 0.8rem;
    }
    .sf-card-head { display: flex; justify-content: space-between; align-items: flex-start; gap: 1rem; margin-bottom: 0.8rem; }
    .sf-doc-type { font-size: 0.7rem; font-weight: 700; text-transform: uppercase; letter-spacing: 0.4px; padding: 0.2rem 0.5rem; border-radius: 4px; background: var(--accent-soft-2); color: var(--accent-light); }
    .sf-doc-type.case { background: rgba(245,158,11,0.15); color: #f59e0b; }
    .sf-doc-title { font-size: 1.05rem; font-weight: 600; color: var(--text-main); margin: 0.3rem 0; }
    .sf-doc-title a { color: inherit; text-decoration: none; }
    .sf-doc-title a:hover { color: var(--accent-light); }
    .sf-doc-meta { font-size: 0.8rem; color: var(--text-muted); }

    .sf-form { margin-top: 0.9rem; padding-top: 0.9rem; border-top: 1px solid var(--border-light); }
    .sf-form textarea { width: 100%; padding: 0.7rem; background: var(--bg-input); border: 1px solid var(--border-default); border-radius: 8px; color: var(--text-main); font-family: inherit; font-size: 0.87rem; min-height: 70px; resize: vertical; margin-bottom: 0.7rem; box-sizing: border-box; }
    .sf-buttons { display: flex; gap: 0.5rem; }
    .sf-btn { display: inline-flex; align-items: center; gap: 0.4rem; padding: 0.55rem 1.1rem; border-radius: 8px; font-size: 0.85rem; font-weight: 500; cursor: pointer; border: 1px solid transparent; font-family: inherit; }
    .sf-btn.sign { background: #10b981; color: #fff; }
    .sf-btn.sign:hover { background: #059669; }
    .sf-btn.reject { background: #ef4444; color: #fff; }
    .sf-btn.reject:hover { background: #dc2626; }
    .sf-btn svg { width: 15px; height: 15px; stroke-width: 2; }

    .sf-empty { padding: 3rem 1rem; text-align: center; color: var(--text-muted); background: var(--bg-card); border: 1px dashed var(--border-default); border-radius: 12px; }

    .sf-history-item {
        display: flex; justify-content: space-between; align-items: center;
        padding: 0.8rem 1rem; background: var(--bg-surface);
        border: 1px solid var(--border-light); border-radius: 8px;
        margin-bottom: 0.5rem; font-size: 0.87rem;
    }
    .sf-history-item .title { color: var(--text-main); font-weight: 500; }
    .sf-history-item .meta { font-size: 0.75rem; color: var(--text-muted); margin-top: 0.15rem; }
    .sf-history-status { padding: 0.2rem 0.6rem; border-radius: 50px; font-size: 0.7rem; font-weight: 700; text-transform: uppercase; }
    .sf-history-status.signed { background: rgba(16,185,129,0.12); color: #10b981; }
    .sf-history-status.rejected { background: rgba(239,68,68,0.12); color: #ef4444; }
</style>

<main class="sf-page">
    <div class="sf-head">
        <div>
            <h1>
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M20 19.5v.5a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1v-4.5"/>
                    <path d="M18 2l4 4-9.5 9.5H8v-4.5z"/>
                </svg>
                Черга підписів
            </h1>
            <p>Документи, що очікують вашого підпису.</p>
        </div>
    </div>

    <div class="sf-section">
        <div class="sf-section-title">
            Очікують підпису
            <?php if (!empty($queue)): ?><span class="badge"><?= count($queue) ?></span><?php endif; ?>
        </div>
        <?php if (empty($queue)): ?>
            <div class="sf-empty">Немає документів, що очікують підпису.</div>
        <?php else: ?>
            <?php foreach ($queue as $q): ?>
                <div class="sf-card">
                    <div class="sf-card-head">
                        <div>
                            <span class="sf-doc-type <?= $q['document_type'] === 'case' ? 'case' : '' ?>">
                                <?= $q['document_type'] === 'decree' ? 'Постанова' : 'Справа' ?>
                            </span>
                            <div class="sf-doc-title">
                                <a href="<?= htmlspecialchars($q['doc_link']) ?>" target="_blank"><?= htmlspecialchars($q['doc_title'] ?? 'Документ #' . $q['document_id']) ?></a>
                            </div>
                            <div class="sf-doc-meta">Отримано: <?= date('d.m.Y H:i', strtotime($q['created_at'])) ?></div>
                        </div>
                    </div>
                    <form method="POST" class="sf-form">
                        <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
                        <input type="hidden" name="signature_id" value="<?= (int)$q['id'] ?>">
                        <textarea name="comment" placeholder="Коментар (необов'язково)..."></textarea>
                        <div class="sf-buttons">
                            <button type="submit" name="action" value="signed" class="sf-btn sign">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"><path d="M20 6 9 17l-5-5"/></svg>
                                Підписати
                            </button>
                            <button type="submit" name="action" value="rejected" class="sf-btn reject">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"><path d="M18 6 6 18M6 6l12 12"/></svg>
                                Відхилити
                            </button>
                        </div>
                    </form>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>

    <div class="sf-section">
        <div class="sf-section-title">Історія підписів</div>
        <?php if (empty($history)): ?>
            <div class="sf-empty">Ще немає підписаних документів.</div>
        <?php else: ?>
            <?php foreach ($history as $h): ?>
                <div class="sf-history-item">
                    <div>
                        <div class="title"><?= htmlspecialchars($h['doc_title'] ?? 'Документ') ?></div>
                        <div class="meta"><?= date('d.m.Y H:i', strtotime($h['signed_at'])) ?></div>
                    </div>
                    <span class="sf-history-status <?= htmlspecialchars($h['status']) ?>">
                        <?= $h['status'] === 'signed' ? 'Підписано' : 'Відхилено' ?>
                    </span>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</main>

<?php require 'includes/footer.php'; ?>
</body>
</html>
