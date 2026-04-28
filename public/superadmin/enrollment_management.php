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
$message = trim((string) ($_GET['message'] ?? ''));
$error = '';
$pageFileName = 'enrollment_management.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    securityRequireCsrf($_POST['csrf_token'] ?? null);
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'add_mapping') {
        $studentUserId = (int) ($_POST['student_user_id'] ?? 0);
        $teacherId = (int) ($_POST['teacher_id'] ?? 0);
        $subjectCode = strtoupper(trim((string) ($_POST['subject_code'] ?? '')));
        $subjectName = trim((string) ($_POST['subject_name'] ?? ''));
        $subjectUnitRaw = trim((string) ($_POST['subject_unit'] ?? ''));
        $sectionName = trim((string) ($_POST['section_name'] ?? ''));
        $schedId = trim((string) ($_POST['sched_id'] ?? ''));
        $scheduleText = trim((string) ($_POST['schedule_text'] ?? ''));

        if ($studentUserId <= 0 || $teacherId <= 0) {
            $error = 'Please select both student and professor.';
        } elseif ($subjectUnitRaw !== '' && !is_numeric($subjectUnitRaw)) {
            $error = 'Unit must be a valid number.';
        } else {
            $subjectUnit = $subjectUnitRaw !== '' ? round((float) $subjectUnitRaw, 1) : null;
            $checkStudent = db()->prepare("SELECT id FROM users WHERE id = :id AND role = 'student' LIMIT 1");
            $checkStudent->execute(['id' => $studentUserId]);
            $checkProfessor = db()->prepare("SELECT id FROM teachers WHERE id = :id AND evaluation_subject_role = 'professor' LIMIT 1");
            $checkProfessor->execute(['id' => $teacherId]);

            if (!$checkStudent->fetch() || !$checkProfessor->fetch()) {
                $error = 'Invalid student or professor selected.';
            } else {
                $stmt = db()->prepare(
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
                $stmt->execute([
                    'student_user_id' => $studentUserId,
                    'teacher_id' => $teacherId,
                    'subject_code' => $subjectCode,
                    'subject_name' => $subjectName !== '' ? $subjectName : null,
                    'subject_unit' => $subjectUnit,
                    'section_name' => $sectionName !== '' ? $sectionName : null,
                    'sched_id' => $schedId,
                    'schedule_text' => $scheduleText !== '' ? $scheduleText : null,
                ]);

                auditLog('student_enrollment_upsert', 'student_professor_enrollments', (string) $studentUserId, [
                    'student_user_id' => $studentUserId,
                    'teacher_id' => $teacherId,
                    'subject_code' => $subjectCode,
                    'sched_id' => $schedId,
                ], (int) ($actor['id'] ?? 0));

                header('Location: enrollment_management.php?message=' . urlencode('Enrollment mapping saved.'));
                exit;
            }
        }
    } elseif ($action === 'deactivate_mapping') {
        $mappingId = (int) ($_POST['mapping_id'] ?? 0);
        if ($mappingId > 0) {
            db()->prepare('UPDATE student_professor_enrollments SET is_active = 0 WHERE id = :id')->execute(['id' => $mappingId]);
            auditLog('student_enrollment_deactivate', 'student_professor_enrollments', (string) $mappingId, [], (int) ($actor['id'] ?? 0));
            header('Location: enrollment_management.php?message=' . urlencode('Enrollment mapping deactivated.'));
            exit;
        }
    }
}

ensureEvaluationSubjectsFromUsers();

$students = db()->query(
    "SELECT u.id, u.full_name, u.student_id, p.name AS program_name
     FROM users u
     LEFT JOIN programs p ON p.id = u.program_id
     WHERE u.role = 'student' AND u.is_active = 1
     ORDER BY u.full_name ASC"
)->fetchAll();

$professors = db()->query(
    "SELECT t.id, t.full_name, p.name AS program_name
     FROM teachers t
     LEFT JOIN programs p ON p.id = t.program_id
     WHERE t.is_active = 1
       AND t.evaluation_subject_role = 'professor'
     ORDER BY t.full_name ASC"
)->fetchAll();

$mappings = db()->query(
    "SELECT
        e.id,
        e.student_user_id,
        e.teacher_id,
        e.subject_code,
        e.subject_name,
        e.subject_unit,
        e.section_name,
        e.sched_id,
        e.schedule_text,
        e.is_active,
        s.full_name AS student_name,
        s.student_id,
        t.full_name AS professor_name,
        p.name AS program_name
     FROM student_professor_enrollments e
     INNER JOIN users s ON s.id = e.student_user_id
     INNER JOIN teachers t ON t.id = e.teacher_id
     LEFT JOIN programs p ON p.id = t.program_id
     ORDER BY e.id DESC
     LIMIT 500"
)->fetchAll();

$csrf = securityCsrfToken();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Enrollment Mapping | Registrar - <?php echo htmlspecialchars($pageFileName); ?></title>
    <link rel="stylesheet" href="<?php echo htmlspecialchars(superadminAssetUrl('css/style.css')); ?>">
</head>
<body data-page="enrollment-mapping">
    <?php superadminRenderShellStart($actor, 'enrollment', 'Student-Professor Enrollment Mapping', 'Map students to enrolled professors for scoped student evaluations in ' . $pageFileName . '.'); ?>
        <?php if ($message !== ''): ?><p class="alert alert-success"><?php echo htmlspecialchars($message); ?></p><?php endif; ?>
        <?php if ($error !== ''): ?><p class="alert"><?php echo htmlspecialchars($error); ?></p><?php endif; ?>

        <section class="admin-panel">
            <div class="mapping-section-head">
                <h2>Add or Update Enrollment: <?php echo htmlspecialchars($pageFileName); ?></h2>
                <p class="admin-actions">
                    <a class="logout-link" href="#manual-enrollment-form">Add Manual Enrollment</a>
                    <a class="button-link ghost" href="#mapped-enrollments">View Mapped Records</a>
                </p>
            </div>
            <p>Use this form in <?php echo htmlspecialchars($pageFileName); ?> to manually add a student-professor enrollment when the CSV upload is not enough or when you need to correct a single record.</p>

            <form id="manual-enrollment-form" method="post" class="eval-panel" data-confirm="Save this enrollment mapping now?">
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf); ?>">
                <input type="hidden" name="action" value="add_mapping">

                <div class="eval-field">
                    <label for="student_user_id">Student</label>
                    <select id="student_user_id" name="student_user_id" required>
                        <option value="">Select Student</option>
                        <?php foreach ($students as $student): ?>
                            <option value="<?php echo (int) $student['id']; ?>">
                                <?php echo htmlspecialchars((string) $student['full_name']); ?>
                                (<?php echo htmlspecialchars((string) ($student['student_id'] ?? 'No ID')); ?> | <?php echo htmlspecialchars((string) ($student['program_name'] ?? 'N/A')); ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="eval-field">
                    <label for="teacher_id">Professor</label>
                    <select id="teacher_id" name="teacher_id" required>
                        <option value="">Select Professor</option>
                        <?php foreach ($professors as $professor): ?>
                            <option value="<?php echo (int) $professor['id']; ?>">
                                <?php echo htmlspecialchars((string) $professor['full_name']); ?>
                                (<?php echo htmlspecialchars((string) ($professor['program_name'] ?? 'N/A')); ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="eval-field">
                    <label for="subject_code">Code (Subject Code)</label>
                    <input id="subject_code" type="text" name="subject_code" maxlength="40" placeholder="e.g., CS101">
                </div>

                <div class="eval-field">
                    <label for="subject_name">Subject</label>
                    <input id="subject_name" type="text" name="subject_name" maxlength="120" placeholder="e.g., Introduction to Programming">
                </div>

                <div class="eval-field">
                    <label for="subject_unit">Unit</label>
                    <input id="subject_unit" type="number" step="0.1" min="0" name="subject_unit" placeholder="e.g., 3">
                </div>

                <div class="eval-field">
                    <label for="section_name">Section (III-Block/Irregular)</label>
                    <input id="section_name" type="text" name="section_name" maxlength="80" placeholder="e.g., III-Block">
                </div>

                <div class="eval-field">
                    <label for="sched_id">SchedID (00000)</label>
                    <input id="sched_id" type="text" name="sched_id" maxlength="20" placeholder="e.g., 00001">
                </div>

                <div class="eval-field">
                    <label for="schedule_text">Schedule</label>
                    <input id="schedule_text" type="text" name="schedule_text" maxlength="160" placeholder="e.g., Mon/Wed 08:00-09:30">
                </div>

                <div class="mapping-form-actions">
                    <button type="submit">Add Enrollment Mapping</button>
                    <a class="button-link ghost" href="enrollment_management.php">Clear Form</a>
                </div>
            </form>
        </section>

        <section id="mapped-enrollments" class="admin-panel">
            <h2>Mapped Enrollments: <?php echo htmlspecialchars($pageFileName); ?></h2>
            <table class="admin-table">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Student</th>
                        <th>Professor</th>
                        <th>Subject Details</th>
                        <th>Status</th>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($mappings === []): ?>
                        <tr><td colspan="6">No enrollment mappings yet.</td></tr>
                    <?php else: ?>
                        <?php foreach ($mappings as $mapping): ?>
                            <tr>
                                <td><?php echo (int) $mapping['id']; ?></td>
                                <td>
                                    <?php echo htmlspecialchars((string) ($mapping['student_name'] ?? '')); ?><br>
                                    <small><?php echo htmlspecialchars((string) (($mapping['student_id'] ?? '') !== '' ? $mapping['student_id'] : 'No student ID')); ?></small>
                                </td>
                                <td>
                                    <?php echo htmlspecialchars((string) ($mapping['professor_name'] ?? '')); ?><br>
                                    <small><?php echo htmlspecialchars((string) ($mapping['program_name'] ?? 'N/A')); ?></small>
                                </td>
                                <td>
                                    <?php echo htmlspecialchars((string) ($mapping['subject_code'] ?? '')); ?>
                                    <?php if ((string) ($mapping['subject_name'] ?? '') !== ''): ?> - <?php echo htmlspecialchars((string) $mapping['subject_name']); ?><?php endif; ?>
                                    <?php if ((string) ($mapping['subject_unit'] ?? '') !== ''): ?><br><small>Unit: <?php echo htmlspecialchars((string) $mapping['subject_unit']); ?></small><?php endif; ?>
                                    <?php if ((string) ($mapping['section_name'] ?? '') !== ''): ?><br><small>Section: <?php echo htmlspecialchars((string) $mapping['section_name']); ?></small><?php endif; ?>
                                    <?php if ((string) ($mapping['sched_id'] ?? '') !== ''): ?><br><small>SchedID: <?php echo htmlspecialchars((string) $mapping['sched_id']); ?></small><?php endif; ?>
                                    <?php if ((string) ($mapping['schedule_text'] ?? '') !== ''): ?><br><small>Schedule: <?php echo htmlspecialchars((string) $mapping['schedule_text']); ?></small><?php endif; ?>
                                </td>
                                <td><?php echo (int) ($mapping['is_active'] ?? 0) === 1 ? 'Active' : 'Inactive'; ?></td>
                                <td>
                                    <?php if ((int) ($mapping['is_active'] ?? 0) === 1): ?>
                                        <form method="post" class="inline" data-confirm="Deactivate this enrollment mapping now?">
                                            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf); ?>">
                                            <input type="hidden" name="action" value="deactivate_mapping">
                                            <input type="hidden" name="mapping_id" value="<?php echo (int) $mapping['id']; ?>">
                                            <button type="submit" class="action-btn is-deactivate">Deactivate</button>
                                        </form>
                                    <?php else: ?>
                                        Inactive
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </section>
    <?php superadminRenderShellEnd(); ?>
    <script src="../assets/js/alertify-lite.js"></script>
    <script src="../assets/js/app-notify.js"></script>
</body>
</html>

