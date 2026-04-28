<?php

declare(strict_types=1);

require_once __DIR__ . '/database.php';
require_once __DIR__ . '/audit.php';
require_once __DIR__ . '/system_settings.php';

function evaluationSetLastError(string $message): void
{
    $GLOBALS['evaluation_last_error'] = $message;
}

function evaluationLastError(): string
{
    $value = $GLOBALS['evaluation_last_error'] ?? '';
    return is_string($value) ? $value : '';
}

function evaluationRaterRoleLabels(): array
{
    return [
        'student' => 'Student',
        'program_head' => 'Program Head',
        'dean' => 'Dean',
    ];
}

function evaluationDefaultRoleWeights(): array
{
    return [
        'student' => 50.00,
        'program_head' => 30.00,
        'dean' => 20.00,
    ];
}

function evaluationRoleWeightMap(): array
{
    ensureStudentProfessorQuestionnaire();
    ensureProgramHeadProfessorQuestionnaire();
    ensureDeanProfessorQuestionnaire();

    $weights = evaluationDefaultRoleWeights();
    $rows = db()->query(
        "SELECT rater_role, MAX(overall_weight) AS overall_weight
         FROM evaluation_criteria
         WHERE rater_role IN ('student', 'program_head', 'dean')
         GROUP BY rater_role"
    )->fetchAll();

    foreach ($rows as $row) {
        $role = (string) ($row['rater_role'] ?? '');
        if (!array_key_exists($role, $weights)) {
            continue;
        }

        $value = (float) ($row['overall_weight'] ?? 0);
        if ($value <= 0 || $value > 100) {
            continue;
        }

        $weights[$role] = $value;
    }

    return $weights;
}

function evaluationFormatPercent(float $value): string
{
    $normalized = number_format($value, 2, '.', '');
    return rtrim(rtrim($normalized, '0'), '.');
}

function evaluationCriteriaConfigByRole(string $role): array
{
    $allowed = evaluationRaterRoleLabels();
    if (!isset($allowed[$role])) {
        return [];
    }

    evaluationCriteriaByRole($role);
    $stmt = db()->prepare(
        'SELECT id, criterion_code, criterion_label, criterion_weight, overall_weight
         FROM evaluation_criteria
         WHERE rater_role = :role
         ORDER BY id ASC'
    );
    $stmt->execute(['role' => $role]);
    return $stmt->fetchAll();
}

function evaluationUpdateRoleConfiguration(string $role, float $overallWeight, array $rowsById, int $actorUserId): bool
{
    evaluationSetLastError('');
    $allowed = evaluationRaterRoleLabels();

    if (!isset($allowed[$role])) {
        evaluationSetLastError('Invalid role selected for evaluation configuration.');
        return false;
    }

    if ($overallWeight <= 0 || $overallWeight > 100) {
        evaluationSetLastError('Role percentage must be greater than 0 and at most 100.');
        return false;
    }

    $existing = evaluationCriteriaConfigByRole($role);
    if ($existing === []) {
        evaluationSetLastError('No evaluation questions configured for this role.');
        return false;
    }

    $updates = [];
    foreach ($existing as $item) {
        $id = (int) ($item['id'] ?? 0);
        if ($id <= 0) {
            continue;
        }

        $incoming = $rowsById[$id] ?? $rowsById[(string) $id] ?? null;
        if (!is_array($incoming)) {
            evaluationSetLastError('Missing question updates. Please review all rows and try again.');
            return false;
        }

        $label = trim((string) ($incoming['label'] ?? ''));
        if ($label === '') {
            evaluationSetLastError('Question text cannot be empty.');
            return false;
        }
        if (mb_strlen($label) > 160) {
            evaluationSetLastError('Question text must be 160 characters or less.');
            return false;
        }

        $criterionWeightRaw = $incoming['criterion_weight'] ?? '';
        if (!is_numeric($criterionWeightRaw)) {
            evaluationSetLastError('Each question weight must be a valid number.');
            return false;
        }
        $criterionWeight = (float) $criterionWeightRaw;
        if ($criterionWeight <= 0 || $criterionWeight > 100) {
            evaluationSetLastError('Question weight must be greater than 0 and at most 100.');
            return false;
        }

        $updates[] = [
            'id' => $id,
            'criterion_label' => $label,
            'criterion_weight' => round($criterionWeight, 2),
        ];
    }

    $pdo = db();
    $pdo->beginTransaction();

    try {
        $stmt = $pdo->prepare(
            'UPDATE evaluation_criteria
             SET criterion_label = :criterion_label,
                 criterion_weight = :criterion_weight,
                 overall_weight = :overall_weight
             WHERE id = :id AND rater_role = :rater_role'
        );

        foreach ($updates as $update) {
            $stmt->execute([
                'criterion_label' => $update['criterion_label'],
                'criterion_weight' => $update['criterion_weight'],
                'overall_weight' => round($overallWeight, 2),
                'id' => $update['id'],
                'rater_role' => $role,
            ]);
        }

        $pdo->commit();

        $totalQuestionWeight = 0.0;
        foreach ($updates as $update) {
            $totalQuestionWeight += (float) $update['criterion_weight'];
        }

        auditLog('evaluation_configuration_update', 'evaluation_criteria', $role, [
            'role' => $role,
            'overall_weight' => round($overallWeight, 2),
            'criteria_count' => count($updates),
            'criteria_weight_total' => round($totalQuestionWeight, 2),
        ], $actorUserId);

        return true;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        evaluationSetLastError('Unable to save evaluation form settings right now.');
        return false;
    }
}

function evaluationCriteriaByRole(string $role): array
{
    evaluationSetLastError('');

    if ($role === 'student') {
        ensureStudentProfessorQuestionnaire();
    } elseif ($role === 'program_head') {
        ensureProgramHeadProfessorQuestionnaire();
    } elseif ($role === 'dean') {
        ensureDeanProfessorQuestionnaire();
    }

    $stmt = db()->prepare('SELECT criterion_code, criterion_label FROM evaluation_criteria WHERE rater_role = :role ORDER BY id ASC');
    $stmt->execute(['role' => $role]);
    return $stmt->fetchAll();
}

function ensureDeanProfessorQuestionnaire(): void
{
    $pdo = db();
    $expected = deanProfessorQuestionnaireItems();
    $expectedCodes = array_column($expected, 'code');

    $rows = $pdo->query("SELECT criterion_code FROM evaluation_criteria WHERE rater_role = 'dean' ORDER BY id ASC")->fetchAll();
    $currentCodes = array_map(static fn (array $row): string => (string) $row['criterion_code'], $rows);

    if ($currentCodes === $expectedCodes) {
        return;
    }

    $pdo->beginTransaction();
    try {
        $pdo->prepare("DELETE FROM evaluation_criteria WHERE rater_role = 'dean'")->execute();

        $insert = $pdo->prepare(
            'INSERT INTO evaluation_criteria (rater_role, criterion_code, criterion_label, criterion_weight, overall_weight)
             VALUES (:rater_role, :criterion_code, :criterion_label, :criterion_weight, :overall_weight)'
        );

        foreach ($expected as $item) {
            $insert->execute([
                'rater_role' => 'dean',
                'criterion_code' => $item['code'],
                'criterion_label' => $item['label'],
                'criterion_weight' => 20.00,
                'overall_weight' => 20.00,
            ]);
        }

        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
    }
}

function deanProfessorQuestionnaireItems(): array
{
    return [
        ['code' => 'DEAN_Q01', 'label' => 'Leadership and Program Oversight'],
        ['code' => 'DEAN_Q02', 'label' => 'Curriculum Management and Academic Quality'],
        ['code' => 'DEAN_Q03', 'label' => 'Faculty Mentoring and Coaching'],
        ['code' => 'DEAN_Q04', 'label' => 'Compliance, Reporting, and Timeliness'],
        ['code' => 'DEAN_Q05', 'label' => 'Professional Conduct and Institutional Contribution'],
    ];
}

function ensureStudentProfessorQuestionnaire(): void
{
    $pdo = db();
    $expected = studentProfessorQuestionnaireItems();
    $expectedCodes = array_column($expected, 'code');

    $rows = $pdo->query("SELECT criterion_code FROM evaluation_criteria WHERE rater_role = 'student' ORDER BY id ASC")->fetchAll();
    $currentCodes = array_map(static fn (array $row): string => (string) $row['criterion_code'], $rows);

    // Keep data stable unless criteria set is outdated or incomplete.
    if ($currentCodes === $expectedCodes) {
        return;
    }

    $pdo->beginTransaction();
    try {
        $pdo->prepare("DELETE FROM evaluation_criteria WHERE rater_role = 'student'")->execute();

        $insert = $pdo->prepare(
            'INSERT INTO evaluation_criteria (rater_role, criterion_code, criterion_label, criterion_weight, overall_weight)
             VALUES (:rater_role, :criterion_code, :criterion_label, :criterion_weight, :overall_weight)'
        );

        foreach ($expected as $item) {
            $insert->execute([
                'rater_role' => 'student',
                'criterion_code' => $item['code'],
                'criterion_label' => $item['label'],
                'criterion_weight' => 2.50,
                'overall_weight' => 50.00,
            ]);
        }

        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
    }
}

function studentProfessorQuestionnaireItems(): array
{
    return [
        ['code' => 'STU_Q01', 'label' => 'A. Teaching Clarity - The professor explains the lessons clearly.'],
        ['code' => 'STU_Q02', 'label' => 'A. Teaching Clarity - The professor presents the subject in an organized manner.'],
        ['code' => 'STU_Q03', 'label' => 'A. Teaching Clarity - The professor provides clear instructions for activities and assignments.'],
        ['code' => 'STU_Q04', 'label' => 'A. Teaching Clarity - The professor uses examples that help students understand the lesson.'],
        ['code' => 'STU_Q05', 'label' => 'A. Teaching Clarity - The professor simplifies difficult topics effectively.'],
        ['code' => 'STU_Q06', 'label' => 'A. Teaching Clarity - The professor summarizes important points during the lesson.'],
        ['code' => 'STU_Q07', 'label' => 'B. Engagement and Interaction - The professor encourages students to participate in discussions.'],
        ['code' => 'STU_Q08', 'label' => 'B. Engagement and Interaction - The professor asks questions that stimulate critical thinking.'],
        ['code' => 'STU_Q09', 'label' => 'B. Engagement and Interaction - The professor creates an interactive learning environment.'],
        ['code' => 'STU_Q10', 'label' => 'B. Engagement and Interaction - The professor listens to students\' ideas and opinions.'],
        ['code' => 'STU_Q11', 'label' => 'B. Engagement and Interaction - The professor motivates students to actively participate in class.'],
        ['code' => 'STU_Q12', 'label' => 'B. Engagement and Interaction - The professor makes the class interesting and engaging.'],
        ['code' => 'STU_Q13', 'label' => 'C. Teaching Methods - The professor uses different teaching strategies to explain the lesson.'],
        ['code' => 'STU_Q14', 'label' => 'C. Teaching Methods - The professor uses visual aids or learning materials effectively.'],
        ['code' => 'STU_Q15', 'label' => 'C. Teaching Methods - The professor integrates real-life examples into the lesson.'],
        ['code' => 'STU_Q16', 'label' => 'C. Teaching Methods - The professor uses technology to support learning when necessary.'],
        ['code' => 'STU_Q17', 'label' => 'C. Teaching Methods - The professor adjusts teaching methods to help students understand better.'],
        ['code' => 'STU_Q18', 'label' => 'D. Classroom Management - The professor manages class time effectively.'],
        ['code' => 'STU_Q19', 'label' => 'D. Classroom Management - The professor maintains discipline and order in the classroom.'],
        ['code' => 'STU_Q20', 'label' => 'D. Classroom Management - The professor starts and ends the class on time.'],
        ['code' => 'STU_Q21', 'label' => 'D. Classroom Management - The professor maintains a positive learning environment.'],
        ['code' => 'STU_Q22', 'label' => 'D. Classroom Management - The professor handles classroom issues fairly.'],
        ['code' => 'STU_Q23', 'label' => 'E. Fairness and Respect - The professor treats students with respect.'],
        ['code' => 'STU_Q24', 'label' => 'E. Fairness and Respect - The professor shows fairness when grading student work.'],
        ['code' => 'STU_Q25', 'label' => 'E. Fairness and Respect - The professor is approachable when students need help.'],
        ['code' => 'STU_Q26', 'label' => 'E. Fairness and Respect - The professor considers different student perspectives.'],
        ['code' => 'STU_Q27', 'label' => 'E. Fairness and Respect - The professor avoids favoritism among students.'],
        ['code' => 'STU_Q28', 'label' => 'F. Feedback and Assessment - The professor provides clear feedback on assignments.'],
        ['code' => 'STU_Q29', 'label' => 'F. Feedback and Assessment - The professor returns graded work within a reasonable time.'],
        ['code' => 'STU_Q30', 'label' => 'F. Feedback and Assessment - The professor uses assessments that reflect the lesson objectives.'],
        ['code' => 'STU_Q31', 'label' => 'F. Feedback and Assessment - The professor explains the grading criteria clearly.'],
        ['code' => 'STU_Q32', 'label' => 'F. Feedback and Assessment - The professor helps students understand their mistakes.'],
        ['code' => 'STU_Q33', 'label' => 'G. Professionalism - The professor comes to class well-prepared.'],
        ['code' => 'STU_Q34', 'label' => 'G. Professionalism - The professor demonstrates mastery of the subject.'],
        ['code' => 'STU_Q35', 'label' => 'G. Professionalism - The professor communicates clearly during lectures.'],
        ['code' => 'STU_Q36', 'label' => 'G. Professionalism - The professor maintains professionalism in the classroom.'],
        ['code' => 'STU_Q37', 'label' => 'H. Overall Teaching Effectiveness - The professor helps students understand the subject better.'],
        ['code' => 'STU_Q38', 'label' => 'H. Overall Teaching Effectiveness - The professor encourages independent learning.'],
        ['code' => 'STU_Q39', 'label' => 'H. Overall Teaching Effectiveness - The professor contributes positively to my learning experience.'],
        ['code' => 'STU_Q40', 'label' => 'H. Overall Teaching Effectiveness - Overall, I am satisfied with this professor\'s teaching.'],
    ];
}

function ensureProgramHeadProfessorQuestionnaire(): void
{
    $pdo = db();
    $expected = programHeadProfessorQuestionnaireItems();
    $expectedCodes = array_column($expected, 'code');

    $rows = $pdo->query("SELECT criterion_code FROM evaluation_criteria WHERE rater_role = 'program_head' ORDER BY id ASC")->fetchAll();
    $currentCodes = array_map(static fn (array $row): string => (string) $row['criterion_code'], $rows);

    if ($currentCodes === $expectedCodes) {
        return;
    }

    $pdo->beginTransaction();
    try {
        $pdo->prepare("DELETE FROM evaluation_criteria WHERE rater_role = 'program_head'")->execute();

        $insert = $pdo->prepare(
            'INSERT INTO evaluation_criteria (rater_role, criterion_code, criterion_label, criterion_weight, overall_weight)
             VALUES (:rater_role, :criterion_code, :criterion_label, :criterion_weight, :overall_weight)'
        );

        foreach ($expected as $item) {
            $insert->execute([
                'rater_role' => 'program_head',
                'criterion_code' => $item['code'],
                'criterion_label' => $item['label'],
                'criterion_weight' => 8.33,
                'overall_weight' => 30.00,
            ]);
        }

        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
    }
}

function programHeadProfessorQuestionnaireItems(): array
{
    return [
        ['code' => 'PH_Q01', 'label' => 'A. Course Planning and Organization - The professor clearly defines the course objectives and learning outcomes.'],
        ['code' => 'PH_Q02', 'label' => 'A. Course Planning and Organization - The course syllabus is well-prepared and aligned with the curriculum.'],
        ['code' => 'PH_Q03', 'label' => 'A. Course Planning and Organization - The topics covered in the course are organized and follow a logical sequence.'],
        ['code' => 'PH_Q04', 'label' => 'B. Course Content and Curriculum Alignment - The course content is relevant to the program curriculum.'],
        ['code' => 'PH_Q05', 'label' => 'B. Course Content and Curriculum Alignment - The professor updates the course materials to keep them relevant and current.'],
        ['code' => 'PH_Q06', 'label' => 'B. Course Content and Curriculum Alignment - The lessons and activities support the learning goals of the program.'],
        ['code' => 'PH_Q07', 'label' => 'C. Assessment and Evaluation - The professor uses appropriate assessment methods for the course.'],
        ['code' => 'PH_Q08', 'label' => 'C. Assessment and Evaluation - Exams, quizzes, and activities reflect the course objectives.'],
        ['code' => 'PH_Q09', 'label' => 'C. Assessment and Evaluation - The grading system used in the course is clear and consistent.'],
        ['code' => 'PH_Q10', 'label' => 'D. Course Management and Support - The professor effectively manages the course schedule and requirements.'],
        ['code' => 'PH_Q11', 'label' => 'D. Course Management and Support - The professor provides guidance to students regarding course requirements.'],
        ['code' => 'PH_Q12', 'label' => 'D. Course Management and Support - The professor demonstrates commitment to improving the course quality.'],
    ];
}

function evaluationTeacherCodeForUser(int $userId, string $role): string
{
    $prefix = $role === 'program_head' ? 'PH' : 'PROF';
    return $prefix . '-' . str_pad((string) $userId, 5, '0', STR_PAD_LEFT);
}

function ensureEvaluationSubjectsFromUsers(): void
{
    $pdo = db();
    $users = $pdo->query(
        "SELECT id, full_name, role, program_id, is_active
         FROM users
         WHERE role IN ('professor', 'program_head')"
    )->fetchAll();

    if ($users === []) {
        return;
    }

    $findByCode = $pdo->prepare('SELECT id FROM teachers WHERE teacher_code = :teacher_code LIMIT 1');
    $insert = $pdo->prepare(
        'INSERT INTO teachers (teacher_code, full_name, evaluation_subject_role, program_id, is_active)
         VALUES (:teacher_code, :full_name, :evaluation_subject_role, :program_id, :is_active)'
    );
    $update = $pdo->prepare(
        'UPDATE teachers
         SET full_name = :full_name,
             evaluation_subject_role = :evaluation_subject_role,
             program_id = :program_id,
             is_active = :is_active
         WHERE id = :id'
    );

    foreach ($users as $user) {
        $userId = (int) ($user['id'] ?? 0);
        $role = (string) ($user['role'] ?? '');
        if ($userId <= 0 || !in_array($role, ['professor', 'program_head'], true)) {
            continue;
        }

        $teacherCode = evaluationTeacherCodeForUser($userId, $role);
        $subjectRole = $role === 'program_head' ? 'program_head' : 'professor';
        $isActive = (int) ($user['is_active'] ?? 0) === 1 ? 1 : 0;
        $programId = (int) ($user['program_id'] ?? 0);
        $programIdValue = $programId > 0 ? $programId : null;

        $findByCode->execute(['teacher_code' => $teacherCode]);
        $row = $findByCode->fetch();

        if ($row) {
            $update->execute([
                'full_name' => (string) ($user['full_name'] ?? ''),
                'evaluation_subject_role' => $subjectRole,
                'program_id' => $programIdValue,
                'is_active' => $isActive,
                'id' => (int) $row['id'],
            ]);
            continue;
        }

        $insert->execute([
            'teacher_code' => $teacherCode,
            'full_name' => (string) ($user['full_name'] ?? ''),
            'evaluation_subject_role' => $subjectRole,
            'program_id' => $programIdValue,
            'is_active' => $isActive,
        ]);
    }
}

function evaluationTeachersList(?string $subjectRole = null, ?int $programId = null): array
{
    ensureEvaluationSubjectsFromUsers();

    $params = [];
    $where = ['t.is_active = 1'];

    if ($subjectRole !== null && $subjectRole !== '') {
        $where[] = 't.evaluation_subject_role = :subject_role';
        $params['subject_role'] = $subjectRole;
    }

    if ($programId !== null && $programId > 0) {
        $where[] = 't.program_id = :program_id';
        $params['program_id'] = $programId;
    }

    $sql = 'SELECT t.id, t.full_name, t.evaluation_subject_role, p.name AS program_name, p.code AS program_code
            FROM teachers t
            LEFT JOIN programs p ON p.id = t.program_id
            WHERE ' . implode(' AND ', $where) . '
            ORDER BY t.full_name';

    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}

function evaluationTeacherTargetsForStudent(int $studentUserId): array
{
    ensureEvaluationSubjectsFromUsers();

    $studentStmt = db()->prepare('SELECT id, role, program_id FROM users WHERE id = :id LIMIT 1');
    $studentStmt->execute(['id' => $studentUserId]);
    $student = $studentStmt->fetch();
    if (!$student) {
        return ['source' => 'none', 'rows' => []];
    }

    $role = (string) ($student['role'] ?? '');
    if (in_array($role, ['admin', 'superadmin'], true)) {
        return ['source' => 'admin_override', 'rows' => evaluationTeachersList('professor')];
    }
    if ($role !== 'student') {
        return ['source' => 'none', 'rows' => []];
    }

    $enrollmentStmt = db()->prepare(
        'SELECT
            t.id,
            t.full_name,
            p.name AS program_name,
            p.code AS program_code,
            e.subject_code,
            e.subject_name,
            e.subject_unit,
            e.section_name,
            e.sched_id,
            e.schedule_text
         FROM student_professor_enrollments e
         INNER JOIN teachers t ON t.id = e.teacher_id
         LEFT JOIN programs p ON p.id = t.program_id
         WHERE e.student_user_id = :student_user_id
           AND e.is_active = 1
           AND t.is_active = 1
           AND t.evaluation_subject_role = :subject_role
         ORDER BY t.full_name ASC, e.subject_code ASC, e.id ASC'
    );
    $enrollmentStmt->execute([
        'student_user_id' => $studentUserId,
        'subject_role' => 'professor',
    ]);
    $enrolledRows = $enrollmentStmt->fetchAll();
    if ($enrolledRows !== []) {
        return ['source' => 'enrollment', 'rows' => $enrolledRows];
    }

    $programId = (int) ($student['program_id'] ?? 0);
    if ($programId <= 0) {
        return ['source' => 'none', 'rows' => []];
    }

    $fallbackRows = evaluationTeachersList('professor', $programId);
    return ['source' => 'program_fallback', 'rows' => $fallbackRows];
}

function evaluationTeacherTargetsForProgramHead(int $programHeadUserId): array
{
    ensureEvaluationSubjectsFromUsers();

    $stmt = db()->prepare('SELECT role, program_id FROM users WHERE id = :id LIMIT 1');
    $stmt->execute(['id' => $programHeadUserId]);
    $user = $stmt->fetch();
    if (!$user) {
        return [];
    }

    $role = (string) ($user['role'] ?? '');
    $programId = (int) ($user['program_id'] ?? 0);

    if ($role === 'program_head' && $programId > 0) {
        return evaluationTeachersList('professor', $programId);
    }

    return evaluationTeachersList('professor');
}

function evaluationTeacherTargetsForDean(int $deanUserId): array
{
    ensureEvaluationSubjectsFromUsers();

    $stmt = db()->prepare('SELECT role, program_id FROM users WHERE id = :id LIMIT 1');
    $stmt->execute(['id' => $deanUserId]);
    $user = $stmt->fetch();
    if (!$user) {
        return [];
    }

    $role = (string) ($user['role'] ?? '');
    $programId = (int) ($user['program_id'] ?? 0);

    if ($role === 'dean' && $programId > 0) {
        return evaluationTeachersList('program_head', $programId);
    }

    return evaluationTeachersList('program_head');
}

function evaluationActivePeriodId(): ?int
{
    $pdo = db();

    $sql = 'SELECT id FROM evaluation_periods WHERE is_active = 1 AND starts_at <= NOW() AND ends_at >= NOW() ORDER BY id DESC LIMIT 1';
    $row = $pdo->query($sql)->fetch();
    if ($row) {
        return (int) $row['id'];
    }

    // Auto-provision a usable period for fresh setups where no active date-range exists.
    try {
        $now = new DateTimeImmutable('now');
        $start = $now->modify('first day of this month')->setTime(0, 0, 0);
        $end = $now->modify('+1 year')->setTime(23, 59, 59);

        $insert = $pdo->prepare(
            'INSERT INTO evaluation_periods (period_name, starts_at, ends_at, is_active)
             VALUES (:period_name, :starts_at, :ends_at, 1)'
        );

        $insert->execute([
            'period_name' => 'Auto Period ' . $start->format('Y-m'),
            'starts_at' => $start->format('Y-m-d H:i:s'),
            'ends_at' => $end->format('Y-m-d H:i:s'),
        ]);

        $newId = (int) $pdo->lastInsertId();
        if ($newId > 0) {
            return $newId;
        }
    } catch (Throwable $e) {
        // Fall through to best-effort fallback.
    }

    $fallback = $pdo->query('SELECT id FROM evaluation_periods WHERE is_active = 1 ORDER BY id DESC LIMIT 1')->fetch();
    return $fallback ? (int) $fallback['id'] : null;
}

function evaluationCanSubmitForTarget(string $raterRole, int $raterUserId, int $teacherId): bool
{
    if ($teacherId <= 0 || $raterUserId <= 0) {
        return false;
    }

    $actorStmt = db()->prepare('SELECT role FROM users WHERE id = :id LIMIT 1');
    $actorStmt->execute(['id' => $raterUserId]);
    $actor = $actorStmt->fetch();
    $actorRole = (string) ($actor['role'] ?? '');
    if (in_array($actorRole, ['admin', 'superadmin'], true)) {
        return true;
    }

    if ($raterRole === 'student') {
        $bundle = evaluationTeacherTargetsForStudent($raterUserId);
        $rows = is_array($bundle['rows'] ?? null) ? $bundle['rows'] : [];
    } elseif ($raterRole === 'program_head') {
        $rows = evaluationTeacherTargetsForProgramHead($raterUserId);
    } elseif ($raterRole === 'dean') {
        $rows = evaluationTeacherTargetsForDean($raterUserId);
    } else {
        return false;
    }

    foreach ($rows as $row) {
        if ((int) ($row['id'] ?? 0) === $teacherId) {
            return true;
        }
    }

    return false;
}

function evaluationSubmit(int $teacherId, string $raterRole, int $raterUserId, array $scores, array $extraDetails = []): bool
{
    evaluationSetLastError('');

    $periodId = evaluationActivePeriodId();
    if ($periodId === null) {
        evaluationSetLastError('No active evaluation period is available. Please contact administrator.');
        return false;
    }

    $criteria = evaluationCriteriaByRole($raterRole);
    if ($criteria === []) {
        evaluationSetLastError('Evaluation questionnaire is not configured for this role yet.');
        return false;
    }

    if (!evaluationCanSubmitForTarget($raterRole, $raterUserId, $teacherId)) {
        evaluationSetLastError('You are not allowed to evaluate this target.');
        return false;
    }

    $normalizedComments = [];
    foreach ($extraDetails as $key => $value) {
        $commentType = trim((string) $key);
        if ($commentType === '') {
            continue;
        }

        $commentText = trim((string) $value);
        if ($commentText === '') {
            continue;
        }

        $normalizedComments[$commentType] = $commentText;
    }

    $pdo = db();
    $pdo->beginTransaction();

    try {
        $anonymizedHash = null;
        $userIdToStore = $raterUserId;
        $isStudentAnonymous = $raterRole === 'student' && systemSettingBool('student_anonymity_enabled', true);

        if ($isStudentAnonymous) {
            $anonymizedHash = hash('sha256', $raterUserId . '|' . $teacherId . '|' . $periodId . '|student-eval');
            $userIdToStore = null;
        }

        $insertSubmission = $pdo->prepare(
            'INSERT INTO evaluation_submissions (teacher_id, period_id, rater_role, rater_user_id, anonymized_rater_hash)
             VALUES (:teacher_id, :period_id, :rater_role, :rater_user_id, :anonymized_rater_hash)'
        );

        $insertSubmission->execute([
            'teacher_id' => $teacherId,
            'period_id' => $periodId,
            'rater_role' => $raterRole,
            'rater_user_id' => $userIdToStore,
            'anonymized_rater_hash' => $anonymizedHash,
        ]);

        $submissionId = (int) $pdo->lastInsertId();

        $insertScore = $pdo->prepare(
            'INSERT INTO evaluation_scores (submission_id, criterion_code, score) VALUES (:submission_id, :criterion_code, :score)'
        );

        foreach ($criteria as $criterion) {
            $code = (string) $criterion['criterion_code'];
            $score = (float) ($scores[$code] ?? 0);
            if ($score < 1 || $score > 5) {
                evaluationSetLastError('Please answer all questions with scores from 1 to 5.');
                throw new RuntimeException('Score out of range.');
            }

            $insertScore->execute([
                'submission_id' => $submissionId,
                'criterion_code' => $code,
                'score' => $score,
            ]);
        }

        if ($normalizedComments !== []) {
            $insertComment = $pdo->prepare(
                'INSERT INTO evaluation_comments (submission_id, comment_type, comment_text)
                 VALUES (:submission_id, :comment_type, :comment_text)'
            );

            foreach ($normalizedComments as $commentType => $commentText) {
                $insertComment->execute([
                    'submission_id' => $submissionId,
                    'comment_type' => mb_substr($commentType, 0, 40),
                    'comment_text' => $commentText,
                ]);
            }
        }

        $pdo->commit();

        $details = ['teacher_id' => $teacherId, 'role' => $raterRole, 'anonymous' => $isStudentAnonymous];
        if ($normalizedComments !== []) {
            $details = array_merge($details, $normalizedComments);
        }

        auditLog('evaluation_submitted', 'evaluation_submission', (string) $submissionId, $details, $raterUserId);

        return true;
    } catch (Throwable $e) {
        $pdo->rollBack();
        if (evaluationLastError() === '') {
            evaluationSetLastError('Unable to submit evaluation right now. Please try again.');
        }
        return false;
    }
}
