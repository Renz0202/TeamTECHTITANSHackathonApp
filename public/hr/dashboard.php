<?php

declare(strict_types=1);

require_once __DIR__ . '/../../app/core/auth.php';
require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../superadmin/_shell.php';

authRequireRole(['hr']);
$user = authUser();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>HR Dashboard | <?php echo APP_NAME; ?></title>
    <link rel="stylesheet" href="<?php echo htmlspecialchars(superadminAssetUrl('css/style.css')); ?>">
</head>
<body data-page="hr-dashboard">
    <?php superadminRenderShellStart(
        $user,
        'dashboard',
        'HR Dashboard',
        'The HR workspace now uses the same sidebar design as the superadmin shell with role-based final review links.'
    ); ?>
        <section class="admin-panel">
            <h2>Welcome, <?php echo htmlspecialchars((string) ($user['full_name'] ?? '')); ?></h2>
            <p class="lead">Use this workspace for the final review stage after Dean evaluations are submitted for Program Heads.</p>
            <p>Open the HR Final Review module from the sidebar to save final scores, decisions, and review remarks.</p>
        </section>

        <section class="super-grid">
            <article class="super-card">
                <h3>HR Final Review</h3>
                <strong>Final Decision Stage</strong>
                <p>Review dean averages, save HR remarks, and finalize or flag records for follow-up.</p>
                <p class="admin-actions">
                    <a class="logout-link" href="evaluate.php">Open Final Review</a>
                </p>
            </article>

            <article class="super-card">
                <h3>Account</h3>
                <strong>Profile Access</strong>
                <p>Use the profile page to manage account details while staying inside the same unified shell.</p>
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
