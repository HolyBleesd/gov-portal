<?php
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/includes/court_docket.php';

ensureCourtDocketSchema($pdo);
$id=(int)($_GET['id']??0);$uid=isLoggedIn()?(int)$_SESSION['user_id']:0;
$st=$pdo->prepare('SELECT e.*,d.* FROM court_docket_evidence e JOIN court_dockets d ON d.id=e.docket_id WHERE e.id=?');$st->execute([$id]);$row=$st->fetch();
if(!$row)court_render_access_page('Матеріал не знайдено','Посилання на доказ може бути застарілим або матеріал уже видалено.',404);
if(!court_evidence_visible($pdo,$row,$id,$uid))court_render_access_page('Доступ до доказу обмежено','Матеріал розслідування можна відкрити лише після окремого дозволу суду або прокуратури.');
$url=(string)$row['evidence_url'];if(!court_valid_evidence_url($url))court_render_access_page('Посилання недоступне','Адреса доказу має некоректний формат.',404);
header('Referrer-Policy: no-referrer');
header('Location: evidence_link.php?url='.rawurlencode($url), true, 302);
exit;
