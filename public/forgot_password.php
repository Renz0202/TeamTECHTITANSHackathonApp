<?php

declare(strict_types=1);

require_once __DIR__ . '/../app/core/auth.php';
require_once __DIR__ . '/../app/core/security.php';
require_once __DIR__ . '/../app/core/password_reset.php';
require_once __DIR__ . '/../app/config/config.php';

$message = '';
$error = '';
$loginId = '';
$verificationCode = '';
$showVerifyCodeStep = false;
$showPasswordStep = false;

if (authIsLoggedIn()) {
    authRedirectToHome();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    securityRequireCsrf($_POST['csrf_token'] ?? null);
    $action = (string) ($_POST['action'] ?? '');
    $loginId = trim((string) ($_POST['login_id'] ?? ''));
    $flowState = (string) ($_POST['flow_state'] ?? 'identify');
    $showVerifyCodeStep = in_array($flowState, ['verify_code', 'set_password'], true);
    $showPasswordStep = $flowState === 'set_password';

    if ($action === 'send_code') {
        $result = passwordResetIssueCode($loginId);
        if (($result['ok'] ?? false) === true) {
            $message = (string) ($result['message'] ?? 'Verification code sent.');
            $showVerifyCodeStep = true;
            $showPasswordStep = false;
        } else {
            $error = (string) ($result['message'] ?? 'Unable to send verification code.');
        }
    } elseif ($action === 'verify_code') {
        $showVerifyCodeStep = true;
        $verificationCode = preg_replace('/\D+/', '', (string) ($_POST['verification_code'] ?? ''));

        if ($loginId === '' || $verificationCode === '') {
            $error = 'Fill in Login ID and verification code.';
        } else {
            $result = passwordResetVerifyCode($loginId, $verificationCode);
            if (($result['ok'] ?? false) === true) {
                $message = (string) ($result['message'] ?? 'Verification code confirmed.');
                $showPasswordStep = true;
            } else {
                $error = (string) ($result['message'] ?? 'Invalid verification code.');
            }
        }
    } elseif ($action === 'reset_password') {
        $showVerifyCodeStep = true;
        $showPasswordStep = true;
        $newPassword = (string) ($_POST['new_password'] ?? '');
        $confirmPassword = (string) ($_POST['confirm_password'] ?? '');

        if ($loginId === '' || $newPassword === '' || $confirmPassword === '') {
            $error = 'Fill in Login ID and both password fields.';
        } elseif ($newPassword !== $confirmPassword) {
            $error = 'New password and confirmation do not match.';
        } else {
            $result = passwordResetCompleteVerified($loginId, $newPassword);
            if (($result['ok'] ?? false) === true) {
                header('Location: login.php?message=' . urlencode((string) ($result['message'] ?? 'Password reset successful.')));
                exit;
            }
            $error = (string) ($result['message'] ?? 'Unable to reset password right now.');
        }
    } else {
        $error = 'Invalid password reset action.';
    }
}

$csrf = securityCsrfToken();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Forgot Password | <?php echo APP_NAME; ?></title>
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body data-page="login">
    <main class="auth-layout">
        <section class="auth-card">
            <div class="brand-lockup">
                <img class="brand-logo" src="assets/img/grclogo.png" alt="Global Reciprocal Colleges logo">
            </div>
            <p class="chip">Password Recovery</p>
            <h1>Forgot Password</h1>
            <p class="lead">Enter your email or Login ID to receive a verification code, then set a new password.</p>
            <p class="auth-credit" aria-label="System credit">TECH TITANS 2026</p>

            <?php if ($error !== ''): ?>
                <div class="alert"><?php echo htmlspecialchars($error); ?></div>
            <?php endif; ?>

            <?php if ($message !== ''): ?>
                <div class="alert alert-success"><?php echo htmlspecialchars($message); ?></div>
            <?php endif; ?>

            <form method="post" class="auth-form">
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf); ?>">
                <input type="hidden" name="flow_state" value="<?php echo $showPasswordStep ? 'set_password' : ($showVerifyCodeStep ? 'verify_code' : 'identify'); ?>">

                <label for="login_id">Email or Login ID</label>
                <input id="login_id" type="text" name="login_id" value="<?php echo htmlspecialchars($loginId); ?>" placeholder="GRC 0326-001 or 2026-03-00001" required>
                <small>Use your Employee ID, Student ID, or account email.</small>

                <button type="submit" name="action" value="send_code">Send Verification Code</button>

                <?php if ($showVerifyCodeStep && !$showPasswordStep): ?>
                <label for="verification_code">Verification Code</label>
                <input id="verification_code" type="text" name="verification_code" value="<?php echo htmlspecialchars($verificationCode); ?>" inputmode="numeric" pattern="\d{6}" maxlength="6" placeholder="6-digit code" required>

                <button type="submit" name="action" value="verify_code">Verify Code</button>
                <?php endif; ?>

                <?php if ($showPasswordStep): ?>
                <label for="new_password">New Password</label>
                <div class="password-field login-password-wrap">
                    <input id="new_password" type="password" name="new_password" minlength="8" placeholder="Enter new password" required>
                    <button type="button" class="password-toggle" data-toggle-password="new_password" aria-label="Show password" title="Show password">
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

                <label for="confirm_password">Confirm New Password</label>
                <div class="password-field login-password-wrap">
                    <input id="confirm_password" type="password" name="confirm_password" minlength="8" placeholder="Confirm new password" required>
                    <button type="button" class="password-toggle" data-toggle-password="confirm_password" aria-label="Show password" title="Show password">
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

                <button type="submit" name="action" value="reset_password">Reset Password</button>
                <?php endif; ?>

                <a class="logout-link" href="login.php">Back to Login</a>
            </form>
        </section>
    </main>
    <script>
        (function () {
            var toggles = Array.prototype.slice.call(document.querySelectorAll('.password-toggle[data-toggle-password]'));
            toggles.forEach(function (toggle) {
                toggle.addEventListener('click', function () {
                    var id = String(toggle.getAttribute('data-toggle-password') || '');
                    if (!id) {
                        return;
                    }

                    var input = document.getElementById(id);
                    if (!input) {
                        return;
                    }

                    var reveal = input.type === 'password';
                    input.type = reveal ? 'text' : 'password';
                    toggle.classList.toggle('is-visible', reveal);
                    toggle.setAttribute('aria-label', reveal ? 'Hide password' : 'Show password');
                    toggle.setAttribute('title', reveal ? 'Hide password' : 'Show password');
                });
            });
        })();
    </script>
    <script src="assets/js/alertify-lite.js"></script>
    <script src="assets/js/app-notify.js"></script>
</body>
</html>

