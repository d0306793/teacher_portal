<?php

if (!in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true)) {
    http_response_code(404);
    exit;
}

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: no-referrer');

session_name('teacher_portal_admin_setup');
session_set_cookie_params([
    'httponly' => true,
    'samesite' => 'Strict',
    'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
    'path' => '/teacher_portal/backend/'
]);
session_start();

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/functions/database.php';
require_once __DIR__ . '/functions/audit.php';

if (empty($_SESSION['admin_setup_csrf'])) {
    $_SESSION['admin_setup_csrf'] = bin2hex(random_bytes(32));
}

$errorMessage = '';
$created = false;
$passwordReset = false;
$administratorExists = false;
$lockAcquired = false;
$conn = null;

try {
    $conn = getDatabaseConnection();

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $csrfToken = (string)($_POST['csrf_token'] ?? '');
        if (!hash_equals($_SESSION['admin_setup_csrf'], $csrfToken)) {
            throw new RuntimeException('This setup request expired. Reload the page and try again.');
        }

        mysqli_query($conn, "SELECT GET_LOCK('teacher_portal_first_admin', 5)");
        $lockResult = mysqli_query($conn, "SELECT IS_USED_LOCK('teacher_portal_first_admin') = CONNECTION_ID() AS acquired");
        $lockRow = mysqli_fetch_assoc($lockResult);
        $lockAcquired = (int)($lockRow['acquired'] ?? 0) === 1;
        if (!$lockAcquired) {
            throw new RuntimeException('Another setup request is in progress. Please retry.');
        }

        $mode = (string)($_POST['mode'] ?? '');
        if (!in_array($mode, ['create', 'reset'], true)) {
          throw new RuntimeException('Invalid administrator setup action. Reload the page and try again.');
        }
        $administratorExists = $mode === 'reset';

        $name = trim((string)($_POST['full_name'] ?? ''));
        $email = strtolower(trim((string)($_POST['email'] ?? '')));
        $password = (string)($_POST['password'] ?? '');
        $passwordConfirmation = (string)($_POST['password_confirmation'] ?? '');

        if ($mode === 'create' && ($name === '' || strlen($name) > 100)) {
            throw new RuntimeException('Enter a name between 1 and 100 characters.');
        }
        if ($mode === 'create' && (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 100)) {
            throw new RuntimeException('Enter a valid email address.');
        }
        if (strlen($password) < 12) {
            throw new RuntimeException('Choose a password with at least 12 characters.');
        }
        if (!hash_equals($password, $passwordConfirmation)) {
            throw new RuntimeException('The password confirmation does not match.');
        }

        if ($mode === 'create') {
          $administrator = mysqli_query($conn, "SELECT user_id FROM users WHERE role = 'Administrator' LIMIT 1");
          if (mysqli_num_rows($administrator) > 0) {
            $administratorExists = true;
            throw new RuntimeException('An administrator already exists. Use the local password reset form below.');
          }

          $existingAccount = mysqli_prepare($conn, 'SELECT user_id FROM users WHERE email = ? LIMIT 1');
          mysqli_stmt_bind_param($existingAccount, 's', $email);
          mysqli_stmt_execute($existingAccount);
          $accountExists = mysqli_stmt_get_result($existingAccount)->fetch_assoc();
          mysqli_stmt_close($existingAccount);
          if ($accountExists) {
            throw new RuntimeException('That email is already in use. Choose another address.');
          }

          $passwordHash = password_hash($password, PASSWORD_DEFAULT);
          $insert = mysqli_prepare(
            $conn,
            "INSERT INTO users
              (username, email, password_hash, full_name, role, account_status, is_active)
             VALUES (?, ?, ?, ?, 'Administrator', 'Approved', 1)"
          );
          mysqli_stmt_bind_param($insert, 'ssss', $email, $email, $passwordHash, $name);
          mysqli_stmt_execute($insert);
          mysqli_stmt_close($insert);
          $created = true;
        } else {
          mysqli_begin_transaction($conn);
          try {
          $administrators = mysqli_query(
            $conn,
            "SELECT user_id FROM users
             WHERE role = 'Administrator' AND account_status = 'Approved' AND is_active = 1
             FOR UPDATE"
          );
          if (mysqli_num_rows($administrators) !== 1) {
            mysqli_rollback($conn);
            throw new RuntimeException('This reset requires exactly one active administrator account. No changes were made.');
          }
          $admin = mysqli_fetch_assoc($administrators);
          $adminId = (int)$admin['user_id'];
          $passwordHash = password_hash($password, PASSWORD_DEFAULT);

            $update = mysqli_prepare($conn, 'UPDATE users SET password_hash = ?, updated_at = NOW() WHERE user_id = ?');
            mysqli_stmt_bind_param($update, 'si', $passwordHash, $adminId);
            mysqli_stmt_execute($update);
            mysqli_stmt_close($update);

            $revoke = mysqli_prepare($conn, 'UPDATE auth_tokens SET revoked_at = NOW() WHERE user_id = ? AND revoked_at IS NULL');
            mysqli_stmt_bind_param($revoke, 'i', $adminId);
            mysqli_stmt_execute($revoke);
            mysqli_stmt_close($revoke);

            $action = 'PASSWORD_RESET';
            $tableAffected = 'users';
            $recordId = (string)$adminId;
            $details = 'Administrator password reset through the local setup page.';
            $audit = mysqli_prepare(
              $conn,
              'INSERT INTO audit_log (user_id, action, table_affected, record_id, details) VALUES (?, ?, ?, ?, ?)'
            );
            mysqli_stmt_bind_param($audit, 'issss', $adminId, $action, $tableAffected, $recordId, $details);
            mysqli_stmt_execute($audit);
            mysqli_stmt_close($audit);
            mysqli_commit($conn);
          } catch (Throwable $error) {
            mysqli_rollback($conn);
            throw $error;
          }

          $passwordReset = true;
        }

        $administratorExists = true;
        $_SESSION['admin_setup_csrf'] = bin2hex(random_bytes(32));
    } else {
        $administrator = mysqli_query($conn, "SELECT user_id FROM users WHERE role = 'Administrator' LIMIT 1");
        $administratorExists = mysqli_num_rows($administrator) > 0;
    }
} catch (Throwable $error) {
    if (str_starts_with($error->getMessage(), 'An administrator already exists.')) {
        $administratorExists = true;
    } elseif ($error instanceof mysqli_sql_exception) {
        error_log($error->getMessage());
        $errorMessage = 'Setup could not be completed. Confirm the database is available and try again.';
    } else {
        $errorMessage = $error->getMessage();
    }
} finally {
    if ($lockAcquired && $conn) {
        mysqli_query($conn, "SELECT RELEASE_LOCK('teacher_portal_first_admin')");
    }
    if ($conn) {
        mysqli_close($conn);
    }
}

if ($created || $passwordReset) {
    session_regenerate_id(true);
}

function escapeSetupHtml($value)
{
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="robots" content="noindex, nofollow">
  <title>Administrator setup | Teacher Portal</title>
  <style>
    :root { color-scheme: light; --ink: #172b25; --muted: #64736d; --green: #147d64; --line: #dfe7e2; --paper: #fff; --canvas: #f3f7f4; --red: #a42d36; }
    * { box-sizing: border-box; }
    body { margin: 0; min-height: 100vh; display: grid; place-items: center; padding: 32px 18px; color: var(--ink); background: linear-gradient(135deg, #edf5f0 0%, #f7f8f5 55%, #e8f0ed 100%); font-family: "Segoe UI", sans-serif; }
    main { width: min(100%, 980px); min-height: 560px; display: grid; grid-template-columns: 0.92fr 1.08fr; overflow: hidden; background: var(--paper); border: 1px solid #e3eae5; border-radius: 12px; box-shadow: 0 24px 70px rgba(27, 55, 43, .12); }
    .intro { display: flex; flex-direction: column; justify-content: space-between; padding: 44px; color: #f5faf7; background: #154d40; }
    .wordmark { font-size: 13px; font-weight: 800; letter-spacing: 1.2px; }
    .intro h1 { max-width: 340px; margin: 0 0 16px; font-size: 34px; line-height: 1.12; }
    .intro p { max-width: 350px; margin: 0; color: #d0e1d9; font-size: 15px; line-height: 1.65; }
    .local-note { padding-top: 20px; border-top: 1px solid rgba(255,255,255,.2); color: #d0e1d9; font-size: 12px; line-height: 1.6; }
    .form-panel { align-self: center; padding: 48px clamp(24px, 6vw, 64px); }
    .eyebrow { margin: 0 0 9px; color: var(--green); font-size: 11px; font-weight: 800; letter-spacing: 1px; text-transform: uppercase; }
    h2 { margin: 0; font-size: 25px; }
    .description { margin: 10px 0 26px; color: var(--muted); font-size: 14px; line-height: 1.55; }
    label { display: block; margin: 17px 0 7px; font-size: 13px; font-weight: 650; }
    input { width: 100%; min-height: 46px; padding: 11px 12px; border: 1px solid #cad6cf; border-radius: 6px; background: #fff; color: var(--ink); font: inherit; }
    input:focus { outline: 3px solid rgba(20,125,100,.16); border-color: var(--green); }
    button { width: 100%; min-height: 48px; margin-top: 23px; border: 0; border-radius: 6px; background: var(--green); color: #fff; font: inherit; font-weight: 700; cursor: pointer; }
    button:hover { background: #106a55; }
    .alert { margin: 0 0 18px; padding: 12px 14px; border: 1px solid #efc8ca; border-radius: 6px; background: #fff5f5; color: var(--red); font-size: 13px; line-height: 1.5; }
    .success { border-color: #b6d9c8; background: #f0faf4; color: #176444; }
    .locked { padding: 18px; border: 1px solid var(--line); border-radius: 7px; background: var(--canvas); color: var(--muted); font-size: 14px; line-height: 1.6; }
    @media (max-width: 700px) { body { padding: 0; background: var(--paper); } main { min-height: 100vh; grid-template-columns: 1fr; border: 0; border-radius: 0; } .intro { min-height: 220px; padding: 26px 24px; } .intro h1 { font-size: 27px; } .local-note { display: none; } .form-panel { padding: 32px 24px 48px; } }
  </style>
</head>
<body>
  <main>
    <section class="intro" aria-label="Teacher Portal">
      <div class="wordmark">TEACHER PORTAL</div>
      <div>
        <h1>Manage secure administrator access.</h1>
        <p>Create the first administrator account or reset its password. This private page is available only on this computer.</p>
      </div>
      <div class="local-note">First-run setup only<br>Closes automatically after an administrator account is created.</div>
    </section>
    <section class="form-panel">
      <p class="eyebrow">Local account recovery</p>
      <h2>Administrator access</h2>
      <p class="description">Use a unique password of at least 12 characters.</p>
      <?php if ($errorMessage !== ''): ?>
        <p class="alert" role="alert"><?= escapeSetupHtml($errorMessage) ?></p>
      <?php endif; ?>
      <?php if ($passwordReset): ?>
        <p class="alert success" role="status">Administrator password updated. Existing sessions were signed out. Sign in with the new password.</p>
      <?php elseif ($created): ?>
        <p class="alert success" role="status">Administrator account created. Return to the portal and sign in with that email and password.</p>
      <?php elseif ($administratorExists): ?>
        <p class="description">An administrator already exists. Set a new password for that account. This will preserve its records and sign out existing sessions.</p>
        <form method="post" action="/teacher_portal/backend/admin-setup.php" autocomplete="on">
          <input type="hidden" name="csrf_token" value="<?= escapeSetupHtml($_SESSION['admin_setup_csrf']) ?>">
          <input type="hidden" name="mode" value="reset">
          <label for="password">New password</label>
          <input id="password" name="password" type="password" minlength="12" autocomplete="new-password" required>
          <label for="password_confirmation">Confirm new password</label>
          <input id="password_confirmation" name="password_confirmation" type="password" minlength="12" autocomplete="new-password" required>
          <button type="submit">Set administrator password</button>
        </form>
      <?php else: ?>
        <form method="post" action="/teacher_portal/backend/admin-setup.php" autocomplete="on">
          <input type="hidden" name="csrf_token" value="<?= escapeSetupHtml($_SESSION['admin_setup_csrf']) ?>">
          <input type="hidden" name="mode" value="create">
          <label for="full_name">Full name</label>
          <input id="full_name" name="full_name" type="text" maxlength="100" autocomplete="name" required>
          <label for="email">Administrator email</label>
          <input id="email" name="email" type="email" maxlength="100" autocomplete="email" required>
          <label for="password">Password</label>
          <input id="password" name="password" type="password" minlength="12" autocomplete="new-password" required>
          <label for="password_confirmation">Confirm password</label>
          <input id="password_confirmation" name="password_confirmation" type="password" minlength="12" autocomplete="new-password" required>
          <button type="submit">Create administrator</button>
        </form>
      <?php endif; ?>
    </section>
  </main>
</body>
</html>