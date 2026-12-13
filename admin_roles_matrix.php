<?php
require 'db.php';
require_once __DIR__ . '/includes/attorney_permissions.php';
require_once __DIR__ . '/includes/permissions.php';
if (!isLoggedIn() || (!isGovernor() && !can('can_manage_roles'))) { 
    header("Location: index.php"); exit; 
}
$permissionLabels = [
    'can_manage_users' => 'Управління користувачами',
    'can_manage_roles' => 'Управління ролями',
    'can_manage_settings' => 'Налаштування системи',
    'can_revoke_attorneys' => 'Анулювання ліцензій адвокатів',
    'can_manage_attorneys' => 'Повне керування реєстром адвокатів',
    'can_view_cases' => 'Перегляд справ',
    'can_create_cases' => 'Створення справ',
    'can_judge_cases' => 'Суддівство',
    'can_receive_court_cases' => 'Прийняття справ до суду',
    'can_send_to_court' => 'Передача справи до суду',
    'can_assign_court_cases' => 'Розподіл справ між суддями',
    'can_review_court_motions' => 'Розгляд і підписання клопотань',
    'can_post_decree' => 'Створення постанов',
    'can_delete_decrees' => 'Видалення постанов і наказів',
    'can_create_laws' => 'Створення законів',
    'can_view_petitions' => 'Перегляд звернень',
    'can_answer_petitions' => 'Відповідь на звернення',
    'can_create_court_cases' => 'Суддівство · сумісність',
    'can_review_prosecutor_complaints' => 'Розгляд скарг прокуратурою',
];
ensureAttorneyPermissionColumn($pdo);
ensureDeleteDecreeRolePermissionColumn($pdo);
ensureCourtRolePermissionColumns($pdo);
ensureAgencyDecreePermissionColumns($pdo);
ensureCaseTransferPermissionColumn($pdo);
$roleColumns=$pdo->query('SHOW COLUMNS FROM roles')->fetchAll(PDO::FETCH_ASSOC);
$perms=[];
foreach($roleColumns as $column){$key=(string)$column['Field'];if(!preg_match('/^can_[a-z0-9_]+$/i',$key))continue;$label=$permissionLabels[$key]??null;if($label===null&&str_starts_with($key,'can_post_decree_')){$slug=substr($key,16);$label='Створення документів · '.(agency_meta($slug)['title']??ucwords(str_replace('_',' ',$slug)));}if($label===null){$label='Доступ · '.ucwords(str_replace('_',' ',substr($key,4)));}$perms[$key]=$label;}

// Отримуємо всі ролі
$roles = $pdo->query("SELECT * FROM roles ORDER BY id ASC")->fetchAll();

// Обробка збереження
if ($_SERVER['REQUEST_METHOD'] === 'POST' && csrf_check($_POST['csrf'] ?? null)) {
    $roleId = (int)$_POST['role_id'];
    $newPerms = $_POST['perms'] ?? [];
    
    // Дізнаємось, які колонки існують у БД
    $existingCols = [];
    $colsStmt = $pdo->query("SHOW COLUMNS FROM roles");
    foreach ($colsStmt->fetchAll() as $col) { $existingCols[] = $col['Field']; }
    
    $updateFields = [];
    $params = [];
    foreach ($perms as $key => $label) {
        if (in_array($key, $existingCols)) {
            $updateFields[] = "`$key` = ?";
            $params[] = in_array($key, $newPerms) ? 1 : 0;
        }
    }
    $params[] = $roleId;
    
    if (!empty($updateFields)) {
        try {
            $pdo->prepare("UPDATE roles SET " . implode(', ', $updateFields) . " WHERE id = ?")->execute($params);
            $_SESSION['flash_msg'] = ['text' => 'Права ролі оновлено.', 'type' => 'success'];
        } catch (PDOException $e) {
            $_SESSION['flash_msg'] = ['text' => 'Помилка: ' . $e->getMessage(), 'type' => 'error'];
        }
    }
    header("Location: admin_roles_matrix.php"); exit;
}

$flashMsg = $_SESSION['flash_msg'] ?? null;
unset($_SESSION['flash_msg']);

$pageTitle = 'Матриця ролей';
$active = 'admin';
require 'includes/header.php';
?>

<style>
    @import url('https://fonts.googleapis.com/css2?family=Manrope:wght@400;500;600;700;800&display=swap');
    .matrix-container { overflow-x: auto; background:linear-gradient(145deg,rgba(22,26,35,.98),rgba(17,20,27,.98)); border:1px solid rgba(148,163,184,.16); border-radius:16px; padding:1rem; box-shadow:0 16px 38px rgba(0,0,0,.18); font-family:'Manrope',var(--font-main),sans-serif; }
    .matrix-table { width: 100%; border-collapse: collapse; min-width: 800px; }
    .matrix-table th, .matrix-table td { padding: 0.85rem; text-align: left; border-bottom: 1px solid rgba(148,163,184,.13); }
    .matrix-table th { font-size: 0.72rem; text-transform: uppercase; letter-spacing:.08em; color: var(--text-muted); font-weight: 800; }
    .matrix-table td { font-size: 0.9rem; color: var(--text-main); }
    .matrix-table tr:last-child td { border-bottom: none; }
    .matrix-table tr:hover td { background: rgba(91,131,245,.055); }
    .perm-checkbox { width: 18px; height: 18px; accent-color: #5b83f5; cursor: pointer; }
    .role-name { font-weight: 800; color: #a9bcff!important; }
    .save-btn { display:inline-flex; align-items:center; gap:.45rem; padding:.58rem .85rem; background:linear-gradient(135deg,#527bf0,#4169e1); color:#fff; border:0; border-radius:9px; cursor:pointer; font:700 .78rem 'Manrope',sans-serif; transition:transform .16s,box-shadow .16s; }
    .save-btn:hover { transform:translateY(-1px); box-shadow:0 7px 18px rgba(65,105,225,.28); }
    .save-btn:focus-visible,.perm-checkbox:focus-visible { outline:3px solid #85a2ff; outline-offset:2px; }
</style>

<main class="container">
    <div class="page-header">
        <h1><svg class="svg-icon" viewBox="0 0 24 24"><path d="M12 1L3 5v6c0 5.55 3.84 10.74 9 12 5.16-1.26 9-6.45 9-12V5l-9-4z"/></svg> Матриця доступу ролей</h1>
        <p class="page-desc">Швидке налаштування прав для всіх ролей.</p>
    </div>

    <?php if ($flashMsg): ?>
        <div data-site-toast="<?= htmlspecialchars($flashMsg['text'], ENT_QUOTES) ?>" style="display:none">
            <?= htmlspecialchars($flashMsg['text']) ?>
        </div>
    <?php endif; ?>

    <div class="matrix-container">
        <table class="matrix-table">
            <thead>
                <tr>
                    <th>Роль</th>
                    <?php foreach ($perms as $key => $label): ?>
                        <th style="writing-mode: vertical-rl; transform: rotate(180deg); height: 120px;"><?= $label ?></th>
                    <?php endforeach; ?>
                    <th>Дії</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($roles as $role): ?>
                        <?php $roleFormId = 'role-permissions-' . (int)$role['id']; ?>
                        <tr>
                            <td class="role-name"><?= htmlspecialchars($role['name']) ?></td>
                            <?php foreach ($perms as $key => $label): ?>
                                <td style="text-align: center;">
                                    <input form="<?= htmlspecialchars($roleFormId) ?>" type="checkbox" name="perms[]" value="<?= htmlspecialchars($key) ?>" class="perm-checkbox" <?= !empty($role[$key]) ? 'checked' : '' ?>>
                                </td>
                            <?php endforeach; ?>
                            <td>
                                <form method="POST" id="<?= htmlspecialchars($roleFormId) ?>">
                                    <input type="hidden" name="csrf" value="<?= htmlspecialchars(csrf_token()) ?>">
                                    <input type="hidden" name="role_id" value="<?= (int)$role['id'] ?>">
                                    <button type="submit" class="save-btn"><svg aria-hidden="true" viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2Z"/><path d="M17 21v-8H7v8M7 3v5h8"/></svg>Зберегти</button>
                                </form>
                            </td>
                        </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</main>

<?php require 'includes/footer.php'; ?>
