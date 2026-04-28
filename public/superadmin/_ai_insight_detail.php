<?php

declare(strict_types=1);

if (!function_exists('renderAiInsightDetail')) {
    /**
     * @param array<string, mixed> $insight
     * @param array<string, mixed> $options
     */
    function renderAiInsightDetail(array $insight, array $options = []): void
    {
        $snapshot = null;
        if (is_string($insight['input_snapshot_json'] ?? null)) {
            $decoded = json_decode((string) $insight['input_snapshot_json'], true);
            if (is_array($decoded)) {
                $snapshot = $decoded;
            }
        }

        $roleSummary = is_array($snapshot['role_summary'] ?? null) ? $snapshot['role_summary'] : [];
        $submissionTotal = (int) ($snapshot['total_submissions'] ?? 0);
        $compositeScore = number_format((float) ($snapshot['composite_score'] ?? 0.0), 2);
        $showWrapper = (bool) ($options['show_wrapper'] ?? true);
        $wrapperClass = trim((string) ($options['wrapper_class'] ?? 'admin-panel'));
        $title = trim((string) ($options['title'] ?? 'AI Insight Detail'));

        if ($showWrapper) {
            echo '<section class="' . htmlspecialchars($wrapperClass) . '">';
            echo '<h2>' . htmlspecialchars($title) . '</h2>';
        }
        ?>
        <div class="ai-insight-detail">
            <p class="ai-insight-meta">
                <strong>Target:</strong> <?php echo htmlspecialchars((string) ($insight['teacher_name'] ?? '')); ?>
                (<?php echo htmlspecialchars((string) ($insight['program_name'] ?? 'N/A')); ?>)
                <br>
                <strong>Period:</strong> <?php echo htmlspecialchars((string) ($insight['period_name'] ?? '')); ?>
                <br>
                <strong>Generated:</strong> <?php echo htmlspecialchars((string) ($insight['generated_at'] ?? '')); ?>
                by <?php echo htmlspecialchars((string) ($insight['generated_by_name'] ?? 'System')); ?>
                <br>
                <strong>Engine:</strong> <?php echo htmlspecialchars((string) ($insight['source_engine'] ?? 'rules')); ?>
                <?php if ((string) ($insight['model_name'] ?? '') !== ''): ?>
                    (<?php echo htmlspecialchars((string) $insight['model_name']); ?>)
                <?php endif; ?>
            </p>

            <div class="insight-panel">
                <h3>Executive Summary</h3>
                <p><?php echo nl2br(htmlspecialchars((string) ($insight['summary_text'] ?? ''))); ?></p>
            </div>

            <div class="insight-grid">
                <article class="super-card">
                    <h3>Strengths</h3>
                    <p class="insight-list"><?php echo nl2br(htmlspecialchars((string) ($insight['strengths_text'] ?? ''))); ?></p>
                </article>
                <article class="super-card">
                    <h3>Concerns</h3>
                    <p class="insight-list"><?php echo nl2br(htmlspecialchars((string) ($insight['concerns_text'] ?? ''))); ?></p>
                </article>
                <article class="super-card">
                    <h3>Recommendations</h3>
                    <p class="insight-list"><?php echo nl2br(htmlspecialchars((string) ($insight['recommendations_text'] ?? ''))); ?></p>
                </article>
            </div>

            <?php if ($snapshot): ?>
                <div class="ai-insight-snapshot">
                    <h3>Data Snapshot</h3>
                    <p>Total submissions: <strong><?php echo $submissionTotal; ?></strong> | Estimated composite: <strong><?php echo $compositeScore; ?></strong></p>
                    <table class="admin-table">
                        <thead>
                            <tr>
                                <th>Rater Role</th>
                                <th>Average Score</th>
                                <th>Submission Count</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if ($roleSummary === []): ?>
                                <tr><td colspan="3">No role summary found.</td></tr>
                            <?php else: ?>
                                <?php foreach ($roleSummary as $role => $stats): ?>
                                    <tr>
                                        <td><?php echo htmlspecialchars((string) $role); ?></td>
                                        <td><?php echo number_format((float) ($stats['avg_score'] ?? 0.0), 2); ?></td>
                                        <td><?php echo (int) ($stats['submission_count'] ?? 0); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
        <?php
        if ($showWrapper) {
            echo '</section>';
        }
    }
}
