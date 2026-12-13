<?php
require 'db.php';
require_once __DIR__ . '/includes/criminal_case_workflow.php';
ensureCriminalCaseWorkflowSchema($pdo);

$id = (int)($_GET['id'] ?? 0);
$stmt = $pdo->prepare("SELECT * FROM criminal_cases WHERE id = ?");
$stmt->execute([$id]);
$case = $stmt->fetch();

if (!$case) die("Справу не знайдено.");

$canManageThisCase = isLoggedIn() && userIsCurrentCaseCustodian($pdo, $case, (int)$_SESSION['user_id']);
if (!$canManageThisCase || $case['status'] !== 'open') {
    header("Location: case_view.php?id=" . $id); exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && csrf_check($_POST['csrf'] ?? null)) {
    $object_name   = trim($_POST['object_name']);
    $object_org    = trim($_POST['object_org']);
    $subject_name  = trim($_POST['subject_name']);
    $articles      = trim($_POST['articles']);
    $preamble      = trim($_POST['preamble']);
    $fabula        = trim($_POST['fabula']);
    $investigation = trim($_POST['investigation']);
    $motivation    = trim($_POST['motivation']);
    $request       = trim($_POST['request']);

    $classification = $_POST['classification'] ?? $case['classification'];
    if (!in_array($classification, ['public','internal','secret'], true)) {
        $classification = $case['classification'];
    }

    $changed = [];
    foreach (['object_name'=>'об’єкт','object_org'=>'організація','subject_name'=>'суб’єкт','articles'=>'статті','preamble'=>'вступ','fabula'=>'обставини','investigation'=>'хід розслідування','motivation'=>'обґрунтування','request'=>'вимоги','classification'=>'гриф доступу'] as $field=>$label) {
        $newValue = $$field;
        if ((string)($case[$field] ?? '') !== (string)$newValue) $changed[] = $label . ': «' . (string)($case[$field] ?? '') . '» → «' . (string)$newValue . '»';
    }
    $stmt = $pdo->prepare("UPDATE criminal_cases SET object_name=?, object_org=?, subject_name=?, articles=?, preamble=?, fabula=?, investigation=?, motivation=?, request=?, classification=? WHERE id=?");
    $stmt->execute([$object_name, $object_org, $subject_name, $articles, $preamble, $fabula, $investigation, $motivation, $request, $classification, $id]);
    if ($changed) recordCriminalCaseDocument($pdo, $id, 'case_edited', 'Постанова про внесення змін до матеріалів справи', "Відповідальний працівник оновив матеріали справи " . $case['case_number'] . ". Зміни: " . implode('; ', $changed), (int)$_SESSION['user_id']);
    log_activity($pdo, $_SESSION['user_id'], 'updated', $id, 'Справа ' . $case['case_number'], 'case');
    header("Location: case_view.php?id=" . $id); exit;
}

$authorSlug = agency_slug_for_user($pdo, (int)$case['author_id']);
$currentLogo = agency_meta($authorSlug)['seal'];

$stmt = $pdo->prepare("SELECT username, signature FROM users WHERE id = ?");
$stmt->execute([$case['author_id']]);
$author = $stmt->fetch();

$pageTitle = 'Редагування справи ' . $case['case_number'];
require 'includes/header.php';
?>

<link href="https://fonts.googleapis.com/css2?family=Playfair+Display:ital,wght@0,600;0,700;1,600&family=Lora:ital,wght@0,400;0,500;1,400&family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">

<style>
    body { background-color: #0b0e14; color: #e5e7eb; font-family: 'Inter', sans-serif; }
    .editor-page { display: grid; grid-template-columns: 480px 1fr; height: calc(100vh - 64px); overflow: hidden; }
    .editor-sidebar { background: #12141a; border-right: 1px solid #2a2d35; display: flex; flex-direction: column; overflow-y: auto; padding: 2rem; }
    .editor-header h1 { font-size: 1.6rem; color: #fff; margin: 0 0 0.5rem 0; font-weight: 700; }
    .editor-header p { color: #9ca3af; font-size: 0.95rem; margin-bottom: 2rem; }
    .form-card { background: #1a1d24; border: 1px solid #2a2d35; border-radius: 12px; padding: 1.5rem; margin-bottom: 1.5rem; }
    .form-card-title { font-size: 0.8rem; text-transform: uppercase; letter-spacing: 0.05em; color: #9ca3af; margin-bottom: 1rem; display: flex; align-items: center; gap: 0.5rem; font-weight: 700; }
    .form-group { margin-bottom: 1.2rem; }
    .form-group label { display: block; font-size: 0.85rem; color: #d1d5db; margin-bottom: 0.5rem; }
    .form-card-description { margin:-.5rem 0 1rem; color:#8f9bae; font-size:.76rem; line-height:1.5; }
    .form-hint { display:block; margin-top:.38rem; color:#8995a8; font-size:.7rem; line-height:1.45; }
    .form-group label .required-mark { color:#91aaff; }
    .form-group input, .form-group textarea, .form-group select { width: 100%; background: #0f1115; border: 1px solid #2a2d35; color: #fff; padding: 0.8rem 1rem; border-radius: 8px; font-family: inherit; transition: 0.2s; }
    .form-group input:focus, .form-group textarea:focus, .form-group select:focus { border-color: #3b82f6; outline: none; }
    .editor-actions { display: flex; gap: 1rem; margin-top: 1rem; }
    .btn-cancel { flex: 1; padding: 0.9rem; border: 1px solid #4b5563; color: #d1d5db; border-radius: 8px; text-align: center; text-decoration: none; font-weight: 600; }
    .btn-submit { flex: 2; background: #3b82f6; border: none; color: #fff; padding: 0.9rem; border-radius: 8px; font-weight: 600; cursor: pointer; }

    .editor-preview-area { background: #0f1115; padding: 3rem; overflow-y: auto; display: flex; justify-content: center; align-items: flex-start; }
    .a4-sheet { width: 100%; max-width: 850px; min-height: 1131px; background: #fff; color: #1a1a1a; padding: 60px; box-shadow: 0 25px 60px rgba(0,0,0,0.5); border-radius: 2px; position: relative; display: flex; flex-direction: column; font-family: 'Lora', serif; }

    .case-header { display: flex; justify-content: space-between; border-bottom: 3px double #1e3a8a; padding-bottom: 1.5rem; margin-bottom: 2rem; }
    .case-header img { width: 90px; height: 90px; object-fit: contain; }
    .case-header h2 { margin: 0; font-family: 'Playfair Display', serif; font-size: 1.3rem; color: #1e3a8a; text-transform: uppercase; }
    .case-header p { margin: 0; font-size: 0.85rem; color: #666; }
    .case-header .meta { text-align: right; font-size: 0.85rem; color: #333; }

    .case-block-title { background: #1e3a8a; color: #fff; padding: 0.5rem; text-align: center; text-transform: uppercase; letter-spacing: 2px; font-size: 0.85rem; font-weight: 700; margin-bottom: 0.5rem; }
    .case-text { padding: 1rem; border: 1px solid #ccc; background: #fafafa; font-size: 1rem; min-height: 80px; white-space: pre-wrap; margin-bottom: 1.5rem; }

    .case-subject-table { width: 100%; border-collapse: collapse; margin-bottom: 2rem; font-family: 'Inter', sans-serif; }
    .case-subject-table td { border: 1px solid #ccc; padding: 0.6rem 1rem; font-size: 0.9rem; }
    .case-subject-table td:first-child { background: #f0f0f0; font-weight: bold; width: 40%; }

    .case-footer { margin-top: auto; display: flex; justify-content: space-between; align-items: flex-end; padding-top: 2rem; border-top: 2px solid #1e3a8a; font-family: 'Inter', sans-serif; }
    .sign-block { font-size: 0.9rem; font-weight: bold; color: #000; }
    .sign-line { margin-top: 2rem; border-bottom: 1px solid #000; width: 220px; min-height: 50px; position: relative; }
    .sign-line img { position: absolute; bottom: 5px; max-height: 45px; }
    .stamp img { width: 140px; filter: grayscale(100%) contrast(120%); }
</style>

<div class="editor-page">
    <div class="editor-sidebar">
        <div class="editor-header">
            <h1>Редагування</h1>
            <p>Внесіть зміни у справу <?= htmlspecialchars($case['case_number']) ?>.</p>
        </div>

        <form method="post" autocomplete="off">
            <input type="hidden" name="csrf" value="<?= csrf_token() ?>">

            <div class="form-card">
                <div class="form-card-title">Гриф секретності</div>
                <div class="form-group">
                    <select name="classification">
                        <option value="public"   <?= $case['classification'] === 'public'   ? 'selected' : '' ?>>Публічний</option>
                        <option value="internal" <?= $case['classification'] === 'internal' ? 'selected' : '' ?>>ДСК</option>
                        <option value="secret"   <?= $case['classification'] === 'secret'   ? 'selected' : '' ?>>Таємно</option>
                    </select>
                </div>
            </div>

            <div class="form-card">
                <div class="form-card-title">Основні відомості</div>
                <p class="form-card-description">Уточніть об'єкт розслідування, фігуранта та правову кваліфікацію.</p>
                <div class="form-group"><label for="inp_object">Об'єкт розслідування <span class="required-mark">*</span></label><input type="text" name="object_name" id="inp_object" value="<?= htmlspecialchars($case['object_name']) ?>" required oninput="updatePreview()" aria-describedby="hint_object"><small class="form-hint" id="hint_object">Кого або чого стосується справа: людина, майно, організація чи подія.</small></div>
                <div class="form-group"><label for="inp_org">Пов'язане відомство або організація</label><input type="text" name="object_org" id="inp_org" value="<?= htmlspecialchars($case['object_org']) ?>" oninput="updatePreview()" placeholder="Наприклад: LSPD або назва установи" aria-describedby="hint_org"><small class="form-hint" id="hint_org">Необов'язкове поле. Залиште порожнім, якщо організація не стосується справи.</small></div>
                <div class="form-group"><label for="inp_subject">Фігурант справи <span class="required-mark">*</span></label><input type="text" name="subject_name" id="inp_subject" value="<?= htmlspecialchars($case['subject_name']) ?>" required oninput="updatePreview()" aria-describedby="hint_subject"><small class="form-hint" id="hint_subject">Особа, щодо якої відкрито або ведеться провадження.</small></div>
                <div class="form-group"><label for="inp_articles">Статті та правова кваліфікація <span class="required-mark">*</span></label><input type="text" name="articles" id="inp_articles" value="<?= htmlspecialchars($case['articles']) ?>" required oninput="updatePreview()" placeholder="Наприклад: ст. 12.8 КК" aria-describedby="hint_articles"><small class="form-hint" id="hint_articles">Зазначте статтю та кодекс. Кілька статей можна розділити комами.</small></div>
            </div>

            <div class="form-card">
                <div class="form-card-title">Опис і процесуальні дії</div>
                <p class="form-card-description">Викладіть підставу, факти, проведені заходи та наступний крок.</p>
                <div class="form-group"><label for="inp_preamble">Підстава для відкриття справи</label><textarea name="preamble" id="inp_preamble" rows="2" oninput="updatePreview()" placeholder="Звідки надійшла інформація та чому розпочато розгляд..." aria-describedby="hint_preamble"><?= htmlspecialchars($case['preamble']) ?></textarea><small class="form-hint" id="hint_preamble">Наприклад, рапорт, заява або матеріали перевірки.</small></div>
                <div class="form-group"><label for="inp_fabula">Обставини події</label><textarea name="fabula" id="inp_fabula" rows="3" oninput="updatePreview()" placeholder="Що сталося, де, коли та хто був присутній..." aria-describedby="hint_fabula"><?= htmlspecialchars($case['fabula']) ?></textarea><small class="form-hint" id="hint_fabula">Викладайте факти послідовно й без припущень.</small></div>
                <div class="form-group"><label for="inp_investigation">Проведені заходи та їхні результати</label><textarea name="investigation" id="inp_investigation" rows="3" oninput="updatePreview()" placeholder="Опитування, перевірки, огляди та отримані результати..." aria-describedby="hint_investigation"><?= htmlspecialchars($case['investigation']) ?></textarea><small class="form-hint" id="hint_investigation">Якщо заходи ще не проводилися, поле можна залишити порожнім.</small></div>
                <div class="form-group"><label for="inp_motivation">Обґрунтування</label><textarea name="motivation" id="inp_motivation" rows="2" oninput="updatePreview()" placeholder="Чим підтверджуються викладені обставини..." aria-describedby="hint_motivation"><?= htmlspecialchars($case['motivation']) ?></textarea><small class="form-hint" id="hint_motivation">Зв'яжіть факти та матеріали з указаною кваліфікацією.</small></div>
                <div class="form-group"><label for="inp_request">Потрібне рішення або наступний крок</label><textarea name="request" id="inp_request" rows="2" oninput="updatePreview()" placeholder="Наприклад: передати матеріали до прокуратури або направити справу до суду..." aria-describedby="hint_request"><?= htmlspecialchars($case['request']) ?></textarea><small class="form-hint" id="hint_request">Вкажіть, яку дію має виконати відповідальна посадова особа.</small></div>
            </div>

            <div class="editor-actions">
                <a href="case_view.php?id=<?= $id ?>" class="btn-cancel">Скасувати</a>
                <button type="submit" class="btn-submit">Зберегти зміни</button>
            </div>
        </form>
    </div>

    <div class="editor-preview-area">
        <div class="a4-sheet">
            <div class="case-header">
                <div style="display:flex; gap:1rem; align-items:center;">
                    <img src="<?= htmlspecialchars($currentLogo) ?>" alt="Logo">
                    <div><h2>Case Files DOJ</h2><p>San-Andreas State</p></div>
                </div>
                <div class="meta">
                    <div>Справа: <strong><?= htmlspecialchars($case['case_number']) ?></strong></div>
                </div>
            </div>

            <table class="case-subject-table">
                <tr><td>Об'єкт розслідування</td><td id="prev_object"><?= htmlspecialchars($case['object_name']) ?></td></tr>
                <tr><td>Відомство / організація</td><td id="prev_org"><?= htmlspecialchars($case['object_org']) ?></td></tr>
                <tr><td>Фігурант справи</td><td id="prev_subject"><?= htmlspecialchars($case['subject_name']) ?></td></tr>
                <tr><td>Правова кваліфікація</td><td id="prev_articles"><?= htmlspecialchars($case['articles']) ?></td></tr>
                <tr><td>Дата</td><td><?= date('d.m.Y', strtotime($case['created_at'])) ?></td></tr>
            </table>

            <div class="case-block-title">Підстава для відкриття справи</div><div class="case-text" id="prev_preamble"><?= nl2br(htmlspecialchars($case['preamble'])) ?></div>
            <div class="case-block-title">Обставини події</div><div class="case-text" id="prev_fabula"><?= nl2br(htmlspecialchars($case['fabula'])) ?></div>
            <div class="case-block-title">Проведені заходи та результати</div><div class="case-text" id="prev_investigation"><?= nl2br(htmlspecialchars($case['investigation'])) ?></div>
            <div class="case-block-title">Обґрунтування</div><div class="case-text" id="prev_motivation"><?= nl2br(htmlspecialchars($case['motivation'])) ?></div>
            <div class="case-block-title">Потрібне рішення / наступний крок</div><div class="case-text" id="prev_request"><?= nl2br(htmlspecialchars($case['request'])) ?></div>

            <div class="case-footer">
                <div class="sign-block">
                    <div>Слідчий</div>
                    <div style="margin-top: 0.3rem; font-weight: normal;"><?= htmlspecialchars($author['username']) ?></div>
                    <div class="sign-line"><?php if (!empty($author['signature'])): ?><img src="<?= htmlspecialchars($author['signature']) ?>" alt="Sign"><?php endif; ?></div>
                </div>
                <div class="stamp"><img src="<?= htmlspecialchars($currentLogo) ?>" alt="Stamp"></div>
            </div>
        </div>
    </div>
</div>

<script>
function updatePreview() {
    const map = {
        'prev_object': 'inp_object', 'prev_org': 'inp_org', 'prev_subject': 'inp_subject', 'prev_articles': 'inp_articles',
        'prev_preamble': 'inp_preamble', 'prev_fabula': 'inp_fabula', 'prev_investigation': 'inp_investigation',
        'prev_motivation': 'inp_motivation', 'prev_request': 'inp_request'
    };
    for (const [prevId, inpId] of Object.entries(map)) {
        const val = document.getElementById(inpId).value.trim();
        document.getElementById(prevId).textContent = val || '—';
    }
}
</script>
<?php require 'includes/footer.php'; ?>
</body>
</html>
