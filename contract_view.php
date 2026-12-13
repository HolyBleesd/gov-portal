<?php
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/includes/legal_contracts.php';
require_once __DIR__ . '/includes/court_docket.php';
ensureLegalContractsSchema($pdo);
if (!function_exists('legal_contract_add_event')) {
    function legal_contract_add_event(PDO $pdo, int $contractId, string $type, string $title, string $reason, string $resolution, array $actor, ?array $coSigner=null, ?string $courtReference=null): array {
        $stmt=$pdo->prepare('INSERT INTO legal_contract_events (contract_id,event_type,title,reason,resolution,actor_id,actor_name,actor_signature_path,co_signer_id,co_signer_name,co_signer_signature_path,co_signed_at,court_reference) VALUES (?,?,?,?,?,?,?,?,?,?,?,IF(?,NOW(),NULL),?)');
        $stmt->execute([$contractId,$type,$title,$reason,$resolution,(int)$actor['id'],$actor['username'],$actor['signature'],$coSigner['id']??null,$coSigner['username']??null,$coSigner['signature']??null,$coSigner?1:0,$courtReference]);
        $eventId=(int)$pdo->lastInsertId();$prefix=$type==='termination_request'?'PROP':'TERM';$eventNo='SA-CON-'.$prefix.'-'.date('y').'-'.str_pad((string)$eventId,6,'0',STR_PAD_LEFT);
        $pdo->prepare('UPDATE legal_contract_events SET event_no=? WHERE id=?')->execute([$eventNo,$eventId]);
        return ['id'=>$eventId,'event_no'=>$eventNo];
    }
}
$id=(int)($_GET['id']??0);$uid=isLoggedIn()?(int)$_SESSION['user_id']:0;
$st=$pdo->prepare('SELECT * FROM legal_contracts WHERE id=?');$st->execute([$id]);$contract=$st->fetch();
if(!$contract){http_response_code(404);$pageTitle='Договір не знайдено';require __DIR__.'/includes/header.php';echo '<main class="cd-page"><section class="cd-panel"><h1>Договір не знайдено</h1></section></main>';require __DIR__.'/includes/footer.php';exit;}
$isParty=legal_contract_user_is_party($contract,$uid);
if($contract['status']==='awaiting_signature'&&!$isParty){court_render_access_page('Договір ще не оприлюднений','Чернетки та договори, які очікують підпису, доступні лише їхнім сторонам. Після підписання договір з’явиться у відкритому реєстрі.',403,'contract_registry.php','До реєстру договорів');}
$error='';
if($_SERVER['REQUEST_METHOD']==='POST'&&$uid&&csrf_check($_POST['csrf']??null)){
    try{
        $action=(string)($_POST['action']??'');$pdo->beginTransaction();
        $lock=$pdo->prepare('SELECT * FROM legal_contracts WHERE id=? FOR UPDATE');$lock->execute([$id]);$locked=$lock->fetch();
        if(!$locked||!empty($locked['archived_at']))throw new RuntimeException('Договір перебуває в архіві. Документ доступний для перегляду, але змінювати його вже не можна.');
        if(($action??'')!=='court_terminate'&&!legal_contract_user_is_party($locked,$uid))throw new RuntimeException('Ця дія доступна лише сторонам договору або судді в межах судового розірвання.');
        if($action==='sign'){
            if(($_POST['contract_confirmed']??'')!=='1')throw new RuntimeException('Підтвердіть підписання договору у вікні підтвердження.');
            if((int)$locked['party_b_id']!==$uid||$locked['status']!=='awaiting_signature')throw new RuntimeException('Договір більше не очікує вашого підпису.');
            $userStmt=$pdo->prepare('SELECT username,signature FROM users WHERE id=?');$userStmt->execute([$uid]);$signer=$userStmt->fetch();
            if(empty($signer['signature'])||!is_file($signer['signature']))throw new RuntimeException('Завантажте підпис PNG у профілі, щоб підписати договір.');
            $pdo->prepare("UPDATE legal_contracts SET party_b_name=?,party_b_signature_path=?,party_b_signed_at=NOW(),status='active' WHERE id=? AND status='awaiting_signature'")->execute([$signer['username'],$signer['signature'],$id]);
            $pdo->commit();notify($pdo,(int)$locked['party_a_id'],'case_new','Договір підписано',$locked['contract_no'],'contract_view.php?id='.$id);header('Location: contract_view.php?id='.$id);exit;
        }
        if(in_array($action,['request_termination','consent_termination','withdraw_termination','court_terminate'],true)){
            if($locked['status']!=='active')throw new RuntimeException('Змінити можна лише чинний договір.');
            if($action==='court_terminate'&&!(isCourtJudge()||isGovernor()||can('can_judge_cases')))throw new RuntimeException('Судове розірвання доступне лише судді з відповідним дозволом.');
            if($action!=='court_terminate'&&!legal_contract_user_is_party($locked,$uid))throw new RuntimeException('Ця дія доступна лише сторонам договору.');
            if(($_POST['contract_confirmed']??'')!=='1')throw new RuntimeException('Підтвердіть дію у вікні підтвердження.');
            $userStmt=$pdo->prepare('SELECT username,signature FROM users WHERE id=?');$userStmt->execute([$uid]);$user=$userStmt->fetch();
            if(empty($user['signature'])||!is_file($user['signature']))throw new RuntimeException('Завантажте зображення підпису у профілі перед підписанням документа.');
            $actor=['id'=>$uid,'username'=>$user['username'],'signature'=>$user['signature']];
            if($action==='request_termination'){
                if(!empty($locked['termination_request_id']))throw new RuntimeException('Пропозиція про розірвання вже очікує відповіді іншої сторони.');
                $reason=trim((string)($_POST['reason']??''));if(mb_strlen($reason)<15||mb_strlen($reason)>12000)throw new RuntimeException('Вкажіть обґрунтування пропозиції (від 15 символів).');
                $event=legal_contract_add_event($pdo,$id,'termination_request','Пропозиція про взаємне розірвання договору '.$locked['contract_no'],$reason,'Пропозицію підписано однією стороною. Договір залишається чинним до підпису другої сторони або рішення суду.',$actor);
                $update=$pdo->prepare('UPDATE legal_contracts SET termination_request_id=?,termination_requested_by=?,termination_requested_at=NOW() WHERE id=? AND status=\'active\' AND termination_request_id IS NULL');$update->execute([$event['id'],$uid,$id]);
                if($update->rowCount()!==1)throw new RuntimeException('Пропозиція вже була подана іншою стороною. Оновіть сторінку.');
                $other=(int)$locked['party_a_id']===$uid?(int)$locked['party_b_id']:(int)$locked['party_a_id'];$pdo->commit();notify($pdo,$other,'case_new','Потрібна згода на розірвання договору',$locked['contract_no'],'contract_view.php?id='.$id);header('Location: contract_view.php?id='.$id);exit;
            }
            if($action==='withdraw_termination'){
                if((int)($locked['termination_requested_by']??0)!==$uid||empty($locked['termination_request_id']))throw new RuntimeException('Відкликати пропозицію може лише сторона, яка її подала.');
                $requestStmt=$pdo->prepare('SELECT * FROM legal_contract_events WHERE id=? AND contract_id=?');$requestStmt->execute([(int)$locked['termination_request_id'],$id]);$request=$requestStmt->fetch();
                if($request)legal_contract_add_event($pdo,$id,'termination_withdrawal','Відкликання пропозиції про розірвання '.$locked['contract_no'],$request['reason'],'Ініціатор відкликав пропозицію. Договір залишається чинним.',$actor);
                $pdo->prepare('UPDATE legal_contracts SET termination_request_id=NULL,termination_requested_by=NULL,termination_requested_at=NULL WHERE id=? AND termination_requested_by=?')->execute([$id,$uid]);$pdo->commit();header('Location: contract_view.php?id='.$id);exit;
            }
            if($action==='consent_termination'){
                if(empty($locked['termination_request_id'])||(int)$locked['termination_requested_by']===$uid)throw new RuntimeException('Немає пропозиції від іншої сторони, яку можна підписати.');
                $requestStmt=$pdo->prepare('SELECT * FROM legal_contract_events WHERE id=? AND contract_id=? AND event_type=\'termination_request\'');$requestStmt->execute([(int)$locked['termination_request_id'],$id]);$request=$requestStmt->fetch();if(!$request)throw new RuntimeException('Пропозицію не знайдено.');
                $initiator=['id'=>(int)$request['actor_id'],'username'=>$request['actor_name'],'signature'=>$request['actor_signature_path']];
                $resolution='Сторони за взаємною згодою постановили розірвати договір '.$locked['contract_no'].'. Рішення набрало чинності після підписання обома сторонами.';
                $event=legal_contract_add_event($pdo,$id,'termination','Постанова про взаємне розірвання договору '.$locked['contract_no'],$request['reason'],$resolution,$initiator,$actor);
                $update=$pdo->prepare("UPDATE legal_contracts SET status='terminated',terminated_by=?,terminated_at=NOW(),archived_at=NOW(),archive_reason='Розірвано за взаємною згодою сторін' WHERE id=? AND status='active' AND termination_request_id=? AND archived_at IS NULL");$update->execute([$uid,$id,(int)$locked['termination_request_id']]);
                if($update->rowCount()!==1)throw new RuntimeException('Стан договору змінився. Оновіть сторінку.');$pdo->commit();
                notify($pdo,(int)$locked['party_a_id'],'case_new','Договір розірвано за згодою сторін',$event['event_no'],'contract_view.php?id='.$id);notify($pdo,(int)$locked['party_b_id'],'case_new','Договір розірвано за згодою сторін',$event['event_no'],'contract_view.php?id='.$id);header('Location: contract_view.php?id='.$id);exit;
            }
            $reference=trim((string)($_POST['court_reference']??''));$reason=trim((string)($_POST['reason']??''));$resolution=trim((string)($_POST['resolution']??''));
            if(mb_strlen($reference)<4||mb_strlen($reason)<15||mb_strlen($resolution)<10)throw new RuntimeException('Вкажіть номер судової справи або рішення, мотивацію та резолютивну частину.');
            $event=legal_contract_add_event($pdo,$id,'termination_court','Судове рішення про розірвання договору '.$locked['contract_no'],$reason,$resolution,$actor,null,$reference);
            $update=$pdo->prepare("UPDATE legal_contracts SET status='terminated',terminated_by=?,terminated_at=NOW(),archived_at=NOW(),archive_reason='Розірвано рішенням суду',termination_request_id=NULL,termination_requested_by=NULL,termination_requested_at=NULL WHERE id=? AND status='active' AND archived_at IS NULL");$update->execute([$uid,$id]);
            if($update->rowCount()!==1)throw new RuntimeException('Стан договору змінився. Оновіть сторінку.');$pdo->commit();
            notify($pdo,(int)$locked['party_a_id'],'case_new','Суд розірвав договір',$event['event_no'],'contract_view.php?id='.$id);notify($pdo,(int)$locked['party_b_id'],'case_new','Суд розірвав договір',$event['event_no'],'contract_view.php?id='.$id);header('Location: contract_view.php?id='.$id);exit;
        }
        throw new RuntimeException('Невідома дія.');
    }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();error_log('Legal contract action failed: '.$e->getMessage());$error=$e->getMessage();}
}
$st=$pdo->prepare('SELECT * FROM legal_contracts WHERE id=?');$st->execute([$id]);$contract=$st->fetch();
$eventsStmt=$pdo->prepare('SELECT * FROM legal_contract_events WHERE contract_id=? ORDER BY created_at,id');$eventsStmt->execute([$id]);$events=$eventsStmt->fetchAll();
$canSign=$uid>0&&(int)$contract['party_b_id']===$uid&&$contract['status']==='awaiting_signature';
$terminationPending=!empty($contract['termination_request_id']);$terminationByMe=$terminationPending&&(int)$contract['termination_requested_by']===$uid;
$canRequestTermination=$isParty&&$contract['status']==='active'&&!$terminationPending;
$canConsentTermination=$isParty&&$contract['status']==='active'&&$terminationPending&&!$terminationByMe;
$canWithdrawTermination=$isParty&&$contract['status']==='active'&&$terminationByMe;
$canCourtTerminate=$uid>0&&$contract['status']==='active'&&(isCourtJudge()||isGovernor()||can('can_judge_cases'));
$isArchived=!empty($contract['archived_at']);
$statusLabels=['awaiting_signature'=>'Очікує підпису','active'=>'Чинний','terminated'=>'Розірваний'];
$statusDisplay=$isArchived?'Архівний документ':($statusLabels[$contract['status']]??$contract['status']);
$attorneySeal=(string)(agency_meta('attorney_association')['seal']??'');
$governmentSeal=(string)(agency_meta('government')['seal']??'');
$pageTitle=$contract['title'];$active='contracts';$extraHead='<link rel="stylesheet" href="court-docket.css?v=20261206-21">';require __DIR__.'/includes/header.php';
?>
<main class="cd-page legal-contract-view">
  <header class="cd-hero"><div><span class="cd-kicker">ЄДИНИЙ РЕЄСТР ДОГОВОРІВ</span><h1><?= htmlspecialchars($contract['contract_no']) ?> · <?= htmlspecialchars($contract['title']) ?></h1><p><?= htmlspecialchars($statusDisplay) ?> · дата оформлення <?= htmlspecialchars(legal_contract_date($contract['created_at'])) ?></p></div><div class="cd-hero-meta"><a class="cd-btn secondary" href="contract_registry.php?view=<?= $isArchived?'archive':'active' ?>">До реєстру</a><button class="cd-btn primary" type="button" onclick="downloadPortalPdf(document.getElementById('contract-paper'),'<?= htmlspecialchars((string)$contract['contract_no'], ENT_QUOTES, 'UTF-8') ?>.pdf',this)">Завантажити PDF</button><button class="cd-btn secondary" type="button" onclick="window.printPortalMaterial(document.getElementById('contract-paper'))">Друкувати</button></div></header>
  <?php if($isArchived): ?><div class="cd-alert contract-archive-notice"><strong>Договір в архіві</strong><span><?= htmlspecialchars((string)($contract['archive_reason']??'Документ збережено для перегляду.')) ?> · <?= htmlspecialchars(legal_contract_date($contract['archived_at'])) ?></span></div><?php endif; ?>
  <?php if($error): ?><div class="cd-alert"><?= htmlspecialchars($error) ?></div><?php endif; ?>
  <section class="contract-lifecycle" aria-label="Етапи договору">
    <?php $contractStages=[['Підготовлено',$contract['created_at'],true],['Підпис адвоката',$contract['party_a_signed_at'],!empty($contract['party_a_signed_at'])],['Підпис другої сторони',$contract['party_b_signed_at'],!empty($contract['party_b_signed_at'])],['Чинність',$contract['status']==='active'||$contract['status']==='terminated'?$contract['party_b_signed_at']:null,$contract['status']==='active'||$contract['status']==='terminated']]; ?>
    <?php foreach($contractStages as $stage): ?><div class="contract-stage <?= $stage[2]?'is-complete':'' ?>"><span class="contract-stage-dot" aria-hidden="true"></span><strong><?= htmlspecialchars($stage[0]) ?></strong><small><?= $stage[2]&&$stage[1]?htmlspecialchars(legal_contract_date((string)$stage[1])):($contract['status']==='awaiting_signature'&&$stage[0]==='Підпис другої сторони'?'Очікується':'') ?></small></div><?php endforeach; ?>
    <?php if($contract['status']==='terminated'): ?><div class="contract-stage is-ended"><span class="contract-stage-dot" aria-hidden="true"></span><strong>Розірвано</strong><small><?= htmlspecialchars(legal_contract_date($contract['terminated_at'])) ?></small></div><?php endif; ?>
  </section>
  <div class="cd-contract-toolbar"><button class="cd-btn secondary" type="button" data-copy-contract="main">Копіювати договір</button></div>
  <article class="court-paper legal-contract-paper" id="contract-paper">
    <img class="legal-contract-watermark" src="<?= htmlspecialchars($attorneySeal, ENT_QUOTES, 'UTF-8') ?>" alt="" aria-hidden="true">
    <header class="court-paper-head"><img src="<?= htmlspecialchars(agency_meta('attorney_association')['seal']) ?>" alt="Печатка адвокатури"><div><small>ДЕРЖАВНИЙ РЕЄСТР · ОФІЦІЙНИЙ ДОГОВІР</small><h1><?= htmlspecialchars($contract['title']) ?></h1><p><?= htmlspecialchars($contract['contract_no']) ?></p></div></header>
    <div class="court-paper-rule"></div><div class="court-paper-meta"><strong><?= htmlspecialchars($statusDisplay) ?></strong><time><?= htmlspecialchars(legal_contract_date($contract['created_at'])) ?></time></div>
    <h2>Сторони договору</h2><p>Адвокат: <strong><?= htmlspecialchars($contract['party_a_name']) ?></strong></p><p>Друга сторона: <strong><?= htmlspecialchars($contract['party_b_name']) ?></strong></p><p><strong>Строк дії:</strong> <?= !empty($contract['expires_at'])?htmlspecialchars(legal_contract_date($contract['expires_at'])):'Без визначеного строку' ?></p>
    <h2>Умови договору</h2><p class="court-paper-text"><?= nl2br(htmlspecialchars($contract['terms'])) ?></p>
    <div class="court-paper-signatures"><div><span>Адвокат · підписано <?= htmlspecialchars(legal_contract_date($contract['party_a_signed_at'])) ?></span><?php if($contract['party_a_signature_path']): ?><img src="<?= htmlspecialchars($contract['party_a_signature_path']) ?>" alt="Підпис адвоката"><?php endif; ?><strong><?= htmlspecialchars($contract['party_a_name']) ?></strong></div><div><span>Друга сторона · <?= $contract['party_b_signed_at']?'підписано '.htmlspecialchars(legal_contract_date($contract['party_b_signed_at'])):'очікується підпис' ?></span><?php if($contract['party_b_signature_path']): ?><img src="<?= htmlspecialchars($contract['party_b_signature_path']) ?>" alt="Підпис другої сторони"><?php endif; ?><strong><?= htmlspecialchars($contract['party_b_name']) ?></strong></div></div>
    <footer class="legal-contract-registration"><div><span>Державна реєстрація договору</span><strong><?= htmlspecialchars($contract['contract_no']) ?></strong><small>Government of San Andreas</small></div><?php if($governmentSeal!==''): ?><img src="<?= htmlspecialchars($governmentSeal, ENT_QUOTES, 'UTF-8') ?>" alt="Печатка Government of San Andreas" loading="eager"><?php endif; ?></footer>
  </article>
  <?php if($canSign&&!$isArchived): ?><section class="cd-panel"><span class="cd-kicker">ДРУГА СТОРОНА</span><h2>Підписати договір</h2><p>Підпис буде взято з вашого профілю та додано до цього бланка.</p><form method="post" data-contract-confirm="sign"><input type="hidden" name="csrf" value="<?= htmlspecialchars(csrf_token()) ?>"><input type="hidden" name="action" value="sign"><input type="hidden" name="contract_confirmed" value="0"><label class="cd-check"><input type="checkbox" required> Підтверджую умови та підписую договір</label><button class="cd-btn primary">Підписати й зареєструвати</button></form></section><?php endif; ?>
  <?php if($terminationPending&&!$isArchived): ?><section class="cd-panel contract-termination-pending"><span class="cd-kicker">ОЧІКУЄ СПІЛЬНОГО РІШЕННЯ</span><h2>Одна сторона запропонувала розірвання</h2><p>Договір залишається чинним, доки друга сторона не підпише згоду або суд не винесе рішення.</p><?php if($canConsentTermination): ?><form method="post" data-contract-confirm="consent"><input type="hidden" name="csrf" value="<?= htmlspecialchars(csrf_token()) ?>"><input type="hidden" name="action" value="consent_termination"><input type="hidden" name="contract_confirmed" value="0"><label class="cd-check"><input type="checkbox" required> Погоджуюся на розірвання та підписую його електронно</label><button class="cd-btn danger">Підписати взаємне розірвання</button></form><?php elseif($canWithdrawTermination): ?><form method="post" data-contract-confirm="withdraw"><input type="hidden" name="csrf" value="<?= htmlspecialchars(csrf_token()) ?>"><input type="hidden" name="action" value="withdraw_termination"><input type="hidden" name="contract_confirmed" value="0"><button class="cd-btn secondary">Відкликати свою пропозицію</button></form><?php endif; ?></section><?php endif; ?>
  <?php if($canRequestTermination&&!$isArchived): ?><section class="cd-panel"><span class="cd-kicker">ВЗАЄМНЕ РОЗІРВАННЯ</span><h2>Запропонувати припинення договору</h2><p>Ви підписуєте пропозицію. Договір припиниться лише після підпису другої сторони. Якщо згоди немає, питання можна вирішити судом.</p><form method="post" class="cd-form" data-contract-confirm="request"><input type="hidden" name="csrf" value="<?= htmlspecialchars(csrf_token()) ?>"><input type="hidden" name="action" value="request_termination"><input type="hidden" name="contract_confirmed" value="0"><label>Підстава та умови припинення<textarea name="reason" minlength="15" maxlength="12000" required placeholder="Опишіть причину та бажану дату припинення домовленостей"></textarea></label><label class="cd-check"><input type="checkbox" required> Підтверджую, що це пропозиція іншій стороні, а не одноосібне припинення</label><button class="cd-btn secondary">Підписати пропозицію</button></form></section><?php endif; ?>
  <?php if($canCourtTerminate&&!$isArchived): ?><section class="cd-panel"><span class="cd-kicker">СУДОВЕ РІШЕННЯ</span><h2>Розірвати договір рішенням суду</h2><p>Внесіть реквізити справи, мотиви й резолютивну частину. Рішення підписується суддею та зберігається в історії договору.</p><form method="post" class="cd-form" data-contract-confirm="court"><input type="hidden" name="csrf" value="<?= htmlspecialchars(csrf_token()) ?>"><input type="hidden" name="action" value="court_terminate"><input type="hidden" name="contract_confirmed" value="0"><label>Номер справи або судового рішення<input name="court_reference" maxlength="160" required placeholder="Наприклад, SA-CV-26-00001 · рішення № …"></label><label>Мотивувальна частина<textarea name="reason" minlength="15" maxlength="12000" required></textarea></label><label>Резолютивна частина<textarea name="resolution" minlength="10" maxlength="12000" required placeholder="Суд постановив розірвати договір…"></textarea></label><button class="cd-btn danger">Підписати судове рішення</button></form></section><?php endif; ?>
  <?php foreach($events as $event): ?><div class="cd-contract-toolbar"><button class="cd-btn secondary" type="button" data-copy-contract="event-<?= (int)$event['id'] ?>">Копіювати документ</button><button class="cd-btn primary" type="button" onclick="downloadPortalPdf(document.getElementById('event-<?= (int)$event['id'] ?>'),'<?= htmlspecialchars((string)$event['event_no'], ENT_QUOTES, 'UTF-8') ?>.pdf',this)">Завантажити PDF</button><button class="cd-btn secondary" type="button" onclick="window.printPortalMaterial(document.getElementById('event-<?= (int)$event['id'] ?>'))">Друкувати</button></div><article class="court-paper legal-contract-paper" id="event-<?= (int)$event['id'] ?>"><img class="legal-contract-watermark" src="<?= htmlspecialchars(agency_meta('attorney_association')['seal'], ENT_QUOTES, 'UTF-8') ?>" alt="" aria-hidden="true"><header class="court-paper-head"><img src="<?= htmlspecialchars(agency_meta('attorney_association')['seal']) ?>" alt="Печатка адвокатури"><div><small><?= $event['event_type']==='termination_request'?'ПРОПОЗИЦІЯ · ВЗАЄМНЕ РОЗІРВАННЯ':'ПОСТАНОВА · ЄДИНИЙ РЕЄСТР ДОГОВОРІВ' ?></small><h1><?= htmlspecialchars($event['title']) ?></h1><p><?= htmlspecialchars($event['event_no']) ?></p></div></header><div class="court-paper-rule"></div><div class="court-paper-meta"><strong><?= $event['event_type']==='termination_request'?'Підписана пропозиція · договір чинний':'Дата документа' ?></strong><time><?= htmlspecialchars(legal_contract_date($event['created_at'])) ?></time></div><?php if($event['court_reference']): ?><p><strong>Судова справа / рішення:</strong> <?= htmlspecialchars($event['court_reference']) ?></p><?php endif; ?><h2>Мотивувальна частина</h2><p class="court-paper-text"><?= nl2br(htmlspecialchars($event['reason'])) ?></p><h2>Резолютивна частина</h2><p class="court-paper-text court-paper-resolution"><?= nl2br(htmlspecialchars($event['resolution'])) ?></p><div class="court-paper-signatures"><div><span><?= $event['co_signer_name']?'Підпис сторони, що подала пропозицію':'Підпис уповноваженої особи' ?></span><?php if($event['actor_signature_path']): ?><img src="<?= htmlspecialchars($event['actor_signature_path']) ?>" alt="Електронний підпис"><?php endif; ?><strong><?= htmlspecialchars($event['actor_name']) ?></strong></div><?php if($event['co_signer_name']): ?><div><span>Згода другої сторони · підписано <?= htmlspecialchars(legal_contract_date($event['co_signed_at'])) ?></span><?php if($event['co_signer_signature_path']): ?><img src="<?= htmlspecialchars($event['co_signer_signature_path']) ?>" alt="Електронний підпис другої сторони"><?php endif; ?><strong><?= htmlspecialchars($event['co_signer_name']) ?></strong></div><?php endif; ?></div><footer class="legal-contract-registration"><div><span>Державна реєстрація документа</span><strong><?= htmlspecialchars($event['event_no']) ?></strong><small>Government of San Andreas</small></div><?php if($governmentSeal!==''): ?><img src="<?= htmlspecialchars($governmentSeal, ENT_QUOTES, 'UTF-8') ?>" alt="Печатка Government of San Andreas"><?php endif; ?></footer></article><?php endforeach; ?>
</main>
<dialog class="contract-confirm-dialog" id="contract-confirm-dialog" aria-labelledby="contract-confirm-title"><form method="dialog" class="contract-confirm-card"><span class="cd-kicker">ПІДТВЕРДЖЕННЯ ДІЇ</span><h2 id="contract-confirm-title">Підтвердити дію?</h2><p id="contract-confirm-copy"></p><div class="contract-confirm-summary" id="contract-confirm-summary"></div><div class="contract-confirm-actions"><button class="cd-btn secondary" value="cancel">Повернутися</button><button class="cd-btn primary" id="contract-confirm-accept" value="confirm">Підтвердити</button></div></form></dialog>
<script>
(() => {
  const dialog = document.getElementById('contract-confirm-dialog');
  let pendingForm = null;
  document.addEventListener('submit', event => {
    const form = event.target.closest('form[data-contract-confirm]');
    if (!form) return;
    const confirmed = form.querySelector('[name="contract_confirmed"]');
    if (confirmed?.value === '1') return;
    event.preventDefault();
    if (!form.reportValidity()) return;
    pendingForm = form;
    const action = form.dataset.contractConfirm;
    const confirmations = {
      sign: ['Підписати договір?', 'Ваш підпис буде додано до договору. Він набуде чинності після підпису обох сторін.', 'Підтвердження умов договору', 'Підписати'],
      request: ['Надіслати пропозицію?', 'Договір не буде розірвано зараз. Друга сторона отримає пропозицію та зможе підписати згоду.', 'Підстава: ' + (form.querySelector('[name="reason"]')?.value || ''), 'Надіслати пропозицію'],
      consent: ['Підписати взаємне розірвання?', 'Договір буде припинено після вашого підпису. В документі залишаться підписи обох сторін.', 'Ви підтверджуєте згоду на припинення договору.', 'Підписати згоду'],
      withdraw: ['Відкликати пропозицію?', 'Пропозицію буде скасовано, а договір залишиться чинним.', 'Відкликання пропозиції про розірвання', 'Відкликати'],
      court: ['Підписати рішення суду?', 'Після підписання суддею договір буде припинено, а рішення збережеться в реєстрі.', 'Судове рішення · ' + (form.querySelector('[name="court_reference"]')?.value || ''), 'Підписати рішення']
    };
    const config = confirmations[action] || confirmations.sign;
    document.getElementById('contract-confirm-title').textContent = config[0];
    document.getElementById('contract-confirm-copy').textContent = config[1];
    document.getElementById('contract-confirm-summary').textContent = config[2];
    document.getElementById('contract-confirm-accept').textContent = config[3];
    dialog.showModal();
  });
  document.getElementById('contract-confirm-accept').addEventListener('click', event => {
    event.preventDefault();
    if (!pendingForm) return;
    const form = pendingForm;
    pendingForm = null;
    form.querySelector('[name="contract_confirmed"]').value = '1';
    dialog.close();
    form.requestSubmit();
  });
  dialog.addEventListener('close', () => { if (dialog.returnValue !== 'confirm') pendingForm = null; });

  document.addEventListener('click', async event => {
    const button = event.target.closest('[data-copy-contract]');
    if (!button) return;
    const paper = document.getElementById(button.dataset.copyContract);
    if (!paper) return;
    const plain = paper.innerText.trim();
    const rich = '<!doctype html><html><head><meta charset="utf-8"><style>body{font:16px/1.65 Georgia,serif;color:#111;background:#fff}.paper{width:210mm;min-height:297mm;margin:auto;padding:18mm 19mm;box-sizing:border-box;position:relative;background:#fff}.legal-contract-watermark{position:absolute;right:10%;top:30%;width:260px;opacity:.08;z-index:0}.legal-contract-paper>*:not(.legal-contract-watermark){position:relative;z-index:1}.legal-contract-registration{display:flex;justify-content:space-between;align-items:flex-end;margin-top:auto}h1,h2,p{color:#111}img{max-width:100%;object-fit:contain}</style></head><body><article class="paper legal-contract-paper">' + paper.innerHTML + '</article></body></html>';
    const old = button.textContent;
    try {
      if (navigator.clipboard?.write && window.ClipboardItem) {
        await navigator.clipboard.write([new ClipboardItem({'text/html': new Blob([rich], {type:'text/html'}), 'text/plain': new Blob([plain], {type:'text/plain'})})]);
      } else if (navigator.clipboard?.writeText) {
        await navigator.clipboard.writeText(plain);
      } else {
        const field=document.createElement('textarea');field.value=plain;field.style.position='fixed';field.style.opacity='0';document.body.appendChild(field);field.select();document.execCommand('copy');field.remove();
      }
      button.textContent='Документ скопійовано';
    } catch (error) { button.textContent='Не вдалося скопіювати'; }
    window.setTimeout(() => { button.textContent=old; }, 1800);
  });
})();
</script>
<?php require __DIR__.'/includes/footer.php'; ?>
