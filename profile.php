<?php
require 'db.php';
if (!isLoggedIn()) { header("Location: auth.php?mode=login"); exit; }

$uid = (int)$_SESSION['user_id'];
$errors = [];
$success = null;

/* ====== ЗМІНА ПАРОЛЯ ====== */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'update_password') {
    if (!csrf_check($_POST['csrf'] ?? null)) {
        $errors[] = 'Сесія застаріла. Оновіть сторінку.';
    } else {
        $current = $_POST['current_password'] ?? '';
        $new     = $_POST['new_password'] ?? '';
        $confirm = $_POST['confirm_password'] ?? '';

        $stmt = $pdo->prepare("SELECT password FROM users WHERE id = ?");
        $stmt->execute([$uid]);
        $hash = $stmt->fetchColumn();

        if (!password_verify($current, $hash))      $errors[] = 'Поточний пароль невірний.';
        elseif (mb_strlen($new) < 12 || mb_strlen($new) > 128) $errors[] = 'Новий пароль має містити від 12 до 128 символів.';
        elseif ($new !== $confirm)                  $errors[] = 'Паролі не збігаються.';
        else {
            $pdo->prepare("UPDATE users SET password = ? WHERE id = ?")
                ->execute([password_hash($new, PASSWORD_DEFAULT), $uid]);
            session_regenerate_id(true);
            log_activity($pdo, $uid, 'updated', null, 'Зміна пароля');
            $success = 'Пароль успішно оновлено.';
        }
    }
}

/* ====== ПОШТА ПОРТАЛУ ====== */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'update_portal_email') {
    if (!csrf_check($_POST['csrf'] ?? null)) {
        $errors[] = 'Сесія застаріла. Оновіть сторінку.';
        } elseif (empty($portalEmailSchemaReady) || !function_exists('portal_email_domain_for_user')) {
        $errors[] = 'Поштова адреса порталу тимчасово недоступна.';
    } else {
        $localPart = strtolower(trim((string)($_POST['portal_email_local'] ?? '')));
        $state = $pdo->prepare('SELECT portal_email_locked FROM users WHERE id = ?');
        $state->execute([$uid]);
        if ((int)$state->fetchColumn() === 1) {
            $errors[] = 'Цю адресу призначив губернатор. Зверніться до адміністрації, щоб її змінити.';
        } elseif (!portal_email_local_part_valid($localPart)) {
            $errors[] = 'Введіть локальну частину адреси: латинські літери, цифри, крапка, дефіс або плюс.';
        } else {
            $address = $localPart . '@' . portal_email_domain_for_user($pdo, $uid);
            $check = $pdo->prepare('SELECT id FROM users WHERE portal_email = ? AND id <> ? LIMIT 1');
            $check->execute([$address, $uid]);
            if ($check->fetchColumn()) {
                $errors[] = 'Ця поштова адреса вже зайнята.';
            } else {
                try {
                    $pdo->prepare('UPDATE users SET portal_email = ? WHERE id = ?')->execute([$address, $uid]);
                    $success = 'Поштову адресу порталу оновлено.';
                } catch (PDOException $e) {
                    $errors[] = 'Не вдалося зберегти поштову адресу.';
                }
            }
        }
    }
}

/* ====== АВАТАР ====== */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'upload_avatar') {
    if (!csrf_check($_POST['csrf'] ?? null)) {
        $errors[] = 'Сесія застаріла.';
    } elseif (!isset($_FILES['avatar']) || $_FILES['avatar']['error'] !== UPLOAD_ERR_OK) {
        $errors[] = 'Файл не отримано.';
    } else {
        $file    = $_FILES['avatar'];
        try {
            $new_name = security_store_upload($file, ['jpg','jpeg','png','gif','webp'], 5 * 1024 * 1024, 'avatars');
            $old = $pdo->prepare("SELECT avatar FROM users WHERE id = ?");
            $old->execute([$uid]);
            $oldFile = $old->fetchColumn();
            if ($oldFile && security_is_upload_reference($oldFile) && strpos($oldFile, 'uploads/avatars/') === 0) @unlink($oldFile);
            $pdo->prepare("UPDATE users SET avatar = ? WHERE id = ?")->execute([$new_name, $uid]);
            $success = 'Аватарку успішно оновлено.';
        } catch (RuntimeException $e) {
            $errors[] = $e->getMessage();
        }
    }
}

/* ====== ПІДПИС ====== */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'upload_signature') {
    if (!csrf_check($_POST['csrf'] ?? null)) {
        $errors[] = 'Сесія застаріла.';
    } elseif (!isset($_FILES['signature']) || $_FILES['signature']['error'] !== UPLOAD_ERR_OK) {
        $errors[] = 'Файл не отримано.';
    } else {
        $file = $_FILES['signature'];
        try {
            $new_name = security_store_upload($file, ['png'], 2 * 1024 * 1024, 'signatures');
            $old = $pdo->prepare("SELECT signature FROM users WHERE id = ?");
            $old->execute([$uid]);
            $oldFile = $old->fetchColumn();
            if ($oldFile && security_is_upload_reference($oldFile) && strpos($oldFile, 'uploads/signatures/') === 0) @unlink($oldFile);
            $pdo->prepare("UPDATE users SET signature = ? WHERE id = ?")->execute([$new_name, $uid]);
            $success = 'Підпис успішно оновлено.';
        } catch (RuntimeException $e) {
            $errors[] = $e->getMessage();
        }
    }
}

/* ====== ВИДАЛЕННЯ ПІДПИСУ ====== */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete_signature') {
    if (!csrf_check($_POST['csrf'] ?? null)) {
        $errors[] = 'Сесія застаріла.';
    } else {
        $old = $pdo->prepare("SELECT signature FROM users WHERE id = ?");
        $old->execute([$uid]);
        $oldFile = $old->fetchColumn();
        if ($oldFile && security_is_upload_reference($oldFile) && strpos($oldFile, 'uploads/signatures/') === 0) @unlink($oldFile);
        $pdo->prepare("UPDATE users SET signature = NULL WHERE id = ?")->execute([$uid]);
        $success = 'Підпис видалено.';
    }
}

/* ====== ДАНІ ====== */
$stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
$stmt->execute([$uid]);
$userData  = $stmt->fetch();
$regDate   = $userData['created_at'] ? date('d.m.Y', strtotime($userData['created_at'])) : date('d.m.Y');
$avatar    = $userData['avatar'];
$signature = $userData['signature'] ?? null;
$portalEmail = $userData['portal_email'] ?? '';
$portalEmailLocked = !empty($userData['portal_email_locked']);
$portalEmailDomain = isGovernor() ? 'gov.state' : 'civil.state';
if (!empty($portalEmailSchemaReady) && function_exists('portal_email_domain_for_user')) {
    try {
        $portalEmailDomain = portal_email_domain_for_user($pdo, $uid);
    } catch (Throwable $e) {
        error_log('Profile portal email domain lookup failed: ' . $e->getMessage());
    }
}

$allRoles = getUserRoles($pdo, $uid);

$stats = ['petitions' => 0, 'decrees' => 0, 'laws' => 0, 'cases' => 0, 'news' => 0];
foreach ([
    'petitions' => ['SELECT COUNT(*) FROM petitions WHERE user_id = ?', $uid],
    'decrees'   => ['SELECT COUNT(*) FROM decrees WHERE author_id = ?', $uid],
    'laws'      => ['SELECT COUNT(*) FROM law_posts WHERE author_id = ?', $uid],
    'cases'     => ['SELECT COUNT(*) FROM criminal_cases WHERE author_id = ?', $uid],
    'news'      => ['SELECT COUNT(*) FROM news WHERE author_id = ?', $uid],
] as $key => [$sql, $param]) {
    try {
        $s = $pdo->prepare($sql);
        $s->execute([$param]);
        $stats[$key] = (int)$s->fetchColumn();
    } catch (PDOException $e) {}
}

$recentActions = [];
try {
    $ra = $pdo->prepare("SELECT * FROM activity_log WHERE user_id = ? ORDER BY created_at DESC LIMIT 12");
    $ra->execute([$uid]);
    $recentActions = $ra->fetchAll();
} catch (PDOException $e) {}

$myPetitions = [];
try {
    $mp = $pdo->prepare("SELECT id, subject, status, created_at FROM petitions WHERE user_id = ? ORDER BY created_at DESC LIMIT 5");
    $mp->execute([$uid]);
    $myPetitions = $mp->fetchAll();
} catch (PDOException $e) {}

$pageTitle = 'Мій профіль';
$active = 'profile';
require 'includes/header.php';
?>

<style>
    /* ============================================================
       PROFILE — єдина палітра (Charcoal / Royal Blue), без різнобарв'я
       ============================================================ */
    :root {
        --pf-bg: #0E0E11;
        --pf-surface: #17171B;
        --pf-surface-2: #1D1D22;
        --pf-border: rgba(255, 255, 255, 0.07);
        --pf-border-hover: rgba(255, 255, 255, 0.14);
        --pf-text: #ECEDF0;
        --pf-text-2: #A0A2A8;
        --pf-text-3: #6A6A72;
        --pf-accent: #4169E1;
        --pf-accent-2: #5B7FE8;
        --pf-accent-soft: rgba(65, 105, 225, 0.12);
        --pf-danger: #E5484D;
        --pf-success: #30A46C;
        --pf-warning: #F5A623;
        --pf-radius: 14px;
    }

    body {
        background-color: var(--pf-bg);
        background-image:
            radial-gradient(circle at 12% 8%, rgba(65, 105, 225, 0.09), transparent 45%),
            radial-gradient(circle at 88% 92%, rgba(65, 105, 225, 0.05), transparent 45%);
        min-height: 100vh;
    }

    .pf-page {
        max-width: 1080px;
        margin: 2.5rem auto;
        padding: 0 1.5rem;
        display: flex;
        flex-direction: column;
        gap: 1.5rem;
    }

    /* ===== HERO ===== */
    .pf-hero {
        position: relative;
        background: var(--pf-surface);
        border: 1px solid var(--pf-border);
        border-radius: 18px;
        padding: 2.25rem 2rem;
        overflow: hidden;
    }
    .pf-hero::before {
        content: '';
        position: absolute;
        top: -80px; right: -80px;
        width: 260px; height: 260px;
        background: radial-gradient(circle, var(--pf-accent-soft), transparent 65%);
        pointer-events: none;
    }
    .pf-hero-inner {
        position: relative;
        display: grid;
        grid-template-columns: auto 1fr;
        gap: 1.75rem;
        align-items: center;
    }
    @media (max-width: 720px) {
        .pf-hero-inner { grid-template-columns: 1fr; text-align: center; justify-items: center; }
    }

    /* Аватар */
    .pf-avatar-wrap {
        position: relative;
        width: 108px; height: 108px;
        border-radius: 50%;
        padding: 3px;
        background: var(--pf-surface-2);
        border: 1px solid var(--pf-border-hover);
        flex-shrink: 0;
    }
    .pf-avatar {
        width: 100%; height: 100%;
        border-radius: 50%;
        background: var(--pf-bg);
        display: flex;
        align-items: center;
        justify-content: center;
        overflow: hidden;
        position: relative;
        cursor: pointer;
    }
    .pf-avatar img { width: 100%; height: 100%; object-fit: cover; }
    .pf-avatar svg { width: 44px; height: 44px; stroke: var(--pf-text-3); stroke-width: 1.5; }
    .pf-avatar-overlay {
        position: absolute;
        inset: 0;
        background: rgba(0,0,0,0.6);
        color: #fff;
        display: flex;
        flex-direction: column;
        align-items: center;
        justify-content: center;
        gap: 4px;
        opacity: 0;
        transition: opacity 0.2s;
        border-radius: 50%;
        font-size: 0.65rem;
        font-weight: 600;
        text-transform: uppercase;
        letter-spacing: 0.5px;
    }
    .pf-avatar:hover .pf-avatar-overlay { opacity: 1; }
    .pf-avatar-overlay svg { width: 20px; height: 20px; stroke-width: 2; }

    /* Інформація */
    .pf-info { min-width: 0; }
    .pf-info h1 {
        font-size: 1.85rem;
        font-weight: 700;
        margin: 0 0 0.45rem;
        color: var(--pf-text);
        letter-spacing: -0.4px;
        line-height: 1.15;
    }
    .pf-badges {
        display: flex;
        gap: 0.4rem;
        flex-wrap: wrap;
        margin-bottom: 0.85rem;
    }
    .pf-badge {
        display: inline-flex;
        align-items: center;
        gap: 0.35rem;
        padding: 0.3rem 0.7rem;
        border-radius: 50px;
        font-size: 0.75rem;
        font-weight: 600;
        letter-spacing: 0.2px;
        background: var(--pf-surface-2);
        border: 1px solid var(--pf-border);
        color: var(--pf-text-2);
    }
    .pf-badge svg { width: 0.85rem; height: 0.85rem; stroke-width: 2; }
    .pf-badge.gov {
        background: rgba(65, 105, 225, 0.12);
        border-color: rgba(65, 105, 225, 0.3);
        color: var(--pf-accent-2);
    }
    .pf-badge.role {
        background: rgba(65, 105, 225, 0.08);
        border-color: rgba(65, 105, 225, 0.22);
        color: var(--pf-accent-2);
    }

    .pf-meta {
        display: flex;
        gap: 1.25rem;
        flex-wrap: wrap;
        font-size: 0.85rem;
        color: var(--pf-text-3);
    }
    .pf-meta span {
        display: inline-flex;
        align-items: center;
        gap: 0.35rem;
    }
    .pf-meta svg { width: 0.9rem; height: 0.9rem; stroke: var(--pf-text-3); stroke-width: 2; }

    /* ===== STATS ===== */
    .pf-stats {
        position: relative;
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(120px, 1fr));
        gap: 0.75rem;
        margin-top: 1.75rem;
        padding-top: 1.75rem;
        border-top: 1px solid var(--pf-border);
    }
    .pf-stat {
        padding: 0.9rem 1rem;
        background: var(--pf-surface-2);
        border: 1px solid var(--pf-border);
        border-radius: 12px;
        transition: border-color 0.2s, transform 0.2s;
    }
    .pf-stat:hover {
        border-color: var(--pf-border-hover);
        transform: translateY(-1px);
    }
    .pf-stat-value {
        font-size: 1.5rem;
        font-weight: 700;
        color: var(--pf-text);
        line-height: 1;
        margin-bottom: 0.35rem;
        font-variant-numeric: tabular-nums;
    }
    .pf-stat-label {
        font-size: 0.7rem;
        color: var(--pf-text-3);
        text-transform: uppercase;
        letter-spacing: 0.6px;
        font-weight: 600;
    }

    /* ===== TABS ===== */
    .pf-tabs {
        display: flex;
        gap: 0.25rem;
        padding: 0.35rem;
        background: var(--pf-surface);
        border: 1px solid var(--pf-border);
        border-radius: 12px;
        overflow-x: auto;
        scrollbar-width: none;
    }
    .pf-tabs::-webkit-scrollbar { display: none; }
    .pf-tab {
        flex: 1;
        min-width: max-content;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 0.45rem;
        padding: 0.65rem 1rem;
        border-radius: 8px;
        background: transparent;
        border: none;
        color: var(--pf-text-2);
        font-weight: 500;
        font-size: 0.875rem;
        cursor: pointer;
        transition: color 0.2s, background 0.2s;
        white-space: nowrap;
    }
    .pf-tab svg { width: 16px; height: 16px; stroke-width: 1.75; }
    .pf-tab:hover { color: var(--pf-text); background: var(--pf-surface-2); }
    .pf-tab.active {
        color: #fff;
        background: var(--pf-accent);
    }

    /* ===== PANELS ===== */
    .pf-panel { display: none; }
    .pf-panel.active { display: block; animation: pfFadeUp 0.3s ease-out; }

    /* ===== CARDS ===== */
    .pf-card {
        background: var(--pf-surface);
        border: 1px solid var(--pf-border);
        border-radius: var(--pf-radius);
        padding: 1.75rem;
        margin-bottom: 1rem;
    }
    .pf-card-head {
        display: flex;
        align-items: center;
        gap: 0.6rem;
        margin-bottom: 1.25rem;
        padding-bottom: 1rem;
        border-bottom: 1px solid var(--pf-border);
    }
    .pf-card-head svg {
        width: 18px; height: 18px;
        stroke: var(--pf-accent);
        stroke-width: 1.75;
        flex-shrink: 0;
    }
    .pf-card-head h3 {
        margin: 0;
        font-size: 1rem;
        font-weight: 600;
        color: var(--pf-text);
        letter-spacing: -0.1px;
    }
    .pf-card-head .pf-card-head-extra {
        margin-left: auto;
        font-size: 0.8rem;
        color: var(--pf-text-3);
        font-weight: 500;
    }

    /* ===== INFO ROWS ===== */
    .pf-row {
        display: flex;
        justify-content: space-between;
        align-items: center;
        padding: 0.8rem 0;
        border-bottom: 1px solid rgba(255,255,255,0.04);
        font-size: 0.9rem;
    }
    .pf-row:last-child { border-bottom: none; padding-bottom: 0; }
    .pf-row-label {
        color: var(--pf-text-2);
        display: flex;
        align-items: center;
        gap: 0.5rem;
    }
    .pf-row-label svg { width: 15px; height: 15px; stroke: var(--pf-text-3); stroke-width: 1.75; }
    .pf-row-value { color: var(--pf-text); font-weight: 500; }

    /* ===== FORMS ===== */
    .pf-field { margin-bottom: 1rem; }
    .pf-field label {
        display: block;
        font-size: 0.82rem;
        color: var(--pf-text-2);
        font-weight: 500;
        margin-bottom: 0.45rem;
    }
    .pf-field small {
        display: block;
        font-size: 0.72rem;
        color: var(--pf-text-3);
        margin-top: 0.4rem;
        line-height: 1.4;
    }
    .pf-input {
        width: 100%;
        padding: 0.75rem 0.9rem;
        background: var(--pf-bg);
        border: 1px solid var(--pf-border);
        border-radius: 8px;
        color: var(--pf-text);
        font-size: 0.9rem;
        font-family: inherit;
        outline: none;
        transition: border-color 0.2s, box-shadow 0.2s;
        box-sizing: border-box;
    }
    .pf-input:focus {
        border-color: var(--pf-accent);
        box-shadow: 0 0 0 3px rgba(65, 105, 225, 0.15);
    }

    .pf-strength {
        height: 3px;
        background: var(--pf-surface-2);
        border-radius: 2px;
        margin-top: 0.5rem;
        overflow: hidden;
    }
    .pf-strength-bar {
        height: 100%;
        width: 0;
        transition: width 0.3s, background 0.3s;
        background: var(--pf-danger);
        border-radius: 2px;
    }

    /* ===== BUTTONS ===== */
    .pf-btn {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 0.45rem;
        padding: 0.7rem 1.2rem;
        border-radius: 8px;
        font-weight: 500;
        font-size: 0.875rem;
        border: 1px solid transparent;
        cursor: pointer;
        transition: all 0.2s;
        font-family: inherit;
        white-space: nowrap;
    }
    .pf-btn svg { width: 16px; height: 16px; stroke-width: 1.75; }
    .pf-btn.primary {
        background: var(--pf-accent);
        color: #fff;
    }
    .pf-btn.primary:hover { background: var(--pf-accent-2); }
    .pf-btn.ghost {
        background: var(--pf-surface-2);
        color: var(--pf-text-2);
        border-color: var(--pf-border);
    }
    .pf-btn.ghost:hover { color: var(--pf-text); border-color: var(--pf-border-hover); }
    .pf-btn.danger {
        background: rgba(229, 72, 77, 0.1);
        color: var(--pf-danger);
        border-color: rgba(229, 72, 77, 0.25);
    }
    .pf-btn.danger:hover { background: rgba(229, 72, 77, 0.18); }
    .pf-btn.full { width: 100%; }

    /* ===== SIGNATURE ===== */
    .pf-sig-toggle {
        display: flex;
        gap: 0.25rem;
        padding: 0.25rem;
        background: var(--pf-surface-2);
        border-radius: 8px;
        border: 1px solid var(--pf-border);
        margin-bottom: 0.9rem;
        width: fit-content;
    }
    .pf-sig-toggle button {
        padding: 0.35rem 0.8rem;
        border-radius: 6px;
        background: transparent;
        border: none;
        color: var(--pf-text-3);
        font-size: 0.78rem;
        font-weight: 500;
        cursor: pointer;
        transition: all 0.2s;
        font-family: inherit;
    }
    .pf-sig-toggle button.active {
        background: var(--pf-surface);
        color: var(--pf-text);
    }

    .pf-sig-preview {
        display: flex;
        align-items: center;
        justify-content: center;
        min-height: 140px;
        border-radius: 10px;
        margin-bottom: 1rem;
        transition: all 0.2s;
        position: relative;
    }
    .pf-sig-preview.dark {
        background: var(--pf-bg);
        border: 1px dashed var(--pf-border-hover);
    }
    .pf-sig-preview.light {
        background: #F8F9FA;
        border: 1px dashed #C8D1DE;
    }
    .pf-sig-preview img { max-height: 80px; max-width: 100%; object-fit: contain; }
    .pf-sig-preview .empty {
        font-size: 0.85rem;
        font-style: italic;
    }
    .pf-sig-preview.dark .empty { color: var(--pf-text-3); }
    .pf-sig-preview.light .empty { color: #8A94A8; }

    /* ===== DROP ZONE ===== */
    .pf-drop {
        position: relative;
        display: block;
        border: 1px dashed var(--pf-border-hover);
        border-radius: 10px;
        padding: 1.25rem;
        text-align: center;
        color: var(--pf-text-2);
        cursor: pointer;
        transition: all 0.2s;
        font-size: 0.85rem;
        background: var(--pf-surface-2);
    }
    .pf-drop:hover, .pf-drop.dragover {
        border-color: var(--pf-accent);
        background: var(--pf-accent-soft);
        color: var(--pf-text);
    }
    .pf-drop svg {
        width: 22px; height: 22px;
        stroke: var(--pf-accent);
        stroke-width: 1.75;
        margin-bottom: 0.4rem;
        display: block;
        margin-left: auto; margin-right: auto;
    }
    .pf-drop input[type=file] {
        position: absolute; inset: 0;
        opacity: 0; cursor: pointer;
    }

    /* ===== ACTIVITY ===== */
    .pf-activity { display: flex; flex-direction: column; gap: 0.5rem; }
    .pf-act-item {
        display: flex;
        gap: 0.85rem;
        padding: 0.85rem 1rem;
        background: var(--pf-surface-2);
        border: 1px solid var(--pf-border);
        border-radius: 10px;
        transition: border-color 0.2s;
    }
    .pf-act-item:hover { border-color: var(--pf-border-hover); }
    .pf-act-icon {
        width: 34px; height: 34px;
        border-radius: 8px;
        background: var(--pf-accent-soft);
        color: var(--pf-accent-2);
        display: flex;
        align-items: center;
        justify-content: center;
        flex-shrink: 0;
    }
    .pf-act-icon svg { width: 15px; height: 15px; stroke-width: 1.75; stroke: currentColor; }
    .pf-act-body { flex: 1; min-width: 0; }
    .pf-act-text {
        font-size: 0.87rem;
        color: var(--pf-text-2);
        line-height: 1.45;
    }
    .pf-act-text strong { color: var(--pf-text); font-weight: 600; }
    .pf-act-time {
        font-size: 0.72rem;
        color: var(--pf-text-3);
        margin-top: 0.2rem;
        font-family: var(--font-mono);
    }

    /* ===== PETITIONS ===== */
    .pf-pet-item {
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 1rem;
        padding: 0.85rem 1rem;
        background: var(--pf-surface-2);
        border: 1px solid var(--pf-border);
        border-radius: 10px;
        text-decoration: none;
        color: inherit;
        transition: border-color 0.2s, background 0.2s;
        margin-bottom: 0.5rem;
    }
    .pf-pet-item:last-child { margin-bottom: 0; }
    .pf-pet-item:hover {
        border-color: var(--pf-accent);
        background: var(--pf-surface);
        text-decoration: none;
    }
    .pf-pet-item h4 {
        margin: 0 0 0.15rem;
        font-size: 0.9rem;
        color: var(--pf-text);
        font-weight: 500;
    }
    .pf-pet-item small {
        font-size: 0.72rem;
        color: var(--pf-text-3);
        font-family: var(--font-mono);
    }
    .pf-pet-status {
        padding: 0.2rem 0.55rem;
        border-radius: 50px;
        font-size: 0.7rem;
        font-weight: 600;
        text-transform: uppercase;
        letter-spacing: 0.3px;
        white-space: nowrap;
        border: 1px solid;
    }
    .pf-pet-status.pending  { background: rgba(245,166,35,0.1); color: var(--pf-warning); border-color: rgba(245,166,35,0.25); }
    .pf-pet-status.answered { background: rgba(48,164,108,0.1); color: var(--pf-success); border-color: rgba(48,164,108,0.25); }
    .pf-pet-status.rejected { background: rgba(229,72,77,0.1);  color: var(--pf-danger);  border-color: rgba(229,72,77,0.25); }

    /* ===== EMPTY ===== */
    .pf-empty {
        padding: 2rem 1rem;
        text-align: center;
        color: var(--pf-text-3);
        font-size: 0.9rem;
    }

    /* ===== TOAST ===== */
    .pf-toast {
        position: fixed;
        bottom: 2rem; left: 50%;
        transform: translateX(-50%) translateY(20px);
        background: var(--pf-surface);
        border: 1px solid var(--pf-border);
        border-left: 3px solid var(--pf-success);
        padding: 0.9rem 1.3rem;
        border-radius: 10px;
        box-shadow: 0 10px 30px rgba(0,0,0,0.5);
        display: flex; align-items: center; gap: 0.7rem;
        z-index: 9999;
        opacity: 0; visibility: hidden;
        transition: all 0.35s cubic-bezier(0.25,0.8,0.25,1);
        max-width: 90vw;
    }
    .pf-toast.show { opacity: 1; visibility: visible; transform: translateX(-50%) translateY(0); }
    .pf-toast.error { border-left-color: var(--pf-danger); }
    .pf-toast svg { width: 18px; height: 18px; stroke-width: 2; flex-shrink: 0; }
    .pf-toast.success svg { stroke: var(--pf-success); }
    .pf-toast.error svg { stroke: var(--pf-danger); }
    .pf-toast-text { font-size: 0.87rem; color: var(--pf-text); line-height: 1.35; }

    @keyframes pfFadeUp { from { opacity: 0; transform: translateY(8px); } to { opacity: 1; transform: translateY(0); } }

    @media (max-width: 600px) {
        .pf-page { margin: 1.5rem auto; padding: 0 1rem; }
        .pf-hero { padding: 1.75rem 1.25rem; border-radius: 14px; }
        .pf-info h1 { font-size: 1.5rem; }
        .pf-avatar-wrap { width: 88px; height: 88px; }
        .pf-card { padding: 1.25rem; }
        .pf-tab span.pf-tab-label { display: none; }
    }
</style>

<main class="pf-page">

    <!-- HERO -->
    <section class="pf-hero">
        <div class="pf-hero-inner">
            <div class="pf-avatar-wrap">
                <label for="avatarInputTop" class="pf-avatar">
                    <?php if ($avatar): ?>
                        <img src="<?= htmlspecialchars($avatar) ?>?v=<?= time() ?>" alt="Аватар" id="avatarPreview">
                    <?php else: ?>
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" id="avatarFallback">
                            <circle cx="12" cy="8" r="4"/>
                            <path d="M4 21c0-4 4-6 8-6s8 2 8 6"/>
                        </svg>
                        <img src="" alt="" id="avatarPreview" style="display:none;">
                    <?php endif; ?>
                    <span class="pf-avatar-overlay">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M23 19a2 2 0 0 1-2 2H3a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h4l2-3h6l2 3h4a2 2 0 0 1 2 2z"/>
                            <circle cx="12" cy="13" r="4"/>
                        </svg>
                        Змінити
                    </span>
                    <input type="file" id="avatarInputTop" accept="image/*" style="display:none;">
                </label>
            </div>

            <div class="pf-info">
                <h1><?= htmlspecialchars($userData['username']) ?></h1>
                <div class="pf-badges">
                    <?php if (isGovernor()): ?>
                        <span class="pf-badge gov">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M5 16L3 5l5.5 5L12 4l3.5 6L21 5l-2 11H5zm14 3c0 .6-.4 1-1 1H6c-.6 0-1-.4-1-1v-1h14v1z"/>
                            </svg>
                            Губернатор
                        </span>
                    <?php else: ?>
                        <span class="pf-badge">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round">
                                <circle cx="12" cy="8" r="4"/>
                                <path d="M4 21c0-4 4-6 8-6s8 2 8 6"/>
                            </svg>
                            Громадянин
                        </span>
                    <?php endif; ?>
                    <?php foreach ($allRoles as $rr): ?>
                        <?php if (mb_strtolower($rr['name']) !== 'громадянин'): ?>
                            <span class="pf-badge role">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round">
                                    <path d="M20 13c0 5-3.5 7.5-7.66 8.95a1 1 0 0 1-.67-.01C7.5 20.5 4 18 4 13V6a1 1 0 0 1 1-1c2 0 4.5-1.2 6.24-2.72a1.17 1.17 0 0 1 1.52 0C14.51 3.81 17 5 19 5a1 1 0 0 1 1 1z"/>
                                </svg>
                                <?= htmlspecialchars($rr['name']) ?>
                            </span>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </div>
                <div class="pf-meta">
                    <span>
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
                        З нами з <?= $regDate ?>
                    </span>
                    <span>
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
                        ID #<?= $uid ?>
                    </span>
                    <span>
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>
                        Активний
                    </span>
                </div>
            </div>
        </div>

        <div class="pf-stats">
            <div class="pf-stat">
                <div class="pf-stat-value"><?= $stats['petitions'] ?></div>
                <div class="pf-stat-label">Звернень</div>
            </div>
            <?php if ($stats['decrees'] > 0 || canPostDecree($pdo)): ?>
                <div class="pf-stat">
                    <div class="pf-stat-value"><?= $stats['decrees'] ?></div>
                    <div class="pf-stat-label">Постанов</div>
                </div>
            <?php endif; ?>
            <?php if ($stats['laws'] > 0 || can('can_create_laws')): ?>
                <div class="pf-stat">
                    <div class="pf-stat-value"><?= $stats['laws'] ?></div>
                    <div class="pf-stat-label">Законів</div>
                </div>
            <?php endif; ?>
            <?php if ($stats['cases'] > 0 || canViewCases()): ?>
                <div class="pf-stat">
                    <div class="pf-stat-value"><?= $stats['cases'] ?></div>
                    <div class="pf-stat-label">Справ</div>
                </div>
            <?php endif; ?>
            <?php if ($stats['news'] > 0): ?>
                <div class="pf-stat">
                    <div class="pf-stat-value"><?= $stats['news'] ?></div>
                    <div class="pf-stat-label">Публікацій</div>
                </div>
            <?php endif; ?>
        </div>
    </section>

    <!-- TABS -->
    <div class="pf-tabs" role="tablist">
        <button class="pf-tab active" data-tab="overview" role="tab">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round">
                <rect x="3" y="3" width="7" height="7" rx="1.5"/>
                <rect x="14" y="3" width="7" height="7" rx="1.5"/>
                <rect x="14" y="14" width="7" height="7" rx="1.5"/>
                <rect x="3" y="14" width="7" height="7" rx="1.5"/>
            </svg>
            <span class="pf-tab-label">Огляд</span>
        </button>
        <button class="pf-tab" data-tab="security" role="tab">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round">
                <rect x="3" y="11" width="18" height="11" rx="2"/>
                <path d="M7 11V7a5 5 0 0 1 10 0v4"/>
            </svg>
            <span class="pf-tab-label">Безпека</span>
        </button>
        <button class="pf-tab" data-tab="signature" role="tab">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round">
                <path d="M3 17c3-3 5 3 9-3s5 3 9-3"/>
                <path d="M3 21h18"/>
            </svg>
            <span class="pf-tab-label">Підпис</span>
        </button>
        <button class="pf-tab" data-tab="activity" role="tab">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round">
                <path d="M3 12h4l3 8 4-16 3 8h4"/>
            </svg>
            <span class="pf-tab-label">Активність</span>
        </button>
    </div>

    <!-- ===== ОГЛЯД ===== -->
    <div class="pf-panel active" data-panel="overview">
        <div class="pf-card">
            <div class="pf-card-head">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="M12 16v-4"/><path d="M12 8h.01"/></svg>
                <h3>Дані акаунту</h3>
            </div>
            <div class="pf-row">
                <span class="pf-row-label">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="8" r="4"/><path d="M4 21c0-4 4-6 8-6s8 2 8 6"/></svg>
                    Нікнейм
                </span>
                <span class="pf-row-value"><?= htmlspecialchars($userData['username']) ?></span>
            </div>
            <div class="pf-row">
                <span class="pf-row-label">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><path d="M20 13c0 5-3.5 7.5-7.66 8.95a1 1 0 0 1-.67-.01C7.5 20.5 4 18 4 13V6a1 1 0 0 1 1-1c2 0 4.5-1.2 6.24-2.72a1.17 1.17 0 0 1 1.52 0C14.51 3.81 17 5 19 5a1 1 0 0 1 1 1z"/></svg>
                    Системна роль
                </span>
                <span class="pf-row-value"><?= isGovernor() ? 'Губернатор' : 'Громадянин' ?></span>
            </div>
            <div class="pf-row">
                <span class="pf-row-label">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
                    Дата реєстрації
                </span>
                <span class="pf-row-value"><?= $regDate ?></span>
            </div>
            <?php if (!empty($allRoles)): ?>
                <div class="pf-row">
                    <span class="pf-row-label">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/></svg>
                        Призначені ролі
                    </span>
                    <span class="pf-row-value" style="font-size:0.85rem;">
                        <?= implode(', ', array_map(fn($r) => htmlspecialchars($r['name']), $allRoles)) ?>
                    </span>
                </div>
            <?php endif; ?>
        </div>

        <div class="pf-card">
            <div class="pf-card-head">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 6 9-6"/></svg>
                <h3>Пошта порталу</h3>
            </div>
            <p style="margin:0 0 1rem;color:var(--pf-text-2);font-size:.875rem;line-height:1.55;">Ця адреса відображається у профілі та внутрішній пошті порталу.</p>
            <?php if (empty($portalEmailSchemaReady)): ?>
                <p>Налаштування адрес тимчасово недоступне.</p>
            <?php elseif ($portalEmailLocked): ?>
                <div class="pf-row"><span class="pf-row-label">Адреса, призначена губернатором</span><strong class="pf-row-value"><?= htmlspecialchars($portalEmail) ?></strong></div>
            <?php else: $portalLocalPart = isset($_POST['portal_email_local']) && ($_POST['action'] ?? '') === 'update_portal_email' ? (string)$_POST['portal_email_local'] : (strstr((string)$portalEmail, '@', true) ?: ''); ?>
                <form method="POST">
                    <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
                    <input type="hidden" name="action" value="update_portal_email">
                    <div class="pf-field">
                        <label for="portalEmailLocal">Ваша адреса</label>
                        <input id="portalEmailLocal" class="pf-input" type="text" name="portal_email_local" value="<?= htmlspecialchars($portalLocalPart) ?>" maxlength="64" pattern="[A-Za-z0-9][A-Za-z0-9._+-]*[A-Za-z0-9]|[A-Za-z0-9]" autocomplete="off" required>
                        <small>Повна адреса: <strong><span id="portalEmailPreview"><?= htmlspecialchars($portalLocalPart ?: 'name') ?></span>@<?= htmlspecialchars($portalEmailDomain) ?></strong></small>
                    </div>
                    <button class="pf-btn primary" type="submit"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5"/></svg>Зберегти адресу</button>
                </form>
                <script>document.getElementById('portalEmailLocal')?.addEventListener('input',function(){document.getElementById('portalEmailPreview').textContent=this.value||'name';});</script>
            <?php endif; ?>
        </div>

        <?php if (!empty($myPetitions)): ?>
            <div class="pf-card">
                <div class="pf-card-head">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>
                    <h3>Мої останні звернення</h3>
                    <a href="petitions.php?mine=1" class="pf-card-head-extra" style="text-decoration:none; color:var(--pf-accent-2);">Всі →</a>
                </div>
                <?php foreach ($myPetitions as $p): ?>
                    <a href="petition_view.php?id=<?= (int)$p['id'] ?>" class="pf-pet-item">
                        <div style="flex:1; min-width:0;">
                            <h4><?= htmlspecialchars($p['subject']) ?></h4>
                            <small><?= date('d.m.Y H:i', strtotime($p['created_at'])) ?></small>
                        </div>
                        <span class="pf-pet-status <?= htmlspecialchars($p['status']) ?>">
                            <?= ['pending'=>'На розгляді','answered'=>'Відповідь','rejected'=>'Відхилено'][$p['status']] ?? $p['status'] ?>
                        </span>
                    </a>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>

    <!-- ===== БЕЗПЕКА ===== -->
    <div class="pf-panel" data-panel="security">
        <div class="pf-card">
            <div class="pf-card-head">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
                <h3>Зміна пароля</h3>
            </div>
            <form method="POST">
                <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
                <input type="hidden" name="action" value="update_password">

                <div class="pf-field">
                    <label>Поточний пароль</label>
                    <input type="password" name="current_password" class="pf-input" required autocomplete="current-password">
                </div>

                <div class="pf-field">
                    <label>Новий пароль</label>
                    <input type="password" name="new_password" id="newPassword" class="pf-input" required minlength="6" autocomplete="new-password" oninput="checkStrength()">
                    <div class="pf-strength"><div class="pf-strength-bar" id="strengthBar"></div></div>
                    <small>Мінімум 6 символів. Рекомендуємо великі/малі літери, цифри та символи.</small>
                </div>

                <div class="pf-field">
                    <label>Підтвердження нового пароля</label>
                    <input type="password" name="confirm_password" class="pf-input" required autocomplete="new-password">
                </div>

                <button type="submit" class="pf-btn primary full">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><path d="M17 3H5c-1.11 0-2 .9-2 2v14c0 1.1.89 2 2 2h14c1.1 0 2-.9 2-2V7l-4-4z"/></svg>
                    Оновити пароль
                </button>
            </form>
        </div>

        <div class="pf-card">
            <div class="pf-card-head">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>
                <h3>Поради безпеки</h3>
            </div>
            <ul style="color:var(--pf-text-2); font-size:0.875rem; line-height:1.8; padding-left:1.1rem; margin:0;">
                <li>Не передавайте свій акаунт третім особам.</li>
                <li>Використовуйте унікальний пароль, який не використовуєте на інших сайтах.</li>
                <li>Якщо підозрюєте злам — негайно змініть пароль.</li>
                <li>Адміністрація ніколи не запитує ваш пароль.</li>
            </ul>
        </div>
    </div>

    <!-- ===== ПІДПИС ===== -->
    <div class="pf-panel" data-panel="signature">
        <div class="pf-card">
            <div class="pf-card-head">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><path d="M3 17c3-3 5 3 9-3s5 3 9-3"/><path d="M3 21h18"/></svg>
                <h3>Офіційний підпис</h3>
            </div>
            <p style="font-size:0.875rem; color:var(--pf-text-2); margin:0 0 1.1rem; line-height:1.55;">
                Завантажте PNG-зображення з прозорим фоном. Підпис автоматично додаватиметься до ваших постанов та судових рішень.
            </p>

            <div class="pf-sig-toggle">
                <button type="button" class="active" data-sig-view="light">На світлому</button>
                <button type="button" data-sig-view="dark">На темному</button>
            </div>

            <div class="pf-sig-preview light" id="sigPreview">
                <?php if (!empty($signature) && file_exists($signature)): ?>
                    <img src="<?= htmlspecialchars($signature) ?>?v=<?= time() ?>" alt="Підпис">
                <?php else: ?>
                    <span class="empty">Підпис ще не завантажено</span>
                <?php endif; ?>
            </div>

            <?php if (!empty($signature) && file_exists($signature)): ?>
                <form method="POST" data-confirm="Видалити підпис? Цю дію не можна скасувати." style="display:inline-block; margin-right:0.5rem; margin-bottom:0.75rem;">
                    <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
                    <input type="hidden" name="action" value="delete_signature">
                    <button type="submit" class="pf-btn danger">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><path d="M3 6h18M19 6v14a2 2 0 01-2 2H7a2 2 0 01-2-2V6"/></svg>
                        Видалити підпис
                    </button>
                </form>
            <?php endif; ?>

            <form method="POST" enctype="multipart/form-data">
                <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
                <input type="hidden" name="action" value="upload_signature">

                <label class="pf-drop" for="sigInput" id="sigDrop">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="17 8 12 3 7 8"/><line x1="12" y1="3" x2="12" y2="15"/></svg>
                    <span id="sigFileName"><?= !empty($signature) && file_exists($signature) ? 'Замінити підпис (PNG)' : 'Завантажити підпис (PNG)' ?></span>
                    <input type="file" name="signature" id="sigInput" accept="image/png" required>
                </label>

                <button type="submit" class="pf-btn primary full" style="margin-top:0.9rem;">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="17 8 12 3 7 8"/><line x1="12" y1="3" x2="12" y2="15"/></svg>
                    Завантажити
                </button>
            </form>
        </div>
    </div>

    <!-- ===== АКТИВНІСТЬ ===== -->
    <div class="pf-panel" data-panel="activity">
        <div class="pf-card">
            <div class="pf-card-head">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><path d="M3 12h4l3 8 4-16 3 8h4"/></svg>
                <h3>Останні дії</h3>
            </div>

            <?php if (empty($recentActions)): ?>
                <div class="pf-empty">Ще немає активності.</div>
            <?php else: ?>
                <div class="pf-activity">
                    <?php foreach ($recentActions as $a): ?>
                        <div class="pf-act-item">
                            <div class="pf-act-icon">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><?= activity_icon($a['action']) ?></svg>
                            </div>
                            <div class="pf-act-body">
                                <div class="pf-act-text">
                                    <?= htmlspecialchars(activity_text($a['action'])) ?>
                                    <?php if (!empty($a['target_title'])): ?>
                                        <strong>«<?= htmlspecialchars($a['target_title']) ?>»</strong>
                                    <?php endif; ?>
                                </div>
                                <div class="pf-act-time"><?= date('d.m.Y H:i', strtotime($a['created_at'])) ?></div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
</main>

<!-- TOAST -->
<?php if ($success): ?>
<div class="pf-toast success" id="toast">
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>
    <div class="pf-toast-text"><?= htmlspecialchars($success) ?></div>
</div>
<?php endif; ?>
<?php if (!empty($errors)): ?>
<div class="pf-toast error" id="toast">
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
    <div class="pf-toast-text"><?= htmlspecialchars(implode(' ', $errors)) ?></div>
</div>
<?php endif; ?>

<form method="POST" enctype="multipart/form-data" id="avatarForm" style="display:none;">
    <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
    <input type="hidden" name="action" value="upload_avatar">
    <input type="file" name="avatar" id="avatarInputReal">
</form>

<script>
/* Tabs */
document.querySelectorAll('.pf-tab').forEach(tab => {
    tab.addEventListener('click', () => {
        const target = tab.dataset.tab;
        document.querySelectorAll('.pf-tab').forEach(t => t.classList.toggle('active', t === tab));
        document.querySelectorAll('.pf-panel').forEach(p => p.classList.toggle('active', p.dataset.panel === target));
    });
});

/* Toast */
document.addEventListener('DOMContentLoaded', () => {
    const t = document.getElementById('toast');
    if (t) {
        setTimeout(() => t.classList.add('show'), 80);
        setTimeout(() => { t.classList.remove('show'); setTimeout(() => t.remove(), 350); }, 4000);
    }
});

/* Password strength */
function checkStrength() {
    const pass = document.getElementById('newPassword').value;
    const bar = document.getElementById('strengthBar');
    let s = 0;
    if (pass.length >= 6) s += 20;
    if (pass.length >= 10) s += 20;
    if (/[a-z]/.test(pass) && /[A-Z]/.test(pass)) s += 20;
    if (/\d/.test(pass)) s += 20;
    if (/[^a-zA-Z0-9]/.test(pass)) s += 20;
    bar.style.width = s + '%';
    if (s < 40) bar.style.background = 'var(--pf-danger)';
    else if (s < 70) bar.style.background = 'var(--pf-warning)';
    else bar.style.background = 'var(--pf-success)';
}

/* Signature preview toggle */
document.querySelectorAll('.pf-sig-toggle button').forEach(btn => {
    btn.addEventListener('click', () => {
        document.querySelectorAll('.pf-sig-toggle button').forEach(b => b.classList.toggle('active', b === btn));
        document.getElementById('sigPreview').className = 'pf-sig-preview ' + btn.dataset.sigView;
    });
});

/* Signature filename */
document.getElementById('sigInput')?.addEventListener('change', function(e) {
    if (e.target.files[0]) document.getElementById('sigFileName').textContent = e.target.files[0].name;
});

/* Signature drag-drop */
(function() {
    const drop = document.getElementById('sigDrop');
    if (!drop) return;
    const input = document.getElementById('sigInput');
    ['dragenter','dragover'].forEach(evt => drop.addEventListener(evt, e => {
        e.preventDefault(); drop.classList.add('dragover');
    }));
    ['dragleave','drop'].forEach(evt => drop.addEventListener(evt, e => {
        e.preventDefault(); drop.classList.remove('dragover');
    }));
    drop.addEventListener('drop', e => {
        if (e.dataTransfer.files[0]) {
            input.files = e.dataTransfer.files;
            document.getElementById('sigFileName').textContent = e.dataTransfer.files[0].name;
        }
    });
})();

/* Avatar upload з прев'ю */
(function() {
    const trigger = document.getElementById('avatarInputTop');
    const form    = document.getElementById('avatarForm');
    const realInput = document.getElementById('avatarInputReal');
    const preview = document.getElementById('avatarPreview');
    const fallback = document.getElementById('avatarFallback');

    if (!trigger) return;
    trigger.addEventListener('change', function(e) {
        const file = e.target.files[0];
        if (!file) return;
        if (!file.type.startsWith('image/')) { alert('Оберіть зображення'); return; }
        if (file.size > 5 * 1024 * 1024) { alert('Файл занадто великий (макс. 5 МБ)'); return; }

        const url = URL.createObjectURL(file);
        if (preview) { preview.src = url; preview.style.display = 'block'; }
        if (fallback) fallback.style.display = 'none';

        const dt = new DataTransfer();
        dt.items.add(file);
        realInput.files = dt.files;
        setTimeout(() => form.submit(), 250);
    });
})();
</script>

<?php require 'includes/footer.php'; ?>
</body>
</html>
