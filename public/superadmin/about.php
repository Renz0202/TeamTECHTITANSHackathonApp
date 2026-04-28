<?php

declare(strict_types=1);

require_once __DIR__ . '/../../app/core/auth.php';
require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/core/evaluation_submission.php';
require_once __DIR__ . '/../../app/core/system_settings.php';
require_once __DIR__ . '/_shell.php';

authRequireRole(['admin', 'superadmin']);
$user = authUser();
$roleWeights = evaluationRoleWeightMap();
$studentWeight = (float) ($roleWeights['student'] ?? 50.00);
$programHeadWeight = (float) ($roleWeights['program_head'] ?? 30.00);
$deanWeight = (float) ($roleWeights['dean'] ?? 20.00);
$evaluationTargetCount = systemSettingInt('evaluation_target_count', 100);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>About | <?php echo APP_NAME; ?></title>
    <link rel="stylesheet" href="<?php echo htmlspecialchars(superadminAssetUrl('css/style.css')); ?>">
</head>
<body data-page="about-module">
    <?php superadminRenderShellStart($user, 'about', 'About: GRC Evaluation Framework', 'Official process flow, scoring model, and platform capabilities.'); ?>
        <section class="admin-panel">
            <h2>Role-Based Process</h2>
            <ul>
                <li>Student evaluates enrolled professor (scoped by enrollment mapping).</li>
                <li>Program Head evaluates professors under their assigned program.</li>
                <li>Dean evaluates Program Heads.</li>
                <li>HR performs final review and decision.</li>
                <li>Registrar manages student-subject-professor enrollment uploads and mapping.</li>
            </ul>
        </section>

        <section class="admin-panel">
            <h2>Evaluation Weights</h2>
            <ul>
                <li>Student: <strong><?php echo htmlspecialchars(evaluationFormatPercent($studentWeight)); ?>%</strong></li>
                <li>Program Head: <strong><?php echo htmlspecialchars(evaluationFormatPercent($programHeadWeight)); ?>%</strong></li>
                <li>Dean: <strong><?php echo htmlspecialchars(evaluationFormatPercent($deanWeight)); ?>%</strong></li>
            </ul>
            <p>Composite score uses weighted averages and is shown in dashboard analytics and reports.</p>
        </section>

        <section class="admin-panel">
            <h2>Core Capabilities</h2>
            <ul>
                <li>Role-based login and scoped evaluation targets.</li>
                <li>Separate forms per rater role with configurable questions and percentages.</li>
                <li>Student anonymity support and complete audit trail logging.</li>
                <li>Real-time summary metrics and top composite analytics.</li>
                <li>AI-generated insight reports per teacher and evaluation period.</li>
                <li>CSV/PDF exports for scores, submissions, and audit logs.</li>
                <li>Automated reminder queue and processing controls.</li>
            </ul>
        </section>

        <section class="admin-panel">
            <h2>Success Metric</h2>
            <p>Collect <strong><?php echo (int) $evaluationTargetCount; ?>+</strong> evaluations and generate reports instantly.</p>
            <p>Signed in as: <strong><?php echo htmlspecialchars((string) ($user['full_name'] ?? '')); ?></strong></p>
        </section>
    <?php superadminRenderShellEnd(); ?>
    <script src="../assets/js/alertify-lite.js"></script>
    <script src="../assets/js/app-notify.js"></script>
</body>
</html>

