<?php

declare(strict_types=1);

require_once __DIR__ . '/../../app/core/auth.php';
require_once __DIR__ . '/../../app/core/security.php';
require_once __DIR__ . '/../../app/core/evaluation_submission.php';
require_once __DIR__ . '/../superadmin/_shell.php';

authRequireRole(['student']);
$user = authUser();
$criteria = evaluationCriteriaByRole('student');
$roleWeights = evaluationRoleWeightMap();
$studentWeight = (float) ($roleWeights['student'] ?? 50.00);
$targetBundle = evaluationTeacherTargetsForStudent((int) ($user['id'] ?? 0));
$teachers = is_array($targetBundle['rows'] ?? null) ? $targetBundle['rows'] : [];
$teacherSource = (string) ($targetBundle['source'] ?? 'none');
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
        $error = 'Please select a Professor (Employee).';
    } elseif ($error === '' && evaluationSubmit($teacherId, 'student', (int) $user['id'], is_array($scores) ? $scores : [], $extraDetails)) {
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
    <title>Student Evaluation</title>
    <link rel="stylesheet" href="<?php echo htmlspecialchars(superadminAssetUrl('css/style.css')); ?>">
</head>
<body data-page="student-evaluation">
    <?php superadminRenderShellStart(
        $user,
        'evaluation',
        'Student Evaluation Form (' . evaluationFormatPercent($studentWeight) . '%)',
        'Evaluate teaching performance using the standard student scale.'
    ); ?>
        <?php if ($message !== ''): ?><p class="alert alert-success"><?php echo htmlspecialchars($message); ?></p><?php endif; ?>
        <?php if ($error !== ''): ?><p class="alert"><?php echo htmlspecialchars($error); ?></p><?php endif; ?>
        <?php if ($teacherSource === 'program_fallback'): ?>
            <p class="alert">No subject enrollment record found yet. Showing professors under your program as temporary fallback.</p>
        <?php elseif ($teacherSource === 'none'): ?>
            <p class="alert">No assigned professor found for your account yet. Please contact Superadmin to map your enrolled subjects.</p>
        <?php endif; ?>

        <section class="admin-panel">
            <h2>Evaluation Scope</h2>
            <p>Select a professor from your mapped enrollment list, then complete all criteria before submitting.</p>
        </section>

        <form method="post" class="eval-panel" data-confirm="Submit this student evaluation now?" data-eval-gate-select="teacher">
            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf); ?>">
            <div class="eval-field">
                <label for="teacher">Professor (Enrolled Subject)</label>
                <select id="teacher" name="teacher_id" required <?php echo $teachers === [] ? 'disabled' : ''; ?>>
                    <option value="">Select Professor</option>
                    <?php foreach ($teachers as $teacher): ?>
                        <?php
                            $programName = (string) ($teacher['program_name'] ?? 'N/A');
                            $subjectName = trim((string) ($teacher['subject_name'] ?? ''));
                            $subjectCode = trim((string) ($teacher['subject_code'] ?? ''));
                            $sectionName = trim((string) ($teacher['section_name'] ?? ''));
                            $schedId = trim((string) ($teacher['sched_id'] ?? ''));
                            $scheduleText = trim((string) ($teacher['schedule_text'] ?? ''));
                            $subjectLabel = trim($subjectCode . ($subjectCode !== '' && $subjectName !== '' ? ' - ' : '') . $subjectName);
                            $scheduleLabelParts = [];
                            if ($sectionName !== '') {
                                $scheduleLabelParts[] = 'Section: ' . $sectionName;
                            }
                            if ($schedId !== '') {
                                $scheduleLabelParts[] = 'SchedID: ' . $schedId;
                            }
                            if ($scheduleText !== '') {
                                $scheduleLabelParts[] = $scheduleText;
                            }
                            $scheduleLabel = implode(' | ', $scheduleLabelParts);
                        ?>
                        <option value="<?php echo (int) $teacher['id']; ?>">
                            <?php echo htmlspecialchars((string) $teacher['full_name']); ?>
                            (<?php echo htmlspecialchars($programName); ?><?php echo $subjectLabel !== '' ? ' | ' . htmlspecialchars($subjectLabel) : ''; ?><?php echo $scheduleLabel !== '' ? ' | ' . htmlspecialchars($scheduleLabel) : ''; ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <fieldset data-eval-gate-content hidden disabled>
                <div class="eval-likert-guide">
                    <strong>Rating Scale:</strong>
                    1 - Strongly Disagree,
                    2 - Disagree,
                    3 - Neutral,
                    4 - Agree,
                    5 - Strongly Agree
                </div>

                <?php
                    $currentSection = '';
                    $scaleLabels = [
                        1 => 'Strongly Disagree',
                        2 => 'Disagree',
                        3 => 'Neutral',
                        4 => 'Agree',
                        5 => 'Strongly Agree',
                    ];
                ?>
                <?php foreach ($criteria as $criterion): ?>
                    <?php
                        $fullLabel = (string) $criterion['criterion_label'];
                        $parts = explode(' - ', $fullLabel, 2);
                        $section = count($parts) === 2 ? $parts[0] : 'Questionnaire';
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

                <h2 class="eval-section-title">Required Comment</h2>
                <div class="eval-field">
                    <label for="comment_general">Additional feedback (required)</label>
                    <textarea
                        id="comment_general"
                        name="comment_general"
                        rows="4"
                        required
                        placeholder="Share any specific praise, concerns, or suggestions you want the professor to know."></textarea>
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
