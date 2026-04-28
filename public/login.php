<?php

declare(strict_types=1);

require_once __DIR__ . '/../app/core/auth.php';
require_once __DIR__ . '/../app/config/config.php';

if (authIsLoggedIn()) {
    authRedirectToHome();
}

$error = '';
$message = trim((string) ($_GET['message'] ?? ''));
$loginId = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $loginId = trim((string) ($_POST['login_id'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');

    if ($loginId === '' || $password === '') {
        $error = 'Please enter both Login ID and password.';
    } elseif (!authIsValidEmployeeId($loginId) && !authShouldTreatIdentifierAsStudent($loginId) && !filter_var($loginId, FILTER_VALIDATE_EMAIL)) {
        $error = 'Invalid Login ID format. Use Employee ID: GRC MMYY-XXX or Student ID: YYYY-MM-00000.';
    } elseif (!authAttemptLogin($loginId, $password)) {
        $error = 'Invalid Login ID or password.';
    } else {
        authRedirectToHome();
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login | <?php echo APP_NAME; ?></title>
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body data-page="login">
    <main class="auth-layout">
        <section class="auth-card">
            <div class="login-header">
                <div class="brand-lockup">
                    <img class="brand-logo" src="assets/img/grclogo.png" alt="Global Reciprocal Colleges logo">
                </div>
                <p class="chip">GRC Evaluation Platform</p>
                <h1>Sign in</h1>
                <p class="lead">Access your Global Reciprocal Colleges Evaluation account.</p>
                <p class="auth-credit" aria-label="System credit">TECH TITANS 2026</p>
            </div>

            <?php if ($error !== ''): ?>
                <div class="alert"><?php echo htmlspecialchars($error); ?></div>
            <?php endif; ?>
            <?php if ($message !== ''): ?>
                <div class="alert alert-success"><?php echo htmlspecialchars($message); ?></div>
            <?php endif; ?>

            <div id="clientError" class="alert is-hidden"></div>

            <form id="loginForm" method="POST" class="auth-form">
                <label for="login_id">Login ID</label>
                <input id="login_id" type="text" name="login_id" value="<?php echo htmlspecialchars($loginId); ?>" placeholder="GRC 0326-001 or 2026-03-00001" required>
                <small>Employee ID: GRC MMYY-XXX | Student ID: YYYY-MM-00000 (email is also supported)</small>

                <label for="password">Password</label>
                <div class="password-field login-password-wrap">
                    <input id="password" type="password" name="password" placeholder="Enter your password" required>
                    <button type="button" class="password-toggle" data-toggle-password="password" aria-label="Show password" title="Show password">
                        <svg class="icon-eye" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M1 12s4-7 11-7 11 7 11 7-4 7-11 7S1 12 1 12z"></path>
                            <circle cx="12" cy="12" r="3"></circle>
                        </svg>
                        <svg class="icon-eye-off" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M17.94 17.94A10.94 10.94 0 0 1 12 19c-7 0-11-7-11-7a21.77 21.77 0 0 1 5.06-5.94"></path>
                            <path d="M9.9 4.24A10.94 10.94 0 0 1 12 5c7 0 11 7 11 7a21.86 21.86 0 0 1-2.17 3.19"></path>
                            <path d="M1 1l22 22"></path>
                        </svg>
                    </button>
                </div>
                <div class="forgot-wrap">
                    <a class="forgot-link" href="forgot_password.php">Forgot Password?</a>
                </div>

                <button type="submit">Login</button>
            </form>
        </section>
    </main>
    <script src="assets/js/login.js"></script>
    <script src="assets/js/alertify-lite.js"></script>
    <script src="assets/js/app-notify.js"></script>
</body>
</html>

