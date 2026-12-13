<?php
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/includes/court_docket.php';
require_once __DIR__ . '/includes/legal_contracts.php';
try { ensureLegalContractsSchema($pdo); } catch (Throwable $e) { error_log('Legal contract schema setup failed: ' . $e->getMessage()); legal_contract_schema_error_page(); }

if (!isLoggedIn()) { header('Location: auth.php?mode=login'); exit; }
$uid=(int)$_SESSION['user_id'];
try { $attorney=court_active_attorney($pdo,$uid); }
catch (Throwable $e) { error_log('Attorney contract access lookup failed: ' . $e->getMessage()); legal_contract_schema_error_page(); }
if (!$attorney) { court_render_access_page('Доступ до договорів обмежено','Створювати й надсилати договори можна з чинною ліцензією адвоката.',403,'index.php','На головну'); }
$error='';
if ($_SERVER['REQUEST_METHOD']==='POST' && csrf_check($_POST['csrf']??null)) {
    try {
        $action=(string)($_POST['action']??'');
        if ($action!=='create') throw new RuntimeException('Невідома дія.');
        $partyB=(int)($_POST['party_b_id']??0);
        $title=mb_substr(trim((string)($_POST['title']??'')),0,220);
        $terms=trim((string)($_POST['terms']??''));
        $expiresAt=trim((string)($_POST['expires_at']??''));
        if ($partyB<1 || $partyB===$uid) throw new RuntimeException('Оберіть іншу сторону договору.');
        if (mb_strlen($title)<3 || mb_strlen($terms)<30) throw new RuntimeException('Заповніть назву й умови договору (не менше 30 символів).');
        if ($expiresAt !== '') { $expiry=DateTimeImmutable::createFromFormat('!Y-m-d',$expiresAt,new DateTimeZone('Europe/Kyiv')); if (!$expiry || $expiry->format('Y-m-d')!==$expiresAt || $expiresAt<date('Y-m-d')) throw new RuntimeException('Оберіть коректну майбутню дату завершення договору.'); }
        $signatureStmt=$pdo->prepare('SELECT username,signature FROM users WHERE id=?');
        $signatureStmt->execute([$uid]);$signer=$signatureStmt->fetch();
        if (empty($signer['signature']) || !is_file($signer['signature'])) throw new RuntimeException('Спочатку додайте підпис PNG у профілі.');
        $recipientStmt=$pdo->prepare('SELECT id,username FROM users WHERE id=?');$recipientStmt->execute([$partyB]);$recipient=$recipientStmt->fetch();
        if (!$recipient) throw new RuntimeException('Обліковий запис другої сторони не знайдено.');
        $lawyerName=$attorney['full_name'];
        $hash=hash('sha256',json_encode([$title,$lawyerName,$recipient['username'],$terms,$expiresAt],JSON_UNESCAPED_UNICODE));
        $pdo->beginTransaction();
        $st=$pdo->prepare("INSERT INTO legal_contracts (title,party_a_id,party_b_id,party_a_name,party_b_name,terms,expires_at,status,document_hash,party_a_signature_path,party_a_signed_at) VALUES (?,?,?,?,?,?,?,'awaiting_signature',?,?,NOW())");
        $st->execute([$title,$uid,$partyB,$lawyerName,$recipient['username'],$terms,$expiresAt!==''?$expiresAt:null,$hash,$signer['signature']]);
        $id=(int)$pdo->lastInsertId();$number='SA-CON-'.date('y').'-'.str_pad((string)$id,6,'0',STR_PAD_LEFT);
        $pdo->prepare('UPDATE legal_contracts SET contract_no=? WHERE id=?')->execute([$number,$id]);
        $pdo->commit();
        notify($pdo,$partyB,'case_new','Договір очікує вашого підпису',$number,'contract_view.php?id='.$id);
        header('Location: contract_view.php?id='.$id);exit;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('Legal contract create failed: '.$e->getMessage());$error=$e->getMessage();
    }
}
$users=[];$contracts=[];$contractView=(($_GET['view']??'active')==='archive')?'archive':'active';
try {$usersStmt=$pdo->prepare('SELECT id,username FROM users WHERE id<>? ORDER BY username');$usersStmt->execute([$uid]);$users=$usersStmt->fetchAll();$mineStmt=$pdo->prepare('SELECT * FROM legal_contracts WHERE (party_a_id=? OR party_b_id=?) AND '.($contractView==='archive'?'archived_at IS NOT NULL':'archived_at IS NULL').' ORDER BY created_at DESC LIMIT 100');$mineStmt->execute([$uid,$uid]);$contracts=$mineStmt->fetchAll();}
catch (Throwable $e) { error_log('Attorney contract list query failed: ' . $e->getMessage()); legal_contract_schema_error_page(); }
$pageTitle='Договори';$active='contracts';$extraHead='<link rel="stylesheet" href="court-docket.css?v=20261206-20">';require __DIR__.'/includes/header.php';
?>
<main class="cd-page legal-contracts-page">
  <header class="cd-hero"><div><span class="cd-kicker">АДВОКАТСЬКІ ДОКУМЕНТИ</span><h1>Договори</h1><p>Створіть договір, підпишіть його своїм підписом і надішліть другій стороні на підпис.</p></div><div class="cd-hero-meta"><a class="cd-btn secondary" href="contract_registry.php">Єдиний реєстр →</a></div></header>
  <?php if($error): ?><div class="cd-alert"><?= htmlspecialchars($error) ?></div><?php endif; ?>
  <div class="cd-grid legal-contracts-grid">
    <section class="cd-panel"><div class="cd-section-head"><div><span class="cd-kicker">НОВИЙ ДОГОВІР · ПІДПИС АДВОКАТА</span><h2>Підготувати бланк</h2></div></div>
      <div class="legal-contract-form-split"><form method="post" class="cd-form" id="contractComposeForm"><input type="hidden" name="csrf" value="<?= htmlspecialchars(csrf_token()) ?>"><input type="hidden" name="action" value="create">
        <label>Друга сторона<select name="party_b_id" required><option value="">Оберіть користувача</option><?php foreach($users as $user): ?><option value="<?= (int)$user['id'] ?>"><?= htmlspecialchars($user['username']) ?></option><?php endforeach; ?></select></label>
        <label>Назва договору<input name="title" maxlength="220" required placeholder="Наприклад, Договір про правничу допомогу"></label>
        <label>Договір чинний до (необов’язково)<input type="date" name="expires_at" min="<?= htmlspecialchars(date('Y-m-d'), ENT_QUOTES, 'UTF-8') ?>"><small>Після цієї дати договір автоматично перейде до архіву.</small></label>
        <label>Умови договору<textarea name="terms" minlength="30" maxlength="30000" rows="12" required placeholder="Опишіть обсяг послуг, обов’язки сторін, строки, оплату та інші умови"></textarea></label>
        <p class="cd-note">Після створення з’явиться офіційний бланк із вашим підписом. Друга сторона підпише його у своєму кабінеті; після цього договір потрапить до реєстру.</p>
        <button class="cd-btn primary" type="submit">Створити й підписати договір</button>
      </form><article class="legal-contract-live"><div class="legal-contract-live-label"><span class="cd-kicker">ПОПЕРЕДНІЙ ПЕРЕГЛЯД · А4</span><span>Оновлюється під час введення</span></div><div class="legal-contract-live-paper"><header><img src="<?= htmlspecialchars((string)(agency_meta('attorney_association')['seal'] ?? '')) ?>" alt=""><div><small>ДЕРЖАВНИЙ РЕЄСТР · ОФІЦІЙНИЙ ДОГОВІР</small><h2 data-live-title>Договір про правничу допомогу</h2><span><?= htmlspecialchars($attorney['full_name']) ?> · <?= htmlspecialchars(date('d.m.Y')) ?></span></div></header><hr><h3>СТОРОНИ ДОГОВОРУ</h3><p>Адвокат: <b><?= htmlspecialchars($attorney['full_name']) ?></b></p><p>Клієнт: <b data-live-party>Оберіть користувача</b></p><p>Строк дії: <b data-live-expiry>Без визначеного строку</b></p><h3>УМОВИ ДОГОВОРУ</h3><p data-live-terms>Умови та обсяг правничої допомоги відобразяться тут.</p><footer><div>Підпис адвоката<br><b><?= htmlspecialchars($attorney['full_name']) ?></b></div><div>Підпис клієнта<br><b>Після підтвердження</b></div><img src="<?= htmlspecialchars((string)(agency_meta('government')['seal'] ?? '')) ?>" alt="Печатка уряду"></footer></div></article></div>
    </section>
    <section class="cd-panel"><div class="cd-section-head"><div><span class="cd-kicker">ВАШІ ДОГОВОРИ</span><h2><?= $contractView==='archive'?'Архів договорів':'Надіслані та отримані' ?></h2></div><span class="cd-count"><?= count($contracts) ?></span></div><nav class="contract-view-tabs" aria-label="Договори"><a class="<?= $contractView==='active'?'is-active':'' ?>" href="contracts.php?view=active">Поточні</a><a class="<?= $contractView==='archive'?'is-active':'' ?>" href="contracts.php?view=archive">Архів</a></nav>
      <?php if(!$contracts): ?><div class="cd-empty"><?= $contractView==='archive'?'В архіві поки немає договорів.':'Договорів поки немає.' ?></div><?php else: ?><div class="cd-related-list"><?php foreach($contracts as $contract): ?><a class="cd-related-card contract-account-card" href="contract_view.php?id=<?= (int)$contract['id'] ?>"><span class="cd-order-number"><?= htmlspecialchars($contract['contract_no']??'') ?></span><strong><?= htmlspecialchars($contract['title']) ?></strong><span><?= htmlspecialchars($contract['party_a_name']) ?> · <?= htmlspecialchars($contract['party_b_name']) ?></span><span><?= htmlspecialchars(['awaiting_signature'=>'Очікує підпису','active'=>'Чинний','terminated'=>'Розірваний'][$contract['status']]??$contract['status']) ?> · <?= htmlspecialchars(legal_contract_date($contract['created_at'])) ?></span><?php if($contractView==='archive'): ?><small><?= htmlspecialchars((string)($contract['archive_reason']??'Архівний документ')) ?> · <?= htmlspecialchars(legal_contract_date($contract['archived_at'])) ?></small><?php endif; ?></a><?php endforeach; ?></div><?php endif; ?>
    </section>
  </div>
</main>
<script>
(()=>{const f=document.getElementById('contractComposeForm');if(!f)return;const read=name=>f.querySelector(`[name="${name}"]`);const title=read('title'),party=read('party_b_id'),terms=read('terms'),expiry=read('expires_at');const put=(selector,value,fallback)=>{const node=document.querySelector(selector);if(node)node.textContent=value||fallback};const update=()=>{put('[data-live-title]',title?.value,'Договір про правничу допомогу');put('[data-live-party]',party?.selectedOptions?.[0]?.text,'Оберіть користувача');put('[data-live-terms]',terms?.value,'Умови та обсяг правничої допомоги відобразяться тут.');put('[data-live-expiry]',expiry?.value?new Date(`${expiry.value}T00:00:00`).toLocaleDateString('uk-UA'):'Без визначеного строку')};f.addEventListener('input',update);f.addEventListener('change',update);f.querySelectorAll('input,textarea,select').forEach(el=>{el.addEventListener('input',update);el.addEventListener('change',update)});update()})();
</script>
<?php require __DIR__.'/includes/footer.php'; ?>
