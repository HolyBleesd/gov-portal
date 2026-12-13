<?php
require 'db.php';

if (isLoggedIn()) { header("Location: index.php"); exit; }

$error = "";
$show_denied = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && csrf_check($_POST['csrf'] ?? null)) {
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';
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
            $error = "Ваш акаунт заблоковано.";
        } else {
            // Перевіряємо, чи має фракційні права
            $userRoles = getUserRoles($pdo, (int)$user['id']);
            $isStaff = false;
            foreach ($userRoles as $r) {
                $roleData = $pdo->prepare("SELECT * FROM roles WHERE id = ?");
                $roleData->execute([$r['id']]);
                $perms = $roleData->fetch();
                if ($perms && (
                    !empty($perms['can_view_cases']) || 
                    !empty($perms['can_create_cases']) || 
                    !empty($perms['can_judge_cases']) || 
                    !empty($perms['can_post_decree'])
                )) {
                    $isStaff = true;
                    break;
                }
            }

            if ($isStaff) {
                session_regenerate_id(true);
                $_SESSION['user_id'] = $user['id'];
                $_SESSION['username'] = $user['username'];
                $_SESSION['role'] = $user['role'];
                $_SESSION['role_id'] = $user['role_id'] ?? null;
                $_SESSION['agency_slug'] = agency_slug_for_user($pdo, (int)$user['id']);
                header("Location: index.php");
                exit;
            } else {
                $show_denied = true;
            }
        }
    } else {
        security_login_failure($pdo, $username, $clientIp);
        $error = "Невірний логін або пароль!";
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
<title>Вхід для співробітників</title>
<script>
(function () { try { var t = localStorage.getItem('theme'); if (t) document.documentElement.setAttribute('data-theme', t); } catch (e) {} })();
</script>
<style>
    body { 
        background: var(--bg-base); 
        display: flex; 
        align-items: center; 
        justify-content: center; 
        min-height: 100vh;
        position: relative;
        overflow: hidden;
    }
    /* Фон з печаткою Лос-Сантос */
    body::before {
        content: '';
        position: absolute;
        top: 50%; left: 50%;
        transform: translate(-50%, -50%);
        width: 80vw; height: 80vw;
        background-image: url('https://static.wikia.nocookie.net/gtawiki/images/b/be/LosSantosSeal-GTAV.png/revision/latest?cb=20260930173226');
        background-size: contain;
        background-position: center;
        background-repeat: no-repeat;
        opacity: 0.05;
        pointer-events: none;
        z-index: 0;
    }
    .auth-card { 
        position: relative;
        z-index: 1;
        background: var(--bg-card); 
        border: 1px solid var(--border-light); 
        border-radius: var(--r-lg); 
        padding: 3rem; 
        width: 100%; 
        max-width: 450px; 
        box-shadow: var(--shadow-lg); 
    }
    .auth-header { text-align: center; margin-bottom: 2rem; }
    .auth-header h1 { font-family: var(--font-heading); font-size: 2rem; color: var(--text-main); margin-bottom: 0.5rem; }
    .auth-header p { color: var(--text-muted); }
    .input-group { margin-bottom: 1.2rem; }
    .input-group label { display: block; font-size: 0.85rem; font-weight: 600; color: var(--text-secondary); margin-bottom: 0.4rem; }
    .input-group input { width: 100%; padding: 0.8rem; background: var(--bg-input); border: 1px solid var(--border-default); border-radius: var(--r-sm); color: var(--text-main); font-family: inherit; }
    .input-group input:focus { border-color: var(--accent-primary); outline: none; box-shadow: 0 0 0 3px var(--accent-ring); }
    .btn-submit { width: 100%; padding: 0.9rem; background: var(--accent-primary); color: #fff; border: none; border-radius: var(--r-sm); font-weight: 600; cursor: pointer; transition: 0.2s; }
    .btn-submit:hover { background: var(--accent-hover); }
    .error-box { background: var(--danger-soft); color: var(--danger-primary); padding: 1rem; border-radius: var(--r-sm); margin-bottom: 1.5rem; font-size: 0.9rem; border: 1px solid var(--danger-line); }
    .citizen-link { display: block; text-align: center; margin-top: 2rem; font-size: 0.85rem; color: var(--text-muted); text-decoration: none; }
    .citizen-link:hover { color: var(--accent-primary); }
    
    /* Стилі для сторінки заборони */
    .denied-view { text-align: center; }
    .denied-icon { width: 64px; height: 64px; margin: 0 auto 1.5rem; background: var(--danger-soft); border-radius: 50%; display: flex; align-items: center; justify-content: center; color: var(--danger-primary); }
    .denied-icon svg { width: 32px; height: 32px; stroke-width: 2; }
    .denied-view h2 { font-family: var(--font-heading); font-size: 1.8rem; margin-bottom: 0.5rem; color: var(--text-main); }
    .denied-view p { color: var(--text-secondary); line-height: 1.6; margin-bottom: 2rem; }
    .denied-btn { display: inline-flex; width: 100%; padding: 0.8rem; border-radius: var(--r-sm); background: var(--accent-primary); color: #fff; font-weight: 600; justify-content: center; align-items: center; text-decoration: none; }
</style>
<link rel="stylesheet" href="assets/mobile.css?v=1">
</head>
<body class="auth-login-page">
    <div class="auth-card">
        <?php if ($show_denied): ?>
            <div class="denied-view">
                <div class="denied-icon">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
                </div>
                <h2>Доступ заборонено</h2>
                <p>Цей акаунт не має прав співробітника. Будь ласка, скористайтеся порталом для громадян.</p>
                <a href="login_citizen.php" class="denied-btn">Перейти до входу для громадян</a>
            </div>
        <?php else: ?>
            <div class="auth-header">
                <h1>Співробітник</h1>
                <p>Вхід до службового порталу</p>
            </div>

            <?php if ($error): ?>
                <div class="error-box"><?= $error ?></div>
            <?php endif; ?>

            <form method="POST" autocomplete="off">
                <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
                <div class="input-group">
                    <label>Нікнейм</label>
                    <input type="text" name="username" required autocomplete="off">
                </div>
                <div class="input-group">
                    <label>Пароль</label>
                    <input type="password" name="password" required autocomplete="new-password">
                </div>
                <button type="submit" class="btn-submit">Увійти</button>
            </form>
            
            <a href="login_citizen.php" class="citizen-link">← Повернутися до входу для громадян</a>
        <?php endif; ?>
    </div>
</body>
</html>
