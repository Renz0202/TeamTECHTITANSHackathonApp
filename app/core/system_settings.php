<?php

declare(strict_types=1);

require_once __DIR__ . '/database.php';
require_once __DIR__ . '/audit.php';
require_once __DIR__ . '/../config/config.php';

function systemSettingsSetLastError(string $message): void
{
    $GLOBALS['system_settings_last_error'] = $message;
}

function systemSettingsLastError(): string
{
    $value = $GLOBALS['system_settings_last_error'] ?? '';
    return is_string($value) ? $value : '';
}

function systemSettingsDefaults(): array
{
    $year = (int) date('Y');
    return [
        'institution_name' => 'Global Reciprocal Colleges',
        'academic_term_label' => $year . '-' . ($year + 1),
        'evaluation_target_count' => '100',
        'reminder_processing_limit' => '200',
        'reminder_queue_enabled' => '1',
        'student_anonymity_enabled' => '1',
        'audit_trail_enabled' => '1',
        'ai_features_enabled' => '1',
        'ai_model' => 'gpt-4.1-mini',
        'openai_api_key' => '',
        'ai_temperature' => '0.2',
        'ai_max_output_tokens' => '700',
        'smtp_enabled' => '0',
        'smtp_host' => '',
        'smtp_port' => '587',
        'smtp_security' => 'tls',
        'smtp_username' => '',
        'smtp_password' => '',
        'smtp_from_email' => '',
        'smtp_from_name' => APP_NAME,
    ];
}

function systemSettingsEnsureSeeded(): void
{
    $defaults = systemSettingsDefaults();
    $stmt = db()->prepare(
        'INSERT INTO system_settings (setting_key, setting_value)
         VALUES (:setting_key, :setting_value)
         ON DUPLICATE KEY UPDATE setting_key = setting_key'
    );

    foreach ($defaults as $key => $value) {
        $stmt->execute([
            'setting_key' => $key,
            'setting_value' => $value,
        ]);
    }
}

function systemSettingsAll(): array
{
    systemSettingsEnsureSeeded();

    $defaults = systemSettingsDefaults();
    $rows = db()->query('SELECT setting_key, setting_value FROM system_settings')->fetchAll();
    foreach ($rows as $row) {
        $key = (string) ($row['setting_key'] ?? '');
        if ($key === '') {
            continue;
        }
        $defaults[$key] = (string) ($row['setting_value'] ?? '');
    }

    return $defaults;
}

function systemSetting(string $key, ?string $fallback = null): ?string
{
    $all = systemSettingsAll();
    if (array_key_exists($key, $all)) {
        return (string) $all[$key];
    }
    return $fallback;
}

function systemSettingInt(string $key, int $fallback = 0): int
{
    $value = systemSetting($key);
    if ($value === null || !is_numeric($value)) {
        return $fallback;
    }
    return (int) round((float) $value);
}

function systemSettingBool(string $key, bool $fallback = false): bool
{
    $value = systemSetting($key);
    if ($value === null) {
        return $fallback;
    }
    return in_array($value, ['1', 'true', 'yes', 'on'], true);
}

function systemSettingFloat(string $key, float $fallback = 0.0): float
{
    $value = systemSetting($key);
    if ($value === null || !is_numeric($value)) {
        return $fallback;
    }
    return (float) $value;
}

function systemSettingsIsSensitiveKey(string $key): bool
{
    return in_array($key, ['openai_api_key', 'smtp_password'], true);
}

function systemSettingsMaskValue(?string $value): ?string
{
    if ($value === null || $value === '') {
        return $value;
    }

    $length = mb_strlen($value);
    if ($length <= 8) {
        return str_repeat('*', $length);
    }

    $head = mb_substr($value, 0, 4);
    $tail = mb_substr($value, -4);
    return $head . str_repeat('*', max(0, $length - 8)) . $tail;
}

function systemSettingsSave(array $input, int $actorUserId): bool
{
    systemSettingsSetLastError('');

    $institutionName = trim((string) ($input['institution_name'] ?? ''));
    $academicTermLabel = trim((string) ($input['academic_term_label'] ?? ''));
    $evaluationTargetRaw = trim((string) ($input['evaluation_target_count'] ?? ''));
    $reminderLimitRaw = trim((string) ($input['reminder_processing_limit'] ?? ''));

    if ($institutionName === '') {
        systemSettingsSetLastError('Institution name is required.');
        return false;
    }
    if (mb_strlen($institutionName) > 150) {
        systemSettingsSetLastError('Institution name must be 150 characters or less.');
        return false;
    }
    if ($academicTermLabel === '') {
        systemSettingsSetLastError('Academic term label is required.');
        return false;
    }
    if (mb_strlen($academicTermLabel) > 80) {
        systemSettingsSetLastError('Academic term label must be 80 characters or less.');
        return false;
    }
    if (!ctype_digit($evaluationTargetRaw)) {
        systemSettingsSetLastError('Evaluation target count must be a whole number.');
        return false;
    }
    if (!ctype_digit($reminderLimitRaw)) {
        systemSettingsSetLastError('Reminder processing limit must be a whole number.');
        return false;
    }

    $evaluationTarget = (int) $evaluationTargetRaw;
    $reminderLimit = (int) $reminderLimitRaw;
    if ($evaluationTarget < 1 || $evaluationTarget > 100000) {
        systemSettingsSetLastError('Evaluation target count must be between 1 and 100000.');
        return false;
    }
    if ($reminderLimit < 1 || $reminderLimit > 1000) {
        systemSettingsSetLastError('Reminder processing limit must be between 1 and 1000.');
        return false;
    }

    $aiModel = trim((string) ($input['ai_model'] ?? ''));
    $openAiApiKeyRaw = trim((string) ($input['openai_api_key'] ?? ''));
    $clearOpenAiApiKey = ((string) ($input['clear_openai_api_key'] ?? '0') === '1');
    $aiTemperatureRaw = trim((string) ($input['ai_temperature'] ?? '0.2'));
    $aiMaxTokensRaw = trim((string) ($input['ai_max_output_tokens'] ?? '700'));
    $smtpEnabled = ((string) ($input['smtp_enabled'] ?? '0') === '1');
    $smtpHost = trim((string) ($input['smtp_host'] ?? ''));
    $smtpPortRaw = trim((string) ($input['smtp_port'] ?? '587'));
    $smtpSecurity = strtolower(trim((string) ($input['smtp_security'] ?? 'tls')));
    $smtpUsername = trim((string) ($input['smtp_username'] ?? ''));
    $smtpPasswordRaw = (string) ($input['smtp_password'] ?? '');
    $clearSmtpPassword = ((string) ($input['clear_smtp_password'] ?? '0') === '1');
    $smtpFromEmail = strtolower(trim((string) ($input['smtp_from_email'] ?? '')));
    $smtpFromName = trim((string) ($input['smtp_from_name'] ?? APP_NAME));

    if ($aiModel === '') {
        systemSettingsSetLastError('AI model is required.');
        return false;
    }
    if (mb_strlen($aiModel) > 120) {
        systemSettingsSetLastError('AI model must be 120 characters or less.');
        return false;
    }
    if (!is_numeric($aiTemperatureRaw)) {
        systemSettingsSetLastError('AI temperature must be a valid number.');
        return false;
    }
    if (!ctype_digit($aiMaxTokensRaw)) {
        systemSettingsSetLastError('AI max output tokens must be a whole number.');
        return false;
    }

    $aiTemperature = round((float) $aiTemperatureRaw, 2);
    $aiMaxTokens = (int) $aiMaxTokensRaw;
    if ($aiTemperature < 0 || $aiTemperature > 2) {
        systemSettingsSetLastError('AI temperature must be between 0 and 2.');
        return false;
    }
    if ($aiMaxTokens < 100 || $aiMaxTokens > 4000) {
        systemSettingsSetLastError('AI max output tokens must be between 100 and 4000.');
        return false;
    }
    if (!ctype_digit($smtpPortRaw)) {
        systemSettingsSetLastError('SMTP port must be a whole number.');
        return false;
    }
    if (!in_array($smtpSecurity, ['none', 'tls', 'ssl'], true)) {
        systemSettingsSetLastError('SMTP security must be one of: none, tls, ssl.');
        return false;
    }
    if (mb_strlen($smtpHost) > 190) {
        systemSettingsSetLastError('SMTP host must be 190 characters or less.');
        return false;
    }
    if (mb_strlen($smtpUsername) > 190) {
        systemSettingsSetLastError('SMTP username must be 190 characters or less.');
        return false;
    }
    if ($smtpPasswordRaw !== '' && mb_strlen($smtpPasswordRaw) > 500) {
        systemSettingsSetLastError('SMTP password must be 500 characters or less.');
        return false;
    }
    if (mb_strlen($smtpFromEmail) > 190) {
        systemSettingsSetLastError('SMTP from email must be 190 characters or less.');
        return false;
    }
    if (mb_strlen($smtpFromName) > 120) {
        systemSettingsSetLastError('SMTP from name must be 120 characters or less.');
        return false;
    }

    $current = systemSettingsAll();
    $existingApiKey = trim((string) ($current['openai_api_key'] ?? ''));
    $existingSmtpPassword = (string) ($current['smtp_password'] ?? '');
    if ($clearOpenAiApiKey) {
        $openAiApiKey = '';
    } else {
        $openAiApiKey = $openAiApiKeyRaw !== '' ? $openAiApiKeyRaw : $existingApiKey;
    }
    if ($clearSmtpPassword) {
        $smtpPassword = '';
    } else {
        $smtpPassword = $smtpPasswordRaw !== '' ? $smtpPasswordRaw : $existingSmtpPassword;
    }
    if ($smtpPassword !== '') {
        $smtpPassword = trim($smtpPassword);
    }
    if ($openAiApiKey !== '' && mb_strlen($openAiApiKey) > 500) {
        systemSettingsSetLastError('OpenAI API key must be 500 characters or less.');
        return false;
    }

    $isGmailSmtp = (stripos($smtpHost, 'gmail.com') !== false);
    if ($isGmailSmtp && $smtpPassword !== '') {
        $smtpPassword = preg_replace('/\s+/', '', $smtpPassword) ?? '';
    }
    if ($isGmailSmtp && $smtpUsername !== '') {
        $smtpUsernameEmail = strtolower($smtpUsername);
        if (filter_var($smtpUsernameEmail, FILTER_VALIDATE_EMAIL)) {
            $smtpFromEmail = $smtpUsernameEmail;
        }
    }

    $smtpPort = (int) $smtpPortRaw;
    if ($smtpPort < 1 || $smtpPort > 65535) {
        systemSettingsSetLastError('SMTP port must be between 1 and 65535.');
        return false;
    }
    if ($smtpEnabled) {
        if ($smtpHost === '') {
            systemSettingsSetLastError('SMTP host is required when SMTP is enabled.');
            return false;
        }
        if (stripos($smtpHost, 'gmail.com') !== false && $smtpUsername === '') {
            systemSettingsSetLastError('Gmail SMTP requires the full Gmail address as the SMTP username.');
            return false;
        }
        if ($smtpFromEmail === '' || !filter_var($smtpFromEmail, FILTER_VALIDATE_EMAIL)) {
            systemSettingsSetLastError('A valid SMTP from email is required when SMTP is enabled.');
            return false;
        }
        if ($smtpUsername !== '' && $smtpPassword === '') {
            systemSettingsSetLastError('SMTP password is required when SMTP username is set.');
            return false;
        }
        if ($isGmailSmtp && $smtpUsername !== '' && strtolower($smtpFromEmail) !== strtolower($smtpUsername)) {
            systemSettingsSetLastError('For Gmail, SMTP from email must match the Gmail username.');
            return false;
        }
    } elseif ($smtpFromEmail !== '' && !filter_var($smtpFromEmail, FILTER_VALIDATE_EMAIL)) {
        systemSettingsSetLastError('SMTP from email format is invalid.');
        return false;
    }

    $normalized = [
        'institution_name' => $institutionName,
        'academic_term_label' => $academicTermLabel,
        'evaluation_target_count' => (string) $evaluationTarget,
        'reminder_processing_limit' => (string) $reminderLimit,
        'reminder_queue_enabled' => ((string) ($input['reminder_queue_enabled'] ?? '0') === '1') ? '1' : '0',
        'student_anonymity_enabled' => ((string) ($input['student_anonymity_enabled'] ?? '0') === '1') ? '1' : '0',
        'audit_trail_enabled' => ((string) ($input['audit_trail_enabled'] ?? '0') === '1') ? '1' : '0',
        'ai_features_enabled' => ((string) ($input['ai_features_enabled'] ?? '0') === '1') ? '1' : '0',
        'ai_model' => $aiModel,
        'openai_api_key' => $openAiApiKey,
        'ai_temperature' => number_format($aiTemperature, 2, '.', ''),
        'ai_max_output_tokens' => (string) $aiMaxTokens,
        'smtp_enabled' => $smtpEnabled ? '1' : '0',
        'smtp_host' => $smtpHost,
        'smtp_port' => (string) $smtpPort,
        'smtp_security' => $smtpSecurity,
        'smtp_username' => $smtpUsername,
        'smtp_password' => $smtpPassword,
        'smtp_from_email' => $smtpFromEmail,
        'smtp_from_name' => $smtpFromName,
    ];

    $changes = [];
    foreach ($normalized as $key => $value) {
        $before = array_key_exists($key, $current) ? (string) $current[$key] : null;
        if ($before !== $value) {
            $beforeAudit = systemSettingsIsSensitiveKey($key) ? systemSettingsMaskValue($before) : $before;
            $afterAudit = systemSettingsIsSensitiveKey($key) ? systemSettingsMaskValue($value) : $value;
            $changes[$key] = [
                'before' => $beforeAudit,
                'after' => $afterAudit,
            ];
        }
    }

    $pdo = db();
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare(
            'INSERT INTO system_settings (setting_key, setting_value)
             VALUES (:setting_key, :setting_value)
             ON DUPLICATE KEY UPDATE
                setting_value = VALUES(setting_value),
                updated_at = CURRENT_TIMESTAMP'
        );

        foreach ($normalized as $key => $value) {
            $stmt->execute([
                'setting_key' => $key,
                'setting_value' => $value,
            ]);
        }

        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        systemSettingsSetLastError('Unable to save system settings right now.');
        return false;
    }

    auditLog('system_settings_update', 'system_settings', null, [
        'changed_keys' => array_keys($changes),
        'changes' => $changes,
    ], $actorUserId);

    return true;
}
