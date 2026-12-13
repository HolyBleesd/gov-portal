<?php
require 'db.php';

if (!isset($_GET['id'])) { header("Location: laws.php"); exit; }
$topicId = (int)$_GET['id'];

$stmt = $pdo->prepare("SELECT * FROM law_topics WHERE id = ?");
$stmt->execute([$topicId]);
$topic = $stmt->fetch();
if (!$topic) { die("Тему не знайдено."); }

$canManage = isLoggedIn() && (isGovernor() || can('can_create_laws'));

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $canManage && csrf_check($_POST['csrf'] ?? null)) {
    $action = $_POST['action'] ?? '';

    if ($action === 'create_post') {
        $title = trim($_POST['title'] ?? '');
        $content = trim($_POST['content'] ?? '');
        $file_path = null;
        $uploadFailed = false;

        if (isset($_FILES['file']) && $_FILES['file']['error'] == 0) {
            try { $file_path = security_store_upload($_FILES['file'], ['pdf','doc','docx','jpg','jpeg','png'], 50 * 1024 * 1024, 'laws'); }
            catch (RuntimeException $e) { $uploadFailed = true; $_SESSION['flash_msg'] = ['type'=>'error','text'=>$e->getMessage()]; }
        }

        if (!$uploadFailed && $title !== '' && $content !== '') {
            $content = security_sanitize_rich_html($content);

            $pdo->prepare("INSERT INTO law_posts (topic_id, title, content, file_path) VALUES (?,?,?,?)")
                ->execute([$topicId, $title, $content, $file_path]);
            log_activity($pdo, $_SESSION['user_id'], 'created', (int)$pdo->lastInsertId(), 'Закон: ' . $title, 'law');
        }
    }

    if ($action === 'delete_post') {
        $id = (int)$_POST['id'];
        $check = $pdo->prepare("SELECT file_path FROM law_posts WHERE id = ? AND topic_id = ?");
        $check->execute([$id, $topicId]);
        $row = $check->fetch();
        if ($row) {
            if (!empty($row['file_path']) && file_exists($row['file_path'])) unlink($row['file_path']);
            $pdo->prepare("DELETE FROM law_posts WHERE id = ?")->execute([$id]);
            log_activity($pdo, $_SESSION['user_id'], 'deleted', $id, 'Закон #' . $id, 'law');
        }
    }

    if ($action === 'pin_post' || $action === 'unpin_post') {
        $id = (int)$_POST['id'];
        $val = $action === 'pin_post' ? 1 : 0;
        $pdo->prepare("UPDATE law_posts SET is_pinned = ? WHERE id = ? AND topic_id = ?")->execute([$val, $id, $topicId]);
    }

    header("Location: law_topic.php?id=" . $topicId); exit;
}

$posts = $pdo->prepare("SELECT * FROM law_posts WHERE topic_id = ? ORDER BY is_pinned DESC, created_at DESC");
$posts->execute([$topicId]);
$posts = $posts->fetchAll();

$pageTitle = $topic['title'];
$active = 'laws';
require 'includes/header.php';
?>

<main class="container">
    <nav class="breadcrumbs" style="display:flex; align-items:center; gap:0.5rem; margin-bottom:1.5rem;">
        <a href="index.php" style="color:var(--text-muted);">Головна</a>
        <span style="color:var(--text-disabled);">›</span>
        <a href="laws.php" style="color:var(--text-muted);">Закони</a>
        <span style="color:var(--text-disabled);">›</span>
        <span style="color:var(--text-main); font-weight:600;"><?= htmlspecialchars($topic['title']) ?></span>
    </nav>

    <div class="page-header" style="display:flex; justify-content:space-between; align-items:flex-end; flex-wrap:wrap; gap:1rem;">
        <div>
            <h1>
                <svg class="svg-icon" viewBox="0 0 24 24"><path d="M14 2H6c-1.1 0-1.99.9-1.99 2L4 20c0 1.1.89 2 1.99 2H18c1.1 0 2-.9 2-2V8l-6-6z"/></svg>
                <?= htmlspecialchars($topic['title']) ?>
            </h1>
        </div>
        <?php if ($canManage): ?>
            <button class="btn-create" onclick="openModal('createPostModal')">
                <svg class="svg-icon" viewBox="0 0 24 24"><path d="M19 13h-6v6h-2v-6H5v-2h6V5h2v6h6v2z"/></svg>
                Додати закон
            </button>
        <?php endif; ?>
    </div>

    <div class="laws-list">
        <?php if (empty($posts)): ?>
            <div class="empty-news" style="text-align:center;padding:3rem;background:var(--bg-card);border:1px dashed var(--border-default);border-radius:var(--r-lg);"><p>У цій темі ще немає законів.</p></div>
        <?php else: foreach ($posts as $p): ?>
            <div class="law-item" style="display:flex; gap:.8rem; padding:1rem 1.1rem; background:var(--bg-card); border:1px solid var(--border-light); border-radius:var(--r-sm); align-items:center;">
                <a href="law_view.php?id=<?= (int)$p['id'] ?>" style="display:flex; flex:1; text-decoration:none; color:inherit; gap: 1rem;">
                    <svg class="svg-icon law-icon" viewBox="0 0 24 24"><path d="M14 2H6c-1.1 0-1.99.9-1.99 2L4 20c0 1.1.89 2 1.99 2H18c1.1 0 2-.9 2-2V8l-6-6z"/></svg>
                    <div class="law-body">
                        <h3 style="margin-bottom: 0.2rem;">
                            <?php if ($p['is_pinned']): ?><svg class="svg-icon" viewBox="0 0 24 24" style="width:1rem; height:1rem; color:var(--gold-primary); margin-right:0.4rem;"><path d="M14 4v5h1v2h-1v9h-2v-9H11V9h1V4h2z"/></svg><?php endif; ?>
                            <?= htmlspecialchars($p['title']) ?>
                        </h3>
                        <div class="law-meta">
                            <span><?= date('d.m.Y', strtotime($p['created_at'])) ?></span>
                            <?php if ($p['file_path']): ?>
                                <span><svg class="svg-icon" style="width:0.9rem; height:0.9rem;" viewBox="0 0 24 24"><path d="M16.5 6v11.5a4 4 0 1 1-4-4V5a2.5 2.5 0 1 1 5 0v10.5a5.5 5.5 0 1 1-11 0V6H8v9.5a4 4 0 1 0 8 0V6h-1.5z"/></svg> Файл</span>
                            <?php endif; ?>
                        </div>
                    </div>
                </a>

                <?php if ($canManage): ?>
                    <div class="owner-actions" style="position: static; opacity: 1; pointer-events: auto; display:flex; gap:.3rem;">
                        <form method="POST" style="display:inline;">
                            <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
                            <input type="hidden" name="id" value="<?= $p['id'] ?>">
                            <input type="hidden" name="action" value="<?= $p['is_pinned'] ? 'unpin_post' : 'pin_post' ?>">
                            <button type="submit" class="owner-btn" title="<?= $p['is_pinned'] ? 'Відкріпити' : 'Закріпити' ?>">
                                <svg class="svg-icon" viewBox="0 0 24 24"><path d="M14 4v5h1v2h-1v9h-2v-9H11V9h1V4h2z"/></svg>
                            </button>
                        </form>
                        <button type="button" class="owner-btn delete-btn" title="Видалити закон" onclick="openDeletePost(<?= $p['id'] ?>, <?= htmlspecialchars(json_encode($p['title']), ENT_QUOTES) ?>)">
                            <svg class="svg-icon" viewBox="0 0 24 24"><path d="M6 19c0 1.1.9 2 2 2h8c1.1 0 2-.9 2-2V7H6v12zM19 4h-3.5l-1-1h-5l-1 1H5v2h14V4z"/></svg>
                        </button>
                    </div>
                <?php endif; ?>
            </div>
        <?php endforeach; endif; ?>
    </div>
</main>

<?php if ($canManage): ?>
<div id="createPostModal" class="modal-overlay">
    <div class="modal-content" style="max-width: 750px;">
        <div class="modal-header">
            <h2>Новий закон</h2>
            <button type="button" class="modal-close" onclick="closeModal('createPostModal')"><svg class="svg-icon" viewBox="0 0 24 24"><path d="M19 6.41L17.59 5 12 10.59 6.41 5 5 6.41 10.59 12 5 17.59 6.41 19 12 13.41 17.59 19 19 17.59 13.41 12z"/></svg></button>
        </div>
        <form method="POST" enctype="multipart/form-data" id="lawForm">
            <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
            <input type="hidden" name="action" value="create_post">
            <input type="hidden" name="content" id="hiddenContent">

            <div class="input-group">
                <label>Назва закону</label>
                <input type="text" name="title" required>
            </div>

            <div class="input-group">
                <label>Текст закону</label>
                <div class="rich-editor-wrapper" style="border:1px solid var(--border-default); border-radius:var(--r-sm); overflow:hidden;">
                    <div class="rich-toolbar" style="display:flex; flex-wrap:wrap; padding:0.5rem; gap:0.2rem; background:var(--bg-surface); border-bottom:1px solid var(--border-light);">
                        <button type="button" class="rich-btn" onclick="execCmd('bold')" title="Жирний"><b>B</b></button>
                        <button type="button" class="rich-btn" onclick="execCmd('italic')" title="Курсив"><i>I</i></button>
                        <button type="button" class="rich-btn" onclick="execCmd('underline')" title="Підкреслений"><u>U</u></button>
                        <button type="button" class="rich-btn" onclick="execCmd('formatBlock','<h2>')">H1</button>
                        <button type="button" class="rich-btn" onclick="execCmd('formatBlock','<h3>')">H2</button>
                        <button type="button" class="rich-btn" onclick="execCmd('formatBlock','<p>')">P</button>
                        <button type="button" class="rich-btn" onclick="execCmd('insertUnorderedList')">•</button>
                        <button type="button" class="rich-btn" onclick="execCmd('insertOrderedList')">1.</button>
                        <button type="button" class="rich-btn" onclick="execCmd('removeFormat')">✕</button>
                    </div>
                    <div class="rich-editor" id="editor" contenteditable="true" style="min-height:200px; max-height:350px; overflow-y:auto; padding:1rem; outline:none;" data-placeholder="Введіть текст закону..."></div>
                </div>
            </div>

            <div class="input-group">
                <label>Файл (необов'язково)</label>
                <input type="file" name="file" accept=".pdf,.doc,.docx,.jpg,.png">
            </div>
            <div class="modal-actions">
                <button type="button" class="btn-cancel" onclick="closeModal('createPostModal')">Скасувати</button>
                <button type="submit" class="btn-publish" onclick="prepareContent()">Опублікувати</button>
            </div>
        </form>
    </div>
</div>

<div id="deletePostModal" class="modal-overlay">
    <div class="modal-content" style="max-width: 480px;">
        <div class="modal-header">
            <h2>Видалити закон?</h2>
            <button type="button" class="modal-close" onclick="closeModal('deletePostModal')"><svg class="svg-icon" viewBox="0 0 24 24"><path d="M19 6.41L17.59 5 12 10.59 6.41 5 5 6.41 10.59 12 5 17.59 6.41 19 12 13.41 17.59 19 19 17.59 13.41 12z"/></svg></button>
        </div>
        <form method="POST">
            <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
            <input type="hidden" name="action" value="delete_post">
            <input type="hidden" name="id" id="deletePostId">
            <p style="margin-bottom:1rem;">Ви впевнені, що хочете видалити <strong id="deletePostTitle"></strong>?</p>
            <div class="modal-actions">
                <button type="button" class="btn-cancel" onclick="closeModal('deletePostModal')">Скасувати</button>
                <button type="submit" class="btn-danger">Видалити</button>
            </div>
        </form>
    </div>
</div>

<script>
function openModal(id){document.getElementById(id).classList.add('active');}
function closeModal(id){document.getElementById(id).classList.remove('active');}
function openDeletePost(id,title){document.getElementById('deletePostId').value=id;document.getElementById('deletePostTitle').textContent='«'+title+'»';openModal('deletePostModal');}
function execCmd(command, value = null) { document.execCommand(command, false, value); document.getElementById('editor').focus(); }
function prepareContent() { document.getElementById('hiddenContent').value = document.getElementById('editor').innerHTML; }
</script>
<?php endif; ?>

<?php require 'includes/footer.php'; ?>
</body>
</html>
