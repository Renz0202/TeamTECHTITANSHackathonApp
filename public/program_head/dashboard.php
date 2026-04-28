<?php

declare(strict_types=1);

require_once __DIR__ . '/../../app/core/auth.php';
require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../superadmin/_shell.php';

authRequireRole(['program_head']);
$user = authUser();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Program Head Dashboard | <?php echo APP_NAME; ?></title>
    <link rel="stylesheet" href="<?php echo htmlspecialchars(superadminAssetUrl('css/style.css')); ?>">
</head>
<body data-page="program-head-dashboard">
    <?php superadminRenderShellStart(
        $user,
        'dashboard',
        'Program Head Dashboard',
        'The sidebar design now matches the shared admin shell while keeping your role-based evaluation scope.'
    ); ?>
        <section class="admin-panel">
            <h2>Welcome, <?php echo htmlspecialchars((string) ($user['full_name'] ?? '')); ?></h2>
            <p class="lead">Submit curriculum, assessment, and mentoring evaluations for professors under your assigned program.</p>
            <p>Use the sidebar to switch between your dashboard and the professor evaluation form.</p>
        </section>

        <section class="super-grid">
            <article class="super-card">
                <h3>Professor Evaluation</h3>
                <strong>Program Scope</strong>
                <p>Evaluate only the professors assigned under your program using the configured role criteria.</p>
                <p class="admin-actions">
                    <a class="logout-link" href="evaluate.php">Open Evaluation</a>
                </p>
            </article>

            <article class="super-card">
                <h3>Account</h3>
                <strong>Profile Access</strong>
                <p>Review your account details and keep your login credentials updated from your profile page.</p>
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
