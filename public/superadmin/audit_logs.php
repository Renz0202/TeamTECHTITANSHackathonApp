<?php

declare(strict_types=1);

require_once __DIR__ . '/../../app/core/auth.php';
require_once __DIR__ . '/../../app/core/database.php';
require_once __DIR__ . '/_shell.php';

authRequireRole(['admin', 'superadmin']);
$user = authUser();

$logs = db()->query(
    'SELECT a.id, a.action, a.entity_type, a.entity_id, a.ip_address, a.created_at, u.full_name AS actor_name
     FROM audit_logs a
     LEFT JOIN users u ON u.id = a.actor_user_id
     ORDER BY a.id DESC
     LIMIT 300'
)->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Audit Trail & Activity Log | SuperAdmin</title>
    <link rel="stylesheet" href="<?php echo htmlspecialchars(superadminAssetUrl('css/style.css')); ?>">
</head>
<body data-page="audit-logs">
    <?php superadminRenderShellStart($user, 'audit_logs', 'Audit Trail & Activity Log', 'Latest activity records for governance and traceability.'); ?>
        <section class="admin-panel">
            <table class="admin-table">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Time</th>
                        <th>Actor</th>
                        <th>Action</th>
                        <th>Entity</th>
                        <th>IP</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($logs === []): ?>
                        <tr><td colspan="6">No audit logs yet.</td></tr>
                    <?php else: ?>
                        <?php foreach ($logs as $log): ?>
                            <tr>
                                <td><?php echo (int) $log['id']; ?></td>
                                <td><?php echo htmlspecialchars((string) $log['created_at']); ?></td>
                                <td><?php echo htmlspecialchars((string) ($log['actor_name'] ?? 'System')); ?></td>
                                <td><?php echo htmlspecialchars((string) $log['action']); ?></td>
                                <td><?php echo htmlspecialchars((string) $log['entity_type']); ?> #<?php echo htmlspecialchars((string) ($log['entity_id'] ?? '-')); ?></td>
                                <td><?php echo htmlspecialchars((string) ($log['ip_address'] ?? '-')); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </section>
    <?php superadminRenderShellEnd(); ?>
    <script src="../assets/js/alertify-lite.js"></script>
    <script src="../assets/js/app-notify.js"></script>
</body>
</html>

