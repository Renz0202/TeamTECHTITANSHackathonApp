<?php

declare(strict_types=1);

require_once __DIR__ . '/database.php';
require_once __DIR__ . '/audit.php';
require_once __DIR__ . '/system_settings.php';
require_once __DIR__ . '/evaluation_submission.php';

function aiInsightsSetLastError(string $message): void
{
    $GLOBALS['ai_insights_last_error'] = $message;
}

function aiInsightsLastError(): string
{
    $value = $GLOBALS['ai_insights_last_error'] ?? '';
    return is_string($value) ? $value : '';
}

function aiInsightsPromptVersion(): string
{
    return 'v1';
}

function aiInsightsEnabled(): bool
{
    return systemSettingBool('ai_features_enabled', true);
}

function aiInsightsAvailablePeriods(): array
{
    return db()->query(
        'SELECT id, period_name, starts_at, ends_at, is_active
         FROM evaluation_periods
         ORDER BY starts_at DESC, id DESC'
    )->fetchAll();
}

function aiInsightsTeacherOptions(?int $periodId = null): array
{
    $params = [];
    $where = '';
    if ($periodId !== null && $periodId > 0) {
        $where = 'WHERE EXISTS (
                    SELECT 1
                    FROM evaluation_submissions s
                    WHERE s.teacher_id = t.id
                      AND s.period_id = :period_id
                 )';
        $params['period_id'] = $periodId;
    }

    $sql = 'SELECT
                t.id,
                t.full_name,
                t.evaluation_subject_role,
                p.name AS program_name
            FROM teachers t
            LEFT JOIN programs p ON p.id = t.program_id
            ' . $where . '
            ORDER BY t.full_name ASC';

    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}

function aiInsightsGetRecord(int $teacherId, int $periodId): ?array
{
    if ($teacherId <= 0 || $periodId <= 0) {
        return null;
    }

    $stmt = db()->prepare(
        'SELECT
            a.*,
            t.full_name AS teacher_name,
            t.evaluation_subject_role,
            p.name AS program_name,
            ep.period_name,
            ep.starts_at AS period_starts_at,
            ep.ends_at AS period_ends_at,
            u.full_name AS generated_by_name
         FROM ai_insights a
         INNER JOIN teachers t ON t.id = a.teacher_id
         LEFT JOIN programs p ON p.id = t.program_id
         INNER JOIN evaluation_periods ep ON ep.id = a.period_id
         LEFT JOIN users u ON u.id = a.generated_by_user_id
         WHERE a.teacher_id = :teacher_id AND a.period_id = :period_id
         LIMIT 1'
    );
    $stmt->execute([
        'teacher_id' => $teacherId,
        'period_id' => $periodId,
    ]);

    $row = $stmt->fetch();
    return $row ?: null;
}

function aiInsightsRecent(int $limit = 12): array
{
    $limit = max(1, min(100, $limit));
    $stmt = db()->prepare(
        'SELECT
            a.teacher_id,
            a.period_id,
            a.generated_at,
            a.source_engine,
            a.model_name,
            t.full_name AS teacher_name,
            p.name AS program_name,
            ep.period_name
         FROM ai_insights a
         INNER JOIN teachers t ON t.id = a.teacher_id
         LEFT JOIN programs p ON p.id = t.program_id
         INNER JOIN evaluation_periods ep ON ep.id = a.period_id
         ORDER BY a.generated_at DESC, a.id DESC
         LIMIT :limit_count'
    );
    $stmt->bindValue(':limit_count', $limit, PDO::PARAM_INT);
    $stmt->execute();
    return $stmt->fetchAll();
}

function aiInsightsGenerateForTeacherPeriod(int $teacherId, int $periodId, int $actorUserId, bool $forceRegenerate = false): ?array
{
    aiInsightsSetLastError('');

    if (!aiInsightsEnabled()) {
        aiInsightsSetLastError('AI insights are disabled in System Settings.');
        return null;
    }
    if ($teacherId <= 0 || $periodId <= 0) {
        aiInsightsSetLastError('Please select a valid target and evaluation period.');
        return null;
    }

    $existing = aiInsightsGetRecord($teacherId, $periodId);
    if ($existing && !$forceRegenerate) {
        return $existing;
    }

    $snapshot = aiInsightsBuildInputSnapshot($teacherId, $periodId);
    if ($snapshot === null) {
        if (aiInsightsLastError() === '') {
            aiInsightsSetLastError('No sufficient evaluation data found for this teacher and period.');
        }
        return null;
    }

    $generated = aiInsightsGenerateNarrative($snapshot);
    if ($generated === null) {
        if (aiInsightsLastError() === '') {
            aiInsightsSetLastError('Unable to generate AI insights right now.');
        }
        return null;
    }

    $generatedAt = (new DateTimeImmutable('now'))->format('Y-m-d H:i:s');
    $stmt = db()->prepare(
        'INSERT INTO ai_insights (
            teacher_id,
            period_id,
            source_engine,
            model_name,
            prompt_version,
            summary_text,
            strengths_text,
            concerns_text,
            recommendations_text,
            input_snapshot_json,
            generated_at,
            generated_by_user_id
        ) VALUES (
            :teacher_id,
            :period_id,
            :source_engine,
            :model_name,
            :prompt_version,
            :summary_text,
            :strengths_text,
            :concerns_text,
            :recommendations_text,
            :input_snapshot_json,
            :generated_at,
            :generated_by_user_id
        )
        ON DUPLICATE KEY UPDATE
            source_engine = VALUES(source_engine),
            model_name = VALUES(model_name),
            prompt_version = VALUES(prompt_version),
            summary_text = VALUES(summary_text),
            strengths_text = VALUES(strengths_text),
            concerns_text = VALUES(concerns_text),
            recommendations_text = VALUES(recommendations_text),
            input_snapshot_json = VALUES(input_snapshot_json),
            generated_at = VALUES(generated_at),
            generated_by_user_id = VALUES(generated_by_user_id),
            updated_at = CURRENT_TIMESTAMP'
    );
    $stmt->execute([
        'teacher_id' => $teacherId,
        'period_id' => $periodId,
        'source_engine' => (string) ($generated['source_engine'] ?? 'rules'),
        'model_name' => (string) ($generated['model_name'] ?? ''),
        'prompt_version' => aiInsightsPromptVersion(),
        'summary_text' => (string) ($generated['summary_text'] ?? ''),
        'strengths_text' => (string) ($generated['strengths_text'] ?? ''),
        'concerns_text' => (string) ($generated['concerns_text'] ?? ''),
        'recommendations_text' => (string) ($generated['recommendations_text'] ?? ''),
        'input_snapshot_json' => json_encode($snapshot, JSON_UNESCAPED_SLASHES),
        'generated_at' => $generatedAt,
        'generated_by_user_id' => $actorUserId > 0 ? $actorUserId : null,
    ]);

    auditLog('ai_insight_generated', 'ai_insights', $teacherId . ':' . $periodId, [
        'teacher_id' => $teacherId,
        'period_id' => $periodId,
        'source_engine' => (string) ($generated['source_engine'] ?? 'rules'),
        'model_name' => (string) ($generated['model_name'] ?? ''),
    ], $actorUserId > 0 ? $actorUserId : null);

    return aiInsightsGetRecord($teacherId, $periodId);
}

function aiInsightsBuildInputSnapshot(int $teacherId, int $periodId): ?array
{
    $teacherStmt = db()->prepare(
        'SELECT
            t.id,
            t.full_name,
            t.evaluation_subject_role,
            p.name AS program_name
         FROM teachers t
         LEFT JOIN programs p ON p.id = t.program_id
         WHERE t.id = :teacher_id
         LIMIT 1'
    );
    $teacherStmt->execute(['teacher_id' => $teacherId]);
    $teacher = $teacherStmt->fetch();
    if (!$teacher) {
        aiInsightsSetLastError('Teacher not found.');
        return null;
    }

    $periodStmt = db()->prepare(
        'SELECT id, period_name, starts_at, ends_at
         FROM evaluation_periods
         WHERE id = :period_id
         LIMIT 1'
    );
    $periodStmt->execute(['period_id' => $periodId]);
    $period = $periodStmt->fetch();
    if (!$period) {
        aiInsightsSetLastError('Evaluation period not found.');
        return null;
    }

    $roleSummaryStmt = db()->prepare(
        'SELECT
            s.rater_role,
            ROUND(AVG(sc.score), 2) AS avg_score,
            COUNT(DISTINCT s.id) AS submission_count
         FROM evaluation_submissions s
         INNER JOIN evaluation_scores sc ON sc.submission_id = s.id
         WHERE s.teacher_id = :teacher_id
           AND s.period_id = :period_id
           AND sc.score BETWEEN 1 AND 5
         GROUP BY s.rater_role
         ORDER BY FIELD(s.rater_role, "student", "program_head", "dean"), s.rater_role'
    );
    $roleSummaryStmt->execute([
        'teacher_id' => $teacherId,
        'period_id' => $periodId,
    ]);
    $roleSummaryRows = $roleSummaryStmt->fetchAll();

    if ($roleSummaryRows === []) {
        aiInsightsSetLastError('No submitted evaluations found for the selected teacher and period.');
        return null;
    }

    $criterionStmt = db()->prepare(
        'SELECT
            s.rater_role,
            sc.criterion_code,
            ec.criterion_label,
            ROUND(AVG(sc.score), 2) AS avg_score,
            COUNT(*) AS response_count
         FROM evaluation_submissions s
         INNER JOIN evaluation_scores sc ON sc.submission_id = s.id
         LEFT JOIN evaluation_criteria ec
             ON ec.rater_role = s.rater_role
            AND ec.criterion_code = sc.criterion_code
         WHERE s.teacher_id = :teacher_id
           AND s.period_id = :period_id
           AND sc.score BETWEEN 1 AND 5
         GROUP BY s.rater_role, sc.criterion_code, ec.criterion_label
         ORDER BY avg_score DESC, response_count DESC'
    );
    $criterionStmt->execute([
        'teacher_id' => $teacherId,
        'period_id' => $periodId,
    ]);
    $criterionRows = $criterionStmt->fetchAll();

    $commentStmt = db()->prepare(
        'SELECT
            c.comment_type,
            c.comment_text,
            s.rater_role,
            s.submitted_at
         FROM evaluation_comments c
         INNER JOIN evaluation_submissions s ON s.id = c.submission_id
         WHERE s.teacher_id = :teacher_id
           AND s.period_id = :period_id
         ORDER BY c.id DESC
         LIMIT 80'
    );
    $commentStmt->execute([
        'teacher_id' => $teacherId,
        'period_id' => $periodId,
    ]);
    $comments = $commentStmt->fetchAll();

    $hrReviewStmt = db()->prepare(
        'SELECT decision, final_score, remarks, finalized_at
         FROM hr_final_reviews
         WHERE target_teacher_id = :teacher_id
           AND period_id = :period_id
         LIMIT 1'
    );
    $hrReviewStmt->execute([
        'teacher_id' => $teacherId,
        'period_id' => $periodId,
    ]);
    $hrReview = $hrReviewStmt->fetch() ?: null;

    $roleMap = [];
    $totalSubmissions = 0;
    foreach ($roleSummaryRows as $row) {
        $role = (string) ($row['rater_role'] ?? '');
        if ($role === '') {
            continue;
        }
        $submissionCount = (int) ($row['submission_count'] ?? 0);
        $totalSubmissions += $submissionCount;
        $roleMap[$role] = [
            'avg_score' => round((float) ($row['avg_score'] ?? 0.0), 2),
            'submission_count' => $submissionCount,
        ];
    }

    $weights = evaluationRoleWeightMap();
    $studentWeight = (float) ($weights['student'] ?? 50.00);
    $programHeadWeight = (float) ($weights['program_head'] ?? 30.00);
    $deanWeight = (float) ($weights['dean'] ?? 20.00);
    $studentAvg = (float) (($roleMap['student']['avg_score'] ?? 0.0));
    $programHeadAvg = (float) (($roleMap['program_head']['avg_score'] ?? 0.0));
    $deanAvg = (float) (($roleMap['dean']['avg_score'] ?? 0.0));

    $subjectRole = (string) ($teacher['evaluation_subject_role'] ?? 'professor');
    if ($subjectRole === 'program_head') {
        $compositeScore = round($deanAvg, 2);
    } else {
        $totalProfessorWeight = max(0.01, $studentWeight + $programHeadWeight);
        $compositeScore = round(
            $studentAvg * ($studentWeight / $totalProfessorWeight) +
            $programHeadAvg * ($programHeadWeight / $totalProfessorWeight),
            2
        );
    }

    return [
        'teacher' => [
            'id' => (int) $teacher['id'],
            'name' => (string) ($teacher['full_name'] ?? ''),
            'program_name' => (string) ($teacher['program_name'] ?? 'N/A'),
            'evaluation_subject_role' => $subjectRole,
        ],
        'period' => [
            'id' => (int) $period['id'],
            'period_name' => (string) ($period['period_name'] ?? ''),
            'starts_at' => (string) ($period['starts_at'] ?? ''),
            'ends_at' => (string) ($period['ends_at'] ?? ''),
        ],
        'weights' => [
            'student' => round($studentWeight, 2),
            'program_head' => round($programHeadWeight, 2),
            'dean' => round($deanWeight, 2),
        ],
        'role_summary' => $roleMap,
        'criterion_scores' => $criterionRows,
        'comments' => $comments,
        'hr_review' => $hrReview,
        'total_submissions' => $totalSubmissions,
        'composite_score' => $compositeScore,
    ];
}

function aiInsightsGenerateNarrative(array $snapshot): ?array
{
    $apiKey = trim((string) systemSetting('openai_api_key', ''));
    if ($apiKey === '') {
        $envKey = getenv('OPENAI_API_KEY');
        $apiKey = is_string($envKey) ? trim($envKey) : '';
    }

    if ($apiKey !== '') {
        $openAi = aiInsightsGenerateViaOpenAi($snapshot, $apiKey);
        if ($openAi !== null) {
            return $openAi;
        }
    }

    $fallback = aiInsightsGenerateRuleBased($snapshot);
    aiInsightsSetLastError('');
    return $fallback;
}

function aiInsightsGenerateViaOpenAi(array $snapshot, string $apiKey): ?array
{
    $model = trim((string) systemSetting('ai_model', 'gpt-4.1-mini'));
    if ($model === '') {
        $model = 'gpt-4.1-mini';
    }

    $temperature = systemSettingFloat('ai_temperature', 0.2);
    if ($temperature < 0) {
        $temperature = 0;
    } elseif ($temperature > 2) {
        $temperature = 2;
    }

    $maxOutputTokens = systemSettingInt('ai_max_output_tokens', 700);
    if ($maxOutputTokens < 100) {
        $maxOutputTokens = 100;
    } elseif ($maxOutputTokens > 4000) {
        $maxOutputTokens = 4000;
    }

    $systemPrompt = 'You are an academic quality evaluator assistant. Produce concise, evidence-grounded feedback for internal quality improvement. Never invent missing data.';
    $userPrompt = "Use the input data and return JSON only with keys:\n" .
        "summary (string), strengths (array of strings), concerns (array of strings), recommendations (array of strings).\n" .
        "Rules:\n" .
        "- Base points only on provided metrics/comments.\n" .
        "- Keep language professional and actionable.\n" .
        "- If comments are empty, state that insight is score-driven.\n" .
        "- 3 to 5 items per strengths/concerns/recommendations.\n\n" .
        'INPUT_DATA_JSON:' . json_encode($snapshot, JSON_UNESCAPED_SLASHES);

    $response = aiInsightsOpenAiResponsesRequest(
        $apiKey,
        $model,
        $systemPrompt,
        $userPrompt,
        (float) $temperature,
        $maxOutputTokens
    );
    if ($response === null) {
        return null;
    }

    $decoded = aiInsightsDecodeModelJson($response);
    if ($decoded === null) {
        aiInsightsSetLastError('AI output was not valid JSON. Falling back to rule-based insights.');
        return null;
    }

    $normalized = aiInsightsNormalizeSections($decoded);
    if ($normalized === null) {
        aiInsightsSetLastError('AI output is missing required sections. Falling back to rule-based insights.');
        return null;
    }

    return [
        'source_engine' => 'openai',
        'model_name' => $model,
        'summary_text' => $normalized['summary_text'],
        'strengths_text' => $normalized['strengths_text'],
        'concerns_text' => $normalized['concerns_text'],
        'recommendations_text' => $normalized['recommendations_text'],
    ];
}

function aiInsightsOpenAiResponsesRequest(
    string $apiKey,
    string $model,
    string $systemPrompt,
    string $userPrompt,
    float $temperature,
    int $maxOutputTokens
): ?string {
    if (!function_exists('curl_init')) {
        aiInsightsSetLastError('cURL extension is not available for AI API requests.');
        return null;
    }

    $payload = [
        'model' => $model,
        'input' => [
            ['role' => 'system', 'content' => $systemPrompt],
            ['role' => 'user', 'content' => $userPrompt],
        ],
        'temperature' => $temperature,
        'max_output_tokens' => $maxOutputTokens,
    ];

    $ch = curl_init('https://api.openai.com/v1/responses');
    if ($ch === false) {
        aiInsightsSetLastError('Unable to initialize AI request.');
        return null;
    }

    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => [
            'Authorization: Bearer ' . $apiKey,
            'Content-Type: application/json',
        ],
        CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_SLASHES),
        CURLOPT_TIMEOUT => 25,
    ]);

    $raw = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $error = curl_error($ch);
    curl_close($ch);

    if (!is_string($raw) || $raw === '') {
        aiInsightsSetLastError($error !== '' ? $error : 'Empty response from AI service.');
        return null;
    }

    if ($status < 200 || $status >= 300) {
        aiInsightsSetLastError('AI service returned HTTP ' . $status . '.');
        return null;
    }

    $decoded = json_decode($raw, true);
    if (!is_array($decoded)) {
        aiInsightsSetLastError('AI response is not valid JSON.');
        return null;
    }

    $text = aiInsightsExtractResponseText($decoded);
    if ($text === '') {
        aiInsightsSetLastError('AI response did not include output text.');
        return null;
    }

    return $text;
}

function aiInsightsExtractResponseText(array $payload): string
{
    $direct = $payload['output_text'] ?? '';
    if (is_string($direct) && trim($direct) !== '') {
        return trim($direct);
    }

    if (isset($payload['output']) && is_array($payload['output'])) {
        $parts = [];
        foreach ($payload['output'] as $outputItem) {
            if (!is_array($outputItem)) {
                continue;
            }
            $content = $outputItem['content'] ?? null;
            if (!is_array($content)) {
                continue;
            }
            foreach ($content as $contentItem) {
                if (!is_array($contentItem)) {
                    continue;
                }
                $text = $contentItem['text'] ?? null;
                if (is_string($text) && trim($text) !== '') {
                    $parts[] = trim($text);
                }
            }
        }
        if ($parts !== []) {
            return trim(implode("\n", $parts));
        }
    }

    $chatContent = $payload['choices'][0]['message']['content'] ?? '';
    if (is_string($chatContent) && trim($chatContent) !== '') {
        return trim($chatContent);
    }

    return '';
}

function aiInsightsDecodeModelJson(string $rawText): ?array
{
    $trimmed = trim($rawText);
    if ($trimmed === '') {
        return null;
    }

    if (str_starts_with($trimmed, '```')) {
        $trimmed = preg_replace('/^```[a-zA-Z0-9_-]*\s*/', '', $trimmed) ?? $trimmed;
        $trimmed = preg_replace('/\s*```$/', '', $trimmed) ?? $trimmed;
        $trimmed = trim($trimmed);
    }

    $firstBrace = strpos($trimmed, '{');
    $lastBrace = strrpos($trimmed, '}');
    if ($firstBrace === false || $lastBrace === false || $lastBrace < $firstBrace) {
        return null;
    }

    $json = substr($trimmed, $firstBrace, ($lastBrace - $firstBrace + 1));
    if (!is_string($json) || $json === '') {
        return null;
    }

    $decoded = json_decode($json, true);
    return is_array($decoded) ? $decoded : null;
}

function aiInsightsNormalizeSections(array $decoded): ?array
{
    $summary = trim((string) ($decoded['summary'] ?? ''));
    $strengths = $decoded['strengths'] ?? [];
    $concerns = $decoded['concerns'] ?? [];
    $recommendations = $decoded['recommendations'] ?? [];

    if ($summary === '') {
        return null;
    }

    $toLines = static function ($value): array {
        if (is_string($value)) {
            $rows = preg_split('/\R/', $value) ?: [];
            return array_values(array_filter(array_map('trim', $rows), static fn (string $line): bool => $line !== ''));
        }
        if (!is_array($value)) {
            return [];
        }

        $rows = [];
        foreach ($value as $item) {
            $line = trim((string) $item);
            if ($line !== '') {
                $rows[] = $line;
            }
        }
        return $rows;
    };

    $strengthLines = $toLines($strengths);
    $concernLines = $toLines($concerns);
    $recommendationLines = $toLines($recommendations);

    if ($strengthLines === [] || $concernLines === [] || $recommendationLines === []) {
        return null;
    }

    return [
        'summary_text' => $summary,
        'strengths_text' => implode("\n", array_map(static fn (string $line): string => '- ' . ltrim($line, "- \t"), $strengthLines)),
        'concerns_text' => implode("\n", array_map(static fn (string $line): string => '- ' . ltrim($line, "- \t"), $concernLines)),
        'recommendations_text' => implode("\n", array_map(static fn (string $line): string => '- ' . ltrim($line, "- \t"), $recommendationLines)),
    ];
}

function aiInsightsGenerateRuleBased(array $snapshot): array
{
    $teacherName = (string) ($snapshot['teacher']['name'] ?? 'Selected teacher');
    $periodName = (string) ($snapshot['period']['period_name'] ?? 'Selected period');
    $totalSubmissions = (int) ($snapshot['total_submissions'] ?? 0);
    $compositeScore = number_format((float) ($snapshot['composite_score'] ?? 0.0), 2);
    $roleSummary = is_array($snapshot['role_summary'] ?? null) ? $snapshot['role_summary'] : [];
    $criteria = is_array($snapshot['criterion_scores'] ?? null) ? $snapshot['criterion_scores'] : [];
    $comments = is_array($snapshot['comments'] ?? null) ? $snapshot['comments'] : [];

    $sortedCriteria = $criteria;
    usort($sortedCriteria, static function (array $a, array $b): int {
        $scoreA = (float) ($a['avg_score'] ?? 0);
        $scoreB = (float) ($b['avg_score'] ?? 0);
        if ($scoreA === $scoreB) {
            return strcmp((string) ($a['criterion_code'] ?? ''), (string) ($b['criterion_code'] ?? ''));
        }
        return $scoreB <=> $scoreA;
    });

    $top = array_slice($sortedCriteria, 0, 3);
    $bottom = array_slice(array_reverse($sortedCriteria), 0, 3);

    $summaryParts = [];
    $summaryParts[] = $teacherName . ' has ' . $totalSubmissions . ' submitted evaluation(s) in ' . $periodName . '.';
    $summaryParts[] = 'Estimated composite score for this period is ' . $compositeScore . ' (1-5 scale).';

    if ($roleSummary !== []) {
        $rolePieces = [];
        foreach ($roleSummary as $role => $stats) {
            $rolePieces[] = str_replace('_', ' ', $role) . ': ' .
                number_format((float) ($stats['avg_score'] ?? 0.0), 2) .
                ' from ' . (int) ($stats['submission_count'] ?? 0) . ' submission(s)';
        }
        $summaryParts[] = 'Role averages - ' . implode('; ', $rolePieces) . '.';
    }

    if ($comments === []) {
        $summaryParts[] = 'No qualitative comments are available yet, so this insight is score-driven.';
    } else {
        $summaryParts[] = 'Qualitative comments were included to support context for strengths and improvement focus.';
    }

    $strengthLines = [];
    foreach ($top as $item) {
        $label = trim((string) ($item['criterion_label'] ?? (string) ($item['criterion_code'] ?? '')));
        if ($label === '') {
            continue;
        }
        $strengthLines[] = '- ' . $label . ' (' . number_format((float) ($item['avg_score'] ?? 0.0), 2) . ')';
    }
    if ($strengthLines === []) {
        $strengthLines[] = '- Strong performance signals are limited due to insufficient criterion-level data.';
    }

    $concernLines = [];
    foreach ($bottom as $item) {
        $label = trim((string) ($item['criterion_label'] ?? (string) ($item['criterion_code'] ?? '')));
        if ($label === '') {
            continue;
        }
        $concernLines[] = '- ' . $label . ' (' . number_format((float) ($item['avg_score'] ?? 0.0), 2) . ')';
    }
    if ($concernLines === []) {
        $concernLines[] = '- No low-scoring criteria were identified from the available records.';
    }

    $recommendationLines = [];
    foreach ($bottom as $item) {
        $label = trim((string) ($item['criterion_label'] ?? (string) ($item['criterion_code'] ?? '')));
        if ($label === '') {
            continue;
        }
        $recommendationLines[] = '- Create a targeted coaching plan for: ' . $label . '.';
    }
    if ($recommendationLines === []) {
        $recommendationLines[] = '- Continue current practices and monitor new submissions for emerging trends.';
    }

    return [
        'source_engine' => 'rules',
        'model_name' => 'built-in-v1',
        'summary_text' => implode(' ', $summaryParts),
        'strengths_text' => implode("\n", $strengthLines),
        'concerns_text' => implode("\n", $concernLines),
        'recommendations_text' => implode("\n", $recommendationLines),
    ];
}
