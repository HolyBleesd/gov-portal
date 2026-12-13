<?php
/** Shared tables for interagency case routing and public document verification. */
if (!function_exists('ensurePortalWorkflowSchema')) {
    function ensurePortalWorkflowSchema(PDO $pdo): void {
        $pdo->exec("CREATE TABLE IF NOT EXISTS agency_case_transfers (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            case_id INT NOT NULL,
            from_agency VARCHAR(80) NOT NULL,
            to_agency VARCHAR(80) NOT NULL,
            requested_by INT NOT NULL,
            assigned_user_id INT NULL,
            due_at DATETIME NULL,
            reason TEXT NOT NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'pending',
            requested_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            KEY idx_transfer_target (to_agency,status,due_at),
            KEY idx_transfer_case (case_id,status),
            KEY idx_transfer_user (assigned_user_id,status)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $pdo->exec("CREATE TABLE IF NOT EXISTS agency_document_requests (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            case_id INT NULL,
            from_agency VARCHAR(80) NOT NULL,
            to_agency VARCHAR(80) NOT NULL,
            requested_by INT NOT NULL,
            assigned_user_id INT NULL,
            document_name VARCHAR(200) NOT NULL,
            reason TEXT NOT NULL,
            due_at DATETIME NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'pending',
            response TEXT NULL,
            response_document_id INT NULL,
            attachment_path VARCHAR(255) NULL,
            attachment_name VARCHAR(255) NULL,
            attachment_mime VARCHAR(100) NULL,
            attachment_size INT UNSIGNED NULL,
            requested_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            KEY idx_doc_request_target (to_agency,status,due_at),
            KEY idx_doc_request_case (case_id),
            KEY idx_doc_request_user (assigned_user_id,status)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $pdo->exec("CREATE TABLE IF NOT EXISTS agency_workflow_events (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            item_type VARCHAR(24) NOT NULL,
            item_id INT UNSIGNED NOT NULL,
            actor_id INT NOT NULL,
            event VARCHAR(40) NOT NULL,
            details TEXT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            KEY idx_workflow_item (item_type,item_id,created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $pdo->exec("CREATE TABLE IF NOT EXISTS public_document_registry (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            verification_code CHAR(32) NOT NULL UNIQUE,
            document_type VARCHAR(30) NOT NULL,
            document_id INT NOT NULL,
            version INT UNSIGNED NOT NULL,
            document_title VARCHAR(255) NOT NULL,
            document_number VARCHAR(100) NULL,
            issuer VARCHAR(120) NOT NULL,
            snapshot LONGTEXT NOT NULL,
            sha256 CHAR(64) NOT NULL,
            registered_by INT NOT NULL,
            registered_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY idx_registry_version (document_type,document_id,version),
            KEY idx_registry_document (document_type,document_id,registered_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        foreach (['response_document_id'=>'INT NULL','attachment_path'=>'VARCHAR(255) NULL','attachment_name'=>'VARCHAR(255) NULL','attachment_mime'=>'VARCHAR(100) NULL','attachment_size'=>'INT UNSIGNED NULL'] as $column=>$definition) {
            $check=$pdo->query('SHOW COLUMNS FROM agency_document_requests LIKE '.$pdo->quote($column));
            if(!$check->fetch())$pdo->exec("ALTER TABLE agency_document_requests ADD COLUMN `$column` $definition");
        }
    }

    function portalWorkflowLog(PDO $pdo, string $type, int $id, int $actor, string $event, ?string $details = null): void {
        $stmt = $pdo->prepare('INSERT INTO agency_workflow_events (item_type,item_id,actor_id,event,details) VALUES (?,?,?,?,?)');
        $stmt->execute([$type, $id, $actor, $event, $details]);
    }

    function userHasAssignedCaseTransfer(PDO $pdo, int $caseId, int $userId): bool {
        try {
            // Only the most recently accepted transfer is the active assignment.
            $stmt = $pdo->prepare("SELECT assigned_user_id FROM agency_case_transfers WHERE case_id=? AND status='accepted' ORDER BY updated_at DESC,id DESC LIMIT 1");
            $stmt->execute([$caseId]);
            $assigned = $stmt->fetchColumn();
            return $assigned !== false && $assigned !== null && (int)$assigned === $userId;
        } catch (PDOException $e) { return false; }
    }

    function portalAgencyTitle(PDO $pdo, string $slug): string {
        $stmt = $pdo->prepare('SELECT title FROM decree_agencies WHERE slug=? LIMIT 1');
        $stmt->execute([$slug]);
        return (string)($stmt->fetchColumn() ?: agency_meta($slug)['title']);
    }
}
