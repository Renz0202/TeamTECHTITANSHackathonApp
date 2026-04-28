<?php

declare(strict_types=1);

require_once __DIR__ . '/../../app/core/auth.php';
require_once __DIR__ . '/../../app/core/security.php';
require_once __DIR__ . '/../../app/core/audit.php';
require_once __DIR__ . '/../../app/core/database.php';
require_once __DIR__ . '/../../app/core/user_admin.php';
require_once __DIR__ . '/_shell.php';

authRequireRole(['superadmin']);
$actor = authUser();
$message = isset($_GET['message']) ? trim((string) $_GET['message']) : '';
$error = '';
$allowedRoles = userAdminAllowedRoles();
$roleLabels = userAdminRoleLabels();
$showAddModal = false;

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
	$action = (string) ($_POST['action'] ?? '');

	if ($action === 'create_user') {
		$showAddModal = true;
		$lastName = trim((string) ($_POST['last_name'] ?? ''));
		$firstName = trim((string) ($_POST['first_name'] ?? ''));
		$middleName = trim((string) ($_POST['middle_name'] ?? ''));
		$fullName = userAdminBuildFullName($firstName, $middleName, $lastName);
		$email = strtolower(trim((string) ($_POST['email'] ?? '')));
		$employeeId = authNormalizeEmployeeId((string) ($_POST['employee_id'] ?? ''));
		$studentId = authNormalizeStudentId((string) ($_POST['student_id'] ?? ''));
		$selectedProgramCode = strtoupper(trim((string) ($_POST['program_code'] ?? '')));
		$selectedRole = (string) ($_POST['role'] ?? 'student');
		$isActive = isset($_POST['is_active']) ? 1 : 0;
		$programId = isset($programOptions[$selectedProgramCode]) ? (int) $programOptions[$selectedProgramCode]['id'] : 0;
		$requiresProgram = userAdminRoleRequiresProgram($selectedRole);

		if ($selectedRole !== 'student' && $studentId === '' && authShouldTreatIdentifierAsStudent($employeeId)) {
			$selectedRole = 'student';
			$studentId = authNormalizeStudentId($employeeId);
			$employeeId = '';
			$requiresProgram = userAdminRoleRequiresProgram($selectedRole);
		}
		if ($selectedRole === 'student' && $studentId === '' && $employeeId !== '' && authShouldTreatIdentifierAsStudent($employeeId)) {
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
		} elseif (mb_strlen($fullName) > 120) {
			$error = 'Combined name must be 120 characters or less.';
		} elseif (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 190) {
			$error = 'Please provide a valid email address.';
		} elseif (!in_array($selectedRole, $allowedRoles, true)) {
			$error = 'Invalid role selected.';
		} elseif ($selectedRole === 'student' && !authIsValidStudentId($studentId)) {
			$error = 'Student ID is required and must follow YYYY-MM-00000 (month 01-12).';
		} elseif ($selectedRole !== 'student' && !authIsValidEmployeeId($employeeId)) {
			$error = 'Employee ID is required and must follow GRC MMYY-XXX (month 01-12).';
		} elseif ($requiresProgram && (int) $programId <= 0) {
			$error = 'Please select a course/college.';
		} elseif ($selectedRole === 'student' && $employeeId !== '') {
			$error = 'Leave Employee ID blank for student accounts.';
		} elseif ($selectedRole !== 'student' && $studentId !== '') {
			$error = 'Leave Student ID blank for non-student accounts.';
		}

		if ($selectedRole === 'student') {
			$employeeId = '';
		} else {
			$studentId = '';
		}

		if ($error === '') {
			$defaultPassword = userAdminBuildDefaultPassword($lastName, $selectedRole, $employeeId, $studentId);
			$sql = 'INSERT INTO users (full_name, email, employee_id, student_id, password_hash, role, program_id, is_active, must_change_password)
					VALUES (:full_name, :email, :employee_id, :student_id, :password_hash, :role, :program_id, :is_active, :must_change_password)';

			try {
				db()->prepare($sql)->execute([
					'full_name' => $fullName,
					'email' => $email,
					'employee_id' => $employeeId !== '' ? $employeeId : null,
					'student_id' => $studentId !== '' ? $studentId : null,
					'password_hash' => password_hash($defaultPassword, PASSWORD_DEFAULT),
					'role' => $selectedRole,
					'program_id' => $programId,
					'is_active' => $isActive,
					'must_change_password' => 1,
				]);

				$newUserId = (int) db()->lastInsertId();
				if (in_array($selectedRole, ['professor', 'program_head'], true)) {
					userAdminEnsureTeacherRecordForEvaluatedRole($newUserId, $fullName, $programId, $selectedRole, $isActive === 1);
				}

				auditLog('user_create', 'user', (string) $newUserId, [
					'email' => $email,
					'role' => $selectedRole,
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

	if ($action !== 'create_user') {
		$targetUserId = (int) ($_POST['user_id'] ?? 0);
		if ($targetUserId <= 0) {
			$error = 'Invalid user selected.';
		} elseif ($action === 'toggle_active') {
			$check = db()->prepare('SELECT role, is_active FROM users WHERE id = :id LIMIT 1');
			$check->execute(['id' => $targetUserId]);
			$target = $check->fetch();
			if (!$target) {
				$error = 'User not found.';
			} else {
				$targetIsActive = (int) ($target['is_active'] ?? 0) === 1;

				if ($targetUserId === (int) ($actor['id'] ?? 0) && $targetIsActive) {
					$error = 'You cannot deactivate your own account.';
				} elseif (($target['role'] ?? '') === 'superadmin' && $targetIsActive) {
					$countRow = db()->query("SELECT COUNT(*) AS c FROM users WHERE role = 'superadmin' AND is_active = 1")->fetch();
					if ((int) ($countRow['c'] ?? 0) <= 1) {
						$error = 'Cannot deactivate the last active superadmin.';
					}
				}
			}

			if ($error === '') {
				db()->prepare('UPDATE users SET is_active = CASE WHEN is_active = 1 THEN 0 ELSE 1 END, failed_login_attempts = 0, locked_until = NULL WHERE id = :id')
					->execute(['id' => $targetUserId]);
				auditLog('user_toggle_active', 'user', (string) $targetUserId, [], (int) ($actor['id'] ?? 0));
				$message = 'User active status updated.';
			}
		}
	}
}

$users = db()->query('SELECT id, full_name, email, employee_id, student_id, role, is_active, created_at FROM users ORDER BY created_at DESC')->fetchAll();
$csrf = securityCsrfToken();
?>
<!DOCTYPE html>
<html lang="en">
<head>
	<meta charset="UTF-8">
	<meta name="viewport" content="width=device-width, initial-scale=1.0">
	<title>User Management | SuperAdmin</title>
	<link rel="stylesheet" href="<?php echo htmlspecialchars(superadminAssetUrl('css/style.css')); ?>">
</head>
<body data-page="manage-users">
	<?php superadminRenderShellStart($actor, 'user_management', 'User Management', 'Manage account access and activation status.'); ?>
		<section class="admin-panel">
			<div class="top">
			<div>
				<h1>User Management</h1>
				<p class="subtitle">Manage account access and activation status.</p>
			</div>
			<div class="top-actions">
				<button id="openAddUserModal" type="button">Add User</button>
			</div>
		</div>

		<?php if ($message !== ''): ?><div class="msg good"><?php echo htmlspecialchars($message); ?></div><?php endif; ?>
		<?php if ($error !== ''): ?><div class="msg bad"><?php echo htmlspecialchars($error); ?></div><?php endif; ?>
		<input id="userSearch" class="search-input" type="search" placeholder="Search name, email, login ID, role">

		<div class="table-wrap">
			<table class="users-table">
				<thead>
					<tr>
						<th>User</th>
						<th>Role</th>
						<th>Active</th>
						<th>Actions</th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ($users as $u): ?>
						<?php
							$rowIsActive = (int) ($u['is_active'] ?? 0) === 1;
							$canEditDelete = $rowIsActive;
						?>
						<tr>
							<td>
								<strong><?php echo htmlspecialchars((string) $u['full_name']); ?></strong><br>
								<?php echo htmlspecialchars((string) $u['email']); ?><br>
								<small>
									Login ID:
									<?php echo htmlspecialchars((string) (($u['role'] === 'student' ? $u['student_id'] : $u['employee_id']) ?? 'Not set')); ?>
								</small>
							</td>
							<td><?php echo htmlspecialchars((string) ($roleLabels[(string) $u['role']] ?? ucwords(str_replace('_', ' ', (string) $u['role'])))); ?></td>
							<td>
								<span class="badge <?php echo $rowIsActive ? 'active-yes' : 'active-no'; ?>">
									<?php echo $rowIsActive ? 'Active' : 'Inactive'; ?>
								</span>
							</td>
							<td class="actions-cell">
								<form method="post" class="inline">
									<input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf); ?>">
									<input type="hidden" name="user_id" value="<?php echo (int) $u['id']; ?>">
									<input type="hidden" name="action" value="toggle_active">
									<button type="submit" class="action-btn <?php echo $rowIsActive ? 'is-deactivate' : 'is-activate'; ?>"><?php echo $rowIsActive ? 'Deactivate' : 'Activate'; ?></button>
								</form>

								<?php if ($canEditDelete): ?>
									<a class="action-link" href="update_user.php?id=<?php echo (int) $u['id']; ?>">Edit</a>
									<a class="action-link js-delete-link" href="delete_user.php?id=<?php echo (int) $u['id']; ?>">Delete</a>
								<?php else: ?>
									<span class="action-link disabled-link">Edit</span>
									<span class="action-link disabled-link">Delete</span>
								<?php endif; ?>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
		</section>
	<?php superadminRenderShellEnd(); ?>

	<div id="addUserModal" class="modal-backdrop <?php echo $showAddModal ? 'show' : ''; ?>" aria-hidden="true">
		<div class="modal-card" role="dialog" aria-modal="true" aria-label="Add New User">
			<div class="modal-head">
				<h2>Add New User</h2>
				<button id="closeAddUserModal" class="modal-close" type="button" aria-label="Close">x</button>
			</div>
			<div class="modal-body">
				<div id="clientError" class="msg bad is-hidden"></div>
				<form id="addUserForm" method="post" class="modal-grid">
					<input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf); ?>">
					<input type="hidden" name="action" value="create_user">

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
						<input type="checkbox" name="is_active" <?php echo $isActive === 1 ? 'checked' : ''; ?>>
						Active account
					</label>

					<div class="full">
						<small>Program Head, Dean, HR, Registrar, Admin, and Superadmin are employee accounts and must use Employee ID.</small><br>
						<small>HR, Registrar, Admin, and Superadmin have no course/college assignment.</small><br>
						<small>Automatic default password format: LastName-StudentID/EmployeeID</small>
						<p id="defaultPasswordHint"><strong>Default Password:</strong> (auto-generated after you complete Last Name and ID)</p>
					</div>

					<div class="actions full">
						<button type="submit">Add User</button>
					</div>
				</form>
			</div>
		</div>
	</div>
	<script src="../assets/js/manage_users.js"></script>
    <script src="../assets/js/alertify-lite.js"></script>
    <script src="../assets/js/app-notify.js"></script>
</body>
</html>
