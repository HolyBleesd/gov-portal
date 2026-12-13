<?php
require 'db.php';
require_once __DIR__ . '/includes/court_docket.php';
require_once __DIR__ . '/includes/criminal_case_workflow.php';
ensureCriminalCaseWorkflowSchema($pdo);

if (!isCourtJudge() && !isGovernor()) { court_render_access_page('Немає доступу до судових справ', 'Розділ доступний суддям та уповноваженим працівникам суду.', 403, 'index.php', 'На головну'); }

$cases = $pdo->query("SELECT c.*, u.username as author_name, d.docket_no AS petition_no FROM criminal_cases c JOIN users u ON c.author_id = u.id LEFT JOIN court_dockets d ON d.id=c.court_docket_id WHERE c.status = 'court' ORDER BY c.created_at DESC")->fetchAll();

$pageTitle = 'Справи до суду';
require 'includes/header.php';
?>
<style>
body main.container.court-cases-page{width:100%;max-width:none;margin:0;padding:clamp(16px,2vw,30px);box-sizing:border-box}
.court-cases-page .page-header,.court-cases-page>div{max-width:none}
.court-cases-page .case-card,.court-cases-page .case-item{width:100%;max-width:none}
.court-cases-page button,.court-cases-page .btn{min-height:36px;padding:8px 12px;font-size:.82rem}
</style>

<main class="container court-cases-page">
    <div class="page-header">
        <h1><svg class="svg-icon" viewBox="0 0 24 24"><path d="M12 2L1 7v2h22V7L12 2zm0 4l8 3H4l8-3zM4 11h3v7H4v-7zm6 0h3v7h-3v-7zm7 0h3v7h-3v-7zM2 20h20v2H2v-2z"/></svg> Розгляд справ</h1>
        <p class="page-desc">Кримінальні справи, передані до суду після розслідування. Відкрийте матеріали, щоб видати постанову-відповідь.</p>
    </div>

    <div style="display: flex; flex-direction: column; gap: 1rem;">
        <?php if (empty($cases)): ?>
            <div class="empty-state" style="text-align:center; padding:3rem; background:var(--bg-card); border:1px dashed var(--border-default); border-radius:var(--r-md);">
                <p>Немає нових справ для розгляду.</p>
            </div>
        <?php else: ?>
            <?php foreach ($cases as $c): ?>
                <article class="glass-card" style="padding: 1.4rem; background: var(--bg-card); border: 1px solid var(--border-light); border-radius: var(--r-md);">
                    <div style="display: flex; justify-content: space-between; margin-bottom: 1rem; border-bottom: 1px solid var(--border-light); padding-bottom: 1rem;">
                        <div>
                            <h2 style="margin: 0; font-size: 1.4rem;"><?= htmlspecialchars($c['case_number']) ?></h2>
                            <div style="color: var(--text-muted); font-size: 0.9rem;">
                                Фігурант: <strong><?= htmlspecialchars($c['subject_name']) ?></strong> · <?= htmlspecialchars($c['object_org'] ?: 'Відомство не вказане') ?>
                            </div>
                        </div>
                        <span class="cd-count">Передано до суду</span>
                    </div>
                    <?php if (!empty($c['petition_no'])): ?><p style="color:var(--text-muted)">Позов <?= htmlspecialchars($c['petition_no']) ?> пов’язаний зі справою. Документи відображаються в обох матеріалах.</p><?php endif; ?>
                    <a href="case_view.php?id=<?= (int)$c['id'] ?>" class="btn btn-primary">Відкрити матеріали та надати відповідь →</a>
                </article>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</main>

<?php require 'includes/footer.php'; ?>
</body>
</html>
