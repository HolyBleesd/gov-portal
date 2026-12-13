<?php
require 'db.php';

if (!isset($_GET['id'])) { header("Location: index.php"); exit; }
$uid = (int)$_GET['id'];

$portalEmailSelect = !empty($portalEmailSchemaReady) ? 'portal_email' : 'NULL AS portal_email';
$stmt = $pdo->prepare("SELECT id, username, role, role_id, bio, avatar_color, avatar, created_at, $portalEmailSelect FROM users WHERE id = ?");
$stmt->execute([$uid]);
$user = $stmt->fetch();
if (!$user) { die("Користувача не знайдено."); }

$initials = mb_strtoupper(mb_substr($user['username'], 0, 2, 'UTF-8'));
$color = $user['avatar_color'] ?: '#' . substr(md5($user['username']), 0, 6);

$roleName = null;
if ($user['role_id']) {
    $rStmt = $pdo->prepare("SELECT name FROM roles WHERE id = ?");
    $rStmt->execute([$user['role_id']]);
    $roleName = $rStmt->fetchColumn();
}

$stats = ['news' => 0, 'petitions' => 0];
try {
    $s1 = $pdo->prepare("SELECT COUNT(*) FROM news WHERE author_id = ?");
    $s1->execute([$uid]); $stats['news'] = (int)$s1->fetchColumn();
    $s2 = $pdo->prepare("SELECT COUNT(*) FROM petitions WHERE user_id = ?");
    $s2->execute([$uid]); $stats['petitions'] = (int)$s2->fetchColumn();
} catch (PDOException $e) {}

$isGov = ($user['role'] === 'governor');

$lastNews = [];
if ($isGov) {
    $ln = $pdo->prepare("SELECT id, title, type, created_at FROM news WHERE author_id = ? ORDER BY created_at DESC LIMIT 5");
    $ln->execute([$uid]);
    $lastNews = $ln->fetchAll();
}

$pageTitle = $user['username'];
$active = 'home';
require 'includes/header.php';
?>

<style>
    .profile-wrapper { max-width: 900px; margin: 0 auto; display: flex; flex-direction: column; gap: 1.5rem; }
    .profile-header-card { position: relative; background: var(--bg-card); border: 1px solid var(--border-light); border-radius: var(--r-lg); padding: 3rem 2rem 2rem; display: flex; flex-direction: column; align-items: center; text-align: center; box-shadow: var(--shadow-md); overflow: hidden; }
    .profile-header-card::before { content: ''; position: absolute; top: 0; left: 0; right: 0; height: 6px; background: linear-gradient(90deg, var(--navy), var(--brass), var(--navy)); }
    .profile-avatar-large { width: 110px; height: 110px; background: var(--bg-surface); border: 3px solid var(--navy); border-radius: 50%; display: flex; align-items: center; justify-content: center; margin-bottom: 1rem; position: relative; z-index: 1; box-shadow: 0 0 20px rgba(15, 30, 61, 0.4); overflow: hidden; }
    .profile-avatar-large img { width: 100%; height: 100%; object-fit: cover; }
    .profile-avatar-large span { font-family: var(--font-heading); font-size: 2.5rem; font-weight: 800; }
    @media (prefers-color-scheme: dark) { .profile-avatar-large { border-color: var(--brass); box-shadow: 0 0 20px rgba(201, 150, 43, 0.3); } }
    .profile-header-card h2 { font-size: 2rem; margin-bottom: 0.5rem; color: var(--text-main); }
    .role-badge { display: inline-flex; align-items: center; gap: 0.4rem; padding: 0.4rem 1rem; border-radius: 50px; font-size: 0.85rem; font-weight: 600; text-transform: uppercase; letter-spacing: 0.5px; }
    .role-gov { background: var(--gold-soft); color: var(--gold-primary); border: 1px solid var(--gold-line); }
    .role-citizen { background: var(--accent-soft-2); color: var(--accent-light); border: 1px solid var(--accent-soft-2); }
    .profile-portal-email { display:inline-flex; align-items:center; gap:.45rem; margin-top:.8rem; padding:.45rem .8rem; border:1px solid var(--border-light); border-radius:999px; background:var(--bg-surface); color:var(--text-secondary); font-size:.88rem; }
    .profile-stats { display: flex; gap: 2rem; margin-top: 1.5rem; background: var(--bg-surface); padding: 1rem 2rem; border-radius: var(--r-md); border: 1px solid var(--border-light); }
    .profile-stats .stat { display: flex; flex-direction: column; align-items: center; }
    .profile-stats .stat strong { font-family: var(--font-heading); font-size: 1.4rem; color: var(--text-main); }
    .profile-stats .stat span { font-size: 0.75rem; color: var(--text-muted); text-transform: uppercase; letter-spacing: 0.5px; }
    .profile-section-card { background: var(--bg-card); border: 1px solid var(--border-light); border-radius: var(--r-md); padding: 1.5rem; }
    .profile-section-card h3 { display: flex; align-items: center; gap: 0.6rem; font-size: 1.1rem; margin-bottom: 1rem; color: var(--text-main); }
</style>

<main class="container">
    <div class="profile-wrapper">
        <div class="profile-header-card">
            <div class="profile-avatar-large" style="background:<?= htmlspecialchars($color) ?>20;border-color:<?= htmlspecialchars($color) ?>;box-shadow:0 0 30px <?= htmlspecialchars($color) ?>55;">
                <?php if (!empty($user['avatar'])): ?>
                    <img src="<?= htmlspecialchars($user['avatar']) ?>" alt="Аватар">
                <?php else: ?>
                    <span style="color:<?= htmlspecialchars($color) ?>;"><?= htmlspecialchars($initials) ?></span>
                <?php endif; ?>
            </div>

            <h2><?= htmlspecialchars($user['username']) ?></h2>

            <div style="display:flex; gap:0.5rem; flex-wrap:wrap; justify-content:center;">
                <span class="role-badge <?= $isGov ? 'role-gov' : 'role-citizen' ?>">
                    <svg class="svg-icon" viewBox="0 0 24 24"><?= $isGov ? '<path d="M5 16L3 5l5.5 5L12 4l3.5 6L21 5l-2 11H5z"/>' : '<path d="M12 12c2.21 0 4-1.79 4-4s-1.79-4-4-4-4 1.79-4 4 1.79 4 4 4z"/>' ?></svg>
                    <?= $isGov ? 'Губернатор' : 'Громадянин' ?>
                </span>
                <?php if ($roleName): ?>
                    <span class="role-badge" style="background:var(--bg-surface); color:var(--text-main); border:1px solid var(--border-light);">
                        <svg class="svg-icon" viewBox="0 0 24 24"><path d="M12 1L3 5v6c0 5.55 3.84 10.74 9 12 5.16-1.26 9-6.45 9-12V5l-9-4z"/></svg>
                        <?= htmlspecialchars($roleName) ?>
                    </span>
                <?php endif; ?>
            </div>

            <?php if (!empty($user['portal_email'])): ?>
                <div class="profile-portal-email"><span aria-hidden="true">✉</span> <?= htmlspecialchars($user['portal_email']) ?></div>
            <?php endif; ?>

            <?php if (!empty($user['bio'])): ?>
                <p style="margin-top:1rem; color:var(--text-secondary); max-width: 500px; line-height: 1.6;"><?= nl2br(htmlspecialchars($user['bio'])) ?></p>
            <?php endif; ?>

            <div class="profile-stats">
                <div class="stat"><strong><?= $stats['news'] ?></strong><span>публікацій</span></div>
                <div class="stat" style="border-left: 1px solid var(--border-light); padding-left: 2rem;"><strong><?= $stats['petitions'] ?></strong><span>звернень</span></div>
                <div class="stat" style="border-left: 1px solid var(--border-light); padding-left: 2rem;"><strong><?= date('d.m.Y', strtotime($user['created_at'] ?: 'now')) ?></strong><span>з нами</span></div>
            </div>
        </div>

        <?php if ($lastNews): ?>
            <div class="profile-section-card">
                <h3><svg class="svg-icon" viewBox="0 0 24 24"><path d="M20 2H4c-1.1 0-2 .9-2 2v18l4-4h14c1.1 0 2-.9 2-2V4c0-1.1-.9-2-2-2z"/></svg>Останні публікації</h3>
                <?php foreach ($lastNews as $n): ?>
                    <a href="view.php?id=<?= (int)$n['id'] ?>" class="law-item" style="margin-bottom:.6rem; display:flex; gap:.8rem; padding:1rem; background:var(--bg-card); border:1px solid var(--border-light); border-radius:var(--r-sm); text-decoration:none; color:inherit;">
                        <svg class="svg-icon law-icon" viewBox="0 0 24 24" style="color:var(--accent-light);"><path d="M14 2H6c-1.1 0-1.99.9-1.99 2L4 20c0 1.1.89 2 1.99 2H18c1.1 0 2-.9 2-2V8l-6-6z"/></svg>
                        <div>
                            <h3 style="font-size:1.05rem; margin:0 0 .2rem; color:var(--text-main);"><?= htmlspecialchars($n['title']) ?></h3>
                            <span style="font-size:.8rem; color:var(--text-muted);"><?= date('d.m.Y', strtotime($n['created_at'])) ?></span>
                        </div>
                    </a>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</main>

<?php require 'includes/footer.php'; ?>
</body>
</html>
