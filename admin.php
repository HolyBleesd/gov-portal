<?php
require 'db.php';
require_once __DIR__ . '/includes/attorney_permissions.php';
require_once __DIR__ . '/includes/permissions.php';
if (!isLoggedIn() || (!isGovernor() && !can('can_manage_users') && !can('can_manage_roles') && !can('can_manage_settings'))) { 
    header("Location: index.php"); exit; 
}
$attorneyPermissionAvailable = (isGovernor() || can('can_manage_roles')) && ensureAttorneyPermissionColumn($pdo);
$decreePermissionAvailable = ensureDecreeRolePermissionColumn($pdo);
$deleteDecreePermissionAvailable = ensureDeleteDecreeRolePermissionColumn($pdo);
ensureCourtRolePermissionColumns($pdo);
ensureAgencyDecreePermissionColumns($pdo);
$rolePermissionLabels = [
    'can_manage_users'=>'Керування користувачами','can_manage_roles'=>'Керування ролями','can_manage_settings'=>'Налаштування системи',
    'can_manage_attorneys'=>'Керування реєстром адвокатів','can_revoke_attorneys'=>'Анулювання ліцензій адвокатів',
    'can_view_cases'=>'Перегляд кримінальних справ','can_create_cases'=>'Створення кримінальних справ','can_judge_cases'=>'Суддівство',
    'can_create_court_cases'=>'Суддівство · сумісність','can_receive_court_cases'=>'Прийняття справ до суду','can_send_to_court'=>'Передавання справ до суду',
    'can_assign_court_cases'=>'Розподіл справ між суддями','can_review_court_motions'=>'Розгляд клопотань','can_review_prosecutor_complaints'=>'Розгляд скарг прокуратурою',
    'can_post_decree'=>'Створення постанов','can_create_decrees'=>'Створення постанов · сумісність','can_delete_decrees'=>'Видалення постанов і наказів',
    'can_create_laws'=>'Створення законів','can_view_petitions'=>'Перегляд звернень','can_answer_petitions'=>'Відповідь на звернення'
];
$rolePermissionColumns=[];
foreach($pdo->query('SHOW COLUMNS FROM roles')->fetchAll(PDO::FETCH_ASSOC) as $roleColumn){$column=(string)$roleColumn['Field'];if(!preg_match('/^can_[a-z0-9_]+$/i',$column))continue;$rolePermissionColumns[]=$column;if(!isset($rolePermissionLabels[$column])){if(str_starts_with($column,'can_post_decree_')){$slug=substr($column,16);$rolePermissionLabels[$column]='Документи · '.(agency_meta($slug)['title']??ucwords(str_replace('_',' ',$slug)));}else{$rolePermissionLabels[$column]='Доступ · '.ucwords(str_replace('_',' ',substr($column,4)));}}}

$activeTab = $_GET['tab'] ?? 'dashboard';
$message = '';
$msgType = 'success';

// ==========================================
// ОБРОБКА POST ЗАПИТІВ
// ==========================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && csrf_check($_POST['csrf'] ?? null)) {
    $action = $_POST['action'] ?? '';

    if ($action === 'save_user_profile') {
        if (!isGovernor() && !can('can_manage_users')) { header('Location: index.php'); exit; }
        $targetId = (int)($_POST['user_id'] ?? 0);
        $username = trim((string)($_POST['username'] ?? ''));
        $contactEmail = strtolower(trim((string)($_POST['email'] ?? '')));
        $newPassword = (string)($_POST['new_password'] ?? '');
        $targetStmt = $pdo->prepare('SELECT role FROM users WHERE id = ?');
        $targetStmt->execute([$targetId]);
        $targetRole = $targetStmt->fetchColumn();
        $portalAddress = isGovernor() ? strtolower(trim((string)($_POST['portal_email'] ?? ''))) : null;

        if (!$targetRole || $targetRole === 'governor') {
            $_SESSION['flash_msg'] = ['text' => 'Цей обліковий запис не можна редагувати.', 'type' => 'error'];
        } elseif (mb_strlen($username) < 3 || mb_strlen($username) > 40) {
            $_SESSION['flash_msg'] = ['text' => 'Нік має містити від 3 до 40 символів.', 'type' => 'error'];
        } elseif ($contactEmail !== '' && !filter_var($contactEmail, FILTER_VALIDATE_EMAIL)) {
            $_SESSION['flash_msg'] = ['text' => 'Введіть коректну контактну email-адресу.', 'type' => 'error'];
        } elseif ($newPassword !== '' && (mb_strlen($newPassword) < 12 || mb_strlen($newPassword) > 128)) {
            $_SESSION['flash_msg'] = ['text' => 'Новий пароль має містити від 12 до 128 символів.', 'type' => 'error'];
        } elseif (isGovernor() && $portalEmailSchemaReady && $portalAddress !== '' && (!filter_var($portalAddress, FILTER_VALIDATE_EMAIL) || !str_ends_with(substr($portalAddress, strrpos($portalAddress, '@') + 1), '.state'))) {
            $_SESSION['flash_msg'] = ['text' => 'Перевірте портальну адресу: вона має бути коректною та використовувати домен .state.', 'type' => 'error'];
        } else {
            $nameCheck = $pdo->prepare('SELECT id FROM users WHERE username = ? AND id <> ? LIMIT 1');
            $nameCheck->execute([$username, $targetId]);
            $portalTaken = false;
            if (isGovernor() && $portalAddress !== '') {
                $portalCheck = $pdo->prepare('SELECT id FROM users WHERE portal_email = ? AND id <> ? LIMIT 1');
                $portalCheck->execute([$portalAddress, $targetId]);
                $portalTaken = (bool)$portalCheck->fetchColumn();
            }
            if ($nameCheck->fetchColumn()) {
                $_SESSION['flash_msg'] = ['text' => 'Користувач із таким ніком уже існує.', 'type' => 'error'];
            } elseif ($portalTaken) {
                $_SESSION['flash_msg'] = ['text' => 'Ця портальна адреса вже використовується.', 'type' => 'error'];
            } else {
                try {
                    $pdo->beginTransaction();
                    $fields = ['username = ?', 'email = ?'];
                    $values = [$username, $contactEmail !== '' ? $contactEmail : null];
                    if ($newPassword !== '') {
                        $fields[] = 'password = ?';
                        $values[] = password_hash($newPassword, PASSWORD_DEFAULT);
                    }
                    if (isGovernor() && $portalEmailSchemaReady) {
                        $fields[] = 'portal_email = ?';
                        $fields[] = 'portal_email_locked = ?';
                        $values[] = $portalAddress !== '' ? $portalAddress : null;
                        $values[] = $portalAddress !== '' ? 1 : 0;
                    }
                    $values[] = $targetId;
                    $pdo->prepare('UPDATE users SET ' . implode(', ', $fields) . ' WHERE id = ?')->execute($values);
                    $pdo->commit();
                    log_activity($pdo, (int)$_SESSION['user_id'], 'updated', $targetId, 'Оновив облікові дані користувача ' . $username, 'user');
                    $_SESSION['flash_msg'] = ['text' => 'Облікові дані користувача оновлено.', 'type' => 'success'];
                } catch (Throwable $e) {
                    if ($pdo->inTransaction()) $pdo->rollBack();
                    error_log('Admin user update failed: ' . $e->getMessage());
                    $_SESSION['flash_msg'] = ['text' => 'Не вдалося зберегти зміни користувача.', 'type' => 'error'];
                }
            }
        }
        header('Location: admin.php?tab=users'); exit;
    }

    if ($action === 'set_portal_email') {
        if (!isGovernor()) { header('Location: index.php'); exit; }
        $targetId = (int)($_POST['user_id'] ?? 0);
        $address = strtolower(trim((string)($_POST['portal_email'] ?? '')));
        $target = $pdo->prepare("SELECT role FROM users WHERE id = ?");
        $target->execute([$targetId]);
        $targetRole = $target->fetchColumn();
        if (!$portalEmailSchemaReady || !$targetRole || $targetRole === 'governor') {
            $_SESSION['flash_msg'] = ['text' => 'Не вдалося призначити адресу цьому користувачу.', 'type' => 'error'];
        } elseif ($address === '') {
            $pdo->prepare('UPDATE users SET portal_email = NULL, portal_email_locked = 0 WHERE id = ?')->execute([$targetId]);
            $_SESSION['flash_msg'] = ['text' => 'Портальну адресу видалено. Користувач може створити власну в профілі.', 'type' => 'success'];
        } elseif (!filter_var($address, FILTER_VALIDATE_EMAIL) || !str_ends_with(substr($address, strrpos($address, '@') + 1), '.state')) {
            $_SESSION['flash_msg'] = ['text' => 'Введіть коректну адресу з доменом .state.', 'type' => 'error'];
        } else {
            $taken = $pdo->prepare('SELECT id FROM users WHERE portal_email = ? AND id <> ? LIMIT 1');
            $taken->execute([$address, $targetId]);
            if ($taken->fetchColumn()) {
                $_SESSION['flash_msg'] = ['text' => 'Ця поштова адреса вже призначена іншому користувачу.', 'type' => 'error'];
            } else {
                $pdo->prepare('UPDATE users SET portal_email = ?, portal_email_locked = 1 WHERE id = ?')->execute([$address, $targetId]);
                log_activity($pdo, (int)$_SESSION['user_id'], 'updated', $targetId, 'Призначив портальну адресу ' . $address, 'user');
                $_SESSION['flash_msg'] = ['text' => 'Кастомну адресу призначено користувачу.', 'type' => 'success'];
            }
        }
        header('Location: admin.php?tab=users'); exit;
    }

    // --- СТВОРЕННЯ ЗАПРОШЕННЯ ---
    if ($action === 'create_invite') {
        $email = trim($_POST['email'] ?? '');
        $role_id = !empty($_POST['role_id']) ? (int)$_POST['role_id'] : null;
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $_SESSION['flash_msg'] = ['text' => 'Вкажіть коректну електронну адресу співробітника.', 'type' => 'error'];
            header("Location: admin.php?tab=users"); exit;
        }
        $token   = bin2hex(random_bytes(16));
        $expires = date('Y-m-d H:i:s', strtotime('+24 hours'));
        
        try {
            $pdo->prepare("INSERT INTO invitations (token, role_id, expires_at, email) VALUES (?, ?, ?, ?)")->execute([$token, $role_id, $expires, $email]);
            $baseUrl = "http" . (isset($_SERVER['HTTPS']) ? "s" : "") . "://" . $_SERVER['HTTP_HOST'] . dirname($_SERVER['PHP_SELF']);
            $invite_link = rtrim($baseUrl, '/') . "/auth.php?mode=register&invite=" . $token;
            
            $_SESSION['flash_invite'] = $invite_link;
            $_SESSION['flash_msg'] = ['text' => 'Посилання на запрошення успішно створено!', 'type' => 'success'];
        } catch (PDOException $e) {
            $_SESSION['flash_msg'] = ['text' => 'Помилка створення запрошення: ' . $e->getMessage(), 'type' => 'error'];
        }
        header("Location: admin.php?tab=users"); exit;
    }

    // --- ЗБЕРЕЖЕННЯ РОЛЕЙ КОРИСТУВАЧА ---
    if ($action === 'save_multi_roles') {
        $id = (int)$_POST['user_id'];
        $selectedRoles = array_map('intval', $_POST['role_ids'] ?? []);
        $selectedRoles = array_values(array_unique(array_filter($selectedRoles)));
        
        $checkGov = $pdo->prepare("SELECT role FROM users WHERE id = ?");
        $checkGov->execute([$id]);
        if ($checkGov->fetchColumn() !== 'governor') {
            $pdo->prepare("DELETE FROM user_roles WHERE user_id = ?")->execute([$id]);
            $ins = $pdo->prepare("INSERT IGNORE INTO user_roles (user_id, role_id) VALUES (?, ?)");
            foreach ($selectedRoles as $rId) $ins->execute([$id, $rId]);
            $pdo->prepare("UPDATE users SET role_id = ? WHERE id = ?")->execute([$selectedRoles[0] ?? null, $id]);
            if ($portalEmailSchemaReady) {
                $emailState = $pdo->prepare('SELECT portal_email, portal_email_locked FROM users WHERE id = ?');
                $emailState->execute([$id]);
                $emailData = $emailState->fetch();
                if ($emailData && empty($emailData['portal_email_locked']) && !empty($emailData['portal_email']) && str_contains($emailData['portal_email'], '@')) {
                    $local = strstr($emailData['portal_email'], '@', true);
                    $updatedAddress = $local . '@' . portal_email_domain_for_user($pdo, $id);
                    $emailConflict = $pdo->prepare('SELECT id FROM users WHERE portal_email = ? AND id <> ? LIMIT 1');
                    $emailConflict->execute([$updatedAddress, $id]);
                    if (!$emailConflict->fetchColumn()) {
                        $pdo->prepare('UPDATE users SET portal_email = ? WHERE id = ?')->execute([$updatedAddress, $id]);
                    }
                }
            }
            $_SESSION['flash_msg'] = ['text' => 'Ролі користувача оновлено.', 'type' => 'success'];
        }
        header("Location: admin.php?tab=users"); exit;
    }

    // --- БАН / РОЗБАН / ВИДАЛЕННЯ ---
    if ($action === 'ban_user') {
        $pdo->prepare("UPDATE users SET is_banned = 1, ban_until = NULL WHERE id = ? AND role != 'governor'")->execute([(int)$_POST['user_id']]);
        $_SESSION['flash_msg'] = ['text' => 'Користувача заблоковано.', 'type' => 'success'];
        header("Location: admin.php?tab=users"); exit;
    }
    if ($action === 'unban_user') {
        $pdo->prepare("UPDATE users SET is_banned = 0, ban_until = NULL WHERE id = ? AND role != 'governor'")->execute([(int)$_POST['user_id']]);
        $_SESSION['flash_msg'] = ['text' => 'Користувача розблоковано.', 'type' => 'success'];
        header("Location: admin.php?tab=users"); exit;
    }
    if ($action === 'delete_user') {
        $id = (int)$_POST['user_id'];
        $pdo->prepare("DELETE FROM users WHERE id = ? AND role != 'governor'")->execute([$id]);
        $pdo->prepare("DELETE FROM user_roles WHERE user_id = ?")->execute([$id]);
        $_SESSION['flash_msg'] = ['text' => 'Користувача видалено.', 'type' => 'success'];
        header("Location: admin.php?tab=users"); exit;
    }

    // --- СТВОРЕННЯ / РЕДАГУВАННЯ РОЛЕЙ ---
    if ($action === 'save_role') {
        if (!$decreePermissionAvailable) {
            $_SESSION['flash_msg'] = ['text' => 'Не вдалося підготувати поле дозволу на створення постанов у таблиці ролей.', 'type' => 'error'];
            header("Location: admin.php?tab=roles"); exit;
        }
        $roleId = (int)($_POST['role_id'] ?? 0);
        $name = trim($_POST['role_name']);
        $perms = $_POST['perms'] ?? [];

        // Дізнаємось, які колонки реально існують у таблиці roles
        $existingCols = [];
        try {
            $colsStmt = $pdo->query("SHOW COLUMNS FROM roles");
            foreach ($colsStmt->fetchAll() as $col) {
                $existingCols[] = $col['Field'];
            }
        } catch (PDOException $e) {
            $_SESSION['flash_msg'] = ['text' => 'Не вдалося отримати структуру таблиці roles.', 'type' => 'error'];
            header("Location: admin.php?tab=roles"); exit;
        }

        // Роль може отримати будь-який прапорець доступу, що є у схемі БД.
        $allowedPerms = array_values(array_intersect($rolePermissionColumns, $existingCols));

        $fields = [];
        $params = [];
        foreach ($allowedPerms as $p) {
            $fields[] = "`$p` = ?";
            $params[] = in_array($p, $perms) ? 1 : 0;
        }

        try {
            if ($roleId > 0) {
                $params[] = $roleId;
                $pdo->prepare("UPDATE roles SET name = ?, " . implode(', ', $fields) . " WHERE id = ?")
                    ->execute(array_merge([$name], $params));
                $_SESSION['flash_msg'] = ['text' => 'Роль та доступи оновлено.', 'type' => 'success'];
            } else {
                // Перевірка на дублікат назви
                $checkName = $pdo->prepare("SELECT id FROM roles WHERE name = ?");
                $checkName->execute([$name]);
                if ($checkName->fetch()) {
                    $_SESSION['flash_msg'] = ['text' => 'Роль з такою назвою вже існує!', 'type' => 'error'];
                } else {
                    $cols = implode(', ', array_map(fn($c) => "`$c`", $allowedPerms));
                    $vals = implode(', ', array_fill(0, count($allowedPerms), '?'));
                    $pdo->prepare("INSERT INTO roles (name, $cols) VALUES (?, $vals)")
                        ->execute(array_merge([$name], $params));
                    $_SESSION['flash_msg'] = ['text' => 'Нову роль створено.', 'type' => 'success'];
                }
            }
        } catch (PDOException $e) {
            $_SESSION['flash_msg'] = ['text' => 'Помилка БД: ' . $e->getMessage(), 'type' => 'error'];
        }
        header("Location: admin.php?tab=roles"); exit;
    }
}

// Отримуємо флеш-повідомлення
$flashMsg = $_SESSION['flash_msg'] ?? null;
unset($_SESSION['flash_msg']);

$flashInvite = $_SESSION['flash_invite'] ?? null;
unset($_SESSION['flash_invite']);

// Дані
$stats = $pdo->query("
    SELECT 
        (SELECT COUNT(*) FROM users) AS total_users,
        (SELECT COUNT(*) FROM criminal_cases) AS total_cases,
        (SELECT COUNT(*) FROM warrants WHERE status = 'pending') AS pending_warrants,
        (SELECT COUNT(*) FROM petitions WHERE status = 'pending') AS pending_petitions
")->fetch();

$users = $pdo->query("SELECT * FROM users ORDER BY id ASC")->fetchAll();
$roles = $pdo->query("SELECT * FROM roles ORDER BY id ASC")->fetchAll();
$logs = $pdo->query("SELECT a.*, u.username FROM activity_log a JOIN users u ON a.user_id = u.id ORDER BY a.created_at DESC LIMIT 50")->fetchAll();

// Історія запрошень
$invitesHistory = [];
try {
    $invitesStmt = $pdo->query("
        SELECT i.*, r.name AS role_name, u.username AS registered_username, u.created_at AS registered_at 
        FROM invitations i 
        LEFT JOIN roles r ON i.role_id = r.id 
        LEFT JOIN users u ON i.used_by = u.id 
        ORDER BY i.expires_at DESC LIMIT 50
    ");
    $invitesHistory = $invitesStmt->fetchAll();
} catch (PDOException $e) {}

$userRolesMap = [];
foreach ($users as $u) $userRolesMap[$u['id']] = getUserRoles($pdo, (int)$u['id']);

$pageTitle = 'Адмін-панель';
$active = 'admin';
require 'includes/header.php';
?>

<link href="https://fonts.googleapis.com/css2?family=Manrope:wght@400;500;600;700;800&family=JetBrains+Mono:wght@400;500;600&display=swap" rel="stylesheet">
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

<style>
    /* ================= БАЗОВІ НАЛАШТУВАННЯ ================= */
    :root {
        --bg-base: #09090b;
        --bg-surface: #121214;
        --bg-hover: #1c1c1f;
        --border-main: #27272a;
        --border-hover: #3f3f46;
        --text-main: #fafafa;
        --text-muted: #a1a1aa;
        --text-dim: #71717a;
        
        --accent-blue: #3b82f6;
        --accent-green: #10b981;
        --accent-red: #ef4444;
        --accent-orange: #f59e0b;
    }

    .adm-layout { display: grid; grid-template-columns: 260px 1fr; min-height: calc(100vh - 60px); background: var(--bg-base); font-family: 'Inter', -apple-system, sans-serif; color: var(--text-main); font-size: 14px; }
    
    /* ================= SIDEBAR ================= */
    .adm-sidebar { background: var(--bg-base); border-right: 1px solid var(--border-main); padding: 24px 16px; position: sticky; top: 60px; height: calc(100vh - 60px); display: flex; flex-direction: column; gap: 4px; }
    .adm-nav-title { font-size: 11px; text-transform: uppercase; letter-spacing: 0.5px; color: var(--text-dim); margin: 24px 0 8px 12px; font-weight: 600; }
    .adm-sidebar a { display: flex; align-items: center; gap: 12px; padding: 8px 12px; color: var(--text-muted); text-decoration: none; border-radius: 6px; font-size: 13px; font-weight: 500; transition: all 0.15s ease; cursor: pointer; }
    .adm-sidebar a:hover { background: var(--bg-hover); color: var(--text-main); }
    .adm-sidebar a.active { background: var(--bg-surface); color: var(--text-main); }
    .adm-sidebar a.active svg { stroke: var(--text-main); }
    .adm-sidebar svg { width: 16px; height: 16px; stroke: var(--text-dim); transition: 0.15s; }

    /* ================= CONTENT ================= */
    .adm-main { padding: 40px; max-width: 1300px; margin: 0 auto; width: 100%; }
    .adm-tab { display: none; animation: fadeIn 0.2s ease-out; }
    .adm-tab.active { display: block; }
    @keyframes fadeIn { from { opacity: 0; transform: translateY(4px); } to { opacity: 1; transform: translateY(0); } }
    
    .adm-header { display: flex; justify-content: space-between; align-items: flex-start; margin-bottom: 32px; }
    .adm-header h1 { font-size: 24px; margin: 0; font-weight: 600; letter-spacing: -0.5px; color: var(--text-main); }
    .adm-header p { color: var(--text-muted); margin: 6px 0 0; font-size: 14px; }

    /* ================= CARDS & GRIDS ================= */
    .stats-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 16px; margin-bottom: 32px; }
    .ui-card { background: var(--bg-surface); border: 1px solid var(--border-main); border-radius: 8px; padding: 20px; }
    
    .stat-label { font-size: 12px; color: var(--text-muted); font-weight: 500; display: block; margin-bottom: 8px; }
    .stat-value { font-size: 28px; font-weight: 600; color: var(--text-main); line-height: 1; font-family: 'JetBrains Mono', monospace; letter-spacing: -1px; }

    .grid-2 { display: grid; grid-template-columns: 2fr 1fr; gap: 16px; }
    @media (max-width: 1100px) { .grid-2 { grid-template-columns: 1fr; } }

    /* ================= TABLES ================= */
    .ui-table-wrapper { border: 1px solid var(--border-main); border-radius: 8px; overflow: hidden; background: var(--bg-surface); }
    .ui-table { width: 100%; border-collapse: collapse; text-align: left; }
    .ui-table th { padding: 12px 16px; font-size: 12px; font-weight: 500; color: var(--text-muted); border-bottom: 1px solid var(--border-main); background: var(--bg-base); }
    .ui-table td { padding: 12px 16px; border-bottom: 1px solid var(--border-main); vertical-align: middle; }
    .ui-table tr:last-child td { border-bottom: none; }
    .ui-table tbody tr:hover td { background: var(--bg-hover); }

    /* Badges */
    .ui-badge { display: inline-flex; align-items: center; gap: 6px; padding: 4px 8px; border-radius: 6px; font-size: 12px; font-weight: 500; border: 1px solid var(--border-main); background: var(--bg-base); color: var(--text-main); }
    .ui-badge.success { color: var(--accent-green); border-color: rgba(16,185,129,0.3); background: rgba(16,185,129,0.05); }
    .ui-badge.danger { color: var(--accent-red); border-color: rgba(239,68,68,0.3); background: rgba(239,68,68,0.05); }
    .ui-badge.warning { color: var(--accent-orange); border-color: rgba(245,158,11,0.3); background: rgba(245,158,11,0.05); }

    /* ================= FORMS & BUTTONS ================= */
    .ui-btn { padding: 8px 14px; border-radius: 6px; font-size: 13px; font-weight: 500; cursor: pointer; border: 1px solid transparent; transition: all 0.15s; font-family: inherit; display: inline-flex; align-items: center; gap: 6px; }
    .ui-btn-primary { background: var(--text-main); color: var(--bg-base); }
    .ui-btn-primary:hover { background: var(--text-muted); }
    .ui-btn-secondary { background: var(--bg-surface); color: var(--text-main); border-color: var(--border-main); }
    .ui-btn-secondary:hover { background: var(--bg-hover); border-color: var(--border-hover); }
    .ui-btn-danger { background: transparent; color: var(--accent-red); border-color: transparent; }
    .ui-btn-danger:hover { background: rgba(239,68,68,0.1); }

    .ui-input { width: 100%; padding: 8px 12px; background: var(--bg-base); border: 1px solid var(--border-main); border-radius: 6px; color: var(--text-main); font-family: inherit; font-size: 13px; transition: all 0.15s; }
    .ui-input:focus { border-color: var(--text-muted); outline: none; box-shadow: 0 0 0 1px var(--text-muted); }

    /* Permissions Grid */
    .ui-perm-group { border: 1px solid var(--border-main); border-radius: 8px; margin-bottom: 20px; overflow: hidden; background: var(--bg-surface); }
    .ui-perm-header { padding: 12px 16px; border-bottom: 1px solid var(--border-main); font-size: 13px; font-weight: 600; color: var(--text-main); background: var(--bg-base); display: flex; align-items: center; gap: 8px; }
    .ui-perm-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 0; }
    @media (max-width: 600px) { .ui-perm-grid { grid-template-columns: 1fr; } }
    
    .ui-perm-item { display: flex; align-items: flex-start; gap: 12px; padding: 14px 16px; border-bottom: 1px solid var(--border-main); cursor: pointer; transition: 0.15s; }
    .ui-perm-item:nth-child(odd) { border-right: 1px solid var(--border-main); }
    .ui-perm-item:hover { background: var(--bg-hover); }
    .ui-perm-item input[type="checkbox"] { margin-top: 2px; width: 16px; height: 16px; accent-color: var(--text-main); cursor: pointer; }
    .ui-perm-text { font-size: 13px; color: var(--text-main); font-weight: 500; }
    .ui-perm-text span { display: block; font-size: 12px; color: var(--text-muted); margin-top: 4px; font-weight: 400; }

    /* Modal */
    .ui-modal-overlay { position: fixed; inset: 0; background: rgba(0,0,0,0.7); backdrop-filter: blur(4px); z-index: 2000; display: none; align-items: center; justify-content: center; padding: 20px; }
    .ui-modal-overlay.active { display: flex; }
    .ui-modal { background: var(--bg-surface); border: 1px solid var(--border-main); border-radius: 12px; width: 100%; max-width: 720px; max-height: 90vh; overflow-y: auto; padding: 32px; box-shadow: 0 20px 40px rgba(0,0,0,0.5); }
    .ui-modal h2 { margin: 0 0 24px; font-size: 20px; font-weight: 600; color: var(--text-main); letter-spacing: -0.5px; }

    /* Avatar */
    .ui-avatar { width: 28px; height: 28px; border-radius: 50%; background: var(--bg-hover); border: 1px solid var(--border-main); display: flex; align-items: center; justify-content: center; font-size: 12px; font-weight: 600; color: var(--text-main); }
    /* Modern admin workspace refresh */
    .adm-layout {
        --bg-base:#0b0d12; --bg-surface:#12151c; --bg-hover:#1b202b;
        --border-main:rgba(148,163,184,.15); --border-hover:rgba(148,163,184,.28);
        --text-main:#eef2f8; --text-muted:#9ba6b8; --text-dim:#748096;
        --accent-blue:#5b83f5; --accent-green:#37c99a; --accent-red:#f16b79; --accent-orange:#eab45b;
        grid-template-columns:252px minmax(0,1fr); min-height:calc(100vh - 66px);
        font-family:'Manrope',var(--font-main),system-ui,sans-serif; font-size:14px;
        background:radial-gradient(ellipse at 70% -15%,rgba(65,105,225,.12),transparent 40%),var(--bg-base);
    }
    .adm-sidebar {
        top:66px; height:calc(100vh - 66px); padding:28px 16px;
        background:rgba(15,18,25,.88); border-right:1px solid var(--border-main);
        backdrop-filter:blur(18px);
    }
    .adm-nav-title { margin:22px 10px 9px; font-size:10px; letter-spacing:.14em; color:#77839a; }
    .adm-sidebar a { min-height:42px; padding:9px 12px; border:1px solid transparent; border-radius:10px; font-size:13px; font-weight:600; }
    .adm-sidebar a:hover { background:rgba(255,255,255,.045); border-color:var(--border-main); }
    .adm-sidebar a.active { color:#dce6ff; background:linear-gradient(100deg,rgba(65,105,225,.2),rgba(65,105,225,.07)); border-color:rgba(91,131,245,.25); box-shadow:inset 3px 0 #668afa; }
    .adm-sidebar a.active svg { stroke:#85a2ff; }
    .adm-sidebar svg { width:18px; height:18px; stroke-width:1.8; }
    .adm-main { max-width:1480px; padding:clamp(24px,3vw,48px); }
    .adm-header { align-items:center; margin-bottom:26px; }
    .adm-header h1 { font-family:'Manrope',sans-serif; font-size:clamp(25px,2.1vw,32px); font-weight:800; letter-spacing:-.045em; }
    .adm-header p { color:var(--text-muted); line-height:1.65; }
    .ui-card,.ui-table-wrapper,.ui-perm-group { border-color:var(--border-main); border-radius:14px; background:linear-gradient(145deg,rgba(22,26,35,.98),rgba(17,20,27,.98)); box-shadow:0 12px 32px rgba(0,0,0,.14); }
    .stats-grid { gap:14px; margin-bottom:24px; }
    .stat-label { letter-spacing:.025em; }
    .stat-value { color:#f5f7fc; font-family:'Manrope',sans-serif; font-size:32px; font-weight:800; letter-spacing:-.05em; }
    .ui-table-wrapper { overflow-x:auto; }
    .ui-table { min-width:720px; }
    .ui-table th { padding:13px 16px; background:rgba(255,255,255,.025); font-size:10px; font-weight:800; letter-spacing:.11em; text-transform:uppercase; }
    .ui-table td { padding:14px 16px; }
    .ui-table tbody tr { transition:background .16s ease; }
    .ui-table tbody tr:hover td { background:rgba(91,131,245,.045); }
    .ui-badge { border-radius:999px; padding:5px 10px; font-size:11px; font-weight:700; }
    .ui-btn { min-height:38px; padding:9px 14px; border-radius:9px; font-size:12px; font-weight:700; gap:8px; transition:transform .16s ease,background .16s ease,border-color .16s ease,box-shadow .16s ease; }
    .ui-btn:hover { transform:translateY(-1px); }
    .ui-btn:focus-visible,.adm-sidebar a:focus-visible { outline:3px solid rgba(112,151,255,.7); outline-offset:2px; }
    .ui-btn-primary { color:#fff; background:linear-gradient(135deg,#527bf0,#4169e1); box-shadow:0 5px 14px rgba(65,105,225,.2); }
    .ui-btn-primary:hover { background:linear-gradient(135deg,#648bff,#4d74ed); box-shadow:0 8px 20px rgba(65,105,225,.28); }
    .ui-btn-secondary { background:rgba(255,255,255,.035); border-color:var(--border-main); }
    .ui-btn-secondary:hover { background:rgba(255,255,255,.075); border-color:var(--border-hover); }
    .ui-input { min-height:40px; border-radius:9px; background:rgba(8,10,15,.55); }
    .ui-input:focus { border-color:#648bff; box-shadow:0 0 0 3px rgba(91,131,245,.16); }
    .ui-modal { border-radius:16px; border-color:var(--border-hover); background:#141821; box-shadow:0 28px 90px rgba(0,0,0,.55); }
    .ui-modal h2 { font-family:'Manrope',sans-serif; font-weight:800; letter-spacing:-.03em; }
    .ui-perm-header { background:rgba(255,255,255,.025); }
    .ui-perm-item { min-height:68px; }
    #usersTable { min-width:980px; }
    #usersTable th:first-child, #usersTable td:first-child { width:64px; }
    #usersTable th:nth-child(2) { min-width:250px; }
    #usersTable th:last-child { width:240px; }
    #usersTable .user-identity { display:flex; align-items:center; gap:12px; min-width:220px; }
    #usersTable .ui-avatar { width:38px; height:38px; flex:none; color:#dce6ff; border-color:rgba(112,151,255,.2); background:linear-gradient(145deg,rgba(91,131,245,.18),rgba(255,255,255,.035)); }
    #usersTable .user-name { font-size:13px; font-weight:750; letter-spacing:-.01em; }
    #usersTable .user-meta { margin-top:3px; color:var(--text-muted); font-size:11px; line-height:1.55; overflow-wrap:anywhere; }
    #usersTable .user-role-label { color:var(--text-dim); font-size:11px; }
    #usersTable td { padding-top:16px; padding-bottom:16px; }
    #usersTable .user-actions { display:flex; align-items:center; justify-content:flex-end; gap:6px; white-space:nowrap; }
    #usersTable .user-actions form { margin:0; }
    #usersTable .user-actions .ui-btn { min-height:34px; padding:7px 10px; border-radius:8px; }
    #usersTable td:last-child { white-space:nowrap; }
    #usersTable td:last-child form { display:inline-block; margin-left:5px; }
    #usersTable td:last-child > .ui-btn,
    #usersTable td:last-child form .ui-btn { min-height:34px; padding:7px 10px; border-radius:8px; }
    .user-edit-grid { display:grid; grid-template-columns:1fr 1fr; gap:16px; }
    .user-edit-field label { display:block; margin-bottom:7px; color:var(--text-muted); font-size:12px; font-weight:700; }
    .user-edit-field small { display:block; margin-top:6px; color:var(--text-dim); font-size:11px; line-height:1.5; }
    @media(max-width:600px) { .user-edit-grid { grid-template-columns:1fr; gap:12px; } }
    @media(max-width:900px) {
        .adm-layout { grid-template-columns:1fr; }
        .adm-sidebar { position:sticky; z-index:20; top:66px; height:auto; flex-direction:row; overflow-x:auto; padding:10px 14px; border-right:0; border-bottom:1px solid var(--border-main); }
        .adm-nav-title { display:none; }
        .adm-sidebar a { flex:none; white-space:nowrap; }
        .adm-main { padding:24px clamp(14px,4vw,28px); }
    }
    @media(max-width:560px) {
        .adm-main { padding:20px 12px; }
        .adm-header { gap:14px; flex-direction:column; align-items:flex-start; }
        .stats-grid { grid-template-columns:repeat(2,minmax(0,1fr)); gap:10px; }
        .ui-card { padding:16px; }
        .ui-modal-overlay { padding:10px; }
        .ui-modal { padding:20px; }
    }
</style>

<div class="adm-layout">
    <!-- SIDEBAR -->
    <aside class="adm-sidebar">
        <div class="adm-nav-title">Огляд</div>
        <a onclick="switchTab('dashboard')" id="tab-dashboard" class="active">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="7" height="9"/><rect x="14" y="3" width="7" height="5"/><rect x="14" y="12" width="7" height="9"/><rect x="3" y="16" width="7" height="5"/></svg>
            Дашборд
        </a>
        
        <div class="adm-nav-title">Управління</div>
        <a onclick="switchTab('users')" id="tab-users">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
            Користувачі
        </a>
        <a onclick="switchTab('roles')" id="tab-roles">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 1L3 5v6c0 5.55 3.84 10.74 9 12 5.16-1.26 9-6.45 9-12V5l-9-4z"/></svg>
            Ролі та Доступи
        </a>
        
        <div class="adm-nav-title">Система</div>
        <a onclick="switchTab('logs')" id="tab-logs">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 8v4l3 3"/><circle cx="12" cy="12" r="10"/></svg>
            Логи та Історія
        </a>
        <a onclick="switchTab('settings')" id="tab-settings">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1 0 2.83 2 2 0 0 1-2.83 0l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-2 2 2 2 0 0 1-2-2v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83 0 2 2 0 0 1 0-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1-2-2 2 2 0 0 1 2-2h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 0-2.83 2 2 0 0 1 2.83 0l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 2-2 2 2 0 0 1 2 2v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 0 2 2 0 0 1 0 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 2 2 2 2 0 0 1-2 2h-.09a1.65 1.65 0 0 0-1.51 1z"/></svg>
            Налаштування
        </a>
    </aside>

    <!-- MAIN CONTENT -->
    <main class="adm-main">
        
        <!-- ВИВІД ФЛЕШ ПОВІДОМЛЕННЯ ПРО ЗАПРОШЕННЯ -->
        <?php if ($flashInvite): ?>
            <div class="ui-card" style="border-color:var(--accent-green); margin-bottom:24px; background:rgba(16,185,129,0.05); position:relative;" id="inviteBanner">
                <button style="position:absolute; top:12px; right:12px; background:transparent; border:none; color:var(--text-muted); cursor:pointer;" onclick="document.getElementById('inviteBanner').remove()">✕</button>
                <h3 style="margin:0 0 8px; color:var(--text-main); font-size:14px;">Посилання на запрошення створено!</h3>
                <p style="color:var(--text-muted); font-size:13px; margin-bottom:12px;">Скопіюйте це посилання та надішліть користувачу. Воно дійсне 24 години і призначене для 1 використання.</p>
                <div style="display:flex; gap:8px;">
                    <input type="text" class="ui-input" value="<?= htmlspecialchars($flashInvite) ?>" readonly onclick="this.select();">
                    <button type="button" class="ui-btn ui-btn-primary" onclick="copyToClipboard(this, '<?= htmlspecialchars($flashInvite) ?>')">
                        <span class="btn-text">Копіювати</span>
                        <svg class="btn-check" style="display:none; width:16px; height:16px;" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20 6 9 17l-5-5"/></svg>
                    </button>
                </div>
            </div>
        <?php endif; ?>

        <!-- ================= DASHBOARD ================= -->
        <div id="content-dashboard" class="adm-tab active">
            <div class="adm-header">
                <div>
                    <h1>Огляд системи</h1>
                    <p>Вітаємо, <?= htmlspecialchars($_SESSION['username']) ?>. Ось поточна статистика.</p>
                </div>
            </div>

            <div class="stats-grid">
                <div class="ui-card">
                    <span class="stat-label">Всього користувачів</span>
                    <span class="stat-value"><?= number_format($stats['total_users']) ?></span>
                </div>
                <div class="ui-card">
                    <span class="stat-label">Активні ордери</span>
                    <span class="stat-value"><?= number_format($stats['pending_warrants']) ?></span>
                </div>
                <div class="ui-card">
                    <span class="stat-label">Звернення (очікують)</span>
                    <span class="stat-value"><?= number_format($stats['pending_petitions']) ?></span>
                </div>
                <div class="ui-card">
                    <span class="stat-label">Кримінальні справи</span>
                    <span class="stat-value"><?= number_format($stats['total_cases']) ?></span>
                </div>
            </div>

            <div class="grid-2">
                <div class="ui-card">
                    <h3 style="margin:0 0 20px; font-size:14px; font-weight:500; color:var(--text-main);">Активність за тиждень</h3>
                    <canvas id="activityChart" height="220"></canvas>
                </div>
                <div class="ui-card">
                    <h3 style="margin:0 0 20px; font-size:14px; font-weight:500; color:var(--text-main);">Останні дії</h3>
                    <div style="display:flex; flex-direction:column; gap:16px;">
                        <?php foreach(array_slice($logs, 0, 5) as $log): ?>
                            <div style="display:flex; gap:12px;">
                                <div class="ui-avatar"><?= mb_strtoupper(mb_substr($log['username'], 0, 1)) ?></div>
                                <div>
                                    <div style="font-size:13px; color:var(--text-main); line-height:1.4;"><b style="font-weight:600;"><?= htmlspecialchars($log['username']) ?></b> <?= activity_text($log['action']) ?> <?= htmlspecialchars($log['target_title'] ?? '') ?></div>
                                    <div style="font-size:11px; color:var(--text-muted); margin-top:2px; font-family:'JetBrains Mono', monospace;"><?= date('d.m.Y H:i', strtotime($log['created_at'])) ?></div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
        </div>

        <!-- ================= USERS ================= -->
        <div id="content-users" class="adm-tab">
            <div class="adm-header">
                <div>
                    <h1>Управління користувачами</h1>
                    <p>Керування акаунтами, запрошеннями та ролями.</p>
                </div>
                <div style="display:flex; gap:12px; align-items:center;">
                    <input type="text" id="userSearch" class="ui-input" placeholder="Пошук..." onkeyup="filterUsers()" style="width:200px;">
                    <button class="ui-btn ui-btn-primary" onclick="openInviteModal()">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 5v14M5 12h14"/></svg>
                        Запросити
                    </button>
                    <button class="ui-btn ui-btn-secondary" onclick="switchTab('invites')">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 8v4l3 3"/><circle cx="12" cy="12" r="10"/></svg>
                        Архів запрошень
                    </button>
                </div>
            </div>

            <div class="ui-table-wrapper">
                <table class="ui-table" id="usersTable">
                    <thead>
                        <tr>
                            <th style="width: 60px;">ID</th>
                            <th>Користувач</th>
                            <th>Ролі</th>
                            <th>Статус</th>
                            <th style="text-align:right;">Дії</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($users as $u): 
                            $isBanned = (int)$u['is_banned'] === 1;
                            $rolesForUser = $userRolesMap[$u['id']] ?? [];
                        ?>
                            <tr class="user-row">
                                <td style="color:var(--text-muted); font-family:'JetBrains Mono', monospace; font-size:12px;">#<?= $u['id'] ?></td>
                                <td>
                                    <div class="user-identity">
                                        <div class="ui-avatar"><?= mb_strtoupper(mb_substr($u['username'], 0, 1)) ?></div>
                                        <div>
                                            <div class="user-name" style="font-weight:500; color:var(--text-main);"><?= htmlspecialchars($u['username']) ?></div>
                                            <?php if (!empty($u['portal_email'])): ?><div class="user-meta"><?= htmlspecialchars($u['portal_email']) ?></div><?php elseif (!empty($u['email'])): ?><div class="user-meta"><?= htmlspecialchars($u['email']) ?></div><?php endif; ?>
                                            <div style="font-size:12px; color:var(--text-muted);"><?= $u['role'] === 'governor' ? 'Системний акаунт' : 'Громадянин' ?></div>
                                        </div>
                                    </div>
                                </td>
                                <td>
                                    <div style="display:flex; flex-wrap:wrap; gap:4px;">
                                        <?php if ($u['role'] === 'governor'): ?>
                                            <span class="ui-badge warning">Губернатор</span>
                                        <?php else: ?>
                                            <?php foreach($rolesForUser as $r): ?>
                                                <span class="ui-badge"><?= htmlspecialchars($r['name']) ?></span>
                                            <?php endforeach; ?>
                                            <button type="button" class="ui-btn ui-btn-secondary" style="padding:2px 6px; font-size:11px;" onclick='openRolesModal(<?= $u['id'] ?>, "<?= htmlspecialchars($u['username'], ENT_QUOTES) ?>", <?= json_encode(array_map('intval', array_column($rolesForUser, 'id'))) ?>)'>+</button>
                                        <?php endif; ?>
                                    </div>
                                </td>
                                <td>
                                    <?php if ($isBanned): ?>
                                        <span class="ui-badge danger">Заблоковано</span>
                                    <?php else: ?>
                                        <span class="ui-badge success">Активний</span>
                                    <?php endif; ?>
                                </td>
                                <td style="text-align:right;">
                                    <?php if ($u['role'] !== 'governor'): ?>
                                        <?php if (false && isGovernor() && $portalEmailSchemaReady): ?>
                                            <button type="button" class="ui-btn ui-btn-secondary" style="padding:4px 8px;font-size:12px;" onclick='openPortalEmailModal(<?= (int)$u['id'] ?>, <?= json_encode($u['username'], JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP) ?>, <?= json_encode($u['portal_email'] ?? '', JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP) ?>)'>Пошта</button>
                                        <?php endif; ?>
                                        <?php if (isGovernor() || can('can_manage_users')): ?>
                                            <button type="button" class="ui-btn ui-btn-secondary" onclick='openUserEditModal(<?= (int)$u['id'] ?>, <?= json_encode($u['username'], JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP) ?>, <?= json_encode($u['email'] ?? '', JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP) ?>, <?= json_encode($u['portal_email'] ?? '', JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP) ?>)'>✎ Редагувати</button>
                                        <?php endif; ?>
                                        <form method="POST" style="display:inline;">
                                            <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
                                            <input type="hidden" name="user_id" value="<?= $u['id'] ?>">
                                            <input type="hidden" name="current_tab" value="users">
                                            <?php if ($isBanned): ?>
                                                <button type="submit" name="action" value="unban_user" class="ui-btn ui-btn-secondary" style="padding:4px 8px; font-size:12px;">Розбан</button>
                                            <?php else: ?>
                                                <button type="submit" name="action" value="ban_user" class="ui-btn ui-btn-secondary" style="padding:4px 8px; font-size:12px;">Бан</button>
                                            <?php endif; ?>
                                        </form>
                                        <button type="button" class="ui-btn ui-btn-danger" style="padding:4px 8px; font-size:12px;" onclick="confirmDelete(<?= $u['id'] ?>, '<?= htmlspecialchars($u['username'], ENT_QUOTES) ?>')">✕</button>
                                    <?php else: ?>
                                        <span style="font-size:12px; color:var(--text-muted);">Захищений</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- ================= ІСТОРІЯ ЗАПРОШЕНЬ ================= -->
        <div id="content-invites" class="adm-tab">
            <div class="adm-header">
                <div>
                    <h1>Архів реєстрацій за посиланнями</h1>
                    <p>Історія всіх згенерованих запрошень та хто за ними зареєструвався.</p>
                </div>
            </div>

            <div class="ui-table-wrapper">
                <table class="ui-table">
                    <thead>
                        <tr>
                            <th>Дата створення</th>
                            <th>Роль у запрошенні</th>
                            <th>Статус</th>
                            <th>Зареєстрований користувач</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($invitesHistory)): ?>
                            <tr><td colspan="4" style="text-align:center; color:var(--text-muted); padding:30px;">Історія порожня</td></tr>
                        <?php else: foreach($invitesHistory as $inv): ?>
                            <tr>
                                <td style="font-family:'JetBrains Mono', monospace; font-size:12px; color:var(--text-muted);">
                                    <?= date('d.m.Y H:i', strtotime($inv['created_at'] ?? 'now')) ?>
                                </td>
                                <td>
                                    <?php if ($inv['role_name']): ?>
                                        <span class="ui-badge"><?= htmlspecialchars($inv['role_name']) ?></span>
                                    <?php else: ?>
                                        <span style="color:var(--text-muted); font-size:12px;">Без ролі</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if (!empty($inv['registered_username'])): ?>
                                        <span class="ui-badge success">Використано</span>
                                    <?php elseif (strtotime($inv['expires_at']) < time()): ?>
                                        <span class="ui-badge danger">Прострочено</span>
                                    <?php else: ?>
                                        <span class="ui-badge warning">Активне</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if (!empty($inv['registered_username'])): ?>
                                        <div style="display:flex; align-items:center; gap:8px;">
                                            <div class="ui-avatar" style="width:20px; height:20px; font-size:10px;">
                                                <?= mb_strtoupper(mb_substr($inv['registered_username'], 0, 1)) ?>
                                            </div>
                                            <b style="color:var(--text-main);"><?= htmlspecialchars($inv['registered_username']) ?></b>
                                            <span style="font-size:11px; color:var(--text-muted);">(<?= date('d.m.Y H:i', strtotime($inv['registered_at'])) ?>)</span>
                                        </div>
                                    <?php else: ?>
                                        <span style="color:var(--text-dim); font-size:12px;">—</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- ================= ROLES ================= -->
        <div id="content-roles" class="adm-tab">
            <div class="adm-header">
                <div>
                    <h1>Ролі та Доступи</h1>
                    <p>Налаштування прав для груп користувачів.</p>
                </div>
                <button class="ui-btn ui-btn-primary" onclick="openRoleModal()">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 5v14M5 12h14"/></svg>
                    Створити роль
                </button>
            </div>

            <div style="display:grid; grid-template-columns: repeat(auto-fill, minmax(320px, 1fr)); gap:16px;">
                <?php foreach($roles as $r): ?>
                    <div class="ui-card" style="position:relative;">
                        <div style="position:absolute; top:16px; right:16px;">
                            <button class="ui-btn ui-btn-secondary" style="padding:4px 8px; font-size:12px;" onclick='editRole(<?= json_encode($r) ?>)'>Змінити</button>
                        </div>
                        <h3 style="margin:0 0 16px; font-size:15px; color:var(--text-main); font-weight:600;"><?= htmlspecialchars($r['name']) ?></h3>
                        <div style="display:flex; flex-wrap:wrap; gap:6px;">
                            <?php 
                            $permLabels = [
                                'can_manage_users' => 'Адмін: Користувачі', 'can_manage_roles' => 'Адмін: Ролі', 'can_manage_settings' => 'Адмін: Налаштування', 'can_revoke_attorneys' => 'Реєстр адвокатів: анулювати ліцензії', 'can_manage_attorneys' => 'Реєстр адвокатів: повне керування',
                                'can_view_cases' => 'Справи: Перегляд', 'can_create_cases' => 'Справи: Створення', 'can_judge_cases' => 'Суддівство',
                                'can_post_decree' => 'Створення постанов', 'can_delete_decrees' => 'Видалення постанов', 'can_create_laws' => 'Закони', 'can_view_petitions' => 'Звернення: Перегляд', 'can_answer_petitions' => 'Звернення: Відповідь'
                            ];
                            $hasPerms = false;
                            foreach($permLabels as $key => $label) {
                                if (!empty($r[$key])) { 
                                    echo "<span class='ui-badge' style='font-size:11px;'>$label</span>"; 
                                    $hasPerms = true; 
                                }
                            }
                            if (!$hasPerms) echo "<span style='font-size:12px; color:var(--text-muted); font-style:italic;'>Базові права (без особливих доступів)</span>";
                            ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>

        <!-- ================= LOGS ================= -->
        <div id="content-logs" class="adm-tab">
            <div class="adm-header">
                <div>
                    <h1>Логи та Історія</h1>
                    <p>Повний журнал дій адміністрації та користувачів.</p>
                </div>
            </div>

            <div class="ui-table-wrapper">
                <table class="ui-table">
                    <thead>
                        <tr>
                            <th style="width: 160px;">Час</th>
                            <th>Користувач</th>
                            <th>Дія</th>
                            <th>Об'єкт</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach($logs as $log): ?>
                            <tr>
                                <td style="font-family:'JetBrains Mono', monospace; font-size:12px; color:var(--text-muted);"><?= date('Y-m-d H:i', strtotime($log['created_at'])) ?></td>
                                <td style="font-weight:500; color:var(--text-main);"><?= htmlspecialchars($log['username']) ?></td>
                                <td style="color:var(--text-muted);"><?= activity_text($log['action']) ?></td>
                                <td style="color:var(--text-main);"><?= htmlspecialchars($log['target_title'] ?? '—') ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- ================= SETTINGS ================= -->
        <div id="content-settings" class="adm-tab">
            <div class="adm-header">
                <div>
                    <h1>Налаштування системи</h1>
                    <p>Глобальні параметри порталу.</p>
                </div>
            </div>

            <div class="ui-card" style="max-width:600px;">
                <form method="POST" onsubmit="showToast('Налаштування збережено', 'success'); return false;">
                    <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
                    <div style="margin-bottom:24px;">
                        <label style="display:block; font-size:13px; margin-bottom:8px; color:var(--text-main); font-weight:500;">Назва порталу</label>
                        <input type="text" class="ui-input" value="Government State of San-Andreas" disabled style="opacity:0.6;">
                    </div>

                    <div style="margin-bottom:24px; display:flex; align-items:center; justify-content:space-between; border:1px solid var(--border-main); padding:16px; border-radius:8px;">
                        <div>
                            <div style="font-weight:500; color:var(--text-main); font-size:13px;">Режим технічного обслуговування</div>
                            <div style="font-size:12px; color:var(--text-muted); margin-top:4px;">Закрити доступ для всіх, крім адміністраторів.</div>
                        </div>
                        <input type="checkbox" style="width:18px; height:18px; accent-color:var(--text-main); cursor:pointer;">
                    </div>

                    <button type="submit" class="ui-btn ui-btn-primary">Зберегти налаштування</button>
                </form>
            </div>
        </div>

    </main>
</div>

<!-- МОДАЛКА: ЗАПРОШЕННЯ -->
<div id="inviteModal" class="ui-modal-overlay">
    <div class="ui-modal" style="max-width:480px;">
        <h2>Створити запрошення</h2>
        <form method="POST">
            <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
            <input type="hidden" name="action" value="create_invite">
            <input type="hidden" name="current_tab" value="users">

            <div style="margin-bottom:20px;">
                <label for="inviteEmail" style="display:block; font-size:13px; margin-bottom:8px; color:var(--text-main); font-weight:500;">Електронна адреса співробітника</label>
                <input id="inviteEmail" type="email" name="email" class="ui-input" required maxlength="254" autocomplete="email" placeholder="name@example.com">
            </div>
            
            <div style="margin-bottom:24px;">
                <label style="display:block; font-size:13px; margin-bottom:8px; color:var(--text-main); font-weight:500;">Роль для нового користувача</label>
                <select name="role_id" class="ui-input">
                    <option value="">— Без ролі —</option>
                    <?php foreach($roles as $r): ?>
                        <option value="<?= $r['id'] ?>"><?= htmlspecialchars($r['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div style="display:flex; justify-content:flex-end; gap:12px;">
                <button type="button" class="ui-btn ui-btn-secondary" onclick="document.getElementById('inviteModal').classList.remove('active')">Скасувати</button>
                <button type="submit" class="ui-btn ui-btn-primary">Створити лінк</button>
            </div>
        </form>
    </div>
</div>

<!-- МОДАЛКА: ПРИЗНАЧЕННЯ РОЛЕЙ КОРИСТУВАЧУ -->
<?php if (isGovernor() || can('can_manage_users')): ?>
<div id="userEditModal" class="ui-modal-overlay">
    <div class="ui-modal" style="max-width:560px;">
        <h2>Редагування користувача <span id="userEditTitle" style="color:var(--text-muted);"></span></h2>
        <form method="POST" autocomplete="off">
            <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
            <input type="hidden" name="action" value="save_user_profile">
            <input type="hidden" name="user_id" id="userEditId">
            <div class="user-edit-grid">
                <div class="user-edit-field">
                    <label for="userEditUsername">Нікнейм</label>
                    <input class="ui-input" id="userEditUsername" name="username" minlength="3" maxlength="40" required>
                </div>
                <div class="user-edit-field">
                    <label for="userEditEmail">Контактна пошта</label>
                    <input class="ui-input" id="userEditEmail" name="email" type="email" maxlength="254" placeholder="Не вказана">
                </div>
                <div class="user-edit-field" style="grid-column:1/-1;">
                    <label for="userEditPassword">Новий пароль</label>
                    <input class="ui-input" id="userEditPassword" name="new_password" type="password" minlength="12" maxlength="128" autocomplete="new-password" placeholder="Залиште порожнім, щоб не змінювати">
                    <small>Пароль має містити від 12 до 128 символів.</small>
                </div>
                <?php if (isGovernor() && $portalEmailSchemaReady): ?>
                <div class="user-edit-field" style="grid-column:1/-1;">
                    <label for="userEditPortalEmail">Портальна адреса</label>
                    <input class="ui-input" id="userEditPortalEmail" name="portal_email" type="email" maxlength="254" placeholder="name@custom.state">
                    <small>Адреса з доменом .state. Очистіть поле, щоб зняти призначення адреси.</small>
                </div>
                <?php endif; ?>
            </div>
            <div style="display:flex;justify-content:flex-end;gap:10px;margin-top:24px;">
                <button type="button" class="ui-btn ui-btn-secondary" onclick="document.getElementById('userEditModal').classList.remove('active')">Скасувати</button>
                <button type="submit" class="ui-btn ui-btn-primary">Зберегти зміни</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<?php if (isGovernor() && $portalEmailSchemaReady): ?>
<div id="portalEmailModal" class="ui-modal-overlay">
    <div class="ui-modal" style="max-width:480px;">
        <h2>Портальна адреса: <span id="portalEmailModalUser" style="color:var(--text-muted);"></span></h2>
        <form method="POST">
            <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
            <input type="hidden" name="action" value="set_portal_email">
            <input type="hidden" name="user_id" id="portalEmailModalUserId">
            <label style="display:block;margin:0 0 8px;color:var(--text-muted);font-size:13px;">Адреса користувача (домен .state). Залиште порожнім, щоб дозволити користувачу вибрати адресу самостійно.</label>
            <input type="email" name="portal_email" id="portalEmailModalInput" class="ui-input" maxlength="254" placeholder="name@custom.state" autocomplete="off">
            <div style="display:flex;justify-content:flex-end;gap:12px;margin-top:20px;">
                <button type="button" class="ui-btn ui-btn-secondary" onclick="document.getElementById('portalEmailModal').classList.remove('active')">Скасувати</button>
                <button type="submit" class="ui-btn ui-btn-primary">Зберегти адресу</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<div id="rolesModal" class="ui-modal-overlay">
    <div class="ui-modal">
        <h2>Ролі: <span id="modalUsername" style="color:var(--text-muted);"></span></h2>
        <form method="POST">
            <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
            <input type="hidden" name="action" value="save_multi_roles">
            <input type="hidden" name="user_id" id="modalUserId">
            <input type="hidden" name="current_tab" value="users">
            
            <div class="ui-perm-grid" style="border:1px solid var(--border-main); border-radius:8px; margin-bottom:24px;">
                <?php foreach($roles as $r): ?>
                    <label class="ui-perm-item">
                        <input type="checkbox" name="role_ids[]" value="<?= $r['id'] ?>">
                        <div class="ui-perm-text"><?= htmlspecialchars($r['name']) ?></div>
                    </label>
                <?php endforeach; ?>
            </div>
            <div style="display:flex; justify-content:flex-end; gap:12px;">
                <button type="button" class="ui-btn ui-btn-secondary" onclick="document.getElementById('rolesModal').classList.remove('active')">Скасувати</button>
                <button type="submit" class="ui-btn ui-btn-primary">Зберегти ролі</button>
            </div>
        </form>
    </div>
</div>

<!-- МОДАЛКА: СТВОРЕННЯ / РЕДАГУВАННЯ РОЛІ -->
<div id="roleModal" class="ui-modal-overlay">
    <div class="ui-modal">
        <h2 id="roleModalTitle">Нова роль</h2>
        <form method="POST">
            <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
            <input type="hidden" name="action" value="save_role">
            <input type="hidden" name="role_id" id="roleIdInput" value="0">
            <input type="hidden" name="current_tab" value="roles">

            <div style="margin-bottom:24px;">
                <label style="display:block; font-size:13px; margin-bottom:8px; color:var(--text-main); font-weight:500;">Назва ролі</label>
                <input type="text" name="role_name" id="roleNameInput" class="ui-input" required placeholder="Наприклад: Суддя">
            </div>

            <!-- АДМІН -->
            <div class="ui-perm-group">
                <div class="ui-perm-header">Усі дозволи системи</div>
                <p class="ui-perm-text">Список формується за всіма правами, які є в схемі сайту. Нові права також з’являться тут автоматично.</p>
                <div class="ui-perm-grid">
                    <?php foreach ($rolePermissionColumns as $permission): ?>
                        <label class="ui-perm-item">
                            <input type="checkbox" name="perms[]" value="<?= htmlspecialchars($permission, ENT_QUOTES, 'UTF-8') ?>">
                            <div class="ui-perm-text"><?= htmlspecialchars($rolePermissionLabels[$permission] ?? $permission, ENT_QUOTES, 'UTF-8') ?></div>
                        </label>
                    <?php endforeach; ?>
                </div>
            </div>
            <div style="display:flex; justify-content:flex-end; gap:12px; margin-top:32px;">
                <button type="button" class="ui-btn ui-btn-secondary" onclick="document.getElementById('roleModal').classList.remove('active')">Скасувати</button>
                <button type="submit" class="ui-btn ui-btn-primary">Зберегти роль</button>
            </div>
        </form>
    </div>
</div>

<script>
    // Всі функції тостів та підтверджень вже підключені глобально в footer.php!

    // Перемикання вкладок
    function switchTab(tabId) {
        document.querySelectorAll('.adm-tab').forEach(el => el.classList.remove('active'));
        document.querySelectorAll('.adm-sidebar a').forEach(el => el.classList.remove('active'));
        document.getElementById('content-' + tabId).classList.add('active');
        document.getElementById('tab-' + tabId).classList.add('active');
        history.replaceState(null, null, '?tab=' + tabId);
    }

    // Виводимо флеш-повідомлення при завантаженні (якщо є)
    <?php if ($flashMsg): ?>
        document.addEventListener('DOMContentLoaded', () => {
            showToast(<?= json_encode($flashMsg['text']) ?>, <?= json_encode($flashMsg['type']) ?>);
        });
    <?php endif; ?>

    // КОПІЮВАННЯ З ГАЛОЧКОЮ
    function copyToClipboard(btn, text) {
        if (!navigator.clipboard || !navigator.clipboard.writeText) {
            window.showToast('Браузер не дозволив скопіювати посилання.', 'error');
            return;
        }
        navigator.clipboard.writeText(text).then(() => {
            window.showToast('Посилання скопійовано.', 'success');
            const textEl = btn.querySelector('.btn-text');
            const checkEl = btn.querySelector('.btn-check');
            
            if (textEl && checkEl) {
                textEl.style.display = 'none';
                checkEl.style.display = 'inline-block';
                
                setTimeout(() => {
                    textEl.style.display = 'inline-block';
                    checkEl.style.display = 'none';
                }, 2000);
            }
        }).catch(() => window.showToast('Не вдалося скопіювати посилання.', 'error'));
    }

    // Пошук
    function filterUsers() {
        const input = document.getElementById('userSearch');
        const filter = input.value.toLowerCase();
        const rows = document.querySelectorAll('.user-row');
        rows.forEach(row => {
            row.style.display = row.textContent.toLowerCase().includes(filter) ? '' : 'none';
        });
    }

    // Модалки
    function openInviteModal() { document.getElementById('inviteModal').classList.add('active'); }
    function openUserEditModal(uid, username, email, portalEmail) {
        document.getElementById('userEditId').value = uid;
        document.getElementById('userEditTitle').textContent = username;
        document.getElementById('userEditUsername').value = username || '';
        document.getElementById('userEditEmail').value = email || '';
        document.getElementById('userEditPassword').value = '';
        const portalInput = document.getElementById('userEditPortalEmail');
        if (portalInput) portalInput.value = portalEmail || '';
        document.getElementById('userEditModal').classList.add('active');
    }
    function openRolesModal(uid, uname, roleIds) {
        document.getElementById('modalUserId').value = uid;
        document.getElementById('modalUsername').textContent = uname;
        document.querySelectorAll('#rolesModal input[type="checkbox"]').forEach(cb => {
            cb.checked = roleIds.includes(Number(cb.value));
        });
        document.getElementById('rolesModal').classList.add('active');
    }

    function openPortalEmailModal(uid, uname, email) {
        document.getElementById('portalEmailModalUserId').value = uid;
        document.getElementById('portalEmailModalUser').textContent = uname;
        document.getElementById('portalEmailModalInput').value = email || '';
        document.getElementById('portalEmailModal').classList.add('active');
    }
    function openRoleModal() {
        document.getElementById('roleModalTitle').textContent = 'Створити роль';
        document.getElementById('roleIdInput').value = '0';
        document.getElementById('roleNameInput').value = '';
        document.querySelectorAll('#roleModal input[type="checkbox"]').forEach(cb => cb.checked = false);
        document.getElementById('roleModal').classList.add('active');
    }
    function editRole(r) {
        document.getElementById('roleModalTitle').textContent = 'Редагувати роль: ' + r.name;
        document.getElementById('roleIdInput').value = r.id;
        document.getElementById('roleNameInput').value = r.name;
        document.querySelectorAll('#roleModal input[type="checkbox"]').forEach(cb => {
            cb.checked = (r[cb.value] == 1);
        });
        document.getElementById('roleModal').classList.add('active');
    }

    // ВИКОРИСТАННЯ ГЛОБАЛЬНОГО CONFIRM
    function confirmDelete(uid, uname) {
        showConfirm(
            'Видалити користувача?', 
            'Ви впевнені, що хочете назавжди видалити ' + uname + '? Цю дію неможливо скасувати.', 
            'Видалити', 
            'Скасувати', 
            true // Червона кнопка
        ).then(result => {
            if (result) {
                const form = document.createElement('form');
                form.method = 'POST';
                form.innerHTML = `
                    <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
                    <input type="hidden" name="action" value="delete_user">
                    <input type="hidden" name="user_id" value="${uid}">
                    <input type="hidden" name="current_tab" value="users">
                `;
                document.body.appendChild(form);
                form.submit();
            }
        });
    }

    // Графік
    document.addEventListener('DOMContentLoaded', () => {
        const urlParams = new URLSearchParams(window.location.search);
        const tab = urlParams.get('tab');
        if (tab) switchTab(tab);

        const ctx = document.getElementById('activityChart').getContext('2d');
        new Chart(ctx, {
            type: 'line',
            data: {
                labels: ['Пн', 'Вт', 'Ср', 'Чт', 'Пт', 'Сб', 'Нд'],
                datasets: [{
                    data: [12, 19, 15, 25, 22, 10, 8],
                    borderColor: '#fafafa', borderWidth: 2,
                    pointBackgroundColor: '#09090b', pointBorderColor: '#fafafa', pointBorderWidth: 2, pointRadius: 3,
                    tension: 0.3
                }]
            },
            options: {
                responsive: true, plugins: { legend: { display: false } },
                scales: {
                    y: { beginAtZero: true, grid: { color: '#27272a' }, ticks: { color: '#a1a1aa', font: { family: 'JetBrains Mono', size: 11 } } },
                    x: { grid: { display: false }, ticks: { color: '#a1a1aa', font: { size: 11 } } }
                }
            }
        });
    });
</script>

<?php require 'includes/footer.php'; ?>
</body>
</html>
