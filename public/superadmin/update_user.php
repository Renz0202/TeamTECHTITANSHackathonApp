<?php

declare(strict_types=1);

require_once __DIR__ . '/../../app/core/auth.php';
require_once __DIR__ . '/../../app/core/security.php';
require_once __DIR__ . '/../../app/core/audit.php';
require_once __DIR__ . '/../../app/core/database.php';
require_once __DIR__ . '/../../app/core/user_admin.php';

authRequireRole(['superadmin']);

$actor = authUser();
$error = '';
$allowedRoles = userAdminAllowedRoles();
$roleLabels = userAdminRoleLabels();
$userId = (int) ($_GET['id'] ?? $_POST['id'] ?? 0);
$programOptions = userAdminEnsureCoursePrograms();

if ($userId <= 0) {
    http_response_code(400);
    echo 'Invalid user selected.';
    exit;
}

$stmt = db()->prepare('SELECT id, full_name, email, employee_id, student_id, role, program_id, is_active FROM users WHERE id = :id LIMIT 1');
$stmt->execute(['id' => $userId]);
$target = $stmt->fetch();

if (!$target) {
    http_response_code(404);
    echo 'User not found.';
    exit;
}

[$firstName, $middleName, $lastName] = userAdminSplitFullName((string) ($target['full_name'] ?? ''));
$email = strtolower(trim((string) ($target['email'] ?? '')));
$employeeId = (string) ($target['employee_id'] ?? '');
$studentId = (string) ($target['student_id'] ?? '');
$selectedRole = (string) ($target['role'] ?? 'student');
$selectedProgramCode = '';
$isActive = (int) ($target['is_active'] ?? 0);

$currentProgramId = (int) ($target['program_id'] ?? 0);
foreach ($programOptions as $programCode => $programData) {
    if ((int) $programData['id'] === $currentProgramId) {
        $selectedProgramCode = $programCode;
        break;
    }
}
if (!userAdminRoleRequiresProgram($selectedRole)) {
    $selectedProgramCode = '';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    securityRequireCsrf($_POST['csrf_token'] ?? null);

    $lastName = trim((string) ($_POST['last_name'] ?? ''));
    $firstName = trim((string) ($_POST['first_name'] ?? ''));
    $middleName = trim((string) ($_POST['middle_name'] ?? ''));
    $fullName = userAdminBuildFullName($firstName, $middleName, $lastName);
    $email = strtolower(trim((string) ($_POST['email'] ?? '')));
    $employeeId = authNormalizeEmployeeId((string) ($_POST['employee_id'] ?? ''));
    $studentId = authNormalizeStudentId((string) ($_POST['student_id'] ?? ''));
    $selectedProgramCode = strtoupper(trim((string) ($_POST['program_code'] ?? '')));
    $role = (string) ($_POST['role'] ?? 'student');
    $selectedRole = $role;
    $password = (string) ($_POST['password'] ?? '');
    $isActive = isset($_POST['is_active']) ? 1 : 0;
    $programId = isset($programOptions[$selectedProgramCode]) ? (int) $programOptions[$selectedProgramCode]['id'] : 0;
    $requiresProgram = userAdminRoleRequiresProgram($role);

    if ($role !== 'student' && $studentId === '' && authShouldTreatIdentifierAsStudent($employeeId)) {
        $role = 'student';
        $selectedRole = 'student';
        $studentId = authNormalizeStudentId($employeeId);
        $employeeId = '';
        $requiresProgram = userAdminRoleRequiresProgram($role);
    }
    if ($role === 'student' && $studentId === '' && $employeeId !== '' && authShouldTreatIdentifierAsStudent($employeeId)) {
        $studentId = authNormalizeStudentId($employeeId);
        $employeeId = '';
    }

    if (!$requiresProgram) {
        $selectedProgramCode = '';
        $programId = null;
    }

    if ($lastName === '' || $firstName === '') {
        $error = 'Last name and first name are required.';
    } elseif (mb_strlen($firstName) > 60 || mb_strlen($middleName) > 60 || mb_strlen($lastName) > 60) {
        $error = 'Each name field must be 60 characters or less.';
    } elseif ($fullName === '' || mb_strlen($fullName) > 120) {
        $error = 'Combined name must be 120 characters or less.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 190) {
        $error = 'Please provide a valid email address.';
    } elseif (!in_array($role, $allowedRoles, true)) {
        $error = 'Invalid role selected.';
    } elseif ($role === 'student' && !authIsValidStudentId($studentId)) {
        $error = 'Student ID is required and must follow YYYY-MM-00000 (month 01-12).';
    } elseif ($role !== 'student' && !authIsValidEmployeeId($employeeId)) {
        $error = 'Employee ID is required and must follow GRC MMYY-XXX (month 01-12).';
    } elseif ($requiresProgram && (int) $programId <= 0) {
        $error = 'Please select a course/college.';
    } elseif ($role === 'student' && $employeeId !== '') {
        $error = 'Leave Employee ID blank for student accounts.';
    } elseif ($role !== 'student' && $studentId !== '') {
        $error = 'Leave Student ID blank for non-student accounts.';
    } elseif ($userId === (int) ($actor['id'] ?? 0) && $role !== 'superadmin') {
        $error = 'You cannot remove your own superadmin role.';
    }

    if ($role === 'student') {
        $employeeId = '';
    } else {
        $studentId = '';
    }

    if ($error === '') {
        $checkStmt = db()->prepare('SELECT role, is_active FROM users WHERE id = :id LIMIT 1');
        $checkStmt->execute(['id' => $userId]);
        $currentRow = $checkStmt->fetch();

        if ($currentRow && $currentRow['role'] === 'superadmin' && ($role !== 'superadmin' || $isActive === 0)) {
            $countRow = db()->query("SELECT COUNT(*) AS c FROM users WHERE role = 'superadmin' AND is_active = 1")->fetch();
            if ((int) ($countRow['c'] ?? 0) <= 1) {
                $error = 'Cannot demote or deactivate the last active superadmin.';
            }
        }
    }

    if ($error === '') {
        try {
            if ($password !== '') {
                $sql = 'UPDATE users
                        SET full_name = :full_name,
                            email = :email,
                            employee_id = :employee_id,
                            student_id = :student_id,
                            role = :role,
                            program_id = :program_id,
                            is_active = :is_active,
                            password_hash = :password_hash,
                            must_change_password = 1
                        WHERE id = :id';
                db()->prepare($sql)->execute([
                    'full_name' => $fullName,
                    'email' => $email,
                    'employee_id' => $employeeId !== '' ? $employeeId : null,
                    'student_id' => $studentId !== '' ? $studentId : null,
                    'role' => $role,
                    'program_id' => $programId,
                    'is_active' => $isActive,
                    'password_hash' => password_hash($password, PASSWORD_DEFAULT),
                    'id' => $userId,
                ]);
            } else {
                $sql = 'UPDATE users
                        SET full_name = :full_name,
                            email = :email,
                            employee_id = :employee_id,
                            student_id = :student_id,
                            role = :role,
                            program_id = :program_id,
                            is_active = :is_active
                        WHERE id = :id';
                db()->prepare($sql)->execute([
                    'full_name' => $fullName,
                    'email' => $email,
                    'employee_id' => $employeeId !== '' ? $employeeId : null,
                    'student_id' => $studentId !== '' ? $studentId : null,
                    'role' => $role,
                    'program_id' => $programId,
                    'is_active' => $isActive,
                    'id' => $userId,
                ]);
            }

            if (in_array($role, ['professor', 'program_head'], true)) {
                userAdminEnsureTeacherRecordForEvaluatedRole($userId, $fullName, $programId, $role, $isActive === 1);
                if ($role === 'professor') {
                    $programHeadCode = 'PH-' . str_pad((string) $userId, 5, '0', STR_PAD_LEFT);
                    db()->prepare('UPDATE teachers SET is_active = 0 WHERE teacher_code = :teacher_code')->execute(['teacher_code' => $programHeadCode]);
                } else {
                    $profCode = 'PROF-' . str_pad((string) $userId, 5, '0', STR_PAD_LEFT);
                    db()->prepare('UPDATE teachers SET is_active = 0 WHERE teacher_code = :teacher_code')->execute(['teacher_code' => $profCode]);
                }
            } else {
                userAdminDeactivateTeacherRecordsForUser($userId);
            }

            auditLog('user_update', 'user', (string) $userId, [
                'email' => $email,
                'role' => $role,
                'employee_id' => $employeeId,
                'student_id' => $studentId,
                'program_code' => $selectedProgramCode !== '' ? $selectedProgramCode : null,
            ], (int) ($actor['id'] ?? 0));
            header('Location: manage_users.php?message=' . urlencode('User account updated successfully.'));
            exit;
        } catch (PDOException $e) {
            if ((int) $e->getCode() === 23000) {
                $error = 'Email or Login ID already exists.';
            } else {
                $error = 'Unable to update user account right now.';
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
    <title>Edit User | SuperAdmin</title>
    <link rel="stylesheet" href="../assets/css/style.css">
</head>
<body data-page="update-user">
    <main class="wrap">
        <h1>Edit User Account</h1>
        <a class="logout-link" href="manage_users.php">Back to Manage Users</a>

        <?php if ($error !== ''): ?><div class="msg bad"><?php echo htmlspecialchars($error); ?></div><?php endif; ?>
        <div id="clientError" class="msg bad is-hidden"></div>

        <section class="card">
            <div class="card-head">
                <h2>Edit User Details</h2>
            </div>
            <div class="card-body">
                <form id="updateUserForm" method="post" class="grid">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf); ?>">
                    <input type="hidden" name="id" value="<?php echo (int) $target['id']; ?>">

                    <label class="employee-id-field">
                        Employee ID
                        <input type="text" name="employee_id" maxlength="20" placeholder="GRC 0326-001" value="<?php echo htmlspecialchars($employeeId); ?>">
                    </label>

                    <label class="student-id-field">
                        Student ID
                        <input type="text" name="student_id" maxlength="20" placeholder="2026-03-00001" value="<?php echo htmlspecialchars($studentId); ?>">
                    </label>

                    <label>
                        Email
                        <input type="email" name="email" maxlength="190" required value="<?php echo htmlspecialchars($email); ?>">
                    </label>

                    <label>
                        First Name
                        <input type="text" name="first_name" maxlength="60" required value="<?php echo htmlspecialchars($firstName); ?>">
                    </label>

                    <label>
                        Middle Name
                        <input type="text" name="middle_name" maxlength="60" value="<?php echo htmlspecialchars($middleName); ?>">
                    </label>

                    <label>
                        Last Name
                        <input type="text" name="last_name" maxlength="60" required value="<?php echo htmlspecialchars($lastName); ?>">
                    </label>

                    <label>
                        Role
                        <select name="role" required>
                            <?php foreach ($allowedRoles as $role): ?>
                                <option value="<?php echo htmlspecialchars($role); ?>" <?php echo $selectedRole === $role ? 'selected' : ''; ?>><?php echo htmlspecialchars($roleLabels[$role] ?? $role); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>

                    <label class="program-field">
                        Course / College
                        <select name="program_code">
                            <option value="">Select Course / College</option>
                            <?php foreach ($programOptions as $programCode => $programData): ?>
                                <option value="<?php echo htmlspecialchars($programCode); ?>" <?php echo $selectedProgramCode === $programCode ? 'selected' : ''; ?>><?php echo htmlspecialchars($programCode . ' - ' . (string) $programData['name']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>

                    <label class="full">
                        New Password (optional)
                        <div class="password-field">
                            <input id="update_password" type="password" name="password" minlength="8" placeholder="Leave blank to keep current password">
                            <button type="button" class="password-toggle" data-toggle-password="update_password" aria-label="Show password" title="Show password">
                                <svg class="icon-eye" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                    <path d="M1 12s4-7 11-7 11 7 11 7-4 7-11 7S1 12 1 12z"></path>
                                    <circle cx="12" cy="12" r="3"></circle>
                                </svg>
                                <svg class="icon-eye-off" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                    <path d="M17.94 17.94A10.94 10.94 0 0 1 12 19c-7 0-11-7-11-7a21.77 21.77 0 0 1 5.06-5.94"></path>
                                    <path d="M9.9 4.24A10.94 10.94 0 0 1 12 5c7 0 11 7 11 7a21.86 21.86 0 0 1-2.17 3.19"></path>
                                    <path d="M1 1l22 22"></path>
                                </svg>
                            </button>
                        </div>
                        <small>Set a new password only if you want this user to reset their credentials on next login.</small>
                    </label>

                    <label class="inline-check full">
                        <input type="checkbox" name="is_active" <?php echo $isActive === 1 ? 'checked' : ''; ?>>
                        Active account
                    </label>

                    <div class="actions full">
                        <button type="submit">Save Changes</button>
                    </div>
                </form>
            </div>
        </section>
    </main>
    <script src="../assets/js/manage_users.js"></script>
    <script src="../assets/js/alertify-lite.js"></script>
    <script src="../assets/js/app-notify.js"></script>
</body>
</html>
