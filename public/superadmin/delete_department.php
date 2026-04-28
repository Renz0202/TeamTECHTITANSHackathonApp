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

$countStmt = db()->prepare(
    'SELECT
        (SELECT COUNT(*) FROM users WHERE program_id = :id1) AS users_count,
        (SELECT COUNT(*) FROM teachers WHERE program_id = :id2) AS teachers_count'
);
$countStmt->execute([
    'id1' => $programId,
    'id2' => $programId,
]);
$count = $countStmt->fetch() ?: [];
$usersCount = (int) ($count['users_count'] ?? 0);
$teachersCount = (int) ($count['teachers_count'] ?? 0);

if ($usersCount > 0 || $teachersCount > 0) {
    header('Location: department_management.php?error=' . urlencode('Cannot delete a department with linked users or teachers.'));
    exit;
}

$delete = db()->prepare('DELETE FROM programs WHERE id = :id');
$delete->execute(['id' => $programId]);

auditLog('department_delete', 'program', (string) $programId, [], (int) ($actor['id'] ?? 0));
header('Location: department_management.php?message=' . urlencode('Department deleted successfully.'));
exit;

