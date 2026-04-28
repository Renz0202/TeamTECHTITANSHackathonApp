<?php

declare(strict_types=1);

require_once __DIR__ . '/../../app/core/auth.php';
require_once __DIR__ . '/../../app/core/security.php';
require_once __DIR__ . '/../../app/core/audit.php';
require_once __DIR__ . '/../../app/core/database.php';

authRequireRole(['superadmin']);

$actor = authUser();
$error = '';
$userId = (int) ($_GET['id'] ?? $_POST['id'] ?? 0);

if ($userId <= 0) {
	http_response_code(400);
	echo 'Invalid user selected.';
	exit;
}

$stmt = db()->prepare('SELECT id, full_name, email, role, is_active FROM users WHERE id = :id LIMIT 1');
$stmt->execute(['id' => $userId]);
$target = $stmt->fetch();

if (!$target) {
	http_response_code(404);
	echo 'User not found.';
	exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
	securityRequireCsrf($_POST['csrf_token'] ?? null);

	if ($userId === (int) ($actor['id'] ?? 0)) {
		$error = 'You cannot delete your own account.';
	} elseif ($target['role'] === 'superadmin' && (int) $target['is_active'] === 1) {
		$countRow = db()->query("SELECT COUNT(*) AS c FROM users WHERE role = 'superadmin' AND is_active = 1")->fetch();
		if ((int) ($countRow['c'] ?? 0) <= 1) {
			$error = 'Cannot delete the last active superadmin.';
		}
	}

	if ($error === '') {
		db()->prepare('DELETE FROM users WHERE id = :id')->execute(['id' => $userId]);
		auditLog('user_delete', 'user', (string) $userId, ['email' => (string) $target['email']], (int) ($actor['id'] ?? 0));
		header('Location: manage_users.php?message=' . urlencode('User account deleted successfully.'));
		exit;
	}
}

$csrf = securityCsrfToken();
?>
<!DOCTYPE html>
<html lang="en">
<head>
	<meta charset="UTF-8">
	<meta name="viewport" content="width=device-width, initial-scale=1.0">
	<title>Delete User | SuperAdmin</title>
	<link rel="stylesheet" href="../assets/css/style.css">
</head>
<body data-page="delete-user">
	<main class="wrap">
		<h1>Delete User Account</h1>
		<a class="logout-link" href="manage_users.php">Back to Manage Users</a>

		<?php if ($error !== ''): ?><div class="msg bad"><?php echo htmlspecialchars($error); ?></div><?php endif; ?>

		<section class="card">
			<div class="msg warn">
				You are about to delete this account:<br>
				<strong><?php echo htmlspecialchars((string) $target['full_name']); ?></strong> (<?php echo htmlspecialchars((string) $target['email']); ?>)
			</div>

			<form id="deleteUserForm" method="post" class="actions">
				<input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf); ?>">
				<input type="hidden" name="id" value="<?php echo (int) $target['id']; ?>">
				<button type="submit">Delete User</button>
				<a class="cancel" href="manage_users.php">Cancel</a>
			</form>
		</section>
	</main>
	<script src="../assets/js/manage_users.js"></script>
    <script src="../assets/js/alertify-lite.js"></script>
    <script src="../assets/js/app-notify.js"></script>
</body>
</html>


