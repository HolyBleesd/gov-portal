<?php

if (!function_exists('portal_email_domain_for_roles')) {
    function portal_email_domain_for_roles(array $roleNames, bool $isGovernor = false): string {
        if ($isGovernor) return 'gov.state';

        $names = array_map(static fn($name) => mb_strtolower(trim((string)$name), 'UTF-8'), $roleNames);
        $domains = [
            'fib.state' => ['fib'],
            'gov.state' => ['government', 'gov', 'уряд'],
            'lscsd.state' => ['lscsd', 'lsscd'],
            'ems.state' => ['ems'],
            'lspd.state' => ['lspd'],
            'prosecutor.state' => ['prosecutor', 'прокуратур'],
            'usss.state' => ['usss'],
            'judge.state' => ['judge', 'судд', 'суд'],
            'sang.state' => ['sang', 'national guard', 'san andreas national guard', 'національн'],
        ];

        foreach ($domains as $domain => $needles) {
            foreach ($names as $name) {
                foreach ($needles as $needle) {
                    if (str_contains($name, $needle)) return $domain;
                }
            }
        }
        return 'civil.state';
    }
}

if (!function_exists('portal_email_domain_for_role_id')) {
    function portal_email_domain_for_role_id(PDO $pdo, ?int $roleId): string {
        if (!$roleId) return 'civil.state';
        try {
            $stmt = $pdo->prepare('SELECT name FROM roles WHERE id = ?');
            $stmt->execute([$roleId]);
            $name = $stmt->fetchColumn();
            return $name ? portal_email_domain_for_roles([(string)$name]) : 'civil.state';
        } catch (Throwable $e) {
            error_log('Portal email role lookup failed: ' . $e->getMessage());
            return 'civil.state';
        }
    }
}

if (!function_exists('portal_email_domain_for_user')) {
    function portal_email_domain_for_user(PDO $pdo, int $userId): string {
        if (isset($_SESSION['user_id'], $_SESSION['role']) && (int)$_SESSION['user_id'] === $userId && $_SESSION['role'] === 'governor') {
            return 'gov.state';
        }
        try {
            $stmt = $pdo->prepare('SELECT `role` FROM users WHERE id = ?');
            $stmt->execute([$userId]);
            $isGovernor = $stmt->fetchColumn() === 'governor';
            $roles = function_exists('getUserRoles') ? getUserRoles($pdo, $userId) : [];
            return portal_email_domain_for_roles(array_column($roles, 'name'), $isGovernor);
        } catch (Throwable $e) {
            error_log('Portal email domain lookup failed: ' . $e->getMessage());
            return 'civil.state';
        }
    }
}

if (!function_exists('portal_email_local_part_valid')) {
    function portal_email_local_part_valid(string $localPart): bool {
        return strlen($localPart) <= 64
            && preg_match('/^[a-zA-Z0-9](?:[a-zA-Z0-9._+-]*[a-zA-Z0-9])?$/', $localPart) === 1
            && !str_contains($localPart, '..');
    }
}
