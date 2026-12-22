<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

start_admin_session();

if (is_admin_logged_in()) {
    header('Location:index.php');
    exit;
}

$error = '';
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        $error = 'Invalid security token. Please refresh and try again.';
    } else {
        $username = trim((string)($_POST['username'] ?? ''));
        $password = (string)($_POST['password'] ?? '');

        if ($username === '' || $password === '') {
            $error = 'Please enter both username and password.';
        } elseif (is_login_rate_limited($pdo, $username)) {
            $error = 'Too many failed attempts. Please wait 15 minutes before trying again.';
        } else {
            $stmt = $pdo->prepare(
                'SELECT id, username, password_hash, role FROM admin_users WHERE username = :username LIMIT 1'
            );
            $stmt->execute([':username' => $username]);
            $admin = $stmt->fetch();

            if ($admin && password_verify($password, $admin['password_hash'])) {
                clear_login_attempts($pdo, $username);
                session_regenerate_id(true);

                $_SESSION['admin_id'] = (int)$admin['id'];
                $_SESSION['admin_username'] = $admin['username'];
                $_SESSION['admin_role'] = $admin['role'];

                $pdo->prepare('UPDATE admin_users SET last_login = NOW() WHERE id = :id')
                    ->execute([':id' => (int)$admin['id']]);


                log_admin_action($pdo, (int)$admin['id'], 'Admin logged in');

            //    Head to admin
                header('Location:index.php');
                exit;
            } else {
                record_login_attempt($pdo, $username);
                $error = 'Invalid username or password.';
            }
        }
    }
}

$csrf = csrf_token();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title>Admin Login — <?= e(APP_NAME) ?></title>
    <link rel="stylesheet" href="../public/assets/css/admin.css">
</head>
<body class="login-body">
    <div class="login-card">
        <div class="login-brand">
            <!-- if picture  -->
                 <?php if ($hasLogo): ?>
                    <img src="../public/assets/images/bdo-logo.png" alt="BDO" class="bdo-logo">
                <?php else: ?>
                    <span class="brand-wordmark">BDO</span>
                <?php endif; ?>
            <span class="brand-divider"></span>
            <span class="brand-sub">Staff End of Year Party Survey </span>
        </div>
        <h1>Sign In</h1>
        <p class="muted">Authorized administrators only. All survey responses remain strictly anonymous.</p>

        <?php if ($error !== ''): ?>
            <div class="alert alert-error" role="alert"><?= e($error) ?></div>
        <?php endif; ?>

        <form method="POST" action="login.php" novalidate>
            <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">

            <div class="form-group">
                <label for="username">Username</label>
                <input type="text" id="username" name="username" required autocomplete="username" autofocus>
            </div>

            <div class="form-group">
                <label for="password">Password</label>
                <input type="password" id="password" name="password" required autocomplete="current-password">
            </div>

            <button type="submit" class="btn btn-primary btn-block">Sign In</button>
        </form>
    </div>
</body>
</html>