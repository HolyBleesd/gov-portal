<?php
require 'db.php';

if (!isset($_GET['id'])) { header("Location: precedents.php"); exit; }
$id = (int)$_GET['id'];

$stmt = $pdo->prepare("SELECT p.*, u.username AS judge_name, u.signature AS judge_signature, c.case_number, c.subject_name FROM precedents p JOIN users u ON p.judge_id = u.id LEFT JOIN criminal_cases c ON p.case_id = c.id WHERE p.id = ?");
$stmt->execute([$id]);
$prec = $stmt->fetch();
if (!$prec) { die("Прецедент не знайдено."); }
$judgeSignature = null;
$courtSeal = agency_meta('court')['seal'];
$signatureRoot = realpath(__DIR__ . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'signatures');
if (!empty($prec['judge_signature']) && strpos($prec['judge_signature'], 'uploads/signatures/') === 0 && $signatureRoot !== false) {
    $signaturePath = realpath(__DIR__ . DIRECTORY_SEPARATOR . str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $prec['judge_signature']));
    if ($signaturePath !== false && strpos($signaturePath, $signatureRoot . DIRECTORY_SEPARATOR) === 0 && is_file($signaturePath)) {
        $judgeSignature = str_replace(DIRECTORY_SEPARATOR, '/', substr($signaturePath, strlen(__DIR__) + 1));
    }
}
$verdictLabels = ['guilty'=>'Обвинувальний вирок','not_guilty'=>'Виправдувальний вирок','mixed'=>'Змішаний вирок'];
$verdictLabel = $verdictLabels[$prec['verdict']] ?? 'Судове рішення';
$precedentSections = [];
if (preg_match_all('/^\[\[([^\]]+)\]\]\s*\n(.*?)(?=\n\[\[[^\]]+\]\]|\z)/smu', (string)$prec['full_text'], $sectionMatches, PREG_SET_ORDER)) {
    foreach ($sectionMatches as $sectionMatch) {
        $precedentSections[] = ['title' => trim($sectionMatch[1]), 'text' => trim($sectionMatch[2])];
    }
}

/* ====== ЦИТУВАННЯ ====== */
$citedInCases = [];
try {
    $cStmt = $pdo->prepare("SELECT c.id, c.case_number, c.subject_name, pc.created_at AS cited_at, u.username AS cited_by_name
        FROM precedent_citations pc
        JOIN criminal_cases c ON pc.case_id = c.id
        JOIN users u ON pc.cited_by = u.id
        WHERE pc.precedent_id = ?
        ORDER BY pc.created_at DESC");
    $cStmt->execute([$id]);
    $citedInCases = $cStmt->fetchAll();
} catch (PDOException $e) {}

$pageTitle = $prec['title'];
$active = 'precedents';
require 'includes/header.php';
?>

<style>
    .prec-view-page { max-width: 1040px; margin: 2.25rem auto 4rem; padding: 0 1.5rem; }
    .prec-actions { display:flex; justify-content:flex-end; margin-bottom:1rem; }
    .prec-pdf-button { display:inline-flex; align-items:center; justify-content:center; gap:.55rem; min-height:44px; padding:.7rem 1rem; border:1px solid rgba(255,255,255,.12); border-radius:9px; color:#fff; background:#4169e1; font-family:inherit;font-size:.9rem;font-weight:600;cursor:pointer; box-shadow:0 6px 16px rgba(0,0,0,.2); }
    .prec-pdf-button:hover { background:#5278ed; transform:translateY(-1px); }
    .prec-pdf-button svg,.prec-verdict-seal svg { width:20px; height:20px; fill:none; stroke:currentColor; stroke-width:1.7; stroke-linecap:round; stroke-linejoin:round; }
    .prec-doc { width:210mm; max-width:100%; min-height:297mm; margin:0 auto; padding:16mm 18mm; background:#fffefa; color:#222a35; box-shadow:0 22px 65px rgba(0,0,0,.35); border:1px solid #d5c9a8; position:relative; overflow:hidden; font-family:Georgia,'Times New Roman',serif; box-sizing:border-box; }
    .prec-doc::before { content:''; position:absolute; inset:7mm; border:1px solid #c5a45d; pointer-events:none; }
    .prec-seal-watermark { position:absolute; z-index:0; width:min(72%,600px); height:auto; top:50%;left:50%;transform:translate(-50%,-50%);opacity:.045;mix-blend-mode:multiply;pointer-events:none; }
    .prec-doc-inner { position:relative; z-index:1; min-height:260mm; display:flex; flex-direction:column; }
    .prec-doc-masthead { display:grid; grid-template-columns:58px 1fr 58px; align-items:center; gap:1rem; padding-bottom:1rem; border-bottom:2px solid #a88a4a; }
    .prec-court-mark { width:54px;height:54px;color:#987b3d; }
    .prec-court-name { text-align:center; color:#243b5a; font:700 1rem/1.35 Georgia,'Times New Roman',serif; letter-spacing:.12em; text-transform:uppercase; }
    .prec-court-name span { display:block; margin-top:.3rem; color:#89764b; font:600 .62rem/1.4 system-ui,sans-serif; letter-spacing:.2em; }
    .prec-doc-number { text-align:right; color:#8c7544; font:700 .62rem/1.4 system-ui,sans-serif; letter-spacing:.12em; text-transform:uppercase; }
    .prec-doc-title { margin:1.5rem 0 .45rem; color:#243b5a; text-align:center; font:700 1.8rem/1.2 Georgia,'Times New Roman',serif; letter-spacing:.06em; text-transform:uppercase; }
    .prec-doc-subtitle { max-width:620px; margin:0 auto 1.25rem; text-align:center; color:#586273; font-size:1rem; line-height:1.55; }
    .prec-meta-grid { display:grid; grid-template-columns:1fr 1fr; gap:.65rem; padding:.8rem 0; border-top:1px solid #d8d0bc; border-bottom:1px solid #d8d0bc; color:#555e69; font: .78rem/1.5 system-ui,sans-serif; }
    .prec-meta-grid div:last-child { text-align:right; }
    .prec-meta-grid strong { color:#263d5b; }
    .prec-ruling-line { display:flex; justify-content:center; margin:1.2rem 0; }
    .prec-verdict-seal { display:inline-flex; align-items:center; gap:.55rem; padding:.52rem .9rem; border:1px solid #b49b65; color:#6f5929; background:#f6f1e4; font:700 .72rem/1.3 system-ui,sans-serif; letter-spacing:.09em; text-transform:uppercase; }
    .prec-verdict-seal svg { width:17px;height:17px; }
    .prec-doc-section { margin:1rem 0 .45rem; color:#92783d; font:700 .66rem/1.4 system-ui,sans-serif; letter-spacing:.16em; text-transform:uppercase; }
    .prec-doc-summary { padding:.9rem 1rem; border-left:3px solid #a98d4e; background:#f3f0e8; color:#343b46; font-size:1rem; line-height:1.65; white-space:pre-wrap; }
    .prec-binding-rule { margin:1.4rem 0; padding:1.15rem 1.25rem; border:1px solid #b49b65; background:#f7f3e8; color:#273a53; }
    .prec-binding-rule h2 { margin:0 0 .55rem; color:#755e2e; font:700 .68rem/1.4 system-ui,sans-serif;letter-spacing:.14em;text-transform:uppercase; }
    .prec-binding-rule p { margin:0; font-size:1.02rem;line-height:1.65;white-space:pre-wrap; }
    .prec-section-card { margin:1rem 0 0; break-inside:avoid; }
    .prec-section-card h2 { margin:0 0 .5rem; padding-bottom:.4rem;border-bottom:1px solid #d8d0bc;color:#806a3a;font:700 .68rem/1.4 system-ui,sans-serif;letter-spacing:.13em;text-transform:uppercase; }
    .prec-section-card p { margin:0;color:#252a31;font-size:.97rem;line-height:1.72;white-space:pre-wrap;overflow-wrap:anywhere; }
    .prec-doc-text { color:#252a31; font-size:.97rem; line-height:1.8; white-space:pre-wrap; overflow-wrap:anywhere; }
    .prec-doc-footer { display:flex; justify-content:space-between; align-items:flex-end; gap:1.5rem; margin-top:auto; padding-top:1.5rem; }
    .prec-signature-block { min-width:250px; color:#626a74; font: .73rem/1.5 system-ui,sans-serif; }
    .prec-signature-rule { width:250px; max-width:100%; height:58px; border-bottom:1px solid #7f8790; display:flex; align-items:flex-end; }
    .prec-signature-image { display:block; max-width:215px; max-height:54px; object-fit:contain; object-position:left bottom; }
    .prec-signature-name { margin-top:.4rem; color:#243b5a; font:700 1rem Georgia,'Times New Roman',serif; }
    .prec-signature-caption { color:#7c8289; font-size:.62rem; }
    .prec-roundel { display:flex;align-items:center;justify-content:center;width:112px;height:112px;border:2px solid #a88a4a;border-radius:50%;overflow:hidden;flex:none; }
    .prec-roundel img { width:88%;height:88%;object-fit:contain;filter:grayscale(100%) contrast(115%); }
    .prec-doc-ref { margin-top:1.1rem;padding-top:.55rem;border-top:1px solid #d9d2c2;color:#8a8b8b;text-align:center;font: .57rem/1.4 system-ui,sans-serif;letter-spacing:.1em;text-transform:uppercase; }

    /* Цитування */
    .citations-section { margin-top: 2rem; background: var(--bg-card); border: 1px solid var(--border-light); border-radius: 12px; padding: 1.5rem; }
    .citations-section h3 { margin: 0 0 1rem; display: flex; align-items: center; gap: 0.5rem; font-size: 1.1rem; }
    .citations-section h3 svg { width: 18px; height: 18px; color: var(--accent-primary); }
    .citation-row { display: flex; justify-content: space-between; padding: 0.8rem 1rem; background: var(--bg-surface); border: 1px solid var(--border-light); border-radius: 8px; margin-bottom: 0.5rem; text-decoration: none; color: inherit; transition: all 0.2s; }
    .citation-row:hover { border-color: var(--accent-primary); text-decoration: none; }
    .citation-row-title { font-weight: 600; font-size: 0.9rem; color: var(--text-main); }
    .citation-row-meta { font-size: 0.75rem; color: var(--text-muted); }
    .citations-empty { color: var(--text-muted); font-size: 0.9rem; text-align: center; padding: 1.5rem 0; }

    @media(max-width:600px){.prec-view-page{padding:0 .8rem;margin:1.25rem auto 2rem}.prec-doc{width:100%;min-height:0;padding:2rem 1.5rem}.prec-doc::before{inset:8px}.prec-doc-inner{min-height:0}.prec-doc-masthead{grid-template-columns:42px 1fr;gap:.55rem}.prec-court-mark{width:40px;height:40px}.prec-doc-number{grid-column:1/-1;text-align:center}.prec-court-name{font-size:.76rem}.prec-doc-title{font-size:1.35rem}.prec-doc-footer{margin-top:2rem}.prec-roundel{width:66px;height:66px}.prec-signature-block{min-width:0}}
    @media print {
        @page { size:A4 portrait; margin:0; }
        body { background:#fff !important; }
        nav,.site-footer,.citations-section,.prec-actions,.access-panel,.toast-container { display:none !important; }
        .prec-view-page { width:210mm;max-width:none;margin:0;padding:0; }
        body.portal-printing > .prec-doc { width:210mm!important;max-width:210mm!important;min-width:210mm!important;min-height:0!important;height:auto!important;aspect-ratio:auto!important;margin:0!important;padding:12mm 15mm!important;overflow:visible!important;border:0!important;border-radius:0!important;box-shadow:none!important;background:#fffefa!important;color:#222a35!important; }
        body.portal-printing > .prec-doc::before { inset:7mm!important; }
        .prec-doc-inner { min-height:0!important; }
        .prec-doc-footer { margin-top:1.3rem!important; }
        .prec-doc-text { font-size:10.5pt;line-height:1.55; }
        .prec-doc-summary { font-size:10.5pt;line-height:1.45; }
        .prec-doc-section { margin:.8rem 0 .35rem; }
        .prec-doc-masthead,.prec-meta-grid,.prec-verdict-seal,.prec-doc-summary { print-color-adjust:exact;-webkit-print-color-adjust:exact; }
        .prec-doc, .prec-doc * { box-sizing:border-box; }
        .prec-seal-watermark { opacity:.035!important; }
        .prec-binding-rule,.prec-section-card,.prec-doc-footer,.prec-doc-ref { break-inside:avoid;page-break-inside:avoid; }
    }
</style>

<main class="prec-view-page">
    <div class="prec-actions"><button type="button" class="prec-pdf-button" onclick="downloadPortalPdf(document.querySelector('.prec-doc'), 'precedent-<?= (int)$prec['id'] ?>.pdf', this)"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M7 8V3h10v5M7 17H5a2 2 0 0 1-2-2v-4a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2v4h-2M7 14h10v7H7z"/></svg>Завантажити PDF</button></div>
    <article class="prec-doc" aria-label="Офіційний бланк судового прецеденту">
      <img class="prec-seal-watermark" src="<?= htmlspecialchars($courtSeal) ?>" alt="" aria-hidden="true">
      <div class="prec-doc-inner">
        <header class="prec-doc-masthead">
          <svg class="prec-court-mark" viewBox="0 0 48 48" aria-hidden="true"><path d="M5 42h38M9 38h30M12 35V20m8 15V20m8 15V20m8 15V20M6 17 24 7l18 10H6Z" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"/><circle cx="24" cy="13" r="2" fill="currentColor"/></svg>
          <div class="prec-court-name">Верховний суд штату San Andreas<span>Офіційний реєстр судових прецедентів</span></div>
          <div class="prec-doc-number">Прецедент<br>№ <?= str_pad((string)(int)$prec['id'], 6, '0', STR_PAD_LEFT) ?></div>
        </header>
        <h1 class="prec-doc-title">Судовий прецедент</h1>
        <div class="prec-doc-subtitle"><?= htmlspecialchars($prec['title']) ?></div>
        <div class="prec-meta-grid">
          <div>Номер запису: <strong>PR-<?= date('Y', strtotime($prec['created_at'])) ?>-<?= str_pad((string)(int)$prec['id'], 6, '0', STR_PAD_LEFT) ?></strong><?php if (!empty($prec['case_number'])): ?> · Справа: <strong><?= htmlspecialchars($prec['case_number']) ?></strong><?php endif; ?></div>
          <div>Дата реєстрації: <strong><?= date('d.m.Y', strtotime($prec['created_at'])) ?></strong></div>
          <?php if (!empty($prec['subject_name'])): ?><div>Суб’єкт справи: <strong><?= htmlspecialchars($prec['subject_name']) ?></strong></div><?php endif; ?>
          <?php if (!empty($prec['articles'])): ?><div>Статті: <strong><?= htmlspecialchars($prec['articles']) ?></strong></div><?php endif; ?>
        </div>
        <div class="prec-ruling-line"><span class="prec-verdict-seal"><svg viewBox="0 0 24 24"><path d="m12 3 8 3v5c0 5-3.5 8.5-8 10-4.5-1.5-8-5-8-10V6l8-3Z"/><path d="m8.5 12 2.2 2.2 4.8-5"/></svg><?= htmlspecialchars($verdictLabel) ?></span></div>
        <section class="prec-binding-rule"><h2><?= $precedentSections ? 'Правова позиція · обов’язкове правило для подібних справ' : 'Короткий зміст судового рішення' ?></h2><p><?= htmlspecialchars($prec['summary']) ?></p></section>
        <?php if ($precedentSections): ?>
          <?php foreach ($precedentSections as $section): ?>
            <section class="prec-section-card"><h2><?= htmlspecialchars($section['title']) ?></h2><p><?= htmlspecialchars($section['text']) ?></p></section>
          <?php endforeach; ?>
        <?php else: ?>
          <div class="prec-doc-section">Повний текст рішення у справі</div>
          <div class="prec-doc-text"><?= htmlspecialchars($prec['full_text']) ?></div>
        <?php endif; ?>
        <footer class="prec-doc-footer">
          <div class="prec-signature-block">
            <div>Суддя, який ухвалив рішення</div>
            <div class="prec-signature-rule"><?php if ($judgeSignature): ?><img class="prec-signature-image" src="<?= htmlspecialchars($judgeSignature) ?>" alt="Підпис судді <?= htmlspecialchars($prec['judge_name']) ?>"><?php endif; ?></div>
            <div class="prec-signature-name"><?= htmlspecialchars($prec['judge_name']) ?></div>
            <div class="prec-signature-caption">Електронний підпис судді</div>
          </div>
          <div class="prec-roundel" aria-label="Печатка судового корпусу"><img src="<?= htmlspecialchars($courtSeal) ?>" alt="Печатка судового корпусу"></div>
        </footer>
        <div class="prec-doc-ref">Офіційний цифровий запис · Судовий реєстр San Andreas · PR-<?= date('Y', strtotime($prec['created_at'])) ?>-<?= str_pad((string)(int)$prec['id'], 6, '0', STR_PAD_LEFT) ?></div>
      </div>
    </article>

    <div class="citations-section">
        <h3>
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"><path d="M10 11H6a1 1 0 0 1-1-1V7a1 1 0 0 1 1-1h3a1 1 0 0 1 1 1v7a2 2 0 0 1-2 2H6"/><path d="M19 11h-4a1 1 0 0 1-1-1V7a1 1 0 0 1 1-1h3a1 1 0 0 1 1 1v7a2 2 0 0 1-2 2h-2"/></svg>
            Цитовано у справах (<?= count($citedInCases) ?>)
        </h3>
        <?php if (empty($citedInCases)): ?>
            <div class="citations-empty">Цей прецедент ще не цитувався в інших справах.</div>
        <?php else: ?>
            <?php foreach ($citedInCases as $c): ?>
                <a href="case_view.php?id=<?= (int)$c['id'] ?>" class="citation-row">
                    <div>
                        <div class="citation-row-title"><?= htmlspecialchars($c['case_number']) ?> — <?= htmlspecialchars($c['subject_name']) ?></div>
                        <div class="citation-row-meta">
                            Цитовано: <?= htmlspecialchars($c['cited_by_name']) ?> · <?= date('d.m.Y', strtotime($c['cited_at'])) ?>
                        </div>
                    </div>
                </a>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</main>

<?php require 'includes/footer.php'; ?>
</body>
</html>



