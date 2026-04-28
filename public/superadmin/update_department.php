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
$programId = (int) ($_POST['program_id'] ?? 0);
$code = strtoupper(trim((string) ($_POST['code'] ?? '')));
$name = trim((string) ($_POST['name'] ?? ''));

if ($programId <= 0 || $code === '' || $name === '') {
    header('Location: department_management.php?error=' . urlencode('Invalid department update request.'));
    exit;
}
if (mb_strlen($code) > 40 || mb_strlen($name) > 150) {
    header('Location: department_management.php?error=' . urlencode('Department code/name exceeds allowed length.'));
    exit;
}

try {
    $stmt = db()->prepare('UPDATE programs SET code = :code, name = :name WHERE id = :id');
    $stmt->execute([
        'code' => $code,
        'name' => $name,
        'id' => $programId,
    ]);
    auditLog('department_update', 'program', (string) $programId, [
        'code' => $code,
        'name' => $name,
    ], (int) ($actor['id'] ?? 0));
    header('Location: department_management.php?message=' . urlencode('Department updated successfully.'));
    exit;
} catch (Throwable $e) {
    header('Location: department_management.php?error=' . urlencode('Unable to update department. Code may already exist.'));
    exit;
}

