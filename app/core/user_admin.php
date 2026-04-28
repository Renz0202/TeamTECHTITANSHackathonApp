<?php

declare(strict_types=1);

require_once __DIR__ . '/database.php';

function userAdminAllowedRoles(): array
{
    return ['student', 'program_head', 'dean', 'professor', 'hr', 'registrar', 'admin', 'superadmin'];
}

function userAdminRoleLabels(): array
{
    return [
        'student' => 'Student',
        'program_head' => 'Program Head (Employee)',
        'dean' => 'Dean (Employee)',
        'professor' => 'Professor (Employee)',
        'hr' => 'HR (Employee)',
        'registrar' => 'Registrar (Employee)',
        'admin' => 'Admin (Employee)',
        'superadmin' => 'Superadmin (Employee)',
    ];
}

function userAdminEnsureCoursePrograms(): array
{
    $catalog = [
        ['code' => 'COBA', 'name' => 'College of Business Administration'],
        ['code' => 'COE', 'name' => 'College of Education'],
        ['code' => 'COA', 'name' => 'College of Accountancy'],
        ['code' => 'CCS', 'name' => 'College of Computer Studies'],
    ];

    $pdo = db();
    $insert = $pdo->prepare('INSERT INTO programs (code, name, is_active) VALUES (:code, :name, 1)');

    foreach ($catalog as $item) {
        $check = $pdo->prepare('SELECT id FROM programs WHERE code = :code LIMIT 1');
        $check->execute(['code' => $item['code']]);
        if ($check->fetch()) {
            continue;
        }

        $insert->execute(['code' => $item['code'], 'name' => $item['name']]);
    }

    $codes = array_map(static fn (array $item): string => $item['code'], $catalog);
    $quotedCodes = array_map(static fn (string $code): string => $pdo->quote($code), $codes);
    $rows = $pdo->query('SELECT id, code, name FROM programs WHERE code IN (' . implode(',', $quotedCodes) . ') ORDER BY code ASC')->fetchAll();

    $result = [];
    foreach ($rows as $row) {
        $code = (string) ($row['code'] ?? '');
        if ($code === '') {
            continue;
        }
        $result[$code] = ['id' => (int) $row['id'], 'name' => (string) $row['name']];
    }

    return $result;
}

function userAdminBuildFullName(string $firstName, string $middleName, string $lastName): string
{
    return trim(trim($firstName) . ' ' . (trim($middleName) !== '' ? trim($middleName) . ' ' : '') . trim($lastName));
}

function userAdminSplitFullName(string $fullName): array
{
    $parts = preg_split('/\s+/', trim($fullName)) ?: [];
    if ($parts === []) {
        return ['', '', ''];
    }

    $firstName = (string) array_shift($parts);
    $lastName = $parts !== [] ? (string) array_pop($parts) : '';
    $middleName = $parts !== [] ? implode(' ', $parts) : '';

    return [$firstName, $middleName, $lastName];
}

function userAdminRoleRequiresProgram(string $role): bool
{
    return !in_array($role, ['hr', 'registrar', 'admin', 'superadmin'], true);
}

function userAdminBuildDefaultPassword(string $lastName, string $role, string $employeeId, string $studentId): string
{
    $cleanLastName = preg_replace('/\s+/', '', trim($lastName));
    $safeLastName = is_string($cleanLastName) ? $cleanLastName : trim($lastName);
    $suffix = $role === 'student' ? $studentId : $employeeId;
    return $safeLastName . '-' . $suffix;
}

function userAdminEnsureTeacherRecordForEvaluatedRole(int $userId, string $fullName, ?int $programId, string $role, bool $isActive): void
{
    if (!in_array($role, ['professor', 'program_head'], true)) {
        return;
    }

    $subjectRole = $role === 'program_head' ? 'program_head' : 'professor';
    $prefix = $role === 'program_head' ? 'PH-' : 'PROF-';
    $teacherCode = $prefix . str_pad((string) $userId, 5, '0', STR_PAD_LEFT);
    $check = db()->prepare('SELECT id FROM teachers WHERE teacher_code = :teacher_code LIMIT 1');
    $check->execute(['teacher_code' => $teacherCode]);
    $existing = $check->fetch();

    if ($existing) {
        db()->prepare('UPDATE teachers SET full_name = :full_name, evaluation_subject_role = :evaluation_subject_role, program_id = :program_id, is_active = :is_active WHERE id = :id')->execute([
            'full_name' => $fullName,
            'evaluation_subject_role' => $subjectRole,
            'program_id' => $programId,
            'is_active' => $isActive ? 1 : 0,
            'id' => (int) $existing['id'],
        ]);
        return;
    }

    db()->prepare('INSERT INTO teachers (teacher_code, full_name, evaluation_subject_role, program_id, is_active) VALUES (:teacher_code, :full_name, :evaluation_subject_role, :program_id, :is_active)')->execute([
        'teacher_code' => $teacherCode,
        'full_name' => $fullName,
        'evaluation_subject_role' => $subjectRole,
        'program_id' => $programId,
        'is_active' => $isActive ? 1 : 0,
    ]);
}

function userAdminDeactivateTeacherRecordsForUser(int $userId): void
{
    $profCode = 'PROF-' . str_pad((string) $userId, 5, '0', STR_PAD_LEFT);
    $programHeadCode = 'PH-' . str_pad((string) $userId, 5, '0', STR_PAD_LEFT);
    db()->prepare('UPDATE teachers SET is_active = 0 WHERE teacher_code IN (:prof_code, :program_head_code)')
        ->execute([
            'prof_code' => $profCode,
            'program_head_code' => $programHeadCode,
        ]);
}
