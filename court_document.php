<?php
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/includes/court_docket.php';

ensureCourtDocketSchema($pdo);
$uid=isLoggedIn()?(int)$_SESSION['user_id']:0;
$contractId=(int)($_GET['contract']??0);
$contract=null;
if($contractId){
    $st=$pdo->prepare('SELECT c.*,d.docket_no,d.title AS docket_title,d.plaintiff_id,d.plaintiff_name FROM court_attorney_contracts c JOIN court_dockets d ON d.id=c.docket_id WHERE c.id=?');
    $st->execute([$contractId]);$contract=$st->fetch();
    if(!$contract)court_render_access_page('Документ не знайдено','Посилання на договір може бути застарілим або документ уже недоступний.',404);
    $isParty=$uid>0&&($uid===(int)$contract['citizen_id']||$uid===(int)$contract['attorney_id']);
    if(!$isParty&&!isGovernor()&&!isCourtJudge()&&!canPostDecree($pdo,'prosecutor'))court_render_access_page('Доступ до договору обмежено','Переглядати договір можуть лише його сторони та уповноважені суду чи прокуратури.');
    $docket=['docket_no'=>$contract['docket_no'],'title'=>$contract['docket_title']];
    $order=null;
}else{
    $orderId=(int)($_GET['order']??0);$st=$pdo->prepare('SELECT * FROM court_orders WHERE id=?');$st->execute([$orderId]);$order=$st->fetch();
    if(!$order)court_render_access_page('Документ не знайдено','Постанова могла бути видалена або посилання на неї застаріло.',404);
    $st=$pdo->prepare('SELECT * FROM court_dockets WHERE id=?');$st->execute([(int)$order['docket_id']]);$docket=$st->fetch();
    if(!$docket)court_render_access_page('Справу не знайдено','Не вдалося знайти справу, до якої належить цей документ.',404);
    if(!court_can_view_order($pdo,$docket,$order,$uid))court_render_access_page('Доступ до постанови обмежено','Цей документ доступний лише сторонам справи та особам, яким суд або прокуратура надали дозвіл.');
}
$title=$contract?'Договір про правничу допомогу':$order['title'];
$number=$contract?$contract['contract_no']:$order['order_no'];
$date=$contract?($contract['citizen_signed_at']?:$contract['attorney_signed_at']):$order['created_at'];
$seal=$contract?court_official_seal():($order['seal_url']?:court_official_seal());
$prosecutorDocument=!$contract&&(($docket['filing_authority']??'court')==='prosecutor'||in_array(($order['order_type']??''),['prosecutor_acceptance','prosecutor_rejection'],true));
$issuerMeta=$prosecutorDocument?agency_meta('prosecutor'):agency_meta('court');
$escape=static fn($v)=>htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
$sigPath=static function($path){$path=trim((string)$path);if($path===''||str_contains($path,'..'))return '';return $path;};
$evidence=[];
if($order&&$order['order_type']==='petition_filing'){$st=$pdo->prepare('SELECT id,title,display_text,evidence_url FROM court_docket_evidence WHERE docket_id=? AND plaintiff_visible=1 ORDER BY id');$st->execute([(int)$docket['id']]);$evidence=$st->fetchAll();}
$pageTitle=$title;$extraHead='<link rel="stylesheet" href="court-docket.css?v=20261208-10">';
$embed=isset($_GET['embed'])&&$_GET['embed']==='1';
if($embed): ?><!doctype html><html lang="uk"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><link rel="stylesheet" href="style.css?v=20261208-10"><link rel="stylesheet" href="court-docket.css?v=20261208-10"><style>html,body{margin:0;background:#10141c!important;width:100%;min-width:0;max-width:100%;overflow-x:hidden}.court-paper-page{box-sizing:border-box;width:100%;max-width:100%;min-width:0;margin:0;padding:12px;overflow:hidden}.court-paper-actions{display:none}.court-paper{box-sizing:border-box;width:min(210mm,100%);min-width:0;max-width:100%;min-height:297mm;margin:0 auto;box-shadow:0 12px 30px rgba(0,0,0,.24);border-radius:8px}</style></head><body><?php else: require __DIR__.'/includes/header.php'; endif; ?>
<main class="court-paper-page">
  <div class="court-paper-actions"><a class="cd-btn secondary" href="court_docket.php?id=<?= (int)($contract['docket_id']??$order['docket_id']) ?>">← До справи</a><button class="cd-btn secondary" type="button" onclick="copyCourtPaperText(this)">Копіювати текст</button><button class="cd-btn primary" type="button" onclick="window.print()">Друкувати / PDF</button></div>
  <article class="court-paper">
    <header class="court-paper-head"><img src="<?= $escape($seal) ?>" alt="Печатка установи"><div><small><?= $escape($issuerMeta['dept']) ?> · <?= $escape($issuerMeta['sub']) ?></small><h1><?= $escape($title) ?></h1><p>Справа <?= $escape($docket['docket_no']) ?> · <?= $escape($docket['title']) ?></p></div></header>
    <div class="court-paper-rule"></div>
    <div class="court-paper-meta"><strong>№ <?= $escape($number) ?></strong><time><?= $escape(court_format_time($date, 'd.m.Y')) ?></time></div>
    <?php if($contract): ?>
      <h2>Сторони договору</h2><p>Адвокат: <strong><?= $escape($contract['attorney_name']) ?></strong></p><p>Клієнт: <strong><?= $escape($contract['citizen_name']?:$contract['plaintiff_name']) ?></strong></p>
      <h2>Обсяг правничої допомоги</h2><p class="court-paper-text"><?= nl2br($escape($contract['scope'])) ?></p>
      <h2>Умови оплати та додаткові умови</h2><p class="court-paper-text"><?= nl2br($escape(($contract['fee_terms']?:'Не визначено').($contract['additional_terms']?"\n\n".$contract['additional_terms']:''))) ?></p>
      <p class="court-paper-note">Статус: <?= $escape($contract['status']==='signed'?'підписано обома сторонами':'очікує підпису громадянина') ?>.</p>
      <div class="court-paper-signatures"><div><span>Адвокат</span><?php if($sigPath($contract['attorney_signature_path'])): ?><img src="<?= $escape($sigPath($contract['attorney_signature_path'])) ?>" alt="Підпис адвоката"><?php endif; ?><strong><?= $escape($contract['attorney_name']) ?></strong></div><div><span>Громадянин</span><?php if($sigPath($contract['citizen_signature_path'])): ?><img src="<?= $escape($sigPath($contract['citizen_signature_path'])) ?>" alt="Підпис громадянина"><?php endif; ?><strong><?= $escape($contract['citizen_name']?:'Очікує підпису') ?></strong></div></div>
    <?php else: ?>
      <h2>Мотивувальна частина</h2><p class="court-paper-text"><?= nl2br($escape($order['motivation'])) ?></p>
      <h2>Резолютивна частина</h2><p class="court-paper-text court-paper-resolution"><?= nl2br($escape($order['resolution'])) ?></p>
      <?php if(trim((string)$order['terms'])!==''): ?><h2>Строки та умови</h2><p class="court-paper-text"><?= nl2br($escape($order['terms'])) ?></p><?php endif; ?>
      <?php if($order['target_agency']): ?><p><strong>Виконавець:</strong> <?= $escape($order['target_agency']) ?><?= $order['due_at']?' · строк до '. $escape(court_format_time($order['due_at'])):'' ?></p><?php endif; ?>
      <?php if($evidence): ?><h2>Докази та додатки</h2><ol class="court-paper-evidence"><?php foreach($evidence as $ev): ?><li><?= $escape($ev['title']) ?> — <a href="court_evidence.php?id=<?= (int)$ev['id'] ?>" target="_blank" rel="noopener noreferrer"><?= $escape($ev['display_text']) ?></a></li><?php endforeach; ?></ol><?php endif; ?>
      <div class="court-paper-signatures"><div><span>Підпис уповноваженої особи</span><?php if($sigPath($order['issuer_signature_path'])): ?><img src="<?= $escape($sigPath($order['issuer_signature_path'])) ?>" alt="Підпис"><?php endif; ?><strong><?= $escape($order['issuer_name']) ?></strong></div><div class="court-paper-stamp"><img src="<?= $escape($seal) ?>" alt="Печатка"></div></div>
    <?php endif; ?>
  </article>
</main>
<?php if(!$embed): ?><script>async function copyCourtPaperText(button){const text=document.querySelector(".court-paper")?.innerText||"";try{await navigator.clipboard.writeText(text);button.textContent="Скопійовано";setTimeout(()=>button.textContent="Копіювати текст",1800)}catch(e){button.textContent="Не вдалося скопіювати";setTimeout(()=>button.textContent="Копіювати текст",2200)}}</script><?php endif; ?><?php if($embed): ?><script>addEventListener('load',()=>parent.postMessage({type:'court-paper-height',height:document.documentElement.scrollHeight},location.origin));</script></body></html><?php else: require __DIR__.'/includes/footer.php'; endif; ?>
