<?php
$pageTitle = $pageTitle ?? 'Офіційний Портал';
$active    = $active ?? '';
$extraHead = $extraHead ?? '';
$searchQ   = $searchQ ?? trim($_GET['q'] ?? '');
$navCls    = fn(string $key) => $active === $key ? ' class="active"' : '';

$isGovNav         = isGovernor();
$canViewCasesNav  = isLoggedIn() && (can('can_view_cases') || can('can_create_cases') || can('can_judge_cases') || $isGovNav);
$canJudgeCasesNav = isLoggedIn() && (can('can_judge_cases') || $isGovNav);
$canAdminNav      = isLoggedIn() && ($isGovNav || can('can_manage_users') || can('can_manage_roles') || can('can_manage_settings'));
$canWarrantsNav   = isLoggedIn() && ($isGovNav || canPostDecree($pdo, 'prosecutor') || canPostDecree($pdo, 'fib') || canPostDecree($pdo, 'lspd') || canPostDecree($pdo, 'lscsd') || can('can_judge_cases'));
$canLegalContractsNav = isLoggedIn() && hasRoleName($pdo, ['Адвокат']);

$unreadNotifCount = 0;
if (isLoggedIn() && function_exists('unreadNotificationsCount')) {
    $unreadNotifCount = unreadNotificationsCount($pdo, (int)$_SESSION['user_id']);
}
$unreadMailCount = 0;
if (isLoggedIn()) {
    try {
        $mailCountStmt = $pdo->prepare("SELECT COUNT(*) FROM mail_recipients WHERE user_id=? AND is_read=0 AND folder NOT IN ('trash','deleted')");
        $mailCountStmt->execute([(int)$_SESSION['user_id']]);
        $unreadMailCount = (int)$mailCountStmt->fetchColumn();
    } catch (Throwable $e) { $unreadMailCount = 0; }
}
?>
<!DOCTYPE html>
<html lang="uk">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="theme-color" content="#0E0E11">
<link rel="icon" type="image/svg+xml" href="assets/government-favicon.svg?v=2" sizes="any">
<link rel="icon" type="image/png" href="https://static.wikia.nocookie.net/ultimate-roleplay/images/f/f8/ZiYDsGM.png/revision/latest?cb=20160920132933">
<link rel="apple-touch-icon" href="assets/government-touch-icon.png?v=1">
<link rel="manifest" href="manifest.json">
<title><?= htmlspecialchars($pageTitle) ?> — Government</title>
<script>
(function () {
    try {
        var t = localStorage.getItem('theme');
        if (t === 'dark' || t === 'light') document.documentElement.setAttribute('data-theme', t);
    } catch (e) {}
})();
</script>
<link rel="stylesheet" href="style.css?v=20261208-10">
<style>
    /* ================= ХЕДБАР ================= */
    body > nav {
        position: sticky; top: 0; z-index: 1000;
        display: flex; align-items: center; gap: 1.5rem;
        padding: 0.6rem 2rem;
        background: rgba(18, 18, 22, 0.85);
        backdrop-filter: blur(24px) saturate(180%);
        -webkit-backdrop-filter: blur(24px) saturate(180%);
        border-bottom: 1px solid rgba(255, 255, 255, 0.06);
        color: #E8E9EC;
        min-height: 66px;
        gap: 0.65rem;
        padding-inline: clamp(0.75rem, 1.5vw, 1.75rem);
    }
    body > nav::before {
        content: ''; position: absolute; top: 0; left: 0; right: 0;
        height: 2px;
        background: linear-gradient(90deg, #1C1C1E 50%, #4169E1 50%);
    }
    body > nav svg.nav-icon {
        width: 18px; height: 18px;
        stroke: currentColor; stroke-width: 1.75;
        stroke-linecap: round; stroke-linejoin: round;
        fill: none; flex-shrink: 0;
        display: inline-block; vertical-align: middle;
    }
    
    .logo { display: flex; align-items: center; gap: 0.65rem; flex-shrink: 0; font-family: 'Inter', -apple-system, sans-serif; font-size: 1.05rem; font-weight: 800; letter-spacing: 0.08em; color: #fff; text-decoration: none; }
    .logo:hover { color: #fff; text-decoration: none; }
    .logo-icon-wrap { width: 32px; height: 32px; border-radius: 8px; background: linear-gradient(135deg, #1C1C1E, #2C2C2E); display: flex; align-items: center; justify-content: center; color: #4169E1; box-shadow: inset 0 1px 1px rgba(255,255,255,0.08), 0 2px 8px rgba(0,0,0,0.3); transition: transform 0.3s ease; }
    .logo:hover .logo-icon-wrap { transform: scale(1.05) rotate(-4deg); }

    /* Пошук */
    .nav-search { position: relative; flex: 0 1 225px; min-width: 155px; max-width: 225px; display: flex; align-items: center; margin-left: 0.15rem; }
    .nav-search .search-icon { position: absolute; left: 0.8rem; color: #6A6A72; pointer-events: none; width: 15px; height: 15px; transition: color 0.2s; }
    .nav-search input { width: 100%; height: 38px; padding: 0.45rem 1rem 0.45rem 2.2rem; font-size: 0.85rem; background: rgba(255, 255, 255, 0.04); border: 1px solid rgba(255, 255, 255, 0.08); border-radius: 9px; color: #fff; transition: all 0.25s; }
    .nav-search input::placeholder { color: #6A6A72; }
    .nav-search input:focus { background: rgba(0,0,0,0.4); border-color: #4169E1; outline: none; box-shadow: 0 0 0 3px rgba(65, 105, 225, 0.15); }

    /* Головне меню (Dropdown) */
    .menu { display: flex; align-items: center; gap: 0.22rem; margin-left: auto; min-width: 0; flex-shrink: 0; }
    
    .nav-item { position: relative; }
    .nav-link {
        display: inline-flex; align-items: center; gap: 0.45rem; min-height: 38px; padding: 0.5rem 0.62rem;
        font-size: 0.85rem; font-weight: 500; color: #A0A2A8; border-radius: 8px;
        text-decoration: none; white-space: nowrap; transition: all 0.2s; cursor: pointer;
        background: transparent; border: none; font-family: inherit;
        flex-shrink: 0;
    }
    .nav-link:hover { color: #fff; background: rgba(255,255,255,0.05); text-decoration: none; }
    .nav-link.active { color: #fff; font-weight: 600; background: rgba(65, 105, 225, 0.12); }
    .nav-link .dropdown-arrow { width: 14px; height: 14px; transition: transform 0.2s; opacity: 0.5; }
    .nav-item:hover .dropdown-arrow { transform: rotate(180deg); opacity: 1; }
    .nav-item:hover .nav-link { color: #fff; background: rgba(255,255,255,0.05); }

    /* Випадаюче вікно */
    .dropdown-menu {
        position: absolute; top: 100%; left: 0; margin-top: 0.5rem;
        background: rgba(24,24,28,0.98); backdrop-filter: blur(20px);
        border: 1px solid rgba(255,255,255,0.08); border-radius: 12px;
        box-shadow: 0 20px 40px rgba(0,0,0,0.5);
        min-width: 220px; padding: 0.5rem;
        opacity: 0; visibility: hidden; transform: translateY(-10px);
        transition: all 0.2s cubic-bezier(0.25, 0.8, 0.25, 1);
        z-index: 1100;
    }
    .nav-item:hover .dropdown-menu { opacity: 1; visibility: visible; transform: translateY(0); }
    .nav-item:focus-within .dropdown-menu { opacity: 1; visibility: visible; transform: translateY(0); }
    .nav-item:focus-within .dropdown-arrow { transform: rotate(180deg); opacity: 1; }
    .nav-item:focus-within > .nav-link { color: #fff; background: rgba(255,255,255,0.05); }
    .access-panel[hidden] { display: none !important; }
    .access-panel:not([hidden]) { position: fixed; top: 4.5rem; right: 1rem; z-index: 2000; width: min(22rem,calc(100vw - 2rem)); padding: 1rem; border: 1px solid var(--border-default); border-radius: 12px; background: var(--bg-panel); color: var(--text-main); box-shadow: var(--shadow-lg); }
    @media (min-width: 1500px) and (max-width: 1750px) { .nav-search { max-width: 185px; } .access-toggle-label { display:none; } .nav-link { padding-inline: .55rem; } .profile-link > span:last-child { display:none; } }
    @media (min-width: 1101px) and (max-width: 1499px) { body > nav { gap:.45rem; padding-inline:.65rem; } .logo { font-size:.9rem; gap:.4rem; } .nav-search { max-width:145px; margin-left:0; } .access-toggle-label { display:none; } .nav-link { padding-inline:.4rem; font-size:.76rem; } .nav-right { gap:.3rem; margin-left:.2rem; padding-left:.3rem; } .profile-link > span:last-child { display:none; } }
    
    .dropdown-item {
        display: flex; align-items: center; gap: 0.6rem; padding: 0.6rem 0.8rem;
        color: #C2C4CA; text-decoration: none; font-size: 0.85rem; border-radius: 8px;
        transition: all 0.15s;
    }
    .dropdown-item:hover { background: rgba(255,255,255,0.06); color: #fff; text-decoration: none; }
    .dropdown-item.active { background: rgba(65, 105, 225, 0.15); color: #8FA8F2; font-weight: 600; }
    .dropdown-item svg.nav-icon { opacity: 0.6; }
    .dropdown-item:hover svg.nav-icon { opacity: 1; color: #fff; }
    .dropdown-item.active svg.nav-icon { opacity: 1; color: #8FA8F2; }
    .menu > .nav-mail-link { margin-left: 0.3rem; padding-left: 0.85rem; border-left: 1px solid rgba(255,255,255,0.12); }
    .menu > .nav-mail-link + .nav-gov { margin-left: 0.7rem; padding-left: 1.05rem; border-left: 1px solid rgba(255,255,255,0.16); }
    .menu > .nav-mail-link .nav-icon { color: #8FA8F2; }

    /* Правий блок (Профіль, Сповіщення) */
    .nav-right { display: flex; align-items: center; gap: 0.5rem; margin-left: 0.5rem; padding-left: 0.5rem; border-left: 1px solid rgba(255,255,255,0.1); position: relative; }
    
    .notif-btn { 
        position: relative; 
        width: 34px; 
        height: 34px; 
        border-radius: 8px; 
        background: transparent; 
        border: 1px solid transparent; 
        color: #A0A2A8; 
        cursor: pointer; 
        display: inline-flex; 
        align-items: center; 
        justify-content: center; 
        transition: all 0.2s; 
        padding: 0;
    }
    .notif-btn:hover { color: #fff; background: rgba(255,255,255,0.05); border-color: rgba(255,255,255,0.1); }
    .notif-btn svg { width: 20px; height: 20px; stroke: currentColor; stroke-width: 1.75; fill: none; flex-shrink: 0; }
    .notif-badge { 
        position: absolute; 
        top: -2px; 
        right: -2px; 
        min-width: 16px; 
        height: 16px; 
        padding: 0 4px; 
        background: #E5484D; 
        color: #fff; 
        font-size: 0.65rem; 
        font-weight: 700; 
        border-radius: 8px; 
        display: flex; 
        align-items: center; 
        justify-content: center; 
        line-height: 1; 
        border: 2px solid #121216; 
    }

    .profile-link { display: flex; align-items: center; gap: 0.5rem; padding: 0.3rem 0.6rem; border-radius: 8px; color: #fff; font-size: 0.85rem; font-weight: 500; text-decoration: none; transition: 0.2s; }
    .profile-link:hover { background: rgba(255,255,255,0.05); text-decoration: none; color: #fff; }
    .profile-avatar { width: 24px; height: 24px; border-radius: 50%; background: #4169E1; color: #fff; display: flex; align-items: center; justify-content: center; font-size: 0.7rem; font-weight: 700; }
    
    .btn-logout { padding: 0.4rem 0.8rem; border-radius: 8px; font-weight: 600; font-size: 0.8rem; color: #C2C4CA; border: 1px solid rgba(255,255,255,0.12); background: transparent; text-decoration: none; transition: 0.2s; display: inline-flex; align-items: center; gap: 0.4rem; }
    .btn-logout:hover { background: rgba(255,255,255,0.06); border-color: rgba(255,255,255,0.22); color: #fff; text-decoration: none; }
    .btn-register { background: #4169E1; padding: 0.45rem 0.9rem; border-radius: 8px; font-weight: 600; font-size: 0.8rem; color: #fff; text-decoration: none; }
    .btn-register:hover { background: #5B7FE8; color: #fff; text-decoration: none; }

    /* Theme switch */
    .theme-switch { position: relative; flex-shrink: 0; width: 40px; height: 22px; padding: 0; border-radius: 50px; background: rgba(255,255,255,0.05); border: 1px solid rgba(255,255,255,0.1); cursor: pointer; transition: all 0.2s; }
    .theme-switch:hover { border-color: rgba(255,255,255,0.25); background: rgba(255,255,255,0.08); }
    .theme-switch .ts-knob { position: absolute; top: 2px; left: 2px; width: 16px; height: 16px; border-radius: 50%; display: flex; align-items: center; justify-content: center; background: #4169E1; color: #fff; box-shadow: 0 1px 3px rgba(0,0,0,0.3); transition: transform 0.3s cubic-bezier(0.25, 0.8, 0.25, 1), background 0.3s; }
    .theme-switch .ts-knob svg.nav-icon { width: 10px; height: 10px; stroke-width: 2.5; }
    .theme-switch .ts-moon { display: none; }
    :root[data-theme="dark"] .theme-switch .ts-knob { transform: translateX(18px); background: #fff; color: #1C1C1E; }
    :root[data-theme="dark"] .theme-switch .ts-sun { display: none; }
    :root[data-theme="dark"] .theme-switch .ts-moon { display: inline-block; }
    @media (prefers-color-scheme: dark) {
        :root:not([data-theme]) .theme-switch .ts-knob { transform: translateX(18px); background: #fff; color: #1C1C1E; }
        :root:not([data-theme]) .theme-switch .ts-sun { display: none; }
        :root:not([data-theme]) .theme-switch .ts-moon { display: inline-block; }
    }

    /* Мобільна адаптація */
    @media (max-width: 1100px) {
        body > nav { flex-wrap: wrap; padding: 0.6rem 1rem; gap: 1rem; }
        .nav-search { order: 5; flex-basis: 100%; max-width: none; margin-top: 0.5rem; }
        .menu { margin-left: 0; width: 100%; justify-content: flex-start; overflow-x: auto; padding-bottom: 0.4rem; }
        .dropdown-menu { position: fixed; top: auto; left: 1rem; right: 1rem; width: auto; }
    }

    /* Refined shared portal header */
    body > nav {
        min-height:68px; gap:.55rem; padding:8px clamp(14px,2vw,32px);
        background:rgba(13,15,20,.92); border-bottom-color:rgba(160,174,200,.13);
        box-shadow:0 10px 28px rgba(0,0,0,.16);
    }
    body > nav::before { height:2px; background:linear-gradient(90deg,transparent 0%,#4169e1 32%,#8ca8ff 58%,transparent 100%); opacity:.9; }
    .logo { gap:.7rem; font-family:'Manrope','IBM Plex Sans',sans-serif; font-size:1rem; font-weight:800; letter-spacing:.095em; }
    .logo-icon-wrap { width:36px; height:36px; border:1px solid rgba(133,162,255,.2); border-radius:11px; background:linear-gradient(145deg,#222b40,#171b25); color:#7897ff; box-shadow:inset 0 1px rgba(255,255,255,.08),0 5px 14px rgba(0,0,0,.22); }
    .nav-search { flex:0 1 230px; max-width:230px; margin-left:.35rem; }
    .nav-search input { height:40px; border-color:rgba(160,174,200,.13); border-radius:11px; background:rgba(255,255,255,.035); font-size:.82rem; }
    .nav-search input:hover { border-color:rgba(160,174,200,.24); }
    .nav-search input:focus { border-color:#648bff; background:rgba(8,10,15,.8); box-shadow:0 0 0 3px rgba(91,131,245,.14); }
    .menu { gap:.16rem; }
    .nav-link { position:relative; min-height:40px; gap:.48rem; padding:.48rem .7rem; border:1px solid transparent; border-radius:10px; font-size:.8rem; font-weight:600; color:#aab2c1; }
    .nav-link .nav-icon { width:17px; height:17px; color:#8d97a9; transition:color .18s ease,transform .18s ease; }
    .nav-link:hover { color:#f5f7fc; background:rgba(255,255,255,.045); border-color:rgba(160,174,200,.1); }
    .nav-link:hover .nav-icon { color:#c6d3ff; transform:translateY(-1px); }
    .nav-link.active { color:#9db5ff; background:linear-gradient(145deg,rgba(65,105,225,.19),rgba(65,105,225,.08)); border-color:rgba(101,139,255,.2); box-shadow:inset 0 1px rgba(255,255,255,.035); }
    .nav-link.active .nav-icon,.menu > .nav-mail-link .nav-icon { color:#88a5ff; }
    .nav-link.active::after { content:''; position:absolute; left:12px; right:12px; bottom:-9px; height:2px; border-radius:2px; background:linear-gradient(90deg,#4c75ed,#90aaff); }
    .nav-item:hover .nav-link,.nav-item:focus-within .nav-link { border-color:rgba(160,174,200,.11); }
    .dropdown-menu { margin-top:.7rem; padding:.45rem; border-color:rgba(160,174,200,.17); border-radius:13px; background:rgba(20,23,31,.98); box-shadow:0 20px 50px rgba(0,0,0,.42); }
    .dropdown-item { min-height:39px; border-radius:9px; font-size:.81rem; font-weight:550; }
    .dropdown-item.active { background:rgba(65,105,225,.15); color:#9db5ff; }
    .menu > .nav-mail-link { margin-left:.28rem; padding-left:.75rem; border-left-color:rgba(160,174,200,.14); }
    .menu > .nav-mail-link + .nav-gov { margin-left:.28rem; padding-left:.7rem; border-left:1px solid rgba(160,174,200,.14); }
    .nav-right { gap:.36rem; margin-left:.35rem; padding-left:.65rem; border-left-color:rgba(160,174,200,.14); }
    .access-toggle { min-height:36px; padding:.42rem .68rem; border-radius:10px; border-color:rgba(160,174,200,.17); background:rgba(255,255,255,.025); color:#d5dbea; font-weight:650; }
    .access-toggle:hover,.theme-switch:hover,.notif-btn:hover { border-color:rgba(133,162,255,.35); background:rgba(91,131,245,.09); }
    .theme-switch { width:38px; height:24px; }
    .notif-btn { width:36px; height:36px; border-radius:10px; }
    .profile-link { gap:.55rem; padding:.3rem .55rem; border:1px solid transparent; border-radius:10px; font-size:.8rem; font-weight:650; }
    .profile-link:hover { border-color:rgba(160,174,200,.12); background:rgba(255,255,255,.045); }
    .profile-avatar { width:27px; height:27px; background:linear-gradient(145deg,#668cff,#345bd1); box-shadow:0 3px 9px rgba(65,105,225,.3); }
    .btn-logout { width:40px; height:38px; justify-content:center; padding:0; border-radius:10px; border-color:rgba(160,174,200,.17); }
    .btn-register { padding:.62rem .95rem; border:1px solid rgba(133,162,255,.25); border-radius:10px; font-weight:750; box-shadow:0 5px 14px rgba(65,105,225,.2); }
    .btn-register:hover { box-shadow:0 8px 20px rgba(65,105,225,.28); transform:translateY(-1px); }
    .nav-right .auth-action { box-sizing:border-box; display:inline-flex; align-items:center; justify-content:center; width:96px; height:36px; padding:0 .65rem; border-radius:9px; font-size:.76rem; line-height:1; }
    .nav-right .btn-register.auth-action { box-shadow:0 3px 9px rgba(65,105,225,.18); }
    .nav-right .btn-register.auth-action:hover { box-shadow:0 5px 12px rgba(65,105,225,.24); transform:translateY(-1px); }
    body > nav :is(a,button,input):focus-visible { outline:3px solid rgba(133,162,255,.72); outline-offset:2px; }
    /* Liquid-glass finish for the shared portal header */
    body > nav { isolation:isolate; background:linear-gradient(180deg,rgba(23,26,34,.82),rgba(12,14,19,.78)); border-bottom-color:rgba(195,207,235,.14); box-shadow:inset 0 1px rgba(255,255,255,.055),0 12px 38px rgba(0,0,0,.28); backdrop-filter:blur(28px) saturate(170%); -webkit-backdrop-filter:blur(28px) saturate(170%); }
    body > nav::before { height:1px; background:linear-gradient(90deg,transparent 0%,rgba(83,119,235,.15) 10%,#6689ff 38%,#b5c5ff 54%,#5278ef 74%,transparent 100%); opacity:.85; }
    .logo-icon-wrap { border-color:rgba(153,177,255,.28); background:linear-gradient(145deg,rgba(47,62,94,.88),rgba(21,27,42,.86)); box-shadow:inset 0 1px rgba(255,255,255,.16),0 5px 16px rgba(0,0,0,.3),0 0 18px rgba(82,119,235,.08); }
    .nav-search input { border-color:rgba(185,198,225,.14); background:linear-gradient(145deg,rgba(255,255,255,.055),rgba(255,255,255,.022)); box-shadow:inset 0 1px rgba(255,255,255,.045); backdrop-filter:blur(12px); -webkit-backdrop-filter:blur(12px); }
    .menu { gap:.14rem; padding:.22rem; border:1px solid rgba(185,198,225,.105); border-radius:14px; background:linear-gradient(145deg,rgba(255,255,255,.045),rgba(255,255,255,.016)); box-shadow:inset 0 1px rgba(255,255,255,.055),0 5px 18px rgba(0,0,0,.12); backdrop-filter:blur(18px) saturate(140%); -webkit-backdrop-filter:blur(18px) saturate(140%); }
    .nav-link { border-radius:10px; }
    .nav-link.active { border-color:rgba(123,153,255,.27); background:linear-gradient(145deg,rgba(83,119,235,.22),rgba(65,105,225,.08)); box-shadow:inset 0 1px rgba(255,255,255,.08),0 3px 12px rgba(46,83,194,.08); }
    .nav-link.active::after { bottom:-5px; height:2px; box-shadow:0 0 10px rgba(110,146,255,.58); }
    .nav-right { padding:.22rem .3rem .22rem .6rem; border:1px solid rgba(185,198,225,.1); border-radius:13px; background:linear-gradient(145deg,rgba(255,255,255,.042),rgba(255,255,255,.014)); box-shadow:inset 0 1px rgba(255,255,255,.05); backdrop-filter:blur(18px) saturate(135%); -webkit-backdrop-filter:blur(18px) saturate(135%); }
    .nav-right .auth-action { border-color:rgba(185,198,225,.16); background:rgba(255,255,255,.035); box-shadow:inset 0 1px rgba(255,255,255,.045); }
    .nav-right .btn-register.auth-action { border-color:rgba(150,176,255,.4); background:linear-gradient(135deg,#5278ed,#355bd0 70%,#2d50bf); box-shadow:inset 0 1px rgba(255,255,255,.23),0 5px 16px rgba(49,83,191,.28); }
    .nav-right .btn-register.auth-action:hover { background:linear-gradient(135deg,#6387f5,#4168df 70%,#365bd0); box-shadow:inset 0 1px rgba(255,255,255,.28),0 7px 20px rgba(49,83,191,.34); }
    @media(max-width:1100px){.menu{border-radius:12px}.nav-right{padding:.16rem .24rem .16rem .45rem}}
    @media(max-width:620px){.menu{max-width:100%;overflow-x:auto;scrollbar-width:thin;scrollbar-color:rgba(130,151,204,.35) transparent}.menu::-webkit-scrollbar{height:3px}.menu::-webkit-scrollbar-thumb{border-radius:4px;background:rgba(130,151,204,.35)}}
    @media (min-width:1101px) and (max-width:1499px) {
        body > nav { gap:.35rem; padding-inline:12px; }
        .logo { font-size:.86rem; letter-spacing:.07em; }
        .nav-search { flex-basis:160px; max-width:160px; }
        .nav-link { padding-inline:.48rem; font-size:.75rem; }
        .nav-right { gap:.2rem; margin-left:.18rem; padding-left:.35rem; }
    }
    @media (max-width:1100px) {
        body > nav { gap:.5rem; padding:8px 14px; }
        .nav-search { order:0; flex:1 1 170px; max-width:280px; margin:.0rem .25rem; }
        .nav-right { order:1; margin-left:auto; }
        .menu { order:2; flex:0 0 100%; width:100%; gap:.25rem; padding:2px 0 3px; }
        .menu > .nav-mail-link,.menu > .nav-mail-link + .nav-gov { margin-left:.15rem; }
    }
    @media (max-width:620px) {
        .logo { font-size:.78rem; letter-spacing:.055em; gap:.45rem; }
        .logo-icon-wrap { width:32px; height:32px; }
        .nav-search { min-width:130px; }
        .nav-search input { height:36px; }
        .nav-link { min-height:36px; padding-inline:.55rem; font-size:.74rem; }
        .nav-link .nav-icon { width:16px; height:16px; }
        .nav-right { gap:.12rem; padding-left:.35rem; }
        .profile-link { padding-inline:.25rem; }
        .profile-link > span:last-child,.access-toggle-label { display:none; }
    }
    @media (prefers-reduced-motion:reduce) {
        body > nav *,body > nav *::before,body > nav *::after { scroll-behavior:auto!important; transition-duration:.01ms!important; animation-duration:.01ms!important; }
    }
</style>
<?= $extraHead ?>
</head>
<body>
<a class="access-skip-link" href="#main-content">Перейти до основного вмісту</a>

<nav>
    <!-- Логотип -->
    <a href="index.php" class="logo">
        <span class="logo-icon-wrap">
            <svg class="nav-icon" viewBox="0 0 24 24">
                <line x1="3" y1="22" x2="21" y2="22"/><line x1="6" y1="18" x2="6" y2="11"/><line x1="10" y1="18" x2="10" y2="11"/><line x1="14" y1="18" x2="14" y2="11"/><line x1="18" y1="18" x2="18" y2="11"/><polygon points="12 2 3 7 21 7"/>
            </svg>
        </span>
        GOVERNMENT
    </a>

    <!-- Пошук -->
    <form class="nav-search" action="search.php" method="GET" role="search">
        <svg class="nav-icon search-icon" viewBox="0 0 24 24"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/></svg>
        <input type="text" name="q" value="<?= htmlspecialchars($searchQ) ?>" placeholder="Пошук по порталу…" aria-label="Пошук">
    </form>

    <!-- Меню -->
    <div class="menu">
        <!-- Головна -->
        <a href="index.php" class="nav-link <?= $active === 'home' ? 'active' : '' ?>">
            <svg class="nav-icon" viewBox="0 0 24 24"><path d="M3 10.5 12 3l9 7.5"/><path d="M5 9.5V21h14V9.5"/><path d="M9 21v-6h6v6"/></svg>
            Головна
        </a>

        <!-- Довідник (Dropdown) -->
        <div class="nav-item">
            <button class="nav-link <?= in_array($active, ['decrees','laws','templates','document_verify','precedents','contract_registry']) ? 'active' : '' ?>">
                <svg class="nav-icon" viewBox="0 0 24 24"><path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"/></svg>
                Довідник
                <svg class="nav-icon dropdown-arrow" viewBox="0 0 24 24"><path d="m6 9 6 6 6-6"/></svg>
            </button>
            <div class="dropdown-menu">
                <a href="laws.php" class="dropdown-item <?= $active === 'laws' ? 'active' : '' ?>">
                    <svg class="nav-icon" viewBox="0 0 24 24"><path d="M12 7v14"/><path d="M3 18a1 1 0 0 1-1-1V4a1 1 0 0 1 1-1h5a4 4 0 0 1 4 4 4 4 0 0 1 4-4h5a1 1 0 0 1 1 1v13a1 1 0 0 1-1 1h-6a3 3 0 0 0-3 3 3 3 0 0 0-3-3z"/></svg>
                    Закони
                </a>
                <a href="decrees.php" class="dropdown-item <?= $active === 'decrees' ? 'active' : '' ?>">
                    <svg class="nav-icon" viewBox="0 0 24 24"><path d="M8 3h10a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H8"/><path d="M8 21H6a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h2"/><path d="M12 7h6M12 11h6M12 15h6"/></svg>
                    Постанови
                </a>
                <a href="precedents.php" class="dropdown-item <?= $active === 'precedents' ? 'active' : '' ?>">
                    <svg class="nav-icon" viewBox="0 0 24 24"><path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2Z"/><path d="M9 7h7M9 11h7M9 15h4"/></svg>
                    Судові прецеденти
                </a>
                <a href="contract_registry.php" class="dropdown-item <?= $active === 'contract_registry' ? 'active' : '' ?>">
                    <svg class="nav-icon" viewBox="0 0 24 24"><path d="M7 3.5h7l4 4V20a1.5 1.5 0 0 1-1.5 1.5h-9A1.5 1.5 0 0 1 6 20V5a1.5 1.5 0 0 1 1-1.5Z"/><path d="M14 3.8V8h4M9 12h6M9 16h6"/></svg>
                    Єдиний реєстр договорів
                </a>
                <a href="document_verify.php" class="dropdown-item <?= $active === 'document_verify' ? 'active' : '' ?>">
                    <svg class="nav-icon" viewBox="0 0 24 24"><path d="M12 3 4 6v6c0 5 3.4 8 8 9 4.6-1 8-4 8-9V6l-8-3Z"/><path d="m9 12 2 2 4-4"/></svg>
                    Перевірка документів
                </a>
                <a href="templates_admin.php" class="dropdown-item <?= $active === 'templates' ? 'active' : '' ?>">
                    <svg class="nav-icon" viewBox="0 0 24 24"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6"/><path d="M8 13h2"/><path d="M8 17h8"/></svg>
                    Офіційні форми
                </a>
            </div>
        </div>

        <!-- Робота (Dropdown) -->
        <?php if ($canViewCasesNav || $canWarrantsNav || $canJudgeCasesNav || isLoggedIn()): ?>
        <div class="nav-item">
            <button class="nav-link <?= in_array($active, ['cases','warrants','court_cases','court_docket','interagency','contracts']) ? 'active' : '' ?>">
                <svg class="nav-icon" viewBox="0 0 24 24"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6"/><path d="M9 15l2 2 4-4"/></svg>
                Робота
                <svg class="nav-icon dropdown-arrow" viewBox="0 0 24 24"><path d="m6 9 6 6 6-6"/></svg>
            </button>
            <div class="dropdown-menu">
                <?php if ($canViewCasesNav): ?>
                    <a href="cases.php" class="dropdown-item <?= $active === 'cases' ? 'active' : '' ?>">
                        <svg class="nav-icon" viewBox="0 0 24 24"><path d="M10.7 20H4a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h3.93a2 2 0 0 1 1.66.9l.82 1.2a2 2 0 0 0 1.66.9H20a2 2 0 0 1 2 2v4"/><circle cx="18" cy="18" r="3"/><path d="m22 22-1.9-1.9"/></svg>
                        Справи
                    </a>
                    <a href="interagency.php" class="dropdown-item <?= $active === 'interagency' ? 'active' : '' ?>">
                        <svg class="nav-icon" viewBox="0 0 24 24"><path d="M7 7h10M7 17h10"/><path d="m13 3 4 4-4 4M11 13l-4 4 4 4"/><circle cx="5" cy="7" r="2"/><circle cx="19" cy="17" r="2"/></svg>
                        Міжвідомча робота
                    </a>
                <?php endif; ?>
                <?php if ($canWarrantsNav): ?>
                    <a href="warrants.php" class="dropdown-item <?= $active === 'warrants' ? 'active' : '' ?>">
                        <svg class="nav-icon" viewBox="0 0 24 24"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6"/><path d="M12 9v4"/><path d="M12 17h.01"/></svg>
                        Ордери
                    </a>
                <?php endif; ?>
                <?php if ($canJudgeCasesNav): ?>
                    <a href="court_cases.php" class="dropdown-item <?= $active === 'court_cases' ? 'active' : '' ?>">
                        <svg class="nav-icon" viewBox="0 0 24 24"><path d="m16 16 3-8 3 8c-.87.65-1.92 1-3 1s-2.13-.35-3-1Z"/><path d="m2 16 3-8 3 8c-.87.65-1.92 1-3 1s-2.13-.35-3-1Z"/><path d="M7 21h10"/><path d="M12 3v18"/><path d="M3 7h2c2 0 5-1 7-2 2 1 5 2 7 2h2"/></svg>
                        Судові справи
                    </a>
                <?php endif; ?>
                <?php if (isLoggedIn()): ?>
                    <a href="court_docket.php" class="dropdown-item <?= $active === 'court_docket' ? 'active' : '' ?>">
                        <svg class="nav-icon" viewBox="0 0 24 24"><path d="M6 3h9l5 5v13H6a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2Z"/><path d="M14 3v6h6M8 13h8M8 17h8"/></svg>
                        Позови та провадження
                    </a>
                <?php endif; ?>
                <?php if ($canLegalContractsNav): ?>
                    <a href="contracts.php" class="dropdown-item <?= $active === 'contracts' ? 'active' : '' ?>">
                        <svg class="nav-icon" viewBox="0 0 24 24"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6M8 13h8M8 17h4"/><path d="m15 17 1.5 1.5L20 15"/></svg>
                        Договори
                    </a>
                <?php endif; ?>
            </div>
        </div>
        <?php endif; ?>

        <!-- Громадянам (Dropdown) -->
        <a href="prosecutor_complaints.php" class="nav-link <?= $active === 'prosecutor' ? 'active' : '' ?>" aria-label="Prosecutor portal">
            <svg class="nav-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3 4 6v5c0 5 3.4 8 8 10 4.6-2 8-5 8-10V6l-8-3Z"/><path d="M8 12h8M12 8v8"/></svg>
            &#1055;&#1088;&#1086;&#1082;&#1091;&#1088;&#1072;&#1090;&#1091;&#1088;&#1072;
        </a>

        <div class="nav-item">
            <button class="nav-link <?= in_array($active, ['petitions','officials','map','lawyers']) ? 'active' : '' ?>">
                <svg class="nav-icon" viewBox="0 0 24 24"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
                Громадянам
                <svg class="nav-icon dropdown-arrow" viewBox="0 0 24 24"><path d="m6 9 6 6 6-6"/></svg>
            </button>
            <div class="dropdown-menu">
                <a href="petitions.php" class="dropdown-item <?= $active === 'petitions' ? 'active' : '' ?>">
                    <svg class="nav-icon" viewBox="0 0 24 24"><path d="M3.85 8.62a4 4 0 0 1 4.78-4.77 4 4 0 0 1 6.74 0 4 4 0 0 1 4.78 4.78 4 4 0 0 1 0 6.74 4 4 0 0 1-4.77 4.78 4 4 0 0 1-6.75 0 4 4 0 0 1-4.78-4.77 4 4 0 0 1 0-6.76Z"/><path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
                    Звернення
                </a>
                <a href="officials.php" class="dropdown-item <?= $active === 'officials' ? 'active' : '' ?>">
                    <svg class="nav-icon" viewBox="0 0 24 24"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
                    Офіційні особи
                </a>
                <a href="lawyers.php" class="dropdown-item <?= $active === 'lawyers' ? 'active' : '' ?>">
                    <svg class="nav-icon" viewBox="0 0 24 24"><path d="m12 3 8 4-8 4-8-4 8-4Z"/><path d="M4 12v5l8 4 8-4v-5M20 7v7"/><path d="m9 15 3 2 3-2"/></svg>
                    Реєстр адвокатів
                </a>
            </div>
        </div>

        <!-- Адмін-панель -->
        <?php if (isLoggedIn()): ?>
            <a href="mail.php" class="nav-link nav-mail-link <?= $active === 'mail' ? 'active' : '' ?>">
                <svg class="nav-icon" viewBox="0 0 24 24"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 6 9-6"/></svg>
                Емейли
                <?php if ($unreadMailCount > 0): ?><span class="notif-badge" style="position:static; margin-left:.15rem; border-color:transparent;"><?= $unreadMailCount > 99 ? '99+' : $unreadMailCount ?></span><?php endif; ?>
            </a>
        <?php endif; ?>
        <?php if ($canAdminNav): ?>
            <a href="admin.php" class="nav-link nav-gov <?= ($active === 'admin' || strpos($active, 'admin_') === 0) ? 'active' : '' ?>">
                <svg class="nav-icon" viewBox="0 0 24 24"><rect x="3" y="3" width="7" height="9" rx="1"/><rect x="14" y="3" width="7" height="5" rx="1"/><rect x="14" y="12" width="7" height="9" rx="1"/><rect x="3" y="16" width="7" height="5" rx="1"/></svg>
                Адмін
            </a>
        <?php endif; ?>
    </div>

    <!-- Правий блок -->
    <div class="nav-right">
        <!-- Тема -->
        <button type="button" class="access-toggle" id="accessToggle" aria-haspopup="dialog" aria-controls="accessPanel" aria-expanded="false" title="Налаштування доступності">Aa <span class="access-toggle-label">Доступність</span></button>
        <button type="button" class="theme-switch" id="themeSwitch" role="switch" aria-checked="false" aria-label="Тема" title="Світла / темна тема">
            <span class="ts-knob">
                <svg class="nav-icon ts-sun" viewBox="0 0 24 24"><circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.93 4.93l1.41 1.41M17.66 17.66l1.41 1.41M2 12h2M20 12h2M4.93 19.07l1.41-1.41M17.66 6.34l1.41-1.41"/></svg>
                <svg class="nav-icon ts-moon" viewBox="0 0 24 24"><path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"/></svg>
            </span>
        </button>

        <?php if (isLoggedIn()): ?>
            <!-- Сповіщення -->
            <button type="button" class="notif-btn" id="notifBtn" aria-label="Сповіщення">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9"/>
                    <path d="M10.3 21a1.94 1.94 0 0 0 3.4 0"/>
                </svg>
                <?php if ($unreadNotifCount > 0): ?>
                    <span class="notif-badge" id="notifBadge"><?= $unreadNotifCount > 99 ? '99+' : $unreadNotifCount ?></span>
                <?php endif; ?>
            </button>

            <!-- Профіль -->
            <a href="profile.php" class="profile-link">
                <span class="profile-avatar"><?= mb_strtoupper(mb_substr($_SESSION['username'], 0, 1)) ?></span>
                <span><?= htmlspecialchars($_SESSION['username']) ?></span>
            </a>

            <!-- Вихід -->
            <a href="logout.php" class="btn-logout">
                <svg class="nav-icon" viewBox="0 0 24 24"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><path d="M16 17l5-5-5-5"/><path d="M21 12H9"/></svg>
            </a>
        <?php else: ?>
            <a href="auth.php?mode=login" class="btn-logout auth-action">Увійти</a>
            <a href="auth.php?mode=register" class="btn-register auth-action">Реєстрація</a>
        <?php endif; ?>
    </div>

    <?php if (isLoggedIn()): ?>
    <!-- Дропдаун сповіщень -->
    <div class="notif-dropdown" id="notifDropdown" style="position: absolute; top: 60px; right: 2rem; width: 340px; max-width: calc(100vw - 2rem); background: rgba(24,24,28,0.98); backdrop-filter: blur(20px); border: 1px solid rgba(255,255,255,0.08); border-radius: 12px; box-shadow: 0 20px 50px rgba(0,0,0,0.5); display: none; z-index: 1500; overflow: hidden;">
        <div class="notif-dropdown-head" style="display: flex; justify-content: space-between; align-items: center; padding: 0.8rem 1rem; border-bottom: 1px solid rgba(255,255,255,0.06); font-size: 0.85rem;">
            <strong style="color: #fff;">Сповіщення</strong>
            <a href="notifications.php" style="color: #8FA8F2; text-decoration: none; font-size: 0.8rem;">Всі →</a>
        </div>
        <div class="notif-dropdown-body" id="notifList" style="max-height: 360px; overflow-y: auto;">
            <div style="padding: 2rem 1rem; text-align: center; color: #6A6A72; font-size: 0.85rem;">Завантаження…</div>
        </div>
    </div>
    <?php endif; ?>
</nav>

<section class="access-panel" id="accessPanel" role="dialog" aria-modal="false" aria-labelledby="accessTitle" hidden>
    <div class="access-panel-head"><h2 id="accessTitle">Доступність</h2><button type="button" id="accessClose" aria-label="Закрити налаштування доступності">×</button></div>
    <div class="access-controls"><span>Розмір тексту</span><div class="access-button-row"><button type="button" id="textSmaller" aria-label="Зменшити текст">A−</button><output id="textScaleValue" aria-live="polite">100%</output><button type="button" id="textLarger" aria-label="Збільшити текст">A+</button></div></div>
    <button type="button" class="access-option" id="contrastToggle" aria-pressed="false">Підвищений контраст <span>Увімкнути</span></button>
    <button type="button" class="access-option" id="motionToggle" aria-pressed="false">Менше анімації <span>Вимкнути</span></button>
    <button type="button" class="access-reset" id="accessReset">Скинути налаштування</button>
</section>

<script>
(function(){
    var root=document.documentElement, panel=document.getElementById('accessPanel'), toggle=document.getElementById('accessToggle');
    if(!panel||!toggle)return;
    var state={scale:100,contrast:false,motion:false};
    try{var saved=JSON.parse(localStorage.getItem('accessibility')||'{}');state.scale=Math.max(90,Math.min(125,Number(saved.scale)||100));state.contrast=!!saved.contrast;state.motion=!!saved.motion;}catch(e){}
    function save(){try{localStorage.setItem('accessibility',JSON.stringify(state));}catch(e){}}
    function apply(){root.style.setProperty('--access-scale',(state.scale/100).toFixed(2));root.classList.toggle('access-high-contrast',state.contrast);root.classList.toggle('access-reduce-motion',state.motion);document.getElementById('textScaleValue').value=state.scale+'%';document.getElementById('contrastToggle').setAttribute('aria-pressed',String(state.contrast));document.querySelector('#contrastToggle span').textContent=state.contrast?'Увімкнено':'Увімкнути';document.getElementById('motionToggle').setAttribute('aria-pressed',String(state.motion));document.querySelector('#motionToggle span').textContent=state.motion?'Увімкнено':'Вимкнути';}
    function close(){panel.hidden=true;toggle.setAttribute('aria-expanded','false');toggle.focus();}
    apply();toggle.addEventListener('click',function(){panel.hidden=!panel.hidden;toggle.setAttribute('aria-expanded',String(!panel.hidden));if(!panel.hidden)document.getElementById('textSmaller').focus();});
    document.getElementById('accessClose').addEventListener('click',close);
    document.getElementById('textSmaller').addEventListener('click',function(){state.scale=Math.max(90,state.scale-5);apply();save();});
    document.getElementById('textLarger').addEventListener('click',function(){state.scale=Math.min(125,state.scale+5);apply();save();});
    document.getElementById('contrastToggle').addEventListener('click',function(){state.contrast=!state.contrast;apply();save();});
    document.getElementById('motionToggle').addEventListener('click',function(){state.motion=!state.motion;apply();save();});
    document.getElementById('accessReset').addEventListener('click',function(){state={scale:100,contrast:false,motion:false};apply();save();});
    document.addEventListener('keydown',function(e){if(e.key==='Escape'&&!panel.hidden)close();});
})();
</script>

<script>
/* Тема */
(function () {
    var root = document.documentElement;
    var btn  = document.getElementById('themeSwitch');
    if (btn) {
        var mq = window.matchMedia('(prefers-color-scheme: dark)');
        function current() { var t = root.getAttribute('data-theme'); return t ? t : (mq.matches ? 'dark' : 'light'); }
        function sync() { btn.setAttribute('aria-checked', current() === 'dark' ? 'true' : 'false'); }
        btn.addEventListener('click', function () {
            var next = current() === 'dark' ? 'light' : 'dark';
            root.setAttribute('data-theme', next);
            try { localStorage.setItem('theme', next); } catch (e) {}
            sync();
        });
        (mq.addEventListener ? mq.addEventListener('change', sync) : mq.addListener(sync));
        sync();
    }
})();
</script>

<?php if (isLoggedIn()): ?>
<script>
(function() {
    const btn = document.getElementById('notifBtn');
    const dropdown = document.getElementById('notifDropdown');
    const list = document.getElementById('notifList');
    const badge = document.getElementById('notifBadge');
    if (!btn || !dropdown) return;

    let loaded = false;

    btn.addEventListener('click', async function(e) {
        e.stopPropagation();
        dropdown.style.display = dropdown.style.display === 'block' ? 'none' : 'block';
        if (!loaded) { await loadList(); loaded = true; }
    });

    document.addEventListener('click', function(e) {
        if (!dropdown.contains(e.target) && !btn.contains(e.target)) {
            dropdown.style.display = 'none';
        }
    });

    async function loadList() {
        try {
            const res = await fetch('notifications_ajax.php?action=list');
            const data = await res.json();
            if (!data.success || !data.items.length) {
                list.innerHTML = '<div style="padding: 2rem 1rem; text-align: center; color: #6A6A72; font-size: 0.85rem;">Немає нових сповіщень</div>';
                return;
            }
            list.innerHTML = data.items.map(n => `
                <a href="${n.link || 'notifications.php'}" style="display: flex; gap: 0.7rem; align-items: flex-start; padding: 0.75rem 1rem; text-decoration: none; color: inherit; border-bottom: 1px solid rgba(255,255,255,0.03); transition: background 0.15s;" onmouseover="this.style.background='rgba(255,255,255,0.04)'" onmouseout="this.style.background='transparent'">
                    <div style="width: 30px; height: 30px; flex-shrink: 0; border-radius: 8px; background: rgba(65,105,225,0.15); color: #8FA8F2; display: flex; align-items: center; justify-content: center;">${n.icon}</div>
                    <div style="flex: 1; min-width: 0;">
                        <div style="font-size: 0.82rem; font-weight: 600; color: #ECEDF0; margin-bottom: 0.15rem;">${escapeHtml(n.title)}</div>
                        ${n.body ? `<div style="font-size: 0.75rem; color: #A0A2A8; line-height: 1.4; overflow: hidden; text-overflow: ellipsis; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical;">${escapeHtml(n.body)}</div>` : ''}
                        <div style="font-size: 0.68rem; color: #6A6A72; margin-top: 0.3rem; font-family: monospace;">${n.time}</div>
                    </div>
                </a>
            `).join('');
        } catch (err) {
            list.innerHTML = '<div style="padding: 2rem 1rem; text-align: center; color: #6A6A72; font-size: 0.85rem;">Помилка завантаження</div>';
        }
    }

    function escapeHtml(s) {
        const div = document.createElement('div');
        div.textContent = s;
        return div.innerHTML;
    }

    if (badge) {
        setInterval(async () => {
            try {
                const res = await fetch('notifications_ajax.php?action=unread');
                const data = await res.json();
                if (data.success) {
                    if (data.count > 0) {
                        badge.textContent = data.count > 99 ? '99+' : data.count;
                        badge.style.display = 'flex';
                    } else {
                        badge.style.display = 'none';
                    }
                }
            } catch (e) {}
        }, 60000);
    }
})();
</script>
<?php endif; ?>

