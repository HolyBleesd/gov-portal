<?php
require 'db.php';

/* ====== ФІЛЬТРИ ====== */
$filterDept = trim($_GET['dept'] ?? '');
$filterRole = trim($_GET['role'] ?? '');
$searchQ    = trim($_GET['q'] ?? '');

/* ====== СПИСОК ОФІЦІЙНИХ ОСІБ ====== */
$sql = "
    SELECT u.id, u.username, u.avatar, u.role, u.role_id, u.created_at,
           om.department, om.position, om.phone, om.office_hours, om.appointed_at,
           r.name AS role_name
    FROM users u
    LEFT JOIN officials_meta om ON om.user_id = u.id
    LEFT JOIN roles r ON r.id = u.role_id
    WHERE u.is_banned = 0
      AND (u.role = 'governor' OR om.user_id IS NOT NULL OR u.role_id IS NOT NULL)
";
$params = [];

if ($filterDept !== '') {
    $sql .= " AND om.department = ?";
    $params[] = $filterDept;
}
if ($filterRole !== '') {
    $sql .= " AND r.name = ?";
    $params[] = $filterRole;
}
if ($searchQ !== '') {
    $sql .= " AND (u.username LIKE ? OR om.position LIKE ?)";
    $params[] = '%' . $searchQ . '%';
    $params[] = '%' . $searchQ . '%';
}
$sql .= " ORDER BY (u.role = 'governor') DESC, om.appointed_at DESC, u.username ASC";

try {
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $officials = $stmt->fetchAll();
} catch (PDOException $e) {
    $officials = [];
}

/* ====== СПИСОК ВІДДІЛІВ ДЛЯ ФІЛЬТРА ====== */
$departments = [];
try {
    $dStmt = $pdo->query("SELECT DISTINCT department FROM officials_meta WHERE department IS NOT NULL AND department != '' ORDER BY department");
    $departments = array_column($dStmt->fetchAll(), 'department');
} catch (PDOException $e) {}

$rolesList = [];
try {
    $rStmt = $pdo->query("SELECT name FROM roles WHERE name != 'Громадянин' ORDER BY name");
    $rolesList = array_column($rStmt->fetchAll(), 'name');
} catch (PDOException $e) {}

$pageTitle = 'Офіційні особи';
$active = 'officials';
require 'includes/header.php';
?>

<style>
    .off-page { max-width: 1100px; margin: 2.5rem auto; padding: 0 1.5rem; }
    .off-head { margin-bottom: 2rem; }
    .off-head h1 { display: flex; align-items: center; gap: 0.7rem; font-size: 1.8rem; margin-bottom: 0.4rem; }
    .off-head h1 svg { width: 28px; height: 28px; stroke-width: 1.75; color: var(--accent-primary); }
    .off-head p { color: var(--text-muted); font-size: 0.95rem; }

    .off-filters {
        display: flex; gap: 0.6rem; flex-wrap: wrap;
        background: var(--bg-card); border: 1px solid var(--border-light);
        padding: 1rem; border-radius: 12px; margin-bottom: 1.5rem;
    }
    .off-filters input, .off-filters select {
        padding: 0.55rem 0.9rem;
        background: var(--bg-input); border: 1px solid var(--border-default);
        border-radius: 8px; color: var(--text-main); font-family: inherit;
        font-size: 0.87rem;
    }
    .off-filters input { flex: 1; min-width: 200px; }
    .off-filters select { min-width: 150px; }
    .off-filters button {
        padding: 0.55rem 1.1rem; background: var(--accent-primary); color: #fff;
        border: none; border-radius: 8px; font-weight: 500; cursor: pointer;
        font-size: 0.87rem; font-family: inherit;
    }
    .off-filters button:hover { background: var(--accent-hover); }

    .off-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(280px, 1fr)); gap: 1rem; }
    .off-card {
        display: flex; gap: 1rem; padding: 1.1rem;
        background: var(--bg-card); border: 1px solid var(--border-light);
        border-radius: 12px; transition: all 0.2s;
        text-decoration: none; color: inherit;
    }
    .off-card:hover { border-color: var(--border-hover); transform: translateY(-2px); box-shadow: var(--shadow-md); text-decoration: none; }
    .off-avatar {
        width: 56px; height: 56px; border-radius: 50%; flex-shrink: 0;
        background: var(--bg-surface); border: 2px solid var(--border-light);
        display: flex; align-items: center; justify-content: center;
        overflow: hidden; position: relative;
    }
    .off-avatar img { width: 100%; height: 100%; object-fit: cover; }
    .off-avatar svg { width: 26px; height: 26px; stroke: var(--text-muted); stroke-width: 1.5; }
    .off-avatar.gov { border-color: var(--gold-line); }
    .off-body { flex: 1; min-width: 0; }
    .off-name { font-weight: 700; font-size: 1rem; color: var(--text-main); margin-bottom: 0.15rem; }
    .off-role { font-size: 0.82rem; color: var(--accent-light); font-weight: 600; margin-bottom: 0.4rem; }
    .off-dept { font-size: 0.78rem; color: var(--text-muted); display: flex; align-items: center; gap: 0.3rem; margin-bottom: 0.2rem; }
    .off-dept svg { width: 0.9rem; height: 0.9rem; stroke-width: 2; }
    .off-meta { font-size: 0.75rem; color: var(--text-disabled); margin-top: 0.4rem; }

    .off-empty {
        padding: 4rem 1rem; text-align: center;
        color: var(--text-muted); background: var(--bg-card);
        border: 1px dashed var(--border-default); border-radius: 12px;
    }
    .off-count { color: var(--text-muted); font-size: 0.85rem; margin-bottom: 1rem; }
    body .off-page { width:100%;max-width:none;margin:0;padding:clamp(16px,2vw,30px);box-sizing:border-box }
    .off-grid { align-items:stretch;grid-auto-rows:1fr;grid-template-columns:repeat(auto-fill,minmax(min(100%,340px),1fr)) }
    .off-card { display:flex;flex-direction:column;min-height:220px }
    .off-profile { display:flex;gap:1rem;flex:1;color:inherit;text-decoration:none }
    .off-contact { display:inline-flex;align-self:flex-start;margin:1rem 0 0 72px;padding:.55rem .8rem;border:1px solid var(--border-default);border-radius:8px;color:var(--text-main);font-size:.8rem;font-weight:650;text-decoration:none }
    .off-contact:hover { border-color:var(--accent-primary);color:var(--accent-light);text-decoration:none }
    .off-page { min-height:calc(100dvh - 150px);background:radial-gradient(ellipse at 9% 0,rgba(65,105,225,.12),transparent 34%),radial-gradient(ellipse at 95% 10%,rgba(190,155,83,.07),transparent 30%) }
    .off-head { display:flex;align-items:end;justify-content:space-between;gap:20px;margin:0 0 22px;padding:24px clamp(18px,2.4vw,34px);border:1px solid rgba(147,164,197,.18);border-radius:18px;background:linear-gradient(125deg,rgba(28,36,53,.94),rgba(15,19,28,.94));box-shadow:inset 0 1px rgba(255,255,255,.06),0 18px 45px rgba(0,0,0,.18) }
    .off-head:after { content:'PUBLIC SERVICE DIRECTORY';color:#8798bd;font-size:.62rem;font-weight:800;letter-spacing:.16em }
    .off-head h1 { margin:0 0 6px;font-size:clamp(1.45rem,2.5vw,2rem);letter-spacing:-.025em }
    .off-head p { margin:0 }
    .off-filters { display:grid;grid-template-columns:minmax(240px,1.4fr) minmax(180px,.8fr) minmax(180px,.8fr) auto;align-items:center;gap:10px;padding:14px;border:1px solid rgba(147,164,197,.16);border-radius:15px;background:linear-gradient(145deg,rgba(25,30,41,.86),rgba(15,18,25,.9));box-shadow:inset 0 1px rgba(255,255,255,.04) }
    .off-filters input,.off-filters select { width:100%;min-height:42px;padding:0 13px;border-radius:10px;background:rgba(12,16,23,.78);border-color:#343d4c;color:#e8ebf3;font-weight:600 }
    .off-filters input:focus,.off-filters select:focus { outline:2px solid rgba(107,140,255,.65);outline-offset:1px }
    .off-filters button { min-height:42px;padding:0 17px;border:1px solid #6b88ed;border-radius:10px;background:linear-gradient(135deg,#5278ec,#3d62d5);font-weight:750;box-shadow:0 7px 16px rgba(48,83,194,.22) }
    .off-count { margin:20px 2px 12px;color:#99a6bb }
    .off-count strong { color:#e7ecf6 }
    .off-grid { grid-template-columns:repeat(auto-fill,minmax(min(100%,360px),1fr));gap:14px }
    .off-card { position:relative;isolation:isolate;overflow:hidden;padding:18px;border:1px solid rgba(147,164,197,.17);border-radius:16px;background:linear-gradient(145deg,rgba(29,35,47,.94),rgba(16,20,28,.96));box-shadow:inset 0 1px rgba(255,255,255,.045),0 12px 30px rgba(0,0,0,.16);transition:transform .18s ease,border-color .18s ease,box-shadow .18s ease }
    .off-card:before { position:absolute;z-index:-1;right:-50px;top:-75px;width:210px;height:210px;border:1px solid rgba(139,168,255,.09);border-radius:50%;box-shadow:0 0 0 20px rgba(139,168,255,.025),0 0 0 42px rgba(139,168,255,.018);content:'';pointer-events:none }
    .off-card:hover { transform:translateY(-2px);border-color:rgba(139,168,255,.34);box-shadow:0 18px 38px rgba(0,0,0,.24),inset 0 1px rgba(255,255,255,.07) }
    .off-profile { display:grid;grid-template-columns:58px minmax(0,1fr);gap:14px;min-height:118px }
    .off-avatar { width:58px;height:58px;border:1px solid rgba(139,168,255,.42);background:linear-gradient(145deg,#283552,#151d2b);box-shadow:0 7px 18px rgba(0,0,0,.22) }
    .off-avatar.gov { border-color:rgba(205,174,103,.72);box-shadow:0 0 0 3px rgba(190,155,83,.09),0 7px 18px rgba(0,0,0,.22) }
    .off-avatar-fallback { display:grid;place-items:center;width:100%;height:100%;color:#cad7ff;font-size:1.08rem;font-weight:800;letter-spacing:.04em }
    .off-avatar.gov .off-avatar-fallback { color:#e6d29e }
    .off-avatar img { position:absolute;inset:0;z-index:1 }
    .off-body { display:grid;align-content:start;gap:5px }
    .off-name { margin:0;color:#f0f3f9;font-size:1.02rem;line-height:1.3 }
    .off-role { width:max-content;max-width:100%;margin:1px 0 2px;padding:4px 8px;border:1px solid rgba(139,168,255,.18);border-radius:99px;background:rgba(65,105,225,.12);color:#a9bdff;font-size:.72rem }
    .off-dept { align-items:flex-start;color:#9daabd;font-size:.75rem;line-height:1.45 }
    .off-dept svg { flex:none;margin-top:1px;color:#8195bf }
    .off-meta { color:#8f9bb0;font-size:.71rem;line-height:1.45 }
    .off-contact { align-self:stretch;justify-content:center;gap:7px;margin:12px 0 0 72px;padding:9px 12px;border-color:rgba(139,168,255,.24);border-radius:9px;background:rgba(65,105,225,.1);color:#c3d0ff;font-size:.75rem;transition:background .16s ease,border-color .16s ease }
    .off-contact:hover { border-color:rgba(139,168,255,.55);background:rgba(65,105,225,.2);color:#e5ebff }
    .off-empty { border-color:rgba(147,164,197,.22);border-radius:16px;background:linear-gradient(145deg,rgba(29,35,47,.86),rgba(16,20,28,.9)) }
    @media(max-width:850px){.off-head:after{display:none}.off-filters{grid-template-columns:repeat(2,minmax(0,1fr))}.off-filters input{grid-column:1/-1}.off-filters button{grid-column:1/-1}}
    @media(max-width:560px){body .off-page{padding:14px}.off-head{align-items:flex-start;padding:18px;flex-direction:column}.off-filters{grid-template-columns:1fr}.off-filters input{grid-column:auto}.off-filters button{grid-column:auto}.off-grid{grid-template-columns:1fr}.off-card{padding:15px}.off-contact{margin-left:0}}
</style>

<main class="off-page">
    <div class="off-head">
        <h1>
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round">
                <path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/>
                <circle cx="9" cy="7" r="4"/>
                <path d="M22 21v-2a4 4 0 0 0-3-3.87"/>
                <path d="M16 3.13a4 4 0 0 1 0 7.75"/>
            </svg>
            Офіційні особи
        </h1>
        <p>Реєстр державних службовців штату San-Andreas.</p>
    </div>

    <form method="GET" class="off-filters">
        <input type="text" name="q" value="<?= htmlspecialchars($searchQ) ?>" placeholder="Пошук за ім'ям або посадою...">
        <select name="dept">
            <option value="">Всі відділи</option>
            <?php foreach ($departments as $d): ?>
                <option value="<?= htmlspecialchars($d) ?>" <?= $filterDept === $d ? 'selected' : '' ?>><?= htmlspecialchars($d) ?></option>
            <?php endforeach; ?>
        </select>
        <select name="role">
            <option value="">Всі ролі</option>
            <?php foreach ($rolesList as $r): ?>
                <option value="<?= htmlspecialchars($r) ?>" <?= $filterRole === $r ? 'selected' : '' ?>><?= htmlspecialchars($r) ?></option>
            <?php endforeach; ?>
        </select>
        <button type="submit">Фільтрувати</button>
    </form>

    <div class="off-count">Знайдено: <strong><?= count($officials) ?></strong> осіб</div>

    <?php if (empty($officials)): ?>
        <div class="off-empty">За вашим запитом нікого не знайдено.</div>
    <?php else: ?>
        <div class="off-grid">
            <?php foreach ($officials as $o): ?>
                <?php $officialInitial = mb_strtoupper(mb_substr((string)$o['username'], 0, 1, 'UTF-8'), 'UTF-8'); ?>
                <article class="off-card">
                  <a href="user.php?id=<?= (int)$o['id'] ?>" class="off-profile">
                    <div class="off-avatar <?= $o['role'] === 'governor' ? 'gov' : '' ?>">
                        <span class="off-avatar-fallback" aria-hidden="true"><?= htmlspecialchars($officialInitial, ENT_QUOTES, 'UTF-8') ?></span>
                        <?php if (!empty($o['avatar'])): ?><img src="<?= htmlspecialchars($o['avatar'], ENT_QUOTES, 'UTF-8') ?>" alt="Фото <?= htmlspecialchars($o['username'], ENT_QUOTES, 'UTF-8') ?>" onerror="this.hidden=true"><?php endif; ?>
                    </div>
                    <div class="off-body">
                        <div class="off-name"><?= htmlspecialchars($o['username']) ?></div>
                        <div class="off-role">
                            <?= $o['role'] === 'governor' ? 'Губернатор' : htmlspecialchars($o['role_name'] ?: ($o['position'] ?: 'Держслужбовець')) ?>
                        </div>
                        <?php if (!empty($o['position']) || !empty($o['department'])): ?>
                            <div class="off-dept">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"><path d="M3 21h18M5 21V10l7-5 7 5v11M9 21v-6h6v6"/></svg>
                                <?= htmlspecialchars($o['department'] ?: 'Уряд') ?>
                                <?php if (!empty($o['position'])): ?> · <?= htmlspecialchars($o['position']) ?><?php endif; ?>
                            </div>
                        <?php endif; ?>
                        <?php if (!empty($o['phone'])): ?>
                            <div class="off-meta">📞 <?= htmlspecialchars($o['phone']) ?></div>
                        <?php endif; ?>
                        <?php if (!empty($o['office_hours'])): ?>
                            <div class="off-meta">🕐 <?= htmlspecialchars($o['office_hours']) ?></div>
                        <?php endif; ?>
                        <?php if (!empty($o['appointed_at'])): ?>
                            <div class="off-meta">Призначено: <?= date('d.m.Y', strtotime($o['appointed_at'])) ?></div>
                        <?php endif; ?>
                    </div>
                  </a><?php if (isLoggedIn() && (int)$_SESSION['user_id'] !== (int)$o['id']): ?><a class="off-contact" href="mail.php?compose=1&amp;to=<?= (int)$o['id'] ?>"><span aria-hidden="true">↗</span> Написати на РЕС</a><?php endif; ?>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</main>

<?php require 'includes/footer.php'; ?>
</body>
</html>
