<?php

declare(strict_types=1);

require_once __DIR__ . '/../../app/core/auth.php';
require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../superadmin/_shell.php';

authRequireRole(['dean']);
$user = authUser();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dean Dashboard | <?php echo APP_NAME; ?></title>
    <link rel="stylesheet" href="<?php echo htmlspecialchars(superadminAssetUrl('css/style.css')); ?>">
</head>
<body data-page="dean-dashboard">
    <?php superadminRenderShellStart(
        $user,
        'dashboard',
        'Dean Dashboard',
        'The dean workspace now follows the same sidebar system as the admin shell while keeping role-limited navigation.'
    ); ?>
        <section class="admin-panel">
            <h2>Welcome, <?php echo htmlspecialchars((string) ($user['full_name'] ?? '')); ?></h2>
            <p class="lead">Submit attendance, commitment, and quality evaluations for Program Heads under your scope.</p>
            <p>Use the sidebar to access your evaluation form in the same unified layout used across the platform.</p>
        </section>

        <section class="super-grid">
            <article class="super-card">
                <h3>Program Head Evaluation</h3>
                <strong>Dean Scope</strong>
                <p>Evaluate only the Program Heads assigned to your scope using the configured dean criteria.</p>
                <p class="admin-actions">
                    <a class="logout-link" href="evaluate.php">Open Evaluation</a>
                </p>
            </article>

            <article class="super-card">
                <h3>Account</h3>
                <strong>Profile Access</strong>
                <p>Review your profile and manage your account details from the top bar profile link.</p>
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
