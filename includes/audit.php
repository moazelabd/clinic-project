<?php
declare(strict_types=1);
/** Append one line to the audit log. Never breaks the request if logging fails. */
function audit(PDO $pdo, string $action, string $entity, ?int $entityId = null, string $details = ''): void
{
    try {
        $pdo->prepare('INSERT INTO audit_log (group_id, user_id, action, entity, entity_id, details) VALUES (:g, :u, :a, :e, :i, :d)')
            ->execute([
                ':g' => function_exists('active_group_id') ? active_group_id() : null,
                ':u' => isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null,
                ':a' => $action, ':e' => $entity, ':i' => $entityId,
                ':d' => mb_substr($details, 0, 1000),
            ]);
    } catch (Throwable $e) {
        error_log('audit: ' . $e->getMessage());
    }
}
