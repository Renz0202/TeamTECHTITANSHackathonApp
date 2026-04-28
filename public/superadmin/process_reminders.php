<?php

declare(strict_types=1);

require_once __DIR__ . '/../../app/core/auth.php';
require_once __DIR__ . '/../../app/core/database.php';
require_once __DIR__ . '/../../app/core/audit.php';
require_once __DIR__ . '/../../app/core/system_settings.php';

authRequireRole(['admin', 'superadmin']);
$actor = authUser();

$limit = systemSettingInt('reminder_processing_limit', 200);
if ($limit < 1) {
    $limit = 1;
} elseif ($limit > 1000) {
    $limit = 1000;
}

$pendingStmt = db()->prepare(
    'SELECT id, recipient_user_id, subject_line, body_text
     FROM email_reminders
     WHERE status = :status
     ORDER BY id ASC
     LIMIT :limit'
);
$pendingStmt->bindValue(':status', 'pending');
$pendingStmt->bindValue(':limit', $limit, PDO::PARAM_INT);
$pendingStmt->execute();
$pending = $pendingStmt->fetchAll();

$update = db()->prepare('UPDATE email_reminders SET status = :status, sent_at = NOW() WHERE id = :id');
$sent = 0;

foreach ($pending as $item) {
    // Replace with real email integration (SMTP/API). For now, mark as sent.
    $update->execute([
        'status' => 'sent',
        'id' => (int) $item['id'],
    ]);
    $sent++;
}

auditLog('reminders_processed', 'email_reminder', null, [
    'sent' => $sent,
    'limit' => $limit,
], (int) ($actor['id'] ?? 0));

header('Location: system_settings.php?sent=' . $sent);
exit;
