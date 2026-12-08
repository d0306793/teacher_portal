<?php

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/config/database.php';

$email = strtolower(trim((string)getenv('INITIAL_ADMIN_EMAIL')));
$fullName = trim((string)getenv('INITIAL_ADMIN_NAME'));
$password = (string)getenv('INITIAL_ADMIN_PASSWORD');

if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $fullName === '' || strlen($fullName) > 100) {
    fwrite(STDERR, "Set valid INITIAL_ADMIN_EMAIL and INITIAL_ADMIN_NAME environment variables.\n");
    exit(1);
}
if (strlen($password) < 12) {
    fwrite(STDERR, "Set INITIAL_ADMIN_PASSWORD to a password with at least 12 characters.\n");
    exit(1);
}

try {
    $conn = getDatabaseConnection();
    $stmt = mysqli_prepare($conn, 'SELECT user_id FROM users WHERE email = ? LIMIT 1');
    mysqli_stmt_bind_param($stmt, 's', $email);
    mysqli_stmt_execute($stmt);
    $existingUser = mysqli_stmt_get_result($stmt)->fetch_assoc();
    mysqli_stmt_close($stmt);

    if ($existingUser) {
        fwrite(STDERR, "An account with this email already exists; no account was changed.\n");
        exit(1);
    }

    $passwordHash = password_hash($password, PASSWORD_DEFAULT);
    $stmt = mysqli_prepare(
        $conn,
        "INSERT INTO users
            (username, email, password_hash, full_name, role, account_status, is_active)
         VALUES (?, ?, ?, ?, 'Administrator', 'Approved', 1)"
    );
    mysqli_stmt_bind_param($stmt, 'ssss', $email, $email, $passwordHash, $fullName);
    mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);
    mysqli_close($conn);

    fwrite(STDOUT, "Initial administrator account created. Remove the temporary environment variables now.\n");
} catch (Throwable $error) {
    error_log($error->getMessage());
    fwrite(STDERR, "Administrator creation failed. Check the database configuration and schema.\n");
    exit(1);
} finally {
    putenv('INITIAL_ADMIN_PASSWORD');
}