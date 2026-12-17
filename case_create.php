<?php
require 'db.php';
require_once __DIR__ . '/includes/criminal_case_workflow.php';
require_once __DIR__ . '/includes/court_docket.php';
require_once __DIR__ . '/includes/decree_case_links.php';
ensureCourtDocketSchema($pdo);
ensureCriminalCaseWorkflowSchema($pdo);
$decreeCaseLinksReady = ensureDecreeCaseLinkSchema($pdo);

$canCreateCaseGenerally=canCreateCases();
$requestedDocketId=(int)($_POST['court_docket_id']??$_GET['court_docket_id']??$_GET['petition_preview']??0);
$requestedComplaintId=(int)($_POST['prosecutor_complaint_id']??$_GET['prosecutor_complaint_id']??$_GET['complaint_preview']??0);
$currentCaseAgency = isLoggedIn() ? agency_slug_for_user($pdo, (int)$_SESSION['user_id']) : '';
$canOpenAssignedProsecutorInvestigation=false;
if(!$canCreateCaseGenerally&&$requestedDocketId&&canPostDecree($pdo,'prosecutor')){
    $assignedInvestigation=$pdo->prepare("SELECT d.id FROM court_dockets d LEFT JOIN criminal_cases c ON c.court_docket_id=d.id WHERE d.id=? AND c.id IS NULL AND d.status='investigation' AND d.assigned_agency='prosecutor' AND (d.assigned_user_id IS NULL OR d.assigned_user_id=?) LIMIT 1");
    $assignedInvestigation->execute([$requestedDocketId,(int)$_SESSION['user_id']]);
    $canOpenAssignedProsecutorInvestigation=(bool)$assignedInvestigation->fetchColumn();
}
if(!$canCreateCaseGenerally&&$requestedComplaintId&&$currentCaseAgency!==''&&canPostDecree($pdo,$currentCaseAgency)){
    $assignedComplaint=$pdo->prepare("SELECT pc.id FROM prosecutor_complaints pc LEFT JOIN criminal_cases c ON c.prosecutor_complaint_id=pc.id WHERE pc.id=? AND c.id IS NULL AND pc.status='investigation' AND pc.assigned_agency=? AND (pc.assigned_user_id IS NULL OR pc.assigned_user_id=?) LIMIT 1");
    $assignedComplaint->execute([$requestedComplaintId,$currentCaseAgency,(int)($_SESSION['user_id']??0)]);
    $canOpenAssignedProsecutorInvestigation=(bool)$assignedComplaint->fetchColumn();
}
if (!$canCreateCaseGenerally&&!$canOpenAssignedProsecutorInvestigation) { header("Location: index.php"); exit; }

$errorMsg = '';
if(isset($_GET['petition_preview'])){
    header('Content-Type: application/json; charset=utf-8');
    $previewStmt=$pdo->prepare("SELECT d.id,d.docket_no,d.title,d.defendant_name,d.facts,d.legal_basis,d.requested_relief FROM court_dockets d LEFT JOIN criminal_cases c ON c.court_docket_id=d.id WHERE d.id=? AND c.id IS NULL AND d.source_docket_id IS NULL AND d.status='investigation' AND d.assigned_agency=? AND (d.assigned_user_id IS NULL OR d.assigned_user_id=?) LIMIT 1");
    $previewStmt->execute([$requestedDocketId,$currentCaseAgency,(int)$_SESSION['user_id']]);
    $previewPetition=$previewStmt->fetch(PDO::FETCH_ASSOC);
    if(!$previewPetition||!court_can_view_docket($pdo,$previewPetition,(int)$_SESSION['user_id'])){http_response_code(404);echo json_encode(['error'=>'Заяву не знайдено або вона недоступна.'],JSON_UNESCAPED_UNICODE);exit;}
    echo json_encode($previewPetition,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);exit;
}
$petition = null;
$prosecutorComplaint = null;
if ($_SERVER['REQUEST_METHOD'] !== 'POST' && $requestedComplaintId > 0) {
    $complaintStmt=$pdo->prepare("SELECT pc.* FROM prosecutor_complaints pc LEFT JOIN criminal_cases c ON c.prosecutor_complaint_id=pc.id WHERE pc.id=? AND c.id IS NULL AND pc.status='investigation' AND pc.assigned_agency=? AND (pc.assigned_user_id IS NULL OR pc.assigned_user_id=?) LIMIT 1");
    $complaintStmt->execute([$requestedComplaintId,$currentCaseAgency,(int)$_SESSION['user_id']]);
    $prosecutorComplaint=$complaintStmt->fetch(PDO::FETCH_ASSOC)?:null;
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST' && $requestedDocketId > 0) {
    $selectedPetitionStmt=$pdo->prepare("SELECT d.* FROM court_dockets d LEFT JOIN criminal_cases c ON c.court_docket_id=d.id WHERE d.id=? AND c.id IS NULL AND d.source_docket_id IS NULL AND d.status='investigation' AND d.assigned_agency=? AND (d.assigned_user_id IS NULL OR d.assigned_user_id=?) LIMIT 1");
    $selectedPetitionStmt->execute([$requestedDocketId,$currentCaseAgency,(int)$_SESSION['user_id']]);
    $petition=$selectedPetitionStmt->fetch(PDO::FETCH_ASSOC)?:null;
    if($petition&&!court_can_view_docket($pdo,$petition,(int)$_SESSION['user_id']))$petition=null;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && csrf_check($_POST['csrf'] ?? null)) {
    $year = date('y');
    $prefix = 'CC-' . $year . '-';

    $stmt = $pdo->prepare("SELECT case_number FROM criminal_cases WHERE case_number LIKE ? ORDER BY id DESC LIMIT 1");
    $stmt->execute([$prefix . '%']);
    $lastCase = $stmt->fetchColumn();
    $nextNum = $lastCase ? ((int)substr($lastCase, strlen($prefix)) + 1) : 1;
    $case_number = $prefix . str_pad($nextNum, 3, '0', STR_PAD_LEFT);

    $classification = $_POST['classification'] ?? 'public';
    if (!in_array($classification, ['public','internal','secret'], true)) $classification = 'public';

    $template_type = $_POST['template_type'] ?? 'standard';

    $object_name   = trim($_POST['object_name'] ?? '');
    $object_org    = trim($_POST['object_org'] ?? '');
    $subject_name  = trim($_POST['subject_name'] ?? '');
    $articles      = trim($_POST['articles'] ?? '');
    $preamble      = trim($_POST['preamble'] ?? '');
    $fabula        = trim($_POST['fabula'] ?? '');
    $investigation = trim($_POST['investigation'] ?? '');
    $motivation    = trim($_POST['motivation'] ?? '');
    $request       = trim($_POST['request'] ?? '');
    $petitionId = (int)($_POST['court_docket_id'] ?? 0);
    $complaintId = (int)($_POST['prosecutor_complaint_id'] ?? 0);
    if ($petitionId > 0 && $complaintId > 0) $errorMsg = 'До однієї кримінальної справи можна прив’язати лише одне первинне звернення.';
    $petition = null;
    $prosecutorComplaint = null;
    // Serialize opening a criminal case from the same court petition. The lock
    // closes the small race where two employees submit the form at once.
    if ($petitionId > 0) {
        $pdo->beginTransaction();
        $petitionLock = $pdo->prepare('SELECT id FROM court_dockets WHERE id=? FOR UPDATE');
        $petitionLock->execute([$petitionId]);
        if (!$petitionLock->fetchColumn()) {
            $errorMsg = 'Позов не знайдено або він уже недоступний.';
        } else {
            $claimedCase = $pdo->prepare('SELECT case_number FROM criminal_cases WHERE court_docket_id=? LIMIT 1 FOR UPDATE');
            $claimedCase->execute([$petitionId]);
            if ($claimedCase->fetchColumn()) {
                $errorMsg = 'За цією заявою вже відкрито кримінальну справу. Нову справу можна отримати лише через офіційну передачу.';
            }
        }
    }
    if ($petitionId) {
        $petitionStmt = $pdo->prepare("SELECT d.* FROM court_dockets d LEFT JOIN criminal_cases c ON c.court_docket_id=d.id WHERE d.id=? AND c.id IS NULL AND d.source_docket_id IS NULL AND d.status='investigation' AND d.assigned_agency=? AND (d.assigned_user_id IS NULL OR d.assigned_user_id=?)");
        $petitionStmt->execute([$petitionId, $currentCaseAgency, (int)$_SESSION['user_id']]);
        $petition = $petitionStmt->fetch(PDO::FETCH_ASSOC) ?: null;
        if ($petition && !court_can_view_docket($pdo, $petition, (int)$_SESSION['user_id'])) $petition = null;
        if (!$petition) $errorMsg = 'Позов уже пов’язано зі справою або його не знайдено.';
    }
    if ($complaintId > 0 && $errorMsg === '') {
        $pdo->beginTransaction();
        $complaintLock=$pdo->prepare('SELECT id FROM prosecutor_complaints WHERE id=? FOR UPDATE');
        $complaintLock->execute([$complaintId]);
        if (!$complaintLock->fetchColumn()) {
            $errorMsg='Скаргу не знайдено або її вже опрацьовує інший працівник.';
        } else {
            $complaintStmt=$pdo->prepare("SELECT pc.* FROM prosecutor_complaints pc LEFT JOIN criminal_cases c ON c.prosecutor_complaint_id=pc.id WHERE pc.id=? AND c.id IS NULL AND pc.status='investigation' AND pc.assigned_agency=? AND (pc.assigned_user_id IS NULL OR pc.assigned_user_id=?)");
            $complaintStmt->execute([$complaintId,$currentCaseAgency,(int)$_SESSION['user_id']]);
            $prosecutorComplaint=$complaintStmt->fetch(PDO::FETCH_ASSOC)?:null;
            if (!$prosecutorComplaint) $errorMsg='Скарга вже пов’язана зі справою або не призначена вашій установі.';
        }
    }

    // When linked to a petition, use its filed parties, facts, legal basis and
    // requested relief as the starting data for the criminal case.
    if ($petition) {
        $object_name = $object_name ?: (string)$petition['defendant_name'];
        $subject_name = $subject_name ?: (string)$petition['defendant_name'];
        $articles = $articles ?: (string)$petition['legal_basis'];
        $preamble = $preamble ?: 'Провадження відкривається на підставі позовної заяви '.($petition['docket_no']?:'').' · '.$petition['title'].'.';
        $fabula = $fabula ?: (string)$petition['facts'];
        $motivation = $motivation ?: (string)$petition['legal_basis'];
        $request = $request ?: (string)$petition['requested_relief'];
    }
    if ($prosecutorComplaint) {
        $object_name = $object_name ?: (string)$prosecutorComplaint['defendant_name'];
        $subject_name = $subject_name ?: (string)$prosecutorComplaint['defendant_name'];
        $articles = $articles ?: (string)$prosecutorComplaint['motivation'];
        $preamble = $preamble ?: 'Кримінальне провадження відкривається на підставі скарги прокуратурі '.($prosecutorComplaint['complaint_no']?:'').' · '.$prosecutorComplaint['title'].'.';
        $fabula = $fabula ?: (string)$prosecutorComplaint['facts'];
        $motivation = $motivation ?: (string)$prosecutorComplaint['motivation'];
        $request = $request ?: (string)$prosecutorComplaint['requested_relief'];
    }

    if ($object_name && $subject_name && $articles && $errorMsg === '') {
        if (!$pdo->inTransaction()) $pdo->beginTransaction();
        try {
        $stmt = $pdo->prepare("INSERT INTO criminal_cases (case_number, classification, template_type, object_name, object_org, subject_name, articles, preamble, fabula, investigation, motivation, request, author_id, court_docket_id, prosecutor_complaint_id) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)");
        $stmt->execute([$case_number, $classification, $template_type, $object_name, $object_org, $subject_name, $articles, $preamble, $fabula, $investigation, $motivation, $request, $_SESSION['user_id'], $petitionId ?: null, $complaintId ?: null]);
        $newId = (int)$pdo->lastInsertId();
        recordCriminalCaseDocument($pdo, $newId, 'case_created', 'Реєстрація кримінальної справи', "Створено кримінальну справу $case_number. Об’єкт: $object_name. Організація: $object_org. Суб’єкт: $subject_name. Статті: $articles. Гриф доступу: $classification.", (int)$_SESSION['user_id']);
        if ($petition) {
            if ($decreeCaseLinksReady) $pdo->prepare('UPDATE decrees SET criminal_case_id=? WHERE court_docket_id=? AND (criminal_case_id IS NULL OR criminal_case_id=?)')->execute([$newId,$petitionId,$newId]);
            $petitionOrders = $pdo->prepare('SELECT * FROM court_orders WHERE docket_id=? ORDER BY created_at,id');
            $petitionOrders->execute([$petitionId]);
            foreach ($petitionOrders->fetchAll(PDO::FETCH_ASSOC) as $petitionOrder) {
                $copyBody = 'Оригінал постанови № '.($petitionOrder['order_no'] ?: $petitionOrder['id'])."\n\n".$petitionOrder['motivation']."\n\nРЕЗОЛЮТИВНА ЧАСТИНА\n".$petitionOrder['resolution'].($petitionOrder['terms'] ? "\n\nСТРОКИ ТА УМОВИ\n".$petitionOrder['terms'] : '');
                recordCriminalCaseDocument($pdo, $newId, 'petition_document', $petitionOrder['title'], $copyBody, (int)$petitionOrder['issuer_id'], 'Матеріали пов’язаного позову', 'petition_order', (int)$petitionOrder['id']);
            }
            $petitionEvidence=$pdo->prepare('SELECT id,title,display_text,evidence_url,description,submitted_by FROM court_docket_evidence WHERE docket_id=? ORDER BY id');
            $petitionEvidence->execute([$petitionId]);
            foreach ($petitionEvidence->fetchAll(PDO::FETCH_ASSOC) as $evidenceRow) {
                $evidenceBody='Матеріал позову '.$petition['docket_no']."\nПосилання: ".$evidenceRow['display_text'].' — '.$evidenceRow['evidence_url'].($evidenceRow['description']?"\nПояснення: ".$evidenceRow['description']:'');
                recordCriminalCaseDocument($pdo,$newId,'petition_evidence',$evidenceRow['title'],$evidenceBody,(int)$evidenceRow['submitted_by'],'Матеріали пов’язаного позову','petition_order',(int)$evidenceRow['id']);
            }
            court_log_event($pdo, $petitionId, (int)$_SESSION['user_id'], 'criminal_case_linked', 'Позов пов’язано з кримінальною справою '.$case_number.'.', null);
        }
        if ($prosecutorComplaint) {
            recordCriminalCaseDocument($pdo,$newId,'prosecutor_complaint_source','Скарга прокуратурі · '.$prosecutorComplaint['complaint_no'],'Первинне звернення: '.$prosecutorComplaint['complaint_no']."\n\n".$prosecutorComplaint['title']."\n\nОБСТАВИНИ\n".$prosecutorComplaint['facts']."\n\nОБҐРУНТУВАННЯ\n".$prosecutorComplaint['motivation']."\n\nПРОШУ\n".$prosecutorComplaint['requested_relief'],(int)$prosecutorComplaint['submitted_by'],'Матеріали пов’язаної скарги прокуратурі','prosecutor_complaint',(int)$complaintId);
        }
        log_activity($pdo, $_SESSION['user_id'], 'created', $newId, 'Справа ' . $case_number, 'case');
        if ($pdo->inTransaction()) $pdo->commit();
        header("Location: case_view.php?id=" . $newId);
        exit;
        } catch (Throwable $creationError) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            error_log('Criminal case creation failed: '.$creationError->getMessage().' in '.$creationError->getFile().':'.$creationError->getLine());
            $errorMsg = 'Не вдалося завершити реєстрацію справи. Зміни скасовано; перевірте журнал помилок або повторіть спробу.';
        }
    } else {
        if ($errorMsg === '') $errorMsg = 'Заповніть обов\'язкові поля.';
        if ($pdo->inTransaction()) $pdo->rollBack();
    }
}

$currentSlug = agency_slug_for_user($pdo, $_SESSION['user_id']);
$currentLogo = agency_meta($currentSlug)['seal'];

$stmt = $pdo->prepare("SELECT username, signature FROM users WHERE id = ?");
$stmt->execute([$_SESSION['user_id']]);
$currentUser = $stmt->fetch();
$petitionPreamble=$petition?'Провадження відкривається на підставі позовної заяви '.($petition['docket_no']?:'').' · '.$petition['title'].'.':'';
$complaintPreamble=$prosecutorComplaint?'Кримінальне провадження відкривається на підставі скарги прокуратурі '.($prosecutorComplaint['complaint_no']?:'').' · '.$prosecutorComplaint['title'].'.':'';
$caseFormValue=static function(string $key,string $fallback=''): string { $posted=trim((string)($_POST[$key]??''));return $posted!==''?$posted:$fallback; };
$kyivNow = new DateTimeImmutable('now', new DateTimeZone('Europe/Kyiv'));
$todayDate = $kyivNow->format('d.m.Y H:i');

$pageTitle = 'Нова кримінальна справа';
require 'includes/header.php';
?>

<link href="https://fonts.googleapis.com/css2?family=Playfair+Display:ital,wght@0,600;0,700;1,600&family=Lora:ital,wght@0,400;0,500;1,400&family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">

<style>
    body { background-color: #0b0e14; color: #e5e7eb; font-family: 'Inter', sans-serif; }
    
    .editor-page { 
        display: grid; 
        grid-template-columns: 480px 1fr; 
        height: calc(100vh - 60px); 
        overflow: hidden; 
    }
    
    /* ================= ЛІВА ПАНЕЛЬ (ФОРМА) ================= */
    .editor-sidebar { 
        background: #0f1115; 
        border-right: 1px solid #2a2d35; 
        display: flex; 
        flex-direction: column; 
        overflow-y: auto; 
        padding: 2.5rem 2rem; 
    }
    
    /* Кастомний скролбар для лівої панелі */
    .editor-sidebar::-webkit-scrollbar { width: 6px; }
    .editor-sidebar::-webkit-scrollbar-track { background: transparent; }
    .editor-sidebar::-webkit-scrollbar-thumb { background: #2a2d35; border-radius: 10px; }
    .editor-sidebar::-webkit-scrollbar-thumb:hover { background: #4b5563; }

    .editor-header { margin-bottom: 2rem; }
    .editor-header h1 { font-size: 1.8rem; color: #fff; margin: 0 0 0.4rem 0; font-weight: 700; letter-spacing: -0.5px; }
    .editor-header p { color: #9ca3af; font-size: 0.95rem; margin: 0; line-height: 1.5; }

    .form-card { 
        background: #16181d; 
        border: 1px solid #272a30; 
        border-radius: 12px; 
        padding: 1.5rem; 
        margin-bottom: 1.5rem; 
        box-shadow: 0 4px 6px rgba(0,0,0,0.1);
    }
    .form-card-title { 
        font-size: 0.75rem; 
        text-transform: uppercase; 
        letter-spacing: 1px; 
        color: #6b7280; 
        margin-bottom: 1.2rem; 
        display: flex; 
        align-items: center; 
        gap: 0.5rem; 
        font-weight: 700; 
    }
    .form-card-description { margin:-.65rem 0 1.15rem; color:#8f9bae; font-size:.78rem; line-height:1.55; }

    /* Перемикачі грифу */
    .class-tabs { display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 0.5rem; }
    .class-tab { 
        padding: 0.7rem 0.5rem; 
        text-align: center; 
        border-radius: 8px; 
        cursor: pointer; 
        font-size: 0.8rem; 
        font-weight: 600; 
        border: 1px solid #272a30; 
        background: #0f1115; 
        color: #9ca3af; 
        transition: all 0.2s; 
    }
    .class-tab:hover { border-color: #4b5563; color: #e5e7eb; }
    
    .class-tab.active.public { background: rgba(16, 185, 129, 0.1); color: #10b981; border-color: #10b981; }
    .class-tab.active.internal { background: rgba(245, 158, 11, 0.1); color: #f59e0b; border-color: #f59e0b; }
    .class-tab.active.secret { background: rgba(239, 68, 68, 0.1); color: #ef4444; border-color: #ef4444; }

    /* Шаблони */
    .template-btns { display: grid; grid-template-columns: 1fr 1fr; gap: 0.5rem; }
    .tpl-btn { 
        padding: 0.7rem 0.5rem; 
        border-radius: 8px; 
        font-size: 0.8rem; 
        font-weight: 600; 
        border: 1px solid #272a30; 
        background: #0f1115; 
        color: #9ca3af; 
        transition: all 0.2s; 
        cursor: pointer;
        display: flex; align-items: center; justify-content: center; gap: 0.4rem;
    }
    .tpl-btn:hover { border-color: #4b5563; color: #e5e7eb; }
    .tpl-btn.active { background: rgba(59, 130, 246, 0.1); color: #60a5fa; border-color: #3b82f6; }

    /* Поля вводу */
    .form-group { margin-bottom: 1.2rem; }
    .form-group:last-child { margin-bottom: 0; }
    .form-group label { display: block; font-size: 0.85rem; color: #e0e5ee; margin-bottom: 0.45rem; font-weight: 650; }
    .form-hint { display:block; margin-top:.4rem; color:#8995a8; font-size:.72rem; line-height:1.45; }
    .required-mark { color:#91aaff; }
    .form-group input, .form-group textarea { 
        width: 100%; 
        background: #0f1115; 
        border: 1px solid #272a30; 
        color: #fff; 
        padding: 0.8rem 1rem; 
        border-radius: 8px; 
        font-family: inherit; 
        font-size: 0.9rem;
        transition: all 0.2s; 
    }
    .form-group input:focus, .form-group textarea:focus { 
        border-color: #3b82f6; 
        outline: none; 
        box-shadow: 0 0 0 3px rgba(59,130,246,0.15); 
    }
    .form-group textarea { resize: vertical; min-height: 90px; line-height: 1.5; }

    /* Кнопки дій */
    .editor-actions { display: flex; gap: 1rem; margin-top: 1rem; margin-bottom: 2rem; }
    .btn-cancel { 
        flex: 1; padding: 0.9rem; border: 1px solid #4b5563; color: #d1d5db; 
        border-radius: 8px; text-align: center; text-decoration: none; font-weight: 600; 
        transition: 0.2s; display: flex; align-items: center; justify-content: center;
    }
    .btn-cancel:hover { background: #1f2937; color: #fff; text-decoration: none; }
    .btn-submit { 
        flex: 2; background: #3b82f6; border: none; color: #fff; padding: 0.9rem; 
        border-radius: 8px; font-weight: 600; cursor: pointer; 
        display: flex; align-items: center; justify-content: center; gap: 0.5rem; 
        transition: 0.2s; box-shadow: 0 4px 12px rgba(59, 130, 246, 0.3);
    }
    .btn-submit:hover { background: #2563eb; transform: translateY(-1px); }

    /* ================= ПРАВА ПАНЕЛЬ (ПРЕВ'Ю) ================= */
    .editor-preview-area { 
        background: #12141a; 
        padding: 3rem; 
        overflow-y: auto; 
        display: flex; 
        justify-content: center; 
        align-items: flex-start; 
    }
    
    .a4-sheet { 
        width: 100%; 
        max-width: 950px; 
        background: #fff; 
        color: #1a1a1a; 
        padding: 70px 80px; 
        box-shadow: 0 25px 80px rgba(0,0,0,0.6); 
        border-radius: 4px; 
        position: relative; 
        display: flex; 
        flex-direction: column; 
        font-family: 'Lora', serif; 
        border: 1px solid #ddd; 
        min-height: 100%; 
    }

    .watermark-preview { 
        position: absolute; top: 50%; left: 50%; 
        transform: translate(-50%, -50%) rotate(-35deg); 
        font-size: 10rem; font-weight: 900; color: rgba(0,0,0,0.04); 
        pointer-events: none; text-transform: uppercase; white-space: nowrap; z-index: 0; 
    }

    .case-header { 
        display: flex; justify-content: space-between; 
        border-bottom: 3px double #1e3a8a; padding-bottom: 1.5rem; 
        margin-bottom: 2.5rem; position: relative; z-index: 1; 
    }
    .case-header img { width: 100px; height: 100px; object-fit: contain; }
    .case-header h2 { margin: 0; font-family: 'Playfair Display', serif; font-size: 1.6rem; color: #1e3a8a; text-transform: uppercase; letter-spacing: 1px; }
    .case-header p { margin: 0.2rem 0 0 0; font-size: 0.95rem; color: #666; }
    .case-header .meta { text-align: right; font-size: 0.95rem; color: #333; line-height: 1.6; }

    .case-block-title { 
        background: #1e3a8a; color: #fff; padding: 0.6rem; text-align: center; 
        text-transform: uppercase; letter-spacing: 2px; font-size: 0.9rem; 
        font-weight: 700; margin-bottom: 0.8rem; border-radius: 2px; 
    }
    .case-text { 
        padding: 1.2rem; border: 1px solid #ccc; background: #fafafa; 
        font-size: 1.05rem; min-height: 100px; white-space: pre-wrap; 
        margin-bottom: 2rem; line-height: 1.6; font-family: 'Lora', serif;
    }

    .case-subject-table { width: 100%; border-collapse: collapse; margin-bottom: 2.5rem; font-family: 'Inter', sans-serif; }
    .case-subject-table td { border: 1px solid #ccc; padding: 0.9rem 1.2rem; font-size: 0.95rem; }
    .case-subject-table td:first-child { background: #f0f0f0; font-weight: 700; width: 35%; color: #333; }

    .case-footer { 
        margin-top: auto; display: flex; justify-content: space-between; 
        align-items: flex-end; padding-top: 2rem; border-top: 2px solid #1e3a8a; 
        font-family: 'Inter', sans-serif; z-index: 1; position: relative; 
    }
    .sign-block { font-size: 1rem; font-weight: 700; color: #000; }
    .sign-line { margin-top: 2rem; border-bottom: 1px solid #000; width: 240px; min-height: 60px; position: relative; }
    .sign-line img { position: absolute; bottom: 5px; max-height: 55px; }
    .stamp img { width: 160px; filter: grayscale(100%) contrast(120%); }

    @media (max-width: 1200px) { .editor-page { grid-template-columns: 400px 1fr; } }
    @media (max-width: 900px) { 
        .editor-page { display: flex; flex-direction: column; height: auto; overflow: visible; } 
        .editor-sidebar { border-right: none; border-bottom: 1px solid #2a2d35; } 
        .editor-preview-area { padding: 1.5rem; } 
        .a4-sheet { padding: 30px 20px; min-height: 600px; } 
    }
</style>

<div class="editor-page">
    <!-- ЛІВА ПАНЕЛЬ (ФОРМА) -->
    <div class="editor-sidebar">
        <div class="editor-header">
            <h1>Розпочати справу</h1>
            <p>Заповнюйте поля по черзі. Праворуч одразу побачите, як виглядатиме документ; номер справи сформується автоматично.</p>
        </div>

        <?php if ($errorMsg): ?>
            <div style="background:rgba(239,68,68,0.1); color:#ef4444; padding:1rem; border-radius:8px; margin-bottom:1.5rem; font-size:0.9rem; border:1px solid rgba(239,68,68,0.2); display:flex; align-items:center; gap:0.5rem;">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
                <?= htmlspecialchars($errorMsg) ?>
            </div>
        <?php endif; ?>

        <form method="post" id="caseForm" autocomplete="off">
            <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
            <input type="hidden" name="classification" id="inp_class" value="public">
            <input type="hidden" name="template_type" id="inp_tpl" value="standard">
            <?php $selectedComplaintId=(int)($prosecutorComplaint['id']??($_POST['prosecutor_complaint_id']??$_GET['prosecutor_complaint_id']??0)); ?>
            <?php if ($selectedComplaintId > 0): ?><input type="hidden" name="prosecutor_complaint_id" value="<?= $selectedComplaintId ?>"><?php endif; ?>

            <div class="form-card">
                <div class="form-card-title">Позовна заява · за потреби</div>
                <p class="form-card-description">Позов залишається окремим документом. Після вибору заяви дані сторін і обставини заповняться автоматично, а докази та постанови долучаться до кримінальної справи.</p>
                <div class="form-group"><label for="court_docket_id">Пов’язати позов</label>
                    <select name="court_docket_id" id="court_docket_id" <?= $selectedComplaintId>0?'disabled':'' ?> style="width:100%;background:#0f1115;border:1px solid #272a30;color:#fff;padding:.8rem 1rem;border-radius:8px">
                        <option value="">Без позову</option>
                        <?php $availableStmt=$pdo->prepare("SELECT d.* FROM court_dockets d LEFT JOIN criminal_cases c ON c.court_docket_id=d.id WHERE c.id IS NULL AND d.source_docket_id IS NULL AND d.status='investigation' AND d.assigned_agency=? AND (d.assigned_user_id IS NULL OR d.assigned_user_id=?) ORDER BY d.created_at DESC LIMIT 300"); $availableStmt->execute([$currentCaseAgency,(int)$_SESSION['user_id']]); $availablePetitions=$availableStmt->fetchAll(PDO::FETCH_ASSOC); foreach($availablePetitions as $petitionOption): if (!court_can_view_docket($pdo,$petitionOption,(int)$_SESSION['user_id'])) continue; ?>
                        <option value="<?= (int)$petitionOption['id'] ?>" <?= (int)($_POST['court_docket_id']??$_GET['court_docket_id']??0)===(int)$petitionOption['id']?'selected':'' ?>><?= htmlspecialchars(($petitionOption['docket_no']?:'Позов').' · '.$petitionOption['title'].' · '.$petitionOption['plaintiff_name'].' → '.$petitionOption['defendant_name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <small class="form-hint">Після створення позов і кримінальна справа матимуть спільні офіційні документи.</small>
                </div>
                <?php if ($prosecutorComplaint): ?><div class="form-group"><label>Скарга прокуратурі, на підставі якої відкривається справа</label><div class="form-card-description"><strong><?= htmlspecialchars($prosecutorComplaint['complaint_no']) ?></strong> · <?= htmlspecialchars($prosecutorComplaint['title']) ?></div></div><?php endif; ?>
            </div>

            <div class="form-card">
                <div class="form-card-title">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
                    Гриф секретності
                </div>
                <div class="class-tabs">
                    <div class="class-tab public active" onclick="setClass('public', this)">Публічний</div>
                    <div class="class-tab internal" onclick="setClass('internal', this)">ДСК</div>
                    <div class="class-tab secret" onclick="setClass('secret', this)">Таємно</div>
                </div>
            </div>

            <div class="form-card">
                <div class="form-card-title">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"/></svg>
                    Шаблон
                </div>
                <div class="template-btns">
                    <button type="button" class="tpl-btn active" onclick="setTpl('standard', this)">Стандартна</button>
                    <button type="button" class="tpl-btn" onclick="setTpl('investigation', this)">Розслідування</button>
                    <button type="button" class="tpl-btn" onclick="setTpl('corruption', this)">Корупція</button>
                    <button type="button" class="tpl-btn" onclick="setTpl('traffic', this)">ДТП</button>
                </div>
            </div>

            <div class="form-card">
                <div class="form-card-title">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
                    Основні відомості
                </div>
                <p class="form-card-description">Вкажіть учасників справи та її правову кваліфікацію.</p>
                <div class="form-group">
                    <label for="inp_object">Об'єкт розслідування <span class="required-mark">*</span></label>
                    <input type="text" name="object_name" id="inp_object" required oninput="updatePreview()" value="<?= htmlspecialchars($caseFormValue('object_name',(string)($petition['defendant_name']??$prosecutorComplaint['defendant_name']??'')),ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8') ?>" placeholder="ПІБ, назва об'єкта або події" autocomplete="off" aria-describedby="hint_object">
                    <small class="form-hint" id="hint_object">Кого або чого стосується справа: людина, майно, організація чи подія.</small>
                </div>
                <div class="form-group">
                    <label for="inp_org">Пов'язане відомство або організація</label>
                    <input type="text" name="object_org" id="inp_org" oninput="updatePreview()" value="<?= htmlspecialchars($caseFormValue('object_org'),ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8') ?>" placeholder="Наприклад: LSPD або назва установи" autocomplete="off" aria-describedby="hint_org">
                    <small class="form-hint" id="hint_org">Необов'язкове поле. Залиште порожнім, якщо організація не стосується справи.</small>
                </div>
                <div class="form-group">
                    <label for="inp_subject">Фігурант справи <span class="required-mark">*</span></label>
                    <input type="text" name="subject_name" id="inp_subject" required oninput="updatePreview()" value="<?= htmlspecialchars($caseFormValue('subject_name',(string)($petition['defendant_name']??$prosecutorComplaint['defendant_name']??'')),ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8') ?>" placeholder="Ім'я та прізвище особи" autocomplete="off" aria-describedby="hint_subject">
                    <small class="form-hint" id="hint_subject">Особа, щодо якої відкрито або ведеться провадження.</small>
                </div>
                <div class="form-group">
                    <label for="inp_articles">Статті та правова кваліфікація <span class="required-mark">*</span></label>
                    <input type="text" name="articles" id="inp_articles" required oninput="updatePreview()" value="<?= htmlspecialchars($caseFormValue('articles',(string)($petition['legal_basis']??$prosecutorComplaint['motivation']??'')),ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8') ?>" placeholder="Наприклад: ст. 12.8 КК" autocomplete="off" aria-describedby="hint_articles">
                    <small class="form-hint" id="hint_articles">Зазначте статтю та кодекс. Кілька статей можна розділити комами.</small>
                </div>
            </div>

            <div class="form-card">
                <div class="form-card-title">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6"/><path d="M16 13H8M16 17H8"/></svg>
                    Опис і процесуальні дії
                </div>
                <p class="form-card-description">Коротко викладіть підставу, обставини, уже виконані дії та потрібне рішення.</p>
                <div class="form-group">
                    <label for="inp_preamble">Підстава для відкриття справи</label>
                    <textarea name="preamble" id="inp_preamble" rows="2" oninput="updatePreview()" placeholder="Наприклад: На підставі рапорту та отриманих матеріалів..." aria-describedby="hint_preamble"><?= htmlspecialchars($caseFormValue('preamble',$petitionPreamble?:$complaintPreamble),ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8') ?></textarea>
                    <small class="form-hint" id="hint_preamble">Звідки надійшла інформація та чому розпочато розгляд.</small>
                </div>
                <div class="form-group">
                    <label for="inp_fabula">Обставини події</label>
                    <textarea name="fabula" id="inp_fabula" rows="3" oninput="updatePreview()" placeholder="Що сталося, де, коли та хто був присутній..." aria-describedby="hint_fabula"><?= htmlspecialchars($caseFormValue('fabula',(string)($petition['facts']??$prosecutorComplaint['facts']??'')),ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8') ?></textarea>
                    <small class="form-hint" id="hint_fabula">Викладайте факти послідовно й без припущень.</small>
                </div>
                <div class="form-group">
                    <label for="inp_investigation">Проведені заходи та їхні результати</label>
                    <textarea name="investigation" id="inp_investigation" rows="3" oninput="updatePreview()" placeholder="Опитування, перевірки, огляди та отримані результати..." aria-describedby="hint_investigation"><?= htmlspecialchars($caseFormValue('investigation'),ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8') ?></textarea>
                    <small class="form-hint" id="hint_investigation">Якщо заходи ще не проводилися, поле можна залишити порожнім.</small>
                </div>
                <div class="form-group">
                    <label for="inp_motivation">Обґрунтування</label>
                    <textarea name="motivation" id="inp_motivation" rows="2" oninput="updatePreview()" placeholder="Поясніть, чим підтверджуються викладені обставини..." aria-describedby="hint_motivation"><?= htmlspecialchars($caseFormValue('motivation',(string)($petition['legal_basis']??$prosecutorComplaint['motivation']??'')),ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8') ?></textarea>
                    <small class="form-hint" id="hint_motivation">Зв'яжіть наявні факти та матеріали з указаною кваліфікацією.</small>
                </div>
                <div class="form-group">
                    <label for="inp_request">Потрібне рішення або наступний крок</label>
                    <textarea name="request" id="inp_request" rows="2" oninput="updatePreview()" placeholder="Наприклад: передати матеріали до прокуратури або направити справу до суду..." aria-describedby="hint_request"><?= htmlspecialchars($caseFormValue('request',(string)($petition['requested_relief']??$prosecutorComplaint['requested_relief']??'')),ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8') ?></textarea>
                    <small class="form-hint" id="hint_request">Вкажіть, яку дію має виконати відповідальна посадова особа.</small>
                </div>
            </div>

            <div class="editor-actions">
                <a href="cases.php" class="btn-cancel">Скасувати</a>
                <button type="submit" class="btn-submit">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2z"/><polyline points="17 21 17 13 7 13 7 21"/><polyline points="7 3 7 8 15 8"/></svg>
                    Створити справу
                </button>
            </div>
        </form>
    </div>

    <!-- ПРАВА ПАНЕЛЬ (ПРЕВ'Ю) -->
    <div class="editor-preview-area">
        <div class="a4-sheet">
            <div class="watermark-preview" id="wm_preview"></div>

            <div class="case-header">
                <div style="display:flex; gap:1.5rem; align-items:center;">
                    <img src="<?= htmlspecialchars($currentLogo) ?>" alt="Logo">
                    <div>
                        <h2>Case Files DOJ</h2>
                        <p>San-Andreas State</p>
                    </div>
                </div>
                <div class="meta">
                    <div>Справа: <strong>Автоматично</strong></div>
                    <div id="prev_class_display">Гриф: <strong>ПУБЛІЧНИЙ</strong></div>
                </div>
            </div>

            <table class="case-subject-table">
                <tr><td>Об'єкт розслідування</td><td id="prev_object">—</td></tr>
                <tr><td>Відомство / організація</td><td id="prev_org">—</td></tr>
                <tr><td>Фігурант справи</td><td id="prev_subject">—</td></tr>
                <tr><td>Правова кваліфікація</td><td id="prev_articles">—</td></tr>
                <tr><td>Дата й час · Київ</td><td><?= htmlspecialchars($todayDate) ?></td></tr>
            </table>

            <div class="case-block-title">Підстава для відкриття справи</div>
            <div class="case-text" id="prev_preamble">—</div>

            <div class="case-block-title">Обставини події</div>
            <div class="case-text" id="prev_fabula">—</div>

            <div class="case-block-title">Проведені заходи та результати</div>
            <div class="case-text" id="prev_investigation">—</div>

            <div class="case-block-title">Обґрунтування</div>
            <div class="case-text" id="prev_motivation">—</div>

            <div class="case-block-title">Потрібне рішення / наступний крок</div>
            <div class="case-text" id="prev_request">—</div>

            <div class="case-footer">
                <div class="sign-block">
                    <div>Уповноважена особа</div>
                    <div style="margin-top: 0.3rem; font-weight: normal;"><?= htmlspecialchars($currentUser['username']) ?></div>
                    <div style="margin-top: 0.3rem; font-weight: normal;"><?= $todayDate ?></div>
                    <div class="sign-line">
                        <?php if (!empty($currentUser['signature'])): ?><img src="<?= htmlspecialchars($currentUser['signature']) ?>" alt="Sign"><?php endif; ?>
                    </div>
                </div>
                <div class="stamp">
                    <img src="<?= htmlspecialchars($currentLogo) ?>" alt="Stamp">
                </div>
            </div>
        </div>
    </div>
</div>

<script>
function setClass(cls, el) {
    document.querySelectorAll('.class-tab').forEach(t => t.classList.remove('active'));
    el.classList.add('active');
    document.getElementById('inp_class').value = cls;
    const display = document.getElementById('prev_class_display');
    const wm = document.getElementById('wm_preview');
    
    if (cls === 'public') {
        display.innerHTML = 'Гриф: <strong style="color:#10b981;">ПУБЛІЧНИЙ</strong>';
        wm.style.display = 'none';
    }
    if (cls === 'internal') {
        display.innerHTML = 'Гриф: <strong style="color:#f59e0b;">ДСК</strong>';
        wm.style.display = 'block'; wm.textContent = 'ДСК'; wm.style.color = 'rgba(245,158,11,0.1)';
    }
    if (cls === 'secret') {
        display.innerHTML = 'Гриф: <strong style="color:#ef4444;">ТАЄМНО</strong>';
        wm.style.display = 'block'; wm.textContent = 'ТАЄМНО'; wm.style.color = 'rgba(239,68,68,0.1)';
    }
}

function setTpl(tpl, el) {
    document.querySelectorAll('.tpl-btn').forEach(t => t.classList.remove('active'));
    el.classList.add('active');
    document.getElementById('inp_tpl').value = tpl;
    const tplData = {
        'standard': { pre: "Надходження та розгляд скарги.", fab: "Опис події.", inv: "Проведено розслідування.", mot: "Кваліфікація.", req: "Відкрити провадження." },
        'investigation': { pre: "Початок досудового розслідування.", fab: "Обставини злочину.", inv: "Проведено слідчі дії.", mot: "Кваліфікація за статтею.", req: "Передати матеріали до суду." },
        'corruption': { pre: "Розгляд справи про корупцію.", fab: "Факти хабарництва.", inv: "Перевірка документів.", mot: "Дії підпадають під статтю.", req: "Закрити справу." },
        'traffic': { pre: "Розслідування ДТП.", fab: "Учасники та обставини.", inv: "Огляд місця.", mot: "Порушення ПДР.", req: "Притягнути до відповідальності." }
    };
    if (tplData[tpl]) {
        document.getElementById('inp_preamble').value = tplData[tpl].pre;
        document.getElementById('inp_fabula').value = tplData[tpl].fab;
        document.getElementById('inp_investigation').value = tplData[tpl].inv;
        document.getElementById('inp_motivation').value = tplData[tpl].mot;
        document.getElementById('inp_request').value = tplData[tpl].req;
        updatePreview();
    }
}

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

<script>
(() => {
    const select = document.getElementById('court_docket_id');
    if (!select) return;
    const fields = {
        object_name: document.getElementById('inp_object'),
        subject_name: document.getElementById('inp_subject'),
        articles: document.getElementById('inp_articles'),
        preamble: document.getElementById('inp_preamble'),
        fabula: document.getElementById('inp_fabula'),
        motivation: document.getElementById('inp_motivation'),
        request: document.getElementById('inp_request')
    };
    const automatic = {};
    if (select.value) Object.entries(fields).forEach(([key, field]) => { if (field) automatic[key] = field.value; });
    const update = async () => {
        const id = select.value;
        if (!id) {
            Object.entries(fields).forEach(([key, field]) => { if (field && field.value === automatic[key]) field.value = ''; });
            Object.keys(automatic).forEach(key => delete automatic[key]);
            updatePreview();
            return;
        }
        try {
            const response = await fetch(`case_create.php?petition_preview=${encodeURIComponent(id)}`, {headers:{'Accept':'application/json'}});
            if (!response.ok) return;
            const petition = await response.json();
            const values = {
                object_name: petition.defendant_name,
                subject_name: petition.defendant_name,
                articles: petition.legal_basis,
                preamble: `Провадження відкривається на підставі позовної заяви ${petition.docket_no || ''} · ${petition.title}.`,
                fabula: petition.facts,
                motivation: petition.legal_basis,
                request: petition.requested_relief
            };
            Object.entries(values).forEach(([key, value]) => {
                const field = fields[key];
                if (!field) return;
                if (!field.value.trim() || field.value === automatic[key]) field.value = value || '';
                automatic[key] = field.value;
            });
            updatePreview();
        } catch (error) { console.error('Не вдалося завантажити дані позову для справи.', error); }
    };
    select.addEventListener('change', update);
    if (select.value) update();
})();
</script>

<?php require 'includes/footer.php'; ?>
</body>
</html>
