<?php

declare(strict_types=1);

require_once __DIR__ . '/../app/core/auth.php';

authLogout();
header('Location: login.php');
exit;
