<?php
if (!function_exists('ensureAttorneyPermissionColumn')) {
    function ensureAttorneyPermissionColumn(PDO $pdo): bool {
        try {
            foreach (['can_manage_attorneys', 'can_revoke_attorneys'] as $permission) {
                $column = $pdo->query("SHOW COLUMNS FROM roles LIKE " . $pdo->quote($permission))->fetch();
                if (!$column) $pdo->exec("ALTER TABLE roles ADD COLUMN `$permission` TINYINT(1) NOT NULL DEFAULT 0");
            }
            return true;
        } catch (PDOException $e) {
            error_log('Attorney role permission migration failed: '.$e->getMessage());
            return false;
        }
    }
}

if (!function_exists('syncAttorneyLicenseRole')) {
    function syncAttorneyLicenseRole(PDO $pdo, int $userId): void {
        if ($userId < 1) return;
        try {
            $license = $pdo->prepare("SELECT 1 FROM attorney_registry WHERE user_id=? AND status='active' AND (approval_until IS NULL OR approval_until>=CURDATE()) LIMIT 1");
            $license->execute([$userId]);
            $isLicensed = (bool)$license->fetchColumn();
            $roleStmt = $pdo->prepare("SELECT id FROM roles WHERE LOWER(TRIM(name))=LOWER(?) ORDER BY id LIMIT 1");
            $roleStmt->execute(['Адвокат']);
            $roleId = (int)($roleStmt->fetchColumn() ?: 0);
            if ($isLicensed && !$roleId) {
                $pdo->prepare('INSERT INTO roles (name) VALUES (?)')->execute(['Адвокат']);
                $roleId = (int)$pdo->lastInsertId();
            }
            if (!$roleId) return;
            if ($isLicensed) {
                $link = $pdo->prepare('SELECT 1 FROM user_roles WHERE user_id=? AND role_id=? LIMIT 1');
                $link->execute([$userId, $roleId]);
                if (!$link->fetchColumn()) $pdo->prepare('INSERT INTO user_roles (user_id,role_id) VALUES (?,?)')->execute([$userId, $roleId]);
            } else {
                $pdo->prepare('DELETE FROM user_roles WHERE user_id=? AND role_id=?')->execute([$userId, $roleId]);
                $pdo->prepare('UPDATE users SET role_id=NULL WHERE id=? AND role_id=?')->execute([$userId, $roleId]);
            }
        } catch (PDOException $e) {
            error_log('Attorney license role sync failed for user '.$userId.': '.$e->getMessage());
        }
    }
}
