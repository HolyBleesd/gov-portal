<?php
require_once __DIR__.'/db.php';
require_once __DIR__.'/includes/court_docket.php';
require_once __DIR__.'/includes/criminal_case_workflow.php';
require_once __DIR__.'/includes/case_attorney_requests.php';
ensureCaseAttorneyRequestSchema($pdo);

if(!isLoggedIn()){header('Location: auth.php');exit;}
$uid=(int)$_SESSION['user_id'];
$requestId=(int)($_GET['id']??$_POST['request_id']??0);
$stmt=$pdo->prepare('SELECT r.*,c.case_number,requester.username AS requester_name FROM criminal_case_attorney_requests r JOIN criminal_cases c ON c.id=r.case_id JOIN users requester ON requester.id=r.requester_id WHERE r.id=? LIMIT 1');
$stmt->execute([$requestId]);$request=$stmt->fetch(PDO::FETCH_ASSOC);
$activeAttorney=court_active_attorney($pdo,$uid);
$error='';

if(!$request||!$activeAttorney||(int)$request['attorney_id']!==$uid){http_response_code(403);$pageTitle='Запит адвокату';$active='';require __DIR__.'/includes/header.php';echo '<main style="max-width:760px;margin:8vh auto;padding:32px;border:1px solid #354154;border-radius:20px;background:#151b25;color:#e8edf7"><h1>Немає доступу до цього запиту</h1><p>Запит доступний лише адвокату, якому його адресовано та чия ліцензія чинна.</p><a class="cd-btn secondary" href="index.php">На головну</a></main>';require __DIR__.'/includes/footer.php';exit;}

if($_SERVER['REQUEST_METHOD']==='POST'){
    if(!csrf_check($_POST['csrf']??null))$error='Форма застаріла. Оновіть сторінку та спробуйте ще раз.';
    else {
        $decision=(string)($_POST['decision']??'');$note=trim((string)($_POST['response_note']??''));
        if($request['status']!=='pending')$error='Цей запит уже опрацьовано.';
        elseif(!in_array($decision,['accepted','declined'],true))$error='Оберіть рішення за запитом.';
        elseif(mb_strlen($note)>2000)$error='Відповідь задовга.';
        else{
            $label=$request['request_type']==='representation'?'представництво сторони':'доступ до матеріалів справи';
            $pdo->beginTransaction();
            try{
                $update=$pdo->prepare("UPDATE criminal_case_attorney_requests SET status=?,response_note=?,acted_at=NOW() WHERE id=? AND attorney_id=? AND status='pending'");
                $update->execute([$decision,$note?:null,$requestId,$uid]);
                if($update->rowCount()!==1)throw new RuntimeException('Запит уже опрацьовано. Оновіть сторінку.');
                $title=$decision==='accepted'?'Адвокат підтвердив запит':'Адвокат відхилив запит';
                $body=($decision==='accepted'?'Адвокат підтвердив запит на ':'Адвокат відхилив запит на ').$label.' у справі '.$request['case_number'].'. '.($note?:'Пояснення не додано.');
                recordCriminalCaseDocument($pdo,(int)$request['case_id'],'attorney_request_'.$decision,$title,$body,$uid,$request['requester_name'],'attorney_request',$requestId);
                $pdo->commit();
                try { notify($pdo,(int)$request['requester_id'],'case_attorney_response',$title,$body,'case_view.php?id='.(int)$request['case_id'].'#case-attorney-requests'); }
                catch(Throwable $notifyError) { error_log('Attorney case request notification failed: '.$notifyError->getMessage()); }
                header('Location: case_view.php?id='.(int)$request['case_id'].'#case-attorney-requests');exit;
            }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();$error=$e->getMessage();}
        }
    }
    $stmt->execute([$requestId]);$request=$stmt->fetch(PDO::FETCH_ASSOC)?:$request;
}

$pageTitle='Запит адвокату';$active='';$extraHead='<style>.acr-wrap{max-width:880px;margin:48px auto;padding:0 20px}.acr-card{padding:30px;border:1px solid #344154;border-radius:20px;background:linear-gradient(145deg,#192130,#10141b);color:#e9edf6;box-shadow:0 18px 48px #0005}.acr-card h1{font:700 clamp(26px,4vw,38px)/1.15 Georgia,serif}.acr-paper{margin:22px 0;padding:22px;border-radius:14px;background:#fff;color:#161616}.acr-paper *{color:#161616}.acr-form{display:grid;gap:14px}.acr-form textarea{min-height:110px}.acr-actions{display:flex;gap:10px;flex-wrap:wrap}</style>';
require __DIR__.'/includes/header.php';
?>
<main class="acr-wrap"><section class="acr-card"><span class="cd-kicker">АДВОКАТСЬКИЙ ЗАПИТ · <?= htmlspecialchars($request['case_number']) ?></span><h1><?= $request['request_type']==='representation'?'Запрошення до представництва':'Запит на доступ до матеріалів' ?></h1><p><?= htmlspecialchars($request['requester_name']) ?> надіслав(ла) вам запит щодо кримінальної справи <strong><?= htmlspecialchars($request['case_number']) ?></strong>.</p><?php if($request['request_note']): ?><article class="acr-paper"><strong>Пояснення ініціатора</strong><p><?= nl2br(htmlspecialchars($request['request_note'])) ?></p></article><?php endif; ?><?php if($error): ?><div role="alert" style="padding:12px;border:1px solid #a34a55;border-radius:10px;color:#ffdce0;margin:12px 0"><?= htmlspecialchars($error) ?></div><?php endif; ?><?php if($request['status']==='pending'): ?><form method="post" class="acr-form"><input type="hidden" name="csrf" value="<?= htmlspecialchars(csrf_token()) ?>"><input type="hidden" name="request_id" value="<?= $requestId ?>"><label>Відповідь (необов’язково)<textarea name="response_note" maxlength="2000" placeholder="Додайте коротке пояснення"></textarea></label><div class="acr-actions"><button class="cd-btn primary" name="decision" value="accepted">Підтвердити запит</button><button class="cd-btn secondary" name="decision" value="declined">Відхилити</button></div></form><?php else: ?><p>Стан запиту: <strong><?= $request['status']==='accepted'?'Підтверджено':'Відхилено' ?></strong></p><a class="cd-btn secondary" href="case_view.php?id=<?= (int)$request['case_id'] ?>">Відкрити справу</a><?php endif; ?></section></main>
<?php require __DIR__.'/includes/footer.php'; ?>
