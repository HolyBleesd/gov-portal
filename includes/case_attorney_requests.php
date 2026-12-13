<?php

if (!function_exists('ensureCaseAttorneyRequestSchema')) {
    function ensureCaseAttorneyRequestSchema(PDO $pdo): void
    {
        $pdo->exec("CREATE TABLE IF NOT EXISTS criminal_case_attorney_requests (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            case_id INT NOT NULL,
            requester_id INT NOT NULL,
            attorney_id INT NOT NULL,
            request_type VARCHAR(24) NOT NULL,
            request_note TEXT NULL,
            status VARCHAR(24) NOT NULL DEFAULT 'pending',
            response_note TEXT NULL,
            acted_at DATETIME NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            KEY idx_case_attorney_request_case (case_id,status,created_at),
            KEY idx_case_attorney_request_recipient (attorney_id,status,created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    }

    function userHasAcceptedCaseAttorneyRequest(PDO $pdo, int $caseId, int $userId): bool
    {
        if ($caseId < 1 || $userId < 1) return false;
        ensureCaseAttorneyRequestSchema($pdo);
        $stmt = $pdo->prepare("SELECT 1 FROM criminal_case_attorney_requests WHERE case_id=? AND attorney_id=? AND status='accepted' LIMIT 1");
        $stmt->execute([$caseId, $userId]);
        return (bool)$stmt->fetchColumn();
    }

}
