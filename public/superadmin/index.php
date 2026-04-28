<?php

declare(strict_types=1);

require_once __DIR__ . '/../../app/core/auth.php';
require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/core/database.php';
require_once __DIR__ . '/../../app/core/evaluation.php';
require_once __DIR__ . '/../../app/core/evaluation_submission.php';
require_once __DIR__ . '/_shell.php';

authRequireRole(['admin', 'superadmin']);
$user = authUser();
$message = trim((string) ($_GET['message'] ?? ''));
$highlight = trim((string) ($_GET['highlight'] ?? ''));

$stats = [
    'users_total' => 0,
    'users_locked' => 0,
    'users_inactive' => 0,
    'teachers_total' => 0,
    'submissions_total' => 0,
];

$statsQuery = db()->query(
    "SELECT
        (SELECT COUNT(*) FROM users) AS users_total,
        (SELECT COUNT(*) FROM users WHERE locked_until IS NOT NULL AND locked_until > NOW()) AS users_locked,
        (SELECT COUNT(*) FROM users WHERE is_active = 0) AS users_inactive,
        (SELECT COUNT(*) FROM teachers) AS teachers_total,
        (SELECT COUNT(*) FROM evaluation_submissions) AS submissions_total"
);
$row = $statsQuery->fetch();
if ($row) {
    $stats = $row;
}

$topComposite = array_slice(evaluationTeacherCompositeScores(), 0, 5);
$roleWeights = evaluationRoleWeightMap();
$studentWeight = (float) ($roleWeights['student'] ?? 50.00);
$programHeadWeight = (float) ($roleWeights['program_head'] ?? 30.00);
$deanWeight = (float) ($roleWeights['dean'] ?? 20.00);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Superadmin | <?php echo APP_NAME; ?></title>
    <link rel="stylesheet" href="<?php echo htmlspecialchars(superadminAssetUrl('css/style.css')); ?>">
</head>
<body data-page="superadmin-dashboard">
    <?php superadminRenderShellStart(
        $user,
        'dashboard',
        'Superadmin Dashboard',
        'Modules are now in the sidebar. Profile and logout are in the top bar.'
    ); ?>
        <section class="admin-panel">
            <h2>Welcome, <?php echo htmlspecialchars($user['full_name']); ?></h2>
            <p class="lead">Evaluation flow is role-based: Student to Professor, Program Head to Professor, Dean to Program Head, then HR final review.</p>
            <p class="summary">Professor composite uses Student + Program Head inputs, while Dean to Program Head is finalized through HR final review. Configured weights: <strong>Student <?php echo htmlspecialchars(evaluationFormatPercent($studentWeight)); ?>%</strong>, <strong>Program Head <?php echo htmlspecialchars(evaluationFormatPercent($programHeadWeight)); ?>%</strong>, <strong>Dean <?php echo htmlspecialchars(evaluationFormatPercent($deanWeight)); ?>%</strong>.</p>
            <?php if ($message !== ''): ?>
                <p class="success-banner"><?php echo htmlspecialchars($message); ?></p>
            <?php endif; ?>
        </section>

        <section class="super-grid">
            <article class="super-card">
                <h3>Total Users</h3>
                <strong id="stat-users-total"><?php echo (int) $stats['users_total']; ?></strong>
                <p>All active and inactive accounts in the platform.</p>
            </article>
            <article class="super-card">
                <h3>Locked Accounts</h3>
                <strong id="stat-users-locked"><?php echo (int) $stats['users_locked']; ?></strong>
                <p>Accounts temporarily locked after failed login attempts.</p>
            </article>
            <article class="super-card">
                <h3>Teachers</h3>
                <strong id="stat-teachers-total"><?php echo (int) $stats['teachers_total']; ?></strong>
                <p>Teachers loaded for evaluation processing.</p>
            </article>
            <article class="super-card<?php echo $highlight === 'submissions' ? ' is-highlighted' : ''; ?>" id="submissions-card">
                <h3>Evaluations Submitted</h3>
                <strong id="stat-submissions-total"><?php echo (int) $stats['submissions_total']; ?></strong>
                <p>Progress against the 100+ evaluation goal.</p>
            </article>
        </section>

        <section>
            <h2>Top Composite Scores</h2>
            <div class="table-scroll">
                <table class="rank-table">
                    <thead>
                        <tr>
                            <th>Teacher</th>
                            <th>Program</th>
                            <th>Student (<?php echo htmlspecialchars(evaluationFormatPercent($studentWeight)); ?>%)</th>
                            <th>Program Head (<?php echo htmlspecialchars(evaluationFormatPercent($programHeadWeight)); ?>%)</th>
                            <th>Composite</th>
                        </tr>
                    </thead>
                    <tbody id="top-composite-body">
                        <?php if ($topComposite === []): ?>
                            <tr>
                                <td colspan="5">No evaluation data yet.</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($topComposite as $item): ?>
                                <tr>
                                    <td><?php echo htmlspecialchars((string) $item['teacher_name']); ?></td>
                                    <td><?php echo htmlspecialchars((string) ($item['program_name'] ?? 'N/A')); ?></td>
                                    <td><?php echo number_format((float) $item['student_avg'], 2); ?></td>
                                    <td><?php echo number_format((float) $item['program_head_avg'], 2); ?></td>
                                    <td><strong><?php echo number_format((float) $item['composite_score'], 2); ?></strong></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </section>
    <?php superadminRenderShellEnd(); ?>

    <script src="../assets/js/admin.js"></script>
    <script>
        (function () {
            <?php if ($highlight === 'submissions'): ?>
            var submissionsCard = document.getElementById('submissions-card');
            if (submissionsCard) {
                submissionsCard.scrollIntoView({ behavior: 'smooth', block: 'center' });
            }
            <?php endif; ?>
        })();
    </script>
    <script src="../assets/js/alertify-lite.js"></script>
    <script src="../assets/js/app-notify.js"></script>
</body>
</html>
