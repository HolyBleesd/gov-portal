<?php
if (!isset($pdo)) require_once 'db.php';

$currentPage = basename($_SERVER['PHP_SELF']);
$isGov = isGovernor();
$canViewCases = canViewCases();
$canJudgeCases = isCourtJudge();

// Агенції, до яких належить користувач — через canPostDecree
$allAgencySlugs = ['government','gov_ministry_justice','court','fib','lspd','lscsd','ems','usss','san_guard'];
$userAgencies = [];
if (isLoggedIn()) {
    foreach ($allAgencySlugs as $ag) {
        if (canPostDecree($pdo, $ag)) $userAgencies[] = $ag;
    }
    if (canPostDecree($pdo, 'prosecutor') && !in_array('gov_ministry_justice', $userAgencies, true)) $userAgencies[] = 'gov_ministry_justice';
}
?>

<aside class="faction-sidebar">
    <div class="faction-nav-title">Навігація</div>
    <nav class="faction-nav">

        <!-- Головна — house -->
        <a href="index.php" class="faction-nav-item <?= $currentPage === 'index.php' ? 'active' : '' ?>">
            <svg class="nav-icon" viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
                <path d="M3 10.5 12 3l9 7.5"/>
                <path d="M5 9.5V21h14V9.5"/>
                <path d="M9 21v-6h6v6"/>
            </svg>
            Головна
        </a>

        <!-- Агенції користувача -->
        <?php foreach ($userAgencies as $ag):
            $meta = agency_meta($ag);
            $agencyHref = $ag === 'gov_ministry_justice' ? 'decree_agency.php?slug=government&amp;ministry=gov_ministry_justice' : 'decree_agency.php?slug=' . urlencode($ag);
        ?>
            <a href="<?= $agencyHref ?>" class="faction-nav-item <?= (isset($_GET['slug'], $_GET['ministry']) && $_GET['slug'] === 'government' && $_GET['ministry'] === $ag) || (isset($_GET['slug']) && $_GET['slug'] === $ag) ? 'active' : '' ?>">
                <span class="faction-nav-icon">
                    <?= agency_icon_svg($meta['icon'], 18) ?>
                </span>
                <?= htmlspecialchars($meta['title']) ?>
            </a>
        <?php endforeach; ?>

        <div class="faction-nav-title" style="margin-top: 1.5rem;">Розслідування</div>

        <?php if ($canViewCases): ?>
            <!-- Справи — folder-search -->
            <a href="cases.php" class="faction-nav-item <?= $currentPage === 'cases.php' ? 'active' : '' ?>">
                <svg class="nav-icon" viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M10.7 20H4a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h3.93a2 2 0 0 1 1.66.9l.82 1.2a2 2 0 0 0 1.66.9H20a2 2 0 0 1 2 2v4"/>
                    <circle cx="18" cy="18" r="3"/>
                    <path d="m22 22-1.9-1.9"/>
                </svg>
                Кримінальні справи
            </a>
        <?php endif; ?>

        <?php if ($canJudgeCases): ?>
            <!-- Суд — scale -->
            <a href="court_cases.php" class="faction-nav-item <?= $currentPage === 'court_cases.php' ? 'active' : '' ?>">
                <svg class="nav-icon" viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
                    <path d="m16 16 3-8 3 8c-.87.65-1.92 1-3 1s-2.13-.35-3-1Z"/>
                    <path d="m2 16 3-8 3 8c-.87.65-1.92 1-3 1s-2.13-.35-3-1Z"/>
                    <path d="M7 21h10"/>
                    <path d="M12 3v18"/>
                    <path d="M3 7h2c2 0 5-1 7-2 2 1 5 2 7 2h2"/>
                </svg>
                Справи до суду
            </a>
        <?php endif; ?>

        <div class="faction-nav-title" style="margin-top: 1.5rem;">Загальне</div>

        <!-- Закони — book-open-text -->
        <a href="laws.php" class="faction-nav-item <?= $currentPage === 'laws.php' ? 'active' : '' ?>">
            <svg class="nav-icon" viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
                <path d="M12 7v14"/>
                <path d="M3 18a1 1 0 0 1-1-1V4a1 1 0 0 1 1-1h5a4 4 0 0 1 4 4 4 4 0 0 1 4-4h5a1 1 0 0 1 1 1v13a1 1 0 0 1-1 1h-6a3 3 0 0 0-3 3 3 3 0 0 0-3-3z"/>
                <path d="M6 8h3M6 12h3M15 8h3M15 12h3"/>
            </svg>
            Закони
        </a>

        <!-- Звернення — badge-question-mark -->
        <a href="petitions.php" class="faction-nav-item <?= $currentPage === 'petitions.php' ? 'active' : '' ?>">
            <svg class="nav-icon" viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
                <path d="M3.85 8.62a4 4 0 0 1 4.78-4.77 4 4 0 0 1 6.74 0 4 4 0 0 1 4.78 4.78 4 4 0 0 1 0 6.74 4 4 0 0 1-4.77 4.78 4 4 0 0 1-6.75 0 4 4 0 0 1-4.78-4.77 4 4 0 0 1 0-6.76Z"/>
                <path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3"/>
                <line x1="12" y1="17" x2="12.01" y2="17"/>
            </svg>
            Звернення
        </a>

        <?php if ($isGov): ?>
            <!-- Адмін-панель — layout-dashboard -->
            <a href="admin.php" class="faction-nav-item <?= $currentPage === 'admin.php' ? 'active' : '' ?>">
                <svg class="nav-icon" viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
                    <rect x="3" y="3" width="7" height="9" rx="1"/>
                    <rect x="14" y="3" width="7" height="5" rx="1"/>
                    <rect x="14" y="12" width="7" height="9" rx="1"/>
                    <rect x="3" y="16" width="7" height="5" rx="1"/>
                </svg>
                Адмін-панель
            </a>
        <?php endif; ?>
    </nav>
</aside>

<style>
.faction-sidebar {
    width: 260px; flex-shrink: 0;
    background: var(--bg-card);
    border: 1px solid var(--border-light);
    border-radius: var(--r-md);
    padding: 1.5rem;
    align-self: flex-start;
    position: sticky;
    top: 100px;
}
.faction-nav-title {
    font-size: 0.75rem;
    text-transform: uppercase;
    letter-spacing: 0.05em;
    color: var(--text-muted);
    font-weight: 700;
    margin-bottom: 0.8rem;
    padding-left: 0.8rem;
}
.faction-nav { display: flex; flex-direction: column; gap: 0.2rem; }
.faction-nav-item {
    display: flex; align-items: center; gap: 0.8rem;
    padding: 0.7rem 0.8rem;
    border-radius: var(--r-sm);
    color: var(--text-secondary);
    text-decoration: none;
    font-size: 0.9rem; font-weight: 500;
    transition: all 0.2s;
}
.faction-nav-item svg.nav-icon {
    width: 18px; height: 18px;
    stroke: var(--text-muted);
    stroke-width: 1.75;
    stroke-linecap: round;
    stroke-linejoin: round;
    fill: none;
    flex-shrink: 0;
    transition: stroke 0.2s;
}
.faction-nav-item .faction-nav-icon {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 18px; height: 18px;
    color: var(--text-muted);
    transition: color 0.2s;
}
.faction-nav-item .faction-nav-icon svg.nav-icon {
    width: 18px; height: 18px;
    stroke: currentColor;
}
.faction-nav-item:hover {
    background: var(--bg-surface);
    color: var(--text-main);
    text-decoration: none;
}
.faction-nav-item:hover svg.nav-icon,
.faction-nav-item:hover .faction-nav-icon { color: var(--text-main); stroke: currentColor; }
.faction-nav-item.active {
    background: var(--accent-soft-2);
    color: var(--accent-light);
    font-weight: 600;
}
.faction-nav-item.active svg.nav-icon,
.faction-nav-item.active .faction-nav-icon { color: var(--accent-light); stroke: currentColor; }

@media (max-width: 992px) {
    .faction-sidebar { display: none; }
}
</style>
