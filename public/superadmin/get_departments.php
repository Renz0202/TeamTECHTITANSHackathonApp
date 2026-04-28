<?php

declare(strict_types=1);

require_once __DIR__ . '/../../app/core/auth.php';
require_once __DIR__ . '/../../app/core/database.php';

authRequireRole(['registrar', 'admin', 'superadmin']);

header('Content-Type: application/json; charset=utf-8');

$rows = db()->query(
    'SELECT id, code, name, is_active, created_at
     FROM programs
     ORDER BY code ASC, id ASC'
)->fetchAll();

echo json_encode([
    'departments' => $rows,
], JSON_UNESCAPED_SLASHES);
exit;

