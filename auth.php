<?php
require 'db.php';

// Якщо вже авторизований — на головну
if (isLoggedIn()) { 
    header("Location: index.php"); 
    exit; 
}

/* ====== ОТРИМАННЯ РЕАЛЬНОЇ IP-АДРЕСИ ====== */
function getUserIP(): string {
    if (!empty($_SERVER['HTTP_CF_CONNECTING_IP']) && filter_var($_SERVER['HTTP_CF_CONNECTING_IP'], FILTER_VALIDATE_IP)) {
        return $_SERVER['HTTP_CF_CONNECTING_IP'];
    }
    if (!empty($_SERVER['HTTP_X_REAL_IP']) && filter_var($_SERVER['HTTP_X_REAL_IP'], FILTER_VALIDATE_IP)) {
        return $_SERVER['HTTP_X_REAL_IP'];
    }
    if (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
        $parts = explode(',', $_SERVER['HTTP_X_FORWARDED_FOR']);
        foreach ($parts as $ip) {
            $ip = trim($ip);
            if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                return $ip;
            }
        }
    }
    $remote = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    return filter_var($remote, FILTER_VALIDATE_IP) ? $remote : '0.0.0.0';
}
$user_ip = getUserIP();

/* ====== ПЕРЕВІРКА БЛОКУВАННЯ ====== */
if (($_GET['mode'] ?? '') === 'register' && ($_GET['tab'] ?? 'citizen') === 'citizen') {
    if (isset($_COOKIE['banned_device']) && $_COOKIE['banned_device'] === '1') {
        http_response_code(403);
        die("<div style='padding:2rem;text-align:center;font-family:sans-serif;'><h2>Реєстрація заблокована</h2><p>З цього пристрою було зафіксовано порушення.</p></div>");
    }
    if ($user_ip !== '0.0.0.0') {
        $ipCheck = $pdo->prepare("SELECT COUNT(*) FROM users WHERE registration_ip = ? AND is_banned = 1");
        $ipCheck->execute([$user_ip]);
        if ($ipCheck->fetchColumn() > 0) {
            http_response_code(403);
            die("<div style='padding:2rem;text-align:center;font-family:sans-serif;'><h2>IP-адреса заблокована</h2><p>Створення нових акаунтів неможливе.</p></div>");
        }
    }
}

$error = "";
$mode = $_GET['mode'] ?? 'login';
$tab = $_GET['tab'] ?? 'citizen'; // citizen | staff
$invite_token = $_GET['invite'] ?? null;
$invite_role_id = null;
$invite_email = null;

$show_access_denied = false;
$access_denied_title = '';
$access_denied_message = '';

if ($invite_token) {
    $stmt = $pdo->prepare("SELECT role_id, email FROM invitations WHERE token = ? AND expires_at > NOW()");
    $stmt->execute([$invite_token]);
    $invite_data = $stmt->fetch();
    if ($invite_data) {
        $invite_role_id = $invite_data['role_id'];
        $invite_email = $invite_data['email'];
        $mode = 'register';
        $tab = 'staff';
    } else {
        $error = "Посилання-запрошення недійсне або прострочене.";
        $mode = 'login';
    }
}
// Employee registration is invite-only; do not let an ordinary citizen switch into that flow.
if ($mode === 'register' && !$invite_token) {
    $tab = 'citizen';
}
$registrationEmailDomain = ($tab === 'staff' && $invite_role_id)
    ? portal_email_domain_for_role_id($pdo, (int)$invite_role_id)
    : 'civil.state';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_check($_POST['csrf'] ?? null)) {
        $error = "Сесія застаріла. Оновіть сторінку і спробуйте ще раз.";
    } else {
        $action = $_POST['action'] ?? 'login';
        $username = trim($_POST['username'] ?? '');
        $password = $_POST['password'] ?? '';
        $remember = isset($_POST['remember']);
        $post_invite = $_POST['invite_token'] ?? null;
        $post_tab = $_POST['tab'] ?? 'citizen';

        if ($action === 'register') {
            $mode = 'register';
            $tab = $post_tab;
            $terms = isset($_POST['terms']);

            if ($post_tab === 'staff' && !$post_invite) {
                $tab = 'citizen';
                $error = "Реєстрація співробітників можлива лише за запрошенням.";
            } elseif (!$terms) {
                $error = "Ви повинні прийняти Умови використання.";
            } elseif (mb_strlen($username) < 3) {
                $error = "Нікнейм має бути мінімум 3 символи.";
            } elseif (mb_strlen($password) < 12 || mb_strlen($password) > 128) {
                $error = "Пароль має містити від 12 до 128 символів.";
            } elseif (empty($portalEmailSchemaReady)) {
                $error = 'Створення поштової адреси тимчасово недоступне.';
            } elseif (!portal_email_local_part_valid(trim((string)($_POST['portal_email_local'] ?? '')))) {
                $error = 'Введіть адресу латинськими літерами та цифрами (можна . _ + -).';
            } else {
                try {
                    $final_role_id = null;
                    // Invitation tokens grant staff roles and must never be accepted by public citizen registration.
                    if ($post_tab === 'staff' && $post_invite) {
                        $stmt = $pdo->prepare("SELECT role_id, email FROM invitations WHERE token = ? AND expires_at > NOW()");
                        $stmt->execute([$post_invite]);
                        $inv = $stmt->fetch();
                        if ($inv) {
                            $final_role_id = $inv['role_id'];
                            $invite_email = $inv['email'];
                        }
                    }

                    if ($post_tab === 'staff' && (!$post_invite || empty($invite_email))) {
                        throw new RuntimeException('Запрошення недійсне або не містить електронної адреси.');
                    }

                    $portalEmailDomain = $post_tab === 'staff'
                        ? portal_email_domain_for_role_id($pdo, $final_role_id ? (int)$final_role_id : null)
                        : 'civil.state';
                    $portalEmail = strtolower(trim((string)$_POST['portal_email_local'])) . '@' . $portalEmailDomain;
                    $emailCheck = $pdo->prepare('SELECT id FROM users WHERE portal_email = ? LIMIT 1');
                    $emailCheck->execute([$portalEmail]);
                    if ($emailCheck->fetchColumn()) throw new RuntimeException('Ця поштова адреса вже зайнята.');

                    $hash = password_hash($password, PASSWORD_DEFAULT);
                    if ($post_tab === 'staff') {
                        $stmt = $pdo->prepare("INSERT INTO users (username, password, role_id, registration_ip, email, portal_email) VALUES (?, ?, ?, ?, ?, ?)");
                        $stmt->execute([$username, $hash, $final_role_id, $user_ip, $invite_email, $portalEmail]);
                    } else {
                        $stmt = $pdo->prepare("INSERT INTO users (username, password, role_id, registration_ip, portal_email) VALUES (?, ?, ?, ?, ?)");
                        $stmt->execute([$username, $hash, $final_role_id, $user_ip, $portalEmail]);
                    }

                    if ($post_tab === 'staff' && $post_invite) {
                        $pdo->prepare("DELETE FROM invitations WHERE token = ?")->execute([$post_invite]);
                    }

                    header("Location: auth.php?mode=login&registered=1&tab=" . $post_tab);
                    exit;
                } catch (Exception $e) {
                    $error = $e instanceof RuntimeException ? $e->getMessage() : "Користувач або поштова адреса з такими даними вже існує.";
                }
            }
        } else {
            $mode = 'login';
            $tab = $post_tab;
            $clientIp = (string)($_SERVER['REMOTE_ADDR'] ?? 'unknown');
            if (security_login_is_limited($pdo, $username, $clientIp)) {
                $error = 'Забагато невдалих спроб. Зачекайте 15 хвилин і повторіть вхід.';
            } else {
            $stmt = $pdo->prepare("SELECT * FROM users WHERE username = ?");
            $stmt->execute([$username]);
            $user = $stmt->fetch();

            if ($user && password_verify($password, $user['password'])) {
                security_login_success($pdo, $username, $clientIp);
                if ($user['is_banned']) {
                    $error = "Ваш акаунт заблоковано адміністрацією.";
                } else {
                    // Визначаємо, чи є користувач співробітником
                    $userId = (int)$user['id'];
                    $isStaff = false;

                    // Жорстка перевірка через SQL
                    $checkRolesSql = "
                        SELECT r.* 
                        FROM roles r
                        WHERE r.id IN (
                            SELECT role_id FROM user_roles WHERE user_id = ?
                            UNION
                            SELECT role_id FROM users WHERE id = ? AND role_id IS NOT NULL
                        )
                    ";
                    $roleStmt = $pdo->prepare($checkRolesSql);
                    $roleStmt->execute([$userId, $userId]);
                    $userRoles = $roleStmt->fetchAll();

                    foreach ($userRoles as $role) {
                        if (
                            !empty($role['can_manage_users']) || 
                            !empty($role['can_manage_roles']) || 
                            !empty($role['can_manage_settings']) ||
                            !empty($role['can_view_cases']) || 
                            !empty($role['can_create_cases']) || 
                            !empty($role['can_judge_cases']) || 
                            !empty($role['can_post_decree']) ||
                            !empty($role['can_create_laws']) ||
                            !empty($role['can_view_petitions']) ||
                            !empty($role['can_answer_petitions'])
                        ) {
                            $isStaff = true;
                            break;
                        }
                        
                        $roleName = mb_strtolower(trim($role['name']));
                        if ($roleName !== 'громадянин' && $roleName !== 'citizen' && $roleName !== 'user') {
                            $isStaff = true;
                            break;
                        }
                    }

                    if (!$isStaff) {
                        $agencySlug = agency_slug_for_user($pdo, $userId);
                        if ($agencySlug !== 'citizen' && $agencySlug !== 'government') {
                            $isStaff = true;
                        }
                    }

                    if ($post_tab === 'citizen' && $isStaff) {
                        $show_access_denied = true;
                        $access_denied_title = 'Ви є співробітником';
                        $access_denied_message = 'Цей акаунт має фракційну роль. Будь ласка, використовуйте вкладку «Співробітник» для входу.';
                    } 
                    elseif ($post_tab === 'staff' && !$isStaff) {
                        $show_access_denied = true;
                        $access_denied_title = 'Доступ заборонено';
                        $access_denied_message = 'Цей акаунт не має прав співробітника. Використовуйте вкладку «Громадянин» для входу.';
                    } 
                    else {
                        session_regenerate_id(true);
                        $_SESSION['user_id'] = $user['id'];
                        $_SESSION['username'] = $user['username'];
                        $_SESSION['role'] = $user['role'];
                        $_SESSION['role_id'] = $user['role_id'] ?? null;
                        $_SESSION['agency_slug'] = agency_slug_for_user($pdo, $userId);

                        if ($remember) {
                            $token = bin2hex(random_bytes(32));
                            setcookie('remember_me', $token, [
                                'expires'  => time() + (86400 * 30),
                                'path'     => '/',
                                'secure'   => $sessionSecure,
                                'httponly' => true,
                                'samesite' => 'Lax',
                            ]);
                        }
                        header("Location: index.php");
                        exit;
                    }
                }
            } else {
                security_login_failure($pdo, $username, $clientIp);
                $error = "Невірний логін або пароль!";
            }
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="uk">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<link rel="stylesheet" href="style.css">
<title><?= $show_access_denied ? 'Доступ заборонено' : ($mode === 'register' ? 'Реєстрація' : 'Вхід') ?> — Government</title>
<script>
(function () {
    try {
        var t = localStorage.getItem('theme');
        if (t === 'dark' || t === 'light') document.documentElement.setAttribute('data-theme', t);
    } catch (e) {}
})();
</script>
<style>
    .password-strength { height: 4px; background: var(--border-light); border-radius: 2px; margin-top: 0.5rem; overflow: hidden; display: none; }
    .password-strength-bar { height: 100%; width: 0%; transition: width 0.3s, background-color 0.3s; background: var(--danger-primary); }
    .alert { animation: shake 0.4s ease-in-out; }
    @keyframes shake { 0%, 100% { transform: translateX(0); } 25% { transform: translateX(-4px); } 75% { transform: translateX(4px); } }

    .auth-tabs {
        display: flex;
        gap: 0.25rem;
        padding: 0.35rem;
        background: var(--bg-surface);
        border: 1px solid var(--border-light);
        border-radius: 10px;
        margin-bottom: 1.5rem;
    }
    .auth-tab {
        flex: 1;
        display: flex;
        align-items: center;
        justify-content: center;
        gap: 0.5rem;
        padding: 0.65rem 1rem;
        border-radius: 8px;
        background: transparent;
        border: none;
        color: var(--text-muted);
        font-weight: 600;
        font-size: 0.9rem;
        cursor: pointer;
        transition: all 0.2s;
        font-family: inherit;
    }
    .auth-tab:hover {
        color: var(--text-main);
        background: var(--bg-card);
    }
    .auth-tab.active {
        background: var(--accent-primary);
        color: #fff;
        box-shadow: 0 4px 12px rgba(65, 105, 225, 0.3);
    }
    .auth-tab svg {
        width: 18px;
        height: 18px;
        stroke-width: 2;
    }

    .auth-split.staff-mode .auth-form-side {
        position: relative;
        overflow: hidden;
    }
    .auth-split.staff-mode .auth-form-side::before {
        content: '';
        position: absolute;
        top: 50%;
        left: 50%;
        transform: translate(-50%, -50%);
        width: 80%;
        height: 80%;
        background-image: url('https://static.wikia.nocookie.net/gtawiki/images/b/be/LosSantosSeal-GTAV.png/revision/latest?cb=20260930173226');
        background-size: contain;
        background-position: center;
        background-repeat: no-repeat;
        opacity: 0.04;
        pointer-events: none;
        z-index: 0;
    }
    .auth-split.staff-mode .auth-form-container {
        position: relative;
        z-index: 1;
    }
    
    .access-denied-container {
        text-align: center;
        padding: 2rem;
        background: var(--bg-card);
        border: 1px solid var(--border-light);
        border-radius: var(--r-md);
        max-width: 450px;
        margin: 0 auto;
    }
    .access-denied-icon {
        width: 64px;
        height: 64px;
        margin: 0 auto 1.5rem;
        background: var(--danger-soft);
        border-radius: 50%;
        display: flex;
        align-items: center;
        justify-content: center;
        color: var(--danger-primary);
    }
    .access-denied-icon svg {
        width: 32px;
        height: 32px;
        stroke-width: 2;
    }
    .access-denied-container h2 {
        font-family: var(--font-heading);
        font-size: 1.8rem;
        margin-bottom: 0.5rem;
        color: var(--text-main);
    }
    .access-denied-container p {
        color: var(--text-secondary);
        line-height: 1.6;
        margin-bottom: 2rem;
    }
</style>
<link rel="stylesheet" href="assets/mobile.css?v=1">
</head>
<body class="auth-body auth-login-page">
    <div class="auth-split <?= $tab === 'staff' && !$show_access_denied ? 'staff-mode' : '' ?>" id="authSplit">
        <div class="auth-brand">
            <div class="auth-brand-content">
                <a href="index.php" class="brand-logo">
                    <svg class="svg-icon" viewBox="0 0 24 24"><path d="M12 2L1 7v2h22V7L12 2zm-8 9v7h2v-7H4zm4 0v7h2v-7H8zm4 0v7h2v-7h-2zm4 0v7h2v-7h-2zm4 0v7h2v-7h-2zM2 20v2h20v-2H2z"/></svg>
                    GOVERNMENT
                </a>
                <h1 class="brand-title">
                    <span class="highlight-text">Government</span><br>
                    State of San-Andreas
                </h1>
            </div>
            <div class="auth-brand-footer">
                <p>&copy; Government State of San-Andreas - <?= date('Y') ?></p>
            </div>
        </div>

        <div class="auth-form-side">
            <div class="auth-form-container">
                <?php if ($show_access_denied): ?>
                    <div class="access-denied-container">
                        <div class="access-denied-icon">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round">
                                <rect x="3" y="11" width="18" height="11" rx="2" ry="2"/>
                                <path d="M7 11V7a5 5 0 0 1 10 0v4"/>
                            </svg>
                        </div>
                        <h2><?= htmlspecialchars($access_denied_title) ?></h2>
                        <p><?= htmlspecialchars($access_denied_message) ?></p>
                        <a href="auth.php?mode=login&tab=<?= $tab === 'citizen' ? 'staff' : 'citizen' ?>" class="btn-submit" style="display:inline-flex; width:100%; padding:0.8rem; text-decoration:none; border-radius:var(--r-sm); background:var(--accent-primary); color:#fff; font-weight:600; justify-content:center; align-items:center; gap:0.5rem;">
                            <svg class="svg-icon" viewBox="0 0 24 24"><path d="M12 4l-1.41 1.41L16.17 11H4v2h12.17l-5.58 5.59L12 20l8-8z"/></svg>
                            Спробувати вкладку "<?= $tab === 'citizen' ? 'Співробітник' : 'Громадянин' ?>"
                        </a>
                        <div style="margin-top: 1.5rem;">
                            <a href="auth.php?mode=login&tab=citizen" style="color:var(--text-muted); font-size:0.9rem;">← Назад до входу</a>
                        </div>
                    </div>
                <?php else: ?>
                    <div class="auth-header">
                        <h2 class="auth-title"><?= $mode === 'register' ? 'Створити акаунт' : 'З поверненням' ?></h2>
                        <p class="auth-subtitle" id="authSubtitle">
                            <?= $tab === 'staff' ? 'Доступ до службового порталу' : ($mode === 'register' ? 'Приєднуйтесь до порталу Government' : 'Увійдіть, щоб продовжити роботу') ?>
                        </p>
                    </div>

                    <?php if (!$invite_token && $mode !== 'register'): ?>
                    <div class="auth-tabs" role="tablist">
                        <button type="button" class="auth-tab <?= $tab === 'citizen' ? 'active' : '' ?>" onclick="switchAuthTab('citizen')" role="tab">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round">
                                <circle cx="12" cy="8" r="4"/>
                                <path d="M4 21c0-4 4-6 8-6s8 2 8 6"/>
                            </svg>
                            Громадянин
                        </button>
                        <button type="button" class="auth-tab <?= $tab === 'staff' ? 'active' : '' ?>" onclick="switchAuthTab('staff')" role="tab">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M12 2L3 7v5c0 5.25 3.75 9.75 9 11 5.25-1.25 9-5.75 9-11V7l-9-5z"/>
                                <path d="M12 7l1.5 3h3l-2.5 2 1 3-3-2-3 2 1-3-2.5-2h3z" fill="currentColor" stroke="none"/>
                            </svg>
                            Співробітник
                        </button>
                    </div>
                    <?php endif; ?>

                    <?php if (isset($_GET['registered'])): ?>
                        <div class="alert success" style="display:flex; align-items:center; gap:0.5rem; padding:0.8rem; background:var(--success-soft); border:1px solid var(--success-line); color:var(--success-primary); border-radius:var(--r-sm); margin-bottom:1rem; font-size:0.9rem;">
                            <svg class="svg-icon" viewBox="0 0 24 24"><path d="M9 16.17L4.83 12l-1.42 1.41L9 19 21 7l-1.41-1.41z"/></svg>
                            Реєстрація успішна! Тепер увійдіть.
                        </div>
                    <?php endif; ?>

                    <?php if ($error): ?>
                        <div class="alert error" style="display:flex; align-items:center; gap:0.5rem; padding:0.8rem; background:var(--danger-soft); border:1px solid var(--danger-line); color:var(--danger-primary); border-radius:var(--r-sm); margin-bottom:1rem; font-size:0.9rem;">
                            <svg class="svg-icon" viewBox="0 0 24 24"><path d="M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zm1 15h-2v-2h2v2zm0-4h-2V7h2v6z"/></svg>
                            <?= htmlspecialchars($error) ?>
                        </div>
                    <?php endif; ?>

                    <?php if ($invite_token && $invite_role_id): ?>
                        <div style="background:var(--accent-soft); border:1px dashed var(--accent-primary); color:var(--accent-light); padding:0.8rem; border-radius:var(--r-sm); font-size:0.85rem; margin-bottom:1.2rem; display:flex; align-items:center; gap:0.5rem;">
                            <svg class="svg-icon" viewBox="0 0 24 24"><path d="M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zm-2 15l-5-5 1.41-1.41L10 14.17l7.59-7.59L19 8l-9 9z"/></svg>
                            Ви реєструєтесь за запрошенням (Співробітник).
                        </div>
                    <?php endif; ?>

                    <?php if ($invite_token && $invite_email): ?>
                        <div class="input-group" style="margin-bottom:1.2rem;">
                            <label>Електронна адреса співробітника</label>
                            <input type="email" class="ui-input" value="<?= htmlspecialchars($invite_email) ?>" readonly>
                        </div>
                    <?php endif; ?>

                    <form method="POST" autocomplete="off">
                        <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
                        <input type="hidden" name="action" value="<?= $mode ?>">
                        <input type="hidden" name="tab" id="authTabInput" value="<?= htmlspecialchars($tab) ?>">
                        <input type="hidden" name="invite_token" value="<?= htmlspecialchars($invite_token ?? '') ?>">

                        <div class="input-group" style="margin-bottom: 1.2rem;">
                            <label>Нікнейм</label>
                            <div class="input-wrapper">
                                <svg class="svg-icon input-icon" viewBox="0 0 24 24"><path d="M12 12c2.21 0 4-1.79 4-4s-1.79-4-4-4-4 1.79-4 4 1.79 4 4 4zm0 2c-2.67 0-8 1.34-8 4v2h16v-2c0-2.66-5.33-4-8-4z"/></svg>
                                <input type="text" name="username" placeholder="Введіть ваш нікнейм" required autocomplete="off">
                            </div>
                        </div>

                        <div class="input-group" style="margin-bottom: 1.2rem;">
                            <label>Пароль</label>
                            <div class="input-wrapper">
                                <svg class="svg-icon input-icon" viewBox="0 0 24 24"><path d="M18 8h-1V6c0-2.76-2.24-5-5-5S7 3.24 7 6v2H6c-1.1 0-2 .9-2 2v10c0 1.1.9 2 2 2h12c1.1 0 2-.9 2-2V10c0-1.1-.9-2-2-2zm-6 9c-1.1 0-2-.9-2-2s.9-2 2-2 2 .9 2 2-.9 2-2 2zm3.1-9H8.9V6c0-1.71 1.39-3.1 3.1-3.1 1.71 0 3.1 1.39 3.1 3.1v2z"/></svg>
                                <input type="password" name="password" id="passwordInput" placeholder="Введіть ваш пароль" required autocomplete="new-password" oninput="checkStrength()">
                                <button type="button" class="toggle-password" onclick="togglePassword()">
                                    <svg class="svg-icon" id="eyeIcon" viewBox="0 0 24 24"><path d="M12 4.5C7 4.5 2.73 7.61 1 12c1.73 4.39 6 7.5 11 7.5s9.27-3.11 11-7.5c-1.73-4.39-6-7.5-11-7.5zM12 17a5 5 0 1 1 0-10 5 5 0 0 1 0 10zm0-8a3 3 0 1 0 0 6 3 3 0 0 0 0-6z"/></svg>
                                </button>
                            </div>
                            <?php if ($mode === 'register'): ?>
                                <div class="password-strength" id="strengthMeter">
                                    <div class="password-strength-bar" id="strengthBar"></div>
                                </div>
                            <?php endif; ?>
                        </div>

                        <?php if ($mode === 'register'): ?>
                            <div class="input-group" style="margin-bottom:1.2rem;">
                                <label for="portalEmailLocal">Поштова адреса порталу</label>
                                <div style="display:flex;align-items:center;gap:.45rem;">
                                    <input id="portalEmailLocal" type="text" name="portal_email_local" class="ui-input" required maxlength="64" pattern="[A-Za-z0-9][A-Za-z0-9._+-]*[A-Za-z0-9]|[A-Za-z0-9]" autocomplete="off" autocapitalize="off" placeholder="name" value="<?= htmlspecialchars($_POST['portal_email_local'] ?? '') ?>">
                                    <span style="color:var(--text-muted);white-space:nowrap;">@<?= htmlspecialchars($registrationEmailDomain) ?></span>
                                </div>
                                <small>Адреса буде доступна для внутрішньої пошти порталу.</small>
                            </div>
                            <div class="terms-accordion" id="termsAccordion">
                                <div class="terms-header" onclick="toggleTerms()">
                                    <span>Правила та Умови</span>
                                    <svg class="svg-icon" viewBox="0 0 24 24"><path d="M7.41 8.59L12 13.17l4.59-4.58L18 10l-6 6-6-6z"/></svg>
                                </div>
                                <div class="terms-content">
                                    <p>Ласкаво просимо до офіційного порталу <strong>Government State of San-Andreas</strong>. Створюючи акаунт, ви погоджуєтесь з наступними правилами:</p>
                                    <h4>1. Загальні положення та поведінка</h4>
                                    <ul>
                                        <li>Користувач зобов'язаний поважати інших громадян, представників влади та адміністрацію порталу.</li>
                                        <li>Забороняється використовувати нецензурну лексику, образи, погрози та розпалювати конфлікти у будь-яких публічних розділах.</li>
                                        <li>Забороняється публікація спаму, реклами та матеріалів, що порушують законодавство Штату.</li>
                                    </ul>
                                    <h4>2. Безпека та конфіденційність</h4>
                                    <ul>
                                        <li>При реєстрації система збирає вашу <strong>IP-адресу</strong> для запобігання створенню фейкових акаунтів та обходу блокувань.</li>
                                        <li>Ваш пароль зберігається у зашифрованому вигляді (хешування). Адміністрація не має доступу до ваших паролів.</li>
                                        <li>Забороняється передавати свій акаунт третім особам.</li>
                                    </ul>
                                    <h4>3. Подача звернень</h4>
                                    <ul>
                                        <li>Звернення повинні мати чітку тему та аргументований текст.</li>
                                        <li>Забороняється надсилати однакові звернення (флуд) або використовувати їх для образ.</li>
                                        <li>Адміністрація залишає за собою право відхилити звернення без пояснення причин.</li>
                                    </ul>
                                    <h4>4. Відповідальність</h4>
                                    <ul>
                                        <li>Адміністрація залишає за собою право блокувати акаунти за порушення правил.</li>
                                        <li>Спроба обходу блокування шляхом створення нового акаунта призведе до блокування IP-адреси.</li>
                                    </ul>
                                </div>
                            </div>

                            <label class="custom-checkbox" style="margin-bottom: 1.5rem;">
                                <input type="checkbox" name="terms" required>
                                Я приймаю Умови використання
                            </label>
                        <?php endif; ?>

                        <?php if ($mode === 'login'): ?>
                            <label class="custom-checkbox" style="margin-bottom: 1.5rem;">
                                <input type="checkbox" name="remember">
                                Запам'ятати мене
                            </label>
                        <?php endif; ?>

                        <button type="submit" class="btn-submit" style="width:100%; padding:0.8rem; font-size:1rem; border-radius:var(--r-sm); background:var(--accent-primary); color:#fff; font-weight:600; border:none; cursor:pointer; display:flex; justify-content:center; align-items:center; gap:0.5rem; transition:background 0.2s;">
                            <?php if ($mode === 'register'): ?>
                                Зареєструватися
                                <svg class="svg-icon" viewBox="0 0 24 24"><path d="M12 4l-1.41 1.41L16.17 11H4v2h12.17l-5.58 5.59L12 20l8-8z"/></svg>
                            <?php else: ?>
                                Увійти в систему
                                <svg class="svg-icon" viewBox="0 0 24 24"><path d="M12 4l-1.41 1.41L16.17 11H4v2h12.17l-5.58 5.59L12 20l8-8z"/></svg>
                            <?php endif; ?>
                        </button>
                    </form>

                    <div class="auth-switch" id="authSwitchBlock">
                        <?php if ($mode === 'login' && $tab === 'citizen'): ?>
                            Немає акаунту? <a href="auth.php?mode=register&tab=citizen">Створити</a>
                        <?php elseif ($mode === 'register' && !$invite_token): ?>
                            Вже маєте акаунт? <a href="auth.php?mode=login&tab=<?= $tab ?>">Увійти</a>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <script>
        function switchAuthTab(tab) {
            document.getElementById('authTabInput').value = tab;
            document.querySelectorAll('.auth-tab').forEach(t => t.classList.remove('active'));
            event.currentTarget.classList.add('active');
            
            const split = document.getElementById('authSplit');
            const subtitle = document.getElementById('authSubtitle');
            const switchBlock = document.getElementById('authSwitchBlock');
            
            if (tab === 'staff') {
                split.classList.add('staff-mode');
                subtitle.textContent = 'Доступ до службового порталу';
                if (switchBlock) switchBlock.style.display = 'none';
            } else {
                split.classList.remove('staff-mode');
                subtitle.textContent = '<?= $mode === 'register' ? 'Приєднуйтесь до порталу Government' : 'Увійдіть, щоб продовжити роботу' ?>';
                if (switchBlock) {
                    switchBlock.style.display = 'block';
                    if ('<?= $mode ?>' === 'login') {
                        switchBlock.innerHTML = 'Немає акаунту? <a href="auth.php?mode=register&tab=citizen">Створити</a>';
                    }
                }
            }
        }

        document.addEventListener('DOMContentLoaded', () => {
            const activeTab = '<?= $tab ?>';
            const switchBlock = document.getElementById('authSwitchBlock');
            
            if (activeTab === 'staff') {
                document.getElementById('authSplit').classList.add('staff-mode');
                document.getElementById('authSubtitle').textContent = 'Доступ до службового порталу';
                if (switchBlock) switchBlock.style.display = 'none';
            }
        });

        function toggleTerms() { document.getElementById('termsAccordion').classList.toggle('open'); }
        function togglePassword() {
            const input = document.getElementById('passwordInput');
            const icon = document.getElementById('eyeIcon');
            if (input.type === 'password') {
                input.type = 'text';
                icon.innerHTML = '<path d="M12 7c2.76 0 5 2.24 5 5 0 .65-.13 1.26-.36 1.83l2.92 2.92c1.51-1.26 2.7-2.89 3.43-4.75-1.73-4.39-6-7.5-11-7.5-1.4 0-2.74.25-3.98.7l2.16 2.16C10.74 7.13 11.35 7 12 7zM2 4.27l2.28 2.28.46.46C3.08 8.3 1.78 10.02 1 12c1.73 4.39 6 7.5 11 7.5 1.55 0 3.03-.3 4.38-.84l.42.42L19.73 22 21 20.73 3.27 3 2 4.27zM7.53 9.8l1.55 1.55c-.05.21-.08.43-.08.65 0 1.66 1.34 3 3 3 .22 0 .44-.03.65-.08l1.55 1.55c-.67.33-1.41.53-2.2.53-2.76 0-5-2.24-5-5 0-.79.2-1.53.53-2.2z"/>';
            } else {
                input.type = 'password';
                icon.innerHTML = '<path d="M12 4.5C7 4.5 2.73 7.61 1 12c1.73 4.39 6 7.5 11 7.5s9.27-3.11 11-7.5c-1.73-4.39-6-7.5-11-7.5zM12 17a5 5 0 1 1 0-10 5 5 0 0 1 0 10zm0-8a3 3 0 1 0 0 6 3 3 0 0 0 0-6z"/>';
            }
        }
        function checkStrength() {
            const pass = document.getElementById('passwordInput').value;
            const meter = document.getElementById('strengthMeter');
            const bar = document.getElementById('strengthBar');
            if (!meter) return;
            if (pass.length > 0) meter.style.display = 'block'; else { meter.style.display = 'none'; return; }
            let strength = 0;
            if (pass.length >= 4) strength += 25;
            if (pass.length >= 8) strength += 25;
            if (/[A-Z]/.test(pass)) strength += 25;
            if (/[0-9]/.test(pass) || /[^a-zA-Z]/.test(pass)) strength += 25;
            bar.style.width = strength + '%';
            if (strength <= 25) bar.style.backgroundColor = 'var(--danger-primary)';
            else if (strength <= 50) bar.style.backgroundColor = 'var(--gold-fill)';
            else bar.style.backgroundColor = 'var(--success-primary)';
        }
    </script>
</body>
</html>
