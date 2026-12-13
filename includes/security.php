<?php
/** Shared security helpers for the portal. */

if (!function_exists('security_upload_mimes')) {
    function security_upload_mimes(): array {
        return [
            'jpg' => ['image/jpeg'], 'jpeg' => ['image/jpeg'], 'png' => ['image/png'],
            'gif' => ['image/gif'], 'webp' => ['image/webp'], 'pdf' => ['application/pdf'],
            'doc' => ['application/msword', 'application/x-ole-storage'],
            'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip'],
            'txt' => ['text/plain'], 'mp4' => ['video/mp4'],
        ];
    }

    /** Validate an upload by extension and detected MIME, then save with a random name. */
    function security_store_upload(array $file, array $allowedExtensions, int $maxBytes, string $subdirectory): string {
        if (!preg_match('/^[a-z0-9_-]{1,40}$/D', $subdirectory)) throw new RuntimeException('Некоректна тека завантаження.');
        if (!isset($file['error'], $file['tmp_name'], $file['name'], $file['size']) || $file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
            throw new RuntimeException('Не вдалося отримати завантажений файл.');
        }
        $size = (int)$file['size'];
        if ($size < 1 || $size > $maxBytes) throw new RuntimeException('Файл порожній або перевищує дозволений розмір.');
        $extension = strtolower(pathinfo((string)$file['name'], PATHINFO_EXTENSION));
        $mimeMap = security_upload_mimes();
        if (!in_array($extension, $allowedExtensions, true) || !isset($mimeMap[$extension])) throw new RuntimeException('Тип файлу не дозволено.');
        if (!class_exists('finfo')) throw new RuntimeException('Перевірка типу файлу недоступна на сервері.');
        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime = $finfo->file($file['tmp_name']);
        if (!in_array($mime, $mimeMap[$extension], true)) throw new RuntimeException('Формат файлу не відповідає його вмісту.');
        if (in_array($extension, ['jpg','jpeg','png','gif','webp'], true)) {
            $image = @getimagesize($file['tmp_name']);
            if (!$image || !in_array($image['mime'] ?? '', $mimeMap[$extension], true)) throw new RuntimeException('Зображення не пройшло перевірку.');
        }

        $directory = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . $subdirectory;
        if (!is_dir($directory) && !mkdir($directory, 0750, true) && !is_dir($directory)) throw new RuntimeException('Не вдалося підготувати сховище файлів.');
        $name = bin2hex(random_bytes(24)) . '.' . $extension;
        $absolutePath = $directory . DIRECTORY_SEPARATOR . $name;
        if (!move_uploaded_file($file['tmp_name'], $absolutePath)) throw new RuntimeException('Не вдалося зберегти файл.');
        @chmod($absolutePath, 0640);
        return 'uploads/' . $subdirectory . '/' . $name;
    }

    /** Validate a stored relative upload path before accepting a client-posted reference. */
    function security_is_upload_reference(?string $relativePath, array $allowedExtensions = []): bool {
        if (!$relativePath || str_contains($relativePath, "\0") || str_contains($relativePath, '\\')) return false;
        if (!preg_match('~^uploads/[a-zA-Z0-9_/-]+\.[a-zA-Z0-9]{1,8}$~D', $relativePath)) return false;
        $root = realpath(dirname(__DIR__) . DIRECTORY_SEPARATOR . 'uploads');
        $path = realpath(dirname(__DIR__) . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relativePath));
        if (!$root || !$path || !is_file($path) || !str_starts_with($path, $root . DIRECTORY_SEPARATOR)) return false;
        if ($allowedExtensions && !in_array(strtolower(pathinfo($path, PATHINFO_EXTENSION)), $allowedExtensions, true)) return false;
        return true;
    }

    /** Keep basic formatting while removing active elements and every user supplied attribute. */
    function security_sanitize_rich_html(string $html): string {
        $allowed = ['p','br','b','strong','i','em','u','h2','h3','ul','ol','li','blockquote','span','div','hr'];
        $dropWithContents = ['script','style','iframe','object','embed','svg','math','form','input','button','textarea','select','video','audio'];
        if (!class_exists('DOMDocument')) {
            return nl2br(htmlspecialchars(strip_tags($html), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
        }

        $previous = libxml_use_internal_errors(true);
        $dom = new DOMDocument('1.0', 'UTF-8');
        $dom->loadHTML('<?xml encoding="utf-8" ?><div id="safe-root">' . $html . '</div>', LIBXML_HTML_NODEFDTD | LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        $root = $dom->getElementById('safe-root');
        if (!$root) return htmlspecialchars(strip_tags($html), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        $clean = function (DOMNode $parent) use (&$clean, $allowed, $dropWithContents): void {
            for ($node = $parent->firstChild; $node;) {
                $next = $node->nextSibling;
                if ($node instanceof DOMComment) {
                    $parent->removeChild($node);
                } elseif ($node instanceof DOMElement) {
                    $tag = strtolower($node->tagName);
                    if (in_array($tag, $dropWithContents, true)) {
                        $parent->removeChild($node);
                    } elseif (in_array($tag, $allowed, true)) {
                        while ($node->attributes->length) $node->removeAttributeNode($node->attributes->item(0));
                        $clean($node);
                    } else {
                        $clean($node);
                        while ($node->firstChild) $parent->insertBefore($node->firstChild, $node);
                        $parent->removeChild($node);
                    }
                } elseif ($node instanceof DOMDocumentType || $node instanceof DOMProcessingInstruction) {
                    $parent->removeChild($node);
                }
                $node = $next;
            }
        };
        $clean($root);
        $result = '';
        foreach ($root->childNodes as $child) $result .= $dom->saveHTML($child);
        return $result;
    }

    function security_login_table(PDO $pdo): void {
        static $ready = false;
        if ($ready) return;
        $pdo->exec("CREATE TABLE IF NOT EXISTS security_login_buckets (
            scope VARCHAR(16) NOT NULL,
            bucket_hash CHAR(64) NOT NULL,
            failures SMALLINT UNSIGNED NOT NULL DEFAULT 0,
            window_started DATETIME NOT NULL,
            locked_until DATETIME NULL,
            PRIMARY KEY (scope, bucket_hash),
            KEY idx_security_login_expiry (window_started)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $ready = true;
    }

    function security_login_keys(string $username, string $ip): array {
        $normalized = mb_strtolower(trim($username), 'UTF-8');
        return [
            // Scope account throttling to this client too, so another visitor cannot lock out a target account.
            ['account', hash('sha256', $normalized . "\0" . $ip)],
            ['network', hash('sha256', $ip)],
        ];
    }

    function security_login_is_limited(PDO $pdo, string $username, string $ip): bool {
        try {
            security_login_table($pdo);
            $stmt = $pdo->prepare('SELECT 1 FROM security_login_buckets WHERE scope=? AND bucket_hash=? AND locked_until>NOW() LIMIT 1');
            foreach (security_login_keys($username, $ip) as [$scope, $hash]) {
                $stmt->execute([$scope, $hash]);
                if ($stmt->fetchColumn()) return true;
            }
        } catch (Throwable $e) {
            error_log('Security login throttle unavailable: ' . $e->getMessage());
        }
        return false;
    }

    function security_login_failure(PDO $pdo, string $username, string $ip): void {
        try {
            security_login_table($pdo);
            foreach (security_login_keys($username, $ip) as [$scope, $hash]) {
                $pdo->prepare("INSERT INTO security_login_buckets (scope,bucket_hash,failures,window_started,locked_until) VALUES (?,?,1,NOW(),NULL)
                    ON DUPLICATE KEY UPDATE
                    locked_until=IF(window_started < DATE_SUB(NOW(), INTERVAL 15 MINUTE), NULL, IF(failures >= 7, DATE_ADD(NOW(), INTERVAL 15 MINUTE), locked_until)),
                    failures=IF(window_started < DATE_SUB(NOW(), INTERVAL 15 MINUTE), 1, failures+1),
                    window_started=IF(window_started < DATE_SUB(NOW(), INTERVAL 15 MINUTE), NOW(), window_started)")
                    ->execute([$scope, $hash]);
            }
            if (random_int(1, 100) === 1) $pdo->exec('DELETE FROM security_login_buckets WHERE window_started < DATE_SUB(NOW(), INTERVAL 2 DAY)');
        } catch (Throwable $e) {
            error_log('Security login failure tracking unavailable: ' . $e->getMessage());
        }
    }

    function security_login_success(PDO $pdo, string $username, string $ip): void {
        try {
            security_login_table($pdo);
            $stmt = $pdo->prepare('DELETE FROM security_login_buckets WHERE scope=? AND bucket_hash=?');
            foreach (security_login_keys($username, $ip) as [$scope, $hash]) $stmt->execute([$scope, $hash]);
        } catch (Throwable $e) { error_log('Security login reset unavailable: ' . $e->getMessage()); }
    }
}
