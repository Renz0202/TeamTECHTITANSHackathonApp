<?php

declare(strict_types=1);

require_once __DIR__ . '/auth.php';

function securityCsrfToken(): string
{
    authStartSession();

    if (!isset($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf_token'];
}

function securityValidateCsrf(?string $token): bool
{
    authStartSession();
    $sessionToken = $_SESSION['csrf_token'] ?? '';

    return is_string($sessionToken) && is_string($token) && hash_equals($sessionToken, $token);
}

function securityRequireCsrf(?string $token): void
{
    if (!securityValidateCsrf($token)) {
        http_response_code(419);
        echo 'Invalid CSRF token';
        exit;
    }
}
