<?php

declare(strict_types=1);

require_once __DIR__ . '/../../app/core/auth.php';
require_once __DIR__ . '/../../app/core/database.php';

authRequireRole(['admin', 'superadmin']);

header('Content-Type: application/json; charset=utf-8');

$limit = (int) ($_GET['limit'] ?? 200);
if ($limit < 1) {
    $limit = 1;
} elseif ($limit > 2000) {
    $limit = 2000;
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
        u.created_at,
        p.code AS program_code,
        p.name AS program_name
     FROM users u
     LEFT JOIN programs p ON p.id = u.program_id
     ORDER BY u.created_at DESC, u.id DESC
     LIMIT :limit_count'
);
$stmt->bindValue(':limit_count', $limit, PDO::PARAM_INT);
$stmt->execute();

echo json_encode([
    'users' => $stmt->fetchAll(),
], JSON_UNESCAPED_SLASHES);
exit;

