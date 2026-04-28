<?php

declare(strict_types=1);

require_once __DIR__ . '/../../app/core/auth.php';
require_once __DIR__ . '/../../app/core/database.php';
require_once __DIR__ . '/../../app/core/evaluation.php';

authRequireRole(['admin', 'superadmin']);

header('Content-Type: application/json; charset=utf-8');

$statsRow = db()->query(
	"SELECT
		(SELECT COUNT(*) FROM users) AS users_total,
		(SELECT COUNT(*) FROM users WHERE locked_until IS NOT NULL AND locked_until > NOW()) AS users_locked,
		(SELECT COUNT(*) FROM users WHERE role = 'student') AS students_total,
		(SELECT COUNT(*) FROM users WHERE role = 'program_head') AS program_heads_total,
		(SELECT COUNT(*) FROM users WHERE role = 'dean') AS deans_total,
		(SELECT COUNT(*) FROM teachers) AS teachers_total,
		(SELECT COUNT(*) FROM evaluation_submissions) AS submissions_total"
)->fetch();

$top = array_slice(evaluationTeacherCompositeScores(), 0, 10);

echo json_encode([
	'stats' => $statsRow ?: [],
	'top_composite' => $top,
], JSON_UNESCAPED_SLASHES);
exit;

