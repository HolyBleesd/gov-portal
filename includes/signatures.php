<?php
/**
 * includes/signatures.php — workflow підписання документів.
 */

if (!function_exists('signature_request')) {

function signature_request(PDO $pdo, string $docType, int $docId, array $signerIds): void {
    try { if (!$pdo->query("SHOW COLUMNS FROM document_signatures LIKE 'signature_path'")->fetch()) $pdo->exec('ALTER TABLE document_signatures ADD COLUMN signature_path VARCHAR(255) NULL'); } catch (Throwable $e) { error_log('Signature image migration failed: ' . $e->getMessage()); }
    $signerIds = array_unique(array_filter(array_map('intval', $signerIds)));
    if (empty($signerIds)) return;
    $stmt = $pdo->prepare("INSERT IGNORE INTO document_signatures (document_type, document_id, signer_id, status) VALUES (?, ?, ?, 'pending')");
    foreach ($signerIds as $sid) $stmt->execute([$docType, $docId, $sid]);
}

function signature_status(PDO $pdo, string $docType, int $docId): array {
    try {
        $stmt = $pdo->prepare("SELECT s.*, u.username FROM document_signatures s JOIN users u ON s.signer_id = u.id WHERE s.document_type = ? AND s.document_id = ? ORDER BY s.created_at ASC");
        $stmt->execute([$docType, $docId]);
        $rows = $stmt->fetchAll();
        $total = count($rows);
        $signed = count(array_filter($rows, fn($r) => $r['status'] === 'signed'));
        $rejected = count(array_filter($rows, fn($r) => $r['status'] === 'rejected'));
        return [
            'rows' => $rows,
            'total' => $total,
            'signed' => $signed,
            'rejected' => $rejected,
            'complete' => $total > 0 && $signed >= $total && $rejected === 0,
            'has_rejection' => $rejected > 0,
        ];
    } catch (PDOException $e) {
        return ['rows' => [], 'total' => 0, 'signed' => 0, 'rejected' => 0, 'complete' => false, 'has_rejection' => false];
    }
}

function signature_action(PDO $pdo, int $signatureId, int $userId, string $action, ?string $comment = null, ?string $signaturePath = null): bool {
    if (!in_array($action, ['signed', 'rejected'], true)) return false;
    try {
        $stmt = $pdo->prepare("UPDATE document_signatures SET status = ?, comment = ?, signature_path = ?, signed_at = NOW() WHERE id = ? AND signer_id = ? AND status = 'pending'");
        $stmt->execute([$action, $comment, $action === 'signed' ? $signaturePath : null, $signatureId, $userId]);
        return $stmt->rowCount() > 0;
    } catch (PDOException $e) { return false; }
}

function signature_sync_document(PDO $pdo, string $docType, int $docId): void {
    $st = signature_status($pdo, $docType, $docId);
    if ($docType === 'decree') {
        try {
            $typeStmt = $pdo->prepare('SELECT doc_type FROM decrees WHERE id=?');
            $typeStmt->execute([$docId]);
            if ($typeStmt->fetchColumn() === 'motion' && $st['signed'] > 0) {
                $pdo->prepare("UPDATE decrees SET workflow_status='signed' WHERE id=?")->execute([$docId]);
                return;
            }
        } catch (Throwable $e) { error_log('Motion signature sync failed: ' . $e->getMessage()); }
    }
    if ($st['has_rejection']) {
        if ($docType === 'decree') {
            try { $pdo->prepare("UPDATE decrees SET workflow_status = 'rejected' WHERE id = ?")->execute([$docId]); } catch (PDOException $e) {}
        }
        return;
    }
    if ($st['complete']) {
        if ($docType === 'decree') {
            try { $pdo->prepare("UPDATE decrees SET workflow_status = 'signed' WHERE id = ?")->execute([$docId]); } catch (PDOException $e) {}
        }
    }
}

function pendingSignaturesFor(PDO $pdo, int $userId): array {
    try {
        $stmt = $pdo->prepare("SELECT * FROM document_signatures WHERE signer_id = ? AND status = 'pending' ORDER BY created_at DESC");
        $stmt->execute([$userId]);
        return $stmt->fetchAll();
    } catch (PDOException $e) { return []; }
}

}
