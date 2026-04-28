<?php

declare(strict_types=1);

require_once __DIR__ . '/database.php';

function auditLog(string $action, string $entityType, ?string $entityId = null, array $details = [], ?int $actorUserId = null): void
{
    $sql = 'INSERT INTO audit_logs (actor_user_id, action, entity_type, entity_id, ip_address, user_agent, details_json)
            VALUES (:actor_user_id, :action, :entity_type, :entity_id, :ip_address, :user_agent, :details_json)';

    $stmt = db()->prepare($sql);
    $stmt->execute([
        'actor_user_id' => $actorUserId,
        'action' => $action,
        'entity_type' => $entityType,
        'entity_id' => $entityId,
        'ip_address' => $_SERVER['REMOTE_ADDR'] ?? null,
        'user_agent' => substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255),
        'details_json' => $details !== [] ? json_encode($details, JSON_UNESCAPED_SLASHES) : null,
    ]);
}
