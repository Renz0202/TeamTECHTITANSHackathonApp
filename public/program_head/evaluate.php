<?php

declare(strict_types=1);

require_once __DIR__ . '/../../app/core/auth.php';
require_once __DIR__ . '/../../app/core/security.php';
require_once __DIR__ . '/../../app/core/evaluation_submission.php';
require_once __DIR__ . '/../superadmin/_shell.php';

authRequireRole(['program_head']);
$user = authUser();
$criteria = evaluationCriteriaByRole('program_head');
$roleWeights = evaluationRoleWeightMap();
$programHeadWeight = (float) ($roleWeights['program_head'] ?? 30.00);
$teachers = evaluationTeacherTargetsForProgramHead((int) ($user['id'] ?? 0));
$message = trim((string) ($_GET['message'] ?? ''));
$error = '';
$submissionRedirect = 'evaluate.php?message=' . urlencode('Evaluation submitted successfully.');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    securityRequireCsrf($_POST['csrf_token'] ?? null);
    $teacherId = (int) ($_POST['teacher_id'] ?? 0);
    $scores = $_POST['score'] ?? [];
    $strengths = trim((string) ($_POST['comment_strengths'] ?? ''));
    $improvements = trim((string) ($_POST['comment_improvements'] ?? ''));
    $extraDetails = [];
    if ($strengths === '') {
        $error = 'Please describe the professor\'s strengths.';
    } else {
        $extraDetails['comment_strengths'] = $strengths;
    }
    if ($improvements === '') {
        $error = $error !== '' ? $error : 'Please suggest areas for improvement.';
    } else {
        $extraDetails['comment_improvements'] = $improvements;
    }

    if ($teacherId <= 0) {
        $error = 'Please select a Professor (Employee).';
    } elseif ($error === '' && evaluationSubmit($teacherId, 'program_head', (int) $user['id'], is_array($scores) ? $scores : [], $extraDetails)) {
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
    <title>Program Head Evaluation</title>
    <link rel="stylesheet" href="<?php echo htmlspecialchars(superadminAssetUrl('css/style.css')); ?>">
</head>
<body data-page="program-head-evaluation">
    <?php superadminRenderShellStart(
        $user,
        'evaluation',
        'Professor Evaluation Form (' . evaluationFormatPercent($programHeadWeight) . '%)',
        'Evaluate professors under your assigned program.'
    ); ?>
        <?php if ($message !== ''): ?><p class="alert alert-success"><?php echo htmlspecialchars($message); ?></p><?php endif; ?>
        <?php if ($error !== ''): ?><p class="alert"><?php echo htmlspecialchars($error); ?></p><?php endif; ?>
        <?php if ($teachers === []): ?><p class="alert">No professor found under your assigned program yet.</p><?php endif; ?>

        <section class="admin-panel">
            <h2>Evaluation Scope</h2>
            <p>This form is limited to professors within your assigned program and uses the Program Head criteria set.</p>
        </section>

        <form method="post" class="eval-panel" data-confirm="Submit this Program Head evaluation now?" data-eval-gate-select="teacher">
            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf); ?>">
            <div class="eval-field">
                <label for="teacher">Professor (Program Scope)</label>
                <select id="teacher" name="teacher_id" required <?php echo $teachers === [] ? 'disabled' : ''; ?>>
                    <option value="">Select Professor (Employee)</option>
                    <?php foreach ($teachers as $teacher): ?>
                        <option value="<?php echo (int) $teacher['id']; ?>"><?php echo htmlspecialchars((string) $teacher['full_name']); ?> (<?php echo htmlspecialchars((string) ($teacher['program_name'] ?? 'N/A')); ?>)</option>
                    <?php endforeach; ?>
                </select>
            </div>

            <fieldset data-eval-gate-content hidden disabled>
                <div class="eval-likert-guide">
                    <strong>Rating Scale:</strong>
                    5 - Excellent,
                    4 - Very Good,
                    3 - Good,
                    2 - Fair,
                    1 - Poor
                </div>

                <?php
                    $currentSection = '';
                    $scaleLabels = [5 => 'Excellent', 4 => 'Very Good', 3 => 'Good', 2 => 'Fair', 1 => 'Poor'];
                ?>
                <?php foreach ($criteria as $criterion): ?>
                    <?php
                        $fullLabel = (string) $criterion['criterion_label'];
                        $parts = explode(' - ', $fullLabel, 2);
                        $section = count($parts) === 2 ? $parts[0] : 'Course Evaluation';
                        $question = count($parts) === 2 ? $parts[1] : $fullLabel;
                        if ($section !== $currentSection):
                            $currentSection = $section;
                    ?>
                        <h2 class="eval-section-title"><?php echo htmlspecialchars($currentSection); ?></h2>
                    <?php endif; ?>

                    <div class="eval-criterion">
                        <div class="eval-criterion-title"><?php echo htmlspecialchars($question); ?></div>
                        <div class="eval-likert-row">
                            <?php foreach ($scaleLabels as $scoreValue => $scoreLabel): ?>
                                <label>
                                    <input type="radio" name="score[<?php echo htmlspecialchars((string) $criterion['criterion_code']); ?>]" value="<?php echo $scoreValue; ?>" required>
                                    <?php echo $scoreValue; ?>
                                </label>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endforeach; ?>

                <h2 class="eval-section-title">Comment Section (Required)</h2>
                <div class="eval-field">
                    <label for="comment_strengths">13. What are the strengths of the professor in handling the course? (required)</label>
                    <textarea id="comment_strengths" name="comment_strengths" rows="3" required></textarea>
                </div>
                <div class="eval-field">
                    <label for="comment_improvements">14. What areas of improvement would you suggest for the course? (required)</label>
                    <textarea id="comment_improvements" name="comment_improvements" rows="3" required></textarea>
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
