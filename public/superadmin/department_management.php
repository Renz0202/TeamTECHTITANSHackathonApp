<?php

declare(strict_types=1);

require_once __DIR__ . '/../../app/core/auth.php';
require_once __DIR__ . '/../../app/core/security.php';
require_once __DIR__ . '/../../app/core/database.php';
require_once __DIR__ . '/_shell.php';

authRequireRole(['superadmin']);
$actor = authUser();
$message = trim((string) ($_GET['message'] ?? ''));
$error = trim((string) ($_GET['error'] ?? ''));

$programs = db()->query(
    'SELECT
        p.id,
        p.code,
        p.name,
        p.is_active,
        p.created_at,
        (SELECT COUNT(*) FROM users u WHERE u.program_id = p.id) AS users_count,
        (SELECT COUNT(*) FROM teachers t WHERE t.program_id = p.id) AS teachers_count
     FROM programs p
     ORDER BY p.code ASC, p.id ASC'
)->fetchAll();
$csrf = securityCsrfToken();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Department Management | SuperAdmin</title>
    <link rel="stylesheet" href="<?php echo htmlspecialchars(superadminAssetUrl('css/style.css')); ?>">
</head>
<body data-page="department-management">
    <?php superadminRenderShellStart($actor, 'department_management', 'Department Management', 'Manage program/college entries used across user and evaluation modules.'); ?>
        <?php if ($message !== ''): ?><p class="alert alert-success"><?php echo htmlspecialchars($message); ?></p><?php endif; ?>
        <?php if ($error !== ''): ?><p class="alert"><?php echo htmlspecialchars($error); ?></p><?php endif; ?>

        <section class="admin-panel">
            <h2>Add Department or Program</h2>
            <form method="post" action="add_department.php" class="eval-panel" data-confirm="Add this department now?">
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf); ?>">
                <div class="eval-field">
                    <label for="code">Code</label>
                    <input id="code" name="code" type="text" maxlength="40" required placeholder="e.g., CCS">
                </div>
                <div class="eval-field">
                    <label for="name">Name</label>
                    <input id="name" name="name" type="text" maxlength="150" required placeholder="e.g., College of Computer Studies">
                </div>
                <button type="submit">Add Department</button>
            </form>
        </section>

        <section class="admin-panel">
            <h2>Department List</h2>
            <table class="admin-table department-table">
                <thead>
                    <tr>
                        <th>Code</th>
                        <th>Name</th>
                        <th>Status</th>
                        <th>Users</th>
                        <th>Teachers</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($programs === []): ?>
                        <tr><td colspan="6">No departments configured yet.</td></tr>
                    <?php else: ?>
                        <?php foreach ($programs as $program): ?>
                            <?php
                                $programId = (int) ($program['id'] ?? 0);
                                $isActive = (int) ($program['is_active'] ?? 0) === 1;
                            ?>
                            <tr>
                                <td><?php echo htmlspecialchars((string) ($program['code'] ?? '')); ?></td>
                                <td><?php echo htmlspecialchars((string) ($program['name'] ?? '')); ?></td>
                                <td><?php echo $isActive ? 'Active' : 'Inactive'; ?></td>
                                <td><?php echo (int) ($program['users_count'] ?? 0); ?></td>
                                <td><?php echo (int) ($program['teachers_count'] ?? 0); ?></td>
                                <td class="actions-cell">
                                    <details class="dept-edit">
                                        <summary>Edit</summary>
                                        <form method="post" action="update_department.php" class="dept-edit-form" data-confirm="Save department details update?">
                                            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf); ?>">
                                            <input type="hidden" name="program_id" value="<?php echo $programId; ?>">
                                            <div class="eval-field">
                                                <label for="code-<?php echo $programId; ?>">Code</label>
                                                <input id="code-<?php echo $programId; ?>" type="text" name="code" maxlength="40" required value="<?php echo htmlspecialchars((string) ($program['code'] ?? '')); ?>">
                                            </div>
                                            <div class="eval-field">
                                                <label for="name-<?php echo $programId; ?>">Name</label>
                                                <input id="name-<?php echo $programId; ?>" type="text" name="name" maxlength="150" required value="<?php echo htmlspecialchars((string) ($program['name'] ?? '')); ?>">
                                            </div>
                                            <button type="submit" class="action-btn">Save</button>
                                        </form>
                                    </details>

                                    <form method="post" action="toggle_department_status.php" class="inline" data-confirm="Update department active status?">
                                        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf); ?>">
                                        <input type="hidden" name="program_id" value="<?php echo $programId; ?>">
                                        <button type="submit" class="action-btn secondary"><?php echo $isActive ? 'Deactivate' : 'Activate'; ?></button>
                                    </form>

                                    <form method="post" action="delete_department.php" class="inline" data-confirm="Delete this department? This cannot be undone.">
                                        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf); ?>">
                                        <input type="hidden" name="program_id" value="<?php echo $programId; ?>">
                                        <button type="submit" class="action-btn warning">Delete</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </section>
    <?php superadminRenderShellEnd(); ?>
    <script src="../assets/js/alertify-lite.js"></script>
    <script src="../assets/js/app-notify.js"></script>
</body>
</html>

