<?php
require 'db.php';

$requestedSlug = (string)($_GET['slug'] ?? '');
$allMinistries = government_ministries();
if ($requestedSlug === 'prosecutor') {
    header('Location: decree_agency.php?slug=government&ministry=gov_ministry_justice', true, 302);
    exit;
}
$slug = isset($allMinistries[$requestedSlug]) ? 'government' : $requestedSlug;
$allowedSlugs = ['government','fib','lspd','lscsd','ems','prosecutor','usss','san_guard','court','court_orders','precedents'];
if (!in_array($slug, $allowedSlugs, true)) { header("Location: decrees.php"); exit; }
$ministries = $slug === 'government' ? $allMinistries : [];
$ministrySlug = $slug === 'government' ? (isset($allMinistries[$requestedSlug]) ? $requestedSlug : (string)($_GET['ministry'] ?? '')) : '';
if ($ministrySlug !== '' && !isset($ministries[$ministrySlug])) { header('Location: decree_agency.php?slug=government'); exit; }
$documentSlug = $ministrySlug !== '' ? $ministrySlug : $slug;

$stmt = $pdo->prepare("SELECT * FROM decree_agencies WHERE slug = ?");
$stmt->execute([$slug]);
$agency = $stmt->fetch();
if (!$agency && $slug === 'san_guard') {
    $agency = ['slug' => 'san_guard', 'title' => 'San Andreas National Guard', 'description' => 'Офіційні постанови, накази та службові документи Національної гвардії.', 'is_active' => 1];
}
if (!$agency) die("Підрозділ не знайдено.");

$meta = agency_meta($documentSlug);
$pageAgencyTitle = $ministrySlug !== '' ? $ministries[$ministrySlug]['title'] : $agency['title'];
$pageAgencyDescription = $ministrySlug !== '' ? $ministries[$ministrySlug]['description'] : ($agency['description'] ?? '');
$blankHeader = ['dept' => $meta['dept'], 'sub' => $meta['sub']];
$currentSeal = $meta['seal'];

$isJusticeMinistry = $slug === 'government' && $ministrySlug === 'gov_ministry_justice';
$canPost  = (canPostDecree($pdo, $documentSlug) || ($isJusticeMinistry && canPostDecree($pdo, 'prosecutor'))) && !($slug === 'government' && $ministrySlug === '');
$canDelete = canDeleteDecree($pdo, $documentSlug) || ($isJusticeMinistry && canPostDecree($pdo, 'prosecutor'));
$isGov    = isGovernor();
$isLeader = hasRoleName($pdo, ['Керівник']);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && csrf_check($_POST['csrf'] ?? null)) {
    $action = $_POST['action'] ?? '';

    if ($action === 'delete_decree' && $canDelete) {
        $id = (int)$_POST['id'];
        $allowedDocumentSlugs = $isJusticeMinistry ? [$documentSlug, 'prosecutor'] : [$documentSlug];
        $slugPlaceholders = implode(',', array_fill(0, count($allowedDocumentSlugs), '?'));
        $chk = $pdo->prepare("SELECT file_path FROM decrees WHERE id = ? AND agency_slug IN ($slugPlaceholders)");
        $chk->execute(array_merge([$id], $allowedDocumentSlugs));
        $row = $chk->fetch();
        if ($row) {
            if (!empty($row['file_path']) && file_exists($row['file_path'])) unlink($row['file_path']);
            $pdo->prepare("DELETE FROM decrees WHERE id = ? AND agency_slug IN ($slugPlaceholders)")->execute(array_merge([$id], $allowedDocumentSlugs));
            log_activity($pdo, $_SESSION['user_id'], 'deleted', $id, 'Документ #' . $id, 'decree');
        }
    }

    if (($action === 'pin_decree' || $action === 'unpin_decree') && $canPost) {
        $id  = (int)$_POST['id'];
        $val = $action === 'pin_decree' ? 1 : 0;
        $allowedDocumentSlugs = $isJusticeMinistry ? [$documentSlug, 'prosecutor'] : [$documentSlug];
        $slugPlaceholders = implode(',', array_fill(0, count($allowedDocumentSlugs), '?'));
        $pdo->prepare("UPDATE decrees SET is_pinned = ? WHERE id = ? AND agency_slug IN ($slugPlaceholders)")->execute(array_merge([$val, $id], $allowedDocumentSlugs));
        log_activity($pdo, $_SESSION['user_id'], $val ? 'pinned' : 'unpinned', $id, 'Документ #' . $id, 'decree');
    }

    header("Location: decree_agency.php?slug=" . urlencode($slug) . ($ministrySlug !== '' ? '&ministry=' . urlencode($ministrySlug) : '')); exit;
}

$canViewInternal = $canPost || $isGov || $isLeader;
$canViewSecret   = $isGov || $isLeader;

$listedDocumentSlugs = $isJusticeMinistry ? [$documentSlug, 'prosecutor'] : [$documentSlug];
$slugPlaceholders = implode(',', array_fill(0, count($listedDocumentSlugs), '?'));
$sql = "SELECT d.*, u.username FROM decrees d JOIN users u ON d.author_id = u.id WHERE d.agency_slug IN ($slugPlaceholders) AND d.classification IN ('public'";
$params = $listedDocumentSlugs;
if ($canViewInternal) $sql .= ",'internal'";
if ($canViewSecret)   $sql .= ",'secret'";
$sql .= ") ORDER BY d.is_pinned DESC, d.created_at DESC";

$decrees = $pdo->prepare($sql);
$decrees->execute($params);
$decrees = $decrees->fetchAll();

$publications = $pdo->prepare("SELECT n.*, u.username FROM news n JOIN users u ON n.author_id = u.id WHERE n.agency_slug = ? ORDER BY n.is_pinned DESC, n.created_at DESC LIMIT 12");
$publications->execute([$slug]);
$publications = $publications->fetchAll();
$ministryCounts = [];
if ($slug === 'government') {
    $ministrySlugs = array_keys($ministries);
    $countStmt = $pdo->prepare('SELECT agency_slug, COUNT(*) AS total FROM decrees WHERE agency_slug IN (' . implode(',', array_fill(0, count($ministrySlugs), '?')) . ') GROUP BY agency_slug');
    $countStmt->execute($ministrySlugs);
    foreach ($countStmt->fetchAll(PDO::FETCH_ASSOC) as $countRow) $ministryCounts[$countRow['agency_slug']] = (int)$countRow['total'];
    if (in_array('gov_ministry_justice', $ministrySlugs, true)) {
        $legacyProsecutorCount = (int)$pdo->query("SELECT COUNT(*) FROM decrees WHERE agency_slug = 'prosecutor'")->fetchColumn();
        $ministryCounts['gov_ministry_justice'] = ($ministryCounts['gov_ministry_justice'] ?? 0) + $legacyProsecutorCount;
    }
}

$pageTitle = $pageAgencyTitle;
$active = 'decrees';
require 'includes/header.php';

if (!function_exists('renderDecreeCard')) {
    function renderDecreeCard($d, $canPost, $canDelete, $classification) {
        $typeLabels = ['decree' => 'Постанова', 'order' => 'Наказ', 'ukase' => 'Указ', 'warrant' => 'Ордер', 'motion' => 'Клопотання'];
        $typeLabel = $typeLabels[$d['doc_type'] ?? ''] ?? 'Документ';
        $c = [
            'public'   => ['border' => '#10b981', 'label' => 'ПУБЛІЧНИЙ', 'bg' => 'rgba(16,185,129,.1)', 'text' => '#10b981'],
            'internal' => ['border' => '#f59e0b', 'label' => 'ДСК',        'bg' => 'rgba(245,158,11,.1)',  'text' => '#f59e0b'],
            'secret'   => ['border' => '#ef4444', 'label' => 'ТАЄМНО',     'bg' => 'rgba(239,68,68,.1)',   'text' => '#ef4444'],
        ][$classification];
        ?>
        <div class="decree-card" style="border-left-color: <?= $c['border'] ?>;">
            <div class="decree-card-header">
                <div class="decree-card-icon">
                    <svg class="nav-icon" viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>
                        <path d="M14 2v6h6"/>
                        <path d="M8 13h8M8 17h5"/>
                    </svg>
                </div>
                <div class="decree-card-body">
                    <h3><a href="decree_view.php?id=<?= (int)$d['id'] ?>"><?= htmlspecialchars($d['title']) ?></a></h3>
                    <div class="decree-card-meta">
                        <span class="doc-type-badge"><?= htmlspecialchars($typeLabel) ?></span>
                        <?php if (!empty($d['number'])): ?><span class="num">№ <?= htmlspecialchars($d['number']) ?></span><?php endif; ?>
                        <span class="doc-author">Автор: <?= htmlspecialchars($d['username']) ?></span>
                        <span class="doc-date"><?= date('d.m.Y', strtotime($d['created_at'])) ?></span>
                        <span class="class-badge" style="background: <?= $c['bg'] ?>; color: <?= $c['text'] ?>; border: 1px solid <?= $c['text'] ?>55;"><?= $c['label'] ?></span>
                    </div>
                </div>
            </div>
            <div class="decree-card-preview"><?= htmlspecialchars(mb_strimwidth(strip_tags($d['body']), 0, 160, '…')) ?></div>
            <div class="decree-card-footer">
                <div>
                    <?php if ($d['is_pinned']): ?>
                        <span class="pin-badge" style="color: <?= $c['text'] ?>; background: <?= $c['bg'] ?>; border-color: <?= $c['text'] ?>55;">
                            <svg viewBox="0 0 24 24" width="12" height="12" fill="none" stroke="currentColor" stroke-width="2"><path d="M19 21l-7-5-7 5V5a2 2 0 0 1 2-2h10a2 2 0 0 1 2 2z"/></svg>
                            Закріплено
                        </span>
                    <?php elseif (!empty($d['file_path'])): ?>
                        <span class="pin-badge" style="color: <?= $c['text'] ?>; background: <?= $c['bg'] ?>; border-color: <?= $c['text'] ?>55;">
                            <svg viewBox="0 0 24 24" width="12" height="12" fill="none" stroke="currentColor" stroke-width="2"><path d="M21.44 11.05l-9.19 9.19a6 6 0 0 1-8.49-8.49l9.19-9.19a4 4 0 0 1 5.66 5.66l-9.2 9.19a2 2 0 0 1-2.83-2.83l8.49-8.48"/></svg>
                            Файл
                        </span>
                    <?php endif; ?>
                </div>
                <?php if ($canPost || $canDelete): ?>
                    <div class="decree-actions">
                        <?php if ($canPost): ?>
                        <form method="post">
                            <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
                            <input type="hidden" name="id" value="<?= (int)$d['id'] ?>">
                            <input type="hidden" name="action" value="<?= $d['is_pinned'] ? 'unpin_decree' : 'pin_decree' ?>">
                            <button type="submit" class="decree-action-btn" title="<?= $d['is_pinned'] ? 'Відкріпити' : 'Закріпити' ?>">
                                <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.75"><path d="M19 21l-7-5-7 5V5a2 2 0 0 1 2-2h10a2 2 0 0 1 2 2z"/></svg>
                            </button>
                        </form>
                        <?php endif; ?>
                        <?php if ($canDelete): ?>
                        <button type="button" class="decree-action-btn danger" aria-label="Видалити постанову або наказ" onclick="openDeleteDecree(<?= (int)$d['id'] ?>, <?= htmlspecialchars(json_encode($d['title']), ENT_QUOTES) ?>)" title="Видалити">
                            <svg class="decree-delete-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M3 6h18"/><path d="M8 6V4h8v2"/><path d="m19 6-1 14H6L5 6"/><path d="M10 11v5M14 11v5"/></svg>
                        </button>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
        <?php
    }
}
?>

<style>
.agency-hero{
    display:flex; align-items:center; gap:1.5rem;
    padding:2rem; margin-bottom:2rem;
    background:linear-gradient(135deg, var(--bg-card), var(--bg-surface));
    border:1px solid var(--border-light); border-radius:var(--r-lg);
    box-shadow:var(--shadow-md); position:relative; overflow:hidden;
}
.agency-hero::before{
    content:''; position:absolute; top:0; left:0; right:0; height:5px;
    background:linear-gradient(90deg, var(--navy), var(--brass), var(--navy));
}
.agency-hero-logo{
    width:96px; height:96px; flex-shrink:0; border-radius:50%; overflow:hidden;
    background:var(--bg-panel); border:2px solid var(--gold-line);
    display:flex; align-items:center; justify-content:center; padding:.6rem;
}
.agency-hero-logo img{ display:block;width:100%;height:100%;border-radius:50%;object-fit:contain;object-position:center; }
.agency-hero-info{ flex:1; min-width:0; }
.agency-hero-info h1{
    margin:0 0 .3rem; font-size:1.9rem;
    display:flex; align-items:center; gap:0.75rem;
}
.agency-hero-info h1 svg.nav-icon{
    width:32px; height:32px; stroke-width:1.75;
    color:var(--accent-primary); flex-shrink:0;
}
.agency-hero-info p{ margin:0; color:var(--text-muted); line-height:1.5; }
.agency-hero-stats{ display:flex; gap:.8rem; flex-wrap:wrap; margin-top:.8rem; }
.agency-hero-stats .chip{
    display:inline-flex; align-items:center; gap:.4rem;
    padding:.35rem .8rem; font-size:.8rem; font-weight:600;
    background:var(--accent-soft-2); color:var(--accent-light);
    border:1px solid var(--accent-soft-2); border-radius:50px;
}
.agency-hero-stats .chip svg{ width:14px; height:14px; }

.section-head{ display:flex; justify-content:space-between; align-items:center; gap:1rem; flex-wrap:wrap; margin:2.5rem 0 1rem; }
.section-head h2{ display:flex; align-items:center; gap:.6rem; margin:0; font-size:1.4rem; font-family:var(--font-heading); }
.section-head h2 svg{ width:24px; height:24px; stroke-width:1.75; }
.section-head .count-badge{
    background:var(--accent-soft-2); color:var(--accent-light);
    padding:.2rem .7rem; border-radius:50px; font-size:.8rem; font-weight:700; margin-left: 0.5rem;
}

.decree-grid{ display:grid; grid-template-columns:repeat(auto-fill,minmax(320px,1fr)); gap:1.2rem; }
.decree-card{
    display:flex; flex-direction:column; gap:.8rem; padding:1.4rem;
    background:var(--bg-card); border:1px solid var(--border-light);
    border-left:4px solid var(--accent-primary); border-radius:var(--r-md);
    box-shadow:var(--shadow-sm); transition:all var(--t);
    position:relative; overflow:hidden;
}
.decree-card:hover{ border-color:var(--border-hover); box-shadow:var(--shadow-md); transform:translateY(-2px); }
.decree-card-header{ display:flex; gap:.9rem; align-items:flex-start; }
.decree-card-icon{
    width:46px; height:46px; flex-shrink:0; border-radius:var(--r-sm);
    background:var(--accent-soft-2); color:var(--accent-light);
    display:flex; align-items:center; justify-content:center;
}
.decree-card-body{ flex:1; min-width:0; }
.decree-card-body h3{ margin:0 0 .4rem; font-family:var(--font-heading); font-size:1.15rem; line-height:1.3; word-break:break-word; }
.decree-card-body h3 a{ color:inherit; text-decoration:none; }
.decree-card-body h3 a:hover{ color:var(--accent-light); }
.decree-card-meta{ display:flex; flex-wrap:wrap; gap:.6rem; font-size:.8rem; color:var(--text-muted); align-items: center; }
.decree-card-meta .num{ font-family:var(--font-mono); font-weight:700; padding:.12rem .55rem; border-radius:4px; background:var(--gold-soft); color:var(--gold-primary); border:1px solid var(--gold-line); }
.decree-card-preview{ font-size:.88rem; line-height:1.55; color:var(--text-secondary); display:-webkit-box; -webkit-line-clamp:3; line-clamp:3; -webkit-box-orient:vertical; overflow:hidden; }
.decree-card-footer{ display:flex; justify-content:space-between; align-items:center; gap:.6rem; padding-top:.7rem; border-top:1px solid var(--border-light); flex-wrap:wrap; }
.decree-actions{ display:flex; gap:.35rem; }
.decree-actions form{ margin:0; }
.decree-action-btn{ width:32px; height:32px; border-radius:8px; border:1px solid var(--border-light); background:var(--bg-surface); color:var(--text-muted); cursor:pointer; display:inline-flex; align-items:center; justify-content:center; transition:all var(--t); }
.decree-action-btn svg{display:block;width:16px;height:16px;flex:none;fill:none;stroke:currentColor;stroke-width:1.9;stroke-linecap:round;stroke-linejoin:round}
.decree-action-btn:hover{ color:var(--accent-light); border-color:var(--border-hover); }
.decree-action-btn.danger{color:#f08b94;border-color:rgba(240,88,103,.22);background:rgba(240,88,103,.07)}
.decree-action-btn.danger:hover{color:#ffb1b8;border-color:rgba(240,88,103,.5);background:rgba(240,88,103,.14);box-shadow:0 0 14px rgba(240,88,103,.12)}

.pin-badge{ display:inline-flex; align-items:center; gap:.3rem; font-size:.75rem; font-weight:600; padding:.2rem .6rem; border-radius:50px; border:1px solid; }

.pub-grid{ display:grid; grid-template-columns:repeat(auto-fill,minmax(280px,1fr)); gap:1rem; }
.pub-card{ display:flex; flex-direction:column; gap:.5rem; padding:1.1rem; background:var(--bg-card); border:1px solid var(--border-light); border-radius:var(--r-md); text-decoration:none; color:inherit; transition:all var(--t); }
.pub-card:hover{ border-color:var(--border-hover); box-shadow:var(--shadow-sm); transform:translateY(-1px); text-decoration:none; }
.pub-card-top{ display:flex; align-items:center; gap:.5rem; font-size:.75rem; font-weight:700; text-transform:uppercase; letter-spacing:.05em; color:var(--text-muted); }
.pub-card-top .badge{ padding:.15rem .55rem; border-radius:50px; background:var(--accent-soft-2); color:var(--accent-light); border:1px solid var(--accent-soft-2); }
.pub-card-top .badge.doc{ background:var(--gold-soft); color:var(--gold-primary); border-color:var(--gold-line); }
.pub-card-top .badge.vid{ background:var(--danger-soft); color:var(--danger-primary); border-color:var(--danger-line); }
.pub-card h3{ margin:.2rem 0 .3rem; font-family:var(--font-heading); font-size:1.05rem; line-height:1.35; }
.pub-card p{ margin:0; color:var(--text-secondary); font-size:.85rem; line-height:1.5; display:-webkit-box; -webkit-line-clamp:2; line-clamp:2; -webkit-box-orient:vertical; overflow:hidden; }
.pub-card-foot{ display:flex; justify-content:space-between; font-size:.75rem; color:var(--text-muted); margin-top:auto; padding-top:.5rem; border-top:1px solid var(--border-light); }

.empty-state{ padding:2.5rem 1rem; text-align:center; color:var(--text-muted); background:var(--bg-card); border:1px dashed var(--border-default); border-radius:var(--r-md); }
.empty-state h3{ margin:0 0 .4rem; font-size: 1.1rem; }

.btn-create{
    display:inline-flex; align-items:center; gap:.4rem;
    padding:.7rem 1.3rem; font-weight:600; font-size:.9rem;
    background:var(--accent-primary); color:#fff; text-decoration:none;
    border-radius:var(--r-sm); transition:all var(--t);
    box-shadow:0 4px 12px rgba(65,105,225,.3); border:none; cursor:pointer;
}
.btn-create:hover{ background:var(--accent-hover); text-decoration:none; color:#fff; transform:translateY(-1px); }
.btn-create svg{ width:18px; height:18px; }

.modal { position:fixed; inset:0; z-index:2000; display:flex; align-items:center; justify-content:center; padding:1rem; background:var(--bg-overlay); backdrop-filter:blur(3px); opacity:0; visibility:hidden; transition:all .2s; }
.modal.active { opacity:1; visibility:visible; }
.modal-content { width:100%; max-width:540px; max-height:calc(100vh - 2rem); overflow-y:auto; padding:1.5rem; background:var(--bg-card); border:1px solid var(--border-light); border-top:4px solid var(--brass); border-radius:var(--r-md); box-shadow:var(--shadow-lg); transform:translateY(10px); transition:transform .25s; }
.modal.active .modal-content { transform:translateY(0); }
.modal-header { display:flex; justify-content:space-between; align-items:center; margin-bottom:1rem; padding-bottom:.8rem; border-bottom:1px solid var(--border-light); }
.modal-header h2 { margin:0; font-size:1.3rem; }
.modal-close { background:transparent; border:none; cursor:pointer; color:var(--text-muted); font-size:1.4rem; }
.modal-actions { display:flex; justify-content:flex-end; gap:.6rem; margin-top:1rem; }
.btn-cancel { background: transparent; border: 1px solid var(--border-default); color: var(--text-secondary); padding: 0.5rem 1rem; border-radius: 8px; cursor: pointer; text-decoration: none; font-weight: 600; }
.btn-cancel:hover { background: var(--bg-surface); color: var(--text-main); }
.btn-danger { background: #ef4444; color: #fff; border: none; padding: 0.6rem 1.2rem; border-radius: 8px; cursor: pointer; font-weight: 600; }

/* Ministry directory cards are styled here because this page does not load decrees.php styles. */
.government-ministry-section .decree-forum-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,290px),1fr));gap:16px}
.government-ministry-section .decree-forum-card{position:relative;display:flex;min-width:0;min-height:220px;flex-direction:column;gap:14px;overflow:hidden;padding:20px;background:linear-gradient(145deg,var(--bg-card),var(--bg-surface));border:1px solid var(--border-light);border-left:4px solid var(--accent-primary);border-radius:var(--r-md);box-shadow:var(--shadow-sm);color:var(--text-main);text-decoration:none;transition:transform .18s ease,border-color .18s ease,box-shadow .18s ease}
.government-ministry-section{position:relative;isolation:isolate;padding:clamp(1rem,2vw,1.5rem);border:1px solid rgba(255,255,255,.085);border-radius:20px;background:radial-gradient(ellipse at 5% 0%,rgba(82,119,236,.11),transparent 40%),linear-gradient(145deg,rgba(26,29,37,.62),rgba(15,16,20,.68));backdrop-filter:blur(22px) saturate(140%);-webkit-backdrop-filter:blur(22px) saturate(140%);box-shadow:inset 0 1px rgba(255,255,255,.075),0 18px 48px rgba(0,0,0,.2)}
.government-ministry-section:before{content:"";position:absolute;z-index:-1;inset:0;border-radius:inherit;background:linear-gradient(125deg,rgba(255,255,255,.035),transparent 38% 76%,rgba(89,124,235,.025));pointer-events:none}
.government-ministry-section .decree-forum-card{background:linear-gradient(145deg,rgba(34,37,46,.76),rgba(19,21,26,.7));border-color:rgba(255,255,255,.11);border-radius:17px;box-shadow:inset 0 1px rgba(255,255,255,.07),0 12px 30px rgba(0,0,0,.2);backdrop-filter:blur(17px) saturate(138%);-webkit-backdrop-filter:blur(17px) saturate(138%);isolation:isolate}
.government-ministry-section .decree-forum-card:before{position:absolute;z-index:1;inset:0;content:"";border-radius:inherit;background:linear-gradient(125deg,rgba(255,255,255,.055),transparent 40%),radial-gradient(ellipse at 100% 0%,rgba(92,126,236,.075),transparent 45%);pointer-events:none}
.government-ministry-section .decree-forum-card:after{position:absolute;z-index:1;top:0;left:1rem;right:1rem;height:1px;content:"";background:linear-gradient(90deg,transparent,rgba(255,255,255,.22),transparent);pointer-events:none}
.government-ministry-section .decree-forum-card>img.ministry-watermark{position:absolute!important;z-index:0!important;right:-14px;top:50%;bottom:auto;width:clamp(160px,44vw,200px);height:clamp(160px,44vw,200px);object-fit:contain;object-position:center;border-radius:50%;clip-path:circle(49%);transform:translateY(-50%);opacity:.105;filter:grayscale(.8);mix-blend-mode:soft-light;pointer-events:none;transition:opacity .25s ease,transform .35s ease;mask-image:radial-gradient(circle,#000 48%,transparent 76%)}
.government-ministry-section .decree-forum-card:hover>img.ministry-watermark{opacity:.15;transform:translateY(-50%) scale(1.04)}
.government-ministry-section .decree-forum-card>*:not(.ministry-watermark){position:relative;z-index:2}
.government-ministry-section .decree-forum-card:hover{transform:translateY(-3px);border-color:rgba(160,180,255,.34);background:linear-gradient(145deg,rgba(40,45,57,.86),rgba(24,27,34,.8));box-shadow:inset 0 1px rgba(255,255,255,.12),0 20px 42px rgba(0,0,0,.3),0 0 24px rgba(80,115,230,.08);text-decoration:none}
.government-ministry-section .decree-forum-card:focus-visible{outline:2px solid var(--accent-light);outline-offset:3px}
.government-ministry-section .forum-head{display:flex;align-items:center;gap:13px;min-width:0}
.government-ministry-section .forum-icon{display:grid;width:60px;height:60px;flex:none;place-items:center;overflow:hidden;padding:5px;border:1px solid #ffffff95;border-radius:50%;background:radial-gradient(circle at 35% 25%,#fff,#edf0f5 68%,#dce1e9);box-shadow:0 4px 12px #0003,inset 0 1px 2px #fff}
.government-ministry-section .forum-icon img{display:block;width:100%;height:100%;object-fit:contain;border-radius:50%}
.agency-hero-info h1 .agency-title-seal{width:34px;height:34px;flex:none;object-fit:contain;padding:2px;border:1px solid #ffffff75;border-radius:50%;background:radial-gradient(circle at 35% 25%,#fff,#edf0f5 68%,#dce1e9);box-shadow:0 3px 9px #0003}
.government-ministry-section .decree-forum-card h3{margin:0;color:var(--text-main);font-family:var(--font-heading);font-size:1.08rem;line-height:1.35}
.government-ministry-section .decree-forum-card>p{margin:0;color:var(--text-muted);font-size:.9rem;line-height:1.6}
.government-ministry-section .decree-forum-meta{display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap;margin-top:auto;padding-top:12px;border-top:1px solid var(--border-light);color:var(--text-muted);font-size:.82rem}
.government-ministry-section .decree-forum-meta span:last-child{color:var(--accent-light);font-weight:700}
.agency-detail-page{padding:clamp(1rem,2.5vw,2rem);border:1px solid rgba(255,255,255,.075);border-radius:24px;background:radial-gradient(ellipse at 4% 0%,rgba(83,119,231,.095),transparent 42%),linear-gradient(150deg,rgba(24,27,34,.5),rgba(12,13,16,.55));backdrop-filter:blur(20px) saturate(135%);-webkit-backdrop-filter:blur(20px) saturate(135%);box-shadow:inset 0 1px rgba(255,255,255,.05),0 26px 70px rgba(0,0,0,.2)}
.agency-hero{background:radial-gradient(ellipse at 0% 0%,rgba(91,126,239,.13),transparent 42%),linear-gradient(135deg,rgba(37,40,49,.78),rgba(18,20,25,.75));border-color:rgba(255,255,255,.12);backdrop-filter:blur(22px) saturate(145%);-webkit-backdrop-filter:blur(22px) saturate(145%);box-shadow:inset 0 1px rgba(255,255,255,.085),0 18px 44px rgba(0,0,0,.25)}
.decree-breadcrumbs{border-color:rgba(255,255,255,.1);background:linear-gradient(115deg,rgba(34,37,46,.76),rgba(19,21,26,.72));box-shadow:inset 0 1px rgba(255,255,255,.065),0 8px 22px rgba(0,0,0,.16);backdrop-filter:blur(16px) saturate(140%);-webkit-backdrop-filter:blur(16px) saturate(140%)}
.decree-list .decree-card,.decree-grid:not(.decree-list) .decree-card,.pub-card,.empty-state{position:relative;isolation:isolate;border-color:rgba(255,255,255,.105);background:linear-gradient(145deg,rgba(34,37,46,.76),rgba(18,20,25,.7));backdrop-filter:blur(17px) saturate(138%);-webkit-backdrop-filter:blur(17px) saturate(138%);box-shadow:inset 0 1px rgba(255,255,255,.07),0 12px 30px rgba(0,0,0,.2)}
.decree-list .decree-card:before,.decree-grid:not(.decree-list) .decree-card:before,.pub-card:before{content:"";position:absolute;z-index:-1;inset:0;border-radius:inherit;background:linear-gradient(125deg,rgba(255,255,255,.05),transparent 42%),radial-gradient(ellipse at 100% 0%,rgba(91,126,239,.06),transparent 48%);pointer-events:none}
.decree-list .decree-card:hover,.decree-grid:not(.decree-list) .decree-card:hover,.pub-card:hover{border-color:rgba(160,180,255,.34);background:linear-gradient(145deg,rgba(40,45,57,.86),rgba(24,27,34,.8));box-shadow:inset 0 1px rgba(255,255,255,.11),0 18px 40px rgba(0,0,0,.3),0 0 22px rgba(80,115,230,.07)}
.decree-list .decree-card:focus-within,.decree-grid:not(.decree-list) .decree-card:focus-within,.pub-card:focus-visible{outline:2px solid var(--accent-light);outline-offset:3px}
@media(max-width:600px){.agency-detail-page{padding:.75rem;border-radius:18px}.government-ministry-section{padding:.8rem;border-radius:16px}.government-ministry-section .decree-forum-card{backdrop-filter:blur(12px);-webkit-backdrop-filter:blur(12px)}}
.decree-breadcrumbs{display:flex;align-items:center;gap:.45rem;width:max-content;max-width:100%;margin:0 0 1rem;padding:.55rem .75rem;overflow:hidden;border:1px solid var(--border-light);border-radius:10px;background:linear-gradient(110deg,var(--bg-panel),var(--bg-card));color:var(--text-muted);font-size:.78rem;line-height:1.35;box-shadow:var(--shadow-sm)}
.decree-breadcrumbs a{display:inline-flex;align-items:center;min-width:0;color:var(--text-secondary);font-weight:650;text-decoration:none;transition:color .15s ease}
.decree-breadcrumbs a:hover{color:var(--accent-light)}
.decree-breadcrumbs .crumb-separator{flex:none;color:var(--text-muted);opacity:.55;font-size:1rem}
.decree-breadcrumbs .crumb-current{overflow:hidden;color:var(--text-main);font-weight:750;text-overflow:ellipsis;white-space:nowrap}
@media(max-width:520px){.decree-breadcrumbs{width:100%;gap:.35rem;padding:.55rem .65rem;font-size:.73rem}}
.agency-detail-page{position:relative;isolation:isolate}
.agency-page-watermark{position:fixed;z-index:-1;inset:0;display:grid;place-items:center;overflow:hidden;pointer-events:none}
.agency-page-watermark img{display:block;width:min(66vw,560px);height:min(66vw,560px);border-radius:50%;object-fit:contain;object-position:center;opacity:.055;filter:grayscale(1);mix-blend-mode:soft-light;mask-image:radial-gradient(circle,#000 50%,transparent 78%)}
@media(max-width:600px){.agency-page-watermark img{width:min(82vw,390px);height:min(82vw,390px);opacity:.045}}
.decree-list{display:grid;grid-template-columns:1fr;gap:10px}
.decree-list .decree-card{display:grid;grid-template-columns:minmax(0,1fr) auto;align-items:center;gap:0 14px;min-height:0;padding:10px 14px;border-left-width:3px;border-radius:13px}
.decree-list .decree-card-header{grid-column:1;align-items:center;gap:.7rem;min-width:0}
.decree-list .decree-card-icon{width:34px;height:34px;border-radius:9px}
.decree-list .decree-card-body{min-width:0}
.decree-list .decree-card-body h3{margin:0 0 5px;font-size:.98rem;line-height:1.25}
.decree-list .decree-card-meta{align-items:center;gap:5px}
.decree-list .doc-type-badge,.decree-list .doc-author,.decree-list .doc-date,.decree-list .class-badge{display:inline-flex;align-items:center;min-height:21px;padding:2px 7px;border:1px solid var(--border-light);border-radius:999px;background:var(--bg-surface);color:var(--text-muted);font-size:.67rem;font-weight:700;line-height:1.15}
.decree-list .doc-type-badge{border-color:rgba(91,131,245,.3);background:var(--accent-soft-2);color:var(--accent-light)}
.decree-list .doc-author{color:var(--text-main)}
.decree-list .doc-date{font-variant-numeric:tabular-nums}
.decree-list .decree-card-preview{grid-column:1;margin:5px 0 0 44px;color:var(--text-muted);font-size:.76rem;line-height:1.4;display:-webkit-box;-webkit-box-orient:vertical;-webkit-line-clamp:2;line-clamp:2;overflow:hidden}
.decree-list .decree-card-footer{grid-column:2;grid-row:1/3;align-self:center;justify-content:flex-end;min-width:max-content;margin:0;padding:0;border:0}
.decree-list .decree-card-footer>div:first-child{display:flex;gap:6px}
.decree-list .decree-actions{position:relative;z-index:2}
.decree-list .decree-card{position:relative;cursor:pointer}
.decree-list .decree-card-body h3{position:static}
.decree-list .decree-card-body h3 a{position:static;color:inherit;text-decoration:none}
.decree-list .decree-card-body h3 a::after{content:"";position:absolute;inset:0;z-index:1}
.decree-list .decree-card-body h3 a:hover{color:var(--accent-light)}
.decree-list .decree-card{box-shadow:inset 0 1px rgba(255,255,255,.065),0 8px 22px rgba(0,0,0,.16);transition:transform .18s ease,border-color .18s ease,background .18s ease,box-shadow .18s ease}
.decree-list .decree-card:hover{transform:translateY(-2px);box-shadow:inset 0 1px rgba(255,255,255,.1),0 14px 28px rgba(0,0,0,.25),0 0 18px rgba(78,116,232,.06)}

@media (max-width:768px){
    .agency-hero{ flex-direction:column; text-align:center; }
    .agency-hero-info h1{ font-size:1.5rem; justify-content:center; }
    .decree-grid{ grid-template-columns:1fr; }
    .decree-list .decree-card{grid-template-columns:minmax(0,1fr);gap:7px;padding:10px 11px}
    .decree-list .decree-card-footer{grid-column:1;grid-row:auto;justify-content:space-between;min-width:0;padding-top:7px;border-top:1px solid var(--border-light)}
    .decree-list .decree-card-preview{margin:4px 0 0 42px;font-size:.73rem}
}
</style>

<main class="container agency-detail-page">
    <div class="agency-page-watermark" aria-hidden="true"><img src="<?= htmlspecialchars($currentSeal, ENT_QUOTES, 'UTF-8') ?>" alt=""></div>
    <nav class="decree-breadcrumbs" aria-label="Навігаційний шлях">
        <a href="index.php">Головна</a><span class="crumb-separator" aria-hidden="true">›</span><a href="decrees.php">Розділи</a><span class="crumb-separator" aria-hidden="true">›</span><?php if ($ministrySlug !== ''): ?><a href="decree_agency.php?slug=government">Постанови Government</a><span class="crumb-separator" aria-hidden="true">›</span><?php endif; ?><span class="crumb-current" aria-current="page"><?= htmlspecialchars($pageAgencyTitle) ?></span>
    </nav>

    <div class="agency-hero">
        <div class="agency-hero-logo">
            <img src="<?= htmlspecialchars($currentSeal) ?>" alt="<?= htmlspecialchars($pageAgencyTitle) ?>">
        </div>
        <div class="agency-hero-info">
            <h1>
                <img class="agency-title-seal" src="<?= htmlspecialchars($currentSeal, ENT_QUOTES, 'UTF-8') ?>" alt="" aria-hidden="true">
                <?= htmlspecialchars($pageAgencyTitle) ?>
            </h1>
            <p><?= htmlspecialchars($pageAgencyDescription) ?></p>
        </div>
        <?php if ($canPost): ?>
            <a href="decree_create.php?slug=<?= urlencode($slug) ?><?= $ministrySlug !== '' ? '&amp;ministry=' . urlencode($ministrySlug) : '' ?>" class="btn-create" style="align-self:flex-start;">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
                Новий документ
            </a>
        <?php endif; ?>
    </div>

    <?php if ($slug === 'government' && $ministrySlug === ''): ?>
        <section class="government-ministry-section" aria-labelledby="government-ministry-title" style="margin:0 0 28px">
            <div class="section-head" style="margin-top:0"><h2 id="government-ministry-title">Міністерства та підрозділи</h2><span class="count-badge"><?= count($ministries) ?> підрозділів</span></div>
            <div class="decree-forum-grid">
                <?php foreach ($ministries as $ministryKey => $ministry): $ministryMeta = agency_meta($ministryKey); $ministryHref = 'decree_agency.php?slug=government&amp;ministry=' . urlencode($ministryKey); ?>
                    <a href="<?= $ministryHref ?>" class="decree-forum-card" style="border-left-color:var(--accent-primary)">
                        <img class="ministry-watermark" src="<?= htmlspecialchars($ministryMeta['seal'], ENT_QUOTES, 'UTF-8') ?>" alt="" aria-hidden="true" loading="lazy">
                        <div class="forum-head"><div class="forum-icon"><img src="<?= htmlspecialchars($ministryMeta['seal'], ENT_QUOTES, 'UTF-8') ?>" alt="Логотип <?= htmlspecialchars($ministry['title'], ENT_QUOTES, 'UTF-8') ?>" loading="lazy"></div><h3><?= htmlspecialchars($ministry['title']) ?></h3></div>
                        <p><?= htmlspecialchars($ministry['description']) ?></p>
                        <div class="decree-forum-meta"><span><?= (int)($ministryCounts[$ministryKey] ?? 0) ?> документів</span><span>Відкрити розділ →</span></div>
                    </a>
                <?php endforeach; ?>
            </div>
        </section>
    <?php elseif ($ministrySlug !== ''): ?>
        <a class="btn-cancel" href="decree_agency.php?slug=government" style="display:inline-flex;margin:0 0 16px;text-decoration:none">← Усі міністерства</a>
    <?php endif; ?>

    <div class="section-head decree-list-heading">
        <h2>
            <svg viewBox="0 0 24 24" fill="none" stroke="#60a5fa" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6M8 13h8M8 17h5"/></svg>
            Документи <span class="count-badge"><?= count($decrees) ?></span>
        </h2>
    </div>
    <?php if (empty($decrees)): ?>
        <div class="empty-state"><h3>Документів поки немає</h3></div>
    <?php else: ?>
        <div class="decree-grid decree-list"><?php foreach ($decrees as $d) renderDecreeCard($d, $canPost, $canDelete, $d['classification']); ?></div>
    <?php endif; ?>
    <div class="section-head">
        <h2>
            <svg viewBox="0 0 24 24" fill="none" stroke="#60a5fa" stroke-linecap="round" stroke-linejoin="round"><path d="M20 2H4c-1.1 0-2 .9-2 2v18l4-4h14c1.1 0 2-.9 2-2V4c0-1.1-.9-2-2-2z"/></svg>
            Публікації відділу
        </h2>
        <a href="index.php?agency=<?= urlencode($slug) ?>" class="btn-cancel" style="text-decoration:none;">Дивитись усі →</a>
    </div>
    <?php if (empty($publications)): ?>
        <div class="empty-state"><p>Немає публікацій.</p></div>
    <?php else: ?>
        <div class="pub-grid">
            <?php foreach ($publications as $p):
                $badgeClass = 'badge'; $badgeText = 'Новина';
                if ($p['type'] === 'document') { $badgeClass = 'badge doc'; $badgeText = 'Документ'; }
                elseif ($p['type'] === 'video') { $badgeClass = 'badge vid'; $badgeText = 'Відео'; }
            ?>
            <a href="view.php?id=<?= (int)$p['id'] ?>" class="pub-card">
                <div class="pub-card-top">
                    <span class="<?= $badgeClass ?>"><?= $badgeText ?></span>
                    <?php if (!empty($p['is_pinned'])): ?>
                        <svg viewBox="0 0 24 24" fill="none" stroke="var(--gold-primary)" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="width:14px; height:14px; margin-left: auto;"><path d="M19 21l-7-5-7 5V5a2 2 0 0 1 2-2h10a2 2 0 0 1 2 2z"/></svg>
                    <?php endif; ?>
                </div>
                <h3><?= htmlspecialchars($p['title']) ?></h3>
                <p><?= htmlspecialchars(mb_strimwidth($p['description'] ?? $p['content'], 0, 120, '…')) ?></p>
                <div class="pub-card-foot">
                    <span><?= htmlspecialchars($p['username']) ?></span>
                    <span><?= date('d.m.Y', strtotime($p['created_at'])) ?></span>
                </div>
            </a>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</main>

<div class="modal" id="deleteDecreeModal">
    <div class="modal-content" style="max-width:420px;">
        <div class="modal-header"><h2>Видалити документ?</h2><button class="modal-close" onclick="closeModal('deleteDecreeModal')">×</button></div>
        <form method="post">
            <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
            <input type="hidden" name="action" value="delete_decree">
            <input type="hidden" name="id" id="deleteDecreeId">
            <p>Ви впевнені, що хочете видалити <strong id="deleteDecreeTitle"></strong>?</p>
            <div class="modal-actions">
                <button type="button" class="btn-cancel" onclick="closeModal('deleteDecreeModal')">Скасувати</button>
                <button type="submit" class="btn-danger">Видалити</button>
            </div>
        </form>
    </div>
</div>

<script>
function openModal(id){ document.getElementById(id).classList.add('active'); document.body.style.overflow='hidden'; }
function closeModal(id){ document.getElementById(id).classList.remove('active'); document.body.style.overflow=''; }
document.getElementById('deleteDecreeModal')?.addEventListener('click', function(e){ if(e.target===this) closeModal('deleteDecreeModal'); });
function openDeleteDecree(id,title){ document.getElementById('deleteDecreeId').value=id; document.getElementById('deleteDecreeTitle').textContent='«'+title+'»'; openModal('deleteDecreeModal'); }
</script>

<?php require 'includes/footer.php'; ?>
</body>
</html>
