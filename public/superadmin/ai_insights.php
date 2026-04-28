<?php

declare(strict_types=1);

require_once __DIR__ . '/../../app/core/auth.php';
require_once __DIR__ . '/../../app/core/security.php';
require_once __DIR__ . '/../../app/core/system_settings.php';
require_once __DIR__ . '/../../app/core/ai_insights.php';
require_once __DIR__ . '/_shell.php';

authRequireRole(['admin', 'superadmin']);
$actor = authUser();
$message = trim((string) ($_GET['message'] ?? ''));
$error = '';

$periods = aiInsightsAvailablePeriods();
$selectedPeriodId = (int) ($_GET['period_id'] ?? $_POST['period_id'] ?? 0);
if ($selectedPeriodId <= 0 && $periods !== []) {
    foreach ($periods as $period) {
        if ((int) ($period['is_active'] ?? 0) === 1) {
            $selectedPeriodId = (int) ($period['id'] ?? 0);
            break;
        }
    }
    if ($selectedPeriodId <= 0) {
        $selectedPeriodId = (int) ($periods[0]['id'] ?? 0);
    }
}

$selectedTeacherId = (int) ($_GET['teacher_id'] ?? $_POST['teacher_id'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    securityRequireCsrf($_POST['csrf_token'] ?? null);
    $action = (string) ($_POST['action'] ?? '');
    if ($action === 'generate_insight') {
        $selectedPeriodId = (int) ($_POST['period_id'] ?? 0);
        $selectedTeacherId = (int) ($_POST['teacher_id'] ?? 0);
        $forceRegenerate = isset($_POST['force_regenerate']) && (string) ($_POST['force_regenerate'] ?? '0') === '1';

        $insight = aiInsightsGenerateForTeacherPeriod(
            $selectedTeacherId,
            $selectedPeriodId,
            (int) ($actor['id'] ?? 0),
            $forceRegenerate
        );

        if ($insight) {
            $flash = $forceRegenerate ? 'AI insight regenerated successfully.' : 'AI insight generated successfully.';
            header(
                'Location: ai_insights.php?period_id=' . urlencode((string) $selectedPeriodId) .
                '&teacher_id=' . urlencode((string) $selectedTeacherId) .
                '&message=' . urlencode($flash)
            );
            exit;
        }

        $error = aiInsightsLastError() !== '' ? aiInsightsLastError() : 'Unable to generate AI insight right now.';
    }
}

$teachers = aiInsightsTeacherOptions($selectedPeriodId > 0 ? $selectedPeriodId : null);
if ($selectedTeacherId <= 0 && $teachers !== []) {
    $selectedTeacherId = (int) ($teachers[0]['id'] ?? 0);
}
if ($selectedTeacherId > 0) {
    $teacherExistsInOptions = false;
    foreach ($teachers as $teacher) {
        if ((int) ($teacher['id'] ?? 0) === $selectedTeacherId) {
            $teacherExistsInOptions = true;
            break;
        }
    }
    if (!$teacherExistsInOptions && $teachers !== []) {
        $selectedTeacherId = (int) ($teachers[0]['id'] ?? 0);
    }
}

$recentInsights = aiInsightsRecent(10);
$openAiConfigured = trim((string) systemSetting('openai_api_key', '')) !== '' || trim((string) getenv('OPENAI_API_KEY')) !== '';
$aiEnabled = aiInsightsEnabled();
$csrf = securityCsrfToken();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>AI Insights | Superadmin</title>
    <link rel="stylesheet" href="<?php echo htmlspecialchars(superadminAssetUrl('css/style.css')); ?>">
</head>
<body data-page="ai-insights">
    <?php superadminRenderShellStart($actor, 'ai_insights', 'AI Generated Insights', 'Generate a narrative summary per teacher and period using submitted evaluations.'); ?>
        <?php if ($message !== ''): ?><p class="alert alert-success"><?php echo htmlspecialchars($message); ?></p><?php endif; ?>
        <?php if ($error !== ''): ?><p class="alert"><?php echo htmlspecialchars($error); ?></p><?php endif; ?>
        <?php if (!$aiEnabled): ?><p class="alert">AI Insights are currently disabled in System Settings.</p><?php endif; ?>

        <section class="admin-panel">
            <h2>Generate Insight</h2>
            <p>
                Engine status:
                <strong><?php echo $openAiConfigured ? 'OpenAI API configured' : 'Rule-based fallback (no OpenAI key set)'; ?></strong>
            </p>
            <form method="post" class="eval-panel" data-confirm="Generate AI insight for this teacher and period now?">
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf); ?>">
                <input type="hidden" name="action" value="generate_insight">

                <div class="eval-field">
                    <label for="period_id">Evaluation Period</label>
                    <select id="period_id" name="period_id" required>
                        <option value="">Select Period</option>
                        <?php foreach ($periods as $period): ?>
                            <?php $periodId = (int) ($period['id'] ?? 0); ?>
                            <option value="<?php echo $periodId; ?>" <?php echo $selectedPeriodId === $periodId ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars((string) ($period['period_name'] ?? '')); ?>
                                (<?php echo htmlspecialchars((string) ($period['starts_at'] ?? '')); ?> to <?php echo htmlspecialchars((string) ($period['ends_at'] ?? '')); ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="eval-field">
                    <label for="teacher_id">Evaluation Target</label>
                    <select id="teacher_id" name="teacher_id" required>
                        <option value="">Select Teacher or Program Head</option>
                        <?php foreach ($teachers as $teacher): ?>
                            <?php $teacherId = (int) ($teacher['id'] ?? 0); ?>
                            <option value="<?php echo $teacherId; ?>" <?php echo $selectedTeacherId === $teacherId ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars((string) ($teacher['full_name'] ?? '')); ?>
                                (<?php echo htmlspecialchars((string) ($teacher['program_name'] ?? 'N/A')); ?> | <?php echo htmlspecialchars((string) ($teacher['evaluation_subject_role'] ?? '')); ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="eval-field">
                    <label for="force_regenerate">
                        <input type="checkbox" id="force_regenerate" name="force_regenerate" value="1">
                        Force regenerate even if an insight already exists
                    </label>
                </div>

                <div class="admin-actions">
                    <button type="submit" <?php echo (!$aiEnabled || $periods === [] || $teachers === []) ? 'disabled' : ''; ?>>Generate Insight</button>
                </div>
            </form>
        </section>

        <section class="admin-panel">
            <h2>Recent AI Insights</h2>
            <p class="ai-insights-note">Use <strong>View</strong> to open the full insight in a modal. If the modal is unavailable, the same link opens the standalone detail page.</p>
            <table class="admin-table">
                <thead>
                    <tr>
                        <th>Generated At</th>
                        <th>Target</th>
                        <th>Program</th>
                        <th>Period</th>
                        <th>Engine</th>
                        <th>Open</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($recentInsights === []): ?>
                        <tr><td colspan="6">No AI insights generated yet.</td></tr>
                    <?php else: ?>
                        <?php foreach ($recentInsights as $item): ?>
                            <tr>
                                <td><?php echo htmlspecialchars((string) ($item['generated_at'] ?? '')); ?></td>
                                <td><?php echo htmlspecialchars((string) ($item['teacher_name'] ?? '')); ?></td>
                                <td><?php echo htmlspecialchars((string) ($item['program_name'] ?? 'N/A')); ?></td>
                                <td><?php echo htmlspecialchars((string) ($item['period_name'] ?? '')); ?></td>
                                <td>
                                    <?php echo htmlspecialchars((string) ($item['source_engine'] ?? 'rules')); ?>
                                    <?php if ((string) ($item['model_name'] ?? '') !== ''): ?>
                                        <br><small><?php echo htmlspecialchars((string) $item['model_name']); ?></small>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <a
                                        class="logout-link js-ai-insight-view"
                                        href="ai_insight_view.php?teacher_id=<?php echo urlencode((string) ($item['teacher_id'] ?? '0')); ?>&period_id=<?php echo urlencode((string) ($item['period_id'] ?? '0')); ?>"
                                        data-fragment-url="ai_insight_view.php?teacher_id=<?php echo urlencode((string) ($item['teacher_id'] ?? '0')); ?>&period_id=<?php echo urlencode((string) ($item['period_id'] ?? '0')); ?>&fragment=1"
                                        data-title="<?php echo htmlspecialchars((string) ($item['teacher_name'] ?? 'AI Insight')); ?>"
                                    >View</a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </section>
    <?php superadminRenderShellEnd(); ?>
    <div id="aiInsightModal" class="ai-insight-modal-backdrop" hidden aria-hidden="true">
        <div class="ai-insight-modal-card" role="dialog" aria-modal="true" aria-labelledby="aiInsightModalTitle">
            <div class="ai-insight-modal-head">
                <div>
                    <h2 id="aiInsightModalTitle">Insight Details</h2>
                    <p id="aiInsightModalSubtitle" class="ai-insight-modal-subtitle">Generated AI insight preview</p>
                </div>
            </div>
            <div id="aiInsightModalContent" class="ai-insight-modal-body">
                <p class="muted">Loading insight...</p>
            </div>
            <div class="ai-insight-modal-actions">
                <button id="closeAiInsightModal" class="ai-insight-modal-btn secondary" type="button">Close</button>
                <a id="openAiInsightPage" class="ai-insight-modal-btn primary" href="ai_insight_view.php">Open Page</a>
            </div>
        </div>
    </div>
    <script src="<?php echo htmlspecialchars(superadminAssetUrl('js/alertify-lite.js')); ?>"></script>
    <script src="<?php echo htmlspecialchars(superadminAssetUrl('js/app-notify.js')); ?>"></script>
    <script src="<?php echo htmlspecialchars(superadminAssetUrl('js/ai_insights.js')); ?>"></script>
</body>
</html>
