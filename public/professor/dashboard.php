<?php

declare(strict_types=1);

require_once __DIR__ . '/../../app/core/auth.php';
require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../superadmin/_shell.php';

authRequireRole(['professor']);
$user = authUser();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Professor Dashboard | <?php echo APP_NAME; ?></title>
    <link rel="stylesheet" href="<?php echo htmlspecialchars(superadminAssetUrl('css/style.css')); ?>">
</head>
<body data-page="professor-dashboard">
    <?php superadminRenderShellStart(
        $user,
        'dashboard',
        'Professor Dashboard',
        'The shared sidebar design is now aligned with the admin layout while keeping professor access limited.'
    ); ?>
        <section class="admin-panel">
            <h2>Welcome, <?php echo htmlspecialchars((string) ($user['full_name'] ?? '')); ?></h2>
            <p class="lead">Professors use this account for access and profile visibility.</p>
            <p>Evaluation forms remain available only to the designated evaluator roles, while this dashboard keeps your account tools in the same unified shell.</p>
        </section>

        <section class="super-grid">
            <article class="super-card">
                <h3>Role Access</h3>
                <strong>Professor Account</strong>
                <p>Your results are evaluated by students and academic reviewers based on the configured workflow.</p>
            </article>

            <article class="super-card">
                <h3>Account</h3>
                <strong>Profile Access</strong>
                <p>Open your profile to review account details and update your password when needed.</p>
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
