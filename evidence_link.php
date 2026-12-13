<?php
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/includes/court_docket.php';

$url=trim((string)($_GET['url']??''));
if(!court_valid_evidence_url($url)){
    court_render_access_page('Посилання заблоковано','Дозволені лише HTTPS-посилання з Imgur, YouTube, порталу або доменів, підтверджених адміністратором. Прямі файли та посилання на завантаження не відкриваються.',400,'index.php','На головну');
}
$host=(string)parse_url($url,PHP_URL_HOST);
$pageTitle='Перевірене зовнішнє посилання';
$active='';
require __DIR__.'/includes/header.php';
?>
<main class="evidence-link-page">
  <section class="evidence-link-card">
    <span class="cd-kicker">ЗОВНІШНЄ ДЖЕРЕЛО · ПЕРЕВІРТЕ ПЕРЕД ВІДКРИТТЯМ</span>
    <h1>Посилання на матеріал</h1>
    <p>Портал не завантажує матеріал автоматично. Перехід відбудеться лише після вашого натискання.</p>
    <dl><dt>Підтверджений домен</dt><dd><?= htmlspecialchars($host,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8') ?></dd></dl>
    <div class="evidence-link-actions">
      <a class="cd-btn primary" href="<?= htmlspecialchars($url,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8') ?>" target="_blank" rel="noopener noreferrer" referrerpolicy="no-referrer">Відкрити джерело в новій вкладці ↗</a>
      <button class="cd-btn secondary" type="button" onclick="history.back()">Повернутися до документа</button>
    </div>
  </section>
</main>
<style>
.evidence-link-page{min-height:55vh;display:grid;place-items:center;padding:32px 18px}.evidence-link-card{width:min(680px,100%);padding:clamp(24px,5vw,42px);border:1px solid #303a4b;border-radius:20px;background:linear-gradient(145deg,#171d28,#10141b);box-shadow:0 20px 55px #0005}.evidence-link-card h1{margin:10px 0;font:700 clamp(26px,4vw,36px)/1.15 Georgia,serif}.evidence-link-card p{color:#aab5c8;line-height:1.65}.evidence-link-card dl{padding:15px 0;border-block:1px solid #303a4b}.evidence-link-card dt{color:#8794aa;font-size:.75rem;text-transform:uppercase;letter-spacing:.1em}.evidence-link-card dd{margin:6px 0 0;overflow-wrap:anywhere;font-weight:700}.evidence-link-actions{display:flex;flex-wrap:wrap;gap:10px;margin-top:22px}
</style>
<?php require __DIR__.'/includes/footer.php'; ?>
