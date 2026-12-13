<?php
/**
 * includes/permissions.php — permissions-based перевірки доступу.
 * Функції в db.php (can, canPostDecree) лишаються для сумісності,
 * але новий код має використовувати can() напряму.
 */

if (!function_exists('can')) {
    // already defined in db.php
}

if (!function_exists('ensureDecreeRolePermissionColumn')) {
    function ensureDecreeRolePermissionColumn(PDO $pdo): bool {
        try {
            if ($pdo->query("SHOW COLUMNS FROM roles LIKE 'can_post_decree'")->fetch()) return true;
            $pdo->exec('ALTER TABLE roles ADD COLUMN can_post_decree TINYINT(1) NOT NULL DEFAULT 0');
            return true;
        } catch (PDOException $e) {
            error_log('Role permission migration failed (can_post_decree): ' . $e->getMessage());
            return false;
        }
    }
}

if (!function_exists('ensureDeleteDecreeRolePermissionColumn')) {
    function ensureDeleteDecreeRolePermissionColumn(PDO $pdo): bool {
        try {
            if ($pdo->query("SHOW COLUMNS FROM roles LIKE 'can_delete_decrees'")->fetch()) return true;
            $pdo->exec('ALTER TABLE roles ADD COLUMN can_delete_decrees TINYINT(1) NOT NULL DEFAULT 0');
            return true;
        } catch (PDOException $e) {
            error_log('Role permission migration failed (can_delete_decrees): ' . $e->getMessage());
            return false;
        }
    }
}

if (!function_exists('ensureCourtRolePermissionColumns')) {
    function ensureCourtRolePermissionColumns(PDO $pdo): bool {
        $columns = [
            'can_receive_court_cases' => 'Прийняття справ до суду',
            'can_send_to_court' => 'Передача справи до суду',
            'can_assign_court_cases' => 'Розподіл справ між суддями',
            'can_review_court_motions' => 'Розгляд і підписання клопотань',
            'can_create_court_cases' => 'Суддівство · сумісність',
            'can_transfer_cases' => 'Передавання справ між установами',
        ];
        try {
            foreach ($columns as $column => $_label) {
                if (!$pdo->query('SHOW COLUMNS FROM roles LIKE ' . $pdo->quote($column))->fetch()) {
                    $pdo->exec("ALTER TABLE roles ADD COLUMN `$column` TINYINT(1) NOT NULL DEFAULT 0");
                }
            }
            return true;
        } catch (Throwable $e) {
            error_log('Court role permission migration failed: ' . $e->getMessage());
            return false;
        }
    }
}

if (!function_exists('ensureAgencyDecreePermissionColumns')) {
    function ensureAgencyDecreePermissionColumns(PDO $pdo): bool {
        $agencies=['government'=>'Уряд','gov_ministry_justice'=>'Міністерство юстиції','gov_ministry_public_safety'=>'Міністерство громадської безпеки','gov_ministry_health'=>'Міністерство охорони здоров’я','gov_ministry_finance'=>'Міністерство фінансів','gov_ministry_infrastructure'=>'Міністерство інфраструктури','attorney_association'=>'Адвокатура','fib'=>'FIB','lspd'=>'LSPD','lscsd'=>'LSCSD','ems'=>'EMS','prosecutor'=>'Прокуратура','usss'=>'USSS','san_guard'=>'Національна гвардія','court'=>'Суд','court_orders'=>'Судові ордери','precedents'=>'Судові прецеденти'];
        try { foreach($agencies as $slug=>$_label){$column='can_post_decree_'.$slug;if(!$pdo->query('SHOW COLUMNS FROM roles LIKE '.$pdo->quote($column))->fetch())$pdo->exec("ALTER TABLE roles ADD COLUMN `$column` TINYINT(1) NOT NULL DEFAULT 0");}foreach(['can_review_prosecutor_complaints'=>'TINYINT(1) NOT NULL DEFAULT 0'] as $column=>$definition){if(!$pdo->query('SHOW COLUMNS FROM roles LIKE '.$pdo->quote($column))->fetch())$pdo->exec("ALTER TABLE roles ADD COLUMN `$column` $definition");} return true; }
        catch(Throwable $e){error_log('Agency decree permission migration failed: '.$e->getMessage());return false;}
    }
}

if (!function_exists('canAny')) {
    /**
     * Повертає true, якщо у користувача є хоча б одне з перелічених прав.
     */
    function canAny(array $permissions): bool {
        foreach ($permissions as $p) {
            if (can($p)) return true;
        }
        return false;
    }
}

if (!function_exists('isCourtJudge')) {
    /**
     * Чи є користувач суддею — за правами, а не за назвою ролі.
     */
    function isCourtJudge(): bool {
        return can('can_judge_cases') || can('can_create_court_cases');
    }
}

if (!function_exists('canReceiveCourtCases')) {
    function canReceiveCourtCases(): bool { return can('can_receive_court_cases') || isGovernor(); }
}
if (!function_exists('canSendCasesToCourt')) {
    function canSendCasesToCourt(): bool { return can('can_send_to_court') || isGovernor(); }
}
if (!function_exists('canReviewCourtMotions')) {
    function canReviewCourtMotions(): bool { return can('can_review_court_motions') || isCourtJudge() || isGovernor(); }
}
if (!function_exists('canAssignCourtCases')) {
    function canAssignCourtCases(): bool { return can('can_assign_court_cases') || isGovernor(); }
}

if (!function_exists('ensureCaseTransferPermissionColumn')) {
    function ensureCaseTransferPermissionColumn(PDO $pdo): bool {
        try {
            if ($pdo->query("SHOW COLUMNS FROM roles LIKE 'can_transfer_cases'")->fetch()) return true;
            $pdo->exec('ALTER TABLE roles ADD COLUMN can_transfer_cases TINYINT(1) NOT NULL DEFAULT 0');
            return true;
        } catch (Throwable $e) {
            error_log('Case transfer permission migration failed: ' . $e->getMessage());
            return false;
        }
    }
}

if (!function_exists('canManageCaseTransfers')) {
    function canManageCaseTransfers(PDO $pdo, ?string $agencySlug = null): bool {
        return isGovernor() || can('can_manage_users') || can('can_transfer_cases')
            || ($agencySlug !== null && canPostDecree($pdo, $agencySlug));
    }
}

if (!function_exists('canViewCases')) {
    function canViewCases(): bool {
        return can('can_view_cases') || can('can_judge_cases') || can('can_create_cases') || can('can_receive_court_cases') || can('can_send_to_court') || can('can_review_court_motions') || isGovernor();
    }
}

if (!function_exists('canCreateCases')) {
    function canCreateCases(): bool {
        return can('can_create_cases') || can('can_send_to_court') || isGovernor();
    }
}

if (!function_exists('canViewPetitions')) {
    function canViewPetitions(): bool {
        return can('can_view_petitions') || can('can_answer_petitions') || isGovernor();
    }
}

if (!function_exists('canAnswerPetitions')) {
    function canAnswerPetitions(): bool {
        return can('can_answer_petitions') || isGovernor();
    }
}

if (!function_exists('canViewDecreeClassification')) {
    /**
     * @param string $classification public|internal|secret
     */
    function canViewDecreeClassification(string $classification, ?string $agencySlug = null): bool {
        if ($classification === 'public') return true;
        if (isGovernor()) return true;
        if (hasRoleName($GLOBALS['pdo'] ?? null, ['Керівник'])) return true;
        if ($classification === 'internal') {
            return $agencySlug ? canPostDecree($GLOBALS['pdo'] ?? null, $agencySlug) : canViewCases();
        }
        if ($classification === 'secret') {
            return false;
        }
        return false;
    }
}
