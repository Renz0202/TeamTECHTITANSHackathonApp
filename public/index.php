<?php

declare(strict_types=1);

require_once __DIR__ . '/../app/core/auth.php';

if (authIsLoggedIn()) {
    authRedirectToHome();
}

header('Location: login.php');
exit;
