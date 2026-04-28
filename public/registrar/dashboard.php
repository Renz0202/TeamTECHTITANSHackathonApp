<?php

declare(strict_types=1);

require_once __DIR__ . '/../../app/core/auth.php';
require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../superadmin/_shell.php';

authRequireRole(['registrar']);
$user = authUser();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Registrar Dashboard | <?php echo APP_NAME; ?></title>
    <link rel="stylesheet" href="<?php echo htmlspecialchars(superadminAssetUrl('css/style.css')); ?>">
</head>
<body data-page="registrar-dashboard">
    <?php superadminRenderShellStart(
        $user,
        'dashboard',
        'Registrar Dashboard',
        'Upload student enrollments, download the CSV template, and manage manual mappings in one unified workspace.'
    ); ?>
        <section class="admin-panel">
            <h2>Welcome, <?php echo htmlspecialchars((string) ($user['full_name'] ?? '')); ?></h2>
            <p class="lead">This registrar workspace now uses the same shell and navigation as the upload students module for a more consistent flow.</p>
            <p>Use the quick actions below to upload enrollment data, grab the latest template, or maintain records manually when a CSV needs adjustment.</p>
        </section>

        <section class="super-grid">
            <article class="super-card">
                <h3>Upload Enrollments</h3>
                <strong>CSV Import</strong>
                <p>Create or update student accounts, map enrolled subjects, and assign professors in one upload.</p>
                <p class="admin-actions">
                    <a class="logout-link" href="upload_students.php">Open Upload Student</a>
                </p>
            </article>

            <article class="super-card">
                <h3>Download Template</h3>
                <strong>Starter CSV</strong>
                <p>Use the standardized registrar template so the required headers and sample values stay aligned.</p>
                <p class="admin-actions">
                    <a class="logout-link" href="download_template.php">Download Template</a>
                </p>
            </article>

            <article class="super-card">
                <h3>Enrollment Management</h3>
                <strong>Manual Mapping</strong>
                <p>Add or deactivate individual student-professor enrollments when a record needs a manual fix.</p>
                <p class="admin-actions">
                    <a class="logout-link" href="enrollment_management.php">Open Management</a>
                </p>
            </article>
        </section>

        <section class="admin-panel">
            <h2>Recommended Flow</h2>
            <ol>
                <li>Download the latest CSV template before preparing a new batch.</li>
                <li>Upload the student enrollment file and review the processing summary for errors.</li>
                <li>Use Enrollment Management for any remaining manual corrections.</li>
            </ol>
        </section>
    <?php superadminRenderShellEnd(); ?>
    <script src="../assets/js/alertify-lite.js"></script>
    <script src="../assets/js/app-notify.js"></script>
</body>
</html>
