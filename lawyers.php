<?php
require __DIR__ . '/db.php';
require_once __DIR__ . '/includes/agencies.php';
require_once __DIR__ . '/includes/attorney_permissions.php';
$attorneyRolePermissionsReady = ensureAttorneyPermissionColumn($pdo);

$pdo->exec("CREATE TABLE IF NOT EXISTS attorney_registry (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    user_id INT NULL,
    full_name VARCHAR(160) NOT NULL,
    license_no VARCHAR(80) NOT NULL UNIQUE,
    sector VARCHAR(20) NOT NULL DEFAULT 'private',
    agency_slug VARCHAR(80) NULL,
    firm_name VARCHAR(160) NULL,
    specialties VARCHAR(500) NULL,
    public_email VARCHAR(254) NULL,
    public_phone VARCHAR(40) NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'pending',
    bio TEXT NULL,
    created_by INT NOT NULL,
    reviewed_by INT NULL,
    reviewed_at DATETIME NULL,
    decision_number VARCHAR(40) NULL,
    decision_text TEXT NULL,
    approval_until DATE NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_attorney_directory (status, sector, full_name),
    KEY idx_attorney_user (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

$pdo->exec("CREATE TABLE IF NOT EXISTS attorney_registry_archive (
    record_id INT UNSIGNED NOT NULL PRIMARY KEY,
    user_id INT NULL,
    full_name VARCHAR(160) NOT NULL,
    license_no VARCHAR(80) NOT NULL,
    sector VARCHAR(20) NOT NULL,
    agency_slug VARCHAR(80) NULL,
    firm_name VARCHAR(160) NULL,
    specialties VARCHAR(500) NULL,
    public_email VARCHAR(254) NULL,
    public_phone VARCHAR(40) NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'expired',
    bio TEXT NULL,
    created_by INT NOT NULL,
    reviewed_by INT NULL,
    reviewed_at DATETIME NULL,
    decision_number VARCHAR(40) NULL,
    decision_text TEXT NULL,
    approval_until DATE NULL,
    original_created_at DATETIME NOT NULL,
    original_updated_at DATETIME NOT NULL,
    archived_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_attorney_archive_name (full_name),
    KEY idx_attorney_archive_license (license_no)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

foreach ([
    'decision_number' => 'VARCHAR(40) NULL',
    'decision_text' => 'TEXT NULL',
    'approval_until' => 'DATE NULL',
] as $column => $definition) {
    $checkColumn = $pdo->query("SHOW COLUMNS FROM attorney_registry LIKE " . $pdo->quote($column))->fetch();
    if (!$checkColumn) $pdo->exec("ALTER TABLE attorney_registry ADD COLUMN `$column` $definition");
}

$pdo->exec("CREATE TABLE IF NOT EXISTS attorney_registry_decisions (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    record_id INT UNSIGNED NOT NULL,
    decision_number VARCHAR(40) NOT NULL,
    decision_type VARCHAR(20) NOT NULL,
    decision_text TEXT NULL,
    reviewed_by INT NULL,
    reviewed_at DATETIME NOT NULL,
    approval_until DATE NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_attorney_decision_number (decision_number),
    KEY idx_attorney_decision_record (record_id, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

// Preserve the currently stored decision before later decisions replace the legacy fields.
$pdo->exec("INSERT IGNORE INTO attorney_registry_decisions
    (record_id,decision_number,decision_type,decision_text,reviewed_by,reviewed_at,approval_until)
    SELECT id,decision_number,status,decision_text,reviewed_by,COALESCE(reviewed_at,created_at,NOW()),approval_until
    FROM attorney_registry WHERE decision_number IS NOT NULL AND decision_number<>''");
$pdo->exec("INSERT IGNORE INTO attorney_registry_decisions
    (record_id,decision_number,decision_type,decision_text,reviewed_by,reviewed_at,approval_until)
    SELECT record_id,decision_number,status,decision_text,reviewed_by,COALESCE(reviewed_at,original_created_at,NOW()),approval_until
    FROM attorney_registry_archive WHERE decision_number IS NOT NULL AND decision_number<>''");

// Archive expired approvals whenever the registry is visited.
try {
    $expiringUsers = $pdo->query("SELECT DISTINCT user_id FROM attorney_registry WHERE status='active' AND approval_until IS NOT NULL AND approval_until<CURDATE() AND user_id IS NOT NULL")->fetchAll(PDO::FETCH_COLUMN);
    $pdo->beginTransaction();
    $pdo->exec("INSERT IGNORE INTO attorney_registry_archive
        (record_id,user_id,full_name,license_no,sector,agency_slug,firm_name,specialties,public_email,public_phone,status,bio,created_by,reviewed_by,reviewed_at,decision_number,decision_text,approval_until,original_created_at,original_updated_at,archived_at)
        SELECT id,user_id,full_name,license_no,sector,agency_slug,firm_name,specialties,public_email,public_phone,'expired',bio,created_by,reviewed_by,reviewed_at,decision_number,decision_text,approval_until,created_at,updated_at,NOW()
        FROM attorney_registry WHERE status='active' AND approval_until IS NOT NULL AND approval_until<CURDATE()");
    $pdo->exec("UPDATE attorney_registry SET status='expired' WHERE status='active' AND approval_until IS NOT NULL AND approval_until<CURDATE()");
    $pdo->commit();
    foreach ($expiringUsers as $expiredUserId) syncAttorneyLicenseRole($pdo, (int)$expiredUserId);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('Attorney license archive failed: ' . $e->getMessage());
}

$uid = (int)($_SESSION['user_id'] ?? 0);
$canManageRegistry = isLoggedIn() && (isGovernor() || can('can_manage_attorneys'));
$canRevokeLicense = isLoggedIn() && (isGovernor() || ($attorneyRolePermissionsReady && (can('can_revoke_attorneys') || can('can_manage_attorneys'))));
$canViewAttorneyArchive = $canManageRegistry || $canRevokeLicense;
$statuses = [
    'pending' => 'Очікує перевірки',
    'active' => 'Чинний у реєстрі',
    'rejected' => 'Відхилений',
    'suspended' => 'Призупинений',
    'revoked' => 'Анулований',
    'expired' => 'Прострочений',
];
$sectors = ['private' => 'Приватна практика', 'state' => 'Державний адвокат'];
$flash = $_SESSION['lawyer_flash'] ?? null;
unset($_SESSION['lawyer_flash']);
$openLawModal = is_array($flash) && empty($flash['ok']);
$barAssociationLogo = 'https://primary.jwwb.nl/public/y/z/c/temp-vspkvlaaakfdsncolqgt/barassociationlogo.png';
$barAssociationLogoFallback = 'assets/bar-association-logo-transparent.png';


$agencyRows = $pdo->query('SELECT slug,title FROM decree_agencies WHERE is_active=1 ORDER BY title')->fetchAll();
$agencySlugs = array_column($agencyRows, 'slug');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_check($_POST['csrf'] ?? null)) {
        http_response_code(400);
        exit('Недійсний запит. Оновіть сторінку та спробуйте ще раз.');
    }
    $action = (string)($_POST['action'] ?? '');
    $postRedirect = 'lawyers.php';
    try {
        if (in_array($action, ['apply', 'admin_add', 'edit'], true)) {
            if (!isLoggedIn()) throw new RuntimeException('Увійдіть, щоб подати заявку до реєстру.');
            if ($action !== 'apply' && !$canManageRegistry) throw new RuntimeException('Недостатньо прав для керування реєстром.');

            $full = trim((string)($_POST['full_name'] ?? ''));
            $license = strtoupper(trim((string)($_POST['license_no'] ?? '')));
            $sector = (string)($_POST['sector'] ?? 'private');
            $agency = trim((string)($_POST['agency_slug'] ?? ''));
            $firm = trim((string)($_POST['firm_name'] ?? ''));
            $specialties = trim((string)($_POST['specialties'] ?? ''));
            $email = trim((string)($_POST['public_email'] ?? ''));
            $phone = trim((string)($_POST['public_phone'] ?? ''));
            $bio = trim((string)($_POST['bio'] ?? ''));

            if (mb_strlen($full) < 3 || mb_strlen($full) > 160 || !preg_match('/^[A-Z0-9][A-Z0-9.\/_-]{2,79}$/', $license)) {
                throw new RuntimeException('Перевірте ПІБ та номер адвокатської ліцензії.');
            }
            if (!isset($sectors[$sector])) throw new RuntimeException('Оберіть тип адвокатської практики.');
            if ($sector === 'state' && ($agency === '' || !in_array($agency, $agencySlugs, true))) {
                throw new RuntimeException('Для державного адвоката вкажіть чинну установу.');
            }
            if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) throw new RuntimeException('Вкажіть коректну електронну адресу.');
            if (mb_strlen($specialties) > 500 || mb_strlen($bio) > 3000 || mb_strlen($phone) > 40 || mb_strlen($firm) > 160) {
                throw new RuntimeException('Перевищено допустиму довжину одного з полів.');
            }
            $values = [$full, $license, $sector, $sector === 'state' ? $agency : null, $sector === 'private' ? $firm : null, $specialties ?: null, $email ?: null, $phone ?: null, $bio ?: null];

            if ($action === 'edit') {
                $id = (int)($_POST['attorney_id'] ?? 0);
                $currentStatus = $pdo->prepare('SELECT status FROM attorney_registry WHERE id=?');
                $currentStatus->execute([$id]);
                $storedStatus = $currentStatus->fetchColumn();
                if ($storedStatus === false) throw new RuntimeException('Запис адвоката не знайдено.');
                if ($storedStatus === 'expired') throw new RuntimeException('Архівний запис доступний лише для перегляду.');
                $linkedUser = (int)($_POST['user_id'] ?? 0) ?: null;
                if ($linkedUser) {
                    $checkUser = $pdo->prepare('SELECT id FROM users WHERE id=?');
                    $checkUser->execute([$linkedUser]);
                    if (!$checkUser->fetchColumn()) throw new RuntimeException('Обліковий запис не знайдено.');
                }
                $stmt = $pdo->prepare('UPDATE attorney_registry SET full_name=?,license_no=?,sector=?,agency_slug=?,firm_name=?,specialties=?,public_email=?,public_phone=?,bio=?,user_id=? WHERE id=?');
                $stmt->execute([...$values, $linkedUser, $id]);
                $_SESSION['lawyer_flash'] = ['ok' => true, 'text' => 'Запис адвоката оновлено.'];
            } elseif ($action === 'admin_add') {
                $status = 'pending';
                $linkedUser = (int)($_POST['user_id'] ?? 0) ?: null;
                if ($linkedUser) {
                    $check = $pdo->prepare('SELECT id FROM users WHERE id=?');
                    $check->execute([$linkedUser]);
                    if (!$check->fetchColumn()) throw new RuntimeException('Обліковий запис не знайдено.');
                }
                $approvedBy = $status === 'active' ? $uid : null;
                $approvedAt = $status === 'active' ? date('Y-m-d H:i:s') : null;
                $stmt = $pdo->prepare('INSERT INTO attorney_registry (user_id,full_name,license_no,sector,agency_slug,firm_name,specialties,public_email,public_phone,status,bio,created_by,reviewed_by,reviewed_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
                $stmt->execute([$linkedUser, ...array_slice($values, 0, 8), $status, $bio ?: null, $uid, $approvedBy, $approvedAt]);
                $_SESSION['lawyer_flash'] = ['ok' => true, 'text' => 'Запис додано до реєстру.'];
            } else {
                $stmt = $pdo->prepare("INSERT INTO attorney_registry (user_id,full_name,license_no,sector,agency_slug,firm_name,specialties,public_email,public_phone,status,bio,created_by) VALUES (?,?,?,?,?,?,?,?,?,'pending',?,?)");
                $stmt->execute([$uid, ...$values, $uid]);
                $_SESSION['lawyer_flash'] = ['ok' => true, 'text' => 'Заявку подано. Запис з’явиться в загальному реєстрі після перевірки.'];
            }
        } elseif ($action === 'decision') {
            if (!$canManageRegistry) throw new RuntimeException('Недостатньо прав для оформлення рішення.');
            $id = (int)($_POST['attorney_id'] ?? 0);
            $status = (string)($_POST['decision_status'] ?? '');
            $decisionText = trim((string)($_POST['decision_text'] ?? ''));
            $approvalUntil = trim((string)($_POST['approval_until'] ?? ''));
            if ($id < 1 || !in_array($status, ['active', 'rejected'], true)) throw new RuntimeException('Оберіть схвалення або відхилення заяви.');
            if (mb_strlen($decisionText) < 10 || mb_strlen($decisionText) > 3000) throw new RuntimeException('Додайте обґрунтування рішення (від 10 до 3000 символів).');
            if ($status === 'active') {
                $date = DateTime::createFromFormat('Y-m-d', $approvalUntil);
                if (!$date || $date->format('Y-m-d') !== $approvalUntil || $date < new DateTime('today')) throw new RuntimeException('Для схвалення вкажіть дату завершення дії ліцензії не раніше сьогодні.');
            } else {
                $approvalUntil = '';
            }
            $exists = $pdo->prepare('SELECT id,user_id FROM attorney_registry WHERE id=?');
            $exists->execute([$id]);
            $existingRecord = $exists->fetch(PDO::FETCH_ASSOC);
            if (!$existingRecord) throw new RuntimeException('Заявку не знайдено.');
            $isArchived = $pdo->prepare("SELECT id FROM attorney_registry WHERE id=? AND status='expired'");
            $isArchived->execute([$id]);
            if ($isArchived->fetchColumn()) throw new RuntimeException('Архівний запис не можна змінювати або поновлювати цим рішенням.');
            $baseDecisionNumber = 'ADV-' . date('Y') . '-' . str_pad((string)$id, 6, '0', STR_PAD_LEFT);
            $numberStmt = $pdo->prepare('SELECT COUNT(*) FROM attorney_registry_decisions WHERE decision_number LIKE ?');
            $numberStmt->execute([$baseDecisionNumber . '%']);
            $previousDecisions = (int)$numberStmt->fetchColumn();
            $decisionNumber = $baseDecisionNumber . ($previousDecisions > 0 ? '-' . str_pad((string)($previousDecisions + 1), 2, '0', STR_PAD_LEFT) : '');
            $pdo->beginTransaction();
            $stmt = $pdo->prepare('UPDATE attorney_registry SET status=?,reviewed_by=?,reviewed_at=NOW(),decision_number=?,decision_text=?,approval_until=? WHERE id=?');
            $stmt->execute([$status, $uid, $decisionNumber, $decisionText, $approvalUntil !== '' ? $approvalUntil : null, $id]);
            $historyStmt = $pdo->prepare('INSERT INTO attorney_registry_decisions (record_id,decision_number,decision_type,decision_text,reviewed_by,reviewed_at,approval_until) VALUES (?,?,?,?,?,NOW(),?)');
            $historyStmt->execute([$id, $decisionNumber, $status, $decisionText, $uid, $approvalUntil !== '' ? $approvalUntil : null]);
            $pdo->commit();
            if (!empty($existingRecord['user_id'])) syncAttorneyLicenseRole($pdo, (int)$existingRecord['user_id']);
            $_SESSION['lawyer_flash'] = ['ok' => true, 'text' => $status === 'active' ? 'Рішення про схвалення оформлено.' : 'Рішення про відхилення оформлено.'];
        } elseif ($action === 'revoke_license') {
            if (!$canRevokeLicense) throw new RuntimeException('Недостатньо прав для анулювання ліцензії.');
            $id = (int)($_POST['attorney_id'] ?? 0);
            $reason = trim((string)($_POST['revocation_reason'] ?? ''));
            if ($id < 1) throw new RuntimeException('Запис адвоката не знайдено.');
            if (mb_strlen($reason) < 10 || mb_strlen($reason) > 3000) throw new RuntimeException('Вкажіть причину анулювання від 10 до 3000 символів.');

            $pdo->beginTransaction();
            $recordStmt = $pdo->prepare('SELECT id,user_id,full_name,license_no,status FROM attorney_registry WHERE id=? FOR UPDATE');
            $recordStmt->execute([$id]);
            $record = $recordStmt->fetch(PDO::FETCH_ASSOC);
            if (!$record) throw new RuntimeException('Запис адвоката не знайдено.');
            if ($record['status'] !== 'active') throw new RuntimeException('Анулювати можна лише чинну ліцензію.');

            $decisionNumber = 'ADV-ANUL-' . date('Y') . '-' . str_pad((string)$id, 6, '0', STR_PAD_LEFT);
            $decisionText = 'Постановлено анулювати ліцензію №' . $record['license_no'] . ' адвоката ' . $record['full_name'] . ".\n\nПідстава анулювання: " . $reason;
            $previousDecisionStmt = $pdo->prepare("INSERT IGNORE INTO attorney_registry_decisions
                (record_id,decision_number,decision_type,decision_text,reviewed_by,reviewed_at,approval_until)
                SELECT id,decision_number,status,decision_text,reviewed_by,COALESCE(reviewed_at,created_at,NOW()),approval_until
                FROM attorney_registry WHERE id=? AND decision_number IS NOT NULL AND decision_number<>''");
            $previousDecisionStmt->execute([$id]);
            $revocationDecisionStmt = $pdo->prepare("INSERT INTO attorney_registry_decisions
                (record_id,decision_number,decision_type,decision_text,reviewed_by,reviewed_at,approval_until)
                VALUES (?,?,'revoked',?,?,NOW(),NULL)");
            $revocationDecisionStmt->execute([$id, $decisionNumber, $decisionText, $uid]);
            $archiveStmt = $pdo->prepare("INSERT INTO attorney_registry_archive
                (record_id,user_id,full_name,license_no,sector,agency_slug,firm_name,specialties,public_email,public_phone,status,bio,created_by,reviewed_by,reviewed_at,decision_number,decision_text,approval_until,original_created_at,original_updated_at,archived_at)
                SELECT id,user_id,full_name,license_no,sector,agency_slug,firm_name,specialties,public_email,public_phone,'revoked',bio,created_by,?,NOW(),?,?,approval_until,created_at,updated_at,NOW()
                FROM attorney_registry WHERE id=? AND status='active'");
            $archiveStmt->execute([$uid, $decisionNumber, $decisionText, $id]);
            if ($archiveStmt->rowCount() !== 1) throw new RuntimeException('Не вдалося перенести постанову до архіву. Оновіть сторінку та спробуйте ще раз.');

            $deleteStmt = $pdo->prepare("DELETE FROM attorney_registry WHERE id=? AND status='active'");
            $deleteStmt->execute([$id]);
            if ($deleteStmt->rowCount() !== 1) throw new RuntimeException('Запис змінився під час анулювання. Спробуйте ще раз.');
            $pdo->commit();
            if (!empty($record['user_id'])) syncAttorneyLicenseRole($pdo, (int)$record['user_id']);
            log_activity($pdo, $uid, 'revoked', $id, $record['full_name'] . ' · ' . $record['license_no'], 'attorney');
            $_SESSION['lawyer_flash'] = ['ok' => true, 'text' => 'Постанову ' . $decisionNumber . ' оформлено. Ліцензію анульовано, запис перенесено до архіву.'];
            $postRedirect = 'lawyers.php?view=archive&id=' . $id;
        } elseif ($action === 'delete') {
            if (!$canManageRegistry) throw new RuntimeException('Недостатньо прав для видалення запису.');
            $userStmt = $pdo->prepare('SELECT user_id,full_name,status FROM attorney_registry WHERE id=?');
            $userStmt->execute([(int)($_POST['attorney_id'] ?? 0)]);
            $licenseRecord = $userStmt->fetch(PDO::FETCH_ASSOC) ?: [];
            $licenseUserId = (int)($licenseRecord['user_id'] ?? 0);
            if ($licenseUserId > 0 && ($licenseRecord['status'] ?? '') === 'active') {
                require_once __DIR__ . '/includes/legal_contracts.php';
                ensureLegalContractsSchema($pdo);
                $archiveContracts = $pdo->prepare("UPDATE legal_contracts SET archived_at=COALESCE(archived_at,NOW()),archive_reason=COALESCE(archive_reason,'Ліцензійний запис адвоката видалено') WHERE party_a_id=? AND archived_at IS NULL");
                $archiveContracts->execute([$licenseUserId]);
            }
            $stmt = $pdo->prepare('DELETE FROM attorney_registry WHERE id=?');
            $stmt->execute([(int)($_POST['attorney_id'] ?? 0)]);
            if ($licenseUserId) syncAttorneyLicenseRole($pdo, $licenseUserId);
            $_SESSION['lawyer_flash'] = ['ok' => true, 'text' => 'Запис видалено з реєстру.'];
        } else {
            throw new RuntimeException('Невідома дія.');
        }
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('Attorney registry error: ' . $e->getMessage());
        $_SESSION['lawyer_flash'] = ['ok' => false, 'text' => $e instanceof PDOException && (string)$e->getCode() === '23000' ? 'Цей номер ліцензії вже є в реєстрі.' : $e->getMessage()];
    }
    header('Location: ' . $postRedirect);
    exit;
}

$q = trim((string)($_GET['q'] ?? ''));
$sectorFilter = (string)($_GET['sector'] ?? '');
$statusFilter = (string)($_GET['status'] ?? '');
$archiveView = $canViewAttorneyArchive && (($_GET['view'] ?? '') === 'archive' || $statusFilter === 'expired');
$where = [];
$params = [];
if ($archiveView) {
    $where[] = '1=1';
} elseif (!$canManageRegistry) {
    $where[] = "(ar.status='active' OR ar.created_by=? OR ar.user_id=?) AND ar.status<>'expired'";
    $params[] = $uid;
    $params[] = $uid;
} else {
    $where[] = "ar.status<>'expired'";
    if (isset($statuses[$statusFilter]) && $statusFilter !== 'expired') { $where[] = 'ar.status=?'; $params[] = $statusFilter; }
}
if (isset($sectors[$sectorFilter])) { $where[] = 'ar.sector=?'; $params[] = $sectorFilter; }
if ($q !== '') {
    $where[] = '(ar.full_name LIKE ? OR ar.license_no LIKE ? OR ar.firm_name LIKE ? OR ar.specialties LIKE ?)';
    $like = '%' . $q . '%';
    array_push($params, $like, $like, $like, $like);
}
$selectFields = $archiveView
    ? 'ar.*, ar.record_id AS id, ar.original_created_at AS created_at, ar.original_updated_at AS updated_at'
    : 'ar.*';
$sourceTable = $archiveView ? 'attorney_registry_archive' : 'attorney_registry';
$sql = 'SELECT ' . $selectFields . ', COALESCE((SELECT account.id FROM users account WHERE account.id=ar.user_id LIMIT 1),(SELECT MIN(account2.id) FROM users account2 WHERE account2.email=ar.public_email)) AS portal_user_id, reviewer.username AS reviewer_name, reviewer.signature AS reviewer_signature FROM ' . $sourceTable . ' ar LEFT JOIN users reviewer ON reviewer.id=ar.reviewed_by' . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . ($archiveView ? ' ORDER BY ar.archived_at DESC, ar.full_name' : ' ORDER BY CASE ar.status WHEN \'pending\' THEN 0 WHEN \'active\' THEN 1 ELSE 2 END, ar.created_at DESC, ar.full_name') . ' LIMIT 300';
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$lawyers = $stmt->fetchAll();
$lawyerDecisions = [];
$lawyerIds = array_values(array_unique(array_map(static fn($lawyer) => (int)$lawyer['id'], $lawyers)));
if ($lawyerIds) {
    $decisionPlaceholders = implode(',', array_fill(0, count($lawyerIds), '?'));
    $decisionStmt = $pdo->prepare("SELECT d.*, reviewer.username AS reviewer_name, reviewer.signature AS reviewer_signature
        FROM attorney_registry_decisions d LEFT JOIN users reviewer ON reviewer.id=d.reviewed_by
        WHERE d.record_id IN ($decisionPlaceholders) ORDER BY d.record_id ASC,d.id ASC");
    $decisionStmt->execute($lawyerIds);
    foreach ($decisionStmt->fetchAll() as $decision) $lawyerDecisions[(int)$decision['record_id']][] = $decision;
}
foreach ($lawyers as $lawyer) {
    $recordId = (int)$lawyer['id'];
    if (empty($lawyerDecisions[$recordId])) {
        $lawyerDecisions[$recordId] = [[
            'id' => 0,
            'record_id' => $recordId,
            'decision_number' => $lawyer['decision_number'] ?? null,
            'decision_type' => $lawyer['status'],
            'decision_text' => $lawyer['decision_text'] ?? null,
            'reviewed_by' => $lawyer['reviewed_by'] ?? null,
            'reviewed_at' => $lawyer['reviewed_at'] ?: $lawyer['created_at'],
            'approval_until' => $lawyer['approval_until'] ?? null,
            'reviewer_name' => null,
            'reviewer_signature' => null,
        ]];
    }
}
$pendingCount = (int)$pdo->query("SELECT COUNT(*) FROM attorney_registry WHERE status='pending'")->fetchColumn();
$archiveCount = (int)$pdo->query('SELECT COUNT(*) FROM attorney_registry_archive')->fetchColumn();
$registryCount = (int)$pdo->query("SELECT COUNT(*) FROM attorney_registry WHERE status<>'expired'")->fetchColumn();
$registryStats = $pdo->query("SELECT
    SUM(status='active') AS active_count,
    SUM(status='pending') AS pending_count,
    SUM(sector='private' AND status='active') AS private_count,
    SUM(sector='state' AND status='active') AS state_count
    FROM attorney_registry")->fetch() ?: [];
$users = $canManageRegistry ? $pdo->query('SELECT id,username FROM users ORDER BY username LIMIT 500')->fetchAll() : [];
$active = 'lawyers';
$pageTitle = 'Реєстр адвокатів';
$extraHead = '<link rel="stylesheet" href="lawyers-ui.css?v=20261206-20">';
require __DIR__ . '/includes/header.php';
?>
<main class="law-page">
    <header class="law-hero"><div class="law-hero-brand"><img class="law-hero-logo" src="<?= htmlspecialchars($barAssociationLogo) ?>" onerror="this.onerror=null;this.src='<?= htmlspecialchars($barAssociationLogoFallback, ENT_QUOTES) ?>'" alt="Асоціація адвокатів San Andreas"><div><h1><?= $archiveView ? 'Архів адвокатів' : 'Реєстр адвокатів' ?></h1><p>Офіційний перелік державних і приватних адвокатів із перевіркою ліцензій та актуального статусу.</p></div></div><div class="law-hero-actions"><span class="law-count"><?= $archiveView ? $archiveCount . ' в архіві' : count($lawyers) . ' записів' . ($canManageRegistry ? ' · ' . $pendingCount . ' очікують перевірки' : '') ?></span><?php if (!$archiveView && isLoggedIn()): ?><button type="button" class="law-btn law-modal-trigger" data-law-open><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg><span><?= $canManageRegistry ? 'Додати адвоката' : 'Подати запит на реєстрацію' ?></span></button><?php elseif (!$archiveView): ?><a class="law-btn law-modal-trigger" href="auth.php?mode=login"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4M10 17l5-5-5-5M15 12H3"/></svg><span>Увійти, щоб подати запит</span></a><?php endif; ?></div></header>
    <?php if ($canViewAttorneyArchive): ?><nav class="law-view-switch"><a class="<?= !$archiveView ? 'active' : '' ?>" href="lawyers.php">Реєстр <span><?= $registryCount ?></span></a><a class="<?= $archiveView ? 'active' : '' ?>" href="lawyers.php?view=archive">Архів <span><?= $archiveCount ?></span></a></nav><?php endif; ?><?php if ($flash): ?><div class="law-alert <?= empty($flash['ok']) ? 'bad' : '' ?>" role="status"><?= htmlspecialchars($flash['text']) ?></div><?php endif; ?>
    <?php if (!$archiveView): ?><section class="law-metrics" aria-label="Статистика реєстру"><div><span>Чинні ліцензії</span><strong><?= (int)($registryStats['active_count'] ?? 0) ?></strong></div><div><span>Приватна практика</span><strong><?= (int)($registryStats['private_count'] ?? 0) ?></strong></div><div><span>Державні адвокати</span><strong><?= (int)($registryStats['state_count'] ?? 0) ?></strong></div><?php if ($canManageRegistry): ?><div class="is-pending"><span>Очікують перевірки</span><strong><?= $pendingCount ?></strong></div><?php endif; ?></section><?php endif; ?>
    <form class="law-tools" method="get"><?php if ($archiveView): ?><input type="hidden" name="view" value="archive"><?php endif; ?><input type="search" name="q" value="<?= htmlspecialchars($q) ?>" placeholder="Пошук за ПІБ, номером ліцензії або практикою"><select name="sector"><option value="">Усі категорії</option><?php foreach ($sectors as $value => $label): ?><option value="<?= $value ?>" <?= $sectorFilter === $value ? 'selected' : '' ?>><?= htmlspecialchars($label) ?></option><?php endforeach; ?></select><?php if ($canManageRegistry && !$archiveView): ?><select name="status"><option value="">Усі статуси</option><?php foreach ($statuses as $value => $label): if (in_array($value, ['expired', 'revoked'], true)) continue; ?><option value="<?= $value ?>" <?= $statusFilter === $value ? 'selected' : '' ?>><?= htmlspecialchars($label) ?></option><?php endforeach; ?></select><?php endif; ?><button class="law-btn law-search-button" type="submit"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-4-4"/></svg><span>Знайти</span></button><?php if ($q !== '' || $sectorFilter !== '' || $statusFilter !== ''): ?><a class="law-reset" href="lawyers.php<?= $archiveView ? '?view=archive' : '' ?>">Скинути</a><?php endif; ?></form>
    <div class="law-layout"><section class="law-grid" aria-label="Список адвокатів"><div class="law-list-heading"><div><span>ОФІЦІЙНИЙ ПЕРЕЛІК</span><h2><?= $archiveView ? 'Архів ліцензій та рішень' : ($canManageRegistry ? 'Заяви та записи адвокатів' : 'Адвокати та ваші заяви') ?></h2></div><?php if ($canManageRegistry && !$archiveView): ?><span class="law-pending-count"><?= $pendingCount ?> на перевірці</span><?php endif; ?></div>
        <?php if (!$lawyers): ?><div class="law-empty">За цим запитом адвокатів не знайдено.</div><?php endif; ?>
        <?php foreach ($lawyers as $lawyer): $showContactActions = !in_array($lawyer['status'], ['expired', 'revoked'], true); $agencyTitle = '—'; if ($lawyer['agency_slug']) { $agencyTitle = agency_meta($lawyer['agency_slug'])['title'] ?? $lawyer['agency_slug']; } ?>
            <details class="law-card" id="attorney-card-<?= (int)$lawyer['id'] ?>" <?= (int)($_GET['id'] ?? 0) === (int)$lawyer['id'] ? 'open' : '' ?>><summary class="law-card-summary"><div class="law-card-top"><span class="law-card-avatar"><img src="<?= htmlspecialchars($barAssociationLogo) ?>" onerror="this.onerror=null;this.src='<?= htmlspecialchars($barAssociationLogoFallback, ENT_QUOTES) ?>'" alt="Логотип Асоціації адвокатів San Andreas"></span><div><span class="law-card-kicker">Адвокатський реєстр · №<?= (int)$lawyer['id'] ?></span><h2><?= htmlspecialchars($lawyer['full_name']) ?></h2></div><span class="law-kind <?= htmlspecialchars($lawyer['sector']) ?>"><?= $lawyer['sector'] === 'state' ? 'Державний' : 'Приватний' ?></span></div>
                <div class="law-license"><span class="law-license-label">Номер адвокатської ліцензії</span><strong class="law-license-number"><?= htmlspecialchars($lawyer['license_no']) ?></strong><?php if ($lawyer['sector'] === 'state'): ?><small><?= htmlspecialchars($agencyTitle) ?></small><?php elseif ($lawyer['firm_name']): ?><small><?= htmlspecialchars($lawyer['firm_name']) ?></small><?php endif; ?></div>
                <div class="law-card-summary-bottom"><span class="law-state <?= htmlspecialchars($lawyer['status']) ?>"><?= htmlspecialchars($statuses[$lawyer['status']] ?? $lawyer['status']) ?></span><span class="law-open-hint">Відкрити профіль <b><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m7 10 5 5 5-5"/></svg></b></span><button type="button" class="law-edit-trigger" data-law-open data-law-target="lawEditModal<?= (int)$lawyer['id'] ?>" onclick="event.preventDefault();event.stopPropagation()" aria-label="Редагувати дані адвоката" title="Редагувати дані"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m16 4 4 4M4 20l4-.8L19 8a2.1 2.1 0 0 0-3-3L5 16z"/></svg></button></div></summary><div class="law-card-content"><?php if ($lawyer['specialties']): ?><p class="law-specialties"><strong>Спеціалізації</strong><br><?= nl2br(htmlspecialchars($lawyer['specialties'])) ?></p><?php endif; ?>
                <?php if ($lawyer['bio']): ?><p class="law-bio"><?= nl2br(htmlspecialchars($lawyer['bio'])) ?></p><?php endif; ?>
                <div class="law-contact"><span class="law-state <?= htmlspecialchars($lawyer['status']) ?>"><?= htmlspecialchars($statuses[$lawyer['status']] ?? $lawyer['status']) ?></span><?php if ($lawyer['public_email']): ?><a href="mailto:<?= htmlspecialchars($lawyer['public_email']) ?>"><?= htmlspecialchars($lawyer['public_email']) ?></a><?php endif; ?><?php if ($showContactActions && isLoggedIn() && !empty($lawyer['portal_user_id']) && (int)$lawyer['portal_user_id'] !== $uid): ?><a class="law-pec-link" href="mail.php?compose=1&amp;to=<?= (int)$lawyer['portal_user_id'] ?>">Написати через PEC</a><?php endif; ?><?php if ($showContactActions && !isLoggedIn() && !empty($lawyer['portal_user_id'])): ?><a class="law-pec-link" href="auth.php?mode=login">Увійдіть, щоб написати через PEC</a><?php endif; ?><?php if ($showContactActions && empty($lawyer['portal_user_id'])): ?><span class="law-pec-unavailable"><?= $canManageRegistry ? 'PEC не налаштований: відкрийте редагування й прив’яжіть обліковий запис.' : 'Цей профіль ще не пов’язаний з обліковим записом PEC.' ?></span><?php endif; ?><?php if ($lawyer['public_phone']): ?><a href="tel:<?= htmlspecialchars($lawyer['public_phone']) ?>"><?= htmlspecialchars($lawyer['public_phone']) ?></a><?php endif; ?><span class="law-muted">Дата запису: <?= htmlspecialchars(date('d.m.Y', strtotime($lawyer['reviewed_at'] ?: $lawyer['created_at']))) ?></span><?php if (!empty($lawyer['archived_at'])): ?><span class="law-archived-date">Архівовано: <?= htmlspecialchars(date('d.m.Y', strtotime($lawyer['archived_at']))) ?></span><?php endif; ?></div>
                <?php foreach (($lawyerDecisions[(int)$lawyer['id']] ?? []) as $lawyerDecision):
                    $decisionType = (string)($lawyerDecision['decision_type'] ?? $lawyer['status']);
                    $decisionTitles = ['active' => 'РІШЕННЯ ПРО СХВАЛЕННЯ ЛІЦЕНЗІЇ', 'rejected' => 'РІШЕННЯ ПРО ВІДХИЛЕННЯ ЗАЯВИ', 'revoked' => 'ПОСТАНОВА ПРО АНУЛЮВАННЯ ЛІЦЕНЗІЇ', 'expired' => 'ЗАПИС ПРО ЗАВЕРШЕННЯ ДІЇ ЛІЦЕНЗІЇ', 'pending' => 'ЗАЯВА ДО РЕЄСТРУ АДВОКАТІВ'];
                    $decisionTitle = $decisionTitles[$decisionType] ?? 'РІШЕННЯ РЕЄСТРУ АДВОКАТІВ';
                    $decisionDate = $lawyerDecision['reviewed_at'] ?: $lawyer['created_at'];
                    $decisionNumber = (string)($lawyerDecision['decision_number'] ?? '');
                ?>
                <details class="law-decision" id="attorney-<?= (int)$lawyer['id'] ?>-decision-<?= (int)$lawyerDecision['id'] ?>">
                    <summary><?= htmlspecialchars($decisionTitle) ?><?= $decisionNumber !== '' ? ' · № ' . htmlspecialchars($decisionNumber) : ' · Відкрити заяву та статус' ?></summary>
                    <section class="law-paper" id="law-paper-<?= (int)$lawyer['id'] ?>-<?= (int)$lawyerDecision['id'] ?>">
                        <header class="law-paper-head">
                            <img class="law-paper-logo" src="<?= htmlspecialchars($barAssociationLogo) ?>" onerror="this.onerror=null;this.src='<?= htmlspecialchars($barAssociationLogoFallback, ENT_QUOTES) ?>'" alt="Логотип Асоціації адвокатів San Andreas">
                            <div><small>ДЕРЖАВНИЙ РЕЄСТР АДВОКАТІВ</small><h3><?= htmlspecialchars($decisionTitle) ?></h3></div>
                        </header>
                        <div class="law-paper-rule"></div>
                        <div class="law-paper-ref"><span>№ <?= htmlspecialchars($decisionNumber !== '' ? $decisionNumber : ('ЗАЯВА-' . str_pad((string)$lawyer['id'], 6, '0', STR_PAD_LEFT))) ?></span><time><?= htmlspecialchars(date('d.m.Y', strtotime($decisionDate))) ?></time></div>
                        <p><?= $decisionType === 'revoked' ? 'Розглянувши обставини щодо адвоката ' : (in_array($decisionType, ['active', 'rejected'], true) ? 'Розглянувши заяву адвоката ' : 'Відомості щодо адвоката ') ?><strong><?= htmlspecialchars($lawyer['full_name']) ?></strong>, ліцензія № <strong><?= htmlspecialchars($lawyer['license_no']) ?></strong>, реєстраційна комісія <?= $decisionType === 'revoked' ? 'постановила' : 'ухвалила' ?>:</p>
                        <?php if (!empty($lawyerDecision['decision_text'])): ?><blockquote><?= nl2br(htmlspecialchars($lawyerDecision['decision_text'])) ?></blockquote><?php elseif ($decisionType === 'pending'): ?><p>Заяву прийнято та передано на перевірку. Результат розгляду буде оформлено окремим рішенням.</p><?php else: ?><p>Статус запису: <strong><?= htmlspecialchars($statuses[$decisionType] ?? $decisionType) ?></strong>.</p><?php endif; ?>
                        <?php if (in_array($decisionType, ['active', 'expired'], true) && !empty($lawyerDecision['approval_until'])): ?><p class="law-paper-validity"><?= $decisionType === 'expired' ? 'Строк дії ліцензії завершився' : 'Дозвіл чинний до' ?> <strong><?= htmlspecialchars(date('d.m.Y', strtotime($lawyerDecision['approval_until']))) ?></strong>.</p><?php endif; ?>
                        <footer class="law-paper-signatures">
                            <div><span>Голова реєстраційної комісії</span><?php if (!empty($lawyerDecision['reviewer_signature']) && file_exists($lawyerDecision['reviewer_signature'])): ?><img src="<?= htmlspecialchars($lawyerDecision['reviewer_signature']) ?>" alt="Підпис посадової особи"><?php endif; ?><strong><?= htmlspecialchars($lawyerDecision['reviewer_name'] ?: 'Уповноважена особа') ?></strong><time><?= htmlspecialchars(date('d.m.Y', strtotime($decisionDate))) ?></time></div>
                            <div class="law-paper-brand"><img src="<?= htmlspecialchars($barAssociationLogo) ?>" onerror="this.onerror=null;this.src='<?= htmlspecialchars($barAssociationLogoFallback, ENT_QUOTES) ?>'" alt="Логотип Асоціації адвокатів San Andreas"></div>
                        </footer>
                        <div class="law-paper-actions">
                            <button type="button" class="law-print" onclick="printLawDocument(this)"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M7 8V3h10v5M7 17H5a2 2 0 0 1-2-2v-4a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2v4a2 2 0 0 1-2 2h-2M7 14h10v7H7z"/></svg><span>Друкувати бланк</span></button>
                            <?php if ($decisionNumber !== ''): ?><button type="button" class="law-copy" onclick="copyLawDocument(this)"><svg viewBox="0 0 24 24" aria-hidden="true"><rect x="9" y="9" width="13" height="13" rx="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/></svg><span>Копіювати постанову</span></button><?php endif; ?>
                        </div>
                    </section>
                </details>
                <?php endforeach; ?>
                <?php if ($canManageRegistry && !$archiveView): ?><form class="law-decision-form" method="post"><input type="hidden" name="csrf" value="<?= htmlspecialchars(csrf_token()) ?>"><input type="hidden" name="action" value="decision"><input type="hidden" name="attorney_id" value="<?= (int)$lawyer['id'] ?>"><h4>Оформити відповідь</h4><label>Рішення<select name="decision_status" class="law-decision-status"><option value="active">Схвалити заявку</option><option value="rejected">Відхилити заявку</option></select></label><label class="law-validity-field">Дозвіл чинний до<input type="date" name="approval_until" min="<?= date('Y-m-d') ?>" value="<?= date('Y-m-d', strtotime('+1 year')) ?>"></label><label>Текст постанови / обґрунтування<textarea name="decision_text" minlength="10" maxlength="3000" required placeholder="Вкажіть підстави рішення та умови його виконання"></textarea></label><button class="law-btn"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12.5 9.5 17 19 7"/></svg><span>Підписати та оприлюднити рішення</span></button></form><?php endif; ?>
                <?php if ($canRevokeLicense && !$archiveView && $lawyer['status'] === 'active'): ?>
                    <details class="law-revoke">
                        <summary><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3v18M5 8h14M7 8l-3 8h6L7 8Zm10 0-3 8h6l-3-8ZM9 21h6"/></svg><span>Анулювати ліцензію</span></summary>
                        <form class="law-revoke-form" method="post" data-confirm="Анулювати цю ліцензію та перенести запис до архіву? Цю дію не можна скасувати.">
                            <input type="hidden" name="csrf" value="<?= htmlspecialchars(csrf_token()) ?>">
                            <input type="hidden" name="action" value="revoke_license">
                            <input type="hidden" name="attorney_id" value="<?= (int)$lawyer['id'] ?>">
                            <h4>Причина анулювання</h4>
                            <label><textarea name="revocation_reason" minlength="10" maxlength="3000" required placeholder="Опишіть правову та фактичну підставу анулювання"></textarea></label>
                            <button class="law-btn law-revoke-button" type="submit"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12.5 9.5 17 19 7"/></svg><span>Оформити постанову й надіслати в архів</span></button>
                        </form>
                    </details>
                <?php endif; ?>
                </div></details>
                <?php if ($canManageRegistry && !$archiveView): ?>
                    <div class="law-modal law-edit-modal" id="lawEditModal<?= (int)$lawyer['id'] ?>" aria-hidden="true"><button type="button" class="law-modal-backdrop" data-law-close aria-label="Закрити вікно редагування"></button><section class="law-modal-dialog" role="dialog" aria-modal="true" aria-labelledby="lawEditTitle<?= (int)$lawyer['id'] ?>" tabindex="-1"><header class="law-modal-head"><div><span class="law-modal-eyebrow">РЕЄСТР АДВОКАТІВ</span><h2 id="lawEditTitle<?= (int)$lawyer['id'] ?>">Редагувати дані адвоката</h2></div><button type="button" class="law-icon-button" data-law-close aria-label="Закрити" title="Закрити"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m18 6-12 12M6 6l12 12"/></svg></button></header><div class="law-edit-modal-content"><form class="law-form" method="post"><input type="hidden" name="csrf" value="<?= htmlspecialchars(csrf_token()) ?>"><input type="hidden" name="action" value="edit"><input type="hidden" name="attorney_id" value="<?= (int)$lawyer['id'] ?>"><label>Обліковий запис PEC<select name="user_id"><option value="">Не пов’язаний</option><?php foreach ($users as $account): ?><option value="<?= (int)$account['id'] ?>" <?= (int)($lawyer['portal_user_id'] ?? 0) === (int)$account['id'] ? 'selected' : '' ?>><?= htmlspecialchars($account['username']) ?></option><?php endforeach; ?></select></label><label>ПІБ<input name="full_name" maxlength="160" required value="<?= htmlspecialchars($lawyer['full_name'], ENT_QUOTES) ?>"></label><label>Номер ліцензії<input name="license_no" pattern="[A-Za-z0-9][A-Za-z0-9./_-]{2,79}" maxlength="80" required value="<?= htmlspecialchars($lawyer['license_no'], ENT_QUOTES) ?>"></label><label>Тип практики<select name="sector"><option value="private" <?= $lawyer['sector'] === 'private' ? 'selected' : '' ?>>Приватна</option><option value="state" <?= $lawyer['sector'] === 'state' ? 'selected' : '' ?>>Державна</option></select></label><label>Державна установа<select name="agency_slug"><option value="">Не застосовується</option><?php foreach ($agencyRows as $agency): ?><option value="<?= htmlspecialchars($agency['slug']) ?>" <?= $lawyer['agency_slug'] === $agency['slug'] ? 'selected' : '' ?>><?= htmlspecialchars($agency['title']) ?></option><?php endforeach; ?></select></label><label>Фірма або практика<input name="firm_name" maxlength="160" value="<?= htmlspecialchars($lawyer['firm_name'] ?? '', ENT_QUOTES) ?>"></label><label>Спеціалізації<input name="specialties" maxlength="500" value="<?= htmlspecialchars($lawyer['specialties'] ?? '', ENT_QUOTES) ?>"></label><label>Публічний email<input type="email" name="public_email" maxlength="254" value="<?= htmlspecialchars($lawyer['public_email'] ?? '', ENT_QUOTES) ?>"></label><label>Телефон<input name="public_phone" maxlength="40" value="<?= htmlspecialchars($lawyer['public_phone'] ?? '', ENT_QUOTES) ?>"></label><label class="law-wide">Профіль<textarea name="bio" maxlength="3000"><?= htmlspecialchars($lawyer['bio'] ?? '') ?></textarea></label><label>Статус<select name="status"><?php foreach ($statuses as $value => $label): if (in_array($value, ['expired', 'revoked'], true)) continue; ?><option value="<?= $value ?>" <?= $lawyer['status'] === $value ? 'selected' : '' ?>><?= htmlspecialchars($label) ?></option><?php endforeach; ?></select></label><button class="law-btn"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12.5 9.5 17 19 7"/></svg><span>Зберегти зміни</span></button></form><form method="post" data-confirm="Видалити цей запис з реєстру?"><input type="hidden" name="csrf" value="<?= htmlspecialchars(csrf_token()) ?>"><input type="hidden" name="action" value="delete"><input type="hidden" name="attorney_id" value="<?= (int)$lawyer['id'] ?>"><button class="law-btn law-delete"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 7h16M10 11v6M14 11v6M5 7l1 14h12l1-14M9 7V4h6v3"/></svg><span>Видалити запис</span></button></form></div></section></div>
                <?php endif; ?>
        <?php endforeach; ?>
    </section>
    </div>
    <?php if (isLoggedIn() && !$archiveView): ?>
        <div class="law-modal" id="lawEntryModal" aria-hidden="true" data-open="<?= $openLawModal ? '1' : '0' ?>">
            <button type="button" class="law-modal-backdrop" data-law-close aria-label="Закрити вікно"></button>
            <section class="law-modal-dialog" role="dialog" aria-modal="true" aria-labelledby="lawModalTitle" tabindex="-1">
                <header class="law-modal-head"><div><span class="law-modal-eyebrow"><?= $canManageRegistry ? 'КЕРУВАННЯ РЕЄСТРОМ' : 'ЗАЯВА ГРОМАДЯНИНА' ?></span><h2 id="lawModalTitle"><?= $canManageRegistry ? 'Додати адвоката' : 'Запит на реєстрацію адвоката' ?></h2></div><button type="button" class="law-icon-button" data-law-close aria-label="Закрити" title="Закрити"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m18 6-12 12M6 6l12 12"/></svg></button></header>
                <form class="law-form law-modal-form" method="post"><input type="hidden" name="csrf" value="<?= htmlspecialchars(csrf_token()) ?>"><input type="hidden" name="action" value="<?= $canManageRegistry ? 'admin_add' : 'apply' ?>">
                    <div class="law-modal-fields">
                        <label>ПІБ адвоката<input name="full_name" maxlength="160" required autocomplete="name"></label>
                        <label>Номер адвокатської ліцензії<input name="license_no" pattern="[A-Za-z0-9][A-Za-z0-9./_-]{2,79}" maxlength="80" required></label>
                        <label>Тип практики<select id="lawSector" name="sector"><option value="private">Приватна</option><option value="state">Державна</option></select></label>
                        <label id="lawAgencyField" hidden>Державна установа<select name="agency_slug"><option value="">Оберіть установу</option><?php foreach ($agencyRows as $agency): ?><option value="<?= htmlspecialchars($agency['slug']) ?>"><?= htmlspecialchars($agency['title']) ?></option><?php endforeach; ?></select></label>
                        <label id="lawFirmField">Назва фірми або практики<input name="firm_name" maxlength="160"></label>
                        <?php if ($canManageRegistry): ?><label>Обліковий запис<select name="user_id"><option value="">Без привязки</option><?php foreach ($users as $account): ?><option value="<?= (int)$account['id'] ?>"><?= htmlspecialchars($account['username']) ?></option><?php endforeach; ?></select></label><?php endif; ?>
                        <label>Спеціалізації<input name="specialties" maxlength="500" placeholder="Наприклад, кримінальне, цивільне право"></label>
                        <label>Публічний email<input type="email" name="public_email" maxlength="254" autocomplete="email"></label>
                        <label>Публічний телефон<input name="public_phone" maxlength="40" autocomplete="tel"></label>
                        <label class="law-modal-wide">Короткий профіль<textarea name="bio" maxlength="3000" rows="4"></textarea></label>
                    </div>
                    <p class="law-modal-note"><?php if ($canManageRegistry): ?>Після додавання запис зявиться в черзі перевірки. Рішення оформлюється окремо.<?php else: ?>Запит буде передано на перевірку. Після рішення дані зявляться в реєстрі.<?php endif; ?></p>
                    <footer class="law-modal-actions"><button type="button" class="law-btn law-btn-secondary" data-law-close>Скасувати</button><button type="submit" class="law-btn law-btn-primary"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M22 2 11 13M22 2l-7 20-4-9-9-4 20-7Z"/></svg><span><?= $canManageRegistry ? 'Додати адвоката' : 'Надіслати запит' ?></span></button></footer>
                </form>
            </section>
        </div>
    <?php elseif (!isLoggedIn() && !$archiveView): ?>
        <div class="law-login-note"><span>Представникам професії</span><p>Увійдіть в обліковий запис, щоб подати запит на реєстрацію.</p><a class="law-btn law-btn-secondary" href="auth.php?mode=login"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4M10 17l5-5-5-5M15 12H3"/></svg>Увійти</a></div>
    <?php endif; ?>
</main>
<script>
(() => {
    let activeModal = null;
    let lastTrigger = null;
    function openModal(modal, trigger) {
        if (!modal) return;
        activeModal = modal;
        lastTrigger = trigger || document.activeElement;
        modal.classList.add("is-open");
        modal.setAttribute("aria-hidden", "false");
        document.body.classList.add("law-modal-open");
        const dialog = modal.querySelector(".law-modal-dialog");
        if (dialog) dialog.focus();
        const firstField = modal.querySelector("input:not([type=hidden]), select, textarea");
        if (firstField) firstField.focus({ preventScroll: true });
    }
    function closeModal(modal) {
        if (!modal) return;
        modal.classList.remove("is-open");
        modal.setAttribute("aria-hidden", "true");
        activeModal = null;
        document.body.classList.remove("law-modal-open");
        if (lastTrigger && typeof lastTrigger.focus === "function") lastTrigger.focus();
    }
    document.querySelectorAll("[data-law-open]").forEach((trigger) => trigger.addEventListener("click", () => {
        const modalId = trigger.dataset.lawTarget || "lawEntryModal";
        openModal(document.getElementById(modalId), trigger);
    }));
    document.querySelectorAll(".law-modal [data-law-close]").forEach((button) => button.addEventListener("click", () => closeModal(button.closest(".law-modal"))));
    document.addEventListener("keydown", (event) => {
        if (event.key === "Escape" && activeModal) closeModal(activeModal);
    });
    const entryModal = document.getElementById("lawEntryModal");
    if (entryModal?.dataset.open === "1") openModal(entryModal, null);
})();
</script><?php if (isLoggedIn()): ?><script>const lawSector=document.getElementById('lawSector'),lawAgency=document.getElementById('lawAgencyField'),lawFirm=document.getElementById('lawFirmField');if(lawSector){function updateLawSector(){const state=lawSector.value==='state';lawAgency.hidden=!state;lawFirm.hidden=state;lawAgency.querySelector('select').required=state;}lawSector.addEventListener('change',updateLawSector);updateLawSector();}</script><?php endif; ?>
<script>
function printLawDocument(button){const paper=button.closest('.law-paper');if(paper)window.printPortalMaterial(paper)}
async function copyLawDocument(button){
    const paper=button.closest('.law-paper');
    if(!paper)return;
    const original=button.innerHTML;
    button.disabled=true;button.querySelector('span').textContent='Готую зображення…';
    try{
        if(typeof window.html2canvas!=='function'){
            await new Promise((resolve,reject)=>{
                const existing=document.querySelector('script[data-law-html2canvas]');
                if(existing){existing.addEventListener('load',resolve,{once:true});existing.addEventListener('error',reject,{once:true});return;}
                const script=document.createElement('script');script.src='https://cdnjs.cloudflare.com/ajax/libs/html2canvas/1.4.1/html2canvas.min.js';script.dataset.lawHtml2canvas='1';script.onload=resolve;script.onerror=reject;document.head.appendChild(script);
            });
        }
        const canvas=await window.html2canvas(paper,{scale:3,useCORS:true,backgroundColor:'#fff',logging:false,ignoreElements:element=>element.classList?.contains('law-paper-actions')});
        const blob=await new Promise((resolve,reject)=>canvas.toBlob(value=>value?resolve(value):reject(new Error('PNG creation failed')),'image/png'));
        if(!navigator.clipboard?.write||typeof ClipboardItem==='undefined')throw new Error('Image clipboard is unavailable');
        await navigator.clipboard.write([new ClipboardItem({'image/png':blob})]);
        window.showToast('Зображення постанови скопійовано.','success');
    }catch(error){
        window.showToast('Не вдалося скопіювати постанову. Дозвольте доступ до буфера обміну та спробуйте ще раз.','error',4500);
    }finally{button.disabled=false;button.innerHTML=original;}
}
document.querySelectorAll('.law-decision-status').forEach(select=>select.addEventListener('change',()=>{const field=select.closest('form').querySelector('.law-validity-field');field.hidden=select.value!=='active';field.querySelector('input').required=select.value==='active'}));document.querySelectorAll('.law-decision-status').forEach(select=>select.dispatchEvent(new Event('change')));
</script>
<?php require __DIR__ . '/includes/footer.php'; ?>











