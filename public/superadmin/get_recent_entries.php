<?php

declare(strict_types=1);

require_once __DIR__ . '/../../app/core/auth.php';
require_once __DIR__ . '/../../app/core/database.php';

authRequireRole(['admin', 'superadmin']);

header('Content-Type: application/json; charset=utf-8');

$submissionRows = db()->query(
    "SELECT
        s.id,
        s.submitted_at,
        s.rater_role,
        t.full_name AS target_name,
        p.period_name
     FROM evaluation_submissions s
     INNER JOIN teachers t ON t.id = s.teacher_id
     LEFT JOIN evaluation_periods p ON p.id = s.period_id
     ORDER BY s.id DESC
     LIMIT 25"
)->fetchAll();

$auditRows = db()->query(
    'SELECT id, created_at, action, entity_type, entity_id
     FROM audit_logs
     ORDER BY id DESC
     LIMIT 25'
)->fetchAll();

echo json_encode([
    'recent_submissions' => $submissionRows,
    'recent_audit' => $auditRows,
], JSON_UNESCAPED_SLASHES);
exit;

