<?php

declare(strict_types=1);

require_once __DIR__ . '/database.php';
require_once __DIR__ . '/audit.php';
require_once __DIR__ . '/../config/config.php';

function authStartSession(): void
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_start();
    }
}

function authUser(): ?array
{
    authStartSession();
    return $_SESSION['user'] ?? null;
}

function authIsLoggedIn(): bool
{
    return authUser() !== null;
}

function authAttemptLogin(string $loginIdentifier, string $password): bool
{
    $normalizedIdentifier = authNormalizeLoginIdentifier($loginIdentifier);
    if ($normalizedIdentifier === '' || $password === '') {
        auditLog('login_failed', 'auth', null, [
            'login_identifier' => $normalizedIdentifier,
            'reason' => 'missing_credentials',
        ]);
        return false;
    }

    $sql = '';
    $params = [];

    // Combine conditions for employee_id, student_id, and email
    if (authIsValidEmployeeId($normalizedIdentifier)) {
        $sql = 'SELECT * FROM users WHERE employee_id = :identifier LIMIT 1';
        $params = ['identifier' => authNormalizeEmployeeId($normalizedIdentifier)];
    } else if (filter_var($normalizedIdentifier, FILTER_VALIDATE_EMAIL)) {
        $sql = 'SELECT * FROM users WHERE email = :identifier LIMIT 1';
        $params = ['identifier' => strtolower($normalizedIdentifier)];
    } else if (authShouldTreatIdentifierAsStudent($normalizedIdentifier)) {
        $sql = 'SELECT * FROM users WHERE student_id = :identifier LIMIT 1';
        $params = ['identifier' => authNormalizeStudentId($normalizedIdentifier)];
    } else {
        auditLog('login_failed', 'auth', null, ['login_identifier' => $normalizedIdentifier, 'reason' => 'invalid_identifier_format']);
        return false;
    }

    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    $user = $stmt->fetch();

    if (!$user) {
        auditLog('login_failed', 'auth', null, ['login_identifier' => $normalizedIdentifier, 'reason' => 'user_not_found']);
        return false;
    }

    if ((int) ($user['is_active'] ?? 0) !== 1) {
        auditLog('login_failed', 'auth', (string) $user['id'], ['login_identifier' => $normalizedIdentifier, 'reason' => 'inactive_account']);
        return false;
    }

    $lockedUntil = $user['locked_until'] ?? null;
    if (is_string($lockedUntil) && $lockedUntil !== '' && strtotime($lockedUntil) > time()) {
        auditLog('login_failed', 'auth', (string) $user['id'], ['login_identifier' => $normalizedIdentifier, 'reason' => 'account_locked']);
        return false;
    }

    $passwordHash = (string) ($user['password_hash'] ?? '');
    if ($passwordHash === '') {
        auditLog('login_failed', 'auth', (string) $user['id'], ['login_identifier' => $normalizedIdentifier, 'reason' => 'missing_password_hash']);
        return false;
    }

    if (!password_verify($password, $passwordHash)) {
        authRegisterFailedAttempt((int) $user['id']);
        auditLog('login_failed', 'auth', (string) $user['id'], ['login_identifier' => $normalizedIdentifier, 'reason' => 'invalid_password']);
        return false;
    }

    authResetFailedAttempts((int) $user['id']);

    authStartSession();
    session_regenerate_id(true);
    $_SESSION['user'] = [
        'id' => (int) $user['id'],
        'full_name' => $user['full_name'],
        'email' => $user['email'],
        'employee_id' => $user['employee_id'] ?? null,
        'student_id' => $user['student_id'] ?? null,
        'role' => $user['role'],
        'must_change_password' => (int) ($user['must_change_password'] ?? 0),
    ];

    auditLog('login_success', 'auth', (string) $user['id'], ['login_identifier' => $normalizedIdentifier], (int) $user['id']);

    return true;
}

function authNormalizeLoginIdentifier(string $value): string
{
    $normalized = preg_replace('/\s+/', ' ', trim($value));
    return is_string($normalized) ? $normalized : trim($value);
}

function authNormalizeEmployeeId(string $value): string
{
    $normalized = strtoupper(authNormalizeLoginIdentifier($value));
    if (preg_match('/^GRC[\s-]*(0[1-9]|1[0-2])(\d{2})[\s-]*(\d{3})$/', $normalized, $matches) === 1) {
        return sprintf('GRC %s%s-%s', $matches[1], $matches[2], $matches[3]);
    }

    return $normalized;
}

function authNormalizeStudentId(string $value): string
{
    $normalized = authNormalizeLoginIdentifier($value);
    if (preg_match('/^(\d{4})[\s-]*(0[1-9]|1[0-2])[\s-]*(\d{5})$/', $normalized, $matches) === 1) {
        return sprintf('%s-%s-%s', $matches[1], $matches[2], $matches[3]);
    }

    return $normalized;
}

function authEmployeeIdFormatLength(): int
{
    return 12; // GRC MMYY-XXX
}

function authIsValidEmployeeId(string $value): bool
{
    return preg_match('/^GRC\s(0[1-9]|1[0-2])\d{2}-\d{3}$/i', authNormalizeEmployeeId($value)) === 1;
}

function authIsValidStudentId(string $value): bool
{
    return preg_match('/^\d{4}-(0[1-9]|1[0-2])-\d{5}$/', authNormalizeStudentId($value)) === 1;
}

function authShouldTreatIdentifierAsStudent(string $value): bool
{
    $normalized = authNormalizeLoginIdentifier($value);
    if ($normalized === '') {
        return false;
    }
    if (filter_var($normalized, FILTER_VALIDATE_EMAIL)) {
        return false;
    }

    if (authIsValidStudentId($normalized)) {
        return true;
    }

    return mb_strlen($normalized) > authEmployeeIdFormatLength();
}

function authRequireLogin(): void
{
    if (!authIsLoggedIn()) {
        header('Location: ' . APP_URL . '/login.php');
        exit;
    }
}

function authRequireRole(array $roles): void
{
    authRequireLogin();

    $user = authUser();
    $role = $user['role'] ?? '';

    if (!in_array($role, $roles, true)) {
        http_response_code(403);
        echo 'Forbidden';
        exit;
    }
}

function authHomePathForRole(?string $role): string
{
    return match ($role) {
        'admin', 'superadmin' => 'superadmin/dashboard.php',
        'program_head' => 'program_head/dashboard.php',
        'dean' => 'dean/dashboard.php',
        'professor' => 'professor/dashboard.php',
        'hr' => 'hr/dashboard.php',
        'registrar' => 'registrar/dashboard.php',
        'student' => 'student/dashboard.php',
        default => 'login.php',
    };
}

function authRedirectToHome(): void
{
    $user = authUser();
    $role = $user['role'] ?? null;
    header('Location: ' . authHomePathForRole($role));
    exit;
}

function authLogout(): void
{
    $currentUser = authUser();
    authStartSession();

    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 3600, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
    }

    session_destroy();

    if (is_array($currentUser)) {
        auditLog('logout', 'auth', (string) ($currentUser['id'] ?? ''), [], (int) ($currentUser['id'] ?? 0));
    }
}

function authRegisterFailedAttempt(int $userId): void
{
    $sql = 'UPDATE users
            SET failed_login_attempts = failed_login_attempts + 1,
                locked_until = CASE WHEN failed_login_attempts + 1 >= 5 THEN DATE_ADD(NOW(), INTERVAL 15 MINUTE) ELSE locked_until END
            WHERE id = :id';
    $stmt = db()->prepare($sql);
    $stmt->execute(['id' => $userId]);
}

function authResetFailedAttempts(int $userId): void
{
    $sql = 'UPDATE users SET failed_login_attempts = 0, locked_until = NULL WHERE id = :id';
    $stmt = db()->prepare($sql);
    $stmt->execute(['id' => $userId]);
}
