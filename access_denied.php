<?php
// Standalone by design: Apache can use this page even when another PHP route
// is blocked before its normal application bootstrap runs.
$requestedPath = (string)($_SERVER['REQUEST_URI'] ?? '');
$pathOnly = parse_url($requestedPath, PHP_URL_PATH);
$section = is_string($pathOnly) ? basename($pathOnly) : '';
$section = preg_replace('/[^a-zA-Z0-9._-]/', '', $section);
?>
<!doctype html>
<html lang="uk">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#0b0e14">
    <title>Доступ обмежено · GOVERNMENT</title>
    <style>
        :root{color-scheme:dark;font-family:Inter,"Segoe UI",Arial,sans-serif;background:#090b10;color:#edf1fa}
        *{box-sizing:border-box}body{min-height:100vh;margin:0;display:grid;place-items:center;padding:24px;background:radial-gradient(ellipse at 50% 30%,rgba(62,94,177,.2),transparent 42%),#090b10}
        .deny{position:relative;width:min(100%,560px);overflow:hidden;padding:clamp(28px,6vw,48px);border:1px solid #30394a;border-radius:22px;background:linear-gradient(145deg,rgba(27,34,48,.98),rgba(14,18,26,.99));box-shadow:0 28px 90px #0008,inset 0 1px #ffffff12;text-align:center}
        .deny:before,.deny:after{position:absolute;top:-150px;left:50%;width:320px;height:320px;border:1px solid #91aaff12;border-radius:50%;content:"";transform:translateX(-50%);pointer-events:none}.deny:after{width:390px;height:390px;top:-185px}
        .brand{position:relative;display:flex;align-items:center;justify-content:center;gap:10px;margin-bottom:32px;color:#f2f5fc;font-size:.86rem;font-weight:800;letter-spacing:.13em}.brand-mark{display:grid;width:38px;height:38px;place-items:center;border:1px solid #7693ed55;border-radius:12px;background:#4169e125;color:#9eb5ff}.brand svg{width:21px;height:21px;fill:none;stroke:currentColor;stroke-width:1.6;stroke-linecap:round;stroke-linejoin:round}
        .icon{position:relative;display:grid;width:66px;height:66px;margin:0 auto 20px;place-items:center;border:1px solid #7693ed55;border-radius:20px;background:linear-gradient(145deg,#4169e132,#26375c55);color:#a7bcff;box-shadow:0 10px 28px #0004}.icon svg{width:31px;height:31px;fill:none;stroke:currentColor;stroke-width:1.6;stroke-linecap:round;stroke-linejoin:round}
        .eyebrow{position:relative;color:#9db3f4;font-size:.66rem;font-weight:800;letter-spacing:.15em;text-transform:uppercase}h1{position:relative;margin:12px 0;color:#f1f3f8;font:700 clamp(1.7rem,5vw,2.25rem)/1.16 Georgia,"Times New Roman",serif;letter-spacing:-.025em}p{position:relative;max-width:410px;margin:0 auto;color:#aab5c8;font-size:.94rem;line-height:1.7}.ref{position:relative;margin-top:12px;color:#77849a;font-size:.75rem}
        .actions{position:relative;display:flex;justify-content:center;gap:10px;margin-top:28px}.button{display:inline-flex;min-height:44px;align-items:center;justify-content:center;padding:0 18px;border:1px solid #526fd1;border-radius:10px;background:linear-gradient(145deg,#5278ec,#3c60cf);box-shadow:0 8px 20px #3359c733;color:#fff;font-size:.84rem;font-weight:750;text-decoration:none;cursor:pointer;transition:transform .16s ease,filter .16s ease}.button:hover{transform:translateY(-1px);filter:brightness(1.08)}.button.secondary{border-color:#3a4659;background:#1a202a;box-shadow:none;color:#dce4f2}.button:focus-visible{outline:2px solid #a7bcff;outline-offset:3px}
        @media(max-width:480px){body{padding:14px}.deny{padding:27px 20px;border-radius:18px}.actions{flex-direction:column}.button{width:100%}}
        @media(prefers-reduced-motion:reduce){.button{transition:none}.button:hover{transform:none}}
    </style>
</head>
<body>
    <main class="deny">
        <div class="brand"><span class="brand-mark" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M3 20h18M5 17h14M7 17V8m5 9V8m5 9V8M4 7l8-4 8 4H4Z"/></svg></span>GOVERNMENT</div>
        <div class="icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M12 3 4.5 6v5c0 4.7 3.1 8 7.5 10 4.4-2 7.5-5.3 7.5-10V6L12 3Z"/><path d="M12 8v5m0 3h.01"/></svg></div>
        <span class="eyebrow">Захищений розділ порталу · 403</span>
        <h1>Доступ обмежено</h1>
        <p>Для перегляду цієї сторінки потрібні відповідні права. Якщо вважаєте, що це помилка, зверніться до адміністратора порталу.</p>
        <?php if ($section !== ''): ?><div class="ref">Запитаний розділ: <?= htmlspecialchars($section, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></div><?php endif; ?>
        <div class="actions"><a class="button" href="index.php">На головну</a><button class="button secondary" type="button" onclick="history.length>1?history.back():location.assign('index.php')">Повернутися</button></div>
    </main>
</body>
</html>
