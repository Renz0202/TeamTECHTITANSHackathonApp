<?php

declare(strict_types=1);

require_once __DIR__ . '/../../app/core/auth.php';
require_once __DIR__ . '/../../app/core/security.php';
require_once __DIR__ . '/../../app/core/database.php';
require_once __DIR__ . '/../../app/core/audit.php';
require_once __DIR__ . '/../../app/core/evaluation_submission.php';
require_once __DIR__ . '/../superadmin/_shell.php';

authRequireRole(['hr']);
$user = authUser();

$message = trim((string) ($_GET['message'] ?? ''));
$error = '';
$periodId = evaluationActivePeriodId();
$targets = evaluationTeacherTargetsForDean((int) ($user['id'] ?? 0));
$targetById = [];
foreach ($targets as $target) {
    $targetId = (int) ($target['id'] ?? 0);
    if ($targetId <= 0) {
        continue;
    }
    $targetById[$targetId] = $target;
}

$deanAverages = [];
$existingReviews = [];
if ($periodId !== null) {
    if ($targetById !== []) {
        $targetIds = array_keys($targetById);
        $placeholders = implode(',', array_fill(0, count($targetIds), '?'));

        $sql = "SELECT s.teacher_id, ROUND(AVG(sc.score), 2) AS dean_avg, COUNT(DISTINCT s.id) AS submission_count
                FROM evaluation_submissions s
                INNER JOIN evaluation_scores sc ON sc.submission_id = s.id
                WHERE s.rater_role = 'dean'
                  AND s.period_id = ?
                  AND s.teacher_id IN ($placeholders)
                GROUP BY s.teacher_id";
        $stmt = db()->prepare($sql);
        $params = array_merge([$periodId], $targetIds);
        $stmt->execute($params);
        foreach ($stmt->fetchAll() as $row) {
            $teacherId = (int) ($row['teacher_id'] ?? 0);
            if ($teacherId <= 0) {
                continue;
            }
            $deanAverages[$teacherId] = [
                'dean_avg' => (float) ($row['dean_avg'] ?? 0.0),
                'submission_count' => (int) ($row['submission_count'] ?? 0),
            ];
        }
    }

    $reviewStmt = db()->prepare('SELECT target_teacher_id, final_score, decision, remarks, finalized_at FROM hr_final_reviews WHERE period_id = :period_id');
    $reviewStmt->execute(['period_id' => $periodId]);
    foreach ($reviewStmt->fetchAll() as $review) {
        $teacherId = (int) ($review['target_teacher_id'] ?? 0);
        if ($teacherId <= 0) {
            continue;
        }
        $existingReviews[$teacherId] = $review;
    }
}

$selectedTargetId = (int) ($_GET['target_teacher_id'] ?? $_POST['target_teacher_id'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    securityRequireCsrf($_POST['csrf_token'] ?? null);
    $action = (string) ($_POST['action'] ?? '');
    if ($action === 'save_final_touch') {
        if ($periodId === null) {
            $error = 'No active evaluation period is available. Please contact Superadmin.';
        } elseif (!isset($targetById[$selectedTargetId])) {
            $error = 'Please select a valid Program Head target.';
        } else {
            $decision = (string) ($_POST['decision'] ?? 'for_review');
            $allowedDecisions = ['for_review', 'finalized', 'needs_followup'];
            if (!in_array($decision, $allowedDecisions, true)) {
                $decision = 'for_review';
            }

            $remarks = trim((string) ($_POST['remarks'] ?? ''));
            if (mb_strlen($remarks) > 2000) {
                $error = 'Remarks must be 2000 characters or less.';
            }

            $finalScoreRaw = trim((string) ($_POST['final_score'] ?? ''));
            $finalScore = null;
            if ($error === '' && $finalScoreRaw !== '') {
                if (!is_numeric($finalScoreRaw)) {
                    $error = 'Final score must be a valid number.';
                } else {
                    $value = (float) $finalScoreRaw;
                    if ($value < 1 || $value > 5) {
                        $error = 'Final score must be between 1 and 5.';
                    } else {
                        $finalScore = round($value, 2);
                    }
                }
            }

            if ($error === '') {
                $baseDeanAvg = (float) (($deanAverages[$selectedTargetId]['dean_avg'] ?? 0.0));
                $finalizedAt = $decision === 'finalized' ? (new DateTimeImmutable('now'))->format('Y-m-d H:i:s') : null;

                $upsert = db()->prepare(
                    'INSERT INTO hr_final_reviews (
                        target_teacher_id, period_id, hr_user_id, base_dean_avg, final_score, decision, remarks, finalized_at
                     ) VALUES (
                        :target_teacher_id, :period_id, :hr_user_id, :base_dean_avg, :final_score, :decision, :remarks, :finalized_at
                     )
                     ON DUPLICATE KEY UPDATE
                        hr_user_id = VALUES(hr_user_id),
                        base_dean_avg = VALUES(base_dean_avg),
                        final_score = VALUES(final_score),
                        decision = VALUES(decision),
                        remarks = VALUES(remarks),
                        finalized_at = VALUES(finalized_at)'
                );
                $upsert->execute([
                    'target_teacher_id' => $selectedTargetId,
                    'period_id' => $periodId,
                    'hr_user_id' => (int) ($user['id'] ?? 0),
                    'base_dean_avg' => $baseDeanAvg,
                    'final_score' => $finalScore,
                    'decision' => $decision,
                    'remarks' => $remarks !== '' ? $remarks : null,
                    'finalized_at' => $finalizedAt,
                ]);

                auditLog('hr_final_touch_saved', 'hr_final_reviews', (string) $selectedTargetId, [
                    'period_id' => $periodId,
                    'decision' => $decision,
                    'final_score' => $finalScore,
                ], (int) ($user['id'] ?? 0));

                header('Location: evaluate.php?message=' . urlencode('HR final review saved.') . '&target_teacher_id=' . urlencode((string) $selectedTargetId));
                exit;
            }
        }
    }
}

$selectedTarget = $targetById[$selectedTargetId] ?? null;
$selectedDeanAvg = (float) (($deanAverages[$selectedTargetId]['dean_avg'] ?? 0.0));
$selectedSubmissionCount = (int) (($deanAverages[$selectedTargetId]['submission_count'] ?? 0));
$selectedReview = $existingReviews[$selectedTargetId] ?? null;
$selectedDecision = (string) ($selectedReview['decision'] ?? 'for_review');
$selectedFinalScore = $selectedReview['final_score'] ?? '';
$selectedRemarks = (string) ($selectedReview['remarks'] ?? '');
$csrf = securityCsrfToken();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>HR Final Review | GRC Evaluation</title>
    <link rel="stylesheet" href="<?php echo htmlspecialchars(superadminAssetUrl('css/style.css')); ?>">
</head>
<body data-page="hr-final-review">
    <?php superadminRenderShellStart(
        $user,
        'review',
        'HR Final Review',
        'Finalize Dean evaluations for Program Heads.'
    ); ?>
        <?php if ($message !== ''): ?><p class="alert alert-success"><?php echo htmlspecialchars($message); ?></p><?php endif; ?>
        <?php if ($error !== ''): ?><p class="alert"><?php echo htmlspecialchars($error); ?></p><?php endif; ?>
        <?php if ($periodId === null): ?><p class="alert">No active evaluation period is available.</p><?php endif; ?>
        <?php if ($targets === []): ?><p class="alert">No Program Head target available for HR final review.</p><?php endif; ?>

        <section class="eval-panel">
            <h2 class="eval-section-title">Current Period Final Review Summary</h2>
            <table class="admin-table">
                <thead>
                    <tr>
                        <th>Program Head</th>
                        <th>Program</th>
                        <th>Dean Avg</th>
                        <th>Dean Submissions</th>
                        <th>HR Final Score</th>
                        <th>Decision</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($targets === []): ?>
                        <tr><td colspan="6">No data available.</td></tr>
                    <?php else: ?>
                        <?php foreach ($targets as $target): ?>
                            <?php
                                $targetId = (int) ($target['id'] ?? 0);
                                $avgInfo = $deanAverages[$targetId] ?? ['dean_avg' => 0.0, 'submission_count' => 0];
                                $review = $existingReviews[$targetId] ?? null;
                            ?>
                            <tr>
                                <td><?php echo htmlspecialchars((string) ($target['full_name'] ?? '')); ?></td>
                                <td><?php echo htmlspecialchars((string) ($target['program_name'] ?? 'N/A')); ?></td>
                                <td><?php echo number_format((float) ($avgInfo['dean_avg'] ?? 0.0), 2); ?></td>
                                <td><?php echo (int) ($avgInfo['submission_count'] ?? 0); ?></td>
                                <td><?php echo $review && $review['final_score'] !== null ? htmlspecialchars((string) $review['final_score']) : '-'; ?></td>
                                <td><?php echo htmlspecialchars((string) ($review['decision'] ?? 'for_review')); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </section>

        <form method="post" class="eval-panel" data-confirm="Save this HR final review now?" data-eval-gate-select="target_teacher_id">
            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf); ?>">
            <input type="hidden" name="action" value="save_final_touch">

            <div class="eval-field">
                <label for="target_teacher_id">Program Head Target</label>
                <select id="target_teacher_id" name="target_teacher_id" required <?php echo ($targets === [] || $periodId === null) ? 'disabled' : ''; ?> onchange="if(this.value){window.location='evaluate.php?target_teacher_id='+encodeURIComponent(this.value);}">
                    <option value="">Select Program Head</option>
                    <?php foreach ($targets as $target): ?>
                        <?php $targetId = (int) ($target['id'] ?? 0); ?>
                        <option value="<?php echo $targetId; ?>" <?php echo $selectedTargetId === $targetId ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars((string) ($target['full_name'] ?? '')); ?> (<?php echo htmlspecialchars((string) ($target['program_name'] ?? 'N/A')); ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <fieldset data-eval-gate-content hidden disabled>
                <div class="eval-field">
                    <label>Dean Average (Current Period)</label>
                    <input type="text" value="<?php echo number_format($selectedDeanAvg, 2); ?> (<?php echo $selectedSubmissionCount; ?> submission/s)" readonly>
                </div>

                <div class="eval-field">
                    <label for="final_score">HR Final Score (optional, 1 to 5)</label>
                    <input
                        id="final_score"
                        name="final_score"
                        type="number"
                        step="0.01"
                        min="1"
                        max="5"
                        value="<?php echo htmlspecialchars((string) $selectedFinalScore); ?>"
                        <?php echo ($targets === [] || $periodId === null) ? 'disabled' : ''; ?>
                    >
                </div>

                <div class="eval-field">
                    <label for="decision">Decision</label>
                    <select id="decision" name="decision" <?php echo ($targets === [] || $periodId === null) ? 'disabled' : ''; ?>>
                        <option value="for_review" <?php echo $selectedDecision === 'for_review' ? 'selected' : ''; ?>>For Review</option>
                        <option value="finalized" <?php echo $selectedDecision === 'finalized' ? 'selected' : ''; ?>>Finalized</option>
                        <option value="needs_followup" <?php echo $selectedDecision === 'needs_followup' ? 'selected' : ''; ?>>Needs Follow-up</option>
                    </select>
                </div>

                <div class="eval-field">
                    <label for="remarks">HR Remarks</label>
                    <textarea id="remarks" name="remarks" rows="4" maxlength="2000" placeholder="Optional notes for final review" <?php echo ($targets === [] || $periodId === null) ? 'disabled' : ''; ?>><?php echo htmlspecialchars($selectedRemarks); ?></textarea>
                </div>

                <button type="submit" <?php echo ($targets === [] || $periodId === null) ? 'disabled' : ''; ?>>Save HR Final Review</button>
            </fieldset>
        </form>
    <?php superadminRenderShellEnd(); ?>
    <script src="../assets/js/alertify-lite.js"></script>
    <script src="../assets/js/app-notify.js"></script>
    <script src="../assets/js/evaluation-gate.js"></script>
</body>
</html>
