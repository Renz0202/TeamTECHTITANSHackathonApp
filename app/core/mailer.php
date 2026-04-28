<?php

declare(strict_types=1);

require_once __DIR__ . '/system_settings.php';
require_once __DIR__ . '/../config/config.php';

function mailerDefaultFromEmail(): string
{
    $host = (string) (parse_url(APP_URL, PHP_URL_HOST) ?: 'grceval.local');
    if ($host === '' || strpos($host, '.') === false) {
        $host = 'grceval.local';
    }

    return 'no-reply@' . $host;
}

function mailerNormalizeEmail(string $email): string
{
    return strtolower(trim($email));
}

function mailerSettings(): array
{
    $settings = systemSettingsAll();

    $security = strtolower(trim((string) ($settings['smtp_security'] ?? 'tls')));
    if (!in_array($security, ['none', 'tls', 'ssl'], true)) {
        $security = 'tls';
    }

    $port = (int) ($settings['smtp_port'] ?? 587);
    if ($port < 1 || $port > 65535) {
        $port = $security === 'ssl' ? 465 : 587;
    }

    $host = trim((string) ($settings['smtp_host'] ?? ''));
    $username = trim((string) ($settings['smtp_username'] ?? ''));

    $fromEmail = mailerNormalizeEmail((string) ($settings['smtp_from_email'] ?? ''));
    if ($host !== '' && stripos($host, 'gmail.com') !== false && $username !== '' && filter_var($username, FILTER_VALIDATE_EMAIL)) {
        $fromEmail = mailerNormalizeEmail($username);
    }
    if ($fromEmail === '' || !filter_var($fromEmail, FILTER_VALIDATE_EMAIL)) {
        $fromEmail = mailerDefaultFromEmail();
    }

    $fromName = trim((string) ($settings['smtp_from_name'] ?? APP_NAME));
    if ($fromName === '') {
        $fromName = APP_NAME;
    }

    return [
        'enabled' => ((string) ($settings['smtp_enabled'] ?? '0') === '1'),
        'host' => $host,
        'port' => $port,
        'security' => $security,
        'username' => $username,
        'password' => (string) ($settings['smtp_password'] ?? ''),
        'from_email' => $fromEmail,
        'from_name' => $fromName,
        'timeout' => 20,
    ];
}

function mailerEncodeHeader(string $value): string
{
    if ($value === '') {
        return '';
    }

    if (function_exists('mb_encode_mimeheader')) {
        return mb_encode_mimeheader($value, 'UTF-8', 'B', "\r\n");
    }

    return $value;
}

function mailerFormatAddress(string $email, string $name = ''): string
{
    $email = mailerNormalizeEmail($email);
    if ($name === '') {
        return '<' . $email . '>';
    }

    return '"' . str_replace('"', '\"', mailerEncodeHeader($name)) . '" <' . $email . '>';
}

function mailerSendTextEmail(string $toEmail, string $toName, string $subject, string $body): array
{
    $toEmail = mailerNormalizeEmail($toEmail);
    if (!filter_var($toEmail, FILTER_VALIDATE_EMAIL)) {
        return [
            'ok' => false,
            'error' => 'Recipient email is invalid.',
        ];
    }

    $subject = trim($subject);
    $body = trim($body);
    if ($subject === '' || $body === '') {
        return [
            'ok' => false,
            'error' => 'Email subject and body are required.',
        ];
    }

    $config = mailerSettings();
    if ($config['enabled']) {
        return mailerSendSmtp($config, $toEmail, $toName, $subject, $body);
    }

    return mailerSendPhpMail($config, $toEmail, $toName, $subject, $body);
}

function mailerSendPhpMail(array $config, string $toEmail, string $toName, string $subject, string $body): array
{
    $headers = [
        'MIME-Version: 1.0',
        'Content-Type: text/plain; charset=UTF-8',
        'From: ' . mailerFormatAddress((string) $config['from_email'], (string) $config['from_name']),
        'Reply-To: ' . mailerNormalizeEmail((string) $config['from_email']),
        'X-Mailer: PHP/' . phpversion(),
    ];

    $ok = @mail(
        $toName !== '' ? mailerFormatAddress($toEmail, $toName) : $toEmail,
        mailerEncodeHeader($subject),
        str_replace(["\r\n", "\r"], "\n", $body),
        implode("\r\n", $headers)
    );

    if (!$ok) {
        return [
            'ok' => false,
            'error' => 'PHP mail() failed. Configure SMTP in System Settings.',
            'transport' => 'mail',
        ];
    }

    return [
        'ok' => true,
        'transport' => 'mail',
    ];
}

function mailerSendSmtp(array $config, string $toEmail, string $toName, string $subject, string $body): array
{
    $host = (string) ($config['host'] ?? '');
    $port = (int) ($config['port'] ?? 587);
    $security = (string) ($config['security'] ?? 'tls');
    $username = (string) ($config['username'] ?? '');
    $password = (string) ($config['password'] ?? '');
    $fromEmail = mailerNormalizeEmail((string) ($config['from_email'] ?? mailerDefaultFromEmail()));
    $fromName = trim((string) ($config['from_name'] ?? APP_NAME));
    $timeout = (int) ($config['timeout'] ?? 20);

    if ($password !== '') {
        $password = trim($password);
    }
    if ($password !== '' && stripos($host, 'gmail.com') !== false) {
        $password = preg_replace('/\s+/', '', $password) ?? '';
    }

    if ($host === '') {
        return [
            'ok' => false,
            'error' => 'SMTP host is empty. Configure SMTP in System Settings.',
            'transport' => 'smtp',
        ];
    }

    if (!filter_var($fromEmail, FILTER_VALIDATE_EMAIL)) {
        return [
            'ok' => false,
            'error' => 'SMTP from email is invalid.',
            'transport' => 'smtp',
        ];
    }

    if ($username !== '' && $password === '') {
        return [
            'ok' => false,
            'error' => 'SMTP password is required when username is set.',
            'transport' => 'smtp',
        ];
    }

    $remoteHost = ($security === 'ssl' ? 'ssl://' : 'tcp://') . $host . ':' . $port;
    $socket = @stream_socket_client($remoteHost, $errno, $errstr, $timeout, STREAM_CLIENT_CONNECT);

    if (!is_resource($socket)) {
        return [
            'ok' => false,
            'error' => 'SMTP connect failed (' . $errno . '): ' . trim((string) $errstr),
            'transport' => 'smtp',
        ];
    }

    stream_set_timeout($socket, $timeout);

    $greeting = mailerSmtpRead($socket);
    if (!mailerSmtpResponseCodeIn($greeting, [220])) {
        fclose($socket);
        return [
            'ok' => false,
            'error' => 'SMTP greeting rejected: ' . mailerSmtpCompactResponse($greeting),
            'transport' => 'smtp',
        ];
    }

    $ehloHost = (string) (parse_url(APP_URL, PHP_URL_HOST) ?: 'localhost');
    $result = mailerSmtpCommand($socket, 'EHLO ' . $ehloHost, [250]);
    if (!$result['ok']) {
        fclose($socket);
        return [
            'ok' => false,
            'error' => 'SMTP EHLO failed: ' . mailerSmtpCompactResponse((string) $result['response']),
            'transport' => 'smtp',
        ];
    }

    if ($security === 'tls') {
        $startTls = mailerSmtpCommand($socket, 'STARTTLS', [220]);
        if (!$startTls['ok']) {
            fclose($socket);
            return [
                'ok' => false,
                'error' => 'SMTP STARTTLS failed: ' . mailerSmtpCompactResponse((string) $startTls['response']),
                'transport' => 'smtp',
            ];
        }

        $cryptoEnabled = @stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT);
        if ($cryptoEnabled !== true) {
            fclose($socket);
            return [
                'ok' => false,
                'error' => 'SMTP TLS handshake failed.',
                'transport' => 'smtp',
            ];
        }

        $ehloAfterTls = mailerSmtpCommand($socket, 'EHLO ' . $ehloHost, [250]);
        if (!$ehloAfterTls['ok']) {
            fclose($socket);
            return [
                'ok' => false,
                'error' => 'SMTP EHLO after TLS failed: ' . mailerSmtpCompactResponse((string) $ehloAfterTls['response']),
                'transport' => 'smtp',
            ];
        }
    }

    if ($username !== '') {
        $authStart = mailerSmtpCommand($socket, 'AUTH LOGIN', [334]);
        if (!$authStart['ok']) {
            fclose($socket);
            return [
                'ok' => false,
                'error' => 'SMTP AUTH failed: ' . mailerSmtpCompactResponse((string) $authStart['response']),
                'transport' => 'smtp',
            ];
        }

        $authUser = mailerSmtpCommand($socket, base64_encode($username), [334]);
        if (!$authUser['ok']) {
            fclose($socket);
            return [
                'ok' => false,
                'error' => 'SMTP username rejected: ' . mailerSmtpCompactResponse((string) $authUser['response']),
                'transport' => 'smtp',
            ];
        }

        $authPass = mailerSmtpCommand($socket, base64_encode($password), [235]);
        if (!$authPass['ok']) {
            fclose($socket);
            return [
                'ok' => false,
                'error' => 'SMTP password rejected: ' . mailerSmtpCompactResponse((string) $authPass['response']) . mailerSmtpAuthHint($host, (string) $authPass['response']),
                'transport' => 'smtp',
            ];
        }
    }

    $mailFrom = mailerSmtpCommand($socket, 'MAIL FROM:<' . $fromEmail . '>', [250]);
    if (!$mailFrom['ok']) {
        fclose($socket);
        return [
            'ok' => false,
            'error' => 'SMTP MAIL FROM failed: ' . mailerSmtpCompactResponse((string) $mailFrom['response']),
            'transport' => 'smtp',
        ];
    }

    $rcptTo = mailerSmtpCommand($socket, 'RCPT TO:<' . $toEmail . '>', [250, 251]);
    if (!$rcptTo['ok']) {
        fclose($socket);
        return [
            'ok' => false,
            'error' => 'SMTP RCPT TO failed: ' . mailerSmtpCompactResponse((string) $rcptTo['response']),
            'transport' => 'smtp',
        ];
    }

    $data = mailerSmtpCommand($socket, 'DATA', [354]);
    if (!$data['ok']) {
        fclose($socket);
        return [
            'ok' => false,
            'error' => 'SMTP DATA failed: ' . mailerSmtpCompactResponse((string) $data['response']),
            'transport' => 'smtp',
        ];
    }

    $headers = [
        'Date: ' . date('r'),
        'From: ' . mailerFormatAddress($fromEmail, $fromName),
        'To: ' . ($toName !== '' ? mailerFormatAddress($toEmail, $toName) : '<' . $toEmail . '>'),
        'Subject: ' . mailerEncodeHeader($subject),
        'MIME-Version: 1.0',
        'Content-Type: text/plain; charset=UTF-8',
        'Content-Transfer-Encoding: 8bit',
    ];

    $normalizedBody = str_replace(["\r\n", "\r"], "\n", $body);
    $lines = explode("\n", $normalizedBody);
    $dataLines = [];
    foreach ($lines as $line) {
        if (isset($line[0]) && $line[0] === '.') {
            $line = '.' . $line;
        }
        $dataLines[] = $line;
    }

    $payload = implode("\r\n", $headers) . "\r\n\r\n" . implode("\r\n", $dataLines) . "\r\n.\r\n";
    fwrite($socket, $payload);
    $queued = mailerSmtpRead($socket);

    $quit = mailerSmtpCommand($socket, 'QUIT', [221]);
    unset($quit); // QUIT response is non-critical.
    fclose($socket);

    if (!mailerSmtpResponseCodeIn($queued, [250])) {
        return [
            'ok' => false,
            'error' => 'SMTP message rejected: ' . mailerSmtpCompactResponse($queued),
            'transport' => 'smtp',
        ];
    }

    return [
        'ok' => true,
        'transport' => 'smtp',
    ];
}

function mailerSmtpRead($socket): string
{
    $data = '';
    while (($line = fgets($socket, 515)) !== false) {
        $data .= $line;
        if (strlen($line) < 4) {
            break;
        }
        if ($line[3] === ' ') {
            break;
        }
    }

    return $data;
}

function mailerSmtpCommand($socket, string $command, array $expectedCodes): array
{
    fwrite($socket, $command . "\r\n");
    $response = mailerSmtpRead($socket);

    return [
        'ok' => mailerSmtpResponseCodeIn($response, $expectedCodes),
        'response' => $response,
    ];
}

function mailerSmtpResponseCodeIn(string $response, array $expectedCodes): bool
{
    if ($response === '' || strlen($response) < 3) {
        return false;
    }

    $code = (int) substr($response, 0, 3);
    return in_array($code, $expectedCodes, true);
}

function mailerSmtpCompactResponse(string $response): string
{
    $response = preg_replace('/\s+/', ' ', trim($response));
    if (!is_string($response)) {
        return 'No SMTP response.';
    }
    if ($response === '') {
        return 'No SMTP response.';
    }

    return mb_strlen($response) > 180 ? mb_substr($response, 0, 180) . '...' : $response;
}

function mailerSmtpAuthHint(string $host, string $response): string
{
    $host = strtolower(trim($host));
    $response = strtolower($response);

    if ($host === '' || strpos($host, 'gmail.com') === false) {
        return '';
    }

    if (strpos($response, '535') === false && strpos($response, 'badcredentials') === false) {
        return '';
    }

    return ' Gmail no longer accepts a regular account password for SMTP. Use a Google App Password and make sure 2-Step Verification is enabled on the Gmail account.';
}
