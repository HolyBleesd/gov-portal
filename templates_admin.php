<?php
require 'db.php';
require_once __DIR__ . '/includes/court_docket.php';
if (!isGovernor() && !can('can_manage_settings')) { court_render_access_page('Немає доступу до шаблонів', 'Керування офіційними шаблонами доступне лише адміністратору або користувачу з відповідним дозволом.', 403, 'index.php', 'На головну'); }

$slugList = ['government','prosecutor','court','fib','lspd','lscsd','ems','usss','court_orders','precedents'];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && csrf_check($_POST['csrf'] ?? null)) {
    $action = $_POST['action'] ?? '';

    if ($action === 'create' || $action === 'edit') {
        $id = (int)($_POST['id'] ?? 0);
        $agency = $_POST['agency_slug'] ?? 'government';
        $docType = $_POST['doc_type'] ?? 'decree';
        $name = trim($_POST['name'] ?? '');
        $body = trim($_POST['body'] ?? '');
        $required_permission = $_POST['required_permission'] ?? 'can_post_decree';
        $allowedDocTypes = ['decree', 'order', 'ukase', 'warrant', 'motion'];

        if ($name !== '' && $body !== '' && in_array($agency, $slugList, true) && in_array($docType, $allowedDocTypes, true)) {
            if ($action === 'create') {
                $pdo->prepare("INSERT INTO document_templates (agency_slug, doc_type, name, body, created_by, required_permission) VALUES (?, ?, ?, ?, ?, ?)")
                    ->execute([$agency, $docType, $name, $body, $_SESSION['user_id'], $required_permission]);
                $_SESSION['flash_msg'] = 'Шаблон створено.';
            } else {
                $pdo->prepare("UPDATE document_templates SET agency_slug = ?, doc_type = ?, name = ?, body = ?, required_permission = ? WHERE id = ?")
                    ->execute([$agency, $docType, $name, $body, $required_permission, $id]);
                $_SESSION['flash_msg'] = 'Шаблон оновлено.';
            }
        }
    }

    if ($action === 'delete') {
        $id = (int)$_POST['id'];
        $pdo->prepare("DELETE FROM document_templates WHERE id = ?")->execute([$id]);
        $_SESSION['flash_msg'] = 'Шаблон видалено.';
    }

    header("Location: templates_admin.php"); exit;
}

$templates = [];
try {
    $stmt = $pdo->query("SELECT t.*, u.username FROM document_templates t JOIN users u ON t.created_by = u.id ORDER BY t.agency_slug ASC, t.name ASC");
    $templates = $stmt->fetchAll();
} catch (PDOException $e) {}

$flash = $_SESSION['flash_msg'] ?? null;
unset($_SESSION['flash_msg']);

$pageTitle = 'Офіційні форми';
$active = 'templates';
require 'includes/header.php';
?>

<style>
    .tpl-page { max-width: 1100px; margin: 2.5rem auto; padding: 0 1.5rem; }
    .tpl-head { display: flex; justify-content: space-between; align-items: flex-end; flex-wrap: wrap; gap: 1rem; margin-bottom: 2rem; }
    .tpl-head h1 { display: flex; align-items: center; gap: 0.7rem; font-size: 1.7rem; margin: 0 0 0.4rem; font-family: var(--font-heading); }
    .tpl-head h1 svg { width: 26px; height: 26px; stroke-width: 1.75; color: var(--accent-primary); }
    .tpl-head p { color: var(--text-muted); font-size: 0.95rem; margin: 0; }
    .tpl-btn-primary { display: inline-flex; align-items: center; gap: 0.4rem; padding: 0.6rem 1.2rem; border-radius: 8px; background: var(--accent-primary); color: #fff; text-decoration: none; font-size: 0.87rem; font-weight: 500; border: none; cursor: pointer; font-family: inherit; transition: 0.2s; }
    .tpl-btn-primary:hover { background: var(--accent-hover); color: #fff; text-decoration: none; transform: translateY(-1px); }

    .tpl-list { display: flex; flex-direction: column; gap: 0.8rem; }
    .tpl-card { display: flex; justify-content: space-between; align-items: flex-start; gap: 1rem; padding: 1.2rem 1.5rem; background: var(--bg-card); border: 1px solid var(--border-light); border-radius: 12px; box-shadow: var(--shadow-sm); }
    .tpl-card-body { flex: 1; min-width: 0; }
    
    .tpl-badges { display: flex; gap: 0.5rem; margin-bottom: 0.5rem; flex-wrap: wrap; }
    .tpl-badge { display: inline-block; font-size: 0.7rem; font-weight: 700; text-transform: uppercase; letter-spacing: 0.3px; padding: 0.2rem 0.6rem; border-radius: 4px; }
    .tpl-badge.agency { background: var(--accent-soft-2); color: var(--accent-light); }
    .tpl-badge.type { background: var(--bg-surface); color: var(--text-main); border: 1px solid var(--border-light); }
    
    .tpl-name { font-size: 1.1rem; font-weight: 600; color: var(--text-main); margin-bottom: 0.3rem; }
    .tpl-meta { font-size: 0.8rem; color: var(--text-muted); display: flex; gap: 1rem; }
    
    .tpl-actions { display: flex; gap: 0.4rem; flex-shrink: 0; }
    .tpl-action-btn { width: 36px; height: 36px; border-radius: 8px; border: 1px solid var(--border-light); background: var(--bg-surface); color: var(--text-muted); display: inline-flex; align-items: center; justify-content: center; cursor: pointer; transition: all 0.2s; }
    .tpl-action-btn:hover { color: var(--accent-light); border-color: var(--border-hover); }
    .tpl-action-btn.danger:hover { color: #ef4444; border-color: rgba(239,68,68,0.4); background: rgba(239,68,68,0.1); }

    .tpl-empty { padding: 4rem 1rem; text-align: center; color: var(--text-muted); background: var(--bg-card); border: 1px dashed var(--border-default); border-radius: 12px; }

    /* Modal */
    .tpl-modal { position: fixed; inset: 0; z-index: 2000; display: none; align-items: center; justify-content: center; background: rgba(0,0,0,0.8); backdrop-filter: blur(8px); padding: 1rem; }
    .tpl-modal.active { display: flex; }
    .tpl-modal-content { background: var(--bg-card); border: 1px solid var(--border-light); border-radius: 16px; padding: 2rem; max-width: 750px; width: 100%; max-height: calc(100vh - 2rem); overflow-y: auto; }
    .tpl-modal-content h3 { margin: 0 0 1.5rem; font-size: 1.3rem; font-family: var(--font-heading); }
    
    .tpl-form-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 1rem; }
    .tpl-form-group { margin-bottom: 1rem; }
    .tpl-form-group label { display: block; font-size: 0.85rem; color: var(--text-secondary); margin-bottom: 0.4rem; font-weight: 500; }
    .tpl-form-group input, .tpl-form-group select, .tpl-form-group textarea { width: 100%; padding: 0.7rem; background: var(--bg-input); border: 1px solid var(--border-default); border-radius: 8px; color: var(--text-main); font-family: inherit; font-size: 0.9rem; box-sizing: border-box; }
    .tpl-form-group textarea { min-height: 200px; resize: vertical; font-family: var(--font-mono); font-size: 0.85rem; line-height: 1.5; }
    .tpl-form-group input:focus, .tpl-form-group select:focus, .tpl-form-group textarea:focus { border-color: var(--accent-primary); outline: none; box-shadow: 0 0 0 3px var(--accent-ring); }
    
    .tpl-modal-actions { display: flex; justify-content: flex-end; gap: 0.8rem; margin-top: 1.5rem; padding-top: 1rem; border-top: 1px solid var(--border-light); }
    .tpl-modal-actions button { padding: 0.7rem 1.4rem; border-radius: 8px; font-size: 0.9rem; font-weight: 600; cursor: pointer; font-family: inherit; border: 1px solid transparent; }
    .tpl-modal-actions .cancel { background: var(--bg-surface); color: var(--text-secondary); border-color: var(--border-default); }
    .tpl-modal-actions .save { background: var(--accent-primary); color: #fff; }

    .tpl-toast { position: fixed; bottom: 2rem; left: 50%; transform: translateX(-50%) translateY(20px); background: var(--bg-card); border: 1px solid var(--border-light); border-left: 3px solid #10b981; padding: 0.9rem 1.3rem; border-radius: 10px; box-shadow: 0 10px 30px rgba(0,0,0,0.4); z-index: 9999; opacity: 0; visibility: hidden; transition: all 0.35s; font-size: 0.9rem; color: var(--text-main); }
    .tpl-toast.show { opacity: 1; visibility: visible; transform: translateX(-50%) translateY(0); }
</style>

<main class="tpl-page">
    <div class="tpl-head">
        <div>
            <h1>
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6"/><path d="M8 13h2"/><path d="M8 17h8"/>
                </svg>
                Офіційні форми
            </h1>
            <p>Керування шаблонами документів для фракцій.</p>
        </div>
        <button type="button" class="tpl-btn-primary" onclick="openTplModal()">
            <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 5v14M5 12h14"/></svg>
            Новий шаблон
        </button>
    </div>

    <?php if (empty($templates)): ?>
        <div class="tpl-empty">Шаблонів поки що немає. Створіть перший!</div>
    <?php else: ?>
        <div class="tpl-list">
            <?php foreach ($templates as $t): ?>
                <div class="tpl-card">
                    <div class="tpl-card-body">
                        <div class="tpl-badges">
                            <span class="tpl-badge agency"><?= htmlspecialchars(agency_meta($t['agency_slug'])['title']) ?></span>
                            <span class="tpl-badge type">
                                <?= ['decree'=>'Постанова', 'order'=>'Наказ', 'ukase'=>'Указ', 'warrant'=>'Ордер', 'motion'=>'Клопотання'][$t['doc_type']] ?? 'Документ' ?>
                            </span>
                        </div>
                        <div class="tpl-name"><?= htmlspecialchars($t['name']) ?></div>
                        <div class="tpl-meta">
                            <span>Створив: <?= htmlspecialchars($t['username']) ?></span>
                            <span>Доступ: <?= htmlspecialchars($t['required_permission']) ?></span>
                        </div>
                    </div>
                    <div class="tpl-actions">
                        <button type="button" class="tpl-action-btn" title="Редагувати" onclick='editTpl(<?= json_encode($t, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?>)'>
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75"><path d="M3 17.25V21h3.75L17.81 9.94l-3.75-3.75L3 17.25z"/><path d="M20.71 7.04c.39-.39.39-1.02 0-1.41l-2.34-2.34c-.39-.39-1.02-.39-1.41 0l-1.83 1.83 3.75 3.75 1.83-1.83z"/></svg>
                        </button>
                        <form method="POST" style="display:inline;" data-confirm="Видалити шаблон?">
                            <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
                            <input type="hidden" name="action" value="delete">
                            <input type="hidden" name="id" value="<?= (int)$t['id'] ?>">
                            <button type="submit" class="tpl-action-btn danger" title="Видалити">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75"><path d="M3 6h18M19 6v14a2 2 0 01-2 2H7a2 2 0 01-2-2V6"/></svg>
                            </button>
                        </form>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</main>

<div class="tpl-modal" id="tplModal">
    <div class="tpl-modal-content">
        <h3 id="tplModalTitle">Новий шаблон</h3>
        <form method="POST" id="tplForm">
            <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
            <input type="hidden" name="action" id="tplAction" value="create">
            <input type="hidden" name="id" id="tplId" value="0">

            <div class="tpl-form-grid">
                <div class="tpl-form-group">
                    <label>Фракція / Відділ</label>
                    <select name="agency_slug" id="tplAgency" style="width: 100%;">
                        <?php foreach ($slugList as $s): ?>
                            <option value="<?= $s ?>"><?= htmlspecialchars(agency_meta($s)['title']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="tpl-form-group">
                    <label>Тип документа</label>
                    <select name="doc_type" id="tplDocType" style="width: 100%;">
                        <option value="decree">Постанова</option>
                        <option value="order">Наказ</option>
                        <option value="ukase">Указ</option>
                        <option value="warrant">Ордер</option>
                        <option value="motion">Клопотання</option>
                    </select>
                </div>
            </div>

            <div class="tpl-form-group">
                <label>Назва шаблону</label>
                <input type="text" name="name" id="tplName" required placeholder="Наприклад: Ордер на обшук">
            </div>

            <div class="tpl-form-group">
                <label>Хто може використовувати (Право доступу)</label>
                <select name="required_permission" id="tplPerm" style="width: 100%;">
                    <option value="can_post_decree">Всі, хто може створювати документи (Співробітники)</option>
                    <option value="can_create_cases">Слідчі / Прокурори (Ті, хто створює справи)</option>
                    <option value="can_judge_cases">Судді (Ті, хто виносить рішення)</option>
                    <option value="can_manage_users">Адміністратори</option>
                </select>
            </div>

            <div class="tpl-form-group">
            <label>Тіло шаблону (Використовуйте {{case_number}}, {{date}}, {{time}}, {{date_time}}, {{officer_name}})</label>
                <textarea name="body" id="tplBody" required placeholder="Введіть текст шаблону..."></textarea>
            </div>

            <div class="tpl-modal-actions">
                <button type="button" class="cancel" onclick="closeTplModal()">Скасувати</button>
                <button type="submit" class="save">Зберегти</button>
            </div>
        </form>
    </div>
</div>

<?php if ($flash): ?>
<div class="tpl-toast" id="tplToast"><?= htmlspecialchars($flash) ?></div>
<?php endif; ?>

<script>
function openTplModal() {
    document.getElementById('tplModalTitle').textContent = 'Новий шаблон';
    document.getElementById('tplAction').value = 'create';
    document.getElementById('tplId').value = '0';
    document.getElementById('tplName').value = '';
    document.getElementById('tplBody').value = '';
    document.getElementById('tplAgency').value = 'government';
    document.getElementById('tplDocType').value = 'decree';
    document.getElementById('tplPerm').value = 'can_post_decree';
    document.getElementById('tplModal').classList.add('active');
}
function editTpl(t) {
    document.getElementById('tplModalTitle').textContent = 'Редагувати шаблон';
    document.getElementById('tplAction').value = 'edit';
    document.getElementById('tplId').value = t.id;
    document.getElementById('tplName').value = t.name;
    document.getElementById('tplBody').value = t.body;
    document.getElementById('tplAgency').value = t.agency_slug;
    document.getElementById('tplDocType').value = t.doc_type;
    document.getElementById('tplPerm').value = t.required_permission || 'can_post_decree';
    document.getElementById('tplModal').classList.add('active');
}
function closeTplModal() { document.getElementById('tplModal').classList.remove('active'); }
document.getElementById('tplModal')?.addEventListener('click', function(e) { if (e.target === this) closeTplModal(); });
document.addEventListener('DOMContentLoaded', function() {
    const t = document.getElementById('tplToast');
    if (t) {
        setTimeout(() => t.classList.add('show'), 80);
        setTimeout(() => { t.classList.remove('show'); setTimeout(() => t.remove(), 350); }, 3500);
    }
});
</script>

<?php require 'includes/footer.php'; ?>
</body>
</html>
