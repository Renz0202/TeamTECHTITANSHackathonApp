<?php

declare(strict_types=1);

require_once __DIR__ . '/../../app/core/auth.php';
require_once __DIR__ . '/../../app/core/security.php';
require_once __DIR__ . '/../../app/core/database.php';
require_once __DIR__ . '/../../app/core/system_settings.php';
require_once __DIR__ . '/_shell.php';

authRequireRole(['admin', 'superadmin']);
$actor = authUser();
$error = '';
$message = trim((string) ($_GET['message'] ?? ''));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    securityRequireCsrf($_POST['csrf_token'] ?? null);
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'save_settings') {
        if (systemSettingsSave($_POST, (int) ($actor['id'] ?? 0))) {
            header('Location: system_settings.php?message=' . urlencode('System settings saved.'));
            exit;
        }
        $error = systemSettingsLastError() !== '' ? systemSettingsLastError() : 'Unable to save system settings right now.';
    }
}

$settings = systemSettingsAll();
$institutionName = (string) ($settings['institution_name'] ?? 'Global Reciprocal Colleges');
$academicTermLabel = (string) ($settings['academic_term_label'] ?? '');
$evaluationTargetCount = systemSettingInt('evaluation_target_count', 100);
$reminderProcessingLimit = systemSettingInt('reminder_processing_limit', 200);
$reminderQueueEnabled = systemSettingBool('reminder_queue_enabled', true);
$studentAnonymityEnabled = systemSettingBool('student_anonymity_enabled', true);
$auditTrailEnabled = systemSettingBool('audit_trail_enabled', true);
$aiFeaturesEnabled = systemSettingBool('ai_features_enabled', true);
$aiModel = (string) ($settings['ai_model'] ?? 'gpt-4.1-mini');
$aiTemperature = number_format(systemSettingFloat('ai_temperature', 0.2), 2, '.', '');
$aiMaxOutputTokens = systemSettingInt('ai_max_output_tokens', 700);
$openAiKeyStored = trim((string) ($settings['openai_api_key'] ?? '')) !== '';
$smtpEnabled = systemSettingBool('smtp_enabled', false);
$smtpHost = (string) ($settings['smtp_host'] ?? '');
$smtpPort = systemSettingInt('smtp_port', 587);
$smtpSecurity = strtolower((string) ($settings['smtp_security'] ?? 'tls'));
if (!in_array($smtpSecurity, ['none', 'tls', 'ssl'], true)) {
    $smtpSecurity = 'tls';
}
$smtpUsername = (string) ($settings['smtp_username'] ?? '');
$smtpPasswordStored = trim((string) ($settings['smtp_password'] ?? '')) !== '';
$smtpFromEmail = (string) ($settings['smtp_from_email'] ?? '');
$smtpFromName = (string) ($settings['smtp_from_name'] ?? APP_NAME);

$pendingReminders = db()->query("SELECT COUNT(*) AS c FROM email_reminders WHERE status = 'pending'")->fetch();
$recentScheduled = db()->query("SELECT id, reminder_type, subject_line, scheduled_at, status FROM email_reminders ORDER BY id DESC LIMIT 20")->fetchAll();
$queuedNow = (int) ($_GET['queued'] ?? 0);
$sentNow = (int) ($_GET['sent'] ?? 0);
$actionError = trim((string) ($_GET['error'] ?? ''));
$csrf = securityCsrfToken();
?>
<!DOCTYPE html>
<html lang="en">
<head>
	<meta charset="UTF-8">
	<meta name="viewport" content="width=device-width, initial-scale=1.0">
	<title>System Settings | SuperAdmin</title>
	<link rel="stylesheet" href="<?php echo htmlspecialchars(superadminAssetUrl('css/style.css')); ?>">
</head>
<body data-page="system-settings">
	<?php superadminRenderShellStart($actor, 'system_settings', 'System Settings', 'Configure core platform behavior and reminder processing.'); ?>
		<?php if ($message !== ''): ?><p class="alert alert-success"><?php echo htmlspecialchars($message); ?></p><?php endif; ?>
		<?php if ($error !== ''): ?><p class="alert"><?php echo htmlspecialchars($error); ?></p><?php endif; ?>
		<?php if ($actionError !== ''): ?><p class="alert"><?php echo htmlspecialchars($actionError); ?></p><?php endif; ?>

		<section class="admin-panel">
			<h2>General Settings</h2>
			<form method="post" class="eval-panel" data-confirm="Save system settings now?">
				<input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf); ?>">
				<input type="hidden" name="action" value="save_settings">

				<div class="eval-field">
					<label for="institution_name">Institution Name</label>
					<input id="institution_name" type="text" name="institution_name" maxlength="150" required value="<?php echo htmlspecialchars($institutionName); ?>">
				</div>

				<div class="eval-field">
					<label for="academic_term_label">Academic Term Label</label>
					<input id="academic_term_label" type="text" name="academic_term_label" maxlength="80" required value="<?php echo htmlspecialchars($academicTermLabel); ?>" placeholder="e.g., 2026-2027">
				</div>

				<div class="eval-field">
					<label for="evaluation_target_count">Evaluation Target Count</label>
					<input id="evaluation_target_count" type="number" min="1" max="100000" step="1" name="evaluation_target_count" required value="<?php echo (int) $evaluationTargetCount; ?>">
				</div>

				<div class="eval-field">
					<label for="reminder_processing_limit">Reminder Processing Limit (per run)</label>
					<input id="reminder_processing_limit" type="number" min="1" max="1000" step="1" name="reminder_processing_limit" required value="<?php echo (int) $reminderProcessingLimit; ?>">
				</div>

				<div class="eval-field">
					<input type="hidden" name="student_anonymity_enabled" value="0">
					<label for="student_anonymity_enabled">
						<input id="student_anonymity_enabled" type="checkbox" name="student_anonymity_enabled" value="1" <?php echo $studentAnonymityEnabled ? 'checked' : ''; ?>>
						Enable Student Anonymity
					</label>
				</div>

				<div class="eval-field">
					<input type="hidden" name="audit_trail_enabled" value="0">
					<label for="audit_trail_enabled">
						<input id="audit_trail_enabled" type="checkbox" name="audit_trail_enabled" value="1" <?php echo $auditTrailEnabled ? 'checked' : ''; ?>>
						Enable Audit Trail
					</label>
				</div>

				<div class="eval-field">
					<input type="hidden" name="reminder_queue_enabled" value="0">
					<label for="reminder_queue_enabled">
						<input id="reminder_queue_enabled" type="checkbox" name="reminder_queue_enabled" value="1" <?php echo $reminderQueueEnabled ? 'checked' : ''; ?>>
						Enable Reminder Queue Actions
					</label>
				</div>

				<h3>Email (SMTP) Settings</h3>

				<div class="eval-field">
					<input type="hidden" name="smtp_enabled" value="0">
					<label for="smtp_enabled">
						<input id="smtp_enabled" type="checkbox" name="smtp_enabled" value="1" <?php echo $smtpEnabled ? 'checked' : ''; ?>>
						Enable SMTP for outgoing emails (forgot-password, reminders, notifications)
					</label>
				</div>

				<div class="eval-field">
					<label for="smtp_host">SMTP Host</label>
					<input id="smtp_host" type="text" name="smtp_host" maxlength="190" value="<?php echo htmlspecialchars($smtpHost); ?>" placeholder="e.g., smtp.gmail.com">
					<small>For Gmail, use <strong>smtp.gmail.com</strong>.</small>
				</div>

				<div class="eval-field">
					<label for="smtp_port">SMTP Port</label>
					<input id="smtp_port" type="number" name="smtp_port" min="1" max="65535" step="1" value="<?php echo (int) $smtpPort; ?>">
				</div>

				<div class="eval-field">
					<label for="smtp_security">SMTP Security</label>
					<select id="smtp_security" name="smtp_security">
						<option value="none" <?php echo $smtpSecurity === 'none' ? 'selected' : ''; ?>>None</option>
						<option value="tls" <?php echo $smtpSecurity === 'tls' ? 'selected' : ''; ?>>TLS (STARTTLS)</option>
						<option value="ssl" <?php echo $smtpSecurity === 'ssl' ? 'selected' : ''; ?>>SSL (Implicit)</option>
					</select>
					<small>Gmail usually works with TLS on port 587.</small>
				</div>

				<div class="eval-field">
					<label for="smtp_username">SMTP Username (optional)</label>
					<input id="smtp_username" type="text" name="smtp_username" maxlength="190" value="<?php echo htmlspecialchars($smtpUsername); ?>" placeholder="e.g., your@email.com">
					<small>For Gmail, enter the full Gmail address.</small>
				</div>

				<div class="eval-field">
					<label for="smtp_password">SMTP Password / App Password</label>
					<input id="smtp_password" type="password" name="smtp_password" maxlength="500" value="" placeholder="<?php echo $smtpPasswordStored ? 'Stored password detected. Leave blank to keep it.' : 'Enter SMTP password'; ?>">
					<small><?php echo $smtpPasswordStored ? 'A password is currently saved. Enter a new one only to replace it.' : 'For Gmail, this must be a Google App Password, not your normal Gmail password.'; ?></small>
				</div>

				<div class="eval-field">
					<div class="alert">
						<strong>Gmail setup:</strong> turn on 2-Step Verification in Google Account, create an App Password, then use that App Password here.
					</div>
				</div>

				<div class="eval-field">
					<input type="hidden" name="clear_smtp_password" value="0">
					<label for="clear_smtp_password">
						<input id="clear_smtp_password" type="checkbox" name="clear_smtp_password" value="1">
						Clear stored SMTP password on save
					</label>
				</div>

				<div class="eval-field">
					<label for="smtp_from_email">From Email</label>
					<input id="smtp_from_email" type="email" name="smtp_from_email" maxlength="190" value="<?php echo htmlspecialchars($smtpFromEmail); ?>" placeholder="no-reply@yourdomain.com">
				</div>

				<div class="eval-field">
					<label for="smtp_from_name">From Name</label>
					<input id="smtp_from_name" type="text" name="smtp_from_name" maxlength="120" value="<?php echo htmlspecialchars($smtpFromName); ?>" placeholder="Global Reciprocal Colleges Evaluation">
				</div>

				<h3>AI Insight Settings</h3>

				<div class="eval-field">
					<input type="hidden" name="ai_features_enabled" value="0">
					<label for="ai_features_enabled">
						<input id="ai_features_enabled" type="checkbox" name="ai_features_enabled" value="1" <?php echo $aiFeaturesEnabled ? 'checked' : ''; ?>>
						Enable AI Generated Insights
					</label>
				</div>

				<div class="eval-field">
					<label for="ai_model">AI Model</label>
					<input id="ai_model" type="text" name="ai_model" maxlength="120" required value="<?php echo htmlspecialchars($aiModel); ?>" placeholder="e.g., gpt-4.1-mini">
				</div>

				<div class="eval-field">
					<label for="openai_api_key">OpenAI API Key (optional)</label>
					<input id="openai_api_key" type="password" name="openai_api_key" maxlength="500" value="" placeholder="<?php echo $openAiKeyStored ? 'Stored key detected. Leave blank to keep it.' : 'sk-...'; ?>">
					<small><?php echo $openAiKeyStored ? 'A key is currently saved. Enter a new key only if you want to replace it.' : 'No key saved yet. If blank, the system uses rule-based fallback insights.'; ?></small>
				</div>

				<div class="eval-field">
					<input type="hidden" name="clear_openai_api_key" value="0">
					<label for="clear_openai_api_key">
						<input id="clear_openai_api_key" type="checkbox" name="clear_openai_api_key" value="1">
						Clear stored OpenAI API key on save
					</label>
				</div>

				<div class="eval-field">
					<label for="ai_temperature">AI Temperature (0 to 2)</label>
					<input id="ai_temperature" type="number" step="0.01" min="0" max="2" name="ai_temperature" required value="<?php echo htmlspecialchars($aiTemperature); ?>">
				</div>

				<div class="eval-field">
					<label for="ai_max_output_tokens">AI Max Output Tokens (100 to 4000)</label>
					<input id="ai_max_output_tokens" type="number" min="100" max="4000" step="1" name="ai_max_output_tokens" required value="<?php echo (int) $aiMaxOutputTokens; ?>">
				</div>

				<div class="admin-actions">
					<button type="submit">Save System Settings</button>
				</div>
			</form>
		</section>

		<section class="admin-panel">
			<h2>Reminder Queue Controls</h2>
			<p>Manage reminder queueing and processing for pending evaluators.</p>
			<p>Institution: <strong><?php echo htmlspecialchars($institutionName); ?></strong></p>
			<p>Current term: <strong><?php echo htmlspecialchars($academicTermLabel); ?></strong></p>
			<p>Evaluation target: <strong><?php echo (int) $evaluationTargetCount; ?></strong></p>
			<p>Pending email reminders: <strong><?php echo (int) ($pendingReminders['c'] ?? 0); ?></strong></p>
			<?php if ($queuedNow > 0): ?><p>Queued reminders: <strong><?php echo $queuedNow; ?></strong></p><?php endif; ?>
			<?php if ($sentNow > 0): ?><p>Processed reminders: <strong><?php echo $sentNow; ?></strong></p><?php endif; ?>
			<p class="admin-actions">
				<?php if ($reminderQueueEnabled): ?>
					<a class="logout-link js-settings-action" data-action="queue" href="schedule_reminders.php">Queue Reminders</a>
				<?php else: ?>
					<span class="logout-link disabled-link">Queue Reminders (Disabled)</span>
				<?php endif; ?>
				<a class="logout-link js-settings-action" data-action="process" href="process_reminders.php">Process Pending Reminders</a>
			</p>
		</section>

		<section class="admin-panel">
			<h2>Recent Reminder Queue</h2>
			<table class="admin-table">
				<thead>
					<tr>
						<th>ID</th>
						<th>Type</th>
						<th>Subject</th>
						<th>Schedule</th>
						<th>Status</th>
					</tr>
				</thead>
				<tbody>
					<?php if ($recentScheduled === []): ?>
						<tr><td colspan="5">No reminders queued yet.</td></tr>
					<?php else: ?>
						<?php foreach ($recentScheduled as $item): ?>
							<tr>
								<td><?php echo (int) $item['id']; ?></td>
								<td><?php echo htmlspecialchars((string) $item['reminder_type']); ?></td>
								<td><?php echo htmlspecialchars((string) $item['subject_line']); ?></td>
								<td><?php echo htmlspecialchars((string) $item['scheduled_at']); ?></td>
								<td><?php echo htmlspecialchars((string) $item['status']); ?></td>
							</tr>
						<?php endforeach; ?>
					<?php endif; ?>
				</tbody>
			</table>
		</section>
	<?php superadminRenderShellEnd(); ?>
	<script src="../assets/js/system_settings.js"></script>
    <script src="../assets/js/alertify-lite.js"></script>
    <script src="../assets/js/app-notify.js"></script>
</body>
</html>


