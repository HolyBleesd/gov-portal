<?php
header('Content-Type: text/html; charset=utf-8');
require 'db.php';
require_once __DIR__ . '/includes/criminal_case_workflow.php';
ensureCriminalCaseWorkflowSchema($pdo);
require_once __DIR__ . '/includes/decree_execution.php';
require_once __DIR__ . '/includes/decree_case_links.php';
require_once __DIR__ . '/includes/court_docket.php';
require_once __DIR__ . '/includes/permissions.php';
ensureDecreeCaseLinkSchema($pdo);

if (!isset($_GET['id'])) { header("Location: decrees.php"); exit; }
$id = (int)$_GET['id'];
ensureDecreeExecutionSchema($pdo);

$stmt = $pdo->prepare("SELECT d.*, u.username, u.signature FROM decrees d JOIN users u ON d.author_id = u.id WHERE d.id = ?");
$stmt->execute([$id]);
$decree = $stmt->fetch();
if (!$decree) { die("Документ не знайдено."); }

$classification = $decree['classification'] ?? 'public';
$canView = canViewDecreeClassification($classification, $decree['agency_slug']);
if (!$canView) { court_render_access_page('Доступ до документа обмежено', 'Цей документ має обмежений гриф доступу. Перегляд доступний лише працівникам із відповідним дозволом.', 403, 'decrees.php', 'До реєстру постанов'); }
$linkedCase=null;$linkedCaseHref='';$linkedCaseDisplay='';$linkedCaseKind='';
if($canView&&!empty($decree['prosecutor_complaint_id'])){try{$linkedStmt=$pdo->prepare('SELECT id,complaint_no,title FROM prosecutor_complaints WHERE id=?');$linkedStmt->execute([(int)$decree['prosecutor_complaint_id']]);$linkedCase=$linkedStmt->fetch()?:null;if($linkedCase){$linkedCaseHref='prosecutor_complaints.php?id='.(int)$linkedCase['id'];$linkedCaseDisplay=($linkedCase['complaint_no']?:'Скарга').' · '.$linkedCase['title'];$linkedCaseKind='ПОВ’ЯЗАНА СКАРГА ДО ПРОКУРАТУРИ';}}catch(PDOException $e){}}
elseif($canView&&!empty($decree['court_docket_id'])){try{$linkedStmt=$pdo->prepare('SELECT id,docket_no,title FROM court_dockets WHERE id=?');$linkedStmt->execute([(int)$decree['court_docket_id']]);$linkedCase=$linkedStmt->fetch()?:null;if($linkedCase){$linkedCaseHref='court_docket.php?id='.(int)$linkedCase['id'];$linkedCaseDisplay=($linkedCase['docket_no']?:'Позов').' · '.$linkedCase['title'];$linkedCaseKind='ПОВ’ЯЗАНА СУДОВА СПРАВА';}}catch(PDOException $e){}}
elseif($canView&&!empty($decree['criminal_case_id'])){$linkedStmt=$pdo->prepare('SELECT id,case_number,subject_name,classification,author_id FROM criminal_cases WHERE id=?');$linkedStmt->execute([(int)$decree['criminal_case_id']]);$candidate=$linkedStmt->fetch();if($candidate&&(($candidate['classification']==='public')||(int)$candidate['author_id']===(int)($_SESSION['user_id']??0)||canViewCases()||isGovernor()||isCourtJudge()||canPostDecree($pdo,'prosecutor'))){$linkedCase=$candidate;$linkedCaseHref='case_view.php?id='.(int)$candidate['id'];$linkedCaseDisplay=$candidate['case_number'].' · '.$candidate['subject_name'];$linkedCaseKind='ПОВ’ЯЗАНА КРИМІНАЛЬНА СПРАВА';}}
$executionStatusLabels=['under_review'=>'На розгляді','executing'=>'Виконується','completed'=>'Виконано'];
$executionStatusClass=['under_review'=>'review','executing'=>'active','completed'=>'done'];
$executionUserId=isLoggedIn()?(int)$_SESSION['user_id']:0;
$canManageExecution=$executionUserId>0&&(isGovernor()||canPostDecree($pdo,$decree['agency_slug'])||$executionUserId===(int)$decree['author_id']);
$executionStmt=$pdo->prepare('SELECT e.*,u.username AS assignee_name FROM decree_execution e LEFT JOIN users u ON u.id=e.assigned_user_id WHERE e.decree_id=?');$executionStmt->execute([$id]);
$execution=$executionStmt->fetch()?:['status'=>'under_review','assigned_user_id'=>null,'due_at'=>null,'assignee_name'=>null];
$executionAssignees=[];
if($canManageExecution){
    $candidateIds=array_merge(usersWithPermission($pdo,'can_post_decree'),[$executionUserId,(int)($execution['assigned_user_id']??0)]);
    $candidateIds=array_values(array_unique(array_filter(array_map('intval',$candidateIds))));
    $candidateIds=array_values(array_filter($candidateIds,fn($candidateId)=>decree_execution_user_matches_agency($pdo,$candidateId,$decree['agency_slug'])));
    if($candidateIds){$assigneeQuery=$pdo->prepare('SELECT id,username FROM users WHERE id IN ('.implode(',',array_fill(0,count($candidateIds),'?')).') ORDER BY username');$assigneeQuery->execute($candidateIds);$executionAssignees=$assigneeQuery->fetchAll();}
}
$executionEvents=[];
if($canView){$eventStmt=$pdo->prepare('SELECT e.*,u.username AS actor_name,a.username AS assignee_name FROM decree_execution_events e JOIN users u ON u.id=e.actor_id LEFT JOIN users a ON a.id=e.assigned_user_id WHERE e.decree_id=? ORDER BY e.created_at DESC LIMIT 50');$eventStmt->execute([$id]);$executionEvents=$eventStmt->fetchAll();}

$watermarkText = ''; $blurClass = '';
if (!$canView) {
    $blurClass = 'blurred-content';
    $watermarkText = ($classification === 'secret') ? 'ТАЄМНО' : 'ДСК';
} else {
    if ($classification === 'secret')   $watermarkText = 'ТАЄМНО';
    if ($classification === 'internal') $watermarkText = 'ДСК';
}

$meta = agency_meta($decree['agency_slug']);
$blankHeader = ['dept' => $meta['dept'], 'sub' => $meta['sub']];
$currentSeal = $meta['seal'];

$docType = $decree['doc_type'] ?? 'decree';
$typeNames = ['decree' => 'ПОСТАНОВА', 'order' => 'НАКАЗ', 'ukase' => 'УКАЗ', 'warrant' => 'ОРДЕР', 'motion' => 'КЛОПОТАННЯ'];
$typeLabel = $typeNames[$docType] ?? 'ПОСТАНОВА';

$decreeCreatedAt = new DateTimeImmutable((string)$decree['created_at'], new DateTimeZone(date_default_timezone_get()));
$date = $decreeCreatedAt->setTimezone(new DateTimeZone('Europe/Kyiv'))->format('d.m.Y');
$regNum = !empty($decree['number']) ? htmlspecialchars($decree['number']) : '___';

/* ====== WORKFLOW ====== */
$wfStatus = $decree['workflow_status'] ?? 'published';
$sigStatus = signature_status($pdo, 'decree', $id);
$canSign   = isLoggedIn() && in_array($_SESSION['user_id'], array_column($sigStatus['rows'], 'signer_id'));
$canReviewMotion = isLoggedIn() && $docType === 'motion' && canReviewCourtMotions();
$motionSignerPath='';
if($canReviewMotion){$motionSignerStmt=$pdo->prepare('SELECT signature FROM users WHERE id=?');$motionSignerStmt->execute([$executionUserId]);$motionSignerPath=(string)($motionSignerStmt->fetchColumn()?:'');}

/* ====== ДІЇ WORKFLOW ====== */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && csrf_check($_POST['csrf'] ?? null)) {
    $action = $_POST['action'] ?? '';

    if ($action === 'sign_motion' && $canReviewMotion && $wfStatus === 'pending') {
        $signatureId=(int)($_POST['signature_id']??0);
        $ownSignature=null;
        foreach($sigStatus['rows'] as $signatureRow){if((int)$signatureRow['id']===$signatureId&&(int)$signatureRow['signer_id']===$executionUserId&&$signatureRow['status']==='pending'){$ownSignature=$signatureRow;break;}}
        if($ownSignature&&$motionSignerPath!==''&&is_file($motionSignerPath)&&signature_action($pdo,$signatureId,$executionUserId,'signed',null,$motionSignerPath)){
            signature_sync_document($pdo,'decree',$id);
            if (!empty($decree['criminal_case_id'])) recordCriminalCaseDocument($pdo, (int)$decree['criminal_case_id'], 'linked_decree_signed', 'Підписано документ у справі', 'Підписано клопотання «' . $decree['title'] . '» № ' . $decree['number'] . '.', $executionUserId, 'Учасники провадження', 'decree', $id);
            notify($pdo,(int)$decree['author_id'],'decree_signed','Клопотання підписано',$decree['title'],'decree_view.php?id='.$id);
            if(!empty($decree['court_docket_id']))court_send_portal_mail($pdo,$executionUserId,(int)$decree['author_id'],'Клопотання підписано: '.$decree['title'],'Суддя підписав клопотання. Переглянути документ: decree_view.php?id='.$id,(int)$decree['court_docket_id']);
            header('Location: decree_view.php?id='.$id.'#motion-review');exit;
        }
        $_SESSION['decree_motion_error']='Не вдалося підписати клопотання: запит уже оброблено або не призначений вам.';
        header('Location: decree_view.php?id='.$id.'#motion-review');exit;
    }

    if ($action === 'update_execution' && $canManageExecution) {
        unset($_SESSION['decree_execution_error']);
        $newStatus=(string)($_POST['execution_status']??'');$allowedStatuses=['under_review','executing','completed'];
        $details=trim((string)($_POST['execution_details']??''));$assignee=(int)($_POST['assigned_user_id']??0);$dueInput=trim((string)($_POST['execution_due_at']??''));$dueAt=null;
        if(!in_array($newStatus,$allowedStatuses,true)||mb_strlen($details)<3){$_SESSION['decree_execution_error']='Оберіть статус і додайте короткий запис до журналу.';header('Location: decree_view.php?id='.$id.'#execution');exit;}
        if($assignee&&!decree_execution_user_matches_agency($pdo,$assignee,$decree['agency_slug'])){$_SESSION['decree_execution_error']='Відповідальна особа має належати до цього відомства.';header('Location: decree_view.php?id='.$id.'#execution');exit;}
        if($dueInput!==''){$parsed=DateTimeImmutable::createFromFormat('!Y-m-d\\TH:i',$dueInput,new DateTimeZone('Europe/Kyiv'));if(!$parsed){$_SESSION['decree_execution_error']='Перевірте дату та час виконання.';header('Location: decree_view.php?id='.$id.'#execution');exit;}$dueAt=$parsed->setTimezone(new DateTimeZone(date_default_timezone_get()))->format('Y-m-d H:i:s');}
        $pdo->beginTransaction();
        try{$lock=$pdo->prepare('SELECT status FROM decree_execution WHERE decree_id=? FOR UPDATE');$lock->execute([$id]);$oldStatus=$lock->fetchColumn()?:null;
            $pdo->prepare('INSERT INTO decree_execution (decree_id,status,assigned_user_id,due_at,updated_by) VALUES (?,?,?,?,?) ON DUPLICATE KEY UPDATE status=VALUES(status),assigned_user_id=VALUES(assigned_user_id),due_at=VALUES(due_at),updated_by=VALUES(updated_by)')->execute([$id,$newStatus,$assignee?:null,$dueAt,$executionUserId]);
            $pdo->prepare('INSERT INTO decree_execution_events (decree_id,actor_id,old_status,new_status,assigned_user_id,due_at,details) VALUES (?,?,?,?,?,?,?)')->execute([$id,$executionUserId,$oldStatus,$newStatus,$assignee?:null,$dueAt,mb_substr($details,0,3000)]);$pdo->commit();
        }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();error_log('Decree execution update failed: '.$e->getMessage());$_SESSION['decree_execution_error']='Не вдалося зберегти зміни виконання.';}
        if (!empty($decree['criminal_case_id']) && empty($_SESSION['decree_execution_error'])) recordCriminalCaseDocument($pdo, (int)$decree['criminal_case_id'], 'linked_decree_execution', 'Зміна виконання документа у справі', 'Для документа «' . $decree['title'] . '» встановлено статус виконання «' . $newStatus . '». ' . $details . ($dueAt ? ' Строк: ' . $dueAt . '.' : ''), $executionUserId, $assignee ? 'Відповідальний користувач #' . $assignee : null, 'decree', $id);
        header('Location: decree_view.php?id='.$id.'#execution');exit;
    }

    if ($action === 'submit_for_signatures' && (isGovernor() || canPostDecree($pdo, $decree['agency_slug']))) {
        $signersRaw = $_POST['signers'] ?? [];
        $signers = array_map('intval', (array)$signersRaw);
        $signers = array_values(array_filter($signers));

        if (!empty($signers)) {
            signature_request($pdo, 'decree', $id, $signers);
            $pdo->prepare("UPDATE decrees SET workflow_status = 'pending', required_signatures = ? WHERE id = ?")
                ->execute([count($signers), $id]);
            foreach ($signers as $sid) {
                notify($pdo, $sid, 'decree_sign', 'Документ на підпис', $decree['title'], 'decree_view.php?id=' . $id);
            }
        }
        header("Location: decree_view.php?id=" . $id); exit;
    }

    if ($action === 'publish' && ($wfStatus === 'signed' || (isGovernor() && $wfStatus === 'draft'))) {
        $pdo->prepare("UPDATE decrees SET workflow_status = 'published' WHERE id = ?")->execute([$id]);
        if (!empty($decree['criminal_case_id'])) recordCriminalCaseDocument($pdo, (int)$decree['criminal_case_id'], 'linked_decree_published', 'Опубліковано документ у справі', 'Опубліковано документ «' . $decree['title'] . '» № ' . $decree['number'] . '.', $executionUserId, 'Учасники провадження', 'decree', $id);
        header("Location: decree_view.php?id=" . $id); exit;
    }
}

$pageTitle = $decree['title'];
$active = 'decrees';
$extraHead = '<link rel="stylesheet" href="court-docket.css?v=20261208-10">';
$embed = isset($_GET['embed']) && $_GET['embed'] === '1';
if ($embed): ?><!doctype html><html lang="uk"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><link rel="stylesheet" href="style.css"><style>html,body{margin:0;background:transparent}.document-wrapper{max-width:none!important;margin:0!important;padding:0!important}.a4-sheet{box-sizing:border-box;width:210mm!important;max-width:100%;min-height:297mm;height:auto!important;aspect-ratio:auto!important;margin:0 auto!important;box-shadow:none!important;border-radius:14px} .actions-bar,.decree-linked-case,.execution-panel{display:none!important}</style><?php else: require 'includes/header.php'; endif; ?>
<?php if ($embed): ?></head><body><?php endif; ?>
?>

<script src="https://cdnjs.cloudflare.com/ajax/libs/html2canvas/1.4.1/html2canvas.min.js"></script>

<style>
    .document-wrapper { max-width: 900px; margin: 0 auto; padding: 2rem 1rem; }
    
    /* --- БЛАНК --- */
    .a4-sheet {
        width: 100%;
        aspect-ratio: 1 / 1.414;
        background-color: #ffffff;
        color: #1a1a1a;
        padding: 70px 80px;
        box-shadow: 0 20px 50px rgba(0,0,0,0.3);
        border-radius: 2px;
        position: relative;
        display: flex;
        flex-direction: column;
        font-family: "Times New Roman", Times, serif;
        box-sizing: border-box;
        overflow: hidden;
        border: 1px solid #ddd;
    }

    /* --- ПЕЧАТКА НА ФОНІ --- */
    /* Використовуємо img, щоб html2canvas гарантовано її захопив */
    .seal-bg {
        position: absolute;
        top: 50%;
        left: 50%;
        transform: translate(-50%, -50%);
        width: 80%;
        max-width: 600px;
        height: auto;
        opacity: 0.04; /* Ледь помітна */
        pointer-events: none;
        user-select: none;
        z-index: 0;
        mix-blend-mode: multiply; /* Розчиняє білий фон логотипу */
        object-fit: contain;
    }

    /* --- РАМКИ ТА ВОДЯНІ ЗНАКИ --- */
    .doc-border { position: absolute; inset: 15px; border: 2px solid #333; pointer-events: none; z-index: 1; }
    .execution-panel{max-width:900px;margin:18px auto;padding:20px;border:1px solid rgba(126,148,190,.25);border-radius:14px;background:linear-gradient(145deg,rgba(28,34,47,.96),rgba(17,21,29,.96));color:#e8ebf3}.execution-head{display:flex;align-items:center;justify-content:space-between;gap:12px}.execution-head h2{margin:0;font-size:1.15rem}.execution-badge{border-radius:999px;padding:6px 11px;font-size:.78rem;font-weight:750}.execution-badge.review{color:#f3c978;background:#6c4a192b}.execution-badge.active{color:#91b0ff;background:#4169e12b}.execution-badge.done{color:#6ee0ad;background:#179b642b}.execution-form{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px;margin-top:18px}.execution-form label{display:grid;gap:6px;color:#aeb9ca;font-size:.82rem}.execution-form label.wide{grid-column:1/-1}.execution-form input,.execution-form select,.execution-form textarea{width:100%;border:1px solid #364153;border-radius:9px;background:#111720;color:#edf0f7;padding:10px 12px;font:inherit}.execution-form textarea{min-height:76px;resize:vertical}.execution-log{display:grid;gap:10px;margin-top:18px}.execution-event{padding:12px 14px;border:1px solid rgba(126,148,190,.14);border-radius:10px;background:#ffffff05}.execution-event header{display:flex;justify-content:space-between;gap:12px;color:#96a3b8;font-size:.78rem}.execution-event p{margin:7px 0 0;color:#d4d9e3;white-space:pre-wrap}.execution-error{padding:10px 12px;border:1px solid #824851;border-radius:9px;color:#ffb5bb;margin-top:12px}
    .doc-border::before { content: ''; position: absolute; inset: 6px; border: 1px solid #c5a059; }
    .watermark { position: absolute; top: 50%; left: 50%; transform: translate(-50%, -50%) rotate(-35deg); font-size: 10rem; font-weight: 900; pointer-events: none; text-transform: uppercase; white-space: nowrap; z-index: 1; opacity: 0.04; letter-spacing: 5px; }
    .watermark.internal { color: #f59e0b; }
    .watermark.secret { color: #ef4444; }
    
    .blurred-content { filter: blur(8px); user-select: none; pointer-events: none; opacity: 0.7; position: relative; z-index: 2; }
    .no-access-overlay { position: absolute; inset: 0; display: flex; flex-direction: column; align-items: center; justify-content: center; z-index: 10; background: rgba(255,255,255,0.4); backdrop-filter: blur(2px); }
    .no-access-msg { background: #fff; padding: 2rem; border-radius: 12px; text-align: center; box-shadow: 0 10px 30px rgba(0,0,0,0.2); }

    /* --- ШАПКА ТА ТЕКСТ --- */
    .doc-header { text-align: center; position: relative; z-index: 2; margin-bottom: 30px; }
    .doc-emblem { width: 85px; height: 85px; margin: 0 auto 15px; display: block; }
    .doc-dept { font-size: 22px; font-weight: 700; letter-spacing: 2px; color: #111; text-transform: uppercase; margin-bottom: 5px; }
    .doc-sub { font-size: 13px; letter-spacing: 3px; color: #555; text-transform: uppercase; }
    .doc-meta-row { display: flex; justify-content: space-between; font-size: 15px; color: #333; margin-bottom: 30px; font-weight: 700; border-bottom: 2px solid #ccc; padding-bottom: 15px; position: relative; z-index: 2; }
    .doc-type { text-align: center; font-size: 30px; font-weight: 700; text-transform: uppercase; color: #000; margin-bottom: 10px; letter-spacing: 2px; position: relative; z-index: 2; }
    .doc-title { text-align: center; font-size: 18px; font-weight: 700; color: #222; margin-bottom: 35px; line-height: 1.4; font-style: italic; position: relative; z-index: 2; }
    .doc-body { font-size: 16px; line-height: 1.65; color: #111; text-align: justify; white-space: pre-wrap; word-break: break-word; flex: 1; position: relative; z-index: 2; }
    
    /* --- ПІДПИС ТА ПЕЧАТКА ВНИЗУ --- */
    .doc-footer { margin-top: 40px; display: flex; justify-content: space-between; align-items: flex-end; gap: 1rem; position: relative; z-index: 2; }
    .sign-block { font-size: 15px; color: #111; line-height: 1.5; font-weight: 700; }
    .sign-name { font-weight: 400; margin-top: 5px; font-size: 16px; }
    .sign-line { margin-top: 30px; border-bottom: 1px solid #333; width: 220px; position: relative; min-height: 50px; display: flex; align-items: flex-end; }
    .sign-img { max-height: 50px; max-width: 200px; object-fit: contain; position: absolute; bottom: 5px; left: 0; }
    .sign-line::after { content: 'Підпис'; position: absolute; bottom: -20px; left: 50%; transform: translateX(-50%); font-size: 11px; color: #888; font-style: normal; font-family: sans-serif; }
    .stamp { width: 140px; height: 140px; display: flex; align-items: center; justify-content: center; transform: rotate(-8deg); opacity: 0.9; }
    .stamp img { width: 100%; height: 100%; object-fit: contain; filter: grayscale(100%) contrast(120%); }

    /* --- КНОПКИ --- */
    .actions-bar { display: flex; justify-content: center; gap: 1rem; margin-top: 2rem; flex-wrap: wrap; }
    .btn-action { display: inline-flex; align-items: center; gap: 0.5rem; padding: 0.8rem 1.5rem; border-radius: 8px; font-weight: 600; font-size: 0.95rem; text-decoration: none; cursor: pointer; transition: all 0.2s; border: 1px solid transparent; font-family: inherit; }
    .btn-action.back { background: var(--bg-panel); color: var(--text-main); border-color: var(--border-light); }
    .btn-action.print { background: #f59e0b; color: #fff; }
    .btn-action.copy { background: #10b981; color: #fff; }
    .btn-action.publish { background: #3b82f6; color: #fff; }
    .btn-action.submit { background: #8b5cf6; color: #fff; }

    /* Workflow panel */
    .wf-panel { background: var(--bg-card); border: 1px solid var(--border-light); border-radius: 14px; padding: 1.5rem; margin: 2rem 0; }
    .wf-panel h3 { margin: 0 0 1rem; font-size: 1.05rem; display: flex; align-items: center; gap: 0.5rem; }
    .wf-status { display: inline-flex; align-items: center; gap: 0.4rem; padding: 0.3rem 0.8rem; border-radius: 50px; font-size: 0.75rem; font-weight: 700; text-transform: uppercase; }
    .wf-status.draft { background: rgba(107,114,128,0.15); color: #6b7280; }
    .wf-status.pending { background: rgba(245,158,11,0.15); color: #f59e0b; }
    .wf-status.signed { background: rgba(16,185,129,0.15); color: #10b981; }
    .wf-status.published { background: rgba(59,130,246,0.15); color: #3b82f6; }
    .wf-status.rejected { background: rgba(239,68,68,0.15); color: #ef4444; }
    .sig-row { display: flex; justify-content: space-between; align-items: center; padding: 0.7rem 1rem; background: var(--bg-surface); border: 1px solid var(--border-light); border-radius: 8px; margin-bottom: 0.5rem; font-size: 0.9rem; }
    .sig-row-status { padding: 0.2rem 0.6rem; border-radius: 50px; font-size: 0.7rem; font-weight: 700; text-transform: uppercase; }
    .sig-row-status.pending { background: rgba(245,158,11,0.15); color: #f59e0b; }
    .sig-row-status.signed { background: rgba(16,185,129,0.15); color: #10b981; }
    .sig-row-status.rejected { background: rgba(239,68,68,0.15); color: #ef4444; }
    .signers-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(200px, 1fr)); gap: 0.5rem; margin: 1rem 0; max-height: 280px; overflow-y: auto; }
    .signer-item { display: flex; align-items: center; gap: 0.6rem; padding: 0.6rem 0.8rem; background: var(--bg-surface); border: 1px solid var(--border-light); border-radius: 8px; cursor: pointer; }
    .signer-item:hover { border-color: var(--accent-primary); }
    .signer-item input[type=checkbox] { width: 16px; height: 16px; accent-color: var(--accent-primary); }
    .decree-linked-case{display:grid;grid-template-columns:1fr auto;gap:6px 16px;margin:18px auto;padding:15px 18px;max-width:980px;border:1px solid var(--border-light);border-radius:14px;background:var(--bg-card);color:var(--text-main)}.decree-linked-case>span{grid-column:1/-1;color:var(--text-muted);font-size:.68rem;font-weight:800;letter-spacing:.12em}.decree-linked-case strong{font-size:.95rem}.decree-linked-case a{grid-column:2;grid-row:2;color:var(--accent-primary);font-weight:700;text-decoration:none}

    @media print {
        body { background: #fff !important; }
        nav, .actions-bar, .site-footer, .no-access-overlay, .wf-panel { display: none !important; }
        .document-wrapper { margin: 0; padding: 0; }
        .a4-sheet { box-shadow: none; border: none; padding: 0; aspect-ratio: auto; }
        @page { margin: 0; size: A4 portrait; }
    }
    /* Official stationery: strong editorial hierarchy with an A4-safe content area. */
    .document-wrapper{max-width:980px;padding:24px 18px;margin:0 auto}
    .a4-sheet{width:min(210mm,100%);min-height:297mm;height:auto;aspect-ratio:auto;padding:20mm 21mm 19mm;overflow:visible;border:1px solid #d5cfbf;border-radius:2px;background:#fff;color:#111;box-shadow:0 20px 56px rgba(0,0,0,.32);font:15px/1.72 Georgia,'Times New Roman',serif}
    .a4-sheet *{color:#111}
    .doc-border{inset:8mm;border:1px solid #b7a16b}
    .doc-border::before{inset:5px;border-color:#e4dcc8}
    .seal-bg{width:64%;max-width:470px;opacity:.035;mix-blend-mode:multiply}
    .doc-header{margin-bottom:20px;padding-bottom:15px;border-bottom:2px solid #ae9252}
    .doc-emblem{width:76px;height:76px;margin:0 auto 10px;padding:5px;border:1px solid #d8cfb9;border-radius:50%;background:#fff;box-sizing:border-box}
    .doc-dept{font:700 17px/1.35 Georgia,'Times New Roman',serif;letter-spacing:.13em;color:#182238}
    .doc-sub{margin-top:5px;font:10px/1.5 system-ui,sans-serif;letter-spacing:.2em;color:#444}
    .doc-meta-row{margin-bottom:24px;padding-bottom:10px;border-bottom:1px solid #c8b47e;font:700 11px/1.5 system-ui,sans-serif;letter-spacing:.04em;color:#222}
    .doc-type{margin:4px 0 6px;font:700 26px/1.2 Georgia,'Times New Roman',serif;letter-spacing:.1em;color:#111}
    .doc-title{margin:0 0 25px;font:italic 700 16px/1.45 Georgia,'Times New Roman',serif;color:#303030}
    .doc-body{font:15px/1.78 Georgia,'Times New Roman',serif;color:#111;text-align:justify;overflow-wrap:anywhere}
    .doc-footer{margin-top:auto;padding-top:24px;border-top:1px solid #cfc8b8}
    .sign-block{font:12px/1.6 system-ui,sans-serif;color:#222}
    .sign-name{font:700 14px/1.45 Georgia,'Times New Roman',serif}
    .sign-line{width:205px;margin-top:24px;border-color:#7c7c7c}
    .stamp{width:112px;height:112px;opacity:.94}
    .stamp img{filter:grayscale(100%) contrast(125%)}
    @media(max-width:700px){.document-wrapper{padding:10px}.a4-sheet{width:100%;min-height:0;padding:15mm 12mm 14mm;font-size:14px}.doc-border{inset:5mm}.doc-dept{font-size:14px;letter-spacing:.09em}.doc-meta-row{font-size:10px;gap:12px}.doc-type{font-size:22px}.doc-body{font-size:14px}.doc-footer{gap:12px}.stamp{width:84px;height:84px}.sign-line{width:170px}}
    @media print{@page{size:A4 portrait;margin:0}body{background:#fff!important}.document-wrapper{width:210mm!important;max-width:210mm!important;margin:0!important;padding:0!important}.a4-sheet{display:flex!important;width:210mm!important;max-width:210mm!important;min-height:297mm!important;margin:0!important;padding:20mm 21mm 19mm!important;box-sizing:border-box!important;overflow:visible!important;border:0!important;border-radius:0!important;box-shadow:none!important;background:#fff!important;color:#111!important;break-after:page;print-color-adjust:exact;-webkit-print-color-adjust:exact}.a4-sheet *{color:#111!important}.doc-border{inset:8mm}.seal-bg{opacity:.035!important}.actions-bar,.decree-linked-case,.execution-panel,.wf-panel{display:none!important}}
</style><?php if ($embed): ?>
<style>.document-wrapper{max-width:none!important;margin:0!important;padding:0!important}.a4-sheet{box-sizing:border-box;width:210mm!important;max-width:100%;min-height:297mm;height:auto!important;aspect-ratio:auto!important;margin:0 auto!important;box-shadow:none!important;border-radius:14px} .actions-bar,.decree-linked-case,.execution-panel{display:none!important}</style>
<?php endif; ?>

<main class="document-wrapper">
    <div class="a4-sheet" id="documentToCopy">
        
        <!-- ПЕЧАТКА НА ФОНІ (ледь помітна) -->
        <img class="seal-bg" src="<?= htmlspecialchars($currentSeal) ?>" alt="" aria-hidden="true">


        <?php if ($watermarkText): ?><div class="watermark <?= $classification ?>"><?= $watermarkText ?></div><?php endif; ?>

        <?php if (!$canView): ?>
            <div class="no-access-overlay">
                <div class="no-access-msg">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:3rem;height:3rem;color:#ef4444;margin-bottom:1rem;"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
                    <h2>Доступ обмежено</h2>
                    <p>Цей документ має гриф <strong><?= $watermarkText ?></strong>.</p>
                </div>
            </div>
        <?php endif; ?>

        <div class="<?= $blurClass ?>" style="display:flex; flex-direction:column; height:100%; width:100%;">
            <div class="doc-border"></div>
            <div class="doc-header">
                <img src="<?= htmlspecialchars($currentSeal) ?>" class="doc-emblem" alt="Logo">
                <div class="doc-dept"><?= htmlspecialchars($blankHeader['dept']) ?></div>
                <div class="doc-sub"><?= htmlspecialchars($blankHeader['sub']) ?></div>
            </div>
            <div class="doc-meta-row">
                <span>РЕЄСТР № <?= $regNum ?></span>
                <span>ДАТА: <?= htmlspecialchars($date) ?></span>
            </div>
            <div class="doc-type"><?= $typeLabel ?></div>
            <div class="doc-title"><?= htmlspecialchars($decree['title']) ?></div>
            <div class="doc-body"><?= htmlspecialchars($decree['body']) ?></div>
            <div class="doc-footer">
                <div class="sign-block">
                    <div><?= htmlspecialchars($blankHeader['dept']) ?></div>
                    <div class="sign-name"><?= htmlspecialchars($decree['username']) ?></div>
                    <div class="sign-line">
                        <?php if (!empty($decree['signature']) && file_exists($decree['signature'])): ?>
                            <img src="<?= htmlspecialchars($decree['signature']) ?>" class="sign-img" alt="Підпис">
                        <?php endif; ?>
                    </div>
                </div>
                <div class="stamp"><img src="<?= htmlspecialchars($currentSeal) ?>" alt="Печатка"></div>
            </div>
        </div>
    </div>

    <div class="actions-bar">
        <a href="decree_agency.php?slug=<?= urlencode($decree['agency_slug']) ?>" class="btn-action back">← Назад</a>
        <button type="button" onclick="downloadPortalPdf(document.getElementById('documentToCopy'), 'decree-<?= (int)$id ?>.pdf', this)" class="btn-action print">Завантажити PDF</button>
        <button onclick="copyDocument()" class="btn-action copy">Скопіювати як зображення</button>
        <?php if ($classification === 'public' && $wfStatus === 'published'): ?><a href="document_verify.php?document_id=<?= (int)$decree['id'] ?>" class="btn-action">Перевірити версію</a><?php endif; ?>
    </div>
    <?php if($canView&&$linkedCase): ?><section class="decree-linked-case"><span><?= htmlspecialchars($linkedCaseKind) ?></span><strong><?= htmlspecialchars($linkedCaseDisplay) ?></strong><a href="<?= htmlspecialchars($linkedCaseHref) ?>">Відкрити матеріали →</a></section><?php endif; ?>

    <?php if ($canView): ?>
        <?php $executionError=$_SESSION['decree_execution_error']??''; unset($_SESSION['decree_execution_error']); ?>
        <section class="execution-panel" id="execution">
            <div class="execution-head"><h2>Контроль виконання</h2><span class="execution-badge <?= htmlspecialchars($executionStatusClass[$execution['status']]??'review') ?>"><?= htmlspecialchars($executionStatusLabels[$execution['status']]??$execution['status']) ?></span></div>
            <p style="color:var(--text-muted);margin:.65rem 0 0">Відповідальний: <strong><?= htmlspecialchars($execution['assignee_name']??'Не призначено') ?></strong> · Строк: <strong><?= $execution['due_at']?htmlspecialchars(decree_execution_time($execution['due_at'])):'Не встановлено' ?></strong></p>
            <?php if ($executionError): ?><div class="execution-error"><?= htmlspecialchars($executionError) ?></div><?php endif; ?>
            <?php if ($canManageExecution): ?>
                <form method="post" class="execution-form"><input type="hidden" name="csrf" value="<?= htmlspecialchars(csrf_token()) ?>"><input type="hidden" name="action" value="update_execution">
                    <label>Статус<select name="execution_status"><option value="under_review" <?= $execution['status']==='under_review'?'selected':'' ?>>На розгляді</option><option value="executing" <?= $execution['status']==='executing'?'selected':'' ?>>Виконується</option><option value="completed" <?= $execution['status']==='completed'?'selected':'' ?>>Виконано</option></select></label>
                    <label>Відповідальний працівник<select name="assigned_user_id"><option value="">Не призначено</option><?php foreach($executionAssignees as $assignee): ?><option value="<?= (int)$assignee['id'] ?>" <?= (int)$execution['assigned_user_id']===(int)$assignee['id']?'selected':'' ?>><?= htmlspecialchars($assignee['username']) ?> · #<?= (int)$assignee['id'] ?></option><?php endforeach; ?></select></label>
                    <label>Строк виконання · Київ<input type="datetime-local" name="execution_due_at" value="<?= $execution['due_at']?htmlspecialchars((new DateTimeImmutable($execution['due_at'],new DateTimeZone(date_default_timezone_get())))->setTimezone(new DateTimeZone('Europe/Kyiv'))->format('Y-m-d\\TH:i')):'' ?>"></label>
                    <label class="wide">Запис до журналу змін<textarea name="execution_details" required minlength="3" maxlength="3000" placeholder="Що зроблено або чому змінено строк чи статус"></textarea></label>
                    <div class="wide"><button class="btn-action submit" type="submit">Зберегти зміни</button></div>
                </form>
            <?php endif; ?>
            <?php if ($executionEvents): ?><div class="execution-log"><?php foreach($executionEvents as $event): ?><article class="execution-event"><header><strong><?= htmlspecialchars($event['actor_name']) ?></strong><time><?= htmlspecialchars(decree_execution_time($event['created_at'])) ?></time></header><p><strong><?= htmlspecialchars($executionStatusLabels[$event['new_status']]??$event['new_status']) ?></strong><?php if($event['assignee_name']): ?> · Відповідальний: <?= htmlspecialchars($event['assignee_name']) ?><?php endif; ?><?php if($event['due_at']): ?> · До <?= htmlspecialchars(decree_execution_time($event['due_at'])) ?><?php endif; ?><br><?= htmlspecialchars($event['details']) ?></p></article><?php endforeach; ?></div><?php endif; ?>
        </section>
    <?php endif; ?>

    <!-- WORKFLOW PANEL -->
    <div class="wf-panel">
        <h3>
            <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.75"><path d="M20 19.5v.5a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1v-4.5"/><path d="M18 2l4 4-9.5 9.5H8v-4.5z"/></svg>
            Статус підписання:
            <span class="wf-status <?= htmlspecialchars($wfStatus) ?>">
                <?= ['draft'=>'Чернетка','pending'=>'На підписі','signed'=>'Підписано','published'=>'Опубліковано','rejected'=>'Відхилено'][$wfStatus] ?? $wfStatus ?>
            </span>
        </h3>

        <?php if ($sigStatus['total'] > 0): ?>
            <div style="font-size:0.85rem; color:var(--text-muted); margin-bottom:0.8rem;">
                Підписали: <?= $sigStatus['signed'] ?> / <?= $sigStatus['total'] ?>
            </div>
            <?php foreach ($sigStatus['rows'] as $row): ?>
                <div class="sig-row">
                    <div>
                        <strong><?= htmlspecialchars($row['username']) ?></strong>
                        <?php if (!empty($row['signature_path']) && is_file($row['signature_path'])): ?><div class="wf-signed-mark"><img src="<?= htmlspecialchars($row['signature_path']) ?>" alt="Електронний підпис <?= htmlspecialchars($row['username']) ?>"></div><?php endif; ?>
                        <?php if (!empty($row['comment'])): ?>
                            <div style="font-size:0.78rem; color:var(--text-muted); margin-top:0.2rem;"><?= htmlspecialchars($row['comment']) ?></div>
                        <?php endif; ?>
                    </div>
                    <span class="sig-row-status <?= htmlspecialchars($row['status']) ?>">
                        <?= ['pending'=>'Очікує','signed'=>'Підписано','rejected'=>'Відхилено'][$row['status']] ?>
                    </span>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>

        <?php if ($wfStatus === 'draft' && (isGovernor() || canPostDecree($pdo, $decree['agency_slug']))): ?>
            <form method="POST" style="margin-top:1rem;">
                <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
                <input type="hidden" name="action" value="submit_for_signatures">
                <p style="font-size:0.85rem; color:var(--text-muted); margin-bottom:0.7rem;">Оберіть, хто має підписати документ:</p>
                <div class="signers-grid">
                    <?php
                    $candidates = [];
                    try {
                        $cStmt = $pdo->query("SELECT id, username FROM users WHERE role = 'governor' OR role_id IN (SELECT id FROM roles WHERE can_judge_cases = 1 OR can_create_decrees = 1) ORDER BY username");
                        $candidates = $cStmt->fetchAll();
                    } catch (PDOException $e) {}
                    foreach ($candidates as $c):
                    ?>
                        <label class="signer-item">
                            <input type="checkbox" name="signers[]" value="<?= (int)$c['id'] ?>">
                            <?= htmlspecialchars($c['username']) ?>
                        </label>
                    <?php endforeach; ?>
                </div>
                <button type="submit" class="btn-action submit">Відправити на підпис</button>
            </form>
        <?php elseif ($wfStatus === 'signed'): ?>
            <form method="POST" style="margin-top:1rem;">
                <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
                <input type="hidden" name="action" value="publish">
                <button type="submit" class="btn-action publish">Опублікувати документ</button>
            </form>
        <?php endif; ?>

        <?php if ($canReviewMotion && $wfStatus === 'pending'): ?>
            <section class="execution-panel motion-review" id="motion-review">
                <div class="execution-head"><h2>Клопотання на розгляд суду</h2><span class="execution-badge review">Очікує підпису</span></div>
                <p>Рівень суду: <strong><?= htmlspecialchars(['federal'=>'Федеральний суд','appellate'=>'Апеляційний суд','supreme'=>'Верховний суд'][$decree['court_level']??'federal']??'Федеральний суд') ?></strong></p>
                <?php foreach($sigStatus['rows'] as $motionSignature): if((int)$motionSignature['signer_id']!==$executionUserId||$motionSignature['status']!=='pending')continue; ?>
                    <?php if($motionSignerPath&&is_file($motionSignerPath)): ?><div class="motion-signature-preview"><img src="<?= htmlspecialchars($motionSignerPath) ?>" alt="Ваш збережений підпис"><span>Буде додано ваш збережений підпис до профілю</span></div><form method="post"><input type="hidden" name="csrf" value="<?= htmlspecialchars(csrf_token()) ?>"><input type="hidden" name="action" value="sign_motion"><input type="hidden" name="signature_id" value="<?= (int)$motionSignature['id'] ?>"><button class="btn-action submit" type="submit">Підписати клопотання</button></form><?php else: ?><p class="execution-error">Додайте зображення підпису у профілі, щоб підписати клопотання.</p><?php endif; ?>
                <?php endforeach; ?>
                <?php if(!empty($_SESSION['decree_motion_error'])): ?><p class="execution-error"><?= htmlspecialchars((string)$_SESSION['decree_motion_error']) ?></p><?php unset($_SESSION['decree_motion_error']); endif; ?>
            </section>
        <?php endif; ?>

        <?php if ($canSign): ?>
            <p style="font-size:0.85rem; color:var(--text-muted); margin-top:1rem;">
                Ви маєте підписати цей документ — <a href="signature_flow.php" style="color:var(--accent-light);">перейти до черги</a>.
            </p>
        <?php endif; ?>
    </div>
</main>

<script>
async function copyDocument() {
    const element = document.getElementById('documentToCopy');
    const btns = document.querySelectorAll('.btn-action.copy');
    btns.forEach(btn => {
        btn.dataset.originalHtml = btn.innerHTML; btn.innerHTML = 'Обробка...';
        btn.disabled = true;
    });
    try {
        // scale: 3 робить картинку чіткою, useCORS дозволяє завантажувати зовнішні логотипи
        const canvas = await html2canvas(element, { scale: 3, useCORS: true, backgroundColor: '#ffffff', ignoreElements: (el) => el.classList.contains('btn-action') });
        canvas.toBlob(async function(blob) {
            try {
                const item = new ClipboardItem({ "image/png": blob });
                await navigator.clipboard.write([item]);
                window.showToast('Документ скопійовано як зображення.', 'success');
            } catch (err) { window.showToast('Не вдалося скопіювати документ.', 'error'); }
            finally { btns.forEach(btn => { btn.innerHTML = btn.dataset.originalHtml || 'Скопіювати як зображення'; delete btn.dataset.originalHtml; btn.disabled = false; }); }
        }, 'image/png');
    } catch (err) {
        window.showToast('Не вдалося створити зображення документа.', 'error');
        btns.forEach(btn => { btn.innerHTML = btn.dataset.originalHtml || 'Скопіювати як зображення'; delete btn.dataset.originalHtml; btn.disabled = false; }); }
}
</script>

<?php if ($embed): ?><script>addEventListener('load',()=>parent.postMessage({type:'court-paper-height',height:document.documentElement.scrollHeight},location.origin));</script></body></html><?php else: require 'includes/footer.php'; endif; ?>
</body>
</html>



