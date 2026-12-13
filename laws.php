<?php
require 'db.php';

/* ====== ДІЇ ГУБЕРНАТОРА ====== */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && (isGovernor() || can('can_create_laws')) && csrf_check($_POST['csrf'] ?? null)) {
    $action = $_POST['action'] ?? '';

    if ($action === 'create_law') {
        $title   = trim($_POST['title'] ?? '');
        $content = trim($_POST['content'] ?? '');
        $file_path = null;
        $uploadFailed = false;

        if (isset($_FILES['file']) && $_FILES['file']['error'] == 0) {
            try { $file_path = security_store_upload($_FILES['file'], ['pdf','doc','docx','jpg','jpeg','png'], 50 * 1024 * 1024, 'laws'); }
            catch (RuntimeException $e) { $uploadFailed = true; $_SESSION['flash_msg'] = ['type'=>'error','text'=>$e->getMessage()]; }
        }

        if (!$uploadFailed && $title !== '' && $content !== '') {
            $content = security_sanitize_rich_html($content);

            $pdo->prepare("INSERT INTO law_posts (topic_id, title, content, file_path) VALUES (1, ?, ?, ?)")
                ->execute([$title, $content, $file_path]);
            log_activity($pdo, $_SESSION['user_id'], 'created', (int)$pdo->lastInsertId(), 'Закон: ' . $title, 'law');
        }
    }

    if ($action === 'delete_law') {
        $id = (int)$_POST['id'];
        $check = $pdo->prepare("SELECT file_path FROM law_posts WHERE id = ?");
        $check->execute([$id]);
        $row = $check->fetch();
        if ($row && !empty($row['file_path']) && file_exists($row['file_path'])) unlink($row['file_path']);
        $pdo->prepare("DELETE FROM law_posts WHERE id = ?")->execute([$id]);
        log_activity($pdo, $_SESSION['user_id'], 'deleted', $id, 'Закон #' . $id, 'law');
    }

    if ($action === 'pin_law' || $action === 'unpin_law') {
        $id  = (int)$_POST['id'];
        $val = $action === 'pin_law' ? 1 : 0;
        $pdo->prepare("UPDATE law_posts SET is_pinned = ? WHERE id = ?")->execute([$val, $id]);
    }

    header("Location: laws.php"); exit;
}

/* ====== СПИСОК ====== */
$laws = $pdo->query("SELECT id, title, is_pinned, created_at, views, file_path FROM law_posts ORDER BY is_pinned DESC, created_at DESC")->fetchAll();

$constitution = $codes = $otherLaws = [];
foreach ($laws as $l) {
    $t = mb_strtolower($l['title'], 'UTF-8');
    if (mb_strpos($t, 'конституція') !== false) $constitution[] = $l;
    elseif (mb_strpos($t, 'кодекс') !== false) $codes[] = $l;
    else $otherLaws[] = $l;
}

$topics = [
    'constitution' => ['id' => 'constitution', 'title' => 'Конституція', 'class' => 'constitution',
        'icon' => '<path d="M12 1L3 5v6c0 5.55 3.84 10.74 9 12 5.16-1.26 9-6.45 9-12V5l-9-4z"/>', 'items' => $constitution],
    'codes' => ['id' => 'codes', 'title' => 'Кодекси', 'class' => 'codes',
        'icon' => '<path d="M18 2H6c-1.1 0-2 .9-2 2v16c0 1.1.9 2 2 2h12c1.1 0 2-.9 2-2V4c0-1.1-.9-2-2-2zM6 4h5v8l-2.5-1.5L6 12V4z"/>', 'items' => $codes],
    'other' => ['id' => 'other', 'title' => 'Закони', 'class' => 'other',
        'icon' => '<path d="M14 2H6c-1.1 0-1.99.9-1.99 2L4 20c0 1.1.89 2 1.99 2H18c1.1 0 2-.9 2-2V8l-6-6z"/>', 'items' => $otherLaws],
];

$canManage = isLoggedIn() && (isGovernor() || can('can_create_laws'));

$pageTitle = 'Довідник законів';
$active = 'laws';
require 'includes/header.php';
?>

<style>
    .topics-controls { display:flex; align-items:center; justify-content:flex-end; flex-wrap:wrap; gap:.75rem; margin-bottom:1.5rem; }
    .btn-reset-order { display:inline-flex; align-items:center; gap:.4rem; padding:.5rem 1rem; background:var(--bg-surface); color:var(--text-secondary); border:1px solid var(--border-default); border-radius:var(--r-sm); font-size:.85rem; font-weight:500; cursor:pointer; transition:all .2s; }
    .btn-reset-order:hover { background:var(--accent-soft-2); border-color:var(--accent-primary); color:var(--accent-light); }
    .btn-reset-order .svg-icon { width:1rem; height:1rem; }

    .law-topic-section { margin-bottom:2.5rem; }
    .law-topic-header { display:flex; align-items:center; gap:.8rem; padding:1rem 1.4rem; margin-bottom:1rem; background:var(--bg-card); border:1px solid var(--border-light); border-left:5px solid var(--accent-primary); border-radius:var(--r-md); box-shadow:var(--shadow-sm); }
    .law-topic-header .topic-icon { width:44px; height:44px; border-radius:var(--r-sm); background:var(--navy); color:var(--brass); display:flex; align-items:center; justify-content:center; flex-shrink:0; }
    .law-topic-header .topic-icon .svg-icon { width:1.5rem; height:1.5rem; }
    .law-topic-header h2 { margin:0; font-size:1.4rem; font-family:var(--font-heading); color:var(--text-main); }
    .law-topic-header .topic-count { margin-left:auto; font-size:.85rem; font-weight:600; color:var(--accent-light); background:var(--accent-soft-2); padding:.3rem .8rem; border-radius:50px; }
    .law-topic-section.constitution .law-topic-header { border-left-color:var(--gold-fill); }
    .law-topic-section.constitution .law-topic-header .topic-icon { background:var(--gold-soft); color:var(--gold-primary); }
    .law-topic-section.constitution .law-topic-header .topic-count { color:var(--gold-primary); background:var(--gold-soft); }
    .law-topic-section.other .law-topic-header { border-left-color:var(--success-primary); }
    .law-topic-section.other .law-topic-header .topic-icon { background:var(--success-soft); color:var(--success-primary); }
    .law-topic-section.other .law-topic-header .topic-count { color:var(--success-primary); background:var(--success-soft); }

    .law-topic-empty { padding:1.2rem 1.4rem; background:var(--bg-surface); border:1px dashed var(--border-default); border-radius:var(--r-sm); color:var(--text-muted); font-size:.92rem; text-align:center; }

    .law-order-controls { display:flex; flex-direction:column; gap:2px; margin-right:.5rem; opacity:.6; transition:opacity .2s; }
    .law-item:hover .law-order-controls { opacity:1; }
    .order-btn { width:24px; height:24px; border-radius:4px; border:1px solid transparent; background:transparent; color:var(--text-muted); display:inline-flex; align-items:center; justify-content:center; cursor:pointer; transition:all .2s; padding:0; }
    .order-btn:hover:not(:disabled) { background:var(--accent-soft-2); color:var(--accent-light); border-color:var(--accent-primary); }
    .order-btn:disabled { opacity:.2; cursor:not-allowed; }
    .order-btn .svg-icon { width:1.1rem; height:1.1rem; }

    .pin-mini { width:1rem; height:1rem; color:var(--gold-primary); margin-right:.4rem; }

    /* Rich editor */
    .rich-editor-wrapper { border: 1px solid var(--border-default); border-radius: var(--r-sm); background: var(--bg-input); overflow: hidden; display: flex; flex-direction: column; }
    .rich-toolbar { display: flex; flex-wrap: wrap; gap: 0.2rem; padding: 0.5rem; background: var(--bg-surface); border-bottom: 1px solid var(--border-light); }
    .rich-btn { display: inline-flex !important; align-items: center; justify-content: center; width: 32px !important; height: 32px !important; padding: 0 !important; background: transparent !important; color: var(--text-secondary) !important; border: 1px solid transparent !important; border-radius: var(--r-xs) !important; cursor: pointer; transition: all 0.2s; box-shadow: none !important; font-size: 0.9rem; font-weight: 600; }
    .rich-btn:hover { background: var(--bg-card-hover) !important; color: var(--text-main) !important; border-color: var(--border-light) !important; }
    .rich-btn .svg-icon { width: 1.1rem; height: 1.1rem; }
    .rich-btn.html-toggle-btn { width: auto !important; padding: 0 0.6rem !important; font-family: var(--font-mono); font-size: 0.85rem; }
    .rich-btn.html-toggle-btn.active { background: var(--accent-primary) !important; color: #fff !important; }
    .rich-divider { width: 1px; background: var(--border-default); margin: 0.2rem 0.4rem; }
    .rich-editor { min-height: 200px; max-height: 350px; overflow-y: auto; padding: 1rem; color: var(--text-main); font-family: var(--font-heading); font-size: 1.05rem; line-height: 1.6; outline: none; }
    .rich-editor:empty:before { content: attr(data-placeholder); color: var(--text-disabled); font-family: var(--font-main); font-size: 0.95rem; pointer-events: none; display: block; }
    .html-source-textarea { display: none; width: 100%; min-height: 200px; max-height: 350px; padding: 1rem; background: var(--bg-input); color: var(--text-main); border: none; outline: none; font-family: var(--font-mono); font-size: 0.85rem; line-height: 1.5; resize: vertical; }

    .file-input { display: none; }
    .file-label { display: flex; align-items: center; gap: 0.6rem; padding: 0.6rem 1rem; background: var(--bg-surface); border: 1px dashed var(--border-hover); border-radius: var(--r-sm); color: var(--accent-light); font-weight: 500; cursor: pointer; transition: all 0.2s; font-size: 0.9rem; }
    .file-label:hover { background: var(--accent-soft); border-color: var(--accent-primary); }
    .file-label .svg-icon { width: 1.2rem; height: 1.2rem; }
</style>

<main class="container">
    <div class="page-header" style="display:flex;justify-content:space-between;align-items:flex-end;flex-wrap:wrap;gap:1rem;">
        <div>
            <h1>
                <svg class="svg-icon" viewBox="0 0 24 24"><path d="M14 2H6c-1.1 0-1.99.9-1.99 2L4 20c0 1.1.89 2 1.99 2H18c1.1 0 2-.9 2-2V8l-6-6z"/></svg>
                Довідник законів
            </h1>
            <p class="page-desc">Офіційні акти та нормативні документи.</p>
        </div>
        <?php if ($canManage): ?>
            <button class="btn-create" onclick="openModal('createLawModal')">
                <svg class="svg-icon" viewBox="0 0 24 24"><path d="M19 13h-6v6h-2v-6H5v-2h6V5h2v6h6v2z"/></svg>
                Створити закон
            </button>
        <?php endif; ?>
    </div>

    <?php if (empty($laws)): ?>
        <div class="empty-news" style="text-align:center;padding:3rem;background:var(--bg-card);border:1px dashed var(--border-default);border-radius:var(--r-lg);">
            <h3>Законів ще немає</h3>
            <p>Коли губернатор додасть перші документи, вони з'являться тут.</p>
        </div>
    <?php else: ?>
        <div class="topics-controls">
            <button type="button" class="btn-reset-order" onclick="resetOrder()">
                <svg class="svg-icon" viewBox="0 0 24 24"><path d="M12 5V1L7 6l5 5V7c3.31 0 6 2.69 6 6s-2.69 6-6 6-6-2.69-6-6H4c0 4.42 3.58 8 8 8s8-3.58 8-8-3.58-8-8-8z"/></svg>
                Скинути порядок
            </button>
        </div>

        <div id="topicsContainer">
            <?php foreach ($topics as $topicKey => $topic): ?>
                <section class="law-topic-section <?= $topic['class'] ?>" data-topic-id="<?= $topicKey ?>">
                    <div class="law-topic-header">
                        <div class="topic-icon"><svg class="svg-icon" viewBox="0 0 24 24"><?= $topic['icon'] ?></svg></div>
                        <h2><?= htmlspecialchars($topic['title']) ?></h2>
                        <span class="topic-count"><?= count($topic['items']) ?></span>
                    </div>

                    <?php if (empty($topic['items'])): ?>
                        <div class="law-topic-empty">У цій темі ще немає документів.</div>
                    <?php else: ?>
                        <div class="laws-list" data-topic="<?= $topicKey ?>">
                            <?php foreach ($topic['items'] as $l): ?>
                                <div class="law-item" data-law-id="<?= $l['id'] ?>" style="align-items:center; display:flex; gap:.8rem; padding:1rem 1.1rem; background:var(--bg-card); border:1px solid var(--border-light); border-radius:var(--r-sm);">
                                    <div class="law-order-controls">
                                        <button type="button" class="order-btn move-law-up" title="Вгору" onclick="moveLaw(this,-1)">
                                            <svg class="svg-icon" viewBox="0 0 24 24"><path d="M7.41 15.41L12 10.83l4.59 4.58L18 14l-6-6-6 6z"/></svg>
                                        </button>
                                        <button type="button" class="order-btn move-law-down" title="Вниз" onclick="moveLaw(this,1)">
                                            <svg class="svg-icon" viewBox="0 0 24 24"><path d="M7.41 8.59L12 13.17l4.59-4.58L18 10l-6 6-6-6z"/></svg>
                                        </button>
                                    </div>

                                    <a href="law_view.php?id=<?= $l['id'] ?>" style="display:flex;flex:1;text-decoration:none;color:inherit;gap:1rem;">
                                        <svg class="svg-icon law-icon" viewBox="0 0 24 24"><path d="M14 2H6c-1.1 0-1.99.9-1.99 2L4 20c0 1.1.89 2 1.99 2H18c1.1 0 2-.9 2-2V8l-6-6z"/></svg>
                                        <div class="law-body">
                                            <h3 style="margin-bottom:.2rem;">
                                                <?php if ($l['is_pinned']): ?>
                                                    <svg class="svg-icon pin-mini" viewBox="0 0 24 24"><path d="M14 4v5h1v2h-1v9h-2v-9H11V9h1V4h2z"/></svg>
                                                <?php endif; ?>
                                                <?= htmlspecialchars($l['title']) ?>
                                            </h3>
                                            <div class="law-meta">
                                                <span><?= date('d.m.Y', strtotime($l['created_at'])) ?></span>
                                                <span><svg class="svg-icon" style="width:.9rem;height:.9rem;" viewBox="0 0 24 24"><path d="M12 4.5C7 4.5 2.73 7.61 1 12c1.73 4.39 6 7.5 11 7.5s9.27-3.11 11-7.5c-1.73-4.39-6-7.5-11-7.5z"/></svg> <?= (int)$l['views'] ?></span>
                                                <?php if ($l['file_path']): ?>
                                                    <span><svg class="svg-icon" style="width:.9rem;height:.9rem;" viewBox="0 0 24 24"><path d="M16.5 6v11.5a4 4 0 1 1-4-4V5a2.5 2.5 0 1 1 5 0v10.5a5.5 5.5 0 1 1-11 0V6H8v9.5a4 4 0 1 0 8 0V6h-1.5z"/></svg> Файл</span>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                    </a>

                                    <?php if ($canManage): ?>
                                        <div class="owner-actions" style="position:static;opacity:1;pointer-events:auto; display:flex; gap:.3rem;">
                                            <form method="POST" style="display:inline;">
                                                <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
                                                <input type="hidden" name="id" value="<?= $l['id'] ?>">
                                                <input type="hidden" name="action" value="<?= $l['is_pinned'] ? 'unpin_law' : 'pin_law' ?>">
                                                <button type="submit" class="owner-btn" title="<?= $l['is_pinned'] ? 'Відкріпити' : 'Закріпити' ?>">
                                                    <svg class="svg-icon" viewBox="0 0 24 24"><path d="M14 4v5h1v2h-1v9h-2v-9H11V9h1V4h2z"/></svg>
                                                </button>
                                            </form>
                                            <button type="button" class="owner-btn delete-btn" title="Видалити" onclick="openDeleteLaw(<?= $l['id'] ?>, <?= htmlspecialchars(json_encode($l['title']), ENT_QUOTES) ?>)">
                                                <svg class="svg-icon" viewBox="0 0 24 24"><path d="M6 19c0 1.1.9 2 2 2h8c1.1 0 2-.9 2-2V7H6v12zM19 4h-3.5l-1-1h-5l-1 1H5v2h14V4z"/></svg>
                                            </button>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </section>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</main>

<?php if ($canManage): ?>
<div id="createLawModal" class="modal-overlay">
    <div class="modal-content" style="max-width:800px;">
        <div class="modal-header">
            <h2><svg class="svg-icon" viewBox="0 0 24 24"><path d="M14 2H6c-1.1 0-1.99.9-1.99 2L4 20c0 1.1.89 2 1.99 2H18c1.1 0 2-.9 2-2V8l-6-6z"/></svg>Створити закон</h2>
            <button type="button" class="modal-close" onclick="closeModal('createLawModal')"><svg class="svg-icon" viewBox="0 0 24 24"><path d="M19 6.41L17.59 5 12 10.59 6.41 5 5 6.41 10.59 12 5 17.59 6.41 19 12 13.41 17.59 19 19 17.59 13.41 12z"/></svg></button>
        </div>
        <form method="POST" enctype="multipart/form-data" onsubmit="return prepareContent()">
            <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
            <input type="hidden" name="action" value="create_law">
            <input type="hidden" name="content" id="hiddenContent">

            <div class="input-group">
                <label>Назва закону</label>
                <input type="text" name="title" required placeholder="Наприклад: Конституція Штату Сан-Андреас">
            </div>

            <div class="input-group">
                <label>Текст закону</label>
                <div class="rich-editor-wrapper">
                    <div class="rich-toolbar">
                        <button type="button" class="rich-btn" onclick="execCmd('bold')" title="Жирний"><b>B</b></button>
                        <button type="button" class="rich-btn" onclick="execCmd('italic')" title="Курсив"><i>I</i></button>
                        <button type="button" class="rich-btn" onclick="execCmd('underline')" title="Підкреслений"><u>U</u></button>
                        <div class="rich-divider"></div>
                        <button type="button" class="rich-btn" onclick="execCmd('formatBlock','<h2>')" title="Заголовок 1">H1</button>
                        <button type="button" class="rich-btn" onclick="execCmd('formatBlock','<h3>')" title="Заголовок 2">H2</button>
                        <button type="button" class="rich-btn" onclick="execCmd('formatBlock','<p>')" title="Звичайний текст">P</button>
                        <div class="rich-divider"></div>
                        <button type="button" class="rich-btn" onclick="execCmd('insertUnorderedList')" title="Маркований список"><svg class="svg-icon" viewBox="0 0 24 24"><path d="M4 10.5c-.83 0-1.5.67-1.5 1.5s.67 1.5 1.5 1.5 1.5-.67 1.5-1.5-.67-1.5-1.5-1.5zM7 19h14v-2H7v2zm0-6h14v-2H7v2zm0-8v2h14V5H7z"/></svg></button>
                        <button type="button" class="rich-btn" onclick="execCmd('insertOrderedList')" title="Нумерований список"><svg class="svg-icon" viewBox="0 0 24 24"><path d="M2 17h2v.5H3v1h1v.5H2v1h3v-4H2v1zm1-9h1V4H2v1h1v3zm-1 3h1.8L2 13.1v.9h3v-1H3.2L5 10.9V10H2v1zm5-6v2h14V5H7zm0 14h14v-2H7v2zm0-6h14v-2H7v2z"/></svg></button>
                        <div class="rich-divider"></div>
                        <button type="button" class="rich-btn" onclick="execCmd('removeFormat')" title="Очистити форматування"><svg class="svg-icon" viewBox="0 0 24 24"><path d="M3.27 5L2 6.27l6.97 6.97L6.5 19h3l1.57-3.66L16.73 21 18 19.73 3.55 5.27 3.27 5z"/></svg></button>
                        <div class="rich-divider" style="margin-left:auto;"></div>
                        <button type="button" class="rich-btn html-toggle-btn" id="htmlToggleBtn" onclick="toggleHtmlSource()" title="Режим HTML-коду">&lt;/&gt; HTML</button>
                    </div>
                    <div class="rich-editor" id="lawEditor" contenteditable="true" data-placeholder="Почніть писати текст закону тут..."></div>
                    <textarea class="html-source-textarea" id="htmlSource" spellcheck="false"></textarea>
                </div>
            </div>

            <div class="input-group">
                <label>Файл (необов'язково)</label>
                <div class="file-upload-wrapper">
                    <input type="file" name="file" id="lawFileInput" accept=".pdf,.doc,.docx,.jpg,.png" class="file-input">
                    <label for="lawFileInput" class="file-label">
                        <svg class="svg-icon" viewBox="0 0 24 24"><path d="M9 16h6v-6h4l-7-7-7 7h4zm-4 2h14v2H5z"/></svg>
                        <span id="lawFileDisplay">Прикріпити файл...</span>
                    </label>
                </div>
            </div>
            <div class="modal-actions">
                <button type="button" class="btn-cancel" onclick="closeModal('createLawModal')">Скасувати</button>
                <button type="submit" class="btn-publish">Опублікувати</button>
            </div>
        </form>
    </div>
</div>

<div id="deleteLawModal" class="modal-overlay">
    <div class="modal-content modal-content-small">
        <div class="modal-header">
            <h2>Видалити закон?</h2>
            <button class="modal-close" onclick="closeModal('deleteLawModal')"><svg class="svg-icon" viewBox="0 0 24 24"><path d="M19 6.41L17.59 5 12 10.59 6.41 5 5 6.41 10.59 12 5 17.59 6.41 19 12 13.41 17.59 19 19 17.59 13.41 12z"/></svg></button>
        </div>
        <form method="POST">
            <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
            <input type="hidden" name="action" value="delete_law">
            <input type="hidden" name="id" id="deleteLawId">
            <p style="margin-bottom:1rem;">Ви впевнені, що хочете видалити <strong id="deleteLawTitle"></strong>?</p>
            <div class="modal-actions">
                <button type="button" class="btn-cancel" onclick="closeModal('deleteLawModal')">Скасувати</button>
                <button type="submit" class="btn-danger">Видалити</button>
            </div>
        </form>
    </div>
</div>

<script>
function openModal(id){document.getElementById(id).classList.add('active');document.body.style.overflow='hidden';}
function closeModal(id){document.getElementById(id).classList.remove('active');document.body.style.overflow='';}
document.getElementById('deleteLawModal')?.addEventListener('click',function(e){if(e.target===this)closeModal('deleteLawModal');});
function openDeleteLaw(id,title){document.getElementById('deleteLawId').value=id;document.getElementById('deleteLawTitle').textContent='«'+title+'»';openModal('deleteLawModal');}
document.getElementById('lawFileInput')?.addEventListener('change',function(e){document.getElementById('lawFileDisplay').textContent=e.target.files[0]?e.target.files[0].name:'Прикріпити файл...';});

function execCmd(command, value = null) { document.execCommand(command, false, value); document.getElementById('lawEditor').focus(); }

let isHtmlMode = false;
function toggleHtmlSource() {
    const editor = document.getElementById('lawEditor');
    const source = document.getElementById('htmlSource');
    const btn = document.getElementById('htmlToggleBtn');
    if (!isHtmlMode) {
        source.value = editor.innerHTML;
        editor.style.display = 'none';
        source.style.display = 'block';
        btn.classList.add('active');
        isHtmlMode = true;
    } else {
        editor.innerHTML = source.value;
        source.style.display = 'none';
        editor.style.display = 'block';
        btn.classList.remove('active');
        isHtmlMode = false;
    }
}
function prepareContent() {
    const editor = document.getElementById('lawEditor');
    const source = document.getElementById('htmlSource');
    const hidden = document.getElementById('hiddenContent');
    hidden.value = isHtmlMode ? source.value : editor.innerHTML;
    if (hidden.value.trim() === '') { alert('Будь ласка, введіть текст закону.'); return false; }
    return true;
}

/* Порядок */
(function() {
    const STORAGE_KEY = 'laws_items_order';
    function getSavedOrder() { try { return JSON.parse(localStorage.getItem(STORAGE_KEY) || '{}'); } catch(e) { return {}; } }
    function saveOrder() {
        const order = {};
        document.querySelectorAll('.laws-list').forEach(list => {
            order[list.dataset.topic] = Array.from(list.querySelectorAll('.law-item')).map(el => el.dataset.lawId);
        });
        localStorage.setItem(STORAGE_KEY, JSON.stringify(order));
    }
    function applyOrder() {
        const order = getSavedOrder();
        document.querySelectorAll('.laws-list').forEach(list => {
            const savedIds = order[list.dataset.topic];
            if (!savedIds) return;
            const map = new Map(Array.from(list.querySelectorAll('.law-item')).map(el => [el.dataset.lawId, el]));
            savedIds.forEach(id => { if (map.has(id)) { list.appendChild(map.get(id)); map.delete(id); } });
            map.forEach(el => list.appendChild(el));
        });
    }
    window.updateMoveButtons = function() {
        document.querySelectorAll('.laws-list').forEach(list => {
            const items = Array.from(list.querySelectorAll('.law-item'));
            items.forEach((item, index) => {
                const up = item.querySelector('.move-law-up');
                const down = item.querySelector('.move-law-down');
                if (up) up.disabled = index === 0;
                if (down) down.disabled = index === items.length - 1;
            });
        });
    };
    window.moveLaw = function(btn, direction) {
        const item = btn.closest('.law-item');
        const list = item.parentNode;
        if (direction === -1 && item.previousElementSibling) list.insertBefore(item, item.previousElementSibling);
        else if (direction === 1 && item.nextElementSibling) list.insertBefore(item.nextElementSibling, item);
        saveOrder(); updateMoveButtons();
    };
    window.resetOrder = function() { localStorage.removeItem(STORAGE_KEY); window.location.reload(); };
    applyOrder(); updateMoveButtons();
})();
</script>
<?php endif; ?>

<?php require 'includes/footer.php'; ?>
</body>
</html>
