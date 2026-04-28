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
if ($programId <= 0) {
    header('Location: department_management.php?error=' . urlencode('Invalid department selected.'));
    exit;
}

$stmt = db()->prepare('UPDATE programs SET is_active = CASE WHEN is_active = 1 THEN 0 ELSE 1 END WHERE id = :id');
$stmt->execute(['id' => $programId]);

auditLog('department_toggle_status', 'program', (string) $programId, [], (int) ($actor['id'] ?? 0));
header('Location: department_management.php?message=' . urlencode('Department status updated.'));
exit;

