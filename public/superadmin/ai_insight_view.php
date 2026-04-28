<?php

declare(strict_types=1);

require_once __DIR__ . '/../../app/core/auth.php';
require_once __DIR__ . '/../../app/core/ai_insights.php';
require_once __DIR__ . '/_shell.php';
require_once __DIR__ . '/_ai_insight_detail.php';

authRequireRole(['admin', 'superadmin']);
$actor = authUser();
$teacherId = (int) ($_GET['teacher_id'] ?? 0);
$periodId = (int) ($_GET['period_id'] ?? 0);
$renderFragment = ((string) ($_GET['fragment'] ?? '0')) === '1';
$insight = aiInsightsGetRecord($teacherId, $periodId);
$backUrl = 'ai_insights.php';
if ($teacherId > 0 && $periodId > 0) {
    $backUrl .= '?teacher_id=' . urlencode((string) $teacherId) . '&period_id=' . urlencode((string) $periodId);
}

if ($renderFragment) {
    if (!$insight) {
        http_response_code(404);
        ?>
        <div class="alert">The selected AI insight could not be found.</div>
        <?php
        exit;
    }

    renderAiInsightDetail($insight, [
        'show_wrapper' => false,
    ]);
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>AI Insight Detail | Superadmin</title>
    <link rel="stylesheet" href="<?php echo htmlspecialchars(superadminAssetUrl('css/style.css')); ?>">
</head>
<body data-page="ai-insight-view">
    <?php superadminRenderShellStart($actor, 'ai_insights', 'AI Insight Detail', 'Review the full generated insight and supporting snapshot.'); ?>
        <section class="admin-panel">
            <div class="ai-insight-page-actions">
                <a class="button-link ghost" href="<?php echo htmlspecialchars($backUrl); ?>">Back to AI Insights</a>
            </div>
            <?php if (!$insight): ?>
                <p class="alert">The selected AI insight could not be found.</p>
            <?php else: ?>
                <?php renderAiInsightDetail($insight, [
                    'show_wrapper' => false,
                ]); ?>
            <?php endif; ?>
        </section>
    <?php superadminRenderShellEnd(); ?>
</body>
</html>
