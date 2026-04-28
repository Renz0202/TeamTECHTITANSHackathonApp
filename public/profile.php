<?php

declare(strict_types=1);

require_once __DIR__ . '/../app/core/auth.php';
require_once __DIR__ . '/../app/core/security.php';
require_once __DIR__ . '/../app/core/database.php';
require_once __DIR__ . '/../app/core/audit.php';
require_once __DIR__ . '/../app/config/config.php';

authRequireLogin();

$actor = authUser();
$userId = (int) ($actor['id'] ?? 0);
$error = '';
$message = '';
$passwordReminder = '';

function profileRoleRequiresProgram(string $role): bool
{
    return !in_array($role, ['hr', 'registrar', 'admin', 'superadmin'], true);
}

function profilePrograms(): array
{
    return db()->query(
        'SELECT id, code, name
         FROM programs
         WHERE is_active = 1
         ORDER BY code ASC'
    )->fetchAll();
}

function profileFetchUser(int $userId): ?array
{
    $stmt = db()->prepare(
        'SELECT u.id, u.full_name, u.email, u.employee_id, u.student_id, u.role, u.program_id, u.must_change_password,
                p.code AS program_code, p.name AS program_name
         FROM users u
         LEFT JOIN programs p ON p.id = u.program_id
         WHERE u.id = :id
         LIMIT 1'
    );
    $stmt->execute(['id' => $userId]);
    $row = $stmt->fetch();
    return is_array($row) ? $row : null;
}

function profileSplitName(string $fullName): array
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

$user = profileFetchUser($userId);
if ($user === null) {
    http_response_code(404);
    echo 'User not found.';
    exit;
}

$mustChangePassword = (int) ($user['must_change_password'] ?? 0) === 1;
if ($mustChangePassword || (int) ($_GET['force_password_change'] ?? 0) === 1) {
    $passwordReminder = 'Password update is recommended for this account. You can continue using your dashboard and other modules anytime.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    securityRequireCsrf($_POST['csrf_token'] ?? null);
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'save_profile') {
        $firstName = trim((string) ($_POST['first_name'] ?? ''));
        $middleName = trim((string) ($_POST['middle_name'] ?? ''));
        $lastName = trim((string) ($_POST['last_name'] ?? ''));
        $email = strtolower(trim((string) ($_POST['email'] ?? '')));
        $programIdInput = (int) ($_POST['program_id'] ?? 0);
        $role = (string) ($user['role'] ?? '');
        $programRequired = profileRoleRequiresProgram($role);
        $programId = $programRequired ? ($programIdInput > 0 ? $programIdInput : null) : null;
        $fullName = trim($firstName . ' ' . ($middleName !== '' ? $middleName . ' ' : '') . $lastName);

        if ($firstName === '' || $lastName === '') {
            $error = 'First name and last name are required.';
        } elseif (mb_strlen($firstName) > 60 || mb_strlen($middleName) > 60 || mb_strlen($lastName) > 60) {
            $error = 'Each name field must be 60 characters or less.';
        } elseif ($fullName === '' || mb_strlen($fullName) > 120) {
            $error = 'Full name must be 120 characters or less.';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 190) {
            $error = 'Please provide a valid email address.';
        } elseif ($programRequired && $programId === null) {
            $error = 'Please select your course/college.';
        } else {
            try {
                db()->prepare(
                    'UPDATE users
                     SET full_name = :full_name,
                         email = :email,
                         program_id = :program_id
                     WHERE id = :id'
                )->execute([
                    'full_name' => $fullName,
                    'email' => $email,
                    'program_id' => $programId,
                    'id' => $userId,
                ]);

                $updated = profileFetchUser($userId);
                if ($updated !== null) {
                    $user = $updated;
                    authStartSession();
                    $_SESSION['user']['full_name'] = (string) ($updated['full_name'] ?? '');
                    $_SESSION['user']['email'] = (string) ($updated['email'] ?? '');
                }

                auditLog('profile_update', 'user', (string) $userId, [
                    'updated_fields' => ['full_name', 'email', 'program_id'],
                ], $userId);
                $message = 'Profile saved successfully.';
            } catch (PDOException $e) {
                if ((int) $e->getCode() === 23000) {
                    $error = 'Email already exists.';
                } else {
                    $error = 'Unable to save profile right now.';
                }
            }
        }
    } elseif ($action === 'change_password') {
        $currentPassword = (string) ($_POST['current_password'] ?? '');
        $newPassword = (string) ($_POST['new_password'] ?? '');
        $confirmPassword = (string) ($_POST['confirm_password'] ?? '');

        if ($currentPassword === '' || $newPassword === '' || $confirmPassword === '') {
            $error = 'Please fill all password fields.';
        } elseif ($newPassword !== $confirmPassword) {
            $error = 'New password and confirmation do not match.';
        } elseif (mb_strlen($newPassword) < 8) {
            $error = 'New password must be at least 8 characters.';
        } else {
            $pwStmt = db()->prepare('SELECT password_hash FROM users WHERE id = :id LIMIT 1');
            $pwStmt->execute(['id' => $userId]);
            $row = $pwStmt->fetch();
            $passwordHash = (string) ($row['password_hash'] ?? '');

            if ($passwordHash === '' || !password_verify($currentPassword, $passwordHash)) {
                $error = 'Current password is incorrect.';
            } else {
                db()->prepare('UPDATE users SET password_hash = :password_hash, must_change_password = 0 WHERE id = :id')
                    ->execute([
                        'password_hash' => password_hash($newPassword, PASSWORD_DEFAULT),
                        'id' => $userId,
                    ]);
                authStartSession();
                $_SESSION['user']['must_change_password'] = 0;
                auditLog('password_change', 'user', (string) $userId, [], $userId);
                $message = 'Password updated successfully.';
                $passwordReminder = '';
            }
        }
    }
}

$programs = profilePrograms();
$role = (string) ($user['role'] ?? '');
$programRequired = profileRoleRequiresProgram($role);
$currentProgramId = (int) ($user['program_id'] ?? 0);
$homePath = authHomePathForRole($role);
$loginId = $role === 'student'
    ? (string) ($user['student_id'] ?? '')
    : (string) ($user['employee_id'] ?? '');
[$firstNamePart, $middleNamePart, $lastNamePart] = profileSplitName((string) ($user['full_name'] ?? ''));
$csrf = securityCsrfToken();
$pageTitle = 'My Profile';
$pageSubtitle = 'Update your account details and password.';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?php echo htmlspecialchars($pageTitle); ?> | <?php echo APP_NAME; ?></title>
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body data-page="profile-page">
    <main class="admin-wrap">
        <div class="page-head">
            <div>
                <h1 class="page-title"><?php echo htmlspecialchars($pageTitle); ?></h1>
                <p class="page-subtitle"><?php echo htmlspecialchars($pageSubtitle); ?></p>
            </div>
            <div class="page-actions">
                <a class="logout-link" href="<?php echo htmlspecialchars($homePath); ?>">Back to Dashboard</a>
                <a class="logout-link" href="logout.php">Logout</a>
            </div>
        </div>

        <?php if ($error !== ''): ?><p class="alert"><?php echo htmlspecialchars($error); ?></p><?php endif; ?>
        <?php if ($passwordReminder !== ''): ?><p class="alert"><?php echo htmlspecialchars($passwordReminder); ?></p><?php endif; ?>
        <?php if ($message !== ''): ?><p class="alert alert-success"><?php echo htmlspecialchars($message); ?></p><?php endif; ?>

        <div class="profile-grid">
            <section class="admin-panel">
                <h2>Profile Information</h2>
                <form method="post" id="profileForm" class="profile-form-grid" data-confirm="Save profile changes now?">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf); ?>">
                    <input type="hidden" name="action" value="save_profile">

                    <label>
                        Role
                        <input type="text" value="<?php echo htmlspecialchars(ucwords(str_replace('_', ' ', $role))); ?>" readonly>
                    </label>

                    <label>
                        Login ID
                        <input type="text" value="<?php echo htmlspecialchars($loginId !== '' ? $loginId : 'Not set'); ?>" readonly>
                    </label>

                    <label>
                        First Name
                        <input id="first_name" type="text" name="first_name" maxlength="60" required value="<?php echo htmlspecialchars($firstNamePart); ?>">
                    </label>

                    <label>
                        Middle Name
                        <input id="middle_name" type="text" name="middle_name" maxlength="60" value="<?php echo htmlspecialchars($middleNamePart); ?>">
                    </label>

                    <label>
                        Last Name
                        <input id="last_name" type="text" name="last_name" maxlength="60" required value="<?php echo htmlspecialchars($lastNamePart); ?>">
                    </label>

                    <label>
                        Email
                        <input id="email" type="email" name="email" maxlength="190" required value="<?php echo htmlspecialchars((string) ($user['email'] ?? '')); ?>">
                    </label>

                    <label class="profile-field-wide">
                        Course / College
                        <?php if ($programRequired): ?>
                            <select id="program_id" name="program_id" required>
                                <option value="">Select Course / College</option>
                                <?php foreach ($programs as $program): ?>
                                    <option value="<?php echo (int) ($program['id'] ?? 0); ?>" <?php echo $currentProgramId === (int) ($program['id'] ?? 0) ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars((string) ($program['code'] ?? '')); ?> - <?php echo htmlspecialchars((string) ($program['name'] ?? '')); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        <?php else: ?>
                            <input id="program_id" type="text" value="Not applicable for your role" readonly>
                        <?php endif; ?>
                    </label>

                    <div class="admin-actions profile-actions">
                        <button class="btn" type="submit">Save Profile</button>
                    </div>
                </form>
            </section>

            <section class="admin-panel">
                <h2>Change Password</h2>
                <form method="post" id="changePasswordForm" class="profile-password-form" data-confirm="Update your password now?">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf); ?>">
                    <input type="hidden" name="action" value="change_password">

                    <label for="current_password">Current Password</label>
                    <div class="profile-password-wrap">
                        <input id="current_password" type="password" name="current_password" autocomplete="current-password">
                        <button type="button" class="password-toggle" data-toggle-password="current_password" aria-label="Show password" title="Show password">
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

                    <label for="new_password">New Password</label>
                    <div class="profile-password-wrap">
                        <input id="new_password" type="password" name="new_password" autocomplete="new-password">
                        <button type="button" class="password-toggle" data-toggle-password="new_password" aria-label="Show password" title="Show password">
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

                    <label for="confirm_password">Confirm New Password</label>
                    <div class="profile-password-wrap">
                        <input id="confirm_password" type="password" name="confirm_password" autocomplete="new-password">
                        <button type="button" class="password-toggle" data-toggle-password="confirm_password" aria-label="Show password" title="Show password">
                            <svg class="icon-eye" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path d="M1 12s4-7 11-7 11 7 11 7-4 7-11 7S1 12 1 12z"></path>
                                <circle cx="12" cy="12" r="3"></circle>
                            </svg>
                            <svg class="icon-eye-off" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path d="M17.94 17.94A10.94 10.94 0 0 1 12 19c-7 0-11-7-11-7a21.77 21.77 0 0 1 5.06-5.94"></path>
                                <path d="M9.9 4.24A10.94 10.94 0 0 1 12 5c7 0 11 7 11 7a21.86 21.77 0 0 1-2.17 3.19"></path>
                                <path d="M1 1l22 22"></path>
                            </svg>
                        </button>
                    </div>

                    <div class="admin-actions profile-actions">
                        <button class="btn btn-warning" type="submit">Update Password</button>
                    </div>
                </form>
            </section>
        </div>
    </main>

    <script>
        (function () {
            var toggles = Array.prototype.slice.call(document.querySelectorAll('.password-toggle'));
            toggles.forEach(function (toggle) {
                toggle.addEventListener('click', function () {
                    var id = String(toggle.getAttribute('data-toggle-password') || '');
                    if (!id) {
                        return;
                    }

                    var input = document.getElementById(id);
                    if (!input) {
                        return;
                    }

                    var reveal = input.type === 'password';
                    input.type = reveal ? 'text' : 'password';
                    toggle.classList.toggle('is-visible', reveal);
                    toggle.setAttribute('aria-label', reveal ? 'Hide password' : 'Show password');
                    toggle.setAttribute('title', reveal ? 'Hide password' : 'Show password');
                });
            });
        })();
    </script>
    <script src="assets/js/alertify-lite.js"></script>
    <script src="assets/js/app-notify.js"></script>
</body>
</html>
