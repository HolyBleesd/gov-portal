<?php
date_default_timezone_set('Europe/Kyiv');
define('DB_HOST', 'sql211' . '.infinityfree' . '.com');
define('DB_PORT', '3306');
define('DB_NAME', 'if0_43229076_government');
define('DB_USER', 'if0_43229076');
define('DB_PASS', 'jqQEgNCJj6I1m');

$options = [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES   => false,
];

try {
    $pdo = new PDO(
        'mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';dbname=' . DB_NAME . ';charset=utf8mb4',
        DB_USER,
        DB_PASS,
        $options
    );
    $pdo->exec("SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci");
    try {
        $pdo->exec('SET time_zone = '.$pdo->quote((new DateTimeImmutable('now', new DateTimeZone('Europe/Kyiv')))->format('P')));
    } catch (\PDOException $e) {
        error_log('Could not set database session to Kyiv time: '.$e->getMessage());
    }
    try {
        $usersHasEmail = $pdo->query("SHOW COLUMNS FROM users LIKE 'email'")->fetch();
        if (!$usersHasEmail) $pdo->exec("ALTER TABLE users ADD COLUMN email VARCHAR(254) NULL");
    } catch (\PDOException $e) {
        error_log('Optional users.email migration failed: ' . $e->getMessage());
    }
    try {
        $invitationTableExists = $pdo->query("SHOW TABLES LIKE 'invitations'")->fetchColumn();
        if ($invitationTableExists) {
            $invitesHasEmail = $pdo->query("SHOW COLUMNS FROM invitations LIKE 'email'")->fetch();
            if (!$invitesHasEmail) $pdo->exec("ALTER TABLE invitations ADD COLUMN email VARCHAR(254) NULL");
        }
    } catch (\PDOException $e) {
        error_log('Optional invitations.email migration failed: ' . $e->getMessage());
    }
    $portalEmailSchemaReady = false;
    try {
        if (!$pdo->query("SHOW COLUMNS FROM users LIKE 'portal_email'")->fetch()) {
            $pdo->exec('ALTER TABLE users ADD COLUMN portal_email VARCHAR(254) NULL');
        }
        if (!$pdo->query("SHOW COLUMNS FROM users LIKE 'portal_email_locked'")->fetch()) {
            $pdo->exec('ALTER TABLE users ADD COLUMN portal_email_locked TINYINT(1) NOT NULL DEFAULT 0');
        }
        $portalEmailSchemaReady = true;
        if (!$pdo->query("SHOW INDEX FROM users WHERE Key_name = 'uniq_users_portal_email'")->fetch()) {
            try {
                $pdo->exec('ALTER TABLE users ADD UNIQUE KEY uniq_users_portal_email (portal_email)');
            } catch (\PDOException $e) {
                error_log('Optional portal email unique index migration failed: ' . $e->getMessage());
            }
        }
    } catch (\PDOException $e) {
        error_log('Optional portal email migration failed: ' . $e->getMessage());
    }
} catch (\PDOException $e) {
    error_log('Database connection or schema initialization failed: ' . $e->getMessage() . ' at ' . $e->getFile() . ':' . $e->getLine());
    http_response_code(503);
    header('Content-Type: text/html; charset=utf-8');
    exit('<!doctype html><html lang="uk"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Сервіс тимчасово недоступний</title><link rel="stylesheet" href="style.css"><style>body{min-height:100vh;display:grid;place-items:center;padding:24px;background:var(--bg-base,#f4f6fa);color:var(--text-main,#17243a);font:16px system-ui,sans-serif}.service-error{max-width:620px;padding:32px;border:1px solid #d7dce5;border-radius:12px;background:var(--bg-panel,#fff);box-shadow:0 12px 36px #17243a12}.service-error h1{margin:0 0 12px;font-size:1.35rem}.service-error p{margin:0;color:var(--text-muted,#68768a);line-height:1.6}</style></head><body><main class="service-error"><h1>Сервіс тимчасово недоступний</h1><p>Не вдалося підключитися до бази даних. Помилку записано в журнал сервера.</p></main></body></html>');
}

$sessionSecure = (!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off') || (int)($_SERVER['SERVER_PORT'] ?? 0) === 443;
if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.use_trans_sid', '0');
    ini_set('session.cookie_httponly', '1');
    ini_set('session.cookie_samesite', 'Lax');
    ini_set('session.gc_maxlifetime', '1800');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => $sessionSecure,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

if (!headers_sent()) {
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
    if (!empty($sessionSecure)) header('Strict-Transport-Security: max-age=31536000');
}

require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/security.php';
require_once __DIR__ . '/includes/agencies.php';
restoreDefaultDecreeAgencies($pdo);
require_once __DIR__ . '/includes/portal_email.php';
require_once __DIR__ . '/includes/flash.php';
require_once __DIR__ . '/includes/permissions.php';
require_once __DIR__ . '/includes/attorney_permissions.php';
require_once __DIR__ . '/includes/notifications.php';
require_once __DIR__ . '/includes/signatures.php';
require_once __DIR__ . '/includes/templates.php';

/* ============================================================
   БАЗОВІ ХЕЛПЕРИ
   ============================================================ */
function isLoggedIn(): bool {
    return isset($_SESSION['user_id']);
}

function isGovernor(): bool {
    return isset($_SESSION['role']) && $_SESSION['role'] === 'governor';
}

function getUserRoles(PDO $pdo, int $userId): array {
    syncAttorneyLicenseRole($pdo, $userId);
    $roles = [];
    try {
        $stmt = $pdo->prepare("SELECT r.id, r.name FROM user_roles ur JOIN roles r ON ur.role_id = r.id WHERE ur.user_id = ?");
        $stmt->execute([$userId]);
        $roles = $stmt->fetchAll();
    } catch (PDOException $e) {}

    $stmtMain = $pdo->prepare("SELECT r.id, r.name FROM users u JOIN roles r ON u.role_id = r.id WHERE u.id = ?");
    $stmtMain->execute([$userId]);
    $main = $stmtMain->fetch();
    if ($main && !in_array($main['id'], array_column($roles, 'id'))) {
        $roles[] = $main;
    }
    return $roles;
}

function hasRoleName(PDO $pdo, array $targetNames): bool {
    if (!isLoggedIn()) return false;
    if (isGovernor()) return true;
    if (!$pdo) return false;
    $userRoles = getUserRoles($pdo, (int)$_SESSION['user_id']);
    $targetLower = array_map('mb_strtolower', $targetNames);
    foreach ($userRoles as $r) {
        if (in_array(mb_strtolower(trim($r['name'])), $targetLower, true)) {
            return true;
        }
    }
    return false;
}

function can(string $permission): bool {
    if (!isLoggedIn()) return false;
    if (isGovernor()) return true;
    global $pdo;
    $userRoles = getUserRoles($pdo, (int)$_SESSION['user_id']);
    if (empty($userRoles)) return false;

    $ids = array_column($userRoles, 'id');
    $in  = implode(',', array_fill(0, count($ids), '?'));
    $stmt = $pdo->prepare("SELECT * FROM roles WHERE id IN ($in)");
    $stmt->execute($ids);
    foreach ($stmt->fetchAll() as $permRow) {
        if (!empty($permRow[$permission])) return true;
    }
    return false;
}

function canPostDecree(PDO $pdo, ?string $slug = null): bool {
    if (!isLoggedIn()) return false;
    if (isGovernor()) return true;
    // Per-agency access is configurable from the role matrix. If a role has
    // any agency-specific grant, use only those grants; otherwise honor the
    // older broad permission during migration.
    if ($slug !== null) {
        $specific = 'can_post_decree_' . preg_replace('/[^a-z0-9_]/i', '', $slug);
        if (can($specific)) return true;
        $roles=getUserRoles($pdo,(int)$_SESSION['user_id']);
        if($roles){$ids=array_column($roles,'id');$in=implode(',',array_fill(0,count($ids),'?'));$st=$pdo->prepare("SELECT * FROM roles WHERE id IN ($in)");$st->execute($ids);$columns=array_values(array_filter($pdo->query('SHOW COLUMNS FROM roles')->fetchAll(),static fn($column)=>str_starts_with((string)$column['Field'],'can_post_decree_')));$hasSpecific=false;foreach($st->fetchAll() as $row){foreach($columns as $column){if(!empty($row[$column['Field']])){$hasSpecific=true;break 2;}}}if($hasSpecific)return false;}
    }
    if (can('can_post_decree') || can('can_create_decrees')) return true;
    if (hasRoleName($pdo, ['Керівник'])) return true;
    if ($slug === null) return false;

    $map = [
        'government'   => ['GOV', 'Government'],
        'gov_ministry_justice' => ['GOV', 'Government'],
        'gov_ministry_public_safety' => ['GOV', 'Government'],
        'gov_ministry_health' => ['GOV', 'Government'],
        'gov_ministry_finance' => ['GOV', 'Government'],
        'gov_ministry_infrastructure' => ['GOV', 'Government'],
        'attorney_association' => ['GOV', 'Government'],
        'fib'          => ['FIB'],
        'lspd'         => ['LSPD'],
        'lscsd'        => ['LSCSD'],
        'ems'          => ['EMS'],
        'prosecutor'   => ['Прокуратура', 'Prosecutor'],
        'usss'         => ['USSS'],
        'san_guard'    => ['San Andreas National Guard', 'National Guard', 'SANG'],
        'court'        => ['Суддя', 'Judge'],
        'court_orders' => ['Суддя', 'Judge'],
        'precedents'   => ['Суддя', 'Judge'],
    ];

    $required = $map[$slug] ?? [];
    return !empty($required) && hasRoleName($pdo, $required);
}

function canDeleteDecree(PDO $pdo, ?string $slug = null): bool {
    if (!isLoggedIn()) return false;
    return isGovernor() || can('can_delete_decrees') || ($slug !== null && canPostDecree($pdo, $slug));
}

/* ============================================================
   БАН / ТО
   ============================================================ */
if (isLoggedIn() && !isGovernor()) {
    $stmt = $pdo->prepare("SELECT is_banned, ban_until FROM users WHERE id = ?");
    $stmt->execute([$_SESSION['user_id']]);
    $userStatus = $stmt->fetch();

    if ($userStatus && $userStatus['is_banned']) {
        $isExpired = false;
        if ($userStatus['ban_until'] !== null && strtotime($userStatus['ban_until']) < time()) {
            $isExpired = true;
            $pdo->prepare("UPDATE users SET is_banned = 0, ban_until = NULL WHERE id = ?")->execute([$_SESSION['user_id']]);
        }
        if (!$isExpired && basename($_SERVER['PHP_SELF']) !== 'logout.php') {
            http_response_code(403);
            header('Content-Type: text/html; charset=utf-8');
            die("<!doctype html><html lang='uk'><head><meta charset='utf-8'><meta name='viewport' content='width=device-width,initial-scale=1'><title>Доступ обмежено</title><link rel='stylesheet' href='style.css'><link rel='stylesheet' href='court-docket.css?v=20261206-20'></head><body><main class='cd-access-page'><section class='cd-access-card'><div class='cd-access-icon' aria-hidden='true'>!</div><span class='cd-kicker'>ОФІЦІЙНИЙ ПОРТАЛ · HTTP 403</span><h1>Обліковий запис призупинено</h1><p>Доступ до сторінок порталу тимчасово обмежено. Якщо вважаєте це помилкою, зверніться до адміністратора.</p><a class='cd-btn primary' href='logout.php'>Вийти з акаунта</a></section></main></body></html>");
        }
    }
}

$maintenanceFlag = __DIR__ . '/maintenance.flag';
if (file_exists($maintenanceFlag)) {
    $isGov = isset($_SESSION['role']) && $_SESSION['role'] === 'governor';
    $isAuthPage = basename($_SERVER['PHP_SELF']) === 'auth.php';
    if (!$isGov && !$isAuthPage) {
        http_response_code(503);
        header('Retry-After: 3600');
        header('Content-Type: text/html; charset=utf-8');
        die("<!doctype html><html lang='uk'><head><meta charset='utf-8'><meta name='viewport' content='width=device-width,initial-scale=1'><title>Технічне обслуговування</title><link rel='stylesheet' href='style.css'><link rel='stylesheet' href='court-docket.css?v=20261206-20'></head><body><main class='cd-access-page'><section class='cd-access-card'><div class='cd-access-icon' aria-hidden='true'>↻</div><span class='cd-kicker'>ОФІЦІЙНИЙ ПОРТАЛ · HTTP 503</span><h1>Портал тимчасово оновлюється</h1><p>Проводяться планові технічні роботи. Спробуйте відкрити сторінку трохи пізніше.</p><a class='cd-btn primary' href='index.php'>Оновити сторінку</a></section></main></body></html>");
    }
}
