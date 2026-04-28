<?php

declare(strict_types=1);

require_once __DIR__ . '/../../app/core/auth.php';
require_once __DIR__ . '/../../app/core/security.php';
require_once __DIR__ . '/../../app/core/database.php';
require_once __DIR__ . '/../../app/core/audit.php';

authRequireRole(['superadmin']);
$actor = authUser();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: department_management.php');
    exit;
}

securityRequireCsrf($_POST['csrf_token'] ?? null);
$code = strtoupper(trim((string) ($_POST['code'] ?? '')));
$name = trim((string) ($_POST['name'] ?? ''));

if ($code === '' || $name === '') {
    header('Location: department_management.php?error=' . urlencode('Department code and name are required.'));
    exit;
}
if (mb_strlen($code) > 40 || mb_strlen($name) > 150) {
    header('Location: department_management.php?error=' . urlencode('Department code/name exceeds allowed length.'));
    exit;
}

try {
    $stmt = db()->prepare('INSERT INTO programs (code, name, is_active) VALUES (:code, :name, 1)');
    $stmt->execute([
        'code' => $code,
        'name' => $name,
    ]);
    $newId = (int) db()->lastInsertId();
    auditLog('department_create', 'program', (string) $newId, [
        'code' => $code,
        'name' => $name,
    ], (int) ($actor['id'] ?? 0));
    header('Location: department_management.php?message=' . urlencode('Department added successfully.'));
    exit;
} catch (Throwable $e) {
    header('Location: department_management.php?error=' . urlencode('Unable to add department. Code may already exist.'));
    exit;
}

