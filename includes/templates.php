<?php
/**
 * includes/templates.php — рендеринг шаблонів з {{placeholders}} + {{#if}}.
 */

if (!function_exists('template_render')) {

function template_render(string $template, array $vars): string {
    $template = preg_replace_callback(
        '/\{\{#if\s+([a-zA-Z0-9_]+)\}\}(.*?)(?:\{\{else\}\}(.*?))?\{\{\/if\}\}/s',
        function ($m) use ($vars) {
            $key = $m[1];
            $yes = $m[2] ?? '';
            $no  = $m[3] ?? '';
            return !empty($vars[$key]) ? $yes : $no;
        },
        $template
    );

    return preg_replace_callback('/\{\{\s*([a-zA-Z0-9_]+)\s*\}\}/', function ($m) use ($vars) {
        $key = $m[1];
        return isset($vars[$key]) ? htmlspecialchars((string)$vars[$key], ENT_QUOTES, 'UTF-8') : '';
    }, $template);
}

function template_vars_for_case(PDO $pdo, int $caseId): array {
    try {
        $stmt = $pdo->prepare("SELECT c.*, u.username FROM criminal_cases c JOIN users u ON c.author_id = u.id WHERE c.id = ?");
        $stmt->execute([$caseId]);
        $c = $stmt->fetch();
        if (!$c) return [];
        $kyivNow = !empty($c['created_at'])
            ? (new DateTimeImmutable((string)$c['created_at'], new DateTimeZone(date_default_timezone_get())))->setTimezone(new DateTimeZone('Europe/Kyiv'))
            : new DateTimeImmutable('now', new DateTimeZone('Europe/Kyiv'));
        return [
            'case_number'  => $c['case_number'] ?? '',
            'subject_name' => $c['subject_name'] ?? '',
            'object_name'  => $c['object_name'] ?? '',
            'object_org'   => $c['object_org'] ?? '',
            'articles'     => $c['articles'] ?? '',
            'officer_name' => $c['username'] ?? '',
            'date'         => $kyivNow->format('d.m.Y'),
            'time'         => $kyivNow->format('H:i'),
            'date_time'    => $kyivNow->format('d.m.Y H:i'),
            'author_name'  => $c['username'] ?? '',
            'secret'       => ($c['classification'] === 'secret'),
            'internal'     => ($c['classification'] === 'internal'),
        ];
    } catch (PDOException $e) { return []; }
}

function template_vars_for_decree(?array $decree = null): array {
    $kyivNow = new DateTimeImmutable('now', new DateTimeZone('Europe/Kyiv'));
    $createdAt = !empty($decree['created_at']) ? (new DateTimeImmutable((string)$decree['created_at'], new DateTimeZone(date_default_timezone_get())))->setTimezone(new DateTimeZone('Europe/Kyiv')) : $kyivNow;
    return [
        'date'         => $createdAt->format('d.m.Y'),
        'time'         => $createdAt->format('H:i'),
        'date_time'    => $createdAt->format('d.m.Y H:i'),
        'agency'       => $decree['agency_slug'] ?? '',
        'author_name'  => $decree['username'] ?? ($_SESSION['username'] ?? ''),
        'number'       => $decree['number'] ?? '',
        'secret'       => ($decree['classification'] ?? '') === 'secret',
        'internal'     => ($decree['classification'] ?? '') === 'internal',
    ];
}

}
