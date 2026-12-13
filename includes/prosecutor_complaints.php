<?php

if (!function_exists('ensureProsecutorComplaintSchema')) {
    function ensureProsecutorComplaintSchema(PDO $pdo): void
    {
        $pdo->exec("CREATE TABLE IF NOT EXISTS prosecutor_complaints (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            complaint_no VARCHAR(48) NULL UNIQUE,
            source_docket_id INT UNSIGNED NULL,
            submitted_by INT NOT NULL,
            submitter_name VARCHAR(160) NOT NULL,
            subject_name VARCHAR(200) NOT NULL,
            subject_email VARCHAR(254) NULL,
            represented_person_name VARCHAR(160) NULL,
            represented_person_email VARCHAR(254) NULL,
            representation_basis TEXT NULL,
            title VARCHAR(220) NOT NULL,
            facts MEDIUMTEXT NOT NULL,
            motivation MEDIUMTEXT NOT NULL,
            requested_relief MEDIUMTEXT NOT NULL,
            status VARCHAR(32) NOT NULL DEFAULT 'submitted',
            assigned_agency VARCHAR(80) NULL,
            assigned_user_id INT NULL,
            due_at DATETIME NULL,
            decision_no VARCHAR(48) NULL UNIQUE,
            decision_title VARCHAR(220) NULL,
            decision_motivation MEDIUMTEXT NULL,
            decision_resolution MEDIUMTEXT NULL,
            decision_terms MEDIUMTEXT NULL,
            decided_by INT NULL,
            decided_by_name VARCHAR(160) NULL,
            decided_at DATETIME NULL,
            seal_url TEXT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            KEY idx_prosecutor_complaint_status (status,created_at),
            KEY idx_prosecutor_complaint_owner (submitted_by,created_at),
            KEY idx_prosecutor_complaint_docket (source_docket_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        foreach (['category'=>"VARCHAR(32) NOT NULL DEFAULT 'criminal'",'defendant_name'=>'VARCHAR(200) NULL','evidence_json'=>'MEDIUMTEXT NULL'] as $column=>$definition) {
            if (!$pdo->query('SHOW COLUMNS FROM prosecutor_complaints LIKE '.$pdo->quote($column))->fetch()) {
                $pdo->exec("ALTER TABLE prosecutor_complaints ADD COLUMN `$column` $definition");
            }
        }
        $pdo->exec("CREATE TABLE IF NOT EXISTS prosecutor_complaint_links (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            complaint_id BIGINT UNSIGNED NOT NULL,
            link_type VARCHAR(24) NOT NULL,
            linked_id BIGINT UNSIGNED NOT NULL,
            created_by INT NOT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uq_prosecutor_complaint_link (complaint_id,link_type,linked_id),
            KEY idx_prosecutor_complaint_links (complaint_id,created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    }
}
