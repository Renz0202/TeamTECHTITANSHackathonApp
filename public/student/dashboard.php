<?php

declare(strict_types=1);

require_once __DIR__ . '/../../app/core/auth.php';
require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../superadmin/_shell.php';

authRequireRole(['student']);
$user = authUser();

?>
<!DOCTYPE html>
<html lang="en">
<head>
	<meta charset="UTF-8">
	<meta name="viewport" content="width=device-width, initial-scale=1.0">
	<title>Student Dashboard | <?php echo APP_NAME; ?></title>
	<link rel="stylesheet" href="<?php echo htmlspecialchars(superadminAssetUrl('css/style.css')); ?>">
</head>
<body data-page="student-dashboard">
	<?php superadminRenderShellStart(
        $user,
        'dashboard',
        'Student Dashboard',
        'Use the same unified sidebar layout while keeping access limited to your student tools.'
    ); ?>
		<section class="admin-panel">
			<h2>Welcome, <?php echo htmlspecialchars((string) ($user['full_name'] ?? '')); ?></h2>
			<p class="lead">Your account is routed here automatically based on your role.</p>
			<p>Open the evaluation form from the sidebar when your assigned professor targets are ready.</p>
		</section>

        <section class="super-grid">
            <article class="super-card">
                <h3>Evaluation Form</h3>
                <strong>Rate Assigned Professors</strong>
                <p>Submit your student evaluation for the professors mapped to your enrolled subjects.</p>
                <p class="admin-actions">
                    <a class="logout-link" href="evaluate.php">Open Evaluation</a>
                </p>
            </article>

            <article class="super-card">
                <h3>Account</h3>
                <strong>Profile Access</strong>
                <p>Review your account details and keep your personal information up to date.</p>
                <p class="admin-actions">
                    <a class="logout-link" href="../profile.php">Open Profile</a>
                </p>
            </article>
        </section>
	<?php superadminRenderShellEnd(); ?>
    <script src="../assets/js/alertify-lite.js"></script>
    <script src="../assets/js/app-notify.js"></script>
</body>
</html>
