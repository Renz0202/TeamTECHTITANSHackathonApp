<?php

declare(strict_types=1);

require_once __DIR__ . '/../../app/core/auth.php';
require_once __DIR__ . '/../../app/core/database.php';
require_once __DIR__ . '/../../app/core/evaluation.php';

authRequireRole(['admin', 'superadmin']);

$type = (string) ($_GET['type'] ?? 'scores');
$format = (string) ($_GET['format'] ?? 'csv');

if (!in_array($type, ['scores', 'submissions', 'audit', 'ai_insights'], true) || !in_array($format, ['csv', 'pdf'], true)) {
	http_response_code(400);
	echo 'Invalid export parameters.';
	exit;
}

if ($type === 'scores') {
	$rows = evaluationTeacherCompositeScores();
	$roleWeights = evaluationRoleWeightMap();
	$studentWeight = evaluationFormatPercent((float) ($roleWeights['student'] ?? 50.00));
	$programHeadWeight = evaluationFormatPercent((float) ($roleWeights['program_head'] ?? 30.00));
	$headers = [
		'Teacher',
		'Program',
		'StudentAvg (' . $studentWeight . '%)',
		'ProgramHeadAvg (' . $programHeadWeight . '%)',
		'CompositeScore',
		'TotalSubmissions',
	];
	$dataRows = [];
	foreach ($rows as $r) {
		$dataRows[] = [
			$r['teacher_name'],
			$r['program_name'] ?? 'N/A',
			$r['student_avg'],
			$r['program_head_avg'],
			$r['composite_score'],
			$r['total_submissions'],
		];
	}
	$title = 'Teacher Composite Score Report';
} elseif ($type === 'submissions') {
	$rows = db()->query(
		"SELECT
			s.id,
			s.submitted_at,
			s.rater_role,
			u.full_name AS rater_name,
			t.full_name AS target_name,
			p.period_name
		 FROM evaluation_submissions s
		 INNER JOIN teachers t ON t.id = s.teacher_id
		 LEFT JOIN users u ON u.id = s.rater_user_id
		 LEFT JOIN evaluation_periods p ON p.id = s.period_id
		 ORDER BY s.id DESC
		 LIMIT 5000"
	)->fetchAll();
	$headers = ['SubmissionID', 'SubmittedAt', 'RaterRole', 'Rater', 'Target', 'Period'];
	$dataRows = [];
	foreach ($rows as $r) {
		$roleKey = (string) ($r['rater_role'] ?? '');
		$raterName = trim((string) ($r['rater_name'] ?? ''));
		$raterDisplay = $roleKey === 'student'
			? 'Anonymous Student'
			: ($raterName !== '' ? $raterName : 'System/Unknown');
		$dataRows[] = [
			$r['id'],
			$r['submitted_at'],
			$roleKey,
			$raterDisplay,
			$r['target_name'] ?? '',
			$r['period_name'] ?? 'N/A',
		];
	}
	$title = 'Submitted Evaluations Report';
} elseif ($type === 'audit') {
	$rows = db()->query('SELECT id, created_at, action, entity_type, entity_id, ip_address FROM audit_logs ORDER BY id DESC LIMIT 5000')->fetchAll();
	$headers = ['ID', 'Timestamp', 'Action', 'EntityType', 'EntityID', 'IP'];
	$dataRows = [];
	foreach ($rows as $r) {
		$dataRows[] = [$r['id'], $r['created_at'], $r['action'], $r['entity_type'], $r['entity_id'], $r['ip_address']];
	}
	$title = 'Audit Log Report';
} else {
	$rows = db()->query(
		"SELECT
			a.generated_at,
			ep.period_name,
			t.full_name AS target_name,
			p.name AS program_name,
			a.source_engine,
			a.model_name,
			a.summary_text,
			a.strengths_text,
			a.concerns_text,
			a.recommendations_text
		 FROM ai_insights a
		 INNER JOIN teachers t ON t.id = a.teacher_id
		 LEFT JOIN programs p ON p.id = t.program_id
		 INNER JOIN evaluation_periods ep ON ep.id = a.period_id
		 ORDER BY a.generated_at DESC, a.id DESC
		 LIMIT 5000"
	)->fetchAll();
	$headers = ['GeneratedAt', 'Period', 'Target', 'Program', 'Engine', 'Model', 'Summary', 'Strengths', 'Concerns', 'Recommendations'];
	$dataRows = [];
	foreach ($rows as $r) {
		$dataRows[] = [
			$r['generated_at'] ?? '',
			$r['period_name'] ?? '',
			$r['target_name'] ?? '',
			$r['program_name'] ?? 'N/A',
			$r['source_engine'] ?? '',
			$r['model_name'] ?? '',
			$r['summary_text'] ?? '',
			$r['strengths_text'] ?? '',
			$r['concerns_text'] ?? '',
			$r['recommendations_text'] ?? '',
		];
	}
	$title = 'AI Insights Report';
}

if ($format === 'csv') {
	header('Content-Type: text/csv; charset=utf-8');
	header('Content-Disposition: attachment; filename="' . strtolower(str_replace(' ', '_', $title)) . '_' . date('Ymd_His') . '.csv"');

	$out = fopen('php://output', 'w');
	fputcsv($out, $headers);
	foreach ($dataRows as $line) {
		fputcsv($out, $line);
	}
	fclose($out);
	exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
	<meta charset="UTF-8">
	<meta name="viewport" content="width=device-width, initial-scale=1.0">
	<title><?php echo htmlspecialchars($title); ?></title>
	<link rel="stylesheet" href="../assets/css/style.css">
</head>
<body data-page="export-report">
	<div class="tools">
		<button onclick="window.print()">Print / Save as PDF</button>
	</div>
	<h1><?php echo htmlspecialchars($title); ?></h1>
	<p>Generated: <?php echo date('Y-m-d H:i:s'); ?></p>
	<table>
		<thead>
			<tr>
				<?php foreach ($headers as $h): ?>
					<th><?php echo htmlspecialchars((string) $h); ?></th>
				<?php endforeach; ?>
			</tr>
		</thead>
		<tbody>
			<?php if ($dataRows === []): ?>
				<tr><td colspan="<?php echo count($headers); ?>">No records found.</td></tr>
			<?php else: ?>
				<?php foreach ($dataRows as $line): ?>
					<tr>
						<?php foreach ($line as $value): ?>
							<td><?php echo htmlspecialchars((string) $value); ?></td>
						<?php endforeach; ?>
					</tr>
				<?php endforeach; ?>
			<?php endif; ?>
		</tbody>
	</table>
    <script src="../assets/js/alertify-lite.js"></script>
    <script src="../assets/js/app-notify.js"></script>
</body>
</html>


