<?php
function ensureDecreeCaseLinkSchema(PDO $pdo): bool {
    try {
        foreach (['court_docket_id'=>'INT UNSIGNED NULL','criminal_case_id'=>'INT UNSIGNED NULL','prosecutor_complaint_id'=>'INT UNSIGNED NULL','court_level'=>"VARCHAR(16) NULL"] as $column=>$definition) {
            $check=$pdo->query('SHOW COLUMNS FROM decrees LIKE '.$pdo->quote($column));
            if(!$check->fetch())$pdo->exec("ALTER TABLE decrees ADD COLUMN `$column` $definition");
        }
        return true;
    } catch (Throwable $e) {
        // Case pages must remain readable when the DB account cannot apply this optional migration.
        error_log('Decree case-link schema unavailable: '.$e->getMessage());
        return false;
    }
}
