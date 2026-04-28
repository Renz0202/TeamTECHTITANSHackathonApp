<?php

declare(strict_types=1);

require_once __DIR__ . '/../../app/core/auth.php';

authRequireRole(['admin', 'superadmin']);
header('Location: reports.php?message=' . urlencode('Submission module has been moved to Reports.'));
exit;

