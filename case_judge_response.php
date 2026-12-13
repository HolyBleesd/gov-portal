<?php
header('Content-Type: text/html; charset=utf-8');
require 'db.php';
require_once __DIR__ . '/includes/court_docket.php';
require_once __DIR__ . '/includes/prosecutor_complaints.php';
require_once __DIR__ . '/includes/criminal_case_workflow.php';
ensureCriminalCaseWorkflowSchema($pdo);
ensureProsecutorComplaintSchema($pdo);

if (!isLoggedIn()) { header("Location: auth.php"); exit; }

$case_id = (int)($_GET['id'] ?? 0);
$type = $_GET['type'] ?? 'approve';

$stmt = $pdo->prepare("SELECT * FROM criminal_cases WHERE id = ?");
$stmt->execute([$case_id]);
$case = $stmt->fetch();
if ($case && (int)$case['author_id'] === (int)$_SESSION['user_id'] && !userIsCurrentCaseCustodian($pdo, $case, (int)$_SESSION['user_id'])) { http_response_code(403); court_render_access_page('Доступ до справи передано', 'Після прийняття справи іншою установою її автор не може виконувати дії у провадженні.', 403, 'cases.php', 'До реєстру справ'); }
if (!$case) die("Справу не знайдено.");

if (!isCourtJudge() && !isGovernor() && !can('can_judge_cases')) { court_render_access_page('Немає доступу до судового рішення', 'Цю форму можуть використовувати судді з дозволом на ухвалення рішень.', 403, 'court_cases.php', 'До судового реєстру'); }
if ($case['status'] !== 'court') {
    http_response_code(409);
    court_render_access_page('Справу не передано до суду', 'Рішення можна оформити лише після передачі справи до судового розгляду.', 409, 'case_view.php?id='.$case_id, 'До матеріалів справи');
}

/* ====== ПОПЕРЕДНІ ДАНІ ====== */
$title = '';
$body = '';
$new_status = $case['status'];
$make_precedent = 0;

if ($type === 'approve') {
    $title = "Постанова про схвалення матеріалів справи " . $case['case_number'];
    $body = "Розглянувши матеріали кримінальної справи " . $case['case_number'] . ", ухвалюю:\n\n1. Схвалити матеріали та висновки слідства.\n2. Ухвалити рішення відповідно до резолютивної частини цієї постанови.\n\nПідстава: [Вкажіть обставини та правові підстави]";
    $new_status = 'closed';
} elseif ($type === 'revision') {
    $title = "Про повернення справи на доопрацювання " . $case['case_number'];
    $body = "Розглянувши матеріали справи " . $case['case_number'] . ", ухвалюю:\n\n1. Повернути справу слідчому на доопрацювання.\n2. Вказати на наступні недоліки: [Введіть недоліки тут].\n3. Зобов'язати надати виправлені матеріали у встановлений термін.";
    $new_status = 'open';
} elseif ($type === 'reject') {
    $title = "Про відхилення справи " . $case['case_number'];
    $body = "Розглянувши матеріали справи " . $case['case_number'] . ", ухвалюю:\n\n1. Відхилити справу.\n2. Причина відхилення: [Введіть причину тут].\n3. Провадження закрити.";
    $new_status = 'closed';
}

/* ====== ОБРОБКА POST ====== */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && csrf_check($_POST['csrf'] ?? null)) {
    $final_title = trim($_POST['title'] ?? '');
    $final_body  = trim($_POST['body'] ?? '');
    $make_prec   = isset($_POST['make_precedent']) ? 1 : 0;
    $prec_articles = trim($_POST['prec_articles'] ?? '');
    $prec_verdict  = $_POST['prec_verdict'] ?? 'guilty';
    $prec_facts = trim($_POST['prec_facts'] ?? '');
    $prec_reasoning = trim($_POST['prec_reasoning'] ?? '');
    $prec_resolution = trim($_POST['prec_resolution'] ?? '');
    $prec_change = trim($_POST['prec_change'] ?? '');
    $prec_binding_rule = trim($_POST['prec_binding_rule'] ?? '');
    $formError = '';

    if ($make_prec) {
        preg_match_all('/^\s*\d+[.)]\s*\S+/m', $prec_resolution, $resolutionItems);
        if ($prec_facts === '' || $prec_reasoning === '' || $prec_change === '' || $prec_binding_rule === '') {
            $formError = 'Заповніть обставини справи, мотиви, зміну правового підходу та обов’язкове правило.';
        } elseif (count($resolutionItems[0]) < 3) {
            $formError = 'У резолютивній частині прецеденту мають бути щонайменше три окремі нумеровані пункти.';
        } elseif (mb_strlen($prec_binding_rule) > 500) {
            $formError = 'Обов’язкове правило має містити не більше 500 символів.';
        }
    }

    if ($formError === '') {
    $update = $pdo->prepare("UPDATE criminal_cases SET status = ? WHERE id = ? AND status = 'court'");
    $update->execute([$new_status, $case_id]);
    if ($update->rowCount() !== 1) {
        http_response_code(409);
        die('Справу вже закрито або її статус змінився. Оновіть сторінку.');
    }
    recordCriminalCaseDocument($pdo, $case_id, 'court_decision', $final_title, $final_body, (int)$_SESSION['user_id'], 'Сторони провадження', 'judge_decision', null);
    if (!empty($case['court_docket_id'])) {
        $petitionStatus = $type === 'revision' ? 'investigation' : ($type === 'reject' ? 'rejected' : 'decided');
        $pdo->prepare('UPDATE court_dockets SET status=? WHERE id=?')->execute([$petitionStatus, (int)$case['court_docket_id']]);
        court_log_event($pdo, (int)$case['court_docket_id'], (int)$_SESSION['user_id'], 'criminal_case_judgment', 'Судове рішення у пов’язаній кримінальній справі '.$case['case_number'].': '.$final_title, null);
        if (in_array($petitionStatus, ['decided', 'rejected'], true)) {
            $linkedDockets = $pdo->prepare('SELECT id FROM court_dockets WHERE id=? OR source_docket_id=?');
            $linkedDockets->execute([(int)$case['court_docket_id'], (int)$case['court_docket_id']]);
            $relatedDocketIds = array_values(array_unique(array_map('intval', $linkedDockets->fetchAll(PDO::FETCH_COLUMN))));
            if ($relatedDocketIds) {
                $marks = implode(',', array_fill(0, count($relatedDocketIds), '?'));
                $pdo->prepare("UPDATE prosecutor_complaints SET status='closed' WHERE status IN ('submitted','investigation') AND source_docket_id IN ($marks)")->execute($relatedDocketIds);
            }
        }
    }
    if (!empty($case['prosecutor_complaint_id']) && in_array($new_status, ['closed','rejected'], true)) {
        $pdo->prepare("UPDATE prosecutor_complaints SET status='closed' WHERE id=? AND status='investigation'")
            ->execute([(int)$case['prosecutor_complaint_id']]);
    }

    // Автоматичне створення прецеденту
    $newPrecId = null;
    if ($make_prec && $final_body !== '') {
        if (!in_array($prec_verdict, ['guilty','not_guilty','mixed'], true)) $prec_verdict = 'guilty';
        $precTitle = mb_substr($final_title, 0, 255);
        $summary = mb_substr($prec_binding_rule, 0, 500);
        $precedentText = "[[ВСТАНОВЛЕНІ ОБСТАВИНИ]]\n" . $prec_facts
            . "\n\n[[МОТИВУВАЛЬНА ЧАСТИНА]]\n" . $prec_reasoning
            . "\n\n[[РЕЗОЛЮТИВНА ЧАСТИНА · ТРИ ПУНКТИ]]\n" . $prec_resolution
            . "\n\n[[ЗМІНА / УТОЧНЕННЯ ПРАВОВОГО ПІДХОДУ]]\n" . $prec_change
            . "\n\n[[СУДОВИЙ АКТ У СПРАВІ]]\n" . $final_body;
        try {
            $pdo->prepare("INSERT INTO precedents (case_id, judge_id, title, articles, summary, full_text, verdict) VALUES (?,?,?,?,?,?,?)")
                ->execute([$case_id, $_SESSION['user_id'], $precTitle, $prec_articles, $summary, $precedentText, $prec_verdict]);
            $newPrecId = (int)$pdo->lastInsertId();
            log_activity($pdo, $_SESSION['user_id'], 'created', $newPrecId, 'Прецедент: ' . $precTitle, 'precedent');
        } catch (PDOException $e) {}
    }

    // Notify автору справи
    $linkedDocketId = (int)($case['court_docket_id'] ?? 0);
    $caseRecipients = [];
    if ($linkedDocketId > 0) {
        $parties = $pdo->prepare('SELECT plaintiff_id,defendant_id FROM court_dockets WHERE id=?');
        $parties->execute([$linkedDocketId]);
        $partyRow = $parties->fetch(PDO::FETCH_ASSOC) ?: [];
        $caseRecipients = array_values(array_unique(array_filter([(int)($partyRow['plaintiff_id'] ?? 0), (int)($partyRow['defendant_id'] ?? 0)], static fn(int $recipientId): bool => $recipientId > 0 && $recipientId !== (int)$_SESSION['user_id'])));
    } elseif (!empty($case['prosecutor_complaint_id'])) {
        $complaintOwner=$pdo->prepare('SELECT submitted_by FROM prosecutor_complaints WHERE id=? LIMIT 1');
        $complaintOwner->execute([(int)$case['prosecutor_complaint_id']]);
        $ownerId=(int)($complaintOwner->fetchColumn()?:0);
        $caseRecipients=$ownerId>0&&$ownerId!==(int)$_SESSION['user_id']?[$ownerId]:[];
    } elseif ((int)$case['author_id'] !== (int)$_SESSION['user_id']) {
        $caseRecipients = [(int)$case['author_id']];
    }
    $mirrorOrderId = 0;
    if ($linkedDocketId > 0) {
        $mirror = $pdo->prepare("SELECT id FROM court_orders WHERE docket_id=? AND order_type='case_record_mirror' AND title=? ORDER BY id DESC LIMIT 1");
        $mirror->execute([$linkedDocketId, $final_title]);
        $mirrorOrderId = (int)($mirror->fetchColumn() ?: 0);
    }
    foreach ($caseRecipients as $recipientId) {
        $decisionSubject = 'Рішення суду у справі ' . $case['case_number'];
        $decisionMail = 'Суд виніс рішення у кримінальній справі ' . $case['case_number'] . '.';
        if ($linkedDocketId > 0) {
            $decisionMail .= "\n\nМатеріали судової справи: court_docket.php?id=" . $linkedDocketId;
            if ($mirrorOrderId > 0) $decisionMail .= "\n\nПостанова суду: court_document.php?order=" . $mirrorOrderId;
        } else {
            $decisionMail .= "\n\nДокумент справи: case_view.php?id=" . $case_id . '#case-records';
            if (!empty($case['prosecutor_complaint_id'])) {
                $decisionMail .= "\n\nСкарга прокуратурі: prosecutor_complaints.php?id=" . (int)$case['prosecutor_complaint_id'];
            }
        }
        court_send_portal_mail($pdo, (int)$_SESSION['user_id'], (int)$recipientId, $decisionSubject, $decisionMail, $linkedDocketId);
    }

    // Notify іншим суддям про новий прецедент
    if ($newPrecId) {
        $judges = usersWithPermission($pdo, 'can_judge_cases');
        notifyMany($pdo, $judges, 'case_judge', 'Новий прецедент', $precTitle, 'precedent_view.php?id=' . $newPrecId);
    }

    header("Location: case_view.php?id=" . $case_id);
    exit;
    }
}

$stmt = $pdo->prepare("SELECT username, signature FROM users WHERE id = ?");
$stmt->execute([$_SESSION['user_id']]);
$currentUser = $stmt->fetch();
$kyivNow = new DateTimeImmutable('now', new DateTimeZone('Europe/Kyiv'));
$todayDate = $kyivNow->format('d.m.Y H:i');

$pageTitle = 'Рішення суду';
require 'includes/header.php';
?>

<link href="https://fonts.googleapis.com/css2?family=Playfair+Display:ital,wght@0,600;0,700;1,600&family=Lora:ital,wght@0,400;0,500;1,400&family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">

<style>
    body { background-color: #0b0e14; color: #e5e7eb; font-family: 'Inter', sans-serif; }
    .editor-page { display: grid; grid-template-columns: 450px 1fr; height: calc(100vh - 64px); overflow: hidden; }
    .editor-sidebar { background: #12141a; border-right: 1px solid #2a2d35; display: flex; flex-direction: column; overflow-y: auto; padding: 2rem; }
    .editor-header h1 { font-size: 1.6rem; color: #fff; margin: 0 0 0.5rem 0; font-weight: 700; }
    .editor-header p { color: #9ca3af; font-size: 0.95rem; margin-bottom: 2rem; }
    .form-card { background: #1a1d24; border: 1px solid #2a2d35; border-radius: 12px; padding: 1.5rem; margin-bottom: 1.5rem; }
    .form-group { margin-bottom: 1.2rem; }
    .form-group label { display: block; font-size: 0.85rem; color: #d1d5db; margin-bottom: 0.5rem; }
    .form-group input, .form-group textarea, .form-group select { width: 100%; background: #0f1115; border: 1px solid #2a2d35; color: #fff; padding: 0.9rem 1rem; border-radius: 8px; font-family: inherit; font-size: 0.95rem; transition: 0.2s; }
    .form-group input:focus, .form-group textarea:focus, .form-group select:focus { border-color: #3b82f6; outline: none; }
    .form-group textarea { resize: vertical; min-height: 250px; line-height: 1.6; }
    .editor-actions { display: flex; gap: 1rem; margin-top: 1rem; }
    .btn-cancel { flex: 1; padding: 0.9rem; border: 1px solid #4b5563; color: #d1d5db; border-radius: 8px; text-align: center; text-decoration: none; font-weight: 600; }
    .btn-submit { flex: 2; background: #3b82f6; border: none; color: #fff; padding: 0.9rem; border-radius: 8px; font-weight: 600; cursor: pointer; display: flex; align-items: center; justify-content: center; gap: 0.5rem; }
    .checkbox-row { display: flex; align-items: center; gap: 0.6rem; margin-bottom: 1rem; }
    .checkbox-row input[type=checkbox] { width: 18px; height: 18px; accent-color: #8b5cf6; }
    .checkbox-row label { margin: 0; font-size: 0.9rem; color: #d1d5db; cursor: pointer; }
    .prec-fields { background: rgba(139,92,246,0.08); border: 1px solid rgba(139,92,246,0.3); border-radius: 8px; padding: 1rem; margin-bottom: 1rem; display: none; }
    .prec-fields.active { display: block; }
    .prec-fields .prec-help { color:#b8bfd0;font-size:.8rem;line-height:1.55;margin:.2rem 0 1rem; }
    .prec-fields textarea { min-height:100px!important; }
    .prec-error { margin:0 0 1rem;padding:.8rem 1rem;border:1px solid rgba(248,113,113,.4);border-radius:8px;background:rgba(127,29,29,.2);color:#fecaca;font-size:.88rem; }

    .editor-preview-area { background: #0f1115; padding: 3rem; overflow-y: auto; display: flex; justify-content: center; align-items: flex-start; }
    .a4-sheet { width: 100%; max-width: 850px; background: #ffffff; color: #1a1a1a; padding: 80px 70px; box-shadow: 0 20px 50px rgba(0,0,0,0.5); border-radius: 2px; position: relative; display: flex; flex-direction: column; font-family: "Times New Roman", Times, serif; box-sizing: border-box; overflow: hidden; border: 1px solid #ddd; min-height: 1100px; }
    .doc-border { position: absolute; inset: 20px; border: 2px solid #333; pointer-events: none; }
    .doc-border::before { content: ''; position: absolute; inset: 4px; border: 1px solid #c5a059; }
    .doc-header { text-align: center; position: relative; z-index: 2; margin-bottom: 40px; }
    .doc-emblem { width: 90px; height: 90px; margin: 0 auto 15px; display: block; }
    .doc-dept { font-size: 22px; font-weight: 700; letter-spacing: 2px; color: #111; text-transform: uppercase; margin-bottom: 5px; }
    .doc-sub { font-size: 14px; letter-spacing: 3px; color: #555; text-transform: uppercase; }
    .doc-meta-row { display: flex; justify-content: space-between; font-size: 15px; color: #333; margin-bottom: 35px; font-weight: 700; border-bottom: 2px solid #ccc; padding-bottom: 15px; position: relative; z-index: 2; }
    .doc-type { text-align: center; font-size: 32px; font-weight: 700; text-transform: uppercase; color: #000; margin-bottom: 10px; letter-spacing: 2px; position: relative; z-index: 2; }
    .doc-title { text-align: center; font-size: 20px; font-weight: 700; color: #222; margin-bottom: 40px; line-height: 1.4; font-style: italic; position: relative; z-index: 2; }
    .doc-body { font-size: 18px; line-height: 1.7; color: #111; text-align: justify; white-space: pre-wrap; word-break: break-word; flex: 1; position: relative; z-index: 2; }
    .doc-footer { margin-top: 60px; display: flex; justify-content: space-between; align-items: flex-end; gap: 1rem; position: relative; z-index: 2; }
    .sign-block { font-size: 16px; color: #111; line-height: 1.5; font-weight: 700; }
    .sign-name { font-weight: 400; margin-top: 5px; font-size: 18px; }
    .sign-line { margin-top: 35px; border-bottom: 1px solid #333; width: 240px; position: relative; min-height: 60px; display: flex; align-items: flex-end; }
    .sign-img { max-height: 55px; max-width: 220px; object-fit: contain; position: absolute; bottom: 5px; left: 0; }
    .stamp { width: 160px; height: 160px; display: flex; align-items: center; justify-content: center; transform: rotate(-8deg); opacity: 0.9; }
    .stamp img { width: 100%; height: 100%; object-fit: contain; filter: grayscale(100%) contrast(120%); }
    /* Full-width preview of the signed court decision on formal A4 stationery. */
    .editor-preview-area{padding:24px clamp(12px,3vw,42px);background:#10141b}
    .editor-preview-area .a4-sheet{width:min(210mm,100%);min-height:297mm;height:auto;padding:20mm 21mm 19mm;overflow:visible;border:1px solid #d5cfbf;border-radius:2px;background:#fff;color:#111;box-shadow:0 20px 56px rgba(0,0,0,.32);font:15px/1.72 Georgia,'Times New Roman',serif}
    .editor-preview-area .a4-sheet *{color:#111}
    .editor-preview-area .doc-border{inset:8mm;border:1px solid #b7a16b}.editor-preview-area .doc-border::before{inset:5px;border-color:#e4dcc8}
    .editor-preview-area .doc-header{margin-bottom:20px;padding-bottom:15px;border-bottom:2px solid #ae9252}
    .editor-preview-area .doc-emblem{width:76px;height:76px;margin:0 auto 10px;padding:5px;border:1px solid #d8cfb9;border-radius:50%;background:#fff;box-sizing:border-box}
    .editor-preview-area .doc-dept{font:700 17px/1.35 Georgia,'Times New Roman',serif;letter-spacing:.13em;color:#182238}
    .editor-preview-area .doc-sub{margin-top:5px;font:10px/1.5 system-ui,sans-serif;letter-spacing:.2em;color:#444}
    .editor-preview-area .doc-meta-row{margin-bottom:24px;padding-bottom:10px;border-bottom:1px solid #c8b47e;font:700 11px/1.5 system-ui,sans-serif;color:#222}
    .editor-preview-area .doc-type{margin:4px 0 6px;font:700 26px/1.2 Georgia,'Times New Roman',serif;letter-spacing:.1em}
    .editor-preview-area .doc-title{margin:0 0 25px;font:italic 700 16px/1.45 Georgia,'Times New Roman',serif;color:#303030}
    .editor-preview-area .doc-body{font:15px/1.78 Georgia,'Times New Roman',serif;text-align:justify;overflow-wrap:anywhere}
    .editor-preview-area .doc-footer{margin-top:auto;padding-top:24px;border-top:1px solid #cfc8b8}
    .editor-preview-area .sign-block{font:12px/1.6 system-ui,sans-serif}.editor-preview-area .sign-name{font:700 14px/1.45 Georgia,'Times New Roman',serif}
    .editor-preview-area .stamp{width:112px;height:112px}.editor-preview-area .stamp img{filter:grayscale(100%) contrast(125%)}
    @media(max-width:700px){.editor-preview-area{padding:10px}.editor-preview-area .a4-sheet{width:100%;min-height:0;padding:15mm 12mm 14mm;font-size:14px}.editor-preview-area .doc-border{inset:5mm}.editor-preview-area .doc-dept{font-size:14px;letter-spacing:.09em}.editor-preview-area .doc-meta-row{font-size:10px;gap:12px}.editor-preview-area .doc-type{font-size:22px}.editor-preview-area .doc-body{font-size:14px}.editor-preview-area .stamp{width:84px;height:84px}}
    @media print{@page{size:A4 portrait;margin:0}.editor-preview-area{padding:0!important;background:#fff!important}.editor-preview-area .a4-sheet{width:210mm!important;max-width:210mm!important;min-height:297mm!important;margin:0!important;padding:20mm 21mm 19mm!important;box-sizing:border-box!important;overflow:visible!important;border:0!important;border-radius:0!important;box-shadow:none!important;background:#fff!important;color:#111!important;print-color-adjust:exact;-webkit-print-color-adjust:exact}.editor-preview-area .a4-sheet *{color:#111!important}}
</style>

<div class="editor-page">
    <div class="editor-sidebar">
        <div class="editor-header">
            <h1>Рішення суду</h1>
            <p>Відредагуйте текст постанови перед публікацією.</p>
        </div>

        <form method="post">
            <input type="hidden" name="csrf" value="<?= csrf_token() ?>">

            <div class="form-card">
                <div class="form-group">
                    <label>Заголовок постанови</label>
                    <input type="text" name="title" id="inp_title" value="<?= htmlspecialchars($title) ?>" required oninput="updatePreview()">
                </div>
                <div class="form-group">
                    <label>Текст постанови</label>
                    <textarea name="body" id="inp_body" required oninput="updatePreview()"><?= htmlspecialchars($body) ?></textarea>
                </div>
            </div>

            <div class="form-card">
                <div class="checkbox-row">
                    <input type="checkbox" id="make_prec" name="make_precedent" <?= !empty($make_prec) ? 'checked' : '' ?> onchange="syncPrecedentFields()">
                    <label for="make_prec">Зробити прецедентом</label>
                </div>
                <?php if (!empty($formError)): ?><div class="prec-error" role="alert"><?= htmlspecialchars($formError) ?></div><?php endif; ?>
                <div class="prec-fields <?= !empty($make_prec) ? 'active' : '' ?>" id="precFields">
                    <p class="prec-help">Повний судовий прецедент має містити факти справи, мотиви рішення, зміну правового підходу та правило для наступних подібних справ. У резолютивній частині вкажіть щонайменше три нумеровані пункти.</p>
                    <div class="form-group" style="margin-bottom:0.8rem;">
                        <label>Статті (для прецеденту)</label>
                        <input type="text" name="prec_articles" value="<?= htmlspecialchars($prec_articles ?? '') ?>" placeholder="Напр. 12.8, 14.2 КК">
                    </div>
                    <div class="form-group"><label for="prec_facts">Встановлені обставини справи</label><textarea id="prec_facts" name="prec_facts" data-prec-required="1" placeholder="Сторони, факти та обставини, важливі для правового висновку"><?= htmlspecialchars($prec_facts ?? '') ?></textarea></div>
                    <div class="form-group"><label for="prec_reasoning">Мотивувальна частина та правовий аналіз</label><textarea id="prec_reasoning" name="prec_reasoning" data-prec-required="1" placeholder="Норми, оцінка матеріалів і логіка, на якій ґрунтується рішення"><?= htmlspecialchars($prec_reasoning ?? '') ?></textarea></div>
                    <div class="form-group"><label for="prec_resolution">Резолютивна частина · мінімум 3 пункти</label><textarea id="prec_resolution" name="prec_resolution" data-prec-required="1" placeholder="1. Вирішити питання щодо сторін справи.&#10;2. Визначити порядок виконання рішення.&#10;3. Встановити наслідки та порядок застосування."><?= htmlspecialchars($prec_resolution ?? '') ?></textarea></div>
                    <div class="form-group"><label for="prec_change">Який правовий підхід змінюється або уточнюється</label><textarea id="prec_change" name="prec_change" data-prec-required="1" placeholder="Опишіть, яке попереднє тлумачення змінюється і з якої причини"><?= htmlspecialchars($prec_change ?? '') ?></textarea></div>
                    <div class="form-group"><label for="prec_binding_rule">Правило, обов’язкове для майбутніх подібних справ · до 500 символів</label><textarea id="prec_binding_rule" name="prec_binding_rule" maxlength="500" data-prec-required="1" placeholder="Сформулюйте коротке правове правило, яке суди мають застосовувати надалі"><?= htmlspecialchars($prec_binding_rule ?? '') ?></textarea></div>
                    <div class="form-group" style="margin-bottom:0;">
                        <label>Тип судового рішення</label>
                        <select name="prec_verdict">
                            <option value="guilty">Обвинувальний</option>
                            <option value="not_guilty">Виправдувальний</option>
                            <option value="mixed">Змішаний</option>
                        </select>
                    </div>
                </div>
            </div>

            <div class="editor-actions">
                <a href="case_view.php?id=<?= $case_id ?>" class="btn-cancel">Скасувати</a>
                <button type="submit" class="btn-submit">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 19l7-7 3 3-7 7-3-3z"/><path d="M18 13l-1.5-7.5L2 2l3.5 14.5L13 18l5-5z"/></svg>
                    Підписати та опублікувати
                </button>
            </div>
        </form>
    </div>

    <div class="editor-preview-area">
        <div class="a4-sheet">
            <div class="doc-border"></div>
            <div class="doc-header">
                <img src="<?= agency_meta('court')['seal'] ?>" class="doc-emblem" alt="Logo">
                <div class="doc-dept">JUDICIAL BRANCH OF SAN-ANDREAS</div>
                <div class="doc-sub">OFFICIAL COURT VERDICT & DECISION</div>
            </div>
            <div class="doc-meta-row">
                <span>РЕЄСТР № <?= htmlspecialchars($case['case_number']) ?></span>
                <span>ДАТА Й ЧАС: <?= htmlspecialchars($todayDate) ?> · КИЇВ</span>
            </div>
            <div class="doc-type">ПОСТАНОВА</div>
            <div class="doc-title" id="prev_title"><?= htmlspecialchars($title) ?></div>
            <div class="doc-body" id="prev_body"><?= nl2br(htmlspecialchars($body)) ?></div>
            <div class="doc-footer">
                <div class="sign-block">
                    <div>JUDICIAL BRANCH OF SAN-ANDREAS</div>
                    <div class="sign-name"><?= htmlspecialchars($currentUser['username']) ?></div>
                    <div class="sign-line">
                        <?php if (!empty($currentUser['signature'])): ?>
                            <img src="<?= htmlspecialchars($currentUser['signature']) ?>" class="sign-img" alt="Підпис">
                        <?php endif; ?>
                    </div>
                </div>
                <div class="stamp">
                    <img src="<?= agency_meta('court')['seal'] ?>" alt="Печатка">
                </div>
            </div>
        </div>
    </div>
</div>

<script>
function syncPrecedentFields(){
    const enabled=document.getElementById('make_prec').checked;
    document.getElementById('precFields').classList.toggle('active',enabled);
    document.querySelectorAll('[data-prec-required="1"]').forEach(function(field){field.required=enabled;});
}
syncPrecedentFields();
function updatePreview() {
    const title = document.getElementById('inp_title').value.trim();
    const body = document.getElementById('inp_body').value;
    document.getElementById('prev_title').textContent = title || '[ЗАГОЛОВОК]';
    const bodyEl = document.getElementById('prev_body');
    bodyEl.replaceChildren();
    if (!body.trim()) {
        const placeholder = document.createElement('span');
        placeholder.style.cssText = 'color:#888;font-style:italic';
        placeholder.textContent = 'Текст з\'явиться тут...';
        bodyEl.appendChild(placeholder);
    } else {
        body.split(/\n/).forEach((line, index) => {
            if (index) bodyEl.appendChild(document.createElement('br'));
            bodyEl.appendChild(document.createTextNode(line));
        });
    }
}
</script>

<?php require 'includes/footer.php'; ?>
</body>
</html>
