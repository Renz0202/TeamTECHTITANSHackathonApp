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

$lastName = '';
$firstName = '';
$middleName = '';
$email = '';
$employeeId = '';
$studentId = '';
$selectedProgramCode = '';
$selectedRole = 'student';
$isActive = 1;
$programOptions = userAdminEnsureCoursePrograms();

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
    }

    if ($role === 'student') {
        $employeeId = '';
    } else {
        $studentId = '';
    }

    if ($error === '') {
        $defaultPassword = userAdminBuildDefaultPassword($lastName, $role, $employeeId, $studentId);

        $sql = 'INSERT INTO users (full_name, email, employee_id, student_id, password_hash, role, program_id, is_active, must_change_password)
                VALUES (:full_name, :email, :employee_id, :student_id, :password_hash, :role, :program_id, :is_active, :must_change_password)';

        try {
            db()->prepare($sql)->execute([
                'full_name' => $fullName,
                'email' => $email,
                'employee_id' => $employeeId !== '' ? $employeeId : null,
                'student_id' => $studentId !== '' ? $studentId : null,
                'password_hash' => password_hash($defaultPassword, PASSWORD_DEFAULT),
                'role' => $role,
                'program_id' => $programId,
                'is_active' => $isActive,
                'must_change_password' => 1,
            ]);

            $newUserId = (int) db()->lastInsertId();
            if (in_array($role, ['professor', 'program_head'], true)) {
                userAdminEnsureTeacherRecordForEvaluatedRole($newUserId, $fullName, $programId, $role, $isActive === 1);
            }
            auditLog('user_create', 'user', (string) $newUserId, [
                'email' => $email,
                'role' => $role,
                'employee_id' => $employeeId,
                'student_id' => $studentId,
                'program_code' => $selectedProgramCode !== '' ? $selectedProgramCode : null,
            ], (int) ($actor['id'] ?? 0));

            header('Location: manage_users.php?message=' . urlencode('User account created. Default password: ' . $defaultPassword));
            exit;
        } catch (PDOException $e) {
            if ((int) $e->getCode() === 23000) {
                $error = 'Email or Login ID already exists.';
            } else {
                $error = 'Unable to create user account right now.';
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
    <title>Add User | SuperAdmin</title>
    <link rel="stylesheet" href="../assets/css/style.css">
</head>
<body data-page="add-user">
    <main class="wrap">
        <h1>Add User Account</h1>
        <a class="logout-link" href="manage_users.php">Back to Manage Users</a>

        <?php if ($error !== ''): ?><div class="msg bad"><?php echo htmlspecialchars($error); ?></div><?php endif; ?>
        <div id="clientError" class="msg bad is-hidden"></div>

        <section class="card">
            <div class="card-head">
                <h2>New User Details</h2>
            </div>
            <div class="card-body">
                <form id="addUserForm" method="post" class="grid">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf); ?>">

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

                    <p id="defaultPasswordHint" class="full"><strong>Default Password:</strong> (auto-generated after you complete Last Name and ID)</p>

                    <label class="inline-check full">
                        <input type="checkbox" name="is_active" <?php echo $isActive === 1 ? 'checked' : ''; ?>>
                        Active account
                    </label>

                    <div class="actions full">
                        <button type="submit">Add User</button>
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
