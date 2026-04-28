<?php

declare(strict_types=1);

require_once __DIR__ . '/database.php';
require_once __DIR__ . '/evaluation_submission.php';

function evaluationTeacherCompositeScores(?int $programId = null): array
{
    $roleWeights = evaluationRoleWeightMap();
    $studentWeight = (float) ($roleWeights['student'] ?? 50.00);
    $programHeadWeight = (float) ($roleWeights['program_head'] ?? 30.00);
    $professorWeightTotal = max(0.01, $studentWeight + $programHeadWeight);
    $studentFactor = $studentWeight / $professorWeightTotal;
    $programHeadFactor = $programHeadWeight / $professorWeightTotal;

    $params = [
        'student_factor' => $studentFactor,
        'program_head_factor' => $programHeadFactor,
    ];
    $programWhere = "WHERE t.evaluation_subject_role = 'professor'";
    if ($programId !== null) {
        $programWhere .= ' AND t.program_id = :program_id';
        $params['program_id'] = $programId;
    }

    $sql = "
        SELECT
            t.id AS teacher_id,
            t.full_name AS teacher_name,
            p.name AS program_name,
            ROUND(COALESCE(AVG(CASE WHEN esub.rater_role = 'student' THEN role_score END), 0), 2) AS student_avg,
            ROUND(COALESCE(AVG(CASE WHEN esub.rater_role = 'program_head' THEN role_score END), 0), 2) AS program_head_avg,
            ROUND(
                COALESCE(AVG(CASE WHEN esub.rater_role = 'student' THEN role_score END), 0) * :student_factor +
                COALESCE(AVG(CASE WHEN esub.rater_role = 'program_head' THEN role_score END), 0) * :program_head_factor,
                2
            ) AS composite_score,
            COUNT(esub.submission_id) AS total_submissions
        FROM teachers t
        LEFT JOIN programs p ON p.id = t.program_id
        LEFT JOIN (
            SELECT
                s.id AS submission_id,
                s.teacher_id,
                s.rater_role,
                AVG(sc.score) AS role_score
            FROM evaluation_submissions s
            INNER JOIN evaluation_scores sc ON sc.submission_id = s.id
            GROUP BY s.id, s.teacher_id, s.rater_role
        ) esub ON esub.teacher_id = t.id
        $programWhere
        GROUP BY t.id, t.full_name, p.name
        ORDER BY composite_score DESC, t.full_name ASC
    ";

    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}
