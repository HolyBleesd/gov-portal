<?php
require 'db.php';
require_once __DIR__ . '/includes/court_docket.php';
require_once __DIR__ . '/includes/decree_execution.php';
require_once __DIR__ . '/includes/criminal_case_workflow.php';
ensureCriminalCaseWorkflowSchema($pdo);
if (!$pdo->query("SHOW COLUMNS FROM warrants LIKE 'review_route'")->fetch()) {
    $pdo->exec("ALTER TABLE warrants ADD COLUMN review_route VARCHAR(16) NOT NULL DEFAULT 'court'");
}
require_once __DIR__ . '/includes/criminal_case_workflow.php';

if (!isLoggedIn()) { header("Location: auth.php?mode=login"); exit; }
if (!isset($_GET['id'])) { header("Location: warrants.php"); exit; }

$id = (int)$_GET['id'];
$stmt = $pdo->prepare("SELECT w.*, 
    u1.username AS req_name, u1.signature AS req_sig,
    u2.username AS pros_name, u2.signature AS pros_sig,
    u3.username AS judge_name, u3.signature AS judge_sig,
    u4.username AS exec_name,
    c.status AS case_status, c.author_id AS case_author_id
    FROM warrants w
    LEFT JOIN criminal_cases c ON c.id = w.case_id
    LEFT JOIN users u1 ON w.requested_by = u1.id
    LEFT JOIN users u2 ON w.prosecutor_id = u2.id
    LEFT JOIN users u3 ON w.judge_id = u3.id
    LEFT JOIN users u4 ON w.executed_by = u4.id
    WHERE w.id = ?");
$stmt->execute([$id]);
$w = $stmt->fetch();
if (!$w) { die("Ордер не знайдено."); }
$reviewRoute = in_array(($w['review_route'] ?? 'court'), ['court','prosecutor'], true) ? (string)($w['review_route'] ?? 'court') : 'court';
$warrantIssuerSlug = $reviewRoute;
$warrantIssuerMeta = agency_meta($warrantIssuerSlug);
$warrantIssuerTitle = $reviewRoute === 'prosecutor' ? 'OFFICE OF THE PROSECUTOR OF SAN ANDREAS' : 'COURT OF SAN ANDREAS';
$warrantIssuerSubtitle = $reviewRoute === 'prosecutor' ? 'PROSECUTORIAL WARRANT AUTHORIZATION' : 'JUDICIAL WARRANT AUTHORIZATION';
$warrantSeal = (string)($warrantIssuerMeta['seal'] ?? '');
$caseReadOnly = ($w['case_status'] ?? null) === 'closed';

$currentUid = (int)$_SESSION['user_id'];
$isRequester = $currentUid == $w['requested_by'];
$isFormerCaseCreator = false;
if (!empty($w['case_id']) && (int)($w['case_author_id'] ?? 0) === $currentUid) {
    $isFormerCaseCreator = !userIsCurrentCaseCustodian($pdo, ['id'=>(int)$w['case_id'],'author_id'=>(int)$w['case_author_id']], $currentUid);
}

// Перевірка ролей Генпрокурора, Заступника або Губернатора
$isGenPros = false;
if (isLoggedIn()) {
    $myRoles = array_map(fn($r) => mb_strtolower(trim($r['name'])), getUserRoles($pdo, $currentUid));
    if (in_array('генеральний прокурор', $myRoles, true) || in_array('заступник генерального прокурора', $myRoles, true)) {
        $isGenPros = true;
    }
}

$canApprove = !$isFormerCaseCreator && $reviewRoute === 'prosecutor' && (canPostDecree($pdo, 'prosecutor') || $isGenPros);
$canJudge = !$isFormerCaseCreator && $reviewRoute === 'court' && isCourtJudge();
$canExecute = !$isFormerCaseCreator && ((!empty($w['judge_id']) && $reviewRoute === 'court') || (!empty($w['prosecutor_id']) && $reviewRoute === 'prosecutor')) && (isGovernor() || canPostDecree($pdo, 'fib') || canPostDecree($pdo, 'lspd') || canPostDecree($pdo, 'lscsd') || canPostDecree($pdo, 'prosecutor'));

$canView = $isRequester || $canApprove || $canJudge || $canExecute;
if (!$canView) { court_render_access_page('Доступ до ордера обмежено', 'Відомості ордера доступні заявнику, суду, прокуратурі та уповноваженому відомству.', 403, 'warrants.php', 'До реєстру ордерів'); }

/* Автоматичне прострочення */
if (!$caseReadOnly && $w['status'] === 'approved' && $w['expires_at'] && strtotime($w['expires_at']) < time()) {
    $pdo->prepare("UPDATE warrants SET status='expired' WHERE id=?")->execute([$id]);
    if (!empty($w['case_id'])) recordCriminalCaseDocument($pdo, (int)$w['case_id'], 'warrant_expired', 'Строк дії ордера завершився', 'Строк дії ордера щодо ' . $w['target_name'] . ' завершився; документ позначено як прострочений.', null, 'Матеріали справи', 'warrant', $id);
    $w['status'] = 'expired';
}

/* ====== ОБРОБКА ДІЙ ====== */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && csrf_check($_POST['csrf'] ?? null) && !$caseReadOnly) {
    $action = (string)($_POST['action'] ?? '');
    $comment = trim((string)($_POST['comment'] ?? ''));
    if ($reviewRoute === 'prosecutor' && in_array($action, ['prosecutor_approve','prosecutor_reject'], true) && $canApprove && $w['status'] === 'pending') {
        $newStatus = $action === 'prosecutor_approve' ? 'approved' : 'rejected';
        if ($newStatus === 'rejected' && $comment === '') { http_response_code(422); die('Для відмови зазначте обґрунтування.'); }
        $hours=max(1,min(720,(int)($_POST['hours']??24)));
        $expires=$newStatus==='approved'?date('Y-m-d H:i:s',time()+$hours*3600):null;
        $st=$pdo->prepare("UPDATE warrants SET status=?,prosecutor_id=?,prosecutor_comment=?,prosecutor_at=NOW(),expires_at=?,exec_agencies=? WHERE id=? AND status='pending' AND review_route='prosecutor'");
        $st->execute([$newStatus,$currentUid,$comment,$expires,$newStatus==='approved'?'prosecutor':'',$id]);
        if ($st->rowCount() !== 1) { http_response_code(409); die('Запит уже розглянуто. Оновіть сторінку.'); }
        if (!empty($w['case_id'])) recordCriminalCaseDocument($pdo,(int)$w['case_id'],$newStatus==='approved'?'warrant_prosecutor_approved':'warrant_prosecutor_rejected',$newStatus==='approved'?'Прокуратура видала ордер':'Прокуратура відхилила запит','Рішення прокуратури щодо ордера на '.$w['target_name'].'. Обґрунтування: '.($comment?:$w['reason']),$currentUid,'Заявник','warrant',$id);
        notify($pdo,(int)$w['requested_by'],'warrant_status',$newStatus==='approved'?'Ордер видано прокуратурою':'Ордер відхилено прокуратурою',$w['target_name'],'warrant_view.php?id='.$id);
    } elseif ($reviewRoute === 'court' && in_array($action,['judge_approve','judge_reject'],true) && $canJudge && $w['status']==='pending' && empty($w['judge_id'])) {
        $newStatus=$action==='judge_approve'?'approved':'rejected';
        if ($newStatus==='rejected' && $comment==='') { http_response_code(422); die('Для відмови зазначте обґрунтування.'); }
        $agencies=[];
        if ($newStatus==='approved') {
            $allowed=['fib','lspd','lscsd','usss','san_guard','prosecutor'];
            $submitted=$_POST['agencies']??[];
            if(!is_array($submitted))$submitted=[];
            $agencies=array_values(array_unique(array_filter(array_map('strval',$submitted),static fn($v)=>in_array($v,$allowed,true))));
            if(!$agencies){http_response_code(422);die('Оберіть хоча б один орган для виконання.');}
        }
        $hours=max(1,min(720,(int)($_POST['hours']??24)));
        $expires=$newStatus==='approved'?date('Y-m-d H:i:s',time()+$hours*3600):null;
        $st=$pdo->prepare("UPDATE warrants SET status=?,judge_id=?,judge_comment=?,judge_at=NOW(),expires_at=?,exec_agencies=? WHERE id=? AND status='pending' AND review_route='court' AND judge_id IS NULL");
        $st->execute([$newStatus,$currentUid,$comment,$expires,implode(',',$agencies),$id]);
        if($st->rowCount()!==1){http_response_code(409);die('Запит уже розглянуто. Оновіть сторінку.');}
        if(!empty($w['case_id']))recordCriminalCaseDocument($pdo,(int)$w['case_id'],$newStatus==='approved'?'warrant_judge_approved':'warrant_judge_rejected',$newStatus==='approved'?'Суд видав ордер':'Суд відмовив у видачі ордера','Судове рішення щодо '.$w['target_name'].'. Обґрунтування: '.($comment?:$w['reason']),$currentUid,'Заявник','warrant',$id);
        notify($pdo,(int)$w['requested_by'],$newStatus==='approved'?'Ордер затверджено судом':'У видачі ордера відмовлено',$w['target_name'],'warrant_view.php?id='.$id);
    } elseif ($action==='execute' && $canExecute && $w['status']==='approved' && (!empty($w['judge_id']) || ($reviewRoute==='prosecutor' && !empty($w['prosecutor_id']))) && !empty($w['expires_at']) && strtotime($w['expires_at'])>time()) {
        $agency=(string)(agency_slug_for_user($pdo,$currentUid)??'');
        $allowed=array_filter(array_map('trim',explode(',',(string)$w['exec_agencies'])));
        if(!in_array($agency,$allowed,true)) {http_response_code(403);die('Ваше відомство не зазначене в ордері.');}
        if($comment===''){http_response_code(422);die('Додайте звіт про виконання.');}
        $st=$pdo->prepare("UPDATE warrants SET status='executed',executed_by=?,executed_at=NOW(),execution_note=? WHERE id=? AND status='approved' AND judge_id IS NOT NULL AND expires_at>NOW()");
        $st->execute([$currentUid,$comment,$id]);
        if($st->rowCount()!==1){http_response_code(409);die('Ордер уже виконано або він прострочений.');}
        if(!empty($w['case_id']))recordCriminalCaseDocument($pdo,(int)$w['case_id'],'warrant_executed','Виконання ордера','Ордер щодо '.$w['target_name'].' виконано. '.$comment,$currentUid,'Матеріали справи','warrant',$id);
    } else {
        http_response_code(403); die('Дія недоступна для вашої ролі або поточного статусу ордера.');
    }
    header("Location: warrant_view.php?id=".$id); exit;
}

$pageTitle = 'Ордер #' . str_pad($id, 4, '0', STR_PAD_LEFT);
$active = 'warrants';
require 'includes/header.php';
?>

<script src="https://cdnjs.cloudflare.com/ajax/libs/html2canvas/1.4.1/html2canvas.min.js"></script>

<style>
    .wv-layout { display: grid; grid-template-columns: 1fr 380px; gap: 1.5rem; max-width: 1300px; margin: 2.5rem auto; padding: 0 1.5rem; align-items: flex-start; }
    @media (max-width: 1100px) { .wv-layout { grid-template-columns: 1fr; } }

    /* ================= БЛАНК ОРДЕРА ================= */
    .wv-paper-wrapper { position: relative; }
    .wv-document {
        background: #FCFCFA; color: #1a1a1a; padding: 60px 70px;
        border: 1px solid #D4D9E0; border-radius: 2px;
        box-shadow: 0 25px 50px -12px rgba(0,0,0,0.25);
        position: relative; font-family: "Times New Roman", Times, serif;
        overflow: hidden; display: flex; flex-direction: column;
        min-height: 850px;
    }
    .wv-doc-border { position: absolute; inset: 15px; border: 2px solid #1a1a1a; pointer-events: none; z-index: 1; }
    .wv-doc-border::before { content: ''; position: absolute; inset: 6px; border: 1px solid #C9962B; }
    
    .wv-doc-watermark { display:none !important; }
    .wv-document { background-color:#fffdf7; background-image:radial-gradient(ellipse at 50% 12%,rgba(190,160,91,.09),transparent 42%),url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='220' height='220' viewBox='0 0 220 220'%3E%3Cg fill='none' stroke='%23b79a5a' stroke-opacity='.12' stroke-width='1'%3E%3Cpath d='M110 10c17 25 37 25 62 0-5 30 8 50 38 62-30 12-43 32-38 62-25-25-45-25-62 0-17-25-37-25-62 0 5-30-8-50-38-62 30-12 43-32 38-62 25 25 45 25 62 0Z'/><circle cx='110' cy='110' r='48'/><circle cx='110' cy='110' r='34'/><path d='M110 54v112M54 110h112M70 70l80 80M150 70l-80 80'/></g%3E%3C/svg%3E"); background-size:auto,220px 220px; }
    .wv-document:after { content:''; position:absolute; inset:24px; border:1px solid rgba(183,154,90,.24); pointer-events:none; z-index:1; }
    .wv-doc-head { border-bottom:2px solid #b79a5a; }
    .wv-doc-title h1 { letter-spacing:7px; }
    .wv-doc-block { background:rgba(255,255,255,.72); border-left-color:#b79a5a; border-top:1px solid rgba(183,154,90,.22); }
    .wv-doc-footer { border-top-color:#b79a5a; }
    .wv-doc-stamp { display:flex; flex-direction:column; align-items:center; gap:4px; }
    .wv-doc-stamp img { width:122px; height:122px; }


    .wv-doc-head { text-align: center; position: relative; z-index: 2; margin-bottom: 20px; padding-bottom: 20px; border-bottom: 1px solid #ccc; }
    .wv-doc-head img { width: 90px; height: 90px; object-fit: contain; margin-bottom: 15px; }
    .wv-doc-head h2 { margin: 0; font-size: clamp(16px,2vw,22px); letter-spacing: clamp(1px,.3vw,3px); text-transform: uppercase; color: #111; font-weight: 700; font-family: 'Inter', sans-serif; overflow-wrap: anywhere; }
    .wv-doc-head p { margin: 5px 0 0; font-size: 12px; letter-spacing: 4px; text-transform: uppercase; color: #666; font-family: 'Inter', sans-serif; }

    .wv-doc-meta { display: flex; justify-content: space-between; font-size: 14px; font-weight: 700; font-family: 'Inter', sans-serif; color: #333; padding-bottom: 15px; position: relative; z-index: 2; }
    
    .wv-doc-title { text-align: center; position: relative; z-index: 2; margin-bottom: 40px; }
    .wv-doc-title h1 { margin: 0 0 10px; font-size: 34px; letter-spacing: 4px; text-transform: uppercase; color: #000; font-family: 'Times New Roman', serif; }
    .wv-doc-title h3 { margin: 0; font-size: 18px; font-style: italic; color: #444; font-weight: 400; }

    .wv-doc-content { position: relative; z-index: 2; font-size: 16px; line-height: 1.7; flex: 1; color: #222; }
    .wv-doc-content p { margin-bottom: 15px; }
    .wv-doc-content strong { font-family: 'Inter', sans-serif; font-size: 14px; text-transform: uppercase; letter-spacing: 1px; color: #000; }
    
    .wv-doc-block { background: #fff; padding: 20px; border-left: 4px solid #1a1a1a; margin: 25px 0; box-shadow: 0 2px 10px rgba(0,0,0,0.02); }
    .wv-doc-block p { margin-bottom: 0; }

    .wv-doc-footer { display: flex; justify-content: space-between; align-items: flex-end; position: relative; z-index: 2; margin-top: 50px; border-top: 2px solid #1a1a1a; padding-top: 30px; }
    .wv-sig-group { display: flex; flex-direction: column; gap: 30px; }
    
    .wv-doc-sign { text-align: left; position: relative; }
    .wv-doc-sign .label { font-size: 11px; color: #666; margin-bottom: 5px; text-transform: uppercase; font-family: 'Inter', sans-serif; letter-spacing: 1px; }
    .wv-doc-sign .sig-img-wrap { height: 50px; display: flex; align-items: flex-end; margin-bottom: 5px; }
    .wv-doc-sign .sig-img-wrap img { max-height: 50px; max-width: 200px; object-fit: contain; }
    .wv-doc-sign .name { font-size: 16px; font-weight: 700; border-bottom: 1px solid #333; padding-bottom: 5px; min-width: 220px; display: inline-block; font-family: 'Times New Roman', serif; }
    
    .wv-doc-stamp { position: relative; text-align: right; }
    .wv-doc-stamp img { width: 140px; height: 140px; object-fit: contain; transform: rotate(-8deg); opacity: 0.9; mix-blend-mode: multiply; }
    
    /* Статус-печатка (якщо виконано/відхилено) */
    .wv-status-stamp {
        position: absolute; top: 40%; left: 50%; transform: translate(-50%, -50%) rotate(-15deg);
        padding: 10px 30px; border: 4px solid; border-radius: 8px;
        font-size: 2.5rem; font-weight: 900; text-transform: uppercase; letter-spacing: 5px;
        opacity: 0.3; pointer-events: none; z-index: 3; font-family: 'Inter', sans-serif; white-space: nowrap;
    }
    .wv-status-stamp.executed { color: #10b981; border-color: #10b981; }
    .wv-status-stamp.rejected, .wv-status-stamp.expired { color: #ef4444; border-color: #ef4444; }

    /* Кнопки поверх бланка */
    .wv-float-actions { position: absolute; top: 25px; right: 25px; z-index: 10; display: flex; gap: 0.5rem; }
    .wv-float-btn {
        background: #fff; border: 1px solid #ccc; border-radius: 6px; padding: 8px;
        cursor: pointer; color: #333; display: flex; align-items: center; justify-content: center;
        box-shadow: 0 2px 8px rgba(0,0,0,0.1); transition: all 0.2s;
    }
    .wv-float-btn:hover { background: #f0f0f0; color: #000; transform: translateY(-2px); }

    /* ================= ПАНЕЛЬ УПРАВЛІННЯ ================= */
    .wv-side { display: flex; flex-direction: column; gap: 1rem; position: sticky; top: 100px; }
    .wv-card { background: var(--bg-card); border: 1px solid var(--border-light); border-radius: 14px; padding: 1.5rem; box-shadow: var(--shadow-sm); }
    .wv-card h3 { font-size: 1.05rem; margin: 0 0 1rem; display: flex; align-items: center; gap: 0.5rem; border-bottom: 1px solid var(--border-light); padding-bottom: 0.8rem; font-family: var(--font-heading); }
    
    .wv-badge { display: inline-block; padding: 0.3rem 0.8rem; border-radius: 50px; font-size: 0.75rem; font-weight: 700; text-transform: uppercase; margin-left: auto; font-family: 'Inter', sans-serif; }
    .wv-badge.pending { background: rgba(245,158,11,0.15); color: #f59e0b; }
    .wv-badge.approved { background: rgba(16,185,129,0.15); color: #10b981; }
    .wv-badge.rejected { background: rgba(239,68,68,0.15); color: #ef4444; }
    .wv-badge.executed { background: rgba(59,130,246,0.15); color: #3b82f6; }
    .wv-badge.expired  { background: rgba(107,114,128,0.15); color: #6b7280; }

    .wv-info-row { display: flex; justify-content: space-between; font-size: 0.87rem; margin-bottom: 0.6rem; font-family: 'Inter', sans-serif; }
    .wv-info-row span:first-child { color: var(--text-muted); }
    .wv-info-row span:last-child { font-weight: 600; color: var(--text-main); text-align: right; }
    
    .wv-form textarea { width: 100%; padding: 0.8rem; background: var(--bg-input); border: 1px solid var(--border-default); border-radius: 8px; color: var(--text-main); font-family: inherit; font-size: 0.87rem; margin-bottom: 1rem; resize: vertical; min-height: 80px; }
    .wv-form textarea:focus { border-color: var(--accent-primary); outline: none; box-shadow: 0 0 0 3px var(--accent-ring); }
    .wv-form input[type="number"] { width: 100%; padding: 0.8rem; background: var(--bg-input); border: 1px solid var(--border-default); border-radius: 8px; color: var(--text-main); font-family: inherit; font-size: 0.87rem; margin-bottom: 1rem; }
    
    .wv-checkboxes { display: grid; grid-template-columns: 1fr 1fr; gap: 0.5rem; margin-bottom: 1rem; }
    .wv-checkbox-label { display: flex; align-items: center; gap: 0.5rem; font-size: 0.85rem; color: var(--text-main); cursor: pointer; background: var(--bg-surface); padding: 0.6rem; border-radius: 8px; border: 1px solid var(--border-light); transition: 0.2s; }
    .wv-checkbox-label:hover { border-color: var(--accent-primary); }
    .wv-checkbox-label input { accent-color: var(--accent-primary); width: 16px; height: 16px; }
    
    .wv-btn { width: 100%; padding: 0.8rem; border-radius: 8px; font-size: 0.9rem; font-weight: 600; cursor: pointer; border: 1px solid transparent; font-family: inherit; display: flex; justify-content: center; align-items: center; gap: 0.5rem; transition: all 0.2s; margin-bottom: 0.5rem; }
    .wv-btn.approve { background: #10b981; color: #fff; }
    .wv-btn.approve:hover { background: #059669; }
    .wv-btn.reject { background: #ef4444; color: #fff; }
    .wv-btn.reject:hover { background: #dc2626; }
    .wv-btn.execute { background: #3b82f6; color: #fff; }
    .wv-btn.execute:hover { background: #2563eb; }
    
    .wv-comment-box { background: var(--bg-surface); border-left: 3px solid var(--border-default); padding: 1rem; margin-top: 1rem; font-size: 0.87rem; color: var(--text-secondary); border-radius: 0 8px 8px 0; line-height: 1.5; }
    .wv-comment-box strong { color: var(--text-main); display: block; margin-bottom: 0.3rem; font-size: 0.8rem; text-transform: uppercase; letter-spacing: 0.5px; }

    @media print {
        nav, .wv-side, .site-footer, .wv-float-actions { display: none !important; }
        .wv-layout { display: block; margin: 0; padding: 0; }
        .wv-document { box-shadow: none; border: none; padding: 0; min-height: auto; }
        @page { margin: 0; size: A4 portrait; }
    }
</style>

<main class="wv-layout">
    <div class="wv-paper-wrapper">
        <!-- БЛАНК -->
        <article class="wv-document" id="warrantToCopy">
            <div class="wv-doc-border"></div>
            <div class="wv-doc-watermark"><?= $warrantIssuerSlug === 'prosecutor' ? 'PROSECUTOR' : 'COURT' ?></div>
            
            <?php if ($w['status'] === 'executed'): ?>
                <div class="wv-status-stamp executed">EXECUTED</div>
            <?php elseif ($w['status'] === 'rejected' || $w['status'] === 'expired'): ?>
                <div class="wv-status-stamp rejected"><?= $w['status'] === 'expired' ? 'EXPIRED' : 'REJECTED' ?></div>
            <?php endif; ?>

            <div class="wv-doc-head">
                <?php if ($warrantSeal !== ''): ?><img src="<?= htmlspecialchars($warrantSeal, ENT_QUOTES, 'UTF-8') ?>" alt="Печатка <?= htmlspecialchars($warrantIssuerMeta['title'] ?? 'уповноваженого органу', ENT_QUOTES, 'UTF-8') ?>"><?php endif; ?>
                <h2><?= htmlspecialchars($warrantIssuerTitle, ENT_QUOTES, 'UTF-8') ?></h2>
                <p><?= htmlspecialchars($warrantIssuerSubtitle, ENT_QUOTES, 'UTF-8') ?></p>
            </div>

            <div class="wv-doc-meta">
                <span>WARRANT № <?= str_pad($id, 6, '0', STR_PAD_LEFT) ?></span>
                <span>DATE: <?= htmlspecialchars(decree_execution_time($w['created_at'], 'd.m.Y')) ?></span>
            </div>

            <div class="wv-doc-title">
                <h1>ОРДЕР</h1>
                <h3><?= ['search'=>'На проведення обшуку','arrest'=>'На арешт особи','arrest_search'=>'На арешт та обшук','immunity'=>'На зняття недоторканності'][$w['type']] ?? 'Ордер' ?></h3>
            </div>

            <div class="wv-doc-content">
                <p><strong>ЦІЛЬ ОРДЕРА:</strong><br> <?= htmlspecialchars($w['target_name']) ?></p>
                <p><strong>ІНІЦІАТОР:</strong><br> <?= htmlspecialchars($w['req_name']) ?> (<?= agency_meta(agency_slug_for_user($pdo, $w['requested_by']))['title'] ?>)</p>
                <?php if ($w['case_id']): 
                    $caseNum = $pdo->query("SELECT case_number FROM criminal_cases WHERE id = " . (int)$w['case_id'])->fetchColumn();
                    if ($caseNum): ?>
                        <p><strong>ПОВ'ЯЗАНА СПРАВА:</strong><br> <?= htmlspecialchars($caseNum) ?></p>
                    <?php endif;
                endif; ?>
                
                <div class="wv-doc-block">
                    <strong>ОБҐРУНТУВАННЯ:</strong><br>
                    <?= nl2br(htmlspecialchars($w['reason'])) ?>
                </div>

                <?php if ($w['status'] === 'approved' || $w['status'] === 'executed'): ?>
                    <p>
                        <strong>НА ПІДСТАВІ ВИЩЕЗАЗНАЧЕНОГО,</strong> уповноваженим органам надається дозвіл на проведення відповідних дій.<br><br>
                        <strong>ДОЗВОЛЕНІ ПІДРОЗДІЛИ:</strong> <?= !empty($w['exec_agencies']) ? htmlspecialchars(implode(', ', array_map(fn($s) => agency_meta($s)['title'], explode(',', $w['exec_agencies'])))) : 'Всі правоохоронні органи' ?>.<br>
                        <strong>ТЕРМІН ДІЇ:</strong> до <?= $w['expires_at'] ? date('d.m.Y H:i', strtotime($w['expires_at'])) : '—' ?>.
                    </p>
                <?php endif; ?>
            </div>

            <div class="wv-doc-footer">
                <div class="wv-sig-group">
                    <?php if ($w['pros_name']): ?>
                        <div class="wv-doc-sign">
                            <div class="label">АВТОРИЗОВАНО ПРОКУРАТУРОЮ</div>
                            <?php if ($w['pros_sig'] && file_exists($w['pros_sig'])): ?>
                                <div class="sig-img-wrap"><img src="<?= htmlspecialchars($w['pros_sig']) ?>" alt="Підпис"></div>
                            <?php endif; ?>
                            <div class="name"><?= htmlspecialchars($w['pros_name']) ?></div>
                        </div>
                    <?php endif; ?>
                    <?php if ($w['judge_name'] && $w['judge_id'] != $w['prosecutor_id']): ?>
                        <div class="wv-doc-sign">
                            <div class="label">ЗАТВЕРДЖЕНО СУДДЕЮ</div>
                            <?php if ($w['judge_sig'] && file_exists($w['judge_sig'])): ?>
                                <div class="sig-img-wrap"><img src="<?= htmlspecialchars($w['judge_sig']) ?>" alt="Підпис"></div>
                            <?php endif; ?>
                            <div class="name"><?= htmlspecialchars($w['judge_name']) ?></div>
                        </div>
                    <?php endif; ?>
                    <?php if ($w['exec_name']): ?>
                        <div class="wv-doc-sign">
                            <div class="label">Виконано</div>
                            <div class="name" style="border:none; color:#10b981;"><?= htmlspecialchars($w['exec_name']) ?> (<?= date('d.m.Y', strtotime($w['executed_at'])) ?>)</div>
                        </div>
                    <?php endif; ?>
                </div>
                <?php if ($reviewRoute === 'prosecutor' && !empty($w['prosecutor_id']) && $warrantSeal !== ''): ?>
                    <div class="wv-doc-stamp"><img src="<?= htmlspecialchars($warrantSeal, ENT_QUOTES, 'UTF-8') ?>" alt="Official Prosecutor seal"><small>OFFICE OF THE PROSECUTOR</small></div>
                <?php elseif ($reviewRoute === 'court' && !empty($w['judge_id']) && $warrantSeal !== ''): ?>
                    <div class="wv-doc-stamp"><img src="<?= htmlspecialchars($warrantSeal, ENT_QUOTES, 'UTF-8') ?>" alt="Official Court seal"><small>COURT OF SAN ANDREAS</small></div>
                <?php endif; ?>
            </div>
        </article>

        <!-- ПЛАВАЮЧІ КНОПКИ -->
        <div class="wv-float-actions">
            <button type="button" class="wv-float-btn" onclick="downloadPortalPdf(document.getElementById('warrantToCopy'), 'warrant-<?= (int)$id ?>.pdf', this)" title="Завантажити PDF">
                <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2"><path d="M6 9V2h12v7M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><rect x="6" y="14" width="12" height="8"/></svg>
            </button>
            <button class="wv-float-btn" onclick="copyDocument()" title="Скопіювати як зображення">
                <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2"><rect x="9" y="9" width="13" height="13" rx="2" ry="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/></svg>
            </button>
        </div>
    </div>

    <!-- ПАНЕЛЬ УПРАВЛІННЯ -->
    <aside class="wv-side">
        <div class="wv-card">
            <h3>
                <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><path d="M12 16v-4M12 8h.01"/></svg>
                Інформація
                <span class="wv-badge <?= $w['status'] ?>">
                    <?= ['pending'=>'Очікує','approved'=>'Схвалено','rejected'=>'Відхилено','executed'=>'Виконано','expired'=>'Прострочено'][$w['status']] ?>
                </span>
            </h3>
            <div class="wv-info-row"><span>Ініціатор:</span> <span><?= htmlspecialchars($w['req_name']) ?></span></div>
            <div class="wv-info-row"><span>Дата подання:</span> <span><?= date('d.m.Y H:i', strtotime($w['created_at'])) ?></span></div>
            <?php if ($w['prosecutor_at']): ?>
                <div class="wv-info-row"><span>Рішення прокурора:</span> <span><?= date('d.m.Y H:i', strtotime($w['prosecutor_at'])) ?></span></div>
            <?php endif; ?>
            <?php if ($w['judge_at'] && $w['judge_id'] != $w['prosecutor_id']): ?>
                <div class="wv-info-row"><span>Рішення судді:</span> <span><?= date('d.m.Y H:i', strtotime($w['judge_at'])) ?></span></div>
            <?php endif; ?>
            <?php if ($w['executed_at']): ?>
                <div class="wv-info-row"><span>Виконано:</span> <span style="color:#3b82f6;"><?= date('d.m.Y H:i', strtotime($w['executed_at'])) ?></span></div>
            <?php endif; ?>
        </div>

        <?php if (!empty($w['prosecutor_comment']) || !empty($w['judge_comment']) || !empty($w['execution_note'])): ?>
            <div class="wv-card">
                <h3>Коментарі</h3>
                <?php if (!empty($w['prosecutor_comment'])): ?>
                    <div class="wv-comment-box"><strong>Прокурор:</strong> <?= nl2br(htmlspecialchars($w['prosecutor_comment'])) ?></div>
                <?php endif; ?>
                <?php if (!empty($w['judge_comment']) && $w['judge_id'] != $w['prosecutor_id']): ?>
                    <div class="wv-comment-box"><strong>Суддя:</strong> <?= nl2br(htmlspecialchars($w['judge_comment'])) ?></div>
                <?php endif; ?>
                <?php if (!empty($w['execution_note'])): ?>
                    <div class="wv-comment-box"><strong>Виконання:</strong> <?= nl2br(htmlspecialchars($w['execution_note'])) ?></div>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <!-- ДІЇ -->
        <?php if (!$caseReadOnly && $w['status'] === 'pending' && $reviewRoute === 'prosecutor' && $canApprove): ?>
            <div class="wv-card" style="border-color:rgba(245,158,11,.3);">
                <h3 style="color:#f59e0b;">Prosecutorial Decision</h3>
                <form method="POST" class="wv-form">
                    <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
                    <textarea name="comment" placeholder="Grounds for the decision..." required></textarea>
                    <p style="font-size:.85rem;color:var(--text-muted);">Validity (hours):</p><input type="number" name="hours" value="24" min="1" max="720">
                    <button type="submit" name="action" value="prosecutor_approve" class="wv-btn approve">Issue Warrant</button>
                    <button type="submit" name="action" value="prosecutor_reject" class="wv-btn reject">Reject Request</button>
                </form>
            </div>
        <?php endif; ?>

        <?php if (!$caseReadOnly && $w['status'] === 'pending' && $reviewRoute === 'court' && $canJudge): ?>
            <div class="wv-card" style="border-color:rgba(59,130,246,.3);">
                <h3 style="color:#60a5fa;">Judicial Decision</h3>
                <form method="POST" class="wv-form">
                    <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
                    <p style="font-size:.85rem;color:var(--text-muted);">Authorized execution agencies:</p>
                    <div class="wv-checkboxes">
                        <label class="wv-checkbox-label"><input type="checkbox" name="agencies[]" value="fib" checked> FIB</label>
                        <label class="wv-checkbox-label"><input type="checkbox" name="agencies[]" value="lspd" checked> LSPD</label>
                        <label class="wv-checkbox-label"><input type="checkbox" name="agencies[]" value="lscsd" checked> LSCSD</label>
                        <label class="wv-checkbox-label"><input type="checkbox" name="agencies[]" value="usss"> USSS</label>
                        <label class="wv-checkbox-label"><input type="checkbox" name="agencies[]" value="san_guard"> San Guard</label>
                        <label class="wv-checkbox-label"><input type="checkbox" name="agencies[]" value="prosecutor"> Prosecutor's Office</label>
                    </div>
                    <p style="font-size:.85rem;color:var(--text-muted);">Validity (hours):</p>
                    <input type="number" name="hours" value="24" min="1" max="720">
                    <textarea name="comment" placeholder="Judicial reasoning and conditions..." required></textarea>
                    <button type="submit" name="action" value="judge_approve" class="wv-btn approve">Approve Warrant</button>
                    <button type="submit" name="action" value="judge_reject" class="wv-btn reject">Reject Request</button>
                </form>
            </div>
        <?php endif; ?>

        <?php if (!$caseReadOnly && $w['status'] === 'approved' && (!empty($w['judge_id']) || ($reviewRoute === 'prosecutor' && !empty($w['prosecutor_id']))) && $canExecute): ?>
            <div class="wv-card" style="border-color: rgba(59,130,246,0.3);">
                <h3 style="color: #3b82f6;">Виконання</h3>
                <p style="font-size:0.85rem; color:var(--text-muted); margin-bottom:0.8rem;">Ордер дійсний до <?= date('d.m.Y H:i', strtotime($w['expires_at'])) ?>.</p>
                <form method="POST" class="wv-form">
                    <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
                    <textarea name="comment" placeholder="Звіт про виконання (що вилучено, кого затримано)..." required></textarea>
                    <button type="submit" name="action" value="execute" class="wv-btn execute">
                        <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2"><path d="M20 6 9 17l-5-5"/></svg>
                        Позначити як виконаний
                    </button>
                </form>
            </div>
        <?php endif; ?>

        <a href="warrants.php" class="wv-btn" style="background:var(--bg-surface); color:var(--text-main); border-color:var(--border-default); text-decoration:none;">← Назад до списку</a>
    </aside>
</main>

<script>
async function copyDocument() {
    const element = document.getElementById('warrantToCopy');
    const btns = document.querySelectorAll('.wv-float-btn');
    const originalHTML = btns[1].innerHTML;
    
    btns[1].innerHTML = '<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><path d="M12 6v6l4 2"/></svg>';
    btns[1].disabled = true;

    try {
        const canvas = await html2canvas(element, { 
            scale: 3, 
            useCORS: true, 
            backgroundColor: '#FCFCFA',
            ignoreElements: (el) => el.classList.contains('wv-float-actions')
        });
        
        canvas.toBlob(async function(blob) {
            try {
                const item = new ClipboardItem({ "image/png": blob });
                await navigator.clipboard.write([item]);
                window.showToast('Бланк ордера скопійовано як зображення.', 'success');
            } catch (err) { 
                window.showToast('Не вдалося скопіювати бланк ордера.', 'error');
            } finally { 
                btns[1].innerHTML = originalHTML; 
                btns[1].disabled = false; 
            }
        }, 'image/png');
    } catch (err) {
        window.showToast('Не вдалося створити зображення бланка ордера.', 'error');
        btns[1].innerHTML = originalHTML;
        btns[1].disabled = false;
    }
}
</script>

<?php require 'includes/footer.php'; ?>
</body>
</html>


