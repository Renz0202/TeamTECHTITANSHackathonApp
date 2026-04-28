<?php

declare(strict_types=1);

require_once __DIR__ . '/../../app/core/auth.php';
require_once __DIR__ . '/../../app/core/security.php';
require_once __DIR__ . '/../../app/core/database.php';
require_once __DIR__ . '/../../app/core/audit.php';
require_once __DIR__ . '/../../app/core/evaluation_submission.php';
require_once __DIR__ . '/_shell.php';

authRequireRole(['registrar', 'superadmin']);
$actor = authUser();
$error = '';
$summary = null;
$rowErrors = [];
$pageFileName = 'upload_students.php';

function uploadCanonicalHeader(string $value): string
{
    $text = preg_replace('/^\xEF\xBB\xBF/', '', trim($value));
    $text = is_string($text) ? $text : trim($value);
    $text = strtolower($text);
    $text = preg_replace('/[^a-z0-9]+/', '_', $text);
    $text = is_string($text) ? trim($text, '_') : '';
    return $text;
}

function uploadResolveHeaderIndex(array $headerIndex, array $aliases): ?int
{
    foreach ($aliases as $alias) {
        $key = uploadCanonicalHeader($alias);
        if (isset($headerIndex[$key])) {
            return (int) $headerIndex[$key];
        }
    }
    return null;
}

function uploadBuildHeaderIndexFromRow(array $headerRow): array
{
    $index = [];
    foreach ($headerRow as $i => $columnName) {
        $index[uploadCanonicalHeader((string) $columnName)] = (int) $i;
    }
    return $index;
}

function uploadDetectHeaderRowIndex(array $rows): int
{
    $maxScan = min(count($rows), 12);
    $bestRow = 0;
    $bestScore = -1;

    for ($r = 0; $r < $maxScan; $r++) {
        $headerIndex = uploadBuildHeaderIndexFromRow((array) ($rows[$r] ?? []));
        if ($headerIndex === []) {
            continue;
        }

        $score = 0;
        $checks = [
            ['student_id', 'student_no', 'student_number', 'studentnum', 'student_num', 'id_number'],
            ['student_full_name', 'student_name', 'full_name', 'name', 'student'],
            ['program_code', 'program', 'course', 'program_abbr', 'program_short_code'],
            ['subject_code', 'code', 'course_code', 'subj_code', 'subject_cod'],
            ['subject_name', 'subject', 'course_title', 'descriptive_title'],
            ['subject_unit', 'unit', 'units', 'credit_units', 'un'],
            ['section_name', 'section', 'sectio', 'block', 'year_level', 'year_lev'],
            ['sched_id', 'schedid', 'schedule_id', 'class_no', 'class_number'],
            ['schedule_text', 'schedule', 'meeting_schedule', 'day_time', 'days_time'],
            ['professor_employee_id', 'prof_employee_id', 'employee_id', 'instructor_employee_id', 'faculty_employee_id', 'professor_id', 'instructor', 'faculty', 'teacher', 'professor'],
        ];

        foreach ($checks as $aliases) {
            if (uploadResolveHeaderIndex($headerIndex, $aliases) !== null) {
                $score++;
            }
        }

        if ($score > $bestScore) {
            $bestScore = $score;
            $bestRow = $r;
        }
    }

    return $bestScore >= 4 ? $bestRow : 0;
}

function uploadCell(array $row, ?int $index): string
{
    if ($index === null) {
        return '';
    }
    return trim((string) ($row[$index] ?? ''));
}

function uploadBuildDefaultPassword(string $fullName, string $studentId): string
{
    $parts = preg_split('/\s+/', trim($fullName)) ?: [];
    $lastName = $parts !== [] ? (string) end($parts) : 'Student';
    $safeLastName = preg_replace('/\s+/', '', $lastName);
    $safeLastName = is_string($safeLastName) && $safeLastName !== '' ? $safeLastName : 'Student';
    return $safeLastName . '-' . $studentId;
}

function uploadNormalizeProgramToken(string $value): string
{
    return strtolower((string) preg_replace('/[^a-z0-9]+/', '', trim($value)));
}

function uploadResolveProgramId(PDO $pdo, string $rawProgramValue): int
{
    static $programRows = null;

    if ($programRows === null) {
        $programRows = $pdo->query('SELECT id, code, name FROM programs WHERE is_active = 1')->fetchAll();
        if (!is_array($programRows)) {
            $programRows = [];
        }
    }

    $raw = trim($rawProgramValue);
    if ($raw === '') {
        return 0;
    }

    $upperRaw = strtoupper($raw);
    $normalizedRaw = uploadNormalizeProgramToken($raw);
    $codeMap = [];
    $nameMap = [];

    foreach ($programRows as $row) {
        $id = (int) ($row['id'] ?? 0);
        $code = strtoupper(trim((string) ($row['code'] ?? '')));
        $name = trim((string) ($row['name'] ?? ''));
        if ($id <= 0 || $code === '') {
            continue;
        }

        $codeMap[$code] = $id;
        $nameMap[uploadNormalizeProgramToken($name)] = $id;
    }

    if (isset($codeMap[$upperRaw])) {
        return (int) $codeMap[$upperRaw];
    }
    if (isset($nameMap[$normalizedRaw])) {
        return (int) $nameMap[$normalizedRaw];
    }

    $aliasToCode = [
        'bsit' => 'CCS',
        'bscs' => 'CCS',
        'bsis' => 'CCS',
        'bsitmajorin' => 'CCS',
        'bsed' => 'COE',
        'beed' => 'COE',
        'bsedmajorin' => 'COE',
        'bsa' => 'COA',
        'bsma' => 'COA',
        'bsba' => 'COBA',
        'bsbamarketingmanagement' => 'COBA',
        'bsbafinancialmanagement' => 'COBA',
    ];

    if (isset($aliasToCode[$normalizedRaw])) {
        $mappedCode = $aliasToCode[$normalizedRaw];
        if (isset($codeMap[$mappedCode])) {
            return (int) $codeMap[$mappedCode];
        }
    }

    foreach ($programRows as $row) {
        $id = (int) ($row['id'] ?? 0);
        $nameToken = uploadNormalizeProgramToken((string) ($row['name'] ?? ''));
        if ($id > 0 && $nameToken !== '' && str_contains($nameToken, $normalizedRaw)) {
            return $id;
        }
    }

    return 0;
}

function uploadNormalizePersonName(string $value): string
{
    $upper = strtoupper(trim($value));
    $upper = str_replace(['.', ',', '-', '_'], ' ', $upper);
    $upper = (string) preg_replace('/\s+/', ' ', $upper);
    return trim($upper);
}

function uploadPersonNameSignature(string $value): string
{
    $normalized = uploadNormalizePersonName($value);
    if ($normalized === '') {
        return '';
    }

    $tokens = preg_split('/\s+/', $normalized) ?: [];
    $tokens = array_values(array_filter($tokens, static fn ($token): bool => $token !== ''));
    sort($tokens, SORT_STRING);
    return implode(' ', $tokens);
}

function uploadPersonNameVariants(string $rawName): array
{
    $variants = [];
    $rawName = trim($rawName);
    if ($rawName === '') {
        return $variants;
    }

    $push = static function (array &$bucket, string $value): void {
        $value = uploadNormalizePersonName($value);
        if ($value !== '') {
            $bucket[$value] = true;
        }
    };

    $push($variants, $rawName);

    if (str_contains($rawName, ',')) {
        $parts = array_map(static fn ($p): string => trim($p), explode(',', $rawName));
        $parts = array_values(array_filter($parts, static fn ($p): bool => $p !== ''));

        if (count($parts) >= 2) {
            $last = $parts[0] ?? '';
            $suffix = '';
            $firstMiddle = '';
            if (count($parts) === 2) {
                $firstMiddle = $parts[1];
            } else {
                $suffix = $parts[1];
                $firstMiddle = implode(' ', array_slice($parts, 2));
            }

            $push($variants, trim($firstMiddle . ' ' . $last . ($suffix !== '' ? ' ' . $suffix : '')));
            $push($variants, trim($firstMiddle . ' ' . $last));
            $push($variants, trim($last . ' ' . $firstMiddle));
        }
    }

    return array_keys($variants);
}

function uploadBuildProfessorLookup(PDO $pdo): array
{
    $rows = $pdo->query(
        "SELECT id, full_name, program_id, is_active, employee_id
         FROM users
         WHERE role = 'professor'"
    )->fetchAll();
    if (!is_array($rows)) {
        $rows = [];
    }

    $byEmployeeId = [];
    $byName = [];
    $bySignature = [];

    foreach ($rows as $row) {
        $professor = [
            'id' => (int) ($row['id'] ?? 0),
            'full_name' => (string) ($row['full_name'] ?? ''),
            'program_id' => (int) ($row['program_id'] ?? 0),
            'is_active' => (int) ($row['is_active'] ?? 0),
        ];
        if ($professor['id'] <= 0) {
            continue;
        }

        $employeeId = authNormalizeEmployeeId((string) ($row['employee_id'] ?? ''));
        if ($employeeId !== '') {
            $byEmployeeId[$employeeId] = $professor;
        }

        foreach (uploadPersonNameVariants((string) ($row['full_name'] ?? '')) as $variant) {
            $byName[$variant] = $byName[$variant] ?? [];
            $byName[$variant][] = $professor;
        }

        $signature = uploadPersonNameSignature((string) ($row['full_name'] ?? ''));
        if ($signature !== '') {
            $bySignature[$signature] = $bySignature[$signature] ?? [];
            $bySignature[$signature][] = $professor;
        }
    }

    return [
        'by_employee_id' => $byEmployeeId,
        'by_name' => $byName,
        'by_signature' => $bySignature,
    ];
}

function uploadResolveProfessorFromLookup(array $lookup, string $rawIdentifier, string $normalizedEmployeeId): ?array
{
    $byEmployeeId = (array) ($lookup['by_employee_id'] ?? []);
    $byName = (array) ($lookup['by_name'] ?? []);
    $bySignature = (array) ($lookup['by_signature'] ?? []);

    if ($normalizedEmployeeId !== '' && isset($byEmployeeId[$normalizedEmployeeId])) {
        return (array) $byEmployeeId[$normalizedEmployeeId];
    }

    foreach (uploadPersonNameVariants($rawIdentifier) as $variant) {
        $matches = (array) ($byName[$variant] ?? []);
        if (count($matches) === 1) {
            return (array) $matches[0];
        }
    }

    $signature = uploadPersonNameSignature($rawIdentifier);
    $signatureMatches = (array) ($bySignature[$signature] ?? []);
    if (count($signatureMatches) === 1) {
        return (array) $signatureMatches[0];
    }

    return null;
}

function uploadColumnLettersToIndex(string $letters): int
{
    $letters = strtoupper(trim($letters));
    if ($letters === '') {
        return 0;
    }

    $index = 0;
    $length = strlen($letters);
    for ($i = 0; $i < $length; $i++) {
        $char = ord($letters[$i]);
        if ($char < 65 || $char > 90) {
            continue;
        }
        $index = ($index * 26) + ($char - 64);
    }

    return max(0, $index - 1);
}

function uploadReadXlsxRows(string $tmpPath, string &$error): array
{
    if (!class_exists('ZipArchive')) {
        $error = 'XLSX upload requires PHP ZipArchive extension.';
        return [];
    }

    $zip = new ZipArchive();
    if ($zip->open($tmpPath) !== true) {
        $error = 'Unable to open uploaded XLSX file.';
        return [];
    }

    $sharedStrings = [];
    $sharedXml = $zip->getFromName('xl/sharedStrings.xml');
    if (is_string($sharedXml) && $sharedXml !== '') {
        $sharedDoc = @simplexml_load_string($sharedXml);
        if ($sharedDoc !== false && isset($sharedDoc->si)) {
            foreach ($sharedDoc->si as $si) {
                if (isset($si->t)) {
                    $sharedStrings[] = (string) $si->t;
                    continue;
                }
                $parts = [];
                if (isset($si->r)) {
                    foreach ($si->r as $run) {
                        $parts[] = (string) ($run->t ?? '');
                    }
                }
                $sharedStrings[] = implode('', $parts);
            }
        }
    }

    $sheetPath = 'xl/worksheets/sheet1.xml';
    $workbookXml = $zip->getFromName('xl/workbook.xml');
    $relsXml = $zip->getFromName('xl/_rels/workbook.xml.rels');
    if (is_string($workbookXml) && is_string($relsXml)) {
        $workbookDoc = @simplexml_load_string($workbookXml);
        $relsDoc = @simplexml_load_string($relsXml);
        if ($workbookDoc !== false && $relsDoc !== false) {
            $namespaces = $workbookDoc->getNamespaces(true);
            $sheetNodes = isset($namespaces[''])
                ? $workbookDoc->children($namespaces[''])->sheets->sheet
                : $workbookDoc->sheets->sheet;

            $firstRelId = null;
            foreach ($sheetNodes as $sheetNode) {
                $attrs = $sheetNode->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships');
                $candidate = trim((string) ($attrs['id'] ?? ''));
                if ($candidate !== '') {
                    $firstRelId = $candidate;
                    break;
                }
            }

            if ($firstRelId !== null) {
                foreach ($relsDoc->Relationship as $relationship) {
                    $attrs = $relationship->attributes();
                    if ((string) ($attrs['Id'] ?? '') !== $firstRelId) {
                        continue;
                    }

                    $target = trim((string) ($attrs['Target'] ?? ''));
                    if ($target === '') {
                        break;
                    }
                    if (strpos($target, '/xl/') === 0) {
                        $sheetPath = ltrim($target, '/');
                    } elseif (strpos($target, 'xl/') === 0) {
                        $sheetPath = $target;
                    } else {
                        $sheetPath = 'xl/' . ltrim($target, '/');
                    }
                    break;
                }
            }
        }
    }

    $sheetXml = $zip->getFromName($sheetPath);
    if (!is_string($sheetXml) || $sheetXml === '') {
        $zip->close();
        $error = 'Unable to read worksheet from XLSX file.';
        return [];
    }

    $sheetDoc = @simplexml_load_string($sheetXml);
    if ($sheetDoc === false || !isset($sheetDoc->sheetData)) {
        $zip->close();
        $error = 'XLSX worksheet appears invalid.';
        return [];
    }

    $rows = [];
    foreach ($sheetDoc->sheetData->row as $rowNode) {
        $rowValues = [];
        foreach ($rowNode->c as $cell) {
            $attrs = $cell->attributes();
            $ref = (string) ($attrs['r'] ?? '');
            $type = (string) ($attrs['t'] ?? '');
            $columnRef = preg_replace('/[^A-Z]/i', '', $ref);
            $columnIndex = uploadColumnLettersToIndex(is_string($columnRef) ? $columnRef : '');
            $value = '';

            if ($type === 's') {
                $sharedIndex = (int) ($cell->v ?? -1);
                $value = (string) ($sharedStrings[$sharedIndex] ?? '');
            } elseif ($type === 'inlineStr') {
                $value = (string) ($cell->is->t ?? '');
            } else {
                $value = (string) ($cell->v ?? '');
            }

            $rowValues[$columnIndex] = trim($value);
        }

        if ($rowValues === []) {
            continue;
        }

        $maxIndex = max(array_keys($rowValues));
        $normalized = [];
        for ($i = 0; $i <= $maxIndex; $i++) {
            $normalized[] = (string) ($rowValues[$i] ?? '');
        }
        $rows[] = $normalized;
    }

    $zip->close();
    return $rows;
}

function uploadReadCsvRows(string $tmpPath, string &$error): array
{
    $handle = fopen($tmpPath, 'rb');
    if ($handle === false) {
        $error = 'Unable to read uploaded CSV file.';
        return [];
    }

    $delimiterCandidates = [',', ';', "\t", '|'];
    $delimiter = ',';
    $sampleLine = '';
    while (($line = fgets($handle)) !== false) {
        if (trim($line) !== '') {
            $sampleLine = $line;
            break;
        }
    }

    if ($sampleLine !== '') {
        $bestDelimiter = ',';
        $bestCount = -1;
        foreach ($delimiterCandidates as $candidate) {
            $count = substr_count($sampleLine, $candidate);
            if ($count > $bestCount) {
                $bestCount = $count;
                $bestDelimiter = $candidate;
            }
        }

        if ($bestCount > 0) {
            $delimiter = $bestDelimiter;
        }
    }

    rewind($handle);

    $rows = [];
    while (($row = fgetcsv($handle, 0, $delimiter)) !== false) {
        if (!is_array($row)) {
            continue;
        }
        $rows[] = array_map(static fn ($value): string => trim((string) $value), $row);
    }
    fclose($handle);

    return $rows;
}

function uploadReadRows(array $file, string &$error): array
{
    $tmpPath = (string) ($file['tmp_name'] ?? '');
    $originalName = strtolower((string) ($file['name'] ?? ''));
    if ($tmpPath === '') {
        $error = 'Uploaded file is invalid.';
        return [];
    }

    $extension = pathinfo($originalName, PATHINFO_EXTENSION);
    if ($extension === 'xlsx') {
        return uploadReadXlsxRows($tmpPath, $error);
    }

    if ($extension !== 'csv') {
        $error = 'Unsupported file type. Upload CSV or XLSX.';
        return [];
    }

    return uploadReadCsvRows($tmpPath, $error);
}

function uploadEnsureTeacherForProfessorUser(int $professorUserId, string $professorName, ?int $programId): int
{
    $teacherCode = evaluationTeacherCodeForUser($professorUserId, 'professor');
    $check = db()->prepare('SELECT id FROM teachers WHERE teacher_code = :teacher_code LIMIT 1');
    $check->execute(['teacher_code' => $teacherCode]);
    $row = $check->fetch();

    if ($row) {
        $teacherId = (int) ($row['id'] ?? 0);
        if ($teacherId > 0) {
            db()->prepare(
                'UPDATE teachers
                 SET full_name = :full_name, evaluation_subject_role = :evaluation_subject_role, program_id = :program_id, is_active = 1
                 WHERE id = :id'
            )->execute([
                'full_name' => $professorName,
                'evaluation_subject_role' => 'professor',
                'program_id' => $programId,
                'id' => $teacherId,
            ]);
            return $teacherId;
        }
    }

    db()->prepare(
        'INSERT INTO teachers (teacher_code, full_name, evaluation_subject_role, program_id, is_active)
         VALUES (:teacher_code, :full_name, :evaluation_subject_role, :program_id, 1)'
    )->execute([
        'teacher_code' => $teacherCode,
        'full_name' => $professorName,
        'evaluation_subject_role' => 'professor',
        'program_id' => $programId,
    ]);

    return (int) db()->lastInsertId();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    securityRequireCsrf($_POST['csrf_token'] ?? null);

    $file = $_FILES['csv_file'] ?? null;
    if (!is_array($file) || (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        $error = 'Please upload a valid CSV or XLSX file.';
    } else {
        $rows = uploadReadRows($file, $error);
        if ($error === '') {
            $headerRowIndex = uploadDetectHeaderRowIndex($rows);
            $header = $rows[$headerRowIndex] ?? null;
            if (!is_array($header) || $header === []) {
                $error = 'Uploaded file is empty or invalid.';
            } else {
                $headerIndex = uploadBuildHeaderIndexFromRow($header);

                $studentIdIndex = uploadResolveHeaderIndex($headerIndex, ['student_id', 'student_no', 'student_number', 'studentnum', 'student_num', 'id_number']);
                $studentNameIndex = uploadResolveHeaderIndex($headerIndex, ['student_full_name', 'student_name', 'full_name', 'name', 'student', 'student_fullname']);
                $studentFirstNameIndex = uploadResolveHeaderIndex($headerIndex, ['student_first_name', 'first_name', 'given_name']);
                $studentLastNameIndex = uploadResolveHeaderIndex($headerIndex, ['student_last_name', 'last_name', 'surname', 'family_name']);
                $studentMiddleNameIndex = uploadResolveHeaderIndex($headerIndex, ['student_middle_name', 'middle_name', 'middle_initial']);
                $studentSuffixIndex = uploadResolveHeaderIndex($headerIndex, ['student_suffix', 'suffix', 'suff']);
                $studentEmailIndex = uploadResolveHeaderIndex($headerIndex, ['student_email', 'email']);
                $programCodeIndex = uploadResolveHeaderIndex($headerIndex, ['program_code', 'program', 'course', 'program_abbr', 'program_short_code']);
                $subjectCodeIndex = uploadResolveHeaderIndex($headerIndex, ['subject_code', 'code', 'course_code', 'subj_code', 'subject_cod']);
                $subjectNameIndex = uploadResolveHeaderIndex($headerIndex, ['subject_name', 'subject', 'course_title', 'descriptive_title']);
                $subjectUnitIndex = uploadResolveHeaderIndex($headerIndex, ['subject_unit', 'unit', 'units', 'credit_units', 'un']);
                $sectionNameIndex = uploadResolveHeaderIndex($headerIndex, ['section_name', 'section', 'sectio', 'block', 'year_level', 'year_lev']);
                $schedIdIndex = uploadResolveHeaderIndex($headerIndex, ['sched_id', 'schedid', 'schedule_id', 'class_no', 'class_number']);
                $scheduleTextIndex = uploadResolveHeaderIndex($headerIndex, ['schedule_text', 'schedule', 'meeting_schedule', 'day_time']);
                $scheduleDayIndex = uploadResolveHeaderIndex($headerIndex, ['day', 'days']);
                $scheduleTimeIndex = uploadResolveHeaderIndex($headerIndex, ['time', 'class_time']);
                $schoolYearIndex = uploadResolveHeaderIndex($headerIndex, ['sy', 'school_year', 'academic_year']);
                $semesterIndex = uploadResolveHeaderIndex($headerIndex, ['sem', 'semester', 'term']);
                $professorEmployeeIdIndex = uploadResolveHeaderIndex($headerIndex, ['professor_employee_id', 'prof_employee_id', 'employee_id', 'instructor_employee_id', 'faculty_employee_id', 'professor_id', 'instructor', 'faculty', 'teacher', 'professor']);

                if (
                    $studentIdIndex === null
                    || ($studentNameIndex === null && ($studentFirstNameIndex === null || $studentLastNameIndex === null))
                    || $programCodeIndex === null
                    || $professorEmployeeIdIndex === null
                    || $subjectCodeIndex === null
                    || $subjectNameIndex === null
                    || $subjectUnitIndex === null
                    || $sectionNameIndex === null
                ) {
                    $foundHeaders = implode(', ', array_keys($headerIndex));
                    $error = 'Missing required headers. Required: student_id (or student_no), student_full_name (or first_name + last_name), program_code (or course), professor_employee_id (or faculty), Code, Subject, Unit, Section. Optional: SchedID, Schedule, SY, Sem. Detected header row: ' . (string) ($headerRowIndex + 1) . '. Found columns: ' . $foundHeaders;
                } else {
                    $pdo = db();
                    $professorLookup = uploadBuildProfessorLookup($pdo);
                    $studentByStudentIdStmt = $pdo->prepare('SELECT id, role, email FROM users WHERE student_id = :student_id LIMIT 1');
                    $studentByEmailStmt = $pdo->prepare('SELECT id FROM users WHERE email = :email LIMIT 1');
                    $insertStudentStmt = $pdo->prepare(
                        'INSERT INTO users (full_name, email, employee_id, student_id, password_hash, role, program_id, is_active, must_change_password)
                         VALUES (:full_name, :email, NULL, :student_id, :password_hash, :role, :program_id, 1, 1)'
                    );
                    $updateStudentStmt = $pdo->prepare(
                        'UPDATE users
                         SET full_name = :full_name, email = :email, program_id = :program_id, is_active = 1
                         WHERE id = :id'
                    );
                    $enrollStmt = $pdo->prepare(
                        'INSERT INTO student_professor_enrollments (
                            student_user_id,
                            teacher_id,
                            subject_code,
                            subject_name,
                            subject_unit,
                            section_name,
                            sched_id,
                            schedule_text,
                            is_active
                         )
                         VALUES (
                            :student_user_id,
                            :teacher_id,
                            :subject_code,
                            :subject_name,
                            :subject_unit,
                            :section_name,
                            :sched_id,
                            :schedule_text,
                            1
                         )
                         ON DUPLICATE KEY UPDATE
                            subject_name = VALUES(subject_name),
                            subject_unit = VALUES(subject_unit),
                            section_name = VALUES(section_name),
                            schedule_text = VALUES(schedule_text),
                            is_active = 1'
                    );

                    $stats = [
                        'rows_total' => 0,
                        'rows_processed' => 0,
                        'students_created' => 0,
                        'students_updated' => 0,
                        'enrollments_mapped' => 0,
                        'errors' => 0,
                    ];

                    $lineNo = $headerRowIndex + 1;
                    foreach (array_slice($rows, $headerRowIndex + 1) as $row) {
                        $lineNo++;
                        if (!is_array($row)) {
                            continue;
                        }

                        $isEmpty = true;
                        foreach ($row as $cell) {
                            if (trim((string) $cell) !== '') {
                                $isEmpty = false;
                                break;
                            }
                        }
                        if ($isEmpty) {
                            continue;
                        }

                        $stats['rows_total']++;
                        $studentId = uploadCell($row, $studentIdIndex);
                        $studentName = uploadCell($row, $studentNameIndex);
                        if ($studentName === '') {
                            $studentFirstName = uploadCell($row, $studentFirstNameIndex);
                            $studentMiddleName = uploadCell($row, $studentMiddleNameIndex);
                            $studentLastName = uploadCell($row, $studentLastNameIndex);
                            $studentSuffix = uploadCell($row, $studentSuffixIndex);
                            $studentName = trim(implode(' ', array_filter([$studentFirstName, $studentMiddleName, $studentLastName, $studentSuffix], static fn ($part): bool => $part !== '')));
                        }
                        $studentEmail = strtolower(uploadCell($row, $studentEmailIndex));
                        $programCode = strtoupper(uploadCell($row, $programCodeIndex));
                        $subjectCode = strtoupper(uploadCell($row, $subjectCodeIndex));
                        $subjectName = uploadCell($row, $subjectNameIndex);
                        $subjectUnitRaw = uploadCell($row, $subjectUnitIndex);
                        $sectionName = uploadCell($row, $sectionNameIndex);
                        $schedId = uploadCell($row, $schedIdIndex);
                        $scheduleText = uploadCell($row, $scheduleTextIndex);
                        if ($scheduleText === '') {
                            $scheduleDay = uploadCell($row, $scheduleDayIndex);
                            $scheduleTime = uploadCell($row, $scheduleTimeIndex);
                            $scheduleText = trim($scheduleDay . ($scheduleDay !== '' && $scheduleTime !== '' ? ' ' : '') . $scheduleTime);
                        }
                        if ($scheduleText === '') {
                            $schoolYear = uploadCell($row, $schoolYearIndex);
                            $semester = uploadCell($row, $semesterIndex);
                            $scheduleText = trim(($schoolYear !== '' ? 'SY ' . $schoolYear : '') . ($semester !== '' ? ($schoolYear !== '' ? ' | ' : '') . 'Sem ' . $semester : ''));
                        }

                        $professorRaw = uploadCell($row, $professorEmployeeIdIndex);
                        $professorEmployeeId = authNormalizeEmployeeId($professorRaw);

                        try {
                            if (!authIsValidStudentId($studentId)) {
                                throw new RuntimeException('Invalid student_id format.');
                            }
                            if ($studentName === '') {
                                throw new RuntimeException('Student full name is required.');
                            }
                            if ($programCode === '') {
                                throw new RuntimeException('program_code is required.');
                            }
                            if ($subjectCode === '') {
                                throw new RuntimeException('Code (subject code) is required.');
                            }
                            if ($subjectName === '') {
                                throw new RuntimeException('Subject is required.');
                            }
                            if ($subjectUnitRaw === '') {
                                throw new RuntimeException('Unit is required.');
                            }
                            if (!is_numeric($subjectUnitRaw)) {
                                throw new RuntimeException('Unit must be a valid number.');
                            }
                            $subjectUnit = round((float) $subjectUnitRaw, 1);
                            if ($subjectUnit <= 0) {
                                throw new RuntimeException('Unit must be greater than 0.');
                            }
                            if ($sectionName === '') {
                                throw new RuntimeException('Section is required.');
                            }
                            $programId = uploadResolveProgramId($pdo, $programCode);
                            if ($programId <= 0) {
                                throw new RuntimeException('program_code not found: ' . $programCode . ' (add this department in Department Management or use mapped codes like CCS/COE/COA/COBA)');
                            }

                            $professor = uploadResolveProfessorFromLookup($professorLookup, $professorRaw, $professorEmployeeId);

                            if (!$professor) {
                                throw new RuntimeException('Professor not found for identifier: ' . $professorRaw . '. Check FACULTY name spelling/format or Employee ID.');
                            }
                            if ((int) ($professor['is_active'] ?? 0) !== 1) {
                                throw new RuntimeException('Professor account is inactive: ' . $professorEmployeeId);
                            }

                            $pdo->beginTransaction();

                            $professorUserId = (int) ($professor['id'] ?? 0);
                            $professorName = (string) ($professor['full_name'] ?? '');
                            $professorProgramId = (int) ($professor['program_id'] ?? 0);
                            $teacherId = uploadEnsureTeacherForProfessorUser($professorUserId, $professorName, $professorProgramId > 0 ? $professorProgramId : null);
                            if ($teacherId <= 0) {
                                throw new RuntimeException('Unable to resolve teacher record for professor.');
                            }

                            $studentByStudentIdStmt->execute(['student_id' => $studentId]);
                            $student = $studentByStudentIdStmt->fetch();
                            $studentUserId = 0;
                            $effectiveEmail = $studentEmail;
                            if ($effectiveEmail === '' || !filter_var($effectiveEmail, FILTER_VALIDATE_EMAIL)) {
                                $effectiveEmail = strtolower(str_replace('-', '', $studentId)) . '@student.grc.local';
                            }

                            if ($student) {
                                if ((string) ($student['role'] ?? '') !== 'student') {
                                    throw new RuntimeException('Existing user for student_id is not student role.');
                                }
                                $studentUserId = (int) ($student['id'] ?? 0);
                                $existingEmail = strtolower((string) ($student['email'] ?? ''));

                                if ($effectiveEmail !== $existingEmail) {
                                    $studentByEmailStmt->execute(['email' => $effectiveEmail]);
                                    $emailOwner = $studentByEmailStmt->fetch();
                                    if ($emailOwner && (int) ($emailOwner['id'] ?? 0) !== $studentUserId) {
                                        $effectiveEmail = strtolower(str_replace('-', '', $studentId)) . '.' . $studentUserId . '@student.grc.local';
                                    }
                                }

                                $updateStudentStmt->execute([
                                    'full_name' => $studentName,
                                    'email' => $effectiveEmail,
                                    'program_id' => $programId,
                                    'id' => $studentUserId,
                                ]);
                                $stats['students_updated']++;
                            } else {
                                $studentByEmailStmt->execute(['email' => $effectiveEmail]);
                                $emailOwner = $studentByEmailStmt->fetch();
                                if ($emailOwner) {
                                    $effectiveEmail = strtolower(str_replace('-', '', $studentId)) . '.' . time() . '@student.grc.local';
                                }

                                $insertStudentStmt->execute([
                                    'full_name' => $studentName,
                                    'email' => $effectiveEmail,
                                    'student_id' => $studentId,
                                    'password_hash' => password_hash(uploadBuildDefaultPassword($studentName, $studentId), PASSWORD_DEFAULT),
                                    'role' => 'student',
                                    'program_id' => $programId,
                                ]);

                                $studentUserId = (int) $pdo->lastInsertId();
                                if ($studentUserId <= 0) {
                                    throw new RuntimeException('Unable to create student account.');
                                }
                                $stats['students_created']++;
                            }

                            $enrollStmt->execute([
                                'student_user_id' => $studentUserId,
                                'teacher_id' => $teacherId,
                                'subject_code' => $subjectCode,
                                'subject_name' => $subjectName !== '' ? $subjectName : null,
                                'subject_unit' => $subjectUnit,
                                'section_name' => $sectionName,
                                'sched_id' => $schedId,
                                'schedule_text' => $scheduleText,
                            ]);
                            $stats['enrollments_mapped']++;
                            $stats['rows_processed']++;

                            $pdo->commit();
                        } catch (Throwable $e) {
                            if ($pdo->inTransaction()) {
                                $pdo->rollBack();
                            }
                            $stats['errors']++;
                            $rowErrors[] = 'Row ' . $lineNo . ': ' . $e->getMessage();
                        }
                    }

                    auditLog('registrar_bulk_upload', 'student_professor_enrollments', null, $stats, (int) ($actor['id'] ?? 0));
                    $summary = $stats;
                }
            }
        }
    }
}

$csrf = securityCsrfToken();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Upload Students & Enrollments - <?php echo htmlspecialchars($pageFileName); ?></title>
    <link rel="stylesheet" href="<?php echo htmlspecialchars(superadminAssetUrl('css/style.css')); ?>">
</head>
<body data-page="upload-students">
    <?php superadminRenderShellStart($actor, 'upload', 'Upload Students & Enrollments', 'Registrar upload: student accounts, enrolled subjects, and assigned professors in ' . $pageFileName . '.'); ?>
        <?php if ($error !== ''): ?><p class="alert"><?php echo htmlspecialchars($error); ?></p><?php endif; ?>

        <section class="admin-panel">
            <h2>Upload File: <?php echo htmlspecialchars($pageFileName); ?></h2>
            <p>Required columns (Registrar format): <strong>STUDENT NO</strong>, <strong>LAST NAME</strong>, <strong>FIRST NAME</strong>, <strong>COURSE</strong>, <strong>UN</strong>, <strong>SECTION</strong>, <strong>SUBJECT</strong>, <strong>SUBJECT COD</strong>, <strong>FACULTY</strong>.</p>
            <p>Optional columns: <strong>MIDDLE NAME</strong>, <strong>SUFF</strong>, <strong>YEAR LEV</strong>, <strong>SY</strong>, <strong>SEM</strong>, <strong>student_email</strong>.</p>
            <p class="admin-actions">
                <a class="logout-link" href="enrollment_management.php">Manual Enrollment Mapping</a>
                <a class="logout-link" href="download_template.php">Download Excel Template</a>
                <a class="logout-link" href="download_template.php?format=csv">Download CSV Template</a>
            </p>

            <form method="post" enctype="multipart/form-data" class="eval-panel" data-confirm="Upload and process this file now?">
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf); ?>">
                <div class="eval-field">
                    <label for="csv_file">CSV or XLSX File</label>
                    <input id="csv_file" name="csv_file" type="file" accept=".csv,text/csv,.xlsx,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet" required>
                </div>
                <button type="submit">Upload and Process</button>
            </form>
        </section>

        <?php if (is_array($summary)): ?>
            <section class="admin-panel">
                <h2>Upload Summary</h2>
                <table class="admin-table">
                    <tbody>
                        <tr><th>Total data rows</th><td><?php echo (int) ($summary['rows_total'] ?? 0); ?></td></tr>
                        <tr><th>Processed rows</th><td><?php echo (int) ($summary['rows_processed'] ?? 0); ?></td></tr>
                        <tr><th>Students created</th><td><?php echo (int) ($summary['students_created'] ?? 0); ?></td></tr>
                        <tr><th>Students updated</th><td><?php echo (int) ($summary['students_updated'] ?? 0); ?></td></tr>
                        <tr><th>Enrollments mapped</th><td><?php echo (int) ($summary['enrollments_mapped'] ?? 0); ?></td></tr>
                        <tr><th>Errors</th><td><?php echo (int) ($summary['errors'] ?? 0); ?></td></tr>
                    </tbody>
                </table>
            </section>
        <?php endif; ?>

        <?php if ($rowErrors !== []): ?>
            <section class="admin-panel">
                <h2>Row Errors</h2>
                <table class="admin-table">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>Error</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($rowErrors as $i => $rowError): ?>
                            <tr>
                                <td><?php echo (int) ($i + 1); ?></td>
                                <td><?php echo htmlspecialchars($rowError); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </section>
        <?php endif; ?>
    <?php superadminRenderShellEnd(); ?>
    <script src="../assets/js/alertify-lite.js"></script>
    <script src="../assets/js/app-notify.js"></script>
</body>
</html>


