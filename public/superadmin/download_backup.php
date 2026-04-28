<?php

declare(strict_types=1);

require_once __DIR__ . '/../../app/core/auth.php';

authRequireRole(['admin', 'superadmin']);

$schemaPath = dirname(__DIR__, 2) . '/database/schema.sql';
if (!is_file($schemaPath)) {
    http_response_code(404);
    echo 'Backup template file not found.';
    exit;
}

$contents = file_get_contents($schemaPath);
if (!is_string($contents)) {
    http_response_code(500);
    echo 'Unable to read backup template.';
    exit;
}

header('Content-Type: application/sql; charset=utf-8');
header('Content-Disposition: attachment; filename="grc_eval_schema_backup_' . date('Ymd_His') . '.sql"');
echo $contents;
exit;

