<?php

declare(strict_types=1);

require_once __DIR__ . '/../../app/core/auth.php';
require_once __DIR__ . '/../../app/core/security.php';
require_once __DIR__ . '/../../app/core/evaluation_submission.php';
require_once __DIR__ . '/../superadmin/_shell.php';

authRequireRole(['dean']);
$user = authUser();
$criteria = evaluationCriteriaByRole('dean');
$roleWeights = evaluationRoleWeightMap();
$deanWeight = (float) ($roleWeights['dean'] ?? 20.00);
$teachers = evaluationTeacherTargetsForDean((int) ($user['id'] ?? 0));
$message = trim((string) ($_GET['message'] ?? ''));
$error = '';
$submissionRedirect = 'evaluate.php?message=' . urlencode('Evaluation submitted successfully.');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    securityRequireCsrf($_POST['csrf_token'] ?? null);
    $teacherId = (int) ($_POST['teacher_id'] ?? 0);
    $scores = $_POST['score'] ?? [];
    $comment = trim((string) ($_POST['comment_general'] ?? ''));
    $extraDetails = [];
    if ($comment === '') {
        $error = 'Please provide your comment before submitting.';
    } else {
        $extraDetails['comment_general'] = $comment;
    }

    if ($teacherId <= 0) {
        $error = 'Please select a Program Head.';
    } elseif ($error === '' && evaluationSubmit($teacherId, 'dean', (int) $user['id'], is_array($scores) ? $scores : [], $extraDetails)) {
        header('Location: ' . $submissionRedirect);
        exit;
    } else {
        $error = evaluationLastError() !== '' ? evaluationLastError() : 'Unable to submit evaluation right now.';
    }
}

$csrf = securityCsrfToken();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dean Evaluation</title>
    <link rel="stylesheet" href="<?php echo htmlspecialchars(superadminAssetUrl('css/style.css')); ?>">
</head>
<body data-page="dean-evaluation">
    <?php superadminRenderShellStart(
        $user,
        'evaluation',
        'Dean Evaluation Form (' . evaluationFormatPercent($deanWeight) . '%)',
        'Evaluate Program Heads under your scope.'
    ); ?>
        <?php if ($message !== ''): ?><p class="alert alert-success"><?php echo htmlspecialchars($message); ?></p><?php endif; ?>
        <?php if ($error !== ''): ?><p class="alert"><?php echo htmlspecialchars($error); ?></p><?php endif; ?>
        <?php if ($teachers === []): ?><p class="alert">No Program Head found for evaluation yet.</p><?php endif; ?>

        <section class="admin-panel">
            <h2>Evaluation Scope</h2>
            <p>This form is restricted to the Program Heads that fall under your assigned dean scope.</p>
        </section>

        <form method="post" class="eval-panel" data-confirm="Submit this Dean evaluation now?" data-eval-gate-select="teacher_id">
            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf); ?>">
            <div class="eval-field">
                <label for="teacher_id">Program Head</label>
                <select id="teacher_id" name="teacher_id" required <?php echo $teachers === [] ? 'disabled' : ''; ?>>
                    <option value="">Select Program Head</option>
                    <?php foreach ($teachers as $teacher): ?>
                        <option value="<?php echo (int) $teacher['id']; ?>"><?php echo htmlspecialchars((string) $teacher['full_name']); ?> (<?php echo htmlspecialchars((string) ($teacher['program_name'] ?? 'N/A')); ?>)</option>
                    <?php endforeach; ?>
                </select>
            </div>

            <fieldset data-eval-gate-content hidden disabled>
                <?php foreach ($criteria as $criterion): ?>
                    <div class="eval-field">
                        <label><?php echo htmlspecialchars((string) $criterion['criterion_label']); ?> (1-5)</label>
                        <input type="number" name="score[<?php echo htmlspecialchars((string) $criterion['criterion_code']); ?>]" min="1" max="5" step="0.01" required>
                    </div>
                <?php endforeach; ?>

                <h2 class="eval-section-title">Required Comment</h2>
                <div class="eval-field">
                    <label for="comment_general">Additional feedback (required)</label>
                    <textarea
                        id="comment_general"
                        name="comment_general"
                        rows="4"
                        required
                        placeholder="Share overall observations or recommendations for this Program Head."></textarea>
                </div>

                <button type="submit" <?php echo $teachers === [] ? 'disabled' : ''; ?>>Submit Evaluation</button>
            </fieldset>
        </form>
    <?php superadminRenderShellEnd(); ?>
    <script src="../assets/js/alertify-lite.js"></script>
    <script src="../assets/js/app-notify.js"></script>
    <script src="../assets/js/evaluation-gate.js"></script>
</body>
</html>
