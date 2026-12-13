<?php

if (!function_exists('ensureLegalContractsSchema')) {
    function ensureLegalContractsSchema(PDO $pdo): void {
        $pdo->exec("CREATE TABLE IF NOT EXISTS legal_contracts (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            contract_no VARCHAR(48) NULL UNIQUE,
            title VARCHAR(220) NOT NULL,
            party_a_id INT NOT NULL,
            party_b_id INT NOT NULL,
            party_a_name VARCHAR(160) NOT NULL,
            party_b_name VARCHAR(160) NOT NULL,
            terms MEDIUMTEXT NOT NULL,
            status VARCHAR(24) NOT NULL DEFAULT 'awaiting_signature',
            document_hash CHAR(64) NOT NULL,
            party_a_signature_path VARCHAR(255) NULL,
            party_a_signed_at DATETIME NOT NULL,
            party_b_signature_path VARCHAR(255) NULL,
            party_b_signed_at DATETIME NULL,
            terminated_by INT NULL,
            terminated_at DATETIME NULL,
            termination_request_id INT NULL,
            termination_requested_by INT NULL,
            termination_requested_at DATETIME NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            KEY idx_legal_contract_status (status,created_at),
            KEY idx_legal_contract_parties (party_a_id,party_b_id,status)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $pdo->exec("CREATE TABLE IF NOT EXISTS legal_contract_events (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            contract_id INT UNSIGNED NOT NULL,
            event_no VARCHAR(48) NULL UNIQUE,
            event_type VARCHAR(24) NOT NULL,
            title VARCHAR(220) NOT NULL,
            reason MEDIUMTEXT NOT NULL,
            resolution MEDIUMTEXT NOT NULL,
            actor_id INT NOT NULL,
            actor_name VARCHAR(160) NOT NULL,
            actor_signature_path VARCHAR(255) NULL,
            co_signer_id INT NULL,
            co_signer_name VARCHAR(160) NULL,
            co_signer_signature_path VARCHAR(255) NULL,
            co_signed_at DATETIME NULL,
            court_reference VARCHAR(160) NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            KEY idx_legal_contract_event (contract_id,created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        // Earlier versions created partial tables on first use. CREATE IF NOT EXISTS
        // does not update those tables, so bring them forward before page queries run.
        $columns = [
            'legal_contracts' => [
                'contract_no' => 'VARCHAR(48) NULL', 'title' => "VARCHAR(220) NOT NULL DEFAULT ''",
                'party_a_id' => 'INT NOT NULL DEFAULT 0', 'party_b_id' => 'INT NOT NULL DEFAULT 0',
                'party_a_name' => "VARCHAR(160) NOT NULL DEFAULT ''", 'party_b_name' => "VARCHAR(160) NOT NULL DEFAULT ''",
                'terms' => 'MEDIUMTEXT NULL', 'status' => "VARCHAR(24) NOT NULL DEFAULT 'awaiting_signature'",
                'document_hash' => "CHAR(64) NOT NULL DEFAULT ''", 'party_a_signature_path' => 'VARCHAR(255) NULL',
                'party_a_signed_at' => 'DATETIME NULL', 'party_b_signature_path' => 'VARCHAR(255) NULL',
                'party_b_signed_at' => 'DATETIME NULL', 'terminated_by' => 'INT NULL', 'terminated_at' => 'DATETIME NULL',
                'termination_request_id' => 'INT NULL', 'termination_requested_by' => 'INT NULL', 'termination_requested_at' => 'DATETIME NULL',
                'archived_at' => 'DATETIME NULL', 'archive_reason' => 'VARCHAR(255) NULL',
                'expires_at' => 'DATE NULL',
                'created_at' => 'DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP',
                'updated_at' => 'DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP',
            ],
            'legal_contract_events' => [
                'contract_id' => 'INT UNSIGNED NOT NULL DEFAULT 0', 'event_no' => 'VARCHAR(48) NULL',
                'event_type' => "VARCHAR(24) NOT NULL DEFAULT 'note'", 'title' => "VARCHAR(220) NOT NULL DEFAULT ''",
                'reason' => 'MEDIUMTEXT NULL', 'resolution' => 'MEDIUMTEXT NULL', 'actor_id' => 'INT NOT NULL DEFAULT 0',
                'actor_name' => "VARCHAR(160) NOT NULL DEFAULT ''", 'actor_signature_path' => 'VARCHAR(255) NULL',
                'co_signer_id' => 'INT NULL', 'co_signer_name' => 'VARCHAR(160) NULL', 'co_signer_signature_path' => 'VARCHAR(255) NULL',
                'co_signed_at' => 'DATETIME NULL', 'court_reference' => 'VARCHAR(160) NULL',
                'created_at' => 'DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP',
            ],
        ];
        foreach ($columns as $table => $tableColumns) {
            foreach ($tableColumns as $column => $definition) {
                $exists = $pdo->query("SHOW COLUMNS FROM `$table` LIKE " . $pdo->quote($column))->fetch();
                if (!$exists) $pdo->exec("ALTER TABLE `$table` ADD COLUMN `$column` $definition");
            }
        }
        // Keep terminated agreements and agreements of revoked/expired attorneys
        // in a read-only archive. This is idempotent and needs no cron job.
        $pdo->exec("UPDATE legal_contracts SET archived_at=COALESCE(archived_at,terminated_at,NOW()),archive_reason=COALESCE(archive_reason,'Договір припинено') WHERE status='terminated' AND archived_at IS NULL");
        $pdo->exec("UPDATE legal_contracts SET archived_at=NOW(),archive_reason='Строк дії договору завершився' WHERE status='active' AND archived_at IS NULL AND expires_at IS NOT NULL AND expires_at<CURDATE()");
        try {
            $pdo->exec("UPDATE legal_contracts lc JOIN attorney_registry ar ON ar.user_id=lc.party_a_id
                SET lc.archived_at=NOW(),lc.archive_reason=CASE WHEN ar.status='revoked' THEN 'Ліцензію адвоката відкликано' ELSE 'Ліцензія адвоката прострочена або нечинна' END
                WHERE lc.archived_at IS NULL AND (ar.status IN ('revoked','expired') OR (ar.status='active' AND ar.approval_until IS NOT NULL AND ar.approval_until<CURDATE()))");
        } catch (Throwable $e) {
            // The attorney registry may not have been installed on older deployments.
            error_log('Attorney contract archive sync skipped: ' . $e->getMessage());
        }
        try {
            // Revocation removes the current license row after preserving it in this archive.
            $pdo->exec("UPDATE legal_contracts lc JOIN attorney_registry_archive aa ON aa.user_id=lc.party_a_id
                SET lc.archived_at=NOW(),lc.archive_reason=CASE WHEN aa.status='revoked' THEN 'Ліцензію адвоката відкликано' ELSE 'Ліцензія адвоката перенесена до архіву' END
                WHERE lc.archived_at IS NULL AND aa.status IN ('revoked','expired')");
        } catch (Throwable $e) {
            error_log('Archived attorney contract sync skipped: ' . $e->getMessage());
        }
    }
}

if (!function_exists('legal_contract_schema_error_page')) {
    function legal_contract_schema_error_page(): never {
        http_response_code(503);
        header('Content-Type: text/html; charset=utf-8');
        echo '<!doctype html><html lang="uk"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Реєстр договорів</title><link rel="stylesheet" href="style.css"><link rel="stylesheet" href="court-docket.css?v=20261206-20"><main class="cd-page"><section class="cd-panel"><span class="cd-kicker">ДЕРЖАВНИЙ РЕЄСТР</span><h1>Реєстр тимчасово недоступний</h1><p>Не вдалося підготувати схему збереження договорів. Помилку записано до журналу сервера; оновіть сторінку пізніше.</p><a class="cd-btn secondary" href="index.php">На головну</a></section></main></html>';
        exit;
    }
}

if (!function_exists('legal_contract_date')) {
    function legal_contract_date(?string $value): string {
        if (!$value) return '—';
        try {
            return (new DateTimeImmutable($value, new DateTimeZone(date_default_timezone_get())))
                ->setTimezone(new DateTimeZone('Europe/Kyiv'))->format('d.m.Y');
        } catch (Throwable $e) { return '—'; }
    }
}

if (!function_exists('legal_contract_user_is_party')) {
    function legal_contract_user_is_party(array $contract, int $userId): bool {
        return $userId > 0 && ($userId === (int)$contract['party_a_id'] || $userId === (int)$contract['party_b_id']);
    }
}
