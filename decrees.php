<?php
require 'db.php';

$agencies = $pdo->query("
    SELECT a.*, (SELECT COUNT(*) FROM decrees d WHERE d.agency_slug = a.slug) AS cnt
    FROM decree_agencies a
    WHERE a.is_active = 1
    ORDER BY a.sort_order ASC
")->fetchAll();
if (!array_filter($agencies, static fn($agency) => ($agency['slug'] ?? '') === 'san_guard')) {
    $agencies[] = ['slug' => 'san_guard', 'title' => 'San Andreas National Guard', 'description' => 'Офіційні постанови, накази та службові документи Національної гвардії.', 'cnt' => 0];
}

$pageTitle = 'Постанови';
$active = 'decrees';
require 'includes/header.php';

function agencyAccent(string $slug): string {
    return match($slug) {
        'government'  => 'accent-gov',
        'court','court_orders','precedents' => 'accent-court',
        'prosecutor'  => 'accent-pros',
        'fib'         => 'accent-fib',
        'ems'         => 'accent-ems',
        default       => '',
    };
}
?>
<style>
    .decree-forum-grid { display:grid; grid-template-columns:repeat(auto-fill, minmax(min(100%,320px), 1fr)); gap:1.1rem; }
    .decree-directory-page{position:relative;isolation:isolate;overflow:hidden;padding:clamp(1rem,2.6vw,2rem);border:1px solid rgba(255,255,255,.1);border-radius:24px;background:radial-gradient(ellipse at 8% 0%,rgba(89,125,236,.13),transparent 38%),linear-gradient(145deg,rgba(27,30,38,.78),rgba(13,14,18,.82));backdrop-filter:blur(24px) saturate(145%);-webkit-backdrop-filter:blur(24px) saturate(145%);box-shadow:inset 0 1px rgba(255,255,255,.09),0 24px 70px rgba(0,0,0,.28)}
    .decree-directory-page:before{content:"";position:absolute;z-index:-1;inset:0;background:linear-gradient(125deg,rgba(255,255,255,.045),transparent 24% 72%,rgba(83,122,238,.035));pointer-events:none}
    .decree-directory-page .page-header{position:relative;margin:0 0 1.35rem;padding:1.1rem 1.2rem;border:1px solid rgba(255,255,255,.085);border-radius:16px;background:linear-gradient(115deg,rgba(255,255,255,.055),rgba(255,255,255,.018));box-shadow:inset 0 1px rgba(255,255,255,.07)}
    .decree-directory-page .page-header h1{margin-top:0}
    .decree-forum-card {
        display:flex; flex-direction:column; gap:1rem;
        padding:1.45rem; background:linear-gradient(145deg,rgba(34,37,46,.72),rgba(22,24,30,.66)); color:inherit;
        border:1px solid rgba(255,255,255,.11); border-left:4px solid var(--accent-primary);
        border-radius:18px; text-decoration:none;
        transition:transform .24s cubic-bezier(.2,.8,.2,1),border-color .2s ease,background .2s ease,box-shadow .24s ease;
        box-shadow:inset 0 1px rgba(255,255,255,.075),0 12px 30px rgba(0,0,0,.2); position:relative; isolation:isolate; overflow:hidden;
        backdrop-filter:blur(18px) saturate(135%);-webkit-backdrop-filter:blur(18px) saturate(135%);
    }
    .decree-forum-card:before{content:"";position:absolute;z-index:0;inset:0;background:linear-gradient(125deg,rgba(255,255,255,.065),transparent 38%),radial-gradient(ellipse at 100% 0%,rgba(93,126,235,.08),transparent 42%);pointer-events:none}
    .decree-forum-card:after{content:"";position:absolute;z-index:1;top:0;left:1.2rem;right:1.2rem;height:1px;background:linear-gradient(90deg,transparent,rgba(255,255,255,.24),transparent);pointer-events:none}
    .decree-forum-card>*:not(.agency-card-watermark){position:relative;z-index:2}
    .decree-forum-card:hover {
        text-decoration:none; border-color:rgba(160,180,255,.34);
        background:linear-gradient(145deg,rgba(40,45,57,.83),rgba(24,27,34,.78));
        box-shadow:inset 0 1px rgba(255,255,255,.12),0 20px 44px rgba(0,0,0,.32),0 0 24px rgba(80,115,230,.08); transform:translateY(-3px);
    }
    .decree-forum-card:focus-visible{outline:2px solid var(--accent-light);outline-offset:3px}
    .forum-head { display:flex; align-items:center; gap:1rem; z-index: 2; }
    .forum-icon {
        width:54px; height:54px; border-radius:12px; flex-shrink:0;
        display:flex; align-items:center; justify-content:center;
        background:var(--navy); color:var(--brass);
        box-shadow: 0 4px 10px rgba(0,0,0,0.2);
    }
    .forum-icon svg.nav-icon { width:26px; height:26px; stroke-width:1.75; }
    .decree-forum-card .forum-icon { width:56px; height:56px; padding:6px; border-radius:50%; background:radial-gradient(circle at 35% 25%,#fff,#edf0f5 68%,#dce1e9); border:1px solid rgba(255,255,255,.72); box-shadow:0 0 0 4px rgba(255,255,255,.035),0 6px 16px rgba(0,0,0,.3),inset 0 1px 2px rgba(255,255,255,.9); }
    .decree-forum-card .forum-icon img { display:block; width:100%; height:100%; object-fit:contain; object-position:center; border-radius:50%; }
    .agency-card-watermark { position:absolute; z-index:0; right:-18px; top:50%; width:200px; height:200px; object-fit:contain; object-position:center; border-radius:50%; clip-path:circle(49%); transform:translateY(-50%); opacity:.085; filter:grayscale(1); mix-blend-mode:soft-light; pointer-events:none; mask-image:radial-gradient(circle,#000 50%,transparent 78%); }
    .decree-forum-card:hover .agency-card-watermark { opacity:.11; transform:translateY(-50%) scale(1.04); transition:opacity .25s ease,transform .35s ease; }
    .decree-forum-card h3 { margin:0; font-family:var(--font-heading); font-size:1.25rem; color: var(--text-main); }
    .decree-forum-card p { margin:0; font-size:.9rem; color:var(--text-muted); line-height:1.6; z-index: 2; }
    .decree-forum-meta {
        display:flex; align-items:center; gap:1rem; font-size:.85rem; color:var(--text-muted);
        margin-top:auto; padding-top:1rem; border-top:1px solid var(--border-light);
        flex-wrap:wrap; z-index: 2;
    }
    .decree-forum-meta .badge-post {
        color:var(--success-primary); display:inline-flex; align-items:center; gap:.3rem;
        font-weight:600; background: var(--success-soft); padding: 0.2rem 0.6rem; border-radius: 50px;
    }
    .decree-forum-meta .badge-post svg { width:1rem; height:1rem; }
    .accent-gov   { border-left-color: var(--gold-fill); }
    .accent-court { border-left-color: #7C3AED; }
    .accent-pros  { border-left-color: var(--danger-primary); }
    .accent-fib   { border-left-color: #0EA5E9; }
    .accent-ems   { border-left-color: var(--success-primary); }
    .accent-law   { border-left-color: #8b5cf6; }
    @media(max-width:700px){.decree-directory-page{padding:.8rem;border-radius:18px}.decree-directory-page .page-header{padding:.9rem;border-radius:13px}.decree-forum-grid{gap:.8rem}.decree-forum-card{padding:1.1rem;border-radius:15px}}
    @media(prefers-reduced-motion:reduce){.decree-forum-card,.decree-forum-card:hover{transition:none;transform:none}}
</style>

<main class="container decree-directory-page">
    <div class="page-header">
        <h1>
            <svg class="nav-icon" viewBox="0 0 24 24" style="width:2.4rem;height:2.4rem;padding:0.5rem;border-radius:var(--r-md);background:var(--accent-soft-2);color:var(--accent-primary);" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
                <path d="M8 3h10a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H8"/>
                <path d="M8 21H6a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h2"/>
                <path d="M12 7h6M12 11h6M12 15h6"/>
            </svg>
            Постанови та документи
        </h1>
        <p class="page-desc">Офіційні постанови, накази та рішення державних органів штату.</p>
    </div>

    <div class="decree-forum-grid">
        <?php foreach ($agencies as $a):
            // Prosecutorial acts are part of the Ministry of Justice registry.
            if (in_array($a['slug'], ['court_orders', 'precedents', 'usss', 'prosecutor'], true)) continue;
            $cls = agencyAccent($a['slug']);
            $canPost = canPostDecree($pdo, $a['slug']);
            $meta = agency_meta($a['slug']);
            $cardTitle = $a['slug'] === 'court' ? 'Судові рішення та постанови' : $a['title'];
        ?>
            <a href="decree_agency.php?slug=<?= urlencode($a['slug']) ?>" class="decree-forum-card <?= $cls ?>">
                <img class="agency-card-watermark" src="<?= htmlspecialchars($meta['seal'], ENT_QUOTES, 'UTF-8') ?>" alt="" aria-hidden="true" loading="lazy">
                <div class="forum-head">
                    <div class="forum-icon">
                        <img src="<?= htmlspecialchars($meta['seal'], ENT_QUOTES, 'UTF-8') ?>" alt="Логотип <?= htmlspecialchars($a['title'], ENT_QUOTES, 'UTF-8') ?>" loading="lazy">
                    </div>
                    <h3><?= htmlspecialchars($cardTitle) ?></h3>
                </div>
                <p><?= htmlspecialchars($a['slug'] === 'court' ? 'Офіційні судові рішення та постанови суду.' : ($a['description'] ?? '')) ?></p>
                <div class="decree-forum-meta">
                    <span><?= (int)$a['cnt'] ?> документів</span>
                    <?php if ($canPost): ?>
                        <span class="badge-post">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M9 16.17L4.83 12l-1.42 1.41L9 19 21 7l-1.41-1.41z"/></svg>
                            Можна публікувати
                        </span>
                    <?php endif; ?>
                </div>
            </a>
        <?php endforeach; ?>
    </div>
</main>

<?php require 'includes/footer.php'; ?>
</body>
</html>
