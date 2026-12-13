<?php
require 'db.php';

if (isLoggedIn()) { header("Location: index.php"); exit; }

$error = "";
$mode = $_GET['mode'] ?? 'login';
$invite_token = $_GET['invite'] ?? null;
$invite_role_id = null;

if ($invite_token) {
    $stmt = $pdo->prepare("SELECT role_id FROM invitations WHERE token = ? AND expires_at > NOW()");
    $stmt->execute([$invite_token]);
    $invite_data = $stmt->fetch();
    if ($invite_data) {
        $invite_role_id = $invite_data['role_id'];
    } else {
        $error = "Посилання-запрошення недійсне або прострочене.";
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && csrf_check($_POST['csrf'] ?? null)) {
    $action = $_POST['action'] ?? 'login';
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';

    if ($action === 'register') {
        $terms = isset($_POST['terms']);
        if (!$terms) {
            $error = "Ви повинні прийняти Умови використання.";
        } elseif (mb_strlen($username) < 3) {
            $error = "Нікнейм має бути мінімум 3 символи.";
        } elseif (mb_strlen($password) < 12 || mb_strlen($password) > 128) {
            $error = "Пароль має містити від 12 до 128 символів.";
        } else {
            try {
                $hash = password_hash($password, PASSWORD_DEFAULT);
                $stmt = $pdo->prepare("INSERT INTO users (username, password, role_id) VALUES (?, ?, NULL)");
                $stmt->execute([$username, $hash]);
                header("Location: login_citizen.php?registered=1");
                exit;
            } catch (Exception $e) {
                $error = "Користувач з таким ім'ям вже існує.";
            }
        }
    } else {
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
                $userId = (int)$user['id'];
                
                // НАЙСУВОРІША ПЕРЕВІРКА:
                // 1. Чи є запис у user_roles?
                $hasUserRoles = false;
                try {
                    $chk = $pdo->prepare("SELECT COUNT(*) FROM user_roles WHERE user_id = ?");
                    $chk->execute([$userId]);
                    if ((int)$chk->fetchColumn() > 0) {
                        $hasUserRoles = true;
                    }
                } catch (PDOException $e) { /* якщо таблиці немає, ігноруємо */ }

                // 2. Чи встановлено role_id у users?
                $hasRoleId = !empty($user['role_id']);

                if ($hasUserRoles || $hasRoleId) {
                    // Якщо є хоч якась роль — це не звичайний громадянин
                    $error = "Цей акаунт має призначені ролі. Будь ласка, увійдіть через <a href='login_staff.php' style='color:var(--accent-primary); font-weight:bold;'>сторінку для співробітників</a>.";
                } else {
                    // Тільки якщо роль відсутня повністю — пускаємо як громадянина
                    session_regenerate_id(true);
                    $_SESSION['user_id'] = $user['id'];
                    $_SESSION['username'] = $user['username'];
                    $_SESSION['role'] = $user['role'] ?? 'citizen';
                    $_SESSION['role_id'] = null;
                    $_SESSION['agency_slug'] = 'citizen';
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
?>
<!DOCTYPE html>
<html lang="uk">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<link rel="stylesheet" href="style.css">
<title><?= $mode === 'register' ? 'Реєстрація' : 'Вхід' ?> — Громадянин</title>
<script>
(function () { try { var t = localStorage.getItem('theme'); if (t) document.documentElement.setAttribute('data-theme', t); } catch (e) {} })();
</script>
<style>
    body { background: var(--bg-base); display: flex; align-items: center; justify-content: center; min-height: 100vh; }
    .auth-card { background: var(--bg-card); border: 1px solid var(--border-light); border-radius: var(--r-lg); padding: 3rem; width: 100%; max-width: 450px; box-shadow: var(--shadow-lg); }
    .auth-header { text-align: center; margin-bottom: 2rem; }
    .auth-header h1 { font-family: var(--font-heading); font-size: 2rem; color: var(--text-main); margin-bottom: 0.5rem; }
    .auth-header p { color: var(--text-muted); }
    .input-group { margin-bottom: 1.2rem; }
    .input-group label { display: block; font-size: 0.85rem; font-weight: 600; color: var(--text-secondary); margin-bottom: 0.4rem; }
    .input-group input { width: 100%; padding: 0.8rem; background: var(--bg-input); border: 1px solid var(--border-default); border-radius: var(--r-sm); color: var(--text-main); font-family: inherit; }
    .input-group input:focus { border-color: var(--accent-primary); outline: none; box-shadow: 0 0 0 3px var(--accent-ring); }
    .btn-submit { width: 100%; padding: 0.9rem; background: var(--accent-primary); color: #fff; border: none; border-radius: var(--r-sm); font-weight: 600; cursor: pointer; transition: 0.2s; }
    .btn-submit:hover { background: var(--accent-hover); }
    .auth-switch { text-align: center; margin-top: 1.5rem; font-size: 0.9rem; color: var(--text-muted); }
    .error-box { background: var(--danger-soft); color: var(--danger-primary); padding: 1rem; border-radius: var(--r-sm); margin-bottom: 1.5rem; font-size: 0.9rem; border: 1px solid var(--danger-line); }
    .staff-link { display: block; text-align: center; margin-top: 2rem; font-size: 0.85rem; color: var(--text-muted); text-decoration: none; }
    .staff-link:hover { color: var(--accent-primary); }
</style>
<link rel="stylesheet" href="assets/mobile.css?v=1">
</head>
<body class="auth-login-page">
    <div class="auth-card">
        <div class="auth-header">
            <h1>Громадянин</h1>
            <p><?= $mode === 'register' ? 'Створення нового акаунту' : 'Вхід до порталу' ?></p>
        </div>

        <?php if ($error): ?>
            <div class="error-box"><?= $error ?></div>
        <?php endif; ?>
        <?php if (isset($_GET['registered'])): ?>
            <div class="error-box" style="background:var(--success-soft); color:var(--success-primary); border-color:var(--success-line);">Успішно зареєстровано! Тепер увійдіть.</div>
        <?php endif; ?>

        <form method="POST" autocomplete="off">
            <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
            <input type="hidden" name="action" value="<?= $mode ?>">
            <input type="hidden" name="invite_token" value="<?= htmlspecialchars($invite_token ?? '') ?>">

            <div class="input-group">
                <label>Нікнейм</label>
                <input type="text" name="username" required autocomplete="off">
            </div>
            <div class="input-group">
                <label>Пароль</label>
                <input type="password" name="password" required autocomplete="new-password">
            </div>

            <?php if ($mode === 'register'): ?>
                <div style="margin-bottom: 1.5rem;">
                    <label class="custom-checkbox">
                        <input type="checkbox" name="terms" required>
                        Я приймаю Умови
                    </label>
                </div>
            <?php endif; ?>

            <button type="submit" class="btn-submit">
                <?= $mode === 'register' ? 'Зареєструватися' : 'Увійти' ?>
            </button>
        </form>

        <div class="auth-switch">
            <?php if ($mode === 'login'): ?>
                Немає акаунту? <a href="login_citizen.php?mode=register">Створити</a>
            <?php else: ?>
                Вже маєте акаунт? <a href="login_citizen.php?mode=login">Увійти</a>
            <?php endif; ?>
        </div>

        <a href="login_staff.php" class="staff-link">Ви співробітник? Увійдіть тут →</a>
    </div>
</body>
</html>
