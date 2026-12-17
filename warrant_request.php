<?php
require 'db.php';
require_once __DIR__ . '/includes/court_docket.php';
require_once __DIR__ . '/includes/criminal_case_workflow.php';
ensureCriminalCaseWorkflowSchema($pdo);
if (!$pdo->query("SHOW COLUMNS FROM warrants LIKE 'review_route'")->fetch()) {
    $pdo->exec("ALTER TABLE warrants ADD COLUMN review_route VARCHAR(16) NOT NULL DEFAULT 'court'");
}


if (!isLoggedIn()) { header("Location: auth.php?mode=login"); exit; }

$canRequest = canPostDecree($pdo, 'prosecutor') || canPostDecree($pdo, 'fib') || canPostDecree($pdo, 'lspd') || canPostDecree($pdo, 'lscsd') || isGovernor();
if (!$canRequest) { court_render_access_page('Немає доступу до запиту на ордер', 'Вашій ролі не надано право створювати запити на ордери.', 403, 'index.php', 'На головну'); }

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && csrf_check($_POST['csrf'] ?? null)) {
    $case_id = !empty($_POST['case_id']) ? (int)$_POST['case_id'] : null;
    $type    = $_POST['type'] ?? 'search';
    $target  = trim($_POST['target_name'] ?? '');
    $reason  = trim($_POST['reason'] ?? '');
    $reviewRoute = (string)($_POST['review_route'] ?? 'court');

    if (!in_array($reviewRoute, ['court','prosecutor'], true)) {
        $error = 'Оберіть коректний орган розгляду запиту.';
    } elseif ($target === '' || $reason === '') {
        $error = 'Заповніть ціль та обґрунтування.';
    } elseif (!in_array($type, ['search','arrest','arrest_search','immunity'], true)) {
        $error = 'Некоректний тип ордера.';
    } else {
        if ($case_id) {
            $caseStmt = $pdo->prepare("SELECT id,case_number,author_id,status FROM criminal_cases WHERE id=? AND status!='closed'");
            $caseStmt->execute([$case_id]); $linkedCase = $caseStmt->fetch(PDO::FETCH_ASSOC);
            if (!$linkedCase || !userIsCurrentCaseCustodian($pdo, $linkedCase, (int)$_SESSION['user_id'])) {
                $error = 'Виконувати дії з матеріалами справи може лише її поточний відповідальний.';
            }
        }
        if ($error !== '') { /* keep the form open and show the authorization error */ } else {
        $pdo->prepare("INSERT INTO warrants (case_id, requested_by, target_name, type, reason, review_route) VALUES (?, ?, ?, ?, ?, ?)")
            ->execute([$case_id, $_SESSION['user_id'], $target, $type, $reason, $reviewRoute]);
        $newId = (int)$pdo->lastInsertId();
        if ($case_id) recordCriminalCaseDocument($pdo, $case_id, 'warrant_requested', 'Подано запит на ордер', 'Подано запит на ордер типу «' . $type . '» щодо ' . $target . '. Підстави: ' . $reason, (int)$_SESSION['user_id'], ($reviewRoute === 'prosecutor' ? 'Прокуратура' : 'Суд'), 'warrant', $newId);
        log_activity($pdo, $_SESSION['user_id'], 'created', $newId, 'Ордер #' . $newId, 'warrant');

        $recipients = $reviewRoute === 'prosecutor'
            ? usersWithPermission($pdo, 'can_create_cases')
            : usersWithPermission($pdo, 'can_judge_cases');
        notifyMany($pdo, $recipients, 'warrant_request', $reviewRoute === 'prosecutor' ? 'Новий запит на ордер для прокуратури' : 'Новий запит на судовий ордер', $target, 'warrant_view.php?id=' . $newId);

        header("Location: warrant_view.php?id=" . $newId); exit;
        }
    }
}

// Список доступних справ для прив'язки
$myCases = [];
try {
    $cStmt = $pdo->query("SELECT id, case_number, subject_name, author_id FROM criminal_cases WHERE status != 'closed' ORDER BY created_at DESC LIMIT 200");
    foreach ($cStmt->fetchAll(PDO::FETCH_ASSOC) as $candidate) if (userIsCurrentCaseCustodian($pdo, $candidate, (int)$_SESSION['user_id'])) $myCases[] = $candidate;
} catch (PDOException $e) {}

$pageTitle = 'Новий запит на ордер';
$active = 'warrants';
$governmentSeal = (string)(agency_meta('government')['seal'] ?? '');
require 'includes/header.php';
?>

<style>
    .wr-page { max-width: 700px; margin: 2.5rem auto; padding: 0 1.5rem; }
    .wr-card { background: var(--bg-card); border: 1px solid var(--border-light); border-radius: 14px; padding: 2rem; }
    .wr-card h1 { font-size: 1.5rem; margin: 0 0 0.5rem; }
    .wr-card p { color: var(--text-muted); margin: 0 0 1.5rem; font-size: 0.9rem; }
    .wr-field { margin-bottom: 1.2rem; }
    .wr-field label { display: block; font-size: 0.85rem; color: var(--text-secondary); margin-bottom: 0.4rem; font-weight: 500; }
    .wr-field input, .wr-field select, .wr-field textarea { width: 100%; padding: 0.8rem 1rem; background: var(--bg-input); border: 1px solid var(--border-default); border-radius: 8px; color: var(--text-main); font-family: inherit; font-size: 0.9rem; box-sizing: border-box; }
    .wr-field textarea { min-height: 120px; resize: vertical; }
    .wr-field input:focus, .wr-field select:focus, .wr-field textarea:focus { border-color: var(--accent-primary); outline: none; box-shadow: 0 0 0 3px var(--accent-ring); }
    .wr-error { background: rgba(239,68,68,0.1); border: 1px solid rgba(239,68,68,0.3); color: #ef4444; padding: 0.8rem 1rem; border-radius: 8px; margin-bottom: 1rem; font-size: 0.85rem; }
    .wr-actions { display: flex; gap: 0.6rem; justify-content: flex-end; margin-top: 1.5rem; }
    .wr-btn { padding: 0.7rem 1.3rem; border-radius: 8px; font-size: 0.9rem; font-weight: 500; cursor: pointer; border: 1px solid transparent; text-decoration: none; font-family: inherit; }
    .wr-btn.primary { background: #8b5cf6; color: #fff; }
    .wr-btn.primary:hover { background: #7c3aed; }
    .wr-btn.ghost { background: var(--bg-surface); color: var(--text-secondary); border-color: var(--border-default); }
    .wr-btn.ghost:hover { color: var(--text-main); text-decoration: none; }
    .wr-page{width:100%;max-width:none;margin:0;padding:clamp(14px,2vw,30px);box-sizing:border-box}.wr-card{max-width:none}
    .wr-workspace{display:grid;grid-template-columns:minmax(320px,.82fr) minmax(500px,1.18fr);gap:22px;align-items:start}
    .wr-live{position:sticky;top:84px;padding:18px;border:1px solid var(--border-light);border-radius:14px;background:var(--bg-card)}
    .wr-live-paper{min-height:760px;margin-top:12px;padding:40px clamp(22px,4vw,60px);background:#fffdf8;color:#161616;border:1px solid #d2cbbd;box-shadow:0 16px 40px #0004;font:15px/1.65 Georgia,serif}
    .wr-live-paper header{text-align:center;border-bottom:1px solid #b49b5c;padding-bottom:18px}.wr-live-paper img{width:70px;height:70px;object-fit:contain}.wr-live-paper h2{font:700 21px Georgia,serif;color:#111}.wr-live-paper h3{margin-top:32px;color:#333;font-size:13px;letter-spacing:.08em}.wr-live-paper p{color:#111!important;white-space:pre-wrap;overflow-wrap:anywhere}.wr-live-paper .wr-paper-meta{display:flex;justify-content:space-between;margin-top:32px;font:12px system-ui,sans-serif}

    .wr-live-paper{position:relative;overflow:hidden;border:1px solid #c7b98e;outline:1px solid #e6dcc0;outline-offset:-9px;background:radial-gradient(ellipse at 50% 0%,#fff 0%,#fffdf7 58%,#f6f0e2 100%);box-shadow:0 24px 60px #0007}
    .wr-live-paper:before,.wr-live-paper:after{content:"";position:absolute;pointer-events:none;inset:18px;border:1px solid rgba(164,132,63,.32);background-image:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='180' height='180' viewBox='0 0 180 180'%3E%3Cg fill='none' stroke='%23b69a59' stroke-opacity='.16' stroke-width='1'%3E%3Cpath d='M90 8c18 20 42 20 62 0-5 28 8 48 20 62-24 2-38 20-20 40-28-5-48 8-62 20-2-24-20-38-40-20 5-28-8-48-20-62 24-2 38-20 20-40 28 5 48-8 62-20Z'/%3E%3Ccircle cx='90' cy='90' r='46'/%3E%3Ccircle cx='90' cy='90' r='32'/%3E%3C/g%3E%3C/svg%3E");background-size:180px 180px}
    .wr-live-paper:after{inset:28px;border:1px solid rgba(164,132,63,.18);background:repeating-linear-gradient(135deg,transparent 0 18px,rgba(164,132,63,.025) 19px 20px)}
    .wr-live-paper>*{position:relative;z-index:1}
    .wr-live-paper header{padding:10px 0 22px}
    .wr-live-paper h2{font-size:25px;letter-spacing:.12em;text-align:center;border-bottom:1px solid #b69a59;padding-bottom:12px}
    .wr-live-paper h3{font-family:Inter,sans-serif;font-weight:700;letter-spacing:.12em;border-left:3px solid #b69a59;padding-left:10px}

    @media(max-width:980px){.wr-workspace{grid-template-columns:1fr}.wr-live{position:static}.wr-live-paper{min-height:600px}}
</style>

<main class="wr-page">
    <div class="wr-card">
        <h1>Запит на ордер</h1>
        <p>Оберіть орган, який безпосередньо розгляне запит: прокуратура або суд.</p>

        <?php if ($error): ?><div class="wr-error"><?= htmlspecialchars($error) ?></div><?php endif; ?>

        <div class="wr-workspace"><form method="POST" id="warrantComposeForm">
            <input type="hidden" name="csrf" value="<?= csrf_token() ?>">

            <div class="wr-field">
                <label>Прив'язати до справи (необов'язково)</label>
                <select name="case_id">
                    <option value="">— Без прив'язки —</option>
                    <?php foreach ($myCases as $c): ?>
                        <option value="<?= (int)$c['id'] ?>"><?= htmlspecialchars($c['case_number']) ?> — <?= htmlspecialchars($c['subject_name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="wr-field">
                <label>Орган розгляду запиту</label>
                <select name="review_route" id="wrReviewRoute" required>
                    <option value="court" selected>COURT OF SAN ANDREAS — Judicial Warrant Authorization</option>
                    <option value="prosecutor">OFFICE OF THE PROSECUTOR — Prosecutorial Warrant Authorization</option>
                </select>
                <small class="form-hint">Обраний орган отримає запит і ухвалить рішення. Другий етап погодження не створюється.</small>
            </div>

            <div class="wr-field">
                <label>Тип ордера</label>
                <select name="type" required>
                    <option value="search">Обшук</option>
                    <option value="arrest">Арешт</option>
                    <option value="arrest_search">Арешт + обшук</option>
                    <option value="immunity">Зняття імунітету</option>
                </select>
            </div>

            <div class="wr-field">
                <label>Ціль (ПІБ / адреса)</label>
                <input type="text" name="target_name" required placeholder="Введіть ім'я або адресу...">
            </div>

            <div class="wr-field">
                <label>Обґрунтування</label>
                <textarea name="reason" required placeholder="Опишіть підстави для ордера, посилання на докази, статті..."></textarea>
            </div>

            <div class="wr-actions">
                <a href="warrants.php" class="wr-btn ghost">Скасувати</a>
                <button type="submit" class="wr-btn primary">Подати запит</button>
            </div>
        </form><aside class="wr-live"><span>ПОПЕРЕДНІЙ ПЕРЕГЛЯД · А4</span><div class="wr-live-paper"><header><img src="<?= htmlspecialchars($governmentSeal, ENT_QUOTES, 'UTF-8') ?>" alt="Печатка уряду"><div data-wr-issuer>COURT OF SAN ANDREAS</div><small data-wr-subtitle>JUDICIAL WARRANT AUTHORIZATION</small></header><div class="wr-paper-meta"><b>РЕЄСТР № буде присвоєно після подання</b><time><?= htmlspecialchars((new DateTimeImmutable('now', new DateTimeZone('Europe/Kyiv')))->format('d.m.Y H:i')) ?></time></div><h2 data-wr-type>ЗАПИТ НА ОБШУК</h2><p><b>Ціль:</b> <span data-wr-target>Не вказано</span></p><h3>ОБҐРУНТУВАННЯ</h3><p data-wr-reason>Підстави та матеріали з’являться тут під час заповнення форми.</p><h3>ПІДПИС УПОВНОВАЖЕНОЇ ОСОБИ</h3><p><?= htmlspecialchars((string)($_SESSION['username'] ?? 'Уповноважена особа')) ?></p></div></aside></div>
    </div>
</main>

<script>
(()=>{const f=document.getElementById('warrantComposeForm');if(!f)return;const type=f.elements.type,target=f.elements.target_name,reason=f.elements.reason,route=f.elements.review_route;const labels={search:'ЗАПИТ НА ОБШУК',arrest:'ЗАПИТ НА АРЕШТ',arrest_search:'ЗАПИТ НА АРЕШТ І ОБШУК',immunity:'ЗАПИТ НА ЗНЯТТЯ НЕДОТОРКАННОСТІ'};const update=()=>{document.querySelector('[data-wr-type]').textContent=labels[type.value]||'ЗАПИТ НА ОРДЕР';const court=route.value==='court';document.querySelector('[data-wr-issuer]').textContent=court?'COURT OF SAN ANDREAS':'OFFICE OF THE PROSECUTOR';document.querySelector('[data-wr-subtitle]').textContent=court?'JUDICIAL WARRANT AUTHORIZATION':'PROSECUTORIAL WARRANT AUTHORIZATION';document.querySelector('[data-wr-target]').textContent=target.value||'Не вказано';document.querySelector('[data-wr-reason]').textContent=reason.value||'Підстави та матеріали з’являться тут під час заповнення форми.'};f.addEventListener('input',update);f.addEventListener('change',update);})();
</script>
<?php require 'includes/footer.php'; ?>
</body>
</html>
