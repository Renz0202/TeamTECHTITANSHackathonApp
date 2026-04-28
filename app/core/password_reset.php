<?php

declare(strict_types=1);

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/audit.php';
require_once __DIR__ . '/mailer.php';
require_once __DIR__ . '/../config/config.php';

function passwordResetCodeLength(): int
{
    return 6;
}

function passwordResetCodeTtlMinutes(): int
{
    return 15;
}

function passwordResetMaxAttempts(): int
{
    return 5;
}

function passwordResetIsValidLoginIdentifier(string $loginIdentifier): bool
{
    if (authIsValidEmployeeId($loginIdentifier)) {
        return true;
    }

    if (filter_var($loginIdentifier, FILTER_VALIDATE_EMAIL)) {
        return true;
    }

    return authShouldTreatIdentifierAsStudent($loginIdentifier);
}

function passwordResetResolveUser(string $loginIdentifier): ?array
{
    $normalized = authNormalizeLoginIdentifier($loginIdentifier);
    if ($normalized === '') {
        return null;
    }

    $sql = '';
    $params = [];

    if (authIsValidEmployeeId($normalized)) {
        $sql = 'SELECT id, full_name, email, is_active FROM users WHERE employee_id = :identifier LIMIT 1';
        $params = ['identifier' => authNormalizeEmployeeId($normalized)];
    } elseif (filter_var($normalized, FILTER_VALIDATE_EMAIL)) {
        $sql = 'SELECT id, full_name, email, is_active FROM users WHERE email = :identifier LIMIT 1';
        $params = ['identifier' => strtolower($normalized)];
    } elseif (authShouldTreatIdentifierAsStudent($normalized)) {
        $sql = 'SELECT id, full_name, email, is_active FROM users WHERE student_id = :identifier LIMIT 1';
        $params = ['identifier' => authNormalizeStudentId($normalized)];
    } else {
        return null;
    }

    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    $row = $stmt->fetch();

    return is_array($row) ? $row : null;
}

function passwordResetMaskEmail(string $email): string
{
    $email = strtolower(trim($email));
    $parts = explode('@', $email, 2);
    if (count($parts) !== 2) {
        return $email;
    }

    $name = $parts[0];
    $domain = $parts[1];
    if ($name === '') {
        return '***@' . $domain;
    }

    if (mb_strlen($name) <= 2) {
        return mb_substr($name, 0, 1) . '*@' . $domain;
    }

    return mb_substr($name, 0, 1) . str_repeat('*', mb_strlen($name) - 2) . mb_substr($name, -1) . '@' . $domain;
}

function passwordResetGenerateCode(): string
{
    $min = (int) str_pad('1', passwordResetCodeLength(), '0');
    $max = (int) str_pad('', passwordResetCodeLength(), '9');
    return (string) random_int($min, $max);
}

function passwordResetHashCode(string $code): string
{
    return hash('sha256', trim($code));
}

function passwordResetSendCodeEmail(string $email, string $fullName, string $code): array
{
    $subject = APP_NAME . ' Password Reset Verification Code';
    $expiresIn = passwordResetCodeTtlMinutes();
    $recipient = trim($fullName) !== '' ? $fullName : 'User';
    $message = "Hello {$recipient},\n\n"
        . "Your password reset verification code is: {$code}\n\n"
        . "This code expires in {$expiresIn} minutes.\n"
        . "If you did not request this, you can ignore this email.\n\n"
        . "Reset page: " . APP_URL . "/forgot_password.php\n\n"
        . APP_NAME;

    return mailerSendTextEmail($email, $recipient, $subject, $message);
}

function passwordResetInvalidateUserRequests(int $userId): void
{
    db()->prepare(
        'UPDATE password_reset_requests
         SET used_at = NOW()
         WHERE user_id = :user_id
           AND used_at IS NULL'
    )->execute(['user_id' => $userId]);
}

function passwordResetCreateRequest(int $userId, string $email, string $code): int
{
    $expiresAt = date('Y-m-d H:i:s', time() + (passwordResetCodeTtlMinutes() * 60));

    $stmt = db()->prepare(
        'INSERT INTO password_reset_requests (user_id, email, code_hash, attempt_count, expires_at, verified_at, used_at)
         VALUES (:user_id, :email, :code_hash, 0, :expires_at, NULL, NULL)'
    );
    $stmt->execute([
        'user_id' => $userId,
        'email' => strtolower(trim($email)),
        'code_hash' => passwordResetHashCode($code),
        'expires_at' => $expiresAt,
    ]);

    return (int) db()->lastInsertId();
}

function passwordResetFindLatestActiveRequest(int $userId): ?array
{
    $stmt = db()->prepare(
        'SELECT id, user_id, email, code_hash, attempt_count, expires_at, verified_at, used_at
         FROM password_reset_requests
         WHERE user_id = :user_id
           AND used_at IS NULL
         ORDER BY id DESC
         LIMIT 1'
    );
    $stmt->execute(['user_id' => $userId]);
    $row = $stmt->fetch();

    return is_array($row) ? $row : null;
}

function passwordResetIssueCode(string $loginIdentifier): array
{
    $normalizedIdentifier = authNormalizeLoginIdentifier($loginIdentifier);

    if ($normalizedIdentifier === '' || !passwordResetIsValidLoginIdentifier($normalizedIdentifier)) {
        return [
            'ok' => false,
            'message' => 'Enter a valid Login ID (Employee ID, Student ID, or email).',
        ];
    }

    $user = passwordResetResolveUser($normalizedIdentifier);
    if (!$user || (int) ($user['is_active'] ?? 0) !== 1) {
        return [
            'ok' => false,
            'message' => 'No active account found for the provided Login ID.',
        ];
    }

    $email = strtolower(trim((string) ($user['email'] ?? '')));
    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return [
            'ok' => false,
            'message' => 'The account has no valid email address. Please contact Superadmin.',
        ];
    }

    $code = passwordResetGenerateCode();

    try {
        $pdo = db();
        $startedTransaction = false;
        if (!$pdo->inTransaction()) {
            $pdo->beginTransaction();
            $startedTransaction = true;
        }

        passwordResetInvalidateUserRequests((int) $user['id']);
        $requestId = passwordResetCreateRequest((int) $user['id'], $email, $code);

        if ($startedTransaction && $pdo->inTransaction()) {
            $pdo->commit();
        }
    } catch (Throwable $e) {
        if (isset($startedTransaction) && $startedTransaction && isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
            $pdo->rollBack();
        }

        return [
            'ok' => false,
            'message' => 'Unable to create reset request right now. Please try again.',
        ];
    }

    $sendResult = passwordResetSendCodeEmail($email, (string) ($user['full_name'] ?? ''), $code);
    if (!(bool) ($sendResult['ok'] ?? false)) {
        db()->prepare('UPDATE password_reset_requests SET used_at = NOW() WHERE id = :id')->execute(['id' => $requestId]);
        $sendError = trim((string) ($sendResult['error'] ?? ''));
        $transport = (string) ($sendResult['transport'] ?? '');

        auditLog('password_reset_send_failed', 'password_reset', (string) $requestId, [
            'login_identifier' => $normalizedIdentifier,
            'email' => $email,
            'transport' => $transport !== '' ? $transport : null,
            'error' => $sendError !== '' ? $sendError : null,
        ], (int) $user['id']);

        return [
            'ok' => false,
            'message' => $sendError !== ''
                ? ('Verification email could not be sent. ' . $sendError)
                : 'Verification email could not be sent. Please check your mail setup and try again.',
        ];
    }

    auditLog('password_reset_code_sent', 'password_reset', (string) $requestId, [
        'login_identifier' => $normalizedIdentifier,
        'email' => $email,
    ], (int) $user['id']);

    return [
        'ok' => true,
        'message' => 'Verification code sent to ' . passwordResetMaskEmail($email) . '.',
    ];
}

function passwordResetVerifyCode(string $loginIdentifier, string $verificationCode): array
{
    $normalizedIdentifier = authNormalizeLoginIdentifier($loginIdentifier);
    $code = trim($verificationCode);

    if ($normalizedIdentifier === '' || !passwordResetIsValidLoginIdentifier($normalizedIdentifier)) {
        return [
            'ok' => false,
            'message' => 'Enter a valid Login ID before verifying.',
        ];
    }

    if (!preg_match('/^\d{' . passwordResetCodeLength() . '}$/', $code)) {
        return [
            'ok' => false,
            'message' => 'Verification code must be ' . passwordResetCodeLength() . ' digits.',
        ];
    }

    $user = passwordResetResolveUser($normalizedIdentifier);
    if (!$user || (int) ($user['is_active'] ?? 0) !== 1) {
        return [
            'ok' => false,
            'message' => 'No active account found for the provided Login ID.',
        ];
    }

    $request = passwordResetFindLatestActiveRequest((int) $user['id']);
    if (!$request) {
        return [
            'ok' => false,
            'message' => 'No active verification request found. Request a new code first.',
        ];
    }

    $expiresAt = strtotime((string) ($request['expires_at'] ?? ''));
    if ($expiresAt === false || $expiresAt < time()) {
        db()->prepare('UPDATE password_reset_requests SET used_at = NOW() WHERE id = :id')->execute([
            'id' => (int) $request['id'],
        ]);

        return [
            'ok' => false,
            'message' => 'Verification code has expired. Request a new code.',
        ];
    }

    $attemptCount = (int) ($request['attempt_count'] ?? 0);
    if ($attemptCount >= passwordResetMaxAttempts()) {
        db()->prepare('UPDATE password_reset_requests SET used_at = NOW() WHERE id = :id')->execute([
            'id' => (int) $request['id'],
        ]);

        return [
            'ok' => false,
            'message' => 'Maximum verification attempts reached. Request a new code.',
        ];
    }

    $isValidCode = hash_equals((string) ($request['code_hash'] ?? ''), passwordResetHashCode($code));
    if (!$isValidCode) {
        db()->prepare('UPDATE password_reset_requests SET attempt_count = attempt_count + 1 WHERE id = :id')->execute([
            'id' => (int) $request['id'],
        ]);

        auditLog('password_reset_code_invalid', 'password_reset', (string) $request['id'], [
            'attempt_count_before' => $attemptCount,
            'login_identifier' => $normalizedIdentifier,
        ], (int) $user['id']);

        return [
            'ok' => false,
            'message' => 'Invalid verification code.',
        ];
    }

    db()->prepare(
        'UPDATE password_reset_requests
         SET verified_at = NOW()
         WHERE id = :id
           AND used_at IS NULL'
    )->execute([
        'id' => (int) $request['id'],
    ]);

    auditLog('password_reset_code_verified', 'password_reset', (string) $request['id'], [
        'login_identifier' => $normalizedIdentifier,
    ], (int) $user['id']);

    return [
        'ok' => true,
        'message' => 'Verification code confirmed. You can now set a new password.',
    ];
}

function passwordResetCompleteVerified(string $loginIdentifier, string $newPassword): array
{
    $normalizedIdentifier = authNormalizeLoginIdentifier($loginIdentifier);

    if ($normalizedIdentifier === '' || !passwordResetIsValidLoginIdentifier($normalizedIdentifier)) {
        return [
            'ok' => false,
            'message' => 'Enter a valid Login ID before continuing.',
        ];
    }

    if (mb_strlen($newPassword) < 8) {
        return [
            'ok' => false,
            'message' => 'New password must be at least 8 characters.',
        ];
    }

    $user = passwordResetResolveUser($normalizedIdentifier);
    if (!$user || (int) ($user['is_active'] ?? 0) !== 1) {
        return [
            'ok' => false,
            'message' => 'No active account found for the provided Login ID.',
        ];
    }

    $request = passwordResetFindLatestActiveRequest((int) $user['id']);
    if (!$request) {
        return [
            'ok' => false,
            'message' => 'No active verification request found. Request a new code first.',
        ];
    }

    $expiresAt = strtotime((string) ($request['expires_at'] ?? ''));
    if ($expiresAt === false || $expiresAt < time()) {
        db()->prepare('UPDATE password_reset_requests SET used_at = NOW() WHERE id = :id')->execute([
            'id' => (int) $request['id'],
        ]);

        return [
            'ok' => false,
            'message' => 'Verification code has expired. Request a new code.',
        ];
    }

    if (trim((string) ($request['verified_at'] ?? '')) === '') {
        return [
            'ok' => false,
            'message' => 'Verify the code first before setting a new password.',
        ];
    }

    try {
        $pdo = db();
        $startedTransaction = false;
        if (!$pdo->inTransaction()) {
            $pdo->beginTransaction();
            $startedTransaction = true;
        }

        $pdo->prepare(
            'UPDATE users
             SET password_hash = :password_hash,
                 must_change_password = 0,
                 failed_login_attempts = 0,
                 locked_until = NULL
             WHERE id = :id'
        )->execute([
            'password_hash' => password_hash($newPassword, PASSWORD_DEFAULT),
            'id' => (int) $user['id'],
        ]);

        $pdo->prepare(
            'UPDATE password_reset_requests
             SET used_at = NOW()
             WHERE id = :id'
        )->execute([
            'id' => (int) $request['id'],
        ]);

        $pdo->prepare(
            'UPDATE password_reset_requests
             SET used_at = NOW()
             WHERE user_id = :user_id
               AND used_at IS NULL
               AND id <> :id'
        )->execute([
            'user_id' => (int) $user['id'],
            'id' => (int) $request['id'],
        ]);

        if ($startedTransaction && $pdo->inTransaction()) {
            $pdo->commit();
        }
    } catch (Throwable $e) {
        if (isset($startedTransaction) && $startedTransaction && isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
            $pdo->rollBack();
        }

        return [
            'ok' => false,
            'message' => 'Unable to reset password right now. Please try again.',
        ];
    }

    auditLog('password_reset_completed', 'password_reset', (string) $request['id'], [
        'login_identifier' => $normalizedIdentifier,
    ], (int) $user['id']);

    return [
        'ok' => true,
        'message' => 'Password reset successful. Please sign in using your new password.',
    ];
}

function passwordResetComplete(string $loginIdentifier, string $verificationCode, string $newPassword): array
{
    $verify = passwordResetVerifyCode($loginIdentifier, $verificationCode);
    if (!(bool) ($verify['ok'] ?? false)) {
        return $verify;
    }

    return passwordResetCompleteVerified($loginIdentifier, $newPassword);
}
