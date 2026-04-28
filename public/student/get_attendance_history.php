<?php

declare(strict_types=1);

require_once __DIR__ . '/../../app/core/auth.php';

authRequireRole(['student', 'admin', 'superadmin']);

header('Content-Type: application/json; charset=utf-8');
echo json_encode([
    'records' => [],
    'message' => 'Attendance history module is not yet configured for this deployment.',
], JSON_UNESCAPED_SLASHES);
exit;

