<?php

function sendPasswordResetEmail($recipientEmail, $recipientName, $resetUrl, $mailConfig)
{
    if (($mailConfig['provider'] ?? '') !== 'resend'
        || empty($mailConfig['api_key'])
        || empty($mailConfig['from_email'])
        || empty($mailConfig['reset_url'])) {
        throw new RuntimeException('Password reset email is not configured.', 503);
    }

    $safeName = htmlspecialchars($recipientName, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $safeUrl = htmlspecialchars($resetUrl, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $payload = [
        'from' => ($mailConfig['from_name'] ?? 'Teacher Portal') . ' <' . $mailConfig['from_email'] . '>',
        'to' => [$recipientEmail],
        'subject' => 'Reset your Teacher Portal password',
        'html' => '<p>Hello ' . $safeName . ',</p><p>Use the link below to choose a new password. It expires in one hour and can only be used once.</p><p><a href="' . $safeUrl . '">Reset your password</a></p><p>If you did not request this, you can ignore this email.</p>',
        'text' => "Hello {$recipientName},\n\nReset your Teacher Portal password using this one-time link (expires in one hour):\n{$resetUrl}\n\nIf you did not request this, ignore this email."
    ];

    $curl = curl_init('https://api.resend.com/emails');
    curl_setopt_array($curl, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode($payload, JSON_THROW_ON_ERROR),
        CURLOPT_HTTPHEADER => [
            'Authorization: Bearer ' . $mailConfig['api_key'],
            'Content-Type: application/json'
        ],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT => 15
    ]);
    $response = curl_exec($curl);
    $status = (int)curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
    $curlError = curl_error($curl);
    curl_close($curl);

    if ($response === false || $status < 200 || $status >= 300) {
        error_log('Password reset email delivery failed. HTTP ' . $status . ($curlError ? ': ' . $curlError : ''));
        return false;
    }

    return true;
}

function isAllowedPasswordResetUrl($resetUrl)
{
    $parts = parse_url($resetUrl);
    if (!is_array($parts) || empty($parts['scheme']) || empty($parts['host'])) {
        return false;
    }
    if (strtolower($parts['scheme']) === 'https') {
        return true;
    }

    return strtolower($parts['scheme']) === 'http'
        && in_array(strtolower($parts['host']), ['localhost', '127.0.0.1', '[::1]', '::1'], true);
}

function requestPasswordReset($conn, $email, $requestIp)
{
    $mailConfigPath = __DIR__ . '/../config/mail.local.php';
    if (!is_file($mailConfigPath)) {
        authFailure('Password recovery is not configured yet. Contact the portal administrator.', 503);
    }
    $mailConfig = require $mailConfigPath;
    if (!is_array($mailConfig)) {
        authFailure('Password recovery is not configured yet. Contact the portal administrator.', 503);
    }
    if (!isAllowedPasswordResetUrl((string)($mailConfig['reset_url'] ?? ''))) {
        authFailure('Password recovery needs an HTTPS reset URL. Only localhost may use HTTP for desktop testing.', 503);
    }

    $genericResponse = ['message' => 'If an active account matches that email, password reset instructions will be sent.'];
    $normalizedEmail = strtolower(trim((string)$email));
    if (!validateEmail($normalizedEmail) || strlen($normalizedEmail) > 100) {
        return $genericResponse;
    }

    $ipHash = hash('sha256', $requestIp !== '' ? $requestIp : 'unknown');
    $ipRequests = dbFetchOne(
        $conn,
        'SELECT COUNT(*) AS request_count FROM password_reset_tokens WHERE request_ip_hash = ? AND created_at >= DATE_SUB(NOW(), INTERVAL 15 MINUTE)',
        's',
        [$ipHash]
    );
    if ((int)($ipRequests['request_count'] ?? 0) >= 10) {
        return $genericResponse;
    }

    $user = dbFetchOne(
        $conn,
        "SELECT user_id, email, full_name
         FROM users
         WHERE email = ? AND is_active = 1 AND account_status = 'Approved'
         LIMIT 1",
        's',
        [$normalizedEmail]
    );
    if (!$user) {
        return $genericResponse;
    }

    $recentRequest = dbFetchOne(
        $conn,
        'SELECT reset_id FROM password_reset_tokens WHERE user_id = ? AND created_at >= DATE_SUB(NOW(), INTERVAL 60 SECOND) LIMIT 1',
        'i',
        [(int)$user['user_id']]
    );
    if ($recentRequest) {
        return $genericResponse;
    }

    $token = bin2hex(random_bytes(32));
    $tokenHash = hash('sha256', $token);
    mysqli_begin_transaction($conn);
    try {
        $invalidate = mysqli_prepare(
            $conn,
            'UPDATE password_reset_tokens SET used_at = NOW() WHERE user_id = ? AND used_at IS NULL'
        );
        mysqli_stmt_bind_param($invalidate, 'i', $user['user_id']);
        mysqli_stmt_execute($invalidate);
        mysqli_stmt_close($invalidate);

        $insert = mysqli_prepare(
            $conn,
            'INSERT INTO password_reset_tokens (user_id, token_hash, request_ip_hash, expires_at)
             VALUES (?, ?, ?, DATE_ADD(NOW(), INTERVAL 1 HOUR))'
        );
        mysqli_stmt_bind_param($insert, 'iss', $user['user_id'], $tokenHash, $ipHash);
        mysqli_stmt_execute($insert);
        mysqli_stmt_close($insert);
        mysqli_commit($conn);
    } catch (Throwable $error) {
        mysqli_rollback($conn);
        throw $error;
    }

    $baseUrl = rtrim((string)$mailConfig['reset_url'], '#?&');
    $resetUrl = $baseUrl . '#token=' . rawurlencode($token);
    sendPasswordResetEmail($user['email'], $user['full_name'], $resetUrl, $mailConfig);

    return $genericResponse;
}

function validatePasswordResetToken($conn, $token)
{
    if (!preg_match('/^[a-f0-9]{64}$/i', $token)) {
        return null;
    }

    return dbFetchOne(
        $conn,
        'SELECT reset_id, user_id FROM password_reset_tokens WHERE token_hash = ? AND used_at IS NULL AND expires_at > NOW() LIMIT 1',
        's',
        [hash('sha256', $token)]
    );
}

function completePasswordReset($conn, $token, $password)
{
    if (!preg_match('/^[a-f0-9]{64}$/i', $token)) {
        authFailure('This reset link is invalid or has expired. Request a new one.', 422);
    }
    if (strlen($password) < 12) {
        authFailure('Choose a password with at least 12 characters.', 422);
    }

    mysqli_begin_transaction($conn);
    try {
        $tokenHash = hash('sha256', $token);
        $stmt = mysqli_prepare(
            $conn,
            'SELECT reset_id, user_id FROM password_reset_tokens
             WHERE token_hash = ? AND used_at IS NULL AND expires_at > NOW()
             LIMIT 1 FOR UPDATE'
        );
        mysqli_stmt_bind_param($stmt, 's', $tokenHash);
        mysqli_stmt_execute($stmt);
        $reset = mysqli_stmt_get_result($stmt)->fetch_assoc();
        mysqli_stmt_close($stmt);

        if (!$reset) {
            authFailure('This reset link is invalid or has expired. Request a new one.', 422);
        }

        $passwordHash = password_hash($password, PASSWORD_DEFAULT);
        $updateUser = mysqli_prepare($conn, 'UPDATE users SET password_hash = ?, updated_at = NOW() WHERE user_id = ?');
        mysqli_stmt_bind_param($updateUser, 'si', $passwordHash, $reset['user_id']);
        mysqli_stmt_execute($updateUser);
        mysqli_stmt_close($updateUser);

        $useToken = mysqli_prepare($conn, 'UPDATE password_reset_tokens SET used_at = NOW() WHERE reset_id = ?');
        mysqli_stmt_bind_param($useToken, 'i', $reset['reset_id']);
        mysqli_stmt_execute($useToken);
        mysqli_stmt_close($useToken);

        $revokeTokens = mysqli_prepare($conn, 'UPDATE auth_tokens SET revoked_at = NOW() WHERE user_id = ? AND revoked_at IS NULL');
        mysqli_stmt_bind_param($revokeTokens, 'i', $reset['user_id']);
        mysqli_stmt_execute($revokeTokens);
        mysqli_stmt_close($revokeTokens);

        $invalidateOtherResets = mysqli_prepare(
            $conn,
            'UPDATE password_reset_tokens SET used_at = NOW() WHERE user_id = ? AND used_at IS NULL'
        );
        mysqli_stmt_bind_param($invalidateOtherResets, 'i', $reset['user_id']);
        mysqli_stmt_execute($invalidateOtherResets);
        mysqli_stmt_close($invalidateOtherResets);

        mysqli_commit($conn);
    } catch (Throwable $error) {
        mysqli_rollback($conn);
        throw $error;
    }
}