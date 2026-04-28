<?php

declare(strict_types=1);

require_once __DIR__ . '/../../app/core/auth.php';
require_once __DIR__ . '/../../app/core/database.php';
require_once __DIR__ . '/../../app/core/audit.php';
require_once __DIR__ . '/../../app/core/system_settings.php';

authRequireRole(['admin', 'superadmin']);
$actor = authUser();

$queueEnabled = systemSettingBool('reminder_queue_enabled', true);
if (!$queueEnabled) {
    header('Location: system_settings.php?error=' . urlencode('Reminder queue is disabled in System Settings.'));
    exit;
}

$institutionName = (string) systemSetting('institution_name', 'Global Reciprocal Colleges');
$academicTermLabel = (string) systemSetting('academic_term_label', 'Current Term');

$users = db()->query("SELECT id, full_name, email, role FROM users WHERE role IN ('student','program_head','dean','hr') AND is_active = 1")->fetchAll();

$sql = 'INSERT INTO email_reminders (recipient_user_id, reminder_type, subject_line, body_text, scheduled_at, status)
        VALUES (:recipient_user_id, :reminder_type, :subject_line, :body_text, :scheduled_at, :status)';
$stmt = db()->prepare($sql);

$count = 0;
foreach ($users as $u) {
    $role = (string) ($u['role'] ?? '');
    $subjectLine = $role === 'hr'
        ? $institutionName . ' Reminder: Apply HR final review'
        : $institutionName . ' Reminder: Submit your evaluations';
    $bodyText = $role === 'hr'
        ? 'Please review Dean evaluations and complete the HR final review for ' . $academicTermLabel . '.'
        : 'Please complete your assigned evaluation form for ' . $academicTermLabel . ' before the active period closes.';

    $stmt->execute([
        'recipient_user_id' => (int) $u['id'],
        'reminder_type' => 'evaluation_deadline',
        'subject_line' => $subjectLine,
        'body_text' => $bodyText,
        'scheduled_at' => date('Y-m-d H:i:s'),
        'status' => 'pending',
    ]);
    $count++;
}

auditLog('reminders_scheduled', 'email_reminder', null, [
    'count' => $count,
    'term' => $academicTermLabel,
], (int) ($actor['id'] ?? 0));

header('Location: system_settings.php?queued=' . $count);
exit;
