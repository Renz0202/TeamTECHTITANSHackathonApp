<?php

declare(strict_types=1);

require_once __DIR__ . '/../../app/core/auth.php';
require_once __DIR__ . '/../../app/core/database.php';

authRequireRole(['registrar', 'admin', 'superadmin']);

header('Content-Type: application/json; charset=utf-8');

$limit = (int) ($_GET['limit'] ?? 500);
if ($limit < 1) {
    $limit = 1;
} elseif ($limit > 5000) {
    $limit = 5000;
}

$stmt = db()->prepare(
    'SELECT
        u.id,
        u.full_name,
        u.email,
        u.student_id,
        u.is_active,
        p.code AS program_code,
        p.name AS program_name
     FROM users u
     LEFT JOIN programs p ON p.id = u.program_id
     WHERE u.role = :role
     ORDER BY u.full_name ASC
     LIMIT :limit_count'
);
$stmt->bindValue(':role', 'student');
$stmt->bindValue(':limit_count', $limit, PDO::PARAM_INT);
$stmt->execute();

echo json_encode([
    'students' => $stmt->fetchAll(),
], JSON_UNESCAPED_SLASHES);
exit;

