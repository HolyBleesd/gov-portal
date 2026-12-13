<?php
require 'db.php';
require_once __DIR__ . '/includes/decree_case_links.php';
require_once __DIR__ . '/includes/court_docket.php';
require_once __DIR__ . '/includes/prosecutor_complaints.php';
require_once __DIR__ . '/includes/permissions.php';
require_once __DIR__ . '/includes/criminal_case_workflow.php';
ensureCriminalCaseWorkflowSchema($pdo);
ensureCourtDocketSchema($pdo);
ensureProsecutorComplaintSchema($pdo);
ensureDecreeCaseLinkSchema($pdo);

$slug = $_GET['slug'] ?? '';
$allowedSlugs = ['government','fib','lspd','lscsd','ems','prosecutor','usss','san_guard','court','court_orders','precedents'];
if (!in_array($slug, $allowedSlugs, true)) { header("Location: decrees.php"); exit; }
if ($slug === 'prosecutor') {
    header('Location: decree_create.php?slug=government&ministry=gov_ministry_justice', true, 302);
    exit;
}
$ministries = $slug === 'government' ? government_ministries() : [];
$ministrySlug = $slug === 'government' ? (string)($_GET['ministry'] ?? '') : '';
if ($ministrySlug !== '' && !isset($ministries[$ministrySlug])) { header('Location: decree_agency.php?slug=government'); exit; }
$documentSlug = $ministrySlug !== '' ? $ministrySlug : $slug;
if ($slug === 'government' && $ministrySlug === '') { header('Location: decree_agency.php?slug=government'); exit; }

$stmt = $pdo->prepare("SELECT * FROM decree_agencies WHERE slug = ?");
$stmt->execute([$slug]);
$agency = $stmt->fetch();
if (!$agency && $slug === 'san_guard') {
    $agency = ['slug' => 'san_guard', 'title' => 'San Andreas National Guard', 'description' => 'Офіційні постанови, накази та службові документи Національної гвардії.'];
}
if (!$agency) die("Підрозділ не знайдено.");

$canPost = canPostDecree($pdo, $documentSlug) || ($documentSlug === 'gov_ministry_justice' && canPostDecree($pdo, 'prosecutor'));
if (!$canPost) { court_render_access_page('Немає доступу до офіційної форми', 'Для створення документа потрібен відповідний дозвіл установи. Якщо доступ потрібен для роботи, зверніться до адміністратора порталу.', 403, 'decree_agency.php?slug=' . urlencode($slug) . ($ministrySlug !== '' ? '&ministry=' . urlencode($ministrySlug) : ''), 'До документів установи'); }

$stmt = $pdo->prepare("SELECT username, role, role_id, signature FROM users WHERE id = ?");
$stmt->execute([$_SESSION['user_id']]);
$currentUser = $stmt->fetch();

$isGov = isGovernor();
$roleName = 'Уповноважена особа';
if ($currentUser['role'] === 'governor') { $roleName = 'Губернатор Штату San-Andreas'; }
elseif ($currentUser['role_id']) {
    $rStmt = $pdo->prepare("SELECT name FROM roles WHERE id = ?");
    $rStmt->execute([$currentUser['role_id']]);
    $roleName = $rStmt->fetchColumn() ?: 'Керівник відділу';
}

$meta = agency_meta($documentSlug);
$blankHeader = ['dept' => $meta['dept'], 'sub' => $meta['sub']];
$currentSeal = $meta['seal'];
$initialLinkedCase = trim((string)($_POST['linked_case'] ?? $_GET['linked_case'] ?? ''));
if ($initialLinkedCase === '') {
    $requestedDocket = filter_var($_GET['court_docket_id'] ?? '', FILTER_VALIDATE_INT);
    $requestedCriminal = filter_var($_GET['criminal_case_id'] ?? $_GET['case_id'] ?? '', FILTER_VALIDATE_INT);
    $requestedComplaint = filter_var($_GET['prosecutor_complaint_id'] ?? '', FILTER_VALIDATE_INT);
    if ($requestedDocket) $initialLinkedCase = 'court:' . (int)$requestedDocket;
    elseif ($requestedCriminal) $initialLinkedCase = 'criminal:' . (int)$requestedCriminal;
    elseif ($requestedComplaint) $initialLinkedCase = 'prosecutor:' . (int)$requestedComplaint;
}
$courtDocketChoices=[];$criminalCaseChoices=[];
try{$courtDocketChoices=$pdo->query("SELECT id,docket_no,title,status FROM court_dockets WHERE status NOT IN ('rejected','closed') ORDER BY created_at DESC LIMIT 250")->fetchAll();}catch(PDOException $e){}
try{$prosecutorComplaintChoices=$pdo->query("SELECT id,complaint_no,title,status FROM prosecutor_complaints ORDER BY created_at DESC LIMIT 250")->fetchAll(PDO::FETCH_ASSOC);}catch(PDOException $e){$prosecutorComplaintChoices=[];}
try{
    $highCaseAccess=isGovernor()||isCourtJudge()||canViewCases()||canPostDecree($pdo,'prosecutor');
    $caseQuery=$pdo->prepare('SELECT id,case_number,subject_name,classification,author_id FROM criminal_cases WHERE classification=\'public\' OR author_id=?'.($highCaseAccess?' OR classification IN (\'internal\',\'secret\')':'').' ORDER BY created_at DESC LIMIT 250');
    $caseQuery->execute([(int)$_SESSION['user_id']]);
    foreach($caseQuery->fetchAll(PDO::FETCH_ASSOC) as $caseChoice){
        $formerCreator=(int)$caseChoice['author_id']===(int)$_SESSION['user_id']&&!userIsCurrentCaseCustodian($pdo,$caseChoice,(int)$_SESSION['user_id']);
        if(!$formerCreator)$criminalCaseChoices[]=$caseChoice;
    }
}catch(PDOException $e){}

// ==========================================
// ЗАВАНТАЖЕННЯ ШАБЛОНІВ З БД
// ==========================================
$templates = [];
try {
    $stmt = $pdo->prepare("SELECT * FROM document_templates WHERE agency_slug = ? ORDER BY name ASC");
    $stmt->execute([$documentSlug]);
    $dbTemplates = $stmt->fetchAll();
    
    foreach ($dbTemplates as $t) {
        $reqPerm = $t['required_permission'] ?? 'can_post_decree';
        // Перевіряємо, чи має користувач право використовувати цей шаблон
        if (isGovernor() || can($reqPerm)) {
            $templates[] = [
                'name' => $t['name'],
                'title' => $t['name'], 
                'type' => $t['doc_type'], // decree, order, ukase, warrant
                'body' => $t['body']
            ];
        }
    }
} catch (PDOException $e) {}

// Додаємо порожній варіант на початок
array_unshift($templates, ['name' => '— Пустий документ —', 'title' => '', 'type' => 'decree', 'body' => '']);

$errorMsg = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && csrf_check($_POST['csrf'] ?? null)) {
    $docType = (string)($_POST['doc_type'] ?? 'decree');
    if (!in_array($docType, ['decree','order','ukase','warrant','motion'], true)) $docType = 'decree';
    $classification = $_POST['classification'] ?? 'public';
    if (!in_array($classification, ['public','internal','secret'], true)) $classification = 'public';

    if ($classification === 'secret' && !$isGov && !hasRoleName($pdo, ['Керівник'])) {
        $errorMsg = 'Ви не маєте права створювати документи з грифом «Таємно».';
    } else {
        $title     = trim($_POST['title'] ?? '');
        // The registry assigns the final number from the inserted record ID below.
        $number    = 'TMP-'.bin2hex(random_bytes(6));
        $body      = trim($_POST['body'] ?? '');
        $file_path = null;
        $linkedCaseType='';$linkedCaseId=0;$courtDocketId=null;$criminalCaseId=null;$prosecutorComplaintId=null;
        $linkedCase=trim((string)($_POST['linked_case']??''));
        if($linkedCase!==''){
            $parts=explode(':',$linkedCase,2);$linkedCaseType=$parts[0]??'';$linkedCaseId=filter_var($parts[1]??'',FILTER_VALIDATE_INT)?:0;
            if($linkedCaseType==='court'&&$linkedCaseId>0){$check=$pdo->prepare("SELECT id FROM court_dockets WHERE id=? AND status NOT IN ('rejected','closed')");$check->execute([$linkedCaseId]);if($check->fetchColumn()){$courtDocketId=$linkedCaseId;$linkedCriminal=$pdo->prepare('SELECT id FROM criminal_cases WHERE court_docket_id=? LIMIT 1');$linkedCriminal->execute([$courtDocketId]);$criminalCaseId=(int)($linkedCriminal->fetchColumn()?:0)?:null;}}
            elseif($linkedCaseType==='criminal'&&$linkedCaseId>0){$check=$pdo->prepare('SELECT id,classification,author_id,court_docket_id FROM criminal_cases WHERE id=?');$check->execute([$linkedCaseId]);$linkedRow=$check->fetch();$formerCreator=$linkedRow&&(int)$linkedRow['author_id']===(int)$_SESSION['user_id']&&!userIsCurrentCaseCustodian($pdo,$linkedRow,(int)$_SESSION['user_id']);$canReadLinked=$linkedRow&&!$formerCreator&&(($linkedRow['classification']??'public')==='public'||(int)$linkedRow['author_id']===(int)$_SESSION['user_id']||isGovernor()||isCourtJudge()||canViewCases()||canPostDecree($pdo,'prosecutor'));if($canReadLinked){$criminalCaseId=$linkedCaseId;$courtDocketId=(int)($linkedRow['court_docket_id']??0)?:null;}}
            elseif($linkedCaseType==='prosecutor'&&$linkedCaseId>0){$check=$pdo->prepare('SELECT id FROM prosecutor_complaints WHERE id=?');$check->execute([$linkedCaseId]);if($check->fetchColumn())$prosecutorComplaintId=$linkedCaseId;}
            if($courtDocketId===null&&$criminalCaseId===null&&$prosecutorComplaintId===null)$errorMsg='Оберіть судову справу, кримінальну справу або скаргу до прокуратури, до якої маєте доступ, чи приберіть прив’язку.';
        }

        if (isset($_FILES['file']) && $_FILES['file']['error'] === 0) {
            try { $file_path = security_store_upload($_FILES['file'], ['pdf','doc','docx','jpg','jpeg','png'], 50 * 1024 * 1024, 'decrees'); }
            catch (RuntimeException $e) { $errorMsg = $e->getMessage(); }
        }

        $courtLevel=(string)($_POST['court_level']??'federal');
        if(!in_array($courtLevel,['federal','appellate','supreme'],true))$courtLevel='federal';
        if($docType==='motion' && !$courtDocketId) $errorMsg='Для клопотання оберіть саме судову справу в полі «Судова справа для клопотання» (не рівень суду та не кримінальне провадження).';
        $motionSignerIds=[];
        if($docType==='motion'){$motionSignerIds=array_values(array_unique(array_filter(array_map('intval',array_merge(usersWithPermission($pdo,'can_judge_cases'),usersWithPermission($pdo,'can_review_court_motions'))))));if(!$motionSignerIds)$errorMsg='Немає користувачів із дозволом розглядати судові клопотання.';}

        if ($errorMsg === '' && $title !== '' && $body !== '') {
            $stmt = $pdo->prepare("INSERT INTO decrees (agency_slug, doc_type, classification, author_id, title, number, body, file_path, court_docket_id, criminal_case_id, prosecutor_complaint_id) VALUES (?,?,?,?,?,?,?,?,?,?,?)");
            $stmt->execute([$documentSlug, $docType, $classification, $_SESSION['user_id'], $title, $number, $body, $file_path, $courtDocketId, $criminalCaseId, $prosecutorComplaintId]);
            $newId = (int)$pdo->lastInsertId();
            $numberPrefix = ['decree'=>'DEC','order'=>'ORD','ukase'=>'UKZ','warrant'=>'WAR','motion'=>'MOT'][$docType] ?? 'DOC';
            $documentNumber = 'SA-'.$numberPrefix.'-'.date('y').'-'.str_pad((string)$newId,6,'0',STR_PAD_LEFT);
            $pdo->prepare('UPDATE decrees SET number=? WHERE id=?')->execute([$documentNumber,$newId]);
            if ($criminalCaseId) recordCriminalCaseDocument($pdo, $criminalCaseId, 'linked_decree', 'Документ відомства у матеріалах справи: ' . $title, 'Установа «' . portalAgencyTitle($pdo, $documentSlug) . '» створила документ «' . $title . '» № ' . $documentNumber . '. Зміст: ' . $body, (int)$_SESSION['user_id'], 'Учасники провадження', 'decree', $newId);
            if($docType==='motion'){
                $pdo->prepare('UPDATE decrees SET court_level=?,workflow_status=\'pending\' WHERE id=?')->execute([$courtLevel,$newId]);
                signature_request($pdo,'decree',$newId,$motionSignerIds);
                $pdo->prepare('UPDATE decrees SET required_signatures=? WHERE id=?')->execute([count($motionSignerIds),$newId]);
                foreach($motionSignerIds as $signerId){
                    notify($pdo,$signerId,'decree_sign','Нове клопотання на розгляд',$title,'decree_view.php?id='.$newId.'#motion-review');
                    court_send_portal_mail($pdo,(int)$_SESSION['user_id'],$signerId,'Клопотання на розгляд: '.$title,'Надійшло клопотання до '.['federal'=>'Федерального суду','appellate'=>'Апеляційного суду','supreme'=>'Верховного суду'][$courtLevel].'. Перегляньте бланк і підпишіть його: decree_view.php?id='.$newId.'#motion-review',(int)$courtDocketId);
                }
            }
            log_activity($pdo, $_SESSION['user_id'], 'created', $newId, "Документ: $title", 'decree');
            header("Location: decree_agency.php?slug=" . urlencode($slug) . ($ministrySlug !== '' ? '&ministry=' . urlencode($ministrySlug) : ''));
            exit;
        } elseif ($errorMsg === '') {
            $errorMsg = 'Заповніть заголовок і текст.';
        }
    }
}

$kyivNow = new DateTimeImmutable('now', new DateTimeZone('Europe/Kyiv'));
$todayDate = $kyivNow->format('d.m.Y');
$todayDateTime = $kyivNow->format('d.m.Y H:i');
$linkedCaseLabels = ['' => 'Не пов’язувати зі справою'];
foreach ($courtDocketChoices as $choice) {
    $value = 'court:' . (int)$choice['id'];
    $linkedCaseLabels[$value] = ($choice['docket_no'] ?: 'Позов') . ' · ' . mb_strimwidth((string)$choice['title'], 0, 52, '…', 'UTF-8');
}
foreach ($prosecutorComplaintChoices as $choice) {
    $value = 'prosecutor:' . (int)$choice['id'];
    $linkedCaseLabels[$value] = ($choice['complaint_no'] ?: 'Скарга') . ' · ' . mb_strimwidth((string)$choice['title'], 0, 52, '…', 'UTF-8');
}
foreach ($criminalCaseChoices as $choice) {
    $value = 'criminal:' . (int)$choice['id'];
    $linkedCaseLabels[$value] = $choice['case_number'] . ' · ' . mb_strimwidth((string)$choice['subject_name'], 0, 52, '…', 'UTF-8');
}
$initialLinkedCaseLabel = $linkedCaseLabels[$initialLinkedCase] ?? 'Оберіть справу';
$pageTitle = 'Створення документа — ' . ($ministrySlug !== '' ? $ministries[$ministrySlug]['title'] : $agency['title']);
$active = 'decrees';
require 'includes/header.php';
?>

<style>
    body { background-color: #0b0e14; color: #e5e7eb; font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; }
    
    /* ================= МАКЕТ ================= */
    .editor-page { display: grid; grid-template-columns: 480px 1fr; height: calc(100vh - 64px); overflow: hidden; }
    
    /* ================= ЛІВА ПАНЕЛЬ ================= */
    .editor-sidebar { background: #0f1115; border-right: 1px solid #2a2d35; display: flex; flex-direction: column; overflow-y: auto; padding: 2.5rem 2rem; }
    .editor-sidebar::-webkit-scrollbar { width: 6px; }
    .editor-sidebar::-webkit-scrollbar-track { background: transparent; }
    .editor-sidebar::-webkit-scrollbar-thumb { background: #2a2d35; border-radius: 10px; }
    
    .editor-header { margin-bottom: 2rem; }
    .editor-header h1 { font-size: 1.8rem; color: #fff; margin: 0 0 0.4rem 0; font-weight: 700; letter-spacing: -0.5px; }
    .editor-header p { color: #9ca3af; font-size: 0.95rem; margin: 0; }

    .form-card { background: #16181d; border: 1px solid #272a30; border-radius: 12px; padding: 1.5rem; margin-bottom: 1.5rem; box-shadow: 0 4px 6px rgba(0,0,0,0.1); }
    .form-card-title { font-size: 0.75rem; text-transform: uppercase; letter-spacing: 1px; color: #6b7280; margin-bottom: 1.2rem; display: flex; align-items: center; gap: 0.5rem; font-weight: 700; }
    .form-card-title svg { width: 16px; height: 16px; color: #60a5fa; }

    /* Шаблони */
    .templates-grid { display: grid; grid-template-columns: 1fr; gap: 0.5rem; max-height: 250px; overflow-y: auto; padding-right: 0.5rem; }
    .templates-grid::-webkit-scrollbar { width: 4px; }
    .templates-grid::-webkit-scrollbar-thumb { background: #3b82f6; border-radius: 4px; }
    .template-btn { 
        padding: 0.8rem 1rem; font-size: 0.85rem; text-align: left; background: #0f1115; 
        border: 1px solid #272a30; border-radius: 8px; cursor: pointer; color: #d1d5db; 
        transition: all 0.2s; display: flex; align-items: center; gap: 0.8rem; 
    }
    .template-btn:hover { border-color: #3b82f6; color: #fff; background: rgba(59,130,246,0.08); transform: translateX(2px); }
    .template-btn.active { background: rgba(59,130,246,0.15); border-color: #3b82f6; color: #fff; box-shadow: 0 0 10px rgba(59,130,246,0.2); }
    .template-btn svg { width: 16px; height: 16px; color: #60a5fa; flex-shrink: 0; }

    /* Типи документів */
    .doc-type-tabs { display: flex; gap: 0.5rem; background: #0f1115; padding: 0.4rem; border-radius: 8px; margin-bottom: 1rem; border: 1px solid #272a30; }
    .doc-type-tab { flex: 1; text-align: center; padding: 0.7rem; border-radius: 6px; cursor: pointer; font-weight: 600; font-size: 0.85rem; color: #9ca3af; transition: all 0.2s; border: 1px solid transparent; }
    .doc-type-tab:hover { color: #fff; background: rgba(255,255,255,0.05); }
    .doc-type-tab.active { background: #3b82f6; color: #fff; box-shadow: 0 4px 12px rgba(59, 130, 246, 0.3); }
.doc-type-tabs { display:grid; grid-template-columns:repeat(auto-fit,minmax(78px,1fr)); gap:.35rem; }
.doc-type-tab { min-width:0; padding:.55rem .35rem; font-size:.76rem; line-height:1.2; white-space:normal; }

    /* Гриф секретності */
    .classification-tabs { display: flex; flex-direction: column; gap: 0.5rem; }
    .class-tab { display: flex; align-items: center; gap: 0.6rem; padding: 0.7rem 0.9rem; border-radius: 8px; cursor: pointer; border: 1px solid #2a2d35; background: #0f1115; transition: all 0.2s; }
    .class-tab:hover { border-color: #4b5563; }
    .class-tab.active { border-color: currentColor; box-shadow: 0 0 0 2px rgba(255,255,255,0.05); }
    .class-tab.public.active { color: #10b981; background: rgba(16, 185, 129, 0.1); border-color: #10b981; }
    .class-tab.internal.active { color: #f59e0b; background: rgba(245, 158, 11, 0.1); border-color: #f59e0b; }
    .class-tab.secret.active { color: #ef4444; background: rgba(239, 68, 68, 0.1); border-color: #ef4444; }
    .class-tab.disabled { opacity: 0.4; cursor: not-allowed; }
    .class-tab .dot { width: 10px; height: 10px; border-radius: 50%; flex-shrink: 0; }
    .class-tab.public .dot { background: #10b981; }
    .class-tab.internal .dot { background: #f59e0b; }
    .class-tab.secret .dot { background: #ef4444; }
    .class-tab .info { flex: 1; }
    .class-tab .info strong { display: block; font-size: 0.9rem; color: #e5e7eb; }
    .class-tab .info small { font-size: 0.75rem; color: #9ca3af; }

    /* Поля форми */
    .form-group { margin-bottom: 1.2rem; }
    .form-group label { display: block; font-size: 0.85rem; font-weight: 500; color: #d1d5db; margin-bottom: 0.6rem; }
    .form-group input[type="text"], .form-group textarea { 
        width: 100%; background: #0f1115; border: 1px solid #2a2d35; color: #f3f4f6; 
        padding: 0.9rem 1rem; border-radius: 8px; font-family: inherit; font-size: 0.95rem; 
        transition: all 0.2s; box-sizing: border-box; 
    }
    .form-group input:focus, .form-group textarea:focus { outline: none; border-color: #3b82f6; box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.15); }
    .form-group textarea { resize: vertical; min-height: 250px; line-height: 1.6; }

    .file-upload-wrapper { position: relative; overflow: hidden; display: block; }
    .file-upload-wrapper input[type=file] { font-size: 100px; position: absolute; left: 0; top: 0; opacity: 0; cursor: pointer; height: 100%; width: 100%; }
    .file-upload-btn { border: 1px dashed #4b5563; background: #0f1115; color: #9ca3af; padding: 1rem; text-align: center; border-radius: 8px; cursor: pointer; transition: all 0.2s; display: flex; align-items: center; justify-content: center; gap: 0.5rem; font-size: 0.9rem; }
    .file-upload-wrapper:hover .file-upload-btn { border-color: #3b82f6; color: #3b82f6; background: rgba(59, 130, 246, 0.05); }

    .editor-actions { display: flex; gap: 1rem; margin-top: 1rem; margin-bottom: 2rem; }
    .btn-cancel { flex: 1; background: transparent; border: 1px solid #4b5563; color: #d1d5db; padding: 0.9rem; border-radius: 8px; cursor: pointer; text-align: center; text-decoration: none; font-weight: 600; transition: all 0.2s; }
    .btn-cancel:hover { background: #1f2937; color: #fff; }
    .btn-submit { flex: 2; background: #3b82f6; border: none; color: #fff; padding: 0.9rem; border-radius: 8px; cursor: pointer; font-weight: 600; transition: all 0.2s; box-shadow: 0 4px 12px rgba(59, 130, 246, 0.3); display: flex; align-items: center; justify-content: center; gap: 0.5rem; }
    .btn-submit:hover { background: #2563eb; transform: translateY(-1px); }

    .error-alert { background: rgba(239, 68, 68, 0.1); border: 1px solid rgba(239, 68, 68, 0.3); color: #ef4444; padding: 1rem; border-radius: 8px; margin-bottom: 1.5rem; font-size: 0.9rem; }

    /* ================= ПРАВА ПАНЕЛЬ (ПРЕВ'Ю) ================= */
    .editor-preview-area { background: #12141a; padding: 3rem; overflow-y: auto; display: flex; justify-content: center; align-items: flex-start; }
    
    .a4-sheet { 
        width: 100%; max-width: 720px; min-height: 1018px; 
        background: #fdfbf7; color: #1a1a1a; padding: 75px 65px; 
        box-shadow: 0 25px 60px rgba(0, 0, 0, 0.5); border-radius: 2px; 
        position: relative; display: flex; flex-direction: column; 
        font-family: "Times New Roman", Times, serif; box-sizing: border-box; 
        overflow: hidden; flex-shrink: 0; transition: all 0.3s ease;
    }
    
    /* Стилі для Ордера */
    .a4-sheet.warrant-mode { border-top: 8px solid #1a1a1a; }
    
    .a4-border { position: absolute; inset: 16px; border: 3px solid #3e362e; outline: 1px solid #c5a059; outline-offset: -7px; pointer-events: none; box-shadow: inset 0 0 15px rgba(0,0,0,0.1); }
    .a4-watermark { position: absolute; top: 50%; left: 50%; transform: translate(-50%, -50%); width: 500px; height: 500px; opacity: 0.04; pointer-events: none; display: flex; align-items: center; justify-content: center; }
    .a4-watermark img { width: 100%; height: 100%; object-fit: contain; }
    
    .a4-header { text-align: center; position: relative; z-index: 2; margin-bottom: 35px; display: flex; flex-direction: column; align-items: center; }
    .a4-emblem-img { width: 85px; height: 85px; margin: 0 auto 15px; object-fit: contain; }
    .a4-dept { font-size: 20px; font-weight: 700; letter-spacing: 2px; color: #2c251e; text-transform: uppercase; margin-bottom: 5px; }
    .a4-sub { font-size: 13px; letter-spacing: 3px; color: #555; text-transform: uppercase; position: relative; display: inline-block; }
    .a4-sub::before, .a4-sub::after { content: '—'; margin: 0 10px; color: #999; }
    
    .a4-classification { position: absolute; top: 40px; right: 45px; z-index: 3; font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: 1.5px; padding: 4px 10px; border: 1.5px solid; border-radius: 3px; }
    .a4-classification.public { display: none; }
    .a4-classification.internal { color: #b45309; border-color: #b45309; background: #fef3c7; }
    .a4-classification.secret { color: #b91c1c; border-color: #b91c1c; background: #fee2e2; }
    
    .a4-meta-row { display: flex; justify-content: space-between; font-size: 14px; color: #333; margin-bottom: 30px; font-weight: 700; position: relative; z-index: 2; border-bottom: 1px solid #ccc; padding-bottom: 12px; }
    .a4-doc-type { text-align: center; font-size: 28px; font-weight: 700; text-transform: uppercase; color: #111; margin-bottom: 5px; position: relative; z-index: 2; letter-spacing: 2px; }
    .a4-doc-title { text-align: center; font-size: 18px; font-weight: 700; color: #333; margin-bottom: 30px; line-height: 1.4; word-break: break-word; position: relative; z-index: 2; font-style: italic; }
    .a4-doc-body { font-size: 16px; line-height: 1.65; color: #1a1a1a; text-align: justify; white-space: pre-wrap; word-break: break-word; flex: 1; position: relative; z-index: 2; }
    
    .a4-placeholder { color: #888; font-style: italic; text-align: center; display: block; margin-top: 50px; }
    
    .a4-footer { margin-top: 50px; display: flex; justify-content: space-between; align-items: flex-end; gap: 1rem; position: relative; z-index: 2; }
    .a4-sign-block { font-size: 15px; color: #111; line-height: 1.5; font-weight: 700; }
    .a4-sign-name { font-weight: 400; margin-top: 5px; font-size: 16px; }
    .a4-sign-line { margin-top: 30px; border-bottom: 1px solid #333; width: 220px; font-style: italic; font-size: 14px; color: #555; padding-bottom: 2px; position: relative; min-height: 40px; display: flex; align-items: flex-end; }
    .a4-sign-img { max-height: 50px; max-width: 200px; object-fit: contain; position: absolute; bottom: 5px; left: 0; }
    .a4-stamp { width: 150px; height: 150px; display: flex; align-items: center; justify-content: center; transform: rotate(-8deg); opacity: 0.85; flex-shrink: 0; mix-blend-mode: multiply; }
    .a4-stamp img { width: 100%; height: 100%; object-fit: contain; filter: grayscale(100%) contrast(120%); }

    @media (max-width: 1200px) { .editor-page { grid-template-columns: 400px 1fr; } .a4-sheet { padding: 50px 40px; min-height: 850px; } }
    @media (max-width: 900px) { .editor-page { display: flex; flex-direction: column; height: auto; overflow: visible; } .editor-sidebar { border-right: none; border-bottom: 1px solid #2a2d35; } .editor-preview-area { padding: 1.5rem; } .a4-sheet { padding: 30px 20px; min-height: 600px; } .a4-dept { font-size: 16px; } .a4-doc-type { font-size: 20px; } .a4-doc-title { font-size: 15px; } }
.decree-case-link-card select,.case-picker-search{box-sizing:border-box;width:100%;padding:.8rem .9rem;border:1px solid #343d4c;border-radius:9px;background:#111720;color:#e8ebf3;font:inherit}.decree-case-link-card select:focus,.case-picker-search:focus{outline:none;border-color:#688cff;box-shadow:0 0 0 3px #5278ed25}.decree-case-link-card small{display:block;color:#9ba6b8;line-height:1.5;margin-top:.4rem}.case-picker{position:relative}.case-picker-control{position:relative}.case-picker-search{padding-right:2.7rem;text-overflow:ellipsis}.case-picker-toggle{position:absolute;top:50%;right:7px;transform:translateY(-50%);width:32px;height:32px;border:0;border-radius:7px;background:transparent;color:#9eacc2;cursor:pointer}.case-picker-toggle:hover{background:#ffffff0b;color:#fff}.case-picker-list{position:absolute;z-index:40;top:calc(100% + 6px);left:0;right:0;max-height:min(320px,45vh);overflow:auto;padding:5px;border:1px solid #384458;border-radius:12px;background:#111720;box-shadow:0 18px 42px #0009}.case-picker-list[hidden]{display:none}.case-picker-option{display:grid;width:100%;gap:3px;padding:9px 10px;border:0;border-radius:8px;background:transparent;color:#eef2fa;text-align:left;cursor:pointer}.case-picker-option:hover,.case-picker-option[aria-selected=true],.case-picker-option.is-active{background:#202b40}.case-picker-option strong{font-size:.85rem;font-weight:650;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}.case-picker-option span{font-size:.66rem;font-weight:800;letter-spacing:.1em;text-transform:uppercase;color:#91a5ca}.case-picker-empty{padding:12px;color:#a6b0c1;font-size:.84rem}.case-picker-count{margin:.45rem 0 0;color:#8492aa;font-size:.74rem}@media(max-width:700px){.case-picker-list{max-height:42vh}}</style>

<div class="editor-page">
    <!-- ЛІВА ПАНЕЛЬ (ФОРМА) -->
    <div class="editor-sidebar">
        <div class="editor-header">
            <h1>Новий документ</h1>
            <p><?= htmlspecialchars($ministrySlug !== '' ? $ministries[$ministrySlug]['title'] : $agency['title']) ?></p>
        </div>

        <?php if ($errorMsg): ?><div class="error-alert"><?= htmlspecialchars($errorMsg) ?></div><?php endif; ?>

        <form method="post" enctype="multipart/form-data" id="decreeForm" autocomplete="off" autocorrect="off" autocapitalize="off" spellcheck="false">
            <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
            <input type="hidden" name="doc_type" id="docTypeInput" value="decree">
            <input type="hidden" name="classification" id="classificationInput" value="public">

            <div class="form-card">
                <div class="form-card-title">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/></svg>
                    Оберіть шаблон (необов'язково)
                </div>
                <div class="templates-grid">
                    <?php foreach ($templates as $i => $tpl): ?>
                        <button type="button" class="template-btn <?= $i === 0 ? 'active' : '' ?>" data-idx="<?= $i ?>" data-type="<?= htmlspecialchars($tpl['type']) ?>">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/></svg>
                            <?= htmlspecialchars($tpl['name']) ?>
                        </button>
                    <?php endforeach; ?>
                </div>
            </div>

            <div class="form-card">
                <div class="form-card-title">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 20h9"/><path d="M16.5 3.5a2.121 2.121 0 0 1 3 3L7 19l-4 1 1-4L16.5 3.5z"/></svg>
                    Тип документа
                </div>
                <div class="doc-type-tabs">
                    <div class="doc-type-tab active" data-type="decree" onclick="setDocType('decree')">Постанова</div>
                    <div class="doc-type-tab" data-type="order" onclick="setDocType('order')">Наказ</div>
                    <div class="doc-type-tab" data-type="ukase" onclick="setDocType('ukase')">Указ</div>
                    <div class="doc-type-tab" data-type="warrant" onclick="setDocType('warrant')">Ордер</div>
                    <div class="doc-type-tab" data-type="motion" onclick="setDocType('motion')">Клопотання</div>
                </div>
            </div>

            <div class="form-card" id="motionCourtCard" hidden>
                <div class="form-card-title">Адресат клопотання</div>
                <div class="form-group"><label for="courtLevelSelect">Рівень суду</label><select id="courtLevelSelect" name="court_level"><option value="federal">Федеральний суд</option><option value="appellate">Апеляційний суд</option><option value="supreme">Верховний суд</option></select></div>
                <small>Нижче оберіть зареєстровану судову справу. Рівень суду сам по собі не замінює прив’язку до справи.</small>
            </div>

            <div class="form-card">
                <div class="form-card-title">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
                    Гриф секретності
                </div>
                <div class="classification-tabs">
                    <div class="class-tab public active" data-class="public" onclick="setClassification('public')">
                        <span class="dot"></span>
                        <div class="info"><strong>Публічний</strong><small>Доступний всім</small></div>
                    </div>
                    <div class="class-tab internal" data-class="internal" onclick="setClassification('internal')">
                        <span class="dot"></span>
                        <div class="info"><strong>ДСК</strong><small>Лише для відділу</small></div>
                    </div>
                    <div class="class-tab secret <?= (!$isGov && !hasRoleName($pdo, ['Керівник'])) ? 'disabled' : '' ?>" data-class="secret" onclick="<?= (!$isGov && !hasRoleName($pdo, ['Керівник'])) ? 'return false;' : "setClassification('secret')" ?>">
                        <span class="dot"></span>
                        <div class="info"><strong>Таємно</strong><small>Губернатор / Керівник</small></div>
                    </div>
                </div>
            </div>

            <div class="form-card">
                <div class="form-card-title">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="16"/><line x1="8" y1="12" x2="16" y2="12"/></svg>
                    Метадані
                </div>
                <div class="form-group">
                    <label>Реєстраційний номер</label>
                    <input type="text" id="decreeInputNumber" value="Присвоюється автоматично після збереження" readonly aria-readonly="true">
                </div>
                <div class="form-group">
                    <label>Заголовок</label>
                    <input type="text" name="title" id="decreeInputTitle" placeholder="Про..." required autocomplete="off" autocorrect="off" autocapitalize="off" spellcheck="false" oninput="updateA4Preview()">
                </div>
            </div>

            <div class="form-card decree-case-link-card">
                <div class="form-card-title">ПОВ’ЯЗАТИ ЗІ СПРАВОЮ</div>
                <div class="form-group">
                    <label for="linkedCaseSearch" id="linkedCaseLabel">Справа, якої стосується документ</label>
                    <div class="case-picker" id="linkedCasePicker">
                        <input type="hidden" id="linkedCaseSelect" name="linked_case" value="<?= htmlspecialchars($initialLinkedCase, ENT_QUOTES, 'UTF-8') ?>">
                        <div class="case-picker-control"><input class="case-picker-search" type="text" id="linkedCaseSearch" role="combobox" aria-autocomplete="list" aria-expanded="false" aria-controls="linkedCaseOptions" aria-label="Пошук судової або прокурорської справи" autocomplete="off" placeholder="Пошук за номером або назвою…" value="<?= htmlspecialchars($initialLinkedCaseLabel, ENT_QUOTES, 'UTF-8') ?>"><button type="button" class="case-picker-toggle" id="linkedCaseToggle" aria-label="Показати список справ" aria-expanded="false">⌄</button></div>
                        <div class="case-picker-list" id="linkedCaseOptions" role="listbox" aria-label="Доступні справи" hidden>
                            <button type="button" class="case-picker-option" role="option" data-kind="none" data-value="" data-label="Не пов’язувати зі справою" data-search="не пов’язувати зі справою" aria-selected="<?= $initialLinkedCase===''?'true':'false' ?>"><span>Без прив’язки</span><strong>Не пов’язувати зі справою</strong></button>
                            <?php foreach($courtDocketChoices as $choice): $choiceValue='court:'.(int)$choice['id']; $choiceLabel=$linkedCaseLabels[$choiceValue]??$choice['docket_no']; $choiceSearch=trim($choice['docket_no'].' '.$choice['title'].' '.$choice['status']); ?><button type="button" class="case-picker-option" role="option" data-kind="court" data-value="<?= htmlspecialchars($choiceValue,ENT_QUOTES,'UTF-8') ?>" data-label="<?= htmlspecialchars($choiceLabel,ENT_QUOTES,'UTF-8') ?>" data-search="<?= htmlspecialchars($choiceSearch,ENT_QUOTES,'UTF-8') ?>" aria-selected="<?= $initialLinkedCase===$choiceValue?'true':'false' ?>"><span>Судова справа · <?= htmlspecialchars($choice['status']) ?></span><strong><?= htmlspecialchars($choiceLabel) ?></strong></button><?php endforeach; ?>
                            <?php foreach($prosecutorComplaintChoices as $choice): $choiceValue='prosecutor:'.(int)$choice['id']; $choiceLabel=$linkedCaseLabels[$choiceValue]??$choice['complaint_no']; $choiceSearch=trim($choice['complaint_no'].' '.$choice['title'].' '.$choice['status']); ?><button type="button" class="case-picker-option" role="option" data-kind="prosecutor" data-value="<?= htmlspecialchars($choiceValue,ENT_QUOTES,'UTF-8') ?>" data-label="<?= htmlspecialchars($choiceLabel,ENT_QUOTES,'UTF-8') ?>" data-search="<?= htmlspecialchars($choiceSearch,ENT_QUOTES,'UTF-8') ?>" aria-selected="<?= $initialLinkedCase===$choiceValue?'true':'false' ?>"><span>Звернення до прокуратури · <?= htmlspecialchars($choice['status']) ?></span><strong><?= htmlspecialchars($choiceLabel) ?></strong></button><?php endforeach; ?>
                            <?php foreach($criminalCaseChoices as $choice): $choiceValue='criminal:'.(int)$choice['id']; $choiceLabel=$linkedCaseLabels[$choiceValue]??$choice['case_number']; $choiceSearch=trim($choice['case_number'].' '.$choice['subject_name']); ?><button type="button" class="case-picker-option" role="option" data-kind="criminal" data-value="<?= htmlspecialchars($choiceValue,ENT_QUOTES,'UTF-8') ?>" data-label="<?= htmlspecialchars($choiceLabel,ENT_QUOTES,'UTF-8') ?>" data-search="<?= htmlspecialchars($choiceSearch,ENT_QUOTES,'UTF-8') ?>" aria-selected="<?= $initialLinkedCase===$choiceValue?'true':'false' ?>"><span>Кримінальне провадження</span><strong><?= htmlspecialchars($choiceLabel) ?></strong></button><?php endforeach; ?>
                            <div class="case-picker-empty" id="linkedCaseNoResults" hidden>За цим запитом справ не знайдено.</div>
                        </div>
                        <div class="case-picker-count" id="linkedCaseCount" aria-live="polite"></div>
                    </div>
                    <small>Для постанови про початок розслідування оберіть справу, до якої додати документ. Доступ до самого документа й далі визначається його грифом.</small>
                </div>
            </div>

            <div class="form-card">
                <div class="form-card-title">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="17" y1="10" x2="3" y2="10"/><line x1="21" y1="6" x2="3" y2="6"/><line x1="21" y1="14" x2="3" y2="14"/><line x1="17" y1="18" x2="3" y2="18"/></svg>
                    Текст
                </div>
                <div class="form-group">
                    <textarea name="body" id="decreeInputBody" placeholder="Введіть текст..." required autocomplete="off" autocorrect="off" autocapitalize="off" spellcheck="false" oninput="updateA4Preview()"></textarea>
                </div>
            </div>

            <div class="form-card">
                <div class="form-card-title">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21.44 11.05l-9.19 9.19a6 6 0 0 1-8.49-8.49l9.19-9.19a4 4 0 0 1 5.66 5.66l-9.2 9.19a2 2 0 0 1-2.83-2.83l8.49-8.48"/></svg>
                    Файл (необов'язково)
                </div>
                <div class="form-group">
                    <div class="file-upload-wrapper">
                        <input type="file" name="file" id="decreeFileInput" accept=".pdf,.doc,.docx,.jpg,.jpeg,.png">
                        <div class="file-upload-btn">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="17 8 12 3 7 8"/><line x1="12" y1="3" x2="12" y2="15"/></svg>
                            <span id="decreeFileDisplay">Прикріпити файл...</span>
                        </div>
                    </div>
                </div>
            </div>

            <div class="editor-actions">
                <a href="decree_agency.php?slug=<?= urlencode($slug) ?><?= $ministrySlug !== '' ? '&amp;ministry=' . urlencode($ministrySlug) : '' ?>" class="btn-cancel">Скасувати</a>
                <button type="submit" class="btn-submit">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 19l7-7 3 3-7 7-3-3z"/><path d="M18 13l-1.5-7.5L2 2l3.5 14.5L13 18l5-5z"/><path d="M2 2l7.586 7.586"/><circle cx="11" cy="11" r="2"/></svg>
                    Опублікувати
                </button>
            </div>
        </form>
    </div>

    <!-- ПРАВА ПАНЕЛЬ (ПРЕВ'Ю) -->
    <div class="editor-preview-area">
        <div class="a4-sheet" id="a4Sheet">
            <div class="a4-border"></div>
            <div class="a4-classification public" id="a4ClassificationLabel"></div>
            <div class="a4-watermark"><img src="<?= htmlspecialchars($currentSeal) ?>" alt="Watermark"></div>
            
            <div class="a4-header">
                <img src="<?= htmlspecialchars($currentSeal) ?>" alt="Logo" class="a4-emblem-img">
                <div class="a4-dept"><?= htmlspecialchars($blankHeader['dept']) ?></div>
                <div class="a4-sub"><?= htmlspecialchars($blankHeader['sub']) ?></div>
            </div>
            
            <div class="a4-meta-row">
                <span>РЕЄСТР № <span id="a4PreviewNumber">___</span></span>
                <span>ДАТА Й ЧАС: <?= $todayDateTime ?></span>
            </div>
            
            <div class="a4-doc-type" id="a4PreviewType">ПОСТАНОВА</div>
            <div class="a4-doc-title" id="a4PreviewTitle">[ЗАГОЛОВОК]</div>
            <div class="a4-doc-body" id="a4PreviewBody"><span class="a4-placeholder">Текст з'явиться тут...</span></div>
            
            <div class="a4-footer">
                <div class="a4-sign-block">
                    <div><?= htmlspecialchars($roleName) ?></div>
                    <div class="a4-sign-name"><?= htmlspecialchars($currentUser['username']) ?></div>
                    <div class="a4-sign-line">
                        <?php if (!empty($currentUser['signature']) && file_exists($currentUser['signature'])): ?>
                            <img src="<?= htmlspecialchars($currentUser['signature']) ?>" class="a4-sign-img" alt="Підпис">
                        <?php endif; ?>
                    </div>
                </div>
                <div class="a4-stamp"><img src="<?= htmlspecialchars($currentSeal) ?>" alt="Печатка"></div>
            </div>
        </div>
    </div>
</div>

<script>
const templates = <?= json_encode($templates, JSON_UNESCAPED_UNICODE) ?>;
const templateRuntimeVars = <?= json_encode([
    'date' => $todayDate,
    'time' => $kyivNow->format('H:i'),
    'date_time' => $todayDateTime,
    'officer_name' => $currentUser['username'] ?? '',
    'author_name' => $currentUser['username'] ?? '',
], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>;
const casePicker=document.getElementById('linkedCasePicker');
if(casePicker){
    const caseValue=document.getElementById('linkedCaseSelect');
    const caseSearch=document.getElementById('linkedCaseSearch');
    const caseOptions=document.getElementById('linkedCaseOptions');
    const caseToggle=document.getElementById('linkedCaseToggle');
    const caseNoResults=document.getElementById('linkedCaseNoResults');
    const caseCount=document.getElementById('linkedCaseCount');
    const options=Array.from(caseOptions.querySelectorAll('[role="option"]'));
    let activeOption=-1;
    let motionOnlyCourt=false;
    const normalize=value=>String(value||'').trim().toLocaleLowerCase('uk');
    const visibleOptions=()=>options.filter(option=>!option.hidden);
    const setExpanded=expanded=>{
        caseOptions.hidden=!expanded;
        caseSearch.setAttribute('aria-expanded',expanded?'true':'false');
        caseToggle.setAttribute('aria-expanded',expanded?'true':'false');
    };
    const updateFilter=()=>{
        const query=normalize(caseSearch.value);
        let visible=0;
        options.forEach((option,index)=>{
            const matches=(!motionOnlyCourt||option.dataset.kind==='court')&&(!query||normalize(option.dataset.search||option.dataset.label).includes(query));
            option.hidden=!matches;
            option.classList.remove('is-active');
            if(matches)visible++;
        });
        caseNoResults.hidden=visible>0;
        caseCount.textContent=query?`${visible} ${visible===1?'результат':'результатів'}`:'Почніть вводити номер або назву справи';
        if(activeOption>=0&&options[activeOption]&&!options[activeOption].hidden)activate(activeOption,false);
        else{activeOption=-1;caseSearch.removeAttribute('aria-activedescendant');}
    };
    const activate=(index,scroll=true)=>{
        const shown=visibleOptions();if(!shown.length){activeOption=-1;return;}
        const option=shown[Math.max(0,Math.min(index,shown.length-1))];
        options.forEach(item=>item.classList.remove('is-active'));
        option.classList.add('is-active');activeOption=options.indexOf(option);
        if(!option.id)option.id='linked-case-option-'+activeOption;
        caseSearch.setAttribute('aria-activedescendant',option.id);
        if(scroll)option.scrollIntoView({block:'nearest'});
    };
    const choose=option=>{
        caseValue.value=option.dataset.value||'';caseSearch.value=option.dataset.label||'';
        options.forEach(item=>{item.setAttribute('aria-selected',item===option?'true':'false');item.classList.remove('is-active');});
        setExpanded(false);caseSearch.removeAttribute('aria-activedescendant');
        caseValue.dispatchEvent(new Event('change',{bubbles:true}));
    };
    const open=()=>{setExpanded(true);activeOption=-1;updateFilter();};
    const close=(restore=true)=>{
        setExpanded(false);caseSearch.removeAttribute('aria-activedescendant');
        options.forEach(item=>item.classList.remove('is-active'));
        if(restore){const selected=options.find(option=>(option.dataset.value||'')===caseValue.value);caseSearch.value=selected?.dataset.label||'';}
    };
    caseSearch.addEventListener('focus',()=>{caseSearch.value='';activeOption=-1;open();});
    caseSearch.addEventListener('input',()=>{if(caseSearch.value!==((options.find(option=>(option.dataset.value||'')===caseValue.value)?.dataset.label)||'')){caseValue.value='';options.forEach(option=>option.setAttribute('aria-selected','false'));}activeOption=-1;open();});
    caseSearch.addEventListener('keydown',event=>{
        const shown=visibleOptions();
        if(event.key==='ArrowDown'){event.preventDefault();if(caseOptions.hidden)open();activate(activeOption<0?0:shown.findIndex(option=>options.indexOf(option)===activeOption)+1);}
        else if(event.key==='ArrowUp'){event.preventDefault();if(caseOptions.hidden)open();activate(activeOption<0?shown.length-1:shown.findIndex(option=>options.indexOf(option)===activeOption)-1);}
        else if(event.key==='Enter'&&!caseOptions.hidden){event.preventDefault();const option=options[activeOption];if(option&&!option.hidden)choose(option);}
        else if(event.key==='Escape'&&!caseOptions.hidden){event.preventDefault();close(true);}
    });
    caseOptions.addEventListener('click',event=>{const option=event.target.closest('[role="option"]');if(option)choose(option);});
    caseOptions.addEventListener('mousemove',event=>{const option=event.target.closest('[role="option"]');if(option&&!option.hidden)activate(options.indexOf(option),false);});
    caseToggle.addEventListener('click',()=>{if(caseOptions.hidden){caseSearch.focus();open();}else close(true);});
    document.getElementById('docTypeInput')?.addEventListener('change',()=>{
        motionOnlyCourt=document.getElementById('docTypeInput').value==='motion';
        const selected=options.find(option=>(option.dataset.value||'')===caseValue.value);
        if(motionOnlyCourt&&selected?.dataset.kind!=='court'){
            caseValue.value='';caseSearch.value='';
            options.forEach(option=>option.setAttribute('aria-selected','false'));
        }
        const label=document.getElementById('linkedCaseLabel');
        if(label)label.textContent=motionOnlyCourt?'Судова справа для клопотання':'Справа, якої стосується документ';
        caseSearch.placeholder=motionOnlyCourt?'Знайдіть судову справу за номером або назвою…':'Пошук за номером або назвою…';
        if(!caseOptions.hidden)updateFilter();
    });
    document.addEventListener('pointerdown',event=>{if(!casePicker.contains(event.target)&&!caseOptions.hidden)close(true);});
    const caseForm=casePicker.closest('form');
    caseForm?.addEventListener('submit',event=>{if(document.getElementById('docTypeInput')?.value==='motion'&&!caseValue.value){event.preventDefault();caseSearch.setCustomValidity('Оберіть судову справу для клопотання.');caseSearch.reportValidity();caseSearch.focus();open();}else caseSearch.setCustomValidity('');});
    caseCount.textContent='Введіть номер або назву справи для пошуку';
}
function renderDocumentTemplate(source) {
    return String(source || '').replace(/{{\s*([a-zA-Z0-9_]+)\s*}}/g, (match, key) =>
        Object.prototype.hasOwnProperty.call(templateRuntimeVars, key) ? templateRuntimeVars[key] : match
    );
}

// Словник назв для заголовків
const typeNames = { 
    decree: "ПОСТАНОВА", 
    order: "НАКАЗ", 
    ukase: "УКАЗ", 
    warrant: "ОРДЕР",
    motion: "КЛОПОТАННЯ"
};

// Обробка кліку на шаблон
document.querySelectorAll('.template-btn').forEach((btn) => {
    btn.addEventListener('click', () => {
        document.querySelectorAll('.template-btn').forEach(b => b.classList.remove('active'));
        btn.classList.add('active');
        
        const idx = btn.dataset.idx;
        const tpl = templates[idx];
        
        document.getElementById('decreeInputTitle').value = tpl.title || '';
        document.getElementById('decreeInputBody').value = renderDocumentTemplate(tpl.body || '');
        
        // Встановлюємо тип документа з шаблону
        if (tpl.type) {
            setDocType(tpl.type);
        }
        updateA4Preview();
    });
});

function setDocType(type) {
    // Оновлюємо таби
    document.querySelectorAll('.doc-type-tab').forEach(tab => {
        tab.classList.toggle('active', tab.dataset.type === type);
    });
    document.getElementById('docTypeInput').value = type;
    document.getElementById('docTypeInput').dispatchEvent(new Event('change'));
    const motionCard=document.getElementById('motionCourtCard');
    if(motionCard)motionCard.hidden=type!=='motion';
    const linkedCaseSearch=document.getElementById('linkedCaseSearch');
    if(linkedCaseSearch){linkedCaseSearch.setAttribute('aria-required',type==='motion'?'true':'false');if(type!=='motion')linkedCaseSearch.setCustomValidity('');}
    
    // Оновлюємо заголовок на бланку
    document.getElementById('a4PreviewType').textContent = typeNames[type];
    
    // Спеціальні стилі для ордера
    const sheet = document.getElementById('a4Sheet');
    if (type === 'warrant') {
        sheet.classList.add('warrant-mode');
    } else {
        sheet.classList.remove('warrant-mode');
    }
}

function setClassification(cls) {
    const tab = document.querySelector('.class-tab.' + cls);
    if (tab.classList.contains('disabled')) return;
    
    document.querySelectorAll('.class-tab').forEach(t => t.classList.remove('active'));
    tab.classList.add('active');
    document.getElementById('classificationInput').value = cls;
    
    const label = document.getElementById('a4ClassificationLabel');
    label.className = 'a4-classification ' + cls;
    if (cls === 'internal') label.textContent = 'ДЛЯ СЛУЖБОВОГО КОРИСТУВАННЯ';
    if (cls === 'secret') label.textContent = 'ТАЄМНО';
}

document.getElementById('decreeFileInput')?.addEventListener('change', function(e) {
    document.getElementById('decreeFileDisplay').textContent = e.target.files[0] ? e.target.files[0].name : 'Прикріпити файл...';
});

function updateA4Preview() {
    const numVal = document.getElementById('decreeInputNumber').value.trim();
    const titleVal = document.getElementById('decreeInputTitle').value.trim();
    const bodyVal = document.getElementById('decreeInputBody').value;

    document.getElementById('a4PreviewNumber').textContent = numVal !== '' ? numVal : '___';
    document.getElementById('a4PreviewTitle').textContent = titleVal !== '' ? titleVal : '[ЗАГОЛОВОК]';

    const bodyEl = document.getElementById('a4PreviewBody');
    if (bodyVal.trim() !== '') {
        bodyEl.textContent = bodyVal;
    } else {
        bodyEl.innerHTML = '<span class="a4-placeholder">Текст з\'явиться тут...</span>';
    }
}
</script>

<?php require 'includes/footer.php'; ?>
</body>
</html>
