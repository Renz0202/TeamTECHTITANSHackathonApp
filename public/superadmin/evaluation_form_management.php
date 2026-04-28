<?php

declare(strict_types=1);

require_once __DIR__ . '/../../app/core/auth.php';
require_once __DIR__ . '/../../app/core/security.php';
require_once __DIR__ . '/../../app/core/evaluation_submission.php';
require_once __DIR__ . '/_shell.php';

authRequireRole(['superadmin']);
$actor = authUser();
$roleLabels = evaluationRaterRoleLabels();
$selectedRole = (string) ($_GET['role'] ?? $_POST['role'] ?? 'student');
$message = trim((string) ($_GET['message'] ?? ''));
$error = '';

if (!isset($roleLabels[$selectedRole])) {
    $selectedRole = 'student';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    securityRequireCsrf($_POST['csrf_token'] ?? null);
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'save_configuration') {
        $overallWeightRaw = (string) ($_POST['overall_weight'] ?? '');
        if (!is_numeric($overallWeightRaw)) {
            $error = 'Role percentage must be a valid number.';
        } else {
            $labelsById = is_array($_POST['criterion_label'] ?? null) ? $_POST['criterion_label'] : [];
            $weightsById = is_array($_POST['criterion_weight'] ?? null) ? $_POST['criterion_weight'] : [];

            $rowsById = [];
            foreach ($labelsById as $id => $label) {
                $numericId = (int) $id;
                if ($numericId <= 0) {
                    continue;
                }

                $rowsById[$numericId] = [
                    'label' => (string) $label,
                    'criterion_weight' => (string) ($weightsById[$id] ?? ''),
                ];
            }

            if (evaluationUpdateRoleConfiguration(
                $selectedRole,
                (float) $overallWeightRaw,
                $rowsById,
                (int) ($actor['id'] ?? 0)
            )) {
                header('Location: evaluation_form_management.php?role=' . urlencode($selectedRole) . '&message=' . urlencode('Evaluation form configuration updated.'));
                exit;
            }

            $error = evaluationLastError() !== '' ? evaluationLastError() : 'Unable to update evaluation form configuration right now.';
        }
    }
}

$roleWeights = evaluationRoleWeightMap();
$criteria = evaluationCriteriaConfigByRole($selectedRole);
$currentRoleWeight = (float) ($roleWeights[$selectedRole] ?? 0.0);
$totalRoleWeight = 0.0;
foreach ($roleWeights as $weightValue) {
    $totalRoleWeight += (float) $weightValue;
}
$csrf = securityCsrfToken();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Evaluation Form Management | SuperAdmin</title>
    <link rel="stylesheet" href="<?php echo htmlspecialchars(superadminAssetUrl('css/style.css')); ?>">
</head>
<body data-page="evaluation-config">
    <?php superadminRenderShellStart($actor, 'evaluation_form', 'Evaluation Form Management', 'Superadmin can edit all questions and percentages per rater role.'); ?>
        <?php if ($message !== ''): ?><p class="alert alert-success"><?php echo htmlspecialchars($message); ?></p><?php endif; ?>
        <?php if ($error !== ''): ?><p class="alert"><?php echo htmlspecialchars($error); ?></p><?php endif; ?>

        <section class="admin-panel">
            <div class="config-role-tabs" role="tablist" aria-label="Evaluation roles">
                <?php foreach ($roleLabels as $roleKey => $roleLabel): ?>
                    <a class="config-role-tab <?php echo $selectedRole === $roleKey ? 'is-active' : ''; ?>" href="evaluation_form_management.php?role=<?php echo urlencode($roleKey); ?>">
                        <?php echo htmlspecialchars($roleLabel); ?>
                    </a>
                <?php endforeach; ?>
            </div>

            <p class="config-meta">
                Current role percentage: <strong><?php echo htmlspecialchars(evaluationFormatPercent($currentRoleWeight)); ?>%</strong>
                | Total configured percentage: <strong><?php echo htmlspecialchars(evaluationFormatPercent($totalRoleWeight)); ?>%</strong>
            </p>
            <?php if (abs($totalRoleWeight - 100.00) > 0.01): ?>
                <p class="alert">Total percentage is not equal to 100%. Please adjust role percentages for correct composite scoring.</p>
            <?php endif; ?>

            <form method="post">
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf); ?>">
                <input type="hidden" name="action" value="save_configuration">
                <input type="hidden" name="role" value="<?php echo htmlspecialchars($selectedRole); ?>">

                <div class="config-overall-row">
                    <label for="overall_weight">Role Percentage (Overall Weight %)</label>
                    <input
                        id="overall_weight"
                        name="overall_weight"
                        type="number"
                        step="0.01"
                        min="0.01"
                        max="100"
                        required
                        value="<?php echo htmlspecialchars(evaluationFormatPercent($currentRoleWeight)); ?>"
                    >
                </div>

                <div class="config-table-wrap">
                    <table class="admin-table config-table">
                        <thead>
                            <tr>
                                <th>Code</th>
                                <th>Question</th>
                                <th>Question Weight</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if ($criteria === []): ?>
                                <tr>
                                    <td colspan="3">No criteria configured for this role yet.</td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($criteria as $criterion): ?>
                                    <?php $criterionId = (int) ($criterion['id'] ?? 0); ?>
                                    <tr>
                                        <td>
                                            <code><?php echo htmlspecialchars((string) ($criterion['criterion_code'] ?? '')); ?></code>
                                        </td>
                                        <td>
                                            <input
                                                type="text"
                                                name="criterion_label[<?php echo $criterionId; ?>]"
                                                maxlength="160"
                                                required
                                                value="<?php echo htmlspecialchars((string) ($criterion['criterion_label'] ?? '')); ?>"
                                            >
                                        </td>
                                        <td>
                                            <input
                                                type="number"
                                                name="criterion_weight[<?php echo $criterionId; ?>]"
                                                step="0.01"
                                                min="0.01"
                                                max="100"
                                                required
                                                value="<?php echo htmlspecialchars(evaluationFormatPercent((float) ($criterion['criterion_weight'] ?? 0.00))); ?>"
                                            >
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>

                <div class="admin-actions">
                    <button type="submit">Save Evaluation Form Settings</button>
                </div>
            </form>
        </section>
    <?php superadminRenderShellEnd(); ?>
    <script src="../assets/js/alertify-lite.js"></script>
    <script src="../assets/js/app-notify.js"></script>
</body>
</html>

