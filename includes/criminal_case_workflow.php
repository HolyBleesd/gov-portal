<?php
require_once __DIR__ . '/portal_workflows.php';

if (!function_exists('ensureCriminalCaseWorkflowSchema')) {
    function ensureCriminalCaseWorkflowSchema(PDO $pdo): void
    {
        ensurePortalWorkflowSchema($pdo);
        // A criminal case may originate from a filed petition. Keep the link on the
        // criminal case so the petition remains its own record in the civil registry.
        try {
            if (!$pdo->query("SHOW COLUMNS FROM criminal_cases LIKE 'court_docket_id'")->fetch()) {
                $pdo->exec('ALTER TABLE criminal_cases ADD COLUMN court_docket_id INT UNSIGNED NULL, ADD KEY idx_criminal_case_docket (court_docket_id)');
            }
        } catch (Throwable $e) { error_log('Criminal case petition link schema unavailable: '.$e->getMessage()); }
        try {
            if (!$pdo->query("SHOW COLUMNS FROM criminal_cases LIKE 'prosecutor_complaint_id'")->fetch()) {
                $pdo->exec('ALTER TABLE criminal_cases ADD COLUMN prosecutor_complaint_id BIGINT UNSIGNED NULL, ADD UNIQUE KEY idx_criminal_case_prosecutor_complaint (prosecutor_complaint_id)');
            }
        } catch (Throwable $e) { error_log('Criminal case prosecutor complaint link schema unavailable: '.$e->getMessage()); }
        $pdo->exec("CREATE TABLE IF NOT EXISTS criminal_case_documents (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            case_id INT NOT NULL,
            document_no VARCHAR(40) NULL,
            document_type VARCHAR(40) NOT NULL,
            title VARCHAR(240) NOT NULL,
            body LONGTEXT NOT NULL,
            actor_id INT NULL,
            actor_name VARCHAR(160) NOT NULL,
            recipient VARCHAR(200) NULL,
            related_type VARCHAR(40) NULL,
            related_id BIGINT UNSIGNED NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY idx_case_document_no (document_no),
            KEY idx_case_document (case_id,created_at,id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    }

    function currentCaseTransfer(PDO $pdo, int $caseId): ?array
    {
        try {
            $stmt = $pdo->prepare("SELECT t.*,u.username AS assignee_name FROM agency_case_transfers t LEFT JOIN users u ON u.id=t.assigned_user_id WHERE t.case_id=? AND t.status='accepted' ORDER BY t.updated_at DESC,t.id DESC LIMIT 1");
            $stmt->execute([$caseId]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            return $row ?: null;
        } catch (Throwable $e) { return null; }
    }

    function userIsCurrentCaseCustodian(PDO $pdo, array $case, int $userId): bool
    {
        $transfer = currentCaseTransfer($pdo, (int)$case['id']);
        if ($transfer) return (int)($transfer['assigned_user_id'] ?? 0) === $userId;
        return (int)$case['author_id'] === $userId;
    }

    function userIsFormerCaseCreator(PDO $pdo, array $case, int $userId): bool
    {
        return (int)($case['author_id'] ?? 0) === $userId && !userIsCurrentCaseCustodian($pdo, $case, $userId);
    }

    function recordCriminalCaseDocument(PDO $pdo, int $caseId, string $type, string $title, string $body, ?int $actorId = null, ?string $recipient = null, ?string $relatedType = null, ?int $relatedId = null): ?array
    {
        // Schema setup contains CREATE/ALTER TABLE statements. MySQL implicitly
        // commits around DDL, so never run it from inside case-creation transactions.
        // case_create.php prepares this schema before opening its transaction.
        if (!$pdo->inTransaction()) {
            ensureCriminalCaseWorkflowSchema($pdo);
        } else {
            $ready = $pdo->query("SHOW TABLES LIKE 'criminal_case_documents'")->fetchColumn();
            if (!$ready) {
                throw new RuntimeException('Не підготовлена таблиця матеріалів справи. Оновіть сторінку та зверніться до адміністратора.');
            }
        }
        $actorName = 'Системний запис';
        if ($actorId) {
            $stmt = $pdo->prepare('SELECT username FROM users WHERE id=? LIMIT 1');
            $stmt->execute([$actorId]);
            $actorName = (string)($stmt->fetchColumn() ?: $actorName);
        }
        $kyiv = new DateTimeImmutable('now', new DateTimeZone('Europe/Kyiv'));
        $stmt = $pdo->prepare('INSERT INTO criminal_case_documents (case_id,document_type,title,body,actor_id,actor_name,recipient,related_type,related_id,created_at) VALUES (?,?,?,?,?,?,?,?,?,?)');
        $stmt->execute([$caseId, mb_substr($type,0,40), mb_substr($title,0,240), $body, $actorId, mb_substr($actorName,0,160), $recipient, $relatedType, $relatedId, $kyiv->format('Y-m-d H:i:s')]);
        $id = (int)$pdo->lastInsertId();
        $number = 'SA-CASE-' . $kyiv->format('y') . '-' . str_pad((string)$id, 6, '0', STR_PAD_LEFT);
        $pdo->prepare('UPDATE criminal_case_documents SET document_no=? WHERE id=?')->execute([$number,$id]);
        $document=['id'=>$id,'number'=>$number,'title'=>$title,'body'=>$body,'actor_name'=>$actorName,'recipient'=>$recipient,'created_at'=>$kyiv->format('Y-m-d H:i:s')];
        // Mirror case documents to the petition record when this workflow runs in a
        // request that has loaded the court docket service. The criminal case remains
        // the working file; the petition gets the same official paper for reference.
        $isLinkedDecreeRegistration = $relatedType === 'decree' && $type === 'linked_decree';
        if (function_exists('court_create_order') && !in_array($relatedType, ['court_order','petition_order'], true) && !$isLinkedDecreeRegistration) {
            try {
                $link=$pdo->prepare('SELECT c.court_docket_id,d.court_level,c.author_id FROM criminal_cases c LEFT JOIN court_dockets d ON d.id=c.court_docket_id WHERE c.id=?');
                $link->execute([$caseId]); $linkRow=$link->fetch(PDO::FETCH_ASSOC) ?: []; $docketId=(int)($linkRow['court_docket_id']??0);
                if ($docketId>0) {
                    $exists=$pdo->prepare("SELECT id FROM court_orders WHERE docket_id=? AND order_type='case_record_mirror' AND title=? AND terms LIKE ? LIMIT 1");
                    $exists->execute([$docketId,mb_substr($title,0,240),'%'.$number.'%']);
                    if (!$exists->fetchColumn()) {
                        $issuerId=$actorId ?: (int)($linkRow['author_id']??0);
                        if ($issuerId<1) throw new RuntimeException('Немає автора для підпису копії документа.');
                        $mirror=court_create_order($pdo,$docketId,$issuerId,'case_record_mirror',$title,'Офіційний документ кримінальної справи '.$number.'.',$body,'Документ кримінальної справи '.$number.($recipient?' · Адресат: '.$recipient:''),'court',null,null,'active');
                        if (!empty($linkRow['court_level'])) $pdo->prepare('UPDATE court_orders SET court_level=? WHERE id=?')->execute([$linkRow['court_level'],$mirror['id']]);
                        $pdo->prepare('UPDATE court_orders SET terms=CONCAT(COALESCE(terms,\'\'), ?) WHERE id=?')->execute(["\nРеєстраційний номер оригіналу: {$number}",$mirror['id']]);
                    }
                }
            } catch (Throwable $e) { error_log('Petition document mirror failed: '.$e->getMessage()); }
        }
        return $document;
    }
}
