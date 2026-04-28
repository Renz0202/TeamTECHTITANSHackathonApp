<?php

declare(strict_types=1);

require_once __DIR__ . '/../../app/core/auth.php';
require_once __DIR__ . '/../../app/core/database.php';
require_once __DIR__ . '/_shell.php';

authRequireRole(['admin', 'superadmin']);
$user = authUser();
$message = trim((string) ($_GET['message'] ?? ''));

$submissionTotalRow = db()->query('SELECT COUNT(*) AS c FROM evaluation_submissions')->fetch();
$submissionTotal = (int) ($submissionTotalRow['c'] ?? 0);
$aiInsightTotalRow = db()->query('SELECT COUNT(*) AS c FROM ai_insights')->fetch();
$aiInsightTotal = (int) ($aiInsightTotalRow['c'] ?? 0);

$roleSummary = db()->query(
    "SELECT
        rater_role,
        COUNT(*) AS total_submissions,
        COUNT(DISTINCT teacher_id) AS targets_evaluated
     FROM evaluation_submissions
     GROUP BY rater_role
     ORDER BY FIELD(rater_role, 'student', 'program_head', 'dean', 'hr'), rater_role"
)->fetchAll();

$recentSubmissions = db()->query(
    "SELECT
        s.id,
        s.rater_role,
        s.submitted_at,
        s.rater_user_id,
        u.full_name AS rater_name,
        t.full_name AS target_name,
        p.period_name
     FROM evaluation_submissions s
     INNER JOIN teachers t ON t.id = s.teacher_id
     LEFT JOIN users u ON u.id = s.rater_user_id
     LEFT JOIN evaluation_periods p ON p.id = s.period_id
     ORDER BY s.id DESC
     LIMIT 200"
)->fetchAll();

$raterRoleLabels = [
    'student' => 'Student',
    'program_head' => 'Program Head',
    'dean' => 'Dean',
    'hr' => 'HR Final Review',
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
	<meta charset="UTF-8">
	<meta name="viewport" content="width=device-width, initial-scale=1.0">
	<title>Data Export & Report Generation | SuperAdmin</title>
	<link rel="stylesheet" href="<?php echo htmlspecialchars(superadminAssetUrl('css/style.css')); ?>">
</head>
<body data-page="reports">
	<?php superadminRenderShellStart($user, 'reports', 'Data Export & Report Generation', 'Generate compliance-ready score and audit reports.'); ?>
		<?php if ($message !== ''): ?><p class="alert alert-success"><?php echo htmlspecialchars($message); ?></p><?php endif; ?>
		<section class="admin-panel">
			<p>Export teacher composite scores and audit activity logs for compliance and governance.</p>
			<p>Generated AI insights: <strong><?php echo $aiInsightTotal; ?></strong></p>
			<div class="admin-actions">
				<a class="logout-link" href="ai_insights.php">Open AI Insights Module</a>
				<a class="logout-link js-export-link" href="export_report.php?type=scores&format=csv">Export Scores CSV</a>
				<a class="logout-link js-export-link" href="export_report.php?type=scores&format=pdf" target="_blank">Open Scores PDF View</a>
				<a class="logout-link js-export-link" href="export_report.php?type=submissions&format=csv">Export Submitted Evaluations CSV</a>
				<a class="logout-link js-export-link" href="export_report.php?type=submissions&format=pdf" target="_blank">Open Submitted Evaluations PDF View</a>
				<a class="logout-link js-export-link" href="export_report.php?type=ai_insights&format=csv">Export AI Insights CSV</a>
				<a class="logout-link js-export-link" href="export_report.php?type=ai_insights&format=pdf" target="_blank">Open AI Insights PDF View</a>
				<a class="logout-link js-export-link" href="export_report.php?type=audit&format=csv">Export Audit CSV</a>
				<a class="logout-link js-export-link" href="export_report.php?type=audit&format=pdf" target="_blank">Open Audit PDF View</a>
			</div>
		</section>

		<section class="admin-panel">
			<h2>Submitted Evaluations Overview</h2>
			<p>Total submitted evaluations: <strong><?php echo $submissionTotal; ?></strong></p>
			<table class="admin-table">
				<thead>
					<tr>
						<th>Rater Role</th>
						<th>Total Submissions</th>
						<th>Targets Evaluated</th>
					</tr>
				</thead>
				<tbody>
					<?php if ($roleSummary === []): ?>
						<tr><td colspan="3">No submitted evaluations yet.</td></tr>
					<?php else: ?>
						<?php foreach ($roleSummary as $row): ?>
							<?php $roleKey = (string) ($row['rater_role'] ?? ''); ?>
							<tr>
								<td><?php echo htmlspecialchars((string) ($raterRoleLabels[$roleKey] ?? ucwords(str_replace('_', ' ', $roleKey)))); ?></td>
								<td><?php echo (int) ($row['total_submissions'] ?? 0); ?></td>
								<td><?php echo (int) ($row['targets_evaluated'] ?? 0); ?></td>
							</tr>
						<?php endforeach; ?>
					<?php endif; ?>
				</tbody>
			</table>
		</section>

		<section class="admin-panel">
			<h2>Recent Submitted Evaluations</h2>
			<table class="admin-table">
				<thead>
					<tr>
						<th>ID</th>
						<th>Submitted At</th>
						<th>Rater Role</th>
						<th>Rater</th>
						<th>Target</th>
						<th>Evaluation Period</th>
					</tr>
				</thead>
				<tbody>
					<?php if ($recentSubmissions === []): ?>
						<tr><td colspan="6">No submitted evaluations yet.</td></tr>
					<?php else: ?>
						<?php foreach ($recentSubmissions as $submission): ?>
							<?php
								$roleKey = (string) ($submission['rater_role'] ?? '');
								$raterName = trim((string) ($submission['rater_name'] ?? ''));
								$raterDisplay = $roleKey === 'student'
									? 'Anonymous Student'
									: ($raterName !== '' ? $raterName : 'System/Unknown');
							?>
							<tr>
								<td><?php echo (int) ($submission['id'] ?? 0); ?></td>
								<td><?php echo htmlspecialchars((string) ($submission['submitted_at'] ?? '')); ?></td>
								<td><?php echo htmlspecialchars((string) ($raterRoleLabels[$roleKey] ?? ucwords(str_replace('_', ' ', $roleKey)))); ?></td>
								<td><?php echo htmlspecialchars($raterDisplay); ?></td>
								<td><?php echo htmlspecialchars((string) ($submission['target_name'] ?? '')); ?></td>
								<td><?php echo htmlspecialchars((string) ($submission['period_name'] ?? 'N/A')); ?></td>
							</tr>
						<?php endforeach; ?>
					<?php endif; ?>
				</tbody>
			</table>
		</section>
	<?php superadminRenderShellEnd(); ?>
	<script src="../assets/js/reports.js"></script>
    <script src="../assets/js/alertify-lite.js"></script>
    <script src="../assets/js/app-notify.js"></script>
</body>
</html>


