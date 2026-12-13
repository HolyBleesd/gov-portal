<?php
function ensureDecreeExecutionSchema(PDO $pdo): void {
    $pdo->exec("CREATE TABLE IF NOT EXISTS decree_execution (
        decree_id INT UNSIGNED NOT NULL PRIMARY KEY,
        status VARCHAR(24) NOT NULL DEFAULT 'under_review',
        assigned_user_id INT NULL,
        due_at DATETIME NULL,
        updated_by INT NULL,
        updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        KEY idx_decree_execution_assignee (assigned_user_id,status)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $pdo->exec("CREATE TABLE IF NOT EXISTS decree_execution_events (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        decree_id INT UNSIGNED NOT NULL,
        actor_id INT NOT NULL,
        old_status VARCHAR(24) NULL,
        new_status VARCHAR(24) NOT NULL,
        assigned_user_id INT NULL,
        due_at DATETIME NULL,
        details TEXT NOT NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        KEY idx_decree_execution_events (decree_id,created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
}

function decree_execution_time(?string $value, string $format='d.m.Y H:i'): string {
    if(!$value)return '—';
    try { return (new DateTimeImmutable($value,new DateTimeZone(date_default_timezone_get())))->setTimezone(new DateTimeZone('Europe/Kyiv'))->format($format); }
    catch(Throwable $e) { return '—'; }
}

function decree_execution_user_matches_agency(PDO $pdo, int $userId, string $agency): bool {
    if(agency_slug_for_user($pdo,$userId)===$agency)return true;
    if($agency!=='government'&&!str_starts_with($agency,'gov_ministry_'))return false;
    if(function_exists('ensureDecreeRolePermissionColumn'))ensureDecreeRolePermissionColumn($pdo);
    $st=$pdo->prepare("SELECT 1 FROM users u LEFT JOIN user_roles ur ON ur.user_id=u.id LEFT JOIN roles r ON r.id=ur.role_id LEFT JOIN roles r2 ON r2.id=u.role_id WHERE u.id=? AND (u.role='governor' OR COALESCE(r.can_post_decree,0)=1 OR COALESCE(r2.can_post_decree,0)=1) LIMIT 1");
    $st->execute([$userId]);
    return (bool)$st->fetchColumn();
}
