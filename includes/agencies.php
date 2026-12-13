<?php
/**
 * includes/agencies.php — централізовані метадані агенцій.
 * Іконки: Lucide (lucide.dev, ISC) — stroke-width 1.75, round caps.
 */

if (!function_exists('agency_meta')) {

function agency_meta(string $slug): array {
    $ministryMeta = [
        'gov_ministry_justice' => ['title' => 'Міністерство юстиції', 'dept' => 'GOVERNMENT OF SAN ANDREAS', 'sub' => 'MINISTRY OF JUSTICE', 'icon' => 'scale'],
        'gov_ministry_public_safety' => ['title' => 'Міністерство громадської безпеки', 'dept' => 'GOVERNMENT OF SAN ANDREAS', 'sub' => 'MINISTRY OF PUBLIC SAFETY', 'icon' => 'shield'],
        'gov_ministry_health' => ['title' => 'Міністерство охорони здоров’я', 'dept' => 'GOVERNMENT OF SAN ANDREAS', 'sub' => 'MINISTRY OF HEALTH', 'icon' => 'heart-pulse'],
        'gov_ministry_finance' => ['title' => 'Міністерство фінансів', 'dept' => 'GOVERNMENT OF SAN ANDREAS', 'sub' => 'MINISTRY OF FINANCE', 'icon' => 'landmark'],
        'gov_ministry_infrastructure' => ['title' => 'Міністерство інфраструктури', 'dept' => 'GOVERNMENT OF SAN ANDREAS', 'sub' => 'MINISTRY OF INFRASTRUCTURE', 'icon' => 'file-text'],
        'attorney_association' => ['title' => 'Адвокатура', 'dept' => 'BAR ASSOCIATION OF SAN ANDREAS', 'sub' => 'STATE BAR & ATTORNEY REGISTRY', 'icon' => 'scale', 'seal' => 'https://static.wikia.nocookie.net/failyv/images/3/39/StateBar.png/revision/latest?cb=20210314183637&path-prefix=fr'],
    ];
    $ministryMeta['gov_ministry_justice']['seal'] = 'https://static.wikia.nocookie.net/vectorrp/images/a/a4/Doj.png/revision/latest/scale-to-width-down/1200?cb=20250614120035&path-prefix=id';
    $ministryMeta['gov_ministry_public_safety']['title'] = 'Міністерство Національної Безпеки';
    $ministryMeta['gov_ministry_public_safety']['sub'] = 'MINISTRY OF NATIONAL SECURITY';
    $ministryMeta['gov_ministry_public_safety']['seal'] = 'https://thumb.wikimedia.org/wikipedia/commons/thumb/8/8a/Seal_of_the_United_States_Department_of_Homeland_Security.svg/3840px-Seal_of_the_United_States_Department_of_Homeland_Security.svg.png?utm_source=it.wikipedia.org&utm_campaign=index&utm_content=thumbnail';
    $ministryMeta['gov_ministry_health']['seal'] = 'https://thumbs.dreamstime.com/b/emergency-medical-services-ems-star-emblem-caduceus-icon-healthcare-symbols-paramedic-rescue-service-branding-467782982.jpg';
    $ministryMeta['gov_ministry_finance']['seal'] = 'https://static.wikia.nocookie.net/chase/images/2/2e/SanAndreas.svg/revision/latest?cb=20260215055210';
    $ministryMeta['gov_ministry_infrastructure']['title'] = 'Міністерство Культури';
    $ministryMeta['gov_ministry_infrastructure']['description'] = 'Накази, постанови та розпорядження у сфері культури й мистецтв.';
    $ministryMeta['gov_ministry_infrastructure']['sub'] = 'MINISTRY OF CULTURE';
    $ministryMeta['gov_ministry_infrastructure']['seal'] = 'https://static.wikia.nocookie.net/ultimate-roleplay/images/f/f8/ZiYDsGM.png/revision/latest?cb=20160920132933';
    if (isset($ministryMeta[$slug])) {
        return $ministryMeta[$slug] + ['seal' => 'https://static.wikia.nocookie.net/ultimate-roleplay/images/f/f8/ZiYDsGM.png/revision/latest?cb=20160920132933'];
    }
    static $map = [
        'government' => [
            'title' => 'Уряд',
            'dept'  => 'GOVERNMENT OF SAN ANDREAS',
            'sub'   => 'OFFICE OF THE GOVERNOR',
            'seal'  => 'https://static.wikia.nocookie.net/ultimate-roleplay/images/f/f8/ZiYDsGM.png/revision/latest?cb=20160920132933',
            'icon'  => 'landmark',
        ],
        'prosecutor' => [
            'title' => 'Прокуратура',
            'dept'  => 'GOVERNMENT OF SAN ANDREAS',
            'sub'   => 'OFFICE OF THE PROSECUTOR',
            'seal'  => 'https://static.wikia.nocookie.net/vectorrp/images/a/a4/Doj.png/revision/latest/scale-to-width-down/1200?cb=20250614120035&path-prefix=id',
            'icon'  => 'gavel',
        ],
        'court' => [
            'title' => 'Суд',
            'dept'  => 'JUDICIAL BRANCH OF SAN-ANDREAS',
            'sub'   => 'OFFICIAL COURT VERDICT & DECISION',
            'seal'  => 'https://encrypted-tbn0.gstatic.com/images?q=tbn:ANd9GcT4-0hnW3z-l8ps6AZ7cI2YfW6BFfgIJz3utDpFbavt9g&s=10',
            'icon'  => 'scale',
        ],
        'court_orders' => [
            'title' => 'Судові ордери',
            'dept'  => 'JUDICIAL BRANCH OF SAN-ANDREAS',
            'sub'   => 'COURT WRITS, WARRANTS & ORDERS',
            'seal'  => 'https://encrypted-tbn0.gstatic.com/images?q=tbn:ANd9GcT4-0hnW3z-l8ps6AZ7cI2YfW6BFfgIJz3utDpFbavt9g&s=10',
            'icon'  => 'file-badge',
        ],
        'precedents' => [
            'title' => 'Прецеденти',
            'dept'  => 'SUPREME COURT OF SAN-ANDREAS',
            'sub'   => 'BINDING JUDICIAL PRECEDENT',
            'seal'  => 'https://encrypted-tbn0.gstatic.com/images?q=tbn:ANd9GcT4-0hnW3z-l8ps6AZ7cI2YfW6BFfgIJz3utDpFbavt9g&s=10',
            'icon'  => 'book-marked',
        ],
        'fib' => [
            'title' => 'FIB',
            'dept'  => 'FEDERAL INVESTIGATION BUREAU',
            'sub'   => 'SAN-ANDREAS FIELD OFFICE',
            'seal'  => 'https://static.wikia.nocookie.net/gta/images/1/1a/FIB_logo2R.png/revision/latest?cb=20211231132132&path-prefix=it',
            'icon'  => 'hat-glasses',
        ],
        'lspd' => [
            'title' => 'LSPD',
            'dept'  => 'LOS SANTOS POLICE DEPARTMENT',
            'sub'   => 'OFFICE OF THE CHIEF OF POLICE',
            'seal'  => 'https://lossantospd.org/lovable-uploads/1c774a0c-1251-4439-a33e-b0ca0fe030d1.png',
            'icon'  => 'shield',
        ],
        'lscsd' => [
            'title' => 'LSCSD',
            'dept'  => 'LOS SANTOS COUNTY SHERIFF’S DEPARTMENT',
            'sub'   => 'OFFICE OF THE SHERIFF',
            'seal'  => 'https://static.wikia.nocookie.net/gtawiki/images/1/10/LSSD-GTAV-Logo.png/revision/latest?cb=20150829032550',
            'icon'  => 'shield-half',
        ],
        'ems' => [
            'title' => 'EMS',
            'dept'  => 'DEPARTMENT OF HEALTH AND HUMAN SERVICES',
            'sub'   => 'EMERGENCY MEDICAL SERVICES',
            'seal'  => 'https://thumbs.dreamstime.com/b/emergency-medical-services-ems-star-emblem-caduceus-icon-healthcare-symbols-paramedic-rescue-service-branding-467782982.jpg',
            'icon'  => 'heart-pulse',
        ],
        'usss' => [
            'title' => 'USSS',
            'dept'  => 'DEPARTMENT OF HOMELAND SECURITY',
            'sub'   => 'UNITED STATES SECRET SERVICE',
            'seal'  => 'https://www.secretservice.gov/sites/default/files/2025-02/Star-2025-BlueGREY_0.png',
            'icon'  => 'shield-check',
        ],
        'san_guard' => [
            'title' => 'San Andreas National Guard',
            'dept'  => 'SAN ANDREAS NATIONAL GUARD',
            'sub'   => 'OFFICE OF THE ADJUTANT GENERAL',
            'seal'  => 'https://cdn.freebiesupply.com/logos/large/2x/army-national-guard-logo-png-transparent.png',
            'icon'  => 'shield-check',
        ],
    ];

    if (isset($map[$slug])) return $map[$slug];

    return [
        'title' => $slug,
        'dept'  => 'GOVERNMENT OF SAN-ANDREAS',
        'sub'   => 'OFFICIAL STATE DOCUMENT',
        'seal'  => 'https://upload.wikimedia.org/wikipedia/commons/thumb/9/98/US-GreatSeal-Obverse.png/200px-US-GreatSeal-Obverse.png',
        'icon'  => 'file-text',
    ];
}

function agency_default_slug(): string { return 'government'; }

function government_ministries(): array {
    $ministries = [
        'gov_ministry_justice' => ['title' => 'Міністерство юстиції', 'description' => 'Накази, постанови, приписи та документи у сфері юстиції.', 'icon' => 'scale'],
        'gov_ministry_public_safety' => ['title' => 'Міністерство громадської безпеки', 'description' => 'Накази й розпорядження щодо громадської безпеки та правопорядку.', 'icon' => 'shield'],
        'gov_ministry_health' => ['title' => 'Міністерство охорони здоров’я', 'description' => 'Розпорядження, накази та регламенти системи охорони здоров’я.', 'icon' => 'heart-pulse'],
        'gov_ministry_finance' => ['title' => 'Міністерство фінансів', 'description' => 'Фінансові постанови, бюджетні накази та нормативні документи.', 'icon' => 'landmark'],
        'gov_ministry_infrastructure' => ['title' => 'Міністерство інфраструктури', 'description' => 'Накази й рішення щодо транспорту, будівництва та інфраструктури.', 'icon' => 'file-text'],
        'usss' => ['title' => 'USSS', 'description' => 'Накази та розпорядження Секретної служби США.', 'icon' => 'shield-check'],
        'attorney_association' => ['title' => 'Адвокатура', 'description' => 'Офіційні постанови та накази Асоціації адвокатів San Andreas.', 'icon' => 'scale'],
    ];
    $ministries['gov_ministry_public_safety']['title'] = 'Міністерство Національної Безпеки';
    $ministries['gov_ministry_infrastructure']['title'] = 'Міністерство Культури';
    $ministries['gov_ministry_infrastructure']['description'] = 'Накази, постанови та розпорядження у сфері культури й мистецтв.';
    return $ministries;
}

function agency_slug_for_user(PDO $pdo, int $userId): string {
    $roles = getUserRoles($pdo, $userId);
    $names = array_map(fn($r) => mb_strtolower(trim($r['name'])), $roles);
    if (in_array('fib', $names, true))        return 'fib';
    if (in_array('lspd', $names, true))       return 'lspd';
    if (in_array('lscsd', $names, true))      return 'lscsd';
    if (in_array('usss', $names, true))       return 'usss';
    if (in_array('san andreas national guard', $names, true) || in_array('national guard', $names, true) || in_array('sang', $names, true)) return 'san_guard';
    if (in_array('ems', $names, true))        return 'ems';
    if (in_array('прокуратура', $names, true) || in_array('prosecutor', $names, true)) return 'prosecutor';
    if (in_array('суддя', $names, true) || in_array('суд', $names, true) || in_array('judge', $names, true)) return 'court';
    return agency_default_slug();
}

/**
 * Рендерить Lucide-іконку за ключем.
 * Всі іконки мають однаковий stroke-width та закінчення.
 */
function agency_icon_svg(string $key, int $size = 24): string {
    $paths = [
        // landmark — Government
        'landmark' => '<line x1="3" y1="22" x2="21" y2="22"/><line x1="6" y1="18" x2="6" y2="11"/><line x1="10" y1="18" x2="10" y2="11"/><line x1="14" y1="18" x2="14" y2="11"/><line x1="18" y1="18" x2="18" y2="11"/><polygon points="12 2 3 7 21 7"/>',

        // gavel — Прокуратура
        'gavel' => '<path d="m14.5 12.5-8 8a2.119 2.119 0 1 1-3-3l8-8"/><path d="m16 16 6-6"/><path d="m8 8 6-6"/><path d="m9 7 8 8"/><path d="m21 11-8-8"/>',

        // scale — Суд
        'scale' => '<path d="m16 16 3-8 3 8c-.87.65-1.92 1-3 1s-2.13-.35-3-1Z"/><path d="m2 16 3-8 3 8c-.87.65-1.92 1-3 1s-2.13-.35-3-1Z"/><path d="M7 21h10"/><path d="M12 3v18"/><path d="M3 7h2c2 0 5-1 7-2 2 1 5 2 7 2h2"/>',

        // file-badge — Судові ордери
        'file-badge' => '<path d="M12 15v-3.5a2.5 2.5 0 0 1 5 0V15"/><path d="M14 2v4a2 2 0 0 0 2 2h4"/><path d="M14 11h-2a1 1 0 0 0-1 1v4a2 2 0 0 0 2 2h2a2 2 0 0 0 2-2v-4a1 1 0 0 0-1-1Z"/><path d="M6 22a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h8l6 6v12a2 2 0 0 1-2 2Z"/>',

        // book-marked — Прецеденти
        'book-marked' => '<path d="M10 2v8l3-3 3 3V2"/><path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"/>',

        // hat-glasses — FIB
        'hat-glasses' => '<path d="M14 18a2 2 0 0 0-4 0"/><path d="m19 11-2.11-6.657a2 2 0 0 0-2.879-1.023l-4.02 2.3a2 2 0 0 1-1.98 0l-4.02-2.3A2 2 0 0 0 1.11 4.34L-1 11"/><path d="M2 12a2 2 0 1 0 4 0 2 2 0 0 0-4 0Z"/><path d="M18 12a2 2 0 1 0 4 0 2 2 0 0 0-4 0Z"/><path d="M2 11h20"/>',

        // shield — LSPD
        'shield' => '<path d="M20 13c0 5-3.5 7.5-7.66 8.95a1 1 0 0 1-.67-.01C7.5 20.5 4 18 4 13V6a1 1 0 0 1 1-1c2 0 4.5-1.2 6.24-2.72a1.17 1.17 0 0 1 1.52 0C14.51 3.81 17 5 19 5a1 1 0 0 1 1 1z"/>',

        // shield-half — LSCSD
        'shield-half' => '<path d="M20 13c0 5-3.5 7.5-7.66 8.95a1 1 0 0 1-.67-.01C7.5 20.5 4 18 4 13V6a1 1 0 0 1 1-1c2 0 4.5-1.2 6.24-2.72a1.17 1.17 0 0 1 1.52 0C14.51 3.81 17 5 19 5a1 1 0 0 1 1 1z"/><path d="M12 22V2"/>',

        // heart-pulse — EMS
        'heart-pulse' => '<path d="M19 14c1.49-1.46 3-3.21 3-5.5A5.5 5.5 0 0 0 16.5 3c-1.76 0-3 .5-4.5 2-1.5-1.5-2.74-2-4.5-2A5.5 5.5 0 0 0 2 8.5c0 2.3 1.5 4.05 3 5.5l7 7Z"/><path d="M3.22 13H9.5l.5-1 2 4.5 2-7 1.5 3.5h5.27"/>',

        // shield-check — USSS
        'shield-check' => '<path d="M20 13c0 5-3.5 7.5-7.66 8.95a1 1 0 0 1-.67-.01C7.5 20.5 4 18 4 13V6a1 1 0 0 1 1-1c2 0 4.5-1.2 6.24-2.72a1.17 1.17 0 0 1 1.52 0C14.51 3.81 17 5 19 5a1 1 0 0 1 1 1z"/><path d="m9 12 2 2 4-4"/>',

        // file-text — fallback
        'file-text' => '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6"/><path d="M8 13h8"/><path d="M8 17h5"/>',
    ];

    $inner = $paths[$key] ?? $paths['file-text'];
    return '<svg class="nav-icon" viewBox="0 0 24 24" width="' . $size . '" height="' . $size . '" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">' . $inner . '</svg>';
}


/** Restore built-in publication departments if their directory rows were deleted. */
function restoreDefaultDecreeAgencies(PDO $pdo): void {
    static $restored = false;
    if ($restored) return;
    $restored = true;
    $defaults = [
        ['government', 'Уряд', 'Офіційні постанови та розпорядження Уряду штату.', 10],
        ['fib', 'Постанови FIB', 'Внутрішні накази та постанови Федерального Бюро Розслідувань.', 20],
        ['lspd', 'Постанови LSPD', 'Накази та постанови Поліцейського Департаменту Лос-Сантоса.', 30],
        ['ems', 'Постанови EMS', 'Постанови та регламенти Екстреної Медичної Служби.', 40],
        ['lscsd', 'Постанови LSCSD', 'Накази та постанови Департаменту Шерифа Округу Блейн.', 50],
        ['court', 'Судові рішення та постанови', 'Офіційні судові рішення та постанови суду.', 60],
        ['usss', 'Постанови USSS', 'Накази та розпорядження Секретної служби.', 70],
        ['san_guard', 'San Andreas National Guard', 'Офіційні постанови, накази та службові документи Національної гвардії.', 80],
    ];
    try {
        if (!$pdo->query("SHOW TABLES LIKE 'decree_agencies'")->fetchColumn()) return;
        $insert = $pdo->prepare('INSERT IGNORE INTO decree_agencies (slug,title,description,is_active,sort_order) VALUES (?,?,?,1,?)');
        foreach ($defaults as [$slug, $title, $description, $sortOrder]) $insert->execute([$slug, $title, $description, $sortOrder]);
    } catch (Throwable $e) {
        error_log('Default decree department restoration failed: '.$e->getMessage());
    }
}}
