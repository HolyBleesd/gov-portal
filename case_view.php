<?php
header('Content-Type: text/html; charset=utf-8');
require 'db.php';
require_once __DIR__ . '/includes/court_docket.php';
require_once __DIR__ . '/includes/portal_workflows.php';
require_once __DIR__ . '/includes/criminal_case_workflow.php';
ensureCriminalCaseWorkflowSchema($pdo);
require_once __DIR__ . '/includes/prosecutor_complaints.php';
ensureProsecutorComplaintSchema($pdo);
require_once __DIR__ . '/includes/decree_case_links.php';
 $decreeCaseLinkSchemaReady=ensureDecreeCaseLinkSchema($pdo);
require_once __DIR__ . '/includes/case_attorney_requests.php';
ensureCaseAttorneyRequestSchema($pdo);

$id = (int)($_GET['id'] ?? 0);
$stmt = $pdo->prepare("SELECT c.*, u.username, u.signature FROM criminal_cases c JOIN users u ON c.author_id = u.id WHERE c.id = ?");
$stmt->execute([$id]);
$case = $stmt->fetch();

if (!$case) die("Справу не знайдено.");

/* ====== ПРАВА ====== */
$isCreator = isLoggedIn() && (int)$_SESSION['user_id'] === (int)$case['author_id'];
$isTransferredAssignee = isLoggedIn() && userHasAssignedCaseTransfer($pdo, $id, (int)$_SESSION['user_id']);
$activeCaseTransfer = currentCaseTransfer($pdo, $id);
$currentCustodianName = $activeCaseTransfer ? (string)($activeCaseTransfer['assignee_name'] ?: 'Не призначено') : (string)$case['username'];
$isCaseCustodian = isLoggedIn() && userIsCurrentCaseCustodian($pdo, $case, (int)$_SESSION['user_id']);
$isFormerCreator = $isCreator && !$isCaseCustodian;
$isAuthor = $isCreator; // retained for read access to the case record
$isGov    = isGovernor();
$isJudge  = isCourtJudge();
$isPros   = canPostDecree($pdo, 'prosecutor');
$isLicensedCaseAttorney = isLoggedIn() && function_exists('court_active_attorney') && (bool)court_active_attorney($pdo, (int)$_SESSION['user_id']);
$hasCaseAttorneyAccess = $isLicensedCaseAttorney && userHasAcceptedCaseAttorneyRequest($pdo, $id, (int)($_SESSION['user_id'] ?? 0));
$isAuthorizedCaseHandler = isLoggedIn() && canManageCaseTransfers($pdo, agency_slug_for_user($pdo, (int)$_SESSION['user_id']));
$canRead  = canViewCases() || $isAuthor || $isJudge || $isPros || $isGov || $isTransferredAssignee || $hasCaseAttorneyAccess;
$caseReadOnly = $case['status'] === 'closed';

if (!$canRead) {
    $accessBackUrl = !empty($case['court_docket_id'])
        ? 'court_docket.php?id=' . (int)$case['court_docket_id']
        : (!empty($case['prosecutor_complaint_id']) ? 'prosecutor_complaints.php?id=' . (int)$case['prosecutor_complaint_id'] : 'cases.php');
    court_render_access_page('Немає доступу до справи', 'Ця кримінальна справа доступна лише автору, відповідальному працівнику, суду, прокуратурі та користувачам, яким передали доступ. Поверніться до пов’язаної заяви або зверніться до відповідального працівника.', 403, $accessBackUrl, 'Повернутися до пов’язаної заяви');
}
$linkedPetition = null;
$linkedProsecutorComplaint = null;
if (!empty($case['court_docket_id'])) {
    $petitionStmt = $pdo->prepare('SELECT id,docket_no,title,court_level FROM court_dockets WHERE id=? LIMIT 1');
    $petitionStmt->execute([(int)$case['court_docket_id']]);
    $linkedPetition = $petitionStmt->fetch(PDO::FETCH_ASSOC) ?: null;
}
if (!empty($case['prosecutor_complaint_id'])) {
    $complaintStmt=$pdo->prepare('SELECT id,complaint_no,title FROM prosecutor_complaints WHERE id=? LIMIT 1');
    $complaintStmt->execute([(int)$case['prosecutor_complaint_id']]);
    $linkedProsecutorComplaint=$complaintStmt->fetch(PDO::FETCH_ASSOC)?:null;
}
$linkedDecrees=[];if($decreeCaseLinkSchemaReady){try{$linkedStmt=$pdo->prepare('SELECT d.*,u.username FROM decrees d JOIN users u ON u.id=d.author_id WHERE d.criminal_case_id=? ORDER BY d.created_at DESC');$linkedStmt->execute([$id]);foreach($linkedStmt->fetchAll() as $linkedDoc){if(canViewDecreeClassification((string)$linkedDoc['classification'],(string)$linkedDoc['agency_slug']))$linkedDecrees[]=$linkedDoc;}}catch(Throwable $e){error_log('Criminal case linked decrees unavailable: '.$e->getMessage());}}

/* ====== ГРИФ ====== */
$classification = $case['classification'] ?? 'public';
$hasHighAccess  = $isGov || $isJudge || $isPros || $isCaseCustodian || $hasCaseAttorneyAccess;
$interagencyAgency = agency_slug_for_user($pdo, (int)($_SESSION['user_id'] ?? 0));
ensureCaseTransferPermissionColumn($pdo);
$canManageInteragency = isLoggedIn() && canManageCaseTransfers($pdo, $interagencyAgency);

$canView = true; $watermarkText = ''; $blurClass = '';
if ($classification === 'secret' && !$hasHighAccess) {
    $canView = false; $blurClass = 'blurred-content'; $watermarkText = 'ТАЄМНО';
} elseif ($classification === 'internal' && !$hasHighAccess) {
    $canView = false; $blurClass = 'blurred-content'; $watermarkText = 'ДСК';
} else {
    if ($classification === 'secret')   $watermarkText = 'ТАЄМНО';
    if ($classification === 'internal') $watermarkText = 'ДСК';
}

/* ====== ДІЇ (POST) ====== */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && csrf_check($_POST['csrf'] ?? null)) {
    $action = $_POST['action'] ?? '';

    if ($action === 'send_to_court' && !$isFormerCreator && canSendCasesToCourt() && $canView && $case['status'] === 'open') {
        $pdo->prepare("UPDATE criminal_cases SET status = 'court' WHERE id = ?")->execute([$id]);
        log_activity($pdo, $_SESSION['user_id'], 'updated', $id, 'Справа ' . $case['case_number'], 'case');

        recordCriminalCaseDocument($pdo, $id, 'sent_to_court', 'Передання справи до суду', 'Матеріали справи передано до суду для розгляду та ухвалення рішення.', (int)$_SESSION['user_id'], 'Суд');
        if (!empty($case['court_docket_id'])) {
            $pdo->prepare("UPDATE court_dockets SET status='awaiting_judge' WHERE id=?")->execute([(int)$case['court_docket_id']]);
            court_log_event($pdo, (int)$case['court_docket_id'], (int)$_SESSION['user_id'], 'criminal_case_sent_to_court', 'Кримінальну справу '.$case['case_number'].' передано судді.', null);
        }
        $judges = array_values(array_unique(array_merge(usersWithPermission($pdo, 'can_judge_cases'), usersWithPermission($pdo, 'can_receive_court_cases'))));
        notifyMany($pdo, $judges, 'case_judge', 'Нова справа в суді', $case['case_number'], 'court_cases.php');

        header("Location: case_view.php?id=" . $id); exit;
    }

    if ($action === 'send_message' && !$isFormerCreator && !$caseReadOnly && $canView && ($isGov || $isJudge || $isPros || $isCaseCustodian)) {
        $msg = trim($_POST['message'] ?? '');
        $msg_status = $_POST['msg_status'] ?? 'normal';
        if (!in_array($msg_status, ['normal', 'question', 'resolved'], true)) $msg_status = 'normal';
        
        $file_path = null;
        if (isset($_FILES['chat_file']) && $_FILES['chat_file']['error'] === UPLOAD_ERR_OK) {
            try { $file_path = security_store_upload($_FILES['chat_file'], ['pdf','doc','docx','jpg','jpeg','png'], 10 * 1024 * 1024, 'cases'); }
            catch (RuntimeException $e) { $_SESSION['flash_msg'] = ['type'=>'error','text'=>$e->getMessage()]; }
        }

        if ($msg !== '' || $file_path) {
            $pdo->prepare("INSERT INTO case_messages (case_id, user_id, message, is_decree, file_path, status) VALUES (?,?,?,0,?,?)")
                ->execute([$id, $_SESSION['user_id'], $msg ?: 'Прикріплено файл', $file_path, $msg_status]);

            if ($_SESSION['user_id'] != $case['author_id']) {
                notify($pdo, (int)$case['author_id'], 'case_message', 'Нове повідомлення у справі', $case['case_number'], 'case_view.php?id=' . $id);
            }
            header("Location: case_view.php?id=" . $id); exit;
        }
    }

    if ($action === 'request_warrant' && !$isFormerCreator && !$caseReadOnly && $canView && ($isPros || $isGov || $isCaseCustodian)) {
        $wType   = $_POST['warrant_type'] ?? 'search';
        $wTarget = trim($_POST['warrant_target'] ?? '');
        $wReason = trim($_POST['warrant_reason'] ?? '');
        if ($wTarget !== '' && $wReason !== '' && in_array($wType, ['search','arrest','arrest_search','immunity'], true)) {
            $pdo->prepare("INSERT INTO warrants (case_id, requested_by, target_name, type, reason) VALUES (?, ?, ?, ?, ?)")
                ->execute([$id, $_SESSION['user_id'], $wTarget, $wType, $wReason]);
            $newWId = (int)$pdo->lastInsertId();
            recordCriminalCaseDocument($pdo, $id, 'warrant_requested', 'Подано запит на ордер', 'Подано запит на ордер типу «' . $wType . '» щодо ' . $wTarget . '. Підстави: ' . $wReason, (int)$_SESSION['user_id'], 'Прокуратура / суд', 'warrant', $newWId);
            log_activity($pdo, $_SESSION['user_id'], 'created', $newWId, 'Ордер #' . $newWId, 'warrant');

            $prosecutors = usersWithPermission($pdo, 'can_create_cases');
            notifyMany($pdo, $prosecutors, 'warrant_request', 'Запит на ордер', $wTarget, 'warrant_view.php?id=' . $newWId);
        }
        header("Location: case_view.php?id=" . $id); exit;
    }

    if ($action === 'create_case_attorney_request') {
        try {
            $attorneyId=(int)($_POST['attorney_id']??0);
            $requestType=(string)($_POST['request_type']??'');
            $requestNote=trim((string)($_POST['request_note']??''));
            $canRequestAttorney=(!$isFormerCreator&&!$caseReadOnly&&$canView&&($isPros||$isJudge||$isGov||$isCaseCustodian||$isAuthorizedCaseHandler));
            if(!$canRequestAttorney)throw new RuntimeException('У вас немає права запрошувати адвоката до цієї справи.');
            if(!in_array($requestType,['access','representation'],true))throw new RuntimeException('Оберіть тип запиту.');
            if(mb_strlen($requestNote)>2000)throw new RuntimeException('Пояснення задовге.');
            $attorney=court_active_attorney($pdo,$attorneyId);
            if(!$attorney)throw new RuntimeException('Адвоката з чинною ліцензією не знайдено.');
            $existing=$pdo->prepare("SELECT id FROM criminal_case_attorney_requests WHERE case_id=? AND attorney_id=? AND request_type=? AND status IN ('pending','accepted') LIMIT 1");
            $existing->execute([$id,$attorneyId,$requestType]);
            if($existing->fetchColumn())throw new RuntimeException('Такий запит уже очікує відповіді або підтверджений.');
            $pdo->beginTransaction();
            $pdo->prepare("INSERT INTO criminal_case_attorney_requests(case_id,requester_id,attorney_id,request_type,request_note) VALUES(?,?,?,?,?)")
                ->execute([$id,(int)$_SESSION['user_id'],$attorneyId,$requestType,$requestNote?:null]);
            $requestId=(int)$pdo->lastInsertId();
            $requestLabel=$requestType==='access'?'доступ до матеріалів справи':'представництво сторони у справі';
            recordCriminalCaseDocument($pdo,$id,'attorney_request_created','Запит адвокату: '.$requestLabel,'До адвоката '.($attorney['full_name']??'') .' надіслано запит на '.$requestLabel.'. '.($requestNote?:'Додаткове пояснення не надано.'),(int)$_SESSION['user_id'],$attorney['full_name']??'Адвокат','attorney_request',$requestId);
            $pdo->commit();
            try { notify($pdo,$attorneyId,'case_attorney_request','Запит у кримінальній справі','Вам надійшов запит: '.$requestLabel.'. Справа '.$case['case_number'].'.','attorney_case_request.php?id='.$requestId); }
            catch(Throwable $notifyError) { error_log('Attorney case request notification failed: '.$notifyError->getMessage()); }
            $_SESSION['flash_msg']=['type'=>'success','text'=>'Запит адвокату надіслано. Відповідь з’явиться в картці справи.'];
        } catch(Throwable $e) { if($pdo->inTransaction())$pdo->rollBack(); $_SESSION['flash_msg']=['type'=>'error','text'=>$e->getMessage()]; }
        header('Location: case_view.php?id='.$id.'#case-attorney-requests');exit;
    }
}

$canEdit = $isCaseCustodian && $case['status'] === 'open';
$caseDocuments = [];
try {
    ensureCriminalCaseWorkflowSchema($pdo);
    $docStmt = $pdo->prepare('SELECT d.*,u.signature AS actor_signature FROM criminal_case_documents d LEFT JOIN users u ON u.id=d.actor_id WHERE d.case_id=? ORDER BY d.created_at DESC,d.id DESC');
    $docStmt->execute([$id]);
    $caseDocuments = $docStmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) { error_log('Case document register unavailable: ' . $e->getMessage()); }
$caseAttorneyRequests=[];$caseAttorneyOptions=[];
try {
    $requestStmt=$pdo->prepare('SELECT r.*,requester.username AS requester_name,attorney.username AS attorney_username,ar.full_name AS attorney_name FROM criminal_case_attorney_requests r JOIN users requester ON requester.id=r.requester_id JOIN users attorney ON attorney.id=r.attorney_id LEFT JOIN attorney_registry ar ON ar.user_id=r.attorney_id AND ar.status=\'active\' WHERE r.case_id=? ORDER BY r.created_at DESC,r.id DESC');
    $requestStmt->execute([$id]);$caseAttorneyRequests=$requestStmt->fetchAll(PDO::FETCH_ASSOC);
    if(!$isFormerCreator&& !$caseReadOnly&&($isPros||$isJudge||$isGov||$isCaseCustodian||$isAuthorizedCaseHandler)){
        $options=$pdo->query("SELECT ar.user_id,ar.full_name,ar.license_no FROM attorney_registry ar WHERE ar.status='active' AND (ar.approval_until IS NULL OR ar.approval_until>=CURDATE()) ORDER BY ar.full_name");
        $caseAttorneyOptions=$options->fetchAll(PDO::FETCH_ASSOC);
    }
} catch(Throwable $e) { error_log('Case attorney request list unavailable: '.$e->getMessage()); }

/* ====== ПОВ'ЯЗАНІ ОРДЕРИ ====== */
$linkedWarrants = [];
try {
    $wStmt = $pdo->prepare("SELECT w.*, u1.username AS req_name, u2.username AS judge_name FROM warrants w
        LEFT JOIN users u1 ON w.requested_by = u1.id
        LEFT JOIN users u2 ON w.judge_id = u2.id
        WHERE w.case_id = ? ORDER BY w.created_at DESC");
    $wStmt->execute([$id]);
    $linkedWarrants = $wStmt->fetchAll();
} catch (PDOException $e) {}

/* ====== ПОВ'ЯЗАНІ ПРЕЦЕДЕНТИ ====== */
$citedPrecedents = [];
try {
    $pStmt = $pdo->prepare("SELECT p.*, pc.created_at AS cited_at FROM precedent_citations pc JOIN precedents p ON pc.precedent_id = p.id WHERE pc.case_id = ?");
    $pStmt->execute([$id]);
    $citedPrecedents = $pStmt->fetchAll();
} catch (PDOException $e) {}

/* ====== ПЕЧАТКА ====== */
$authorSlug  = agency_slug_for_user($pdo, (int)$case['author_id']);
$currentLogo = agency_meta($authorSlug)['seal'];

/* ====== ПОВІДОМЛЕННЯ ====== */
$caseStatusLabel = ['open'=>'На розслідуванні','court'=>'У суді','closed'=>'Завершена'][$case['status']] ?? (string)$case['status'];
$classificationLabel = ['public'=>'Публічна','internal'=>'Для службового користування','secret'=>'Таємна'][$classification] ?? (string)$classification;
$messages = [];
try {
    $mStmt = $pdo->prepare("SELECT m.*, u.username, u.signature FROM case_messages m JOIN users u ON m.user_id = u.id WHERE m.case_id = ? ORDER BY m.created_at ASC");
    $mStmt->execute([$id]);
    $messages = $mStmt->fetchAll();
} catch (Exception $e) {}

// Older versions wrote some official actions both as an A4 record and as a decree chat card.
// Keep the document register as the single source for those actions, while preserving ordinary posts.
$messages = array_values(array_filter($messages, static function (array $message) use ($caseDocuments): bool {
    if (empty($message['is_decree'])) return true;
    $messageText = mb_strtolower(trim((string)$message['message']));
    foreach ($caseDocuments as $document) {
        if ((int)($document['actor_id'] ?? 0) !== (int)$message['user_id']) continue;
        $type = (string)($document['document_type'] ?? '');
        $documentText = mb_strtolower(trim((string)($document['body'] ?? '')));
        $matches = false;
        if ($type === 'court_decision') {
            $decisionText = preg_replace('/^судове рішення:\s*/u', '', $messageText) ?? $messageText;
            $matches = $decisionText !== '' && ($decisionText === $documentText || str_contains($documentText, $decisionText));
        } elseif ($type === 'sent_to_court') {
            $matches = str_contains($messageText, 'передано на розгляд до суду');
        } elseif ($type === 'case_closed') {
            $matches = str_contains($messageText, 'справу закрито') || str_contains($messageText, 'провадження завершено');
        }
        if ($matches) {
            $messageTime = strtotime((string)$message['created_at']);
            $documentTime = strtotime((string)$document['created_at']);
            if ($messageTime !== false && $documentTime !== false && abs($messageTime - $documentTime) <= 300) return false;
        }
    }
    return true;
}));

$pageTitle = 'Справа ' . $case['case_number'];
require 'includes/header.php';
?>

<link href="https://fonts.googleapis.com/css2?family=Playfair+Display:ital,wght@0,600;0,700;1,600&family=Lora:ital,wght@0,400;0,500;1,400&family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
<script src="https://cdnjs.cloudflare.com/ajax/libs/html2canvas/1.4.1/html2canvas.min.js"></script>

<style>
    body { background-color: #0b0e14; color: #e5e7eb; font-family: 'Inter', sans-serif; }
    .case-full-container { width: 100%; max-width: 1400px; margin: 2rem auto; padding: 0 2rem; display: flex; flex-direction: column; gap: 3rem; }
    .a4-sheet { width: 100%; background: #ffffff; color: #1a1a1a; padding: 80px 100px; box-shadow: 0 25px 60px rgba(0, 0, 0, 0.4); border-radius: 2px; position: relative; display: flex; flex-direction: column; font-family: 'Lora', serif; box-sizing: border-box; overflow: hidden; border: 1px solid #ddd; min-height: 1200px; }
    .watermark { position: absolute; top: 50%; left: 50%; transform: translate(-50%, -50%) rotate(-35deg); font-size: 12rem; font-weight: 900; pointer-events: none; text-transform: uppercase; white-space: nowrap; z-index: 0; opacity: 0.05; }
    .watermark.internal { color: #f59e0b; }
    .watermark.secret { color: #ef4444; }
    .blurred-content { filter: blur(8px); user-select: none; pointer-events: none; opacity: 0.7; }
    .no-access-overlay { position: absolute; inset: 0; display: flex; flex-direction: column; align-items: center; justify-content: center; z-index: 10; background: rgba(255,255,255,0.4); backdrop-filter: blur(2px); }
    .no-access-msg { background: #fff; padding: 2rem; border-radius: 12px; text-align: center; box-shadow: 0 10px 30px rgba(0,0,0,0.2); }
    .no-access-msg svg { width: 3rem; height: 3rem; color: #ef4444; margin-bottom: 1rem; }
    .case-header { display: flex; justify-content: space-between; border-bottom: 3px double #1e3a8a; padding-bottom: 1.5rem; margin-bottom: 2.5rem; position: relative; z-index: 1; }
    .case-header img { width: 110px; height: 110px; object-fit: contain; }
    .case-header h2 { margin: 0; font-family: 'Playfair Display', serif; font-size: 1.8rem; color: #1e3a8a; text-transform: uppercase; letter-spacing: 1px; }
    .case-header p { margin: 0; font-size: 0.95rem; color: #666; }
    .case-header .meta { text-align: right; font-size: 1.05rem; color: #333; line-height: 1.6; }
    .case-block-title { background: #1e3a8a; color: #fff; padding: 0.7rem; text-align: center; text-transform: uppercase; letter-spacing: 2px; font-size: 0.95rem; font-weight: 700; margin-bottom: 0.8rem; border-radius: 2px; }
    .case-text { padding: 1.5rem; border: 1px solid #ccc; background: #fafafa; font-size: 1.15rem; min-height: 100px; white-space: pre-wrap; margin-bottom: 2rem; line-height: 1.7; color: #000; }
    .case-subject-table { width: 100%; border-collapse: collapse; margin-bottom: 2.5rem; font-family: 'Inter', sans-serif; }
    .case-subject-table td { border: 1px solid #ccc; padding: 1rem 1.2rem; font-size: 1.05rem; color: #000; }
    .case-subject-table td:first-child { background: #f0f0f0; font-weight: bold; width: 30%; color: #333; }
    .case-footer { margin-top: auto; display: flex; justify-content: space-between; align-items: flex-end; padding-top: 2rem; border-top: 2px solid #1e3a8a; font-family: 'Inter', sans-serif; z-index: 1; position: relative; }
    .sign-block { font-size: 1.05rem; font-weight: bold; color: #000; }
    .sign-line { margin-top: 2rem; border-bottom: 1px solid #000; width: 260px; min-height: 60px; position: relative; }
    .sign-line img { position: absolute; bottom: 5px; max-height: 55px; }
    .stamp img { width: 170px; filter: grayscale(100%) contrast(120%); }
    .case-actions-bar { display: flex; justify-content: center; gap: 1rem; margin-top: -1rem; flex-wrap: wrap; }
    .case-readonly-note { flex: 1 0 100%; text-align: center; color: #a7b9ef; background: rgba(68, 105, 226, .12); border: 1px solid rgba(100, 130, 230, .3); border-radius: 10px; padding: .8rem 1rem; font-size: .9rem; }
    .btn-action { display: inline-flex; align-items: center; gap: 0.5rem; padding: 0.8rem 1.5rem; border-radius: 8px; font-weight: 600; font-size: 0.95rem; text-decoration: none; cursor: pointer; transition: all 0.2s; border: 1px solid transparent; font-family: inherit; }
    .btn-action.back { background: var(--bg-card); color: var(--text-main); border-color: var(--border-light); }
    .btn-action.transfer { background:#4169e1; color:#fff; border-color:#5478e8; box-shadow:0 6px 16px rgba(65,105,225,.2); }
    .btn-action.transfer:hover { background:#3158cd; border-color:#6484e8; color:#fff; text-decoration:none; transform:translateY(-1px); }
    .btn-action.document-request { background:var(--bg-card);color:var(--text-main);border-color:var(--border-light); }
    .btn-action.document-request:hover { border-color:#4169e1;color:#8fa8f2;text-decoration:none; }
    .btn-action.edit { background: #3b82f6; color: #fff; }
    .btn-action.edit:hover { background: #2563eb; }
    .btn-action.court { background: #f59e0b; color: #fff; }
    .btn-action.warrant { background: #8b5cf6; color: #fff; }
    .btn-action.warrant:hover { background: #7c3aed; }
    .judge-panel { background: var(--bg-card); border: 1px solid var(--border-light); border-radius: var(--r-lg); padding: 1.5rem; margin: 1rem 0; box-shadow: var(--shadow-sm); }
    .judge-panel h3 { margin-top: 0; color: var(--text-main); font-size: 1.2rem; border-bottom: 1px solid var(--border-light); padding-bottom: 0.8rem; margin-bottom: 1rem; }
    .judge-actions-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 0.8rem; }
    .btn-judge { display: flex; align-items: center; gap: 0.6rem; padding: 0.8rem 1rem; border-radius: var(--r-sm); border: 1px solid var(--border-default); background: var(--bg-surface); color: var(--text-main); text-decoration: none; cursor: pointer; transition: all 0.2s; font-weight: 600; font-size: 0.85rem; }
    .btn-judge:hover { transform: translateY(-2px); box-shadow: var(--shadow-sm); }
    .btn-judge.approve { border-color: #10b981; background: rgba(16,185,129,0.05); color: #10b981; }
    .btn-judge.approve:hover { background: #10b981; color: #fff; }
    .btn-judge.revision { border-color: #f59e0b; background: rgba(245,158,11,0.05); color: #f59e0b; }
    .btn-judge.revision:hover { background: #f59e0b; color: #fff; }
    .btn-judge.reject { border-color: #ef4444; background: rgba(239,68,68,0.05); color: #ef4444; }
    .btn-judge.reject:hover { background: #ef4444; color: #fff; }
    .btn-judge svg { width: 1.4rem; height: 1.4rem; flex-shrink: 0; }
    .case-chat-section { display: flex; flex-direction: column; gap: 2rem; }
    .chat-messages { display: flex; flex-direction: column; gap: 2rem; }
    .chat-decree-wrapper { width: 100%; max-width: 820px; margin: 2rem auto; position: relative; }
    .decree-a4-sheet { width: 100%; aspect-ratio: 1 / 1.414; background: #ffffff; color: #1a1a1a; padding: 60px 70px; box-shadow: 0 20px 50px rgba(0,0,0,0.3); border-radius: 2px; position: relative; display: flex; flex-direction: column; font-family: "Times New Roman", Times, serif; box-sizing: border-box; overflow: hidden; border: 1px solid #ddd; }
    .doc-border { position: absolute; inset: 15px; border: 2px solid #333; pointer-events: none; }
    .doc-border::before { content: ''; position: absolute; inset: 6px; border: 1px solid #c5a059; }
    .doc-header { text-align: center; position: relative; z-index: 2; margin-bottom: 30px; }
    .doc-emblem { width: 80px; height: 80px; margin: 0 auto 10px; display: block; }
    .doc-dept { font-size: 20px; font-weight: 700; letter-spacing: 2px; color: #111; text-transform: uppercase; margin-bottom: 5px; }
    .doc-sub { font-size: 12px; letter-spacing: 3px; color: #555; text-transform: uppercase; }
    .doc-meta-row { display: flex; justify-content: space-between; font-size: 14px; color: #333; margin-bottom: 25px; font-weight: 700; border-bottom: 2px solid #ccc; padding-bottom: 10px; position: relative; z-index: 2; }
    .doc-type { text-align: center; font-size: 28px; font-weight: 700; text-transform: uppercase; color: #000; margin-bottom: 10px; letter-spacing: 2px; position: relative; z-index: 2; }
    .doc-title { text-align: center; font-size: 18px; font-weight: 700; color: #222; margin-bottom: 30px; line-height: 1.4; font-style: italic; position: relative; z-index: 2; }
    .doc-body { font-size: 16px; line-height: 1.6; color: #111; text-align: justify; white-space: pre-wrap; word-break: break-word; flex: 1; position: relative; z-index: 2; }
    .doc-footer { margin-top: 40px; display: flex; justify-content: space-between; align-items: flex-end; gap: 1rem; position: relative; z-index: 2; }
    .sign-block { font-size: 15px; color: #111; line-height: 1.4; font-weight: 700; }
    .sign-name { font-weight: 400; margin-top: 5px; font-size: 16px; }
    .sign-line { margin-top: 30px; border-bottom: 1px solid #333; width: 220px; position: relative; min-height: 50px; display: flex; align-items: flex-end; }
    .sign-img { max-height: 50px; max-width: 200px; object-fit: contain; position: absolute; bottom: 5px; left: 0; }
    .sign-line::after { content: 'Підпис'; position: absolute; bottom: -20px; left: 50%; transform: translateX(-50%); font-size: 11px; color: #888; font-style: normal; font-family: sans-serif; }
    .stamp { width: 140px; height: 140px; display: flex; align-items: center; justify-content: center; transform: rotate(-8deg); opacity: 0.9; }
    .stamp img { width: 100%; height: 100%; object-fit: contain; filter: grayscale(100%) contrast(120%); }
    .btn-copy-decree { position: absolute; top: 25px; right: 25px; z-index: 10; background: #fff; border: 1px solid #ccc; border-radius: 7px; padding: 8px 11px; cursor: pointer; color: #333; transition: 0.2s; display: flex; align-items: center; justify-content: center; gap:.45rem; font:700 12px Inter,sans-serif; }
    .btn-copy-decree:hover { background: #f0f0f0; }
    .btn-copy-decree svg { width: 16px; height: 16px; flex:none; }
    .chat-msg { display: flex; gap: 1rem; max-width: 80%; margin: 0 auto; width: 100%; }
    .chat-msg.mine { flex-direction: row-reverse; }
    .chat-avatar { width: 44px; height: 44px; border-radius: 50%; background: var(--accent-soft); color: var(--accent-primary); display: flex; align-items: center; justify-content: center; font-weight: bold; font-size: 1.1rem; flex-shrink: 0; }
    .chat-bubble { background: var(--bg-card); border: 1px solid var(--border-light); padding: 1.2rem 1.5rem; border-radius: 12px; border-top-left-radius: 2px; }
    .chat-author { font-size: 0.85rem; color: var(--text-muted); margin-bottom: 0.5rem; display: flex; justify-content: space-between; gap: 1rem; }
    .chat-form { background: var(--bg-card); padding: 2rem; border-radius: var(--r-md); border: 1px solid var(--border-light); margin-top: 1rem; }
    .chat-input { width: 100%; border: 1px solid var(--border-default); border-radius: var(--r-sm); padding: 1.2rem; resize: vertical; min-height: 100px; font-family: var(--font-main); font-size: 1rem; background: var(--bg-input); color: var(--text-main); margin-bottom: 1rem; }

    .case-jumpnav { display:flex; flex-wrap:wrap; gap:.55rem; padding:.7rem; margin:-1.6rem 0 0; background:#141923; border:1px solid #2d3747; border-radius:12px; }
    .case-jumpnav a { display:inline-flex; align-items:center; min-height:34px; padding:.4rem .75rem; border-radius:8px; color:#c8d2e3; background:#1b2230; border:1px solid #333e51; text-decoration:none; font-size:.78rem; font-weight:700; }
    .case-jumpnav a:hover { color:#fff; border-color:#6685e8; background:#222d45; }
    .case-documents-panel { margin:1.25rem 0; padding:1.25rem; background:#171c26; border:1px solid #30394a; border-radius:16px; }
    .case-documents-heading { display:flex; justify-content:space-between; align-items:end; gap:1rem; margin-bottom:1rem; }
    .case-documents-heading h2 { margin:.3rem 0 0; font-size:1.2rem; }
    .case-documents-intro { margin:.4rem 0 0; color:#aab5c8; font-size:.85rem; }
    .case-record-entry { background:#10141c; border:1px solid #394355; border-radius:12px; margin:.75rem 0; overflow:hidden; }
    .case-record-head { padding:.75rem 1rem; border-bottom:1px solid #30394a; display:flex; justify-content:space-between; gap:1rem; align-items:center; }
    .case-record-kind { display:inline-flex; margin:0 0 .28rem; padding:.2rem .48rem; border-radius:999px; background:#27334e; color:#b6c8ff; font-size:.64rem; letter-spacing:.08em; text-transform:uppercase; font-weight:800; }
    .case-record-head strong { display:block; font-size:.9rem; }
    .case-record-meta { display:flex; align-items:center; gap:.8rem; color:#aab5c8; font-size:.76rem; white-space:nowrap; }
    .case-record-paper { width:794px; max-width:calc(100% - 2rem); min-height:300px; padding:2rem 2.4rem; margin:1rem auto; background:#fbfaf6; color:#171717; border:1px solid #ddd6c8; box-shadow:0 8px 24px #0003; box-sizing:border-box; font:15px/1.65 Georgia,serif; }
    .case-record-paper h3 { text-align:center; margin:.6rem 0 1rem; font:700 1.25rem Georgia,serif; color:#151515; }
    .case-record-body { border-top:1px solid #b89a56; padding-top:.7rem; white-space:pre-wrap; overflow-wrap:anywhere; }
    .case-record-footer { border-top:1px solid #c8c2b5; margin-top:1rem; padding-top:.6rem; font:12px/1.5 Arial,sans-serif; color:#414b5b; display:flex; justify-content:space-between; align-items:end; gap:1rem; }
    .case-record-footer img { max-width:90px; max-height:34px; object-fit:contain; }
    .case-record-footer img.case-record-seal { width:58px; height:58px; max-height:58px; }
    .case-copy-btn { display:inline-flex; align-items:center; justify-content:center; gap:.4rem; min-height:32px; padding:.4rem .65rem; border:1px solid #43516a; border-radius:8px; background:#202a3a; color:#dce5f4; font:700 .72rem Inter,sans-serif; cursor:pointer; }
    .case-copy-btn:hover { background:#2b3a56; border-color:#718fe9; }
    .case-copy-btn:disabled { opacity:.65; cursor:wait; }
    .case-history-heading { margin:0; color:var(--text-main); font-size:1.2rem; }
    .case-history-section-head { display:grid; gap:.35rem; margin-bottom:1.1rem; }
    .case-history-note { margin:0; color:var(--text-muted); font-size:.86rem; line-height:1.5; }
    .case-record-head > div:first-child { min-width:0; display:grid; gap:.28rem; }
    .case-record-head strong { overflow-wrap:anywhere; line-height:1.35; }
    .case-record-meta { flex-wrap:wrap; justify-content:flex-end; white-space:normal; }
    .case-record-body { line-height:1.75; overflow-wrap:anywhere; }
    .case-record-footer > span:first-child { line-height:1.6; overflow-wrap:anywhere; }
    @media (max-width:700px) { .case-record-head,.case-record-meta { align-items:flex-start; flex-direction:column; white-space:normal; } .case-record-paper { width:100%; padding:1.25rem; } .case-documents-heading { align-items:flex-start; flex-direction:column; } }

    /* Warrants panel */
    .warrants-panel { background: var(--bg-card); border: 1px solid var(--border-light); border-radius: var(--r-lg); padding: 1.5rem; margin: 1rem 0; }
    .warrants-panel h3 { margin: 0 0 1rem; font-size: 1.1rem; color: var(--text-main); display: flex; align-items: center; gap: 0.5rem; }
    .warrants-panel h3 svg { width: 1.2rem; height: 1.2rem; color: #8b5cf6; }
    .warrant-row { display: flex; justify-content: space-between; align-items: center; padding: 0.8rem 1rem; background: var(--bg-surface); border: 1px solid var(--border-light); border-radius: 8px; margin-bottom: 0.5rem; text-decoration: none; color: inherit; transition: all 0.2s; }
    .warrant-row:hover { border-color: var(--accent-primary); text-decoration: none; }
    .warrant-row-info { display: flex; flex-direction: column; gap: 0.15rem; }
    .warrant-row-title { font-weight: 600; font-size: 0.9rem; color: var(--text-main); }
    .warrant-row-meta { font-size: 0.75rem; color: var(--text-muted); }
    .warrant-status { padding: 0.2rem 0.6rem; border-radius: 50px; font-size: 0.7rem; font-weight: 700; text-transform: uppercase; }
    .warrant-status.pending { background: rgba(245,158,11,0.15); color: #f59e0b; }
    .warrant-status.approved { background: rgba(16,185,129,0.15); color: #10b981; }
    .warrant-status.rejected { background: rgba(239,68,68,0.15); color: #ef4444; }
    .warrant-status.executed { background: rgba(59,130,246,0.15); color: #3b82f6; }
    .warrant-status.expired { background: rgba(107,114,128,0.15); color: #6b7280; }

    /* Precedents panel */
    .precedents-panel { background: var(--bg-card); border: 1px solid var(--border-light); border-radius: var(--r-lg); padding: 1.5rem; margin: 1rem 0; }
    .precedents-panel h3 { margin: 0 0 1rem; font-size: 1.1rem; color: var(--text-main); display: flex; align-items: center; gap: 0.5rem; }
    .precedents-panel h3 svg { width: 1.2rem; height: 1.2rem; color: #8b5cf6; }
    .prec-row { display: flex; flex-direction: column; gap: 0.2rem; padding: 0.8rem 1rem; background: var(--bg-surface); border: 1px solid var(--border-light); border-radius: 8px; margin-bottom: 0.5rem; text-decoration: none; color: inherit; }
    .prec-row:hover { border-color: var(--accent-primary); }
    .prec-row-title { font-weight: 600; font-size: 0.9rem; color: var(--text-main); }
    .prec-row-meta { font-size: 0.75rem; color: var(--text-muted); }

    /* Warrant request modal */
    .warrant-modal { position: fixed; inset: 0; z-index: 2000; display: none; align-items: center; justify-content: center; background: rgba(0,0,0,0.8); backdrop-filter: blur(8px); padding: 1rem; }
    .warrant-modal.active { display: flex; }
    .warrant-modal-content { background: var(--bg-card); border: 1px solid var(--border-light); border-radius: 16px; padding: 2rem; max-width: 500px; width: 100%; }
    .warrant-modal-content h3 { margin: 0 0 1rem; }
    .warrant-modal-content label { display: block; font-size: 0.85rem; color: var(--text-muted); margin-bottom: 0.4rem; font-weight: 500; }
    .warrant-modal-content input, .warrant-modal-content select, .warrant-modal-content textarea { width: 100%; padding: 0.75rem; background: var(--bg-input); border: 1px solid var(--border-default); border-radius: 8px; color: var(--text-main); margin-bottom: 1rem; font-family: inherit; }
    .warrant-modal-content textarea { resize: vertical; min-height: 90px; }

    @media print {
        body { background: #fff !important; }
        nav, .site-footer, .case-jumpnav, .case-actions-bar, .judge-panel, .case-chat-section, .btn-copy-decree, .case-copy-btn, .warrants-panel, .precedents-panel { display: none !important; }
        .case-full-container { margin: 0; padding: 0; display: block; }
        .a4-sheet { box-shadow: none !important; border: none !important; padding: 0 !important; min-height: auto; }
        @page { margin: 0; size: A4 portrait; }
    }
    /* Official case-record sheets stay legible in preview, copied output, and print. */
    .case-record-entry{overflow:visible}
    .case-record-paper{position:relative;width:min(210mm,calc(100% - 2rem));min-height:180mm;padding:18mm 19mm;margin:14px auto;background:#fff;color:#111;border:1px solid #d5cfbf;border-radius:2px;box-shadow:0 12px 34px rgba(0,0,0,.24);font:14px/1.72 Georgia,'Times New Roman',serif}
    .case-record-paper,.case-record-paper *{color:#111}
    .case-record-paper h3{margin:0 0 18px;padding-bottom:12px;border-bottom:2px solid #ae9252;color:#182238;text-align:center;font:700 19px/1.35 Georgia,'Times New Roman',serif;letter-spacing:.025em}
    .case-record-body{padding-top:14px;border-color:#c8b47e;line-height:1.78}
    .case-record-footer{margin-top:24px;padding-top:12px;border-color:#cfc8b8;color:#333;font:10px/1.55 system-ui,sans-serif}
    .case-record-footer img{max-width:125px;max-height:46px}
    .case-record-footer img.case-record-seal{width:80px;height:80px;max-height:80px;object-fit:contain;filter:grayscale(1) contrast(1.15)}
    @media(max-width:700px){.case-record-paper{width:100%;min-height:0;padding:13mm 11mm;font-size:13px}.case-record-footer{align-items:flex-start;flex-direction:column}.case-record-footer>span:last-child{align-self:flex-end}}
    @media print{@page{size:A4 portrait;margin:0}.case-record-paper{width:210mm!important;max-width:210mm!important;min-height:180mm!important;margin:0!important;padding:18mm 19mm!important;border:0!important;border-radius:0!important;box-shadow:none!important;background:#fff!important;color:#111!important;break-inside:avoid;page-break-inside:avoid;print-color-adjust:exact;-webkit-print-color-adjust:exact}.case-record-paper,.case-record-paper *{color:#111!important}.case-record-entry{overflow:visible!important}}
</style>

<main class="case-full-container">
    <div class="a4-sheet" id="main-case-sheet">
        <?php if ($watermarkText): ?><div class="watermark <?= $classification ?>"><?= $watermarkText ?></div><?php endif; ?>

        <?php if (!$canView): ?>
            <div class="no-access-overlay">
                <div class="no-access-msg">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
                    <h2>Доступ обмежено</h2>
                    <p>Цей документ має гриф <strong><?= $watermarkText ?></strong>.</p>
                </div>
            </div>
        <?php endif; ?>

        <?php if ($canView): ?>
        <div class="<?= $blurClass ?>">
            <div class="case-header">
                <div style="display:flex; gap:1.5rem; align-items:center;">
                    <img src="<?= htmlspecialchars($currentLogo) ?>" alt="Logo">
                    <div><h2>Матеріали кримінальної справи</h2><p>Офіційне провадження штату San-Andreas</p></div>
                </div>
                <div class="meta">
                    <div>Справа: <strong><?= htmlspecialchars($case['case_number']) ?></strong></div>
                    <div>Статус: <strong style="color:<?= $case['status'] === 'court' ? '#f59e0b' : ($case['status'] === 'closed' ? '#ef4444' : '#10b981') ?>;"><?= htmlspecialchars($caseStatusLabel) ?></strong></div>
                    <div>Гриф: <strong><?= htmlspecialchars($classificationLabel) ?></strong></div>
                </div>
            </div>

            <table class="case-subject-table" id="case-materials">
                <tr><td>Поточний відповідальний</td><td><?= htmlspecialchars($currentCustodianName) ?><?= $activeCaseTransfer ? ' · ' . htmlspecialchars($activeCaseTransfer['to_agency']) : ' · автор справи' ?></td></tr>
                <tr><td>Об'єкт розслідування</td><td><?= htmlspecialchars($case['object_name']) ?></td></tr>
                <tr><td>Відомство / організація</td><td><?= htmlspecialchars($case['object_org']) ?></td></tr>
                <tr><td>Фігурант справи</td><td><?= htmlspecialchars($case['subject_name']) ?></td></tr>
                <tr><td>Правова кваліфікація</td><td><?= htmlspecialchars($case['articles']) ?></td></tr>
                <?php if ($linkedPetition): ?><tr><td>Пов’язаний позов</td><td><a href="court_docket.php?id=<?= (int)$linkedPetition['id'] ?>"><?= htmlspecialchars($linkedPetition['docket_no'].' · '.$linkedPetition['title']) ?></a></td></tr><?php endif; ?>
                <?php if ($linkedProsecutorComplaint): ?><tr><td>Скарга прокуратурі</td><td><a href="prosecutor_complaints.php?id=<?= (int)$linkedProsecutorComplaint['id'] ?>"><?= htmlspecialchars($linkedProsecutorComplaint['complaint_no'].' · '.$linkedProsecutorComplaint['title']) ?></a></td></tr><?php endif; ?>
                <tr><td>Дата й час подання · Київ</td><td><?= htmlspecialchars((new DateTimeImmutable((string)$case['created_at'], new DateTimeZone(date_default_timezone_get())))->setTimezone(new DateTimeZone('Europe/Kyiv'))->format('d.m.Y H:i')) ?></td></tr>
            </table>

            <div class="case-block-title">Підстава для відкриття справи</div>
            <div class="case-text"><?= nl2br(htmlspecialchars($case['preamble'])) ?></div>
            <div class="case-block-title">Обставини події</div>
            <div class="case-text"><?= nl2br(htmlspecialchars($case['fabula'])) ?></div>
            <div class="case-block-title">Проведені заходи та результати</div>
            <div class="case-text"><?= nl2br(htmlspecialchars($case['investigation'])) ?></div>
            <div class="case-block-title">Обґрунтування</div>
            <div class="case-text"><?= nl2br(htmlspecialchars($case['motivation'])) ?></div>
            <div class="case-block-title">Потрібне рішення / наступний крок</div>
            <div class="case-text"><?= nl2br(htmlspecialchars($case['request'])) ?></div>

            <div class="case-footer">
                <div class="sign-block">
                    <div>Слідчий</div>
                    <div style="margin-top: 0.3rem; font-weight: normal;"><?= htmlspecialchars($case['username']) ?></div>
                    <div class="sign-line"><?php if (!empty($case['signature'])): ?><img src="<?= htmlspecialchars($case['signature']) ?>" alt="Sign"><?php endif; ?></div>
                </div>
                <div class="stamp"><img src="<?= htmlspecialchars($currentLogo) ?>" alt="Stamp"></div>
            </div>
        </div>
        <?php else: ?>
            <div class="no-access-msg" role="status" style="position:relative;z-index:11;margin:auto;max-width:560px">
                <h2>Доступ обмежено</h2>
                <p>Матеріали справи мають гриф <strong><?= htmlspecialchars($watermarkText) ?></strong>. Вашій ролі не надано дозволу на їх перегляд.</p>
                <p>Номер справи: <?= htmlspecialchars($case['case_number']) ?></p>
            </div>
        <?php endif; ?>
    </div>

    <?php if ($canView): ?><nav class="case-jumpnav" aria-label="Розділи справи">
        <a href="#main-case-sheet">Огляд справи</a>
        <a href="#case-materials">Учасники й обставини</a>
        <a href="#case-records">Постанови та журнал · <?= count($caseDocuments) ?></a>
        <a href="#case-history">Хронологія й повідомлення · <?= count($messages) ?></a>
        <?php if ($linkedDecrees): ?><a href="#case-agency-docs">Документи відомств · <?= count($linkedDecrees) ?></a><?php endif; ?>
        <?php if ($linkedWarrants): ?><a href="#case-orders">Ордери · <?= count($linkedWarrants) ?></a><?php endif; ?>
    </nav><?php endif; ?>

    <div class="case-actions-bar">
        <?php if ($caseReadOnly): ?>
            <span class="case-readonly-note" role="status">Справу закрито судом · доступні лише перегляд і завантаження</span>
        <?php endif; ?>
        <a href="cases.php" class="btn-action back">← Назад до списку</a>

        <?php if ($canEdit): ?>
            <a href="case_edit.php?id=<?= $id ?>" class="btn-action edit">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 17.25V21h3.75L17.81 9.94l-3.75-3.75L3 17.25z"/></svg>
                Редагувати справу
            </a>
        <?php endif; ?>

        <?php if (!$isFormerCreator && $canManageInteragency && $canRead && $case['status'] !== 'closed' && ($classification === 'public' || $isGov || $isJudge || $isPros)): ?>
            <a href="interagency.php?case_id=<?= (int)$id ?>#transfer-form" class="btn-action transfer">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 12h15"/><path d="m13 5 7 7-7 7"/><path d="M4 5v14"/></svg>
                Передати справу установі
            </a>
            <a href="interagency.php?case_id=<?= (int)$id ?>#document-request-form" class="btn-action document-request">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6M8 13h8M8 17h5"/></svg>
                Запросити конкретний документ
            </a>
        <?php endif; ?>

        <?php if (!$isFormerCreator && $case['status'] !== 'court' && canSendCasesToCourt() && $canView && $case['status'] === 'open'): ?>
            <form method="POST" style="margin: 0;">
                <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
                <input type="hidden" name="action" value="send_to_court">
                <button type="submit" class="btn-action court">Передати до суду</button>
            </form>
        <?php endif; ?>

        <?php if (!$isFormerCreator && $canView && ($isPros || $isGov || $isCaseCustodian) && in_array($case['status'], ['open','court'], true)): ?>
            <button type="button" class="btn-action warrant" onclick="document.getElementById('warrantModal').classList.add('active')">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6"/><path d="M12 9v4"/><path d="M12 17h.01"/></svg>
                Запросити ордер
            </button>
        <?php endif; ?>

        <button type="button" onclick="downloadPortalPdf(document.getElementById('main-case-sheet'), 'case-<?= (int)$id ?>.pdf', this)" class="btn-action back">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="6 9 6 2 18 2 18 9"/><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><rect x="6" y="14" width="12" height="8"/></svg>
            Завантажити PDF
        </button>
    </div>

    <!-- ПОВ'ЯЗАНІ ОРДЕРИ -->
    <?php if ($canView): ?>
    <?php if($linkedDecrees): ?><section class="precedents-panel linked-decrees-panel" id="case-agency-docs"><h3>Постанови та документи відомств</h3><?php foreach($linkedDecrees as $linkedDoc): ?><a class="prec-row" href="decree_view.php?id=<?= (int)$linkedDoc['id'] ?>"><span class="prec-row-title"><?= htmlspecialchars($linkedDoc['title']) ?></span><span class="prec-row-meta"><?= htmlspecialchars($linkedDoc['number']?:$linkedDoc['agency_slug']) ?> · <?= htmlspecialchars($linkedDoc['username']) ?> · <?= htmlspecialchars(date('d.m.Y H:i',strtotime($linkedDoc['created_at']))) ?></span></a><?php endforeach; ?></section><?php endif; ?>
    <?php if($caseAttorneyRequests||$caseAttorneyOptions): ?><section class="case-documents-panel" id="case-attorney-requests">
        <div class="case-documents-heading"><div><div style="font-size:.7rem;letter-spacing:.14em;color:#8ea5d1;font-weight:800">АДВОКАТСЬКА УЧАСТЬ</div><h2>Запити адвокатам</h2><p class="case-documents-intro">Запит на доступ відкриває матеріали справи. Запит на представництво фіксує участь адвоката у справі.</p></div><span style="color:#aab5c8;font-size:.85rem"><?= count($caseAttorneyRequests) ?> запитів</span></div>
        <?php if($caseAttorneyOptions&&(!$isFormerCreator&&!$caseReadOnly&&($isPros||$isJudge||$isGov||$isCaseCustodian||$isAuthorizedCaseHandler))): ?><form method="post" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(210px,1fr));gap:12px;align-items:end;margin:14px 0 20px;padding:16px;border:1px solid #354154;border-radius:14px;background:#111720"><input type="hidden" name="csrf" value="<?= htmlspecialchars(csrf_token()) ?>"><input type="hidden" name="action" value="create_case_attorney_request"><label style="display:grid;gap:6px">Адвокат<select name="attorney_id" required><?php foreach($caseAttorneyOptions as $attorneyOption): ?><option value="<?= (int)$attorneyOption['user_id'] ?>"><?= htmlspecialchars($attorneyOption['full_name'].' · '.$attorneyOption['license_no']) ?></option><?php endforeach; ?></select></label><label style="display:grid;gap:6px">Тип запиту<select name="request_type" required><option value="access">Надати доступ до матеріалів</option><option value="representation">Запросити до представництва</option></select></label><label style="display:grid;gap:6px">Пояснення<textarea name="request_note" maxlength="2000" placeholder="Необов’язково"></textarea></label><button class="btn-action court" type="submit">Надіслати запит</button></form><?php endif; ?>
        <?php if($caseAttorneyRequests): ?><div style="display:grid;gap:10px"><?php foreach($caseAttorneyRequests as $attorneyRequest): $requestTypeLabel=$attorneyRequest['request_type']==='representation'?'Запит на представництво':'Запит на доступ до матеріалів'; ?><article style="padding:14px 16px;border:1px solid #354154;border-radius:12px;background:#111720"><div style="display:flex;justify-content:space-between;gap:10px;flex-wrap:wrap"><strong><?= htmlspecialchars($requestTypeLabel) ?> · <?= htmlspecialchars($attorneyRequest['attorney_name']?:$attorneyRequest['attorney_username']) ?></strong><span class="case-record-kind"><?= ['pending'=>'Очікує відповіді','accepted'=>'Підтверджено','declined'=>'Відхилено'][$attorneyRequest['status']]??htmlspecialchars($attorneyRequest['status']) ?></span></div><div class="case-documents-intro">Ініціатор: <?= htmlspecialchars($attorneyRequest['requester_name']) ?> · <?= htmlspecialchars(date('d.m.Y H:i',strtotime($attorneyRequest['created_at']))) ?></div><?php if($attorneyRequest['request_note']): ?><p><?= nl2br(htmlspecialchars($attorneyRequest['request_note'])) ?></p><?php endif; ?><?php if($attorneyRequest['response_note']): ?><p><strong>Відповідь адвоката:</strong> <?= nl2br(htmlspecialchars($attorneyRequest['response_note'])) ?></p><?php endif; ?><?php if($attorneyRequest['status']==='pending'&&(int)$attorneyRequest['attorney_id']===(int)($_SESSION['user_id']??0)): ?><a class="btn-action court" href="attorney_case_request.php?id=<?= (int)$attorneyRequest['id'] ?>">Розглянути запит</a><?php endif; ?></article><?php endforeach; ?></div><?php endif; ?>
    </section><?php endif; ?>
    <section class="case-documents-panel" id="case-records">
        <div class="case-documents-heading">
            <div><div style="font-size:.7rem;letter-spacing:.14em;color:#8ea5d1;font-weight:800">ОФІЦІЙНІ ДОКУМЕНТИ</div><h2>Постанови, рішення та передавання</h2><p class="case-documents-intro">Кожна дія відображається окремим бланком. Нові записи — на початку списку.</p></div>
            <span style="color:#aab5c8;font-size:.85rem"><?= count($caseDocuments) ?> документів</span>
        </div>
        <?php if (!$caseDocuments): ?><div style="padding:1.2rem;border:1px dashed #3a4558;border-radius:12px;color:#aab5c8">Офіційні бланки змін і дій з’являтимуться тут автоматично.</div><?php endif; ?>
        <?php foreach ($caseDocuments as $doc): $recordAgencySlug = !empty($doc['actor_id']) ? agency_slug_for_user($pdo, (int)$doc['actor_id']) : 'government'; $recordAgencyMeta = agency_meta($recordAgencySlug); $relatedHref = $doc['related_type'] === 'warrant' ? 'warrant_view.php?id='.(int)$doc['related_id'] : ($doc['related_type'] === 'decree' ? 'decree_view.php?id='.(int)$doc['related_id'] : ''); $recordPaperId = 'case-document-paper-' . (int)$doc['id']; $recordKind = ['case_created'=>'Відкриття справи','case_edited'=>'Зміни матеріалів','case_transfer_requested'=>'Передавання','case_transfer_accepted'=>'Прийняття справи','case_transfer_declined'=>'Відмова у прийнятті','case_custodian_changed'=>'Зміна відповідального','sent_to_court'=>'Передавання до суду','court_decision'=>'Рішення суду','case_closed'=>'Завершення справи','case_message'=>'Повідомлення','attorney_request_created'=>'Запит адвокату','attorney_request_accepted'=>'Відповідь адвоката','attorney_request_declined'=>'Відповідь адвоката','warrant_requested'=>'Запит на ордер','warrant_prosecutor_approved'=>'Рішення прокуратури','warrant_prosecutor_rejected'=>'Рішення прокуратури','warrant_judge_approved'=>'Рішення суду','warrant_judge_rejected'=>'Рішення суду','warrant_executed'=>'Виконання ордера','warrant_expired'=>'Строк дії ордера','case_document_requested'=>'Запит матеріалів','case_document_provided'=>'Надання матеріалів','case_document_request_declined'=>'Відмова у наданні','linked_decree'=>'Документ відомства','linked_decree_signed'=>'Підпис документа','linked_decree_rejected'=>'Відхилення документа','linked_decree_execution'=>'Виконання документа','linked_decree_published'=>'Публікація документа'][$doc['document_type']] ?? 'Офіційний запис'; if ($doc['document_type']==='court_decision' && !in_array($recordAgencySlug,['court','court_orders'],true)) $recordKind='Документ установи · '.$recordAgencyMeta['title']; ?>
            <article class="case-record-entry" data-document-type="<?= htmlspecialchars($doc['document_type']) ?>">
                <header class="case-record-head">
                    <div><span class="case-record-kind"><?= htmlspecialchars($recordKind) ?></span><div style="font:.72rem ui-monospace,monospace;color:#9eb6ff"><?= htmlspecialchars($doc['document_no'] ?: '') ?></div><strong><?= htmlspecialchars($doc['title']) ?></strong></div>
                    <div class="case-record-meta"><span><?= htmlspecialchars(date('d.m.Y H:i', strtotime($doc['created_at']))) ?></span><?php if ($relatedHref): ?><a href="<?= htmlspecialchars($relatedHref) ?>" style="color:#9eb6ff;text-decoration:none">Пов’язаний документ →</a><?php endif; ?><button type="button" class="case-copy-btn" onclick="copyCaseDocument('<?= $recordPaperId ?>', this)" aria-label="Скопіювати бланк документа">Копіювати бланк</button></div>
                </header>
                <div class="case-record-paper" id="<?= htmlspecialchars($recordPaperId) ?>">
                    <div style="text-align:center;text-transform:uppercase;letter-spacing:.1em;font-size:.72rem;line-height:1.5;color:#4b5563"><?= htmlspecialchars($recordAgencyMeta['dept'] ?? 'GOVERNMENT OF SAN-ANDREAS') ?><br><?= htmlspecialchars($recordAgencyMeta['sub'] ?? $recordAgencyMeta['title'] ?? 'OFFICIAL DOCUMENT') ?></div>
                    <h3><?= htmlspecialchars($doc['title']) ?></h3>
                    <div style="display:flex;justify-content:flex-start;gap:1rem;border-top:1px solid #b89a56;padding:.55rem 0;font:12px Arial,sans-serif;color:#414b5b"><strong>№ <?= htmlspecialchars($doc['document_no'] ?: '—') ?></strong></div>
                    <div class="case-record-body"><?= htmlspecialchars($doc['body']) ?></div>
                    <footer class="case-record-footer"><span>Справа: <?= htmlspecialchars($case['case_number']) ?> · Автор: <?= htmlspecialchars($doc['actor_name']) ?><?php if (!empty($doc['recipient'])): ?> · Адресат: <?= htmlspecialchars($doc['recipient']) ?><?php endif; ?></span><span style="display:flex;align-items:end;gap:.7rem"><?php if (!empty($doc['actor_signature'])): ?><img src="<?= htmlspecialchars($doc['actor_signature']) ?>" alt="Підпис"><?php endif; ?><?php if (!empty($recordAgencyMeta['seal'])): ?><img class="case-record-seal" src="<?= htmlspecialchars($recordAgencyMeta['seal']) ?>" alt="Печатка установи"><?php endif; ?></span></footer>
                </div>
            </article>
        <?php endforeach; ?>
    </section>
    <?php if (!empty($linkedWarrants)): ?><div class="warrants-panel" id="case-orders">
        <h3>
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6"/><path d="M12 9v4"/><path d="M12 17h.01"/></svg>
            Пов'язані ордери (<?= count($linkedWarrants) ?>)
        </h3>
        <?php foreach ($linkedWarrants as $w): ?>
            <a href="warrant_view.php?id=<?= (int)$w['id'] ?>" class="warrant-row">
                <div class="warrant-row-info">
                    <div class="warrant-row-title"><?= htmlspecialchars($w['target_name']) ?> — <?= strtoupper($w['type']) ?></div>
                    <div class="warrant-row-meta">
                        Запит: <?= htmlspecialchars($w['req_name']) ?>
                        <?php if ($w['judge_name']): ?> · Суддя: <?= htmlspecialchars($w['judge_name']) ?><?php endif; ?>
                        · <?= date('d.m.Y', strtotime($w['created_at'])) ?>
                    </div>
                </div>
                <span class="warrant-status <?= htmlspecialchars($w['status']) ?>">
                    <?= ['pending'=>'Очікує','approved'=>'Схвалено','rejected'=>'Відхилено','executed'=>'Виконано','expired'=>'Прострочено'][$w['status']] ?? $w['status'] ?>
                </span>
            </a>
        <?php endforeach; ?>
    </div><?php endif; ?>
    <?php endif; ?>

    <!-- ЦИТОВАНІ ПРЕЦЕДЕНТИ -->
    <?php if (!empty($citedPrecedents)): ?>
    <div class="precedents-panel">
        <h3>
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75"><path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"/><path d="M10 2v8l3-3 3 3V2"/></svg>
            Цитовані прецеденти (<?= count($citedPrecedents) ?>)
        </h3>
        <?php foreach ($citedPrecedents as $p): ?>
            <a href="precedent_view.php?id=<?= (int)$p['id'] ?>" class="prec-row">
                <div class="prec-row-title"><?= htmlspecialchars($p['title']) ?></div>
                <div class="prec-row-meta">
                    <?= htmlspecialchars($p['articles'] ?? '') ?>
                    · Цитовано: <?= date('d.m.Y', strtotime($p['cited_at'])) ?>
                </div>
            </a>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>

    <!-- ПАНЕЛЬ СУДДІ -->
    <?php if ($isJudge && !$isFormerCreator && $canView && !$caseReadOnly): ?>
    <div class="judge-panel">
        <h3>Рішення суду</h3>
        <div class="judge-actions-grid">
            <a href="case_judge_response.php?id=<?= $id ?>&type=approve" class="btn-judge approve">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>
                Схвалити
            </a>
            <a href="case_judge_response.php?id=<?= $id ?>&type=revision" class="btn-judge revision">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 12a9 9 0 1 0 9-9 9.75 9.75 0 0 0-6.74 2.74L3 8"/><path d="M3 3v5h5"/></svg>
                На доопрацювання
            </a>
            <a href="case_judge_response.php?id=<?= $id ?>&type=reject" class="btn-judge reject">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><line x1="15" y1="9" x2="9" y2="15"/><line x1="9" y1="9" x2="15" y2="15"/></svg>
                Відхилити
            </a>
        </div>
    </div>
    <?php endif; ?>

    <!-- ІСТОРІЯ -->
    <section class="case-chat-section" id="case-history">
        <div class="case-history-section-head"><h2 class="case-history-heading">Хронологія справи та повідомлення</h2><p class="case-history-note">Судові рішення й документи відомств відображаються окремими бланками; повідомлення — окремими записами.</p></div>
        <div class="chat-messages">
            <?php foreach ($messages as $msg): ?>
                <?php if ($msg['is_decree']):
                    $msgSlug = agency_slug_for_user($pdo, (int)$msg['user_id']);
                    $msgAgencyMeta = agency_meta($msgSlug);
                    $msgLogo = $msgAgencyMeta['seal'];
                ?>
                    <div class="chat-decree-wrapper">
                        <div class="decree-a4-sheet" id="decree-<?= $msg['id'] ?>">
                            <button class="btn-copy-decree" onclick="copyDecree(<?= $msg['id'] ?>)" title="Скопіювати як зображення A4">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="9" y="9" width="13" height="13" rx="2" ry="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/></svg><span>Копіювати постанову</span>
                            </button>

                            <div class="doc-border"></div>

                            <div class="doc-header">
                                <img src="<?= htmlspecialchars($msgLogo) ?>" class="doc-emblem" alt="Logo">
                                <div class="doc-dept"><?= htmlspecialchars($msgAgencyMeta['dept'] ?? 'GOVERNMENT OF SAN ANDREAS') ?></div>
                                <div class="doc-sub"><?= htmlspecialchars($msgAgencyMeta['sub'] ?? $msgAgencyMeta['title'] ?? 'OFFICIAL DOCUMENT') ?></div>
                            </div>

                            <div class="doc-meta-row">
                                <span>РЕЄСТР № <?= htmlspecialchars($case['case_number']) ?></span>
                                <span>ДАТА: <?= date('d.m.Y', strtotime($msg['created_at'])) ?></span>
                            </div>

                            <div class="doc-type">ПОСТАНОВА</div>
                            <div class="doc-title"><?= htmlspecialchars($msg['title'] ?? 'Офіційна постанова') ?></div>
                            <div class="doc-body"><?= nl2br(htmlspecialchars($msg['message'])) ?></div>

                            <div class="doc-footer">
                                <div class="sign-block">
                                <div><?= htmlspecialchars($msgAgencyMeta['title'] ?? 'Установа') ?></div>
                                    <div class="sign-name"><?= htmlspecialchars($msg['username']) ?></div>
                                    <div class="sign-line">
                                        <?php if (!empty($msg['signature'])): ?>
                                            <img src="<?= htmlspecialchars($msg['signature']) ?>" class="sign-img" alt="Підпис">
                                        <?php endif; ?>
                                    </div>
                                </div>
                                <div class="stamp">
                                    <img src="<?= htmlspecialchars($msgLogo) ?>" alt="Печатка">
                                </div>
                            </div>
                        </div>
                    </div>
                <?php else: ?>
                    <div class="chat-msg <?= isLoggedIn() && $msg['user_id'] == $_SESSION['user_id'] ? 'mine' : '' ?>" style="<?= $msg['status'] === 'resolved' ? 'border-left: 3px solid var(--success-primary); padding-left: 10px;' : '' ?>">
                        <div class="chat-avatar"><?= mb_substr($msg['username'], 0, 1) ?></div>
                        <div class="chat-bubble">
                            <div class="chat-author">
                                <strong><?= htmlspecialchars($msg['username']) ?></strong>
                                <?php if ($msg['status'] === 'question'): ?>
                                    <span style="font-size:0.7rem; color:#f59e0b; background:rgba(245,158,11,0.1); padding:2px 6px; border-radius:4px; margin-left:8px;">Питання</span>
                                <?php elseif ($msg['status'] === 'resolved'): ?>
                                    <span style="font-size:0.7rem; color:#10b981; background:rgba(16,185,129,0.1); padding:2px 6px; border-radius:4px; margin-left:8px;">Вирішено</span>
                                <?php endif; ?>
                                <span><?= date('d.m H:i', strtotime($msg['created_at'])) ?></span>
                            </div>
                            <div class="chat-text">
                                <?= nl2br(htmlspecialchars($msg['message'])) ?>
                                <?php if (!empty($msg['file_path'])): ?>
                                    <div style="margin-top: 10px;">
                                        <a href="<?= htmlspecialchars($msg['file_path']) ?>" target="_blank" style="display:inline-flex; align-items:center; gap:5px; padding:5px 10px; background:var(--bg-surface); border-radius:4px; font-size:0.8rem; text-decoration:none; color:var(--accent-primary);">
                                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21.44 11.05l-9.19 9.19a6 6 0 0 1-8.49-8.49l9.19-9.19a4 4 0 0 1 5.66 5.66l-9.2 9.19a2 2 0 0 1-2.83-2.83l8.49-8.48"/></svg>
                                            Прикріплений файл
                                        </a>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                <?php endif; ?>
            <?php endforeach; ?>
        </div>

        <?php if (!$isFormerCreator && $canView && !$caseReadOnly && ($isGov || $isJudge || $isPros || $isCaseCustodian)): ?>
        <form method="POST" class="chat-form" enctype="multipart/form-data">
            <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
            <input type="hidden" name="action" value="send_message">
            <textarea name="message" class="chat-input" placeholder="Залишити коментар у справі..." required></textarea>
            
            <div style="display:flex; justify-content:space-between; align-items:center; margin-top:10px; flex-wrap:wrap; gap:10px;">
                <div style="display:flex; gap:15px; align-items:center;">
                    <label style="font-size:0.85rem; color:var(--text-muted); display:flex; align-items:center; gap:5px; cursor:pointer;">
                        <input type="radio" name="msg_status" value="normal" checked> Звичайний
                    </label>
                    <label style="font-size:0.85rem; color:#f59e0b; display:flex; align-items:center; gap:5px; cursor:pointer;">
                        <input type="radio" name="msg_status" value="question"> Питання
                    </label>
                    <label style="font-size:0.85rem; color:#10b981; display:flex; align-items:center; gap:5px; cursor:pointer;">
                        <input type="radio" name="msg_status" value="resolved"> Вирішено
                    </label>
                </div>
                
                <div style="display:flex; align-items:center; gap:10px;">
                    <input type="file" name="chat_file" id="chatFile" style="display:none;" onchange="document.getElementById('fileName').textContent = this.files[0].name">
                    <label for="chatFile" style="cursor:pointer; display:inline-flex; align-items:center; gap:5px; padding:8px 12px; background:var(--bg-surface); border-radius:6px; font-size:0.85rem;">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21.44 11.05l-9.19 9.19a6 6 0 0 1-8.49-8.49l9.19-9.19a4 4 0 0 1 5.66 5.66l-9.2 9.19a2 2 0 0 1-2.83-2.83l8.49-8.48"/></svg>
                        <span id="fileName">Прикріпити файл</span>
                    </label>
                    <button type="submit" class="btn btn-primary">Відправити</button>
                </div>
            </div>
        </form>
        <?php endif; ?>
    </section>
</main>

<!-- МОДАЛКА ЗАПИТУ ОРДЕРА -->
        <?php if (!$isFormerCreator && $canView && !$caseReadOnly && ($isPros || $isGov || $isCaseCustodian)): ?>
<div class="warrant-modal" id="warrantModal">
    <div class="warrant-modal-content">
        <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:1rem;">
            <h3 style="margin:0;">Запит на ордер</h3>
            <button type="button" onclick="document.getElementById('warrantModal').classList.remove('active')" style="background:none;border:none;color:var(--text-muted);cursor:pointer;font-size:1.5rem;">×</button>
        </div>
        <form method="POST">
            <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
            <input type="hidden" name="action" value="request_warrant">

            <label>Тип ордера</label>
            <select name="warrant_type" required>
                <option value="search">Обшук</option>
                <option value="arrest">Арешт</option>
                <option value="arrest_search">Арешт + обшук</option>
                <option value="immunity">Зняття імунітету</option>
            </select>

            <label>Ціль (ПІБ / адреса)</label>
            <input type="text" name="warrant_target" required placeholder="Введіть ім'я або адресу">

            <label>Обґрунтування</label>
            <textarea name="warrant_reason" required placeholder="Опишіть підстави для ордера..."></textarea>

            <div style="display:flex; gap:0.5rem; justify-content:flex-end;">
                <button type="button" class="btn-action back" onclick="document.getElementById('warrantModal').classList.remove('active')">Скасувати</button>
                <button type="submit" class="btn-action warrant">Подати запит</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<script>
async function copyCaseDocument(paperId, button) {
    const paper = document.getElementById(paperId);
    if (!paper) return;
    const oldLabel = button.textContent;
    button.disabled = true;
    button.textContent = 'Копіювання…';
    try {
        const canvas = await html2canvas(paper, { scale: 2, useCORS: true, backgroundColor: '#fbfaf6' });
        const blob = await new Promise(resolve => canvas.toBlob(resolve, 'image/png'));
        if (!blob || !navigator.clipboard || !window.ClipboardItem) throw new Error('Image clipboard is unavailable');
        await navigator.clipboard.write([new ClipboardItem({ 'image/png': blob })]);
        window.showToast('Бланк скопійовано як зображення.', 'success');
    } catch (error) {
        try {
            await navigator.clipboard.writeText(paper.innerText.trim());
            window.showToast('Текст документа скопійовано.', 'success');
        } catch (copyError) {
            window.showToast('Не вдалося скопіювати документ. Дозвольте доступ до буфера обміну.', 'error');
        }
    } finally {
        button.disabled = false;
        button.textContent = oldLabel;
    }
}

async function copyDecree(msgId) {
    const element = document.getElementById('decree-' + msgId);
    const btn = element.querySelector('.btn-copy-decree');
    const originalHtml = btn.innerHTML;
    btn.innerHTML = '...';
    btn.disabled = true;

    try {
        const canvas = await html2canvas(element, {
            scale: 3,
            useCORS: true,
            backgroundColor: '#ffffff',
            ignoreElements: (el) => el.classList.contains('btn-copy-decree')
        });

        canvas.toBlob(async function(blob) {
            try {
                const item = new ClipboardItem({ "image/png": blob });
                await navigator.clipboard.write([item]);
                window.showToast('Постанову скопійовано як зображення.', 'success');
            } catch (err) {
                window.showToast('Не вдалося скопіювати постанову.', 'error');
            } finally {
                btn.innerHTML = originalHtml;
                btn.disabled = false;
            }
        }, 'image/png');
    } catch (err) {
        window.showToast('Не вдалося створити зображення постанови.', 'error');
        btn.innerHTML = originalHtml;
        btn.disabled = false;
    }
}
</script>

<?php require 'includes/footer.php'; ?>
</body>
</html>



