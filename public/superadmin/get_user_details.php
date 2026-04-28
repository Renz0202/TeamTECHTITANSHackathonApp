<?php

declare(strict_types=1);

require_once __DIR__ . '/../../app/core/auth.php';
require_once __DIR__ . '/../../app/core/database.php';

authRequireRole(['admin', 'superadmin']);

header('Content-Type: application/json; charset=utf-8');

$userId = (int) ($_GET['user_id'] ?? 0);
if ($userId <= 0) {
    http_response_code(400);
    echo json_encode(['error' => 'Invalid user_id parameter.'], JSON_UNESCAPED_SLASHES);
    exit;
}

$stmt = db()->prepare(
    'SELECT
        u.id,
        u.full_name,
        u.email,
        u.employee_id,
        u.student_id,
        u.role,
        u.is_active,
        u.failed_login_attempts,
        u.locked_until,
        u.created_at,
        p.code AS program_code,
        p.name AS program_name
     FROM users u
     LEFT JOIN programs p ON p.id = u.program_id
     WHERE u.id = :id
     LIMIT 1'
);
$stmt->execute(['id' => $userId]);
$user = $stmt->fetch();

if (!$user) {
    http_response_code(404);
    echo json_encode(['error' => 'User not found.'], JSON_UNESCAPED_SLASHES);
    exit;
}

echo json_encode([
    'user' => $user,
], JSON_UNESCAPED_SLASHES);
exit;

