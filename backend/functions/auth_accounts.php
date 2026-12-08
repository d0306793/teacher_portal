<?php

function authFailure($message, $statusCode)
{
    throw new RuntimeException($message, $statusCode);
}

function authRegisterTeacher($conn, $data)
{
    $fullName = trim((string)($data['name'] ?? ''));
    $email = strtolower(trim((string)($data['email'] ?? '')));
    $phone = trim((string)($data['phone'] ?? ''));
    $password = (string)($data['password'] ?? '');

    if ($fullName === '' || strlen($fullName) > 100) {
        authFailure('Enter a name of 1 to 100 characters.', 422);
    }
    if (!validateEmail($email) || strlen($email) > 100) {
        authFailure('Enter a valid email address.', 422);
    }
    if (strlen($phone) > 20) {
        authFailure('Phone number must be 20 characters or fewer.', 422);
    }
    if (strlen($password) < 8) {
        authFailure('Password must be at least 8 characters.', 422);
    }

    $passwordHash = password_hash($password, PASSWORD_DEFAULT);
    $sql = "INSERT INTO users
        (username, email, password_hash, full_name, role, account_status, phone)
        VALUES (?, ?, ?, ?, 'Teacher', 'Pending', ?)";
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'sssss', $email, $email, $passwordHash, $fullName, $phone);

    try {
        mysqli_stmt_execute($stmt);
    } catch (mysqli_sql_exception $error) {
        mysqli_stmt_close($stmt);
        if ((int)$error->getCode() === 1062) {
            authFailure('An account with this email already exists.', 409);
        }
        throw $error;
    }

    $userId = mysqli_insert_id($conn);
    mysqli_stmt_close($stmt);
    createAuditLog($conn, $userId, 'REGISTER', 'users', (string)$userId, 'Teacher registration submitted.');

    return [
        'user_id' => $userId,
        'email' => $email,
        'full_name' => $fullName,
        'role' => 'Teacher',
        'account_status' => 'Pending'
    ];
}

function authLogin($conn, $data)
{
    $email = strtolower(trim((string)($data['email'] ?? '')));
    $password = (string)($data['password'] ?? '');

    if (!validateEmail($email) || $password === '') {
        authFailure('Enter a valid email address and password.', 422);
    }

    $stmt = mysqli_prepare(
        $conn,
        'SELECT user_id, email, password_hash, full_name, role, account_status, is_active
         FROM users WHERE email = ? LIMIT 1'
    );
    mysqli_stmt_bind_param($stmt, 's', $email);
    mysqli_stmt_execute($stmt);
    $user = mysqli_stmt_get_result($stmt)->fetch_assoc();
    mysqli_stmt_close($stmt);

    if (!$user || !password_verify($password, $user['password_hash'])) {
        authFailure('Email or password is incorrect.', 401);
    }
    if ($user['account_status'] === 'Pending') {
        authFailure('Your account is awaiting administrator approval.', 403);
    }
    if ($user['account_status'] !== 'Approved' || !(bool)$user['is_active']) {
        authFailure('This account is not permitted to sign in.', 403);
    }

    $token = bin2hex(random_bytes(32));
    $tokenHash = hash('sha256', $token);
    $tokenStmt = mysqli_prepare(
        $conn,
        'INSERT INTO auth_tokens (token_hash, user_id, expires_at)
         VALUES (?, ?, DATE_ADD(NOW(), INTERVAL 8 HOUR))'
    );
    mysqli_stmt_bind_param($tokenStmt, 'si', $tokenHash, $user['user_id']);
    mysqli_stmt_execute($tokenStmt);
    mysqli_stmt_close($tokenStmt);

    $updateStmt = mysqli_prepare($conn, 'UPDATE users SET last_login = NOW() WHERE user_id = ?');
    mysqli_stmt_bind_param($updateStmt, 'i', $user['user_id']);
    mysqli_stmt_execute($updateStmt);
    mysqli_stmt_close($updateStmt);
    createAuditLog($conn, (int)$user['user_id'], 'LOGIN', 'users', (string)$user['user_id'], 'Successful login.');

    unset($user['password_hash'], $user['is_active']);
    return ['token' => $token, 'user' => $user];
}

function authRequireUser($conn, $allowedRoles = [])
{
    $headers = function_exists('getallheaders') ? getallheaders() : [];
    $authorization = '';
    foreach ($headers as $name => $value) {
        if (strtolower($name) === 'authorization') {
            $authorization = $value;
            break;
        }
    }
    if ($authorization === '') {
        $authorization = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
    }

    if (!preg_match('/^Bearer\s+([a-f0-9]{64})$/i', trim($authorization), $matches)) {
        authFailure('Authentication required.', 401);
    }

    $tokenHash = hash('sha256', $matches[1]);
    $stmt = mysqli_prepare(
        $conn,
        "SELECT u.user_id, u.email, u.full_name, u.role, u.linked_id, u.account_status, t.token_hash
         FROM auth_tokens t
         INNER JOIN users u ON u.user_id = t.user_id
         WHERE t.token_hash = ? AND t.revoked_at IS NULL AND t.expires_at > NOW()
           AND u.account_status = 'Approved' AND u.is_active = 1
         LIMIT 1"
    );
    mysqli_stmt_bind_param($stmt, 's', $tokenHash);
    mysqli_stmt_execute($stmt);
    $user = mysqli_stmt_get_result($stmt)->fetch_assoc();
    mysqli_stmt_close($stmt);

    if (!$user) {
        authFailure('Session is invalid or expired. Please sign in again.', 401);
    }
    if ($allowedRoles && !in_array($user['role'], $allowedRoles, true)) {
        authFailure('Administrator access is required.', 403);
    }

    return $user;
}

function authListPendingTeachers($conn)
{
    return dbFetchAll(
        $conn,
        "SELECT user_id, email, full_name, phone, created_at
         FROM users WHERE role = 'Teacher' AND account_status = 'Pending'
         ORDER BY created_at ASC"
    );
}

function authReviewTeacher($conn, $admin, $teacherId, $approved, $reason = '')
{
    if (!validatePositiveInteger($teacherId)) {
        authFailure('Invalid teacher account ID.', 422);
    }
    if (!$approved && strlen($reason) > 255) {
        authFailure('Rejection reason must be 255 characters or fewer.', 422);
    }

    $status = $approved ? 'Approved' : 'Rejected';
    $approvedBy = $approved ? (int)$admin['user_id'] : null;
    $rejectionReason = $approved ? null : (trim($reason) ?: 'Registration not approved.');
    $stmt = mysqli_prepare(
        $conn,
        "UPDATE users
         SET account_status = ?, approved_by = ?, approved_at = ?, rejection_reason = ?
         WHERE user_id = ? AND role = 'Teacher' AND account_status = 'Pending'"
    );
    $approvedAt = $approved ? date('Y-m-d H:i:s') : null;
    mysqli_stmt_bind_param($stmt, 'sissi', $status, $approvedBy, $approvedAt, $rejectionReason, $teacherId);
    mysqli_stmt_execute($stmt);
    $changed = mysqli_stmt_affected_rows($stmt);
    mysqli_stmt_close($stmt);

    if ($changed !== 1) {
        authFailure('Pending teacher account was not found.', 404);
    }

    createAuditLog(
        $conn,
        (int)$admin['user_id'],
        $approved ? 'APPROVE' : 'REJECT',
        'users',
        (string)$teacherId,
        $approved ? 'Teacher registration approved.' : $rejectionReason
    );

    return ['user_id' => (int)$teacherId, 'account_status' => $status];
}

function authRevokeSession($conn, $user)
{
    $stmt = mysqli_prepare(
        $conn,
        'UPDATE auth_tokens SET revoked_at = NOW() WHERE token_hash = ? AND revoked_at IS NULL'
    );
    mysqli_stmt_bind_param($stmt, 's', $user['token_hash']);
    mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);
}