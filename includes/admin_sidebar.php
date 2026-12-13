<?php
/**
 * includes/admin_sidebar.php — спільний glass-sidebar для адмін-панелі.
 * Очікує змінну $active (string) — ключ активного пункту.
 */
if (!isset($active)) $active = 'admin';

$items = [
    ['key' => 'admin',           'href' => 'admin.php',           'label' => 'Дашборд',       'title' => 'Головна',        'icon' => '<path d="M3 13h8V3H3v10zm0 8h8v-6H3v6zm10 0h8V11h-8v10zm0-18v6h8V3h-8z"/>'],
    ['key' => 'admin_users',     'href' => 'admin_users.php',     'label' => 'Користувачі',    'title' => 'Користувачі',    'icon' => '<path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/>'],
    ['key' => 'admin_roles',     'href' => 'admin_roles.php',     'label' => 'Ролі та права',  'title' => 'Ролі',           'icon' => '<path d="M12 1L3 5v6c0 5.55 3.84 10.74 9 12 5.16-1.26 9-6.45 9-12V5l-9-4z"/>'],
    ['key' => 'admin_petitions', 'href' => 'admin_petitions.php', 'label' => 'Звернення',      'title' => 'Звернення',      'icon' => '<path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/>'],
    ['key' => 'admin_settings',  'href' => 'admin_settings.php',  'label' => 'Налаштування',   'title' => 'Налаштування',   'icon' => '<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1 0 2.83 2 2 0 0 1-2.83 0l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-2 2 2 2 0 0 1-2-2v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83 0 2 2 0 0 1 0-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1-2-2 2 2 0 0 1 2-2h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 0-2.83 2 2 0 0 1 2.83 0l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 2-2 2 2 0 0 1 2 2v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 0 2 2 0 0 1 0 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 2 2 2 2 0 0 1-2 2h-.09a1.65 1.65 0 0 0-1.51 1z"/>'],
    ['key' => 'activity',        'href' => 'activity.php',        'label' => 'Історія дій',    'title' => 'Історія',        'icon' => '<path d="M12 8v4l3 3"/><circle cx="12" cy="12" r="10"/>'],
];
?>
<aside class="glass-sidebar">
    <nav class="sidebar-nav">
        <?php foreach ($items as $it):
            $isActive = ($active === $it['key']);
        ?>
            <a href="<?= $it['href'] ?>" class="sidebar-item<?= $isActive ? ' active' : '' ?>" title="<?= htmlspecialchars($it['title']) ?>">
                <div class="icon"><svg class="svg-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor"><?= $it['icon'] ?></svg></div>
                <span class="label"><?= htmlspecialchars($it['label']) ?></span>
            </a>
        <?php endforeach; ?>
    </nav>
</aside>