<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

require_admin();
$pdo = db();

$message = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        $error = 'Invalid security token.';
    } else {
        $action = $_POST['action'] ?? '';

        if ($action === 'update_survey') {
            $status = ($_POST['status'] ?? 'closed') === 'open' ? 'open' : 'closed';
            $closesAtRaw = trim((string)($_POST['closes_at'] ?? ''));
            $closesAt = $closesAtRaw !== '' ? date('Y-m-d H:i:s', strtotime($closesAtRaw)) : null;

            $stmt = $pdo->prepare('UPDATE surveys SET status = :status, closes_at = :closes_at WHERE id = :id');
            $stmt->execute([
                ':status'    => $status,
                ':closes_at' => $closesAt,
                ':id'        => ACTIVE_SURVEY_ID,
            ]);
            log_admin_action($pdo, (int)$_SESSION['admin_id'], "Updated survey status to {$status}");
            $message = 'Survey settings updated successfully.';
        }

        if ($action === 'change_password') {
            $current = (string)($_POST['current_password'] ?? '');
            $new = (string)($_POST['new_password'] ?? '');
            $confirm = (string)($_POST['confirm_password'] ?? '');

            if (mb_strlen($new) < 10) {
                $error = 'New password must be at least 10 characters long.';
            } elseif ($new !== $confirm) {
                $error = 'New passwords do not match.';
            } else {
                $uStmt = $pdo->prepare('SELECT password_hash FROM admin_users WHERE id = :id LIMIT 1');
                $uStmt->execute([':id' => (int)$_SESSION['admin_id']]);
                $hash = (string)$uStmt->fetchColumn();

                if (!password_verify($current, $hash)) {
                    $error = 'Current password is incorrect.';
                } else {
                    $newHash = password_hash($new, PASSWORD_DEFAULT);
                    $pdo->prepare('UPDATE admin_users SET password_hash = :hash WHERE id = :id')
                        ->execute([':hash' => $newHash, ':id' => (int)$_SESSION['admin_id']]);
                    log_admin_action($pdo, (int)$_SESSION['admin_id'], 'Changed admin password');
                    $message = 'Password changed successfully.';
                }
            }
        }
    }
}

$surveyStmt = $pdo->prepare('SELECT * FROM surveys WHERE id = :id LIMIT 1');
$surveyStmt->execute([':id' => ACTIVE_SURVEY_ID]);
$survey = $surveyStmt->fetch();

$logsStmt = $pdo->query(
    'SELECT a.action, a.created_at, u.username
     FROM adminauditlogs a
     LEFT JOIN admin_users u ON u.id = a.admin_id
     ORDER BY a.created_at DESC
     LIMIT 30'
);
$logs = $logsStmt->fetchAll();

$csrf = csrf_token();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title>Settings &amp; Logs — <?= e(APP_NAME) ?> Admin</title>
    <link rel="stylesheet" href="assets/css/admin.css">
</head>
<body>
    <header class="admin-header">
        <div class="header-inner">
            <div class="brand-lockup">
                <span class="brand-wordmark">BDO</span>
                <span class="brand-divider"></span>
                <span class="brand-sub">Party Pulse Admin</span>
            </div>
            <nav class="admin-nav">
                <a href="index.php">Dashboard</a>
                <a href="settings.php" class="active">Settings &amp; Logs</a>
                <a href="logout.php" class="nav-logout">Sign Out (<?= e($_SESSION['admin_username']) ?>)</a>
            </nav>
        </div>
    </header>

    <main class="container">
        <h1>Survey Settings &amp; Security Logs</h1>

        <?php if ($message !== ''): ?>
            <div class="alert alert-success" role="status"><?= e($message) ?></div>
        <?php endif; ?>
        <?php if ($error !== ''): ?>
            <div class="alert alert-error" role="alert"><?= e($error) ?></div>
        <?php endif; ?>

        <div class="settings-grid">
            <section class="panel">
                <h2>Survey Availability</h2>
                <form method="POST" action="settings.php">
                    <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
                    <input type="hidden" name="action" value="update_survey">

                    <div class="form-group">
                        <label for="status">Survey Status</label>
                        <select id="status" name="status">
                            <option value="open" <?= $survey['status'] === 'open' ? 'selected' : '' ?>>Open (accepting responses)</option>
                            <option value="closed" <?= $survey['status'] === 'closed' ? 'selected' : '' ?>>Closed</option>
                        </select>
                    </div>

                    <div class="form-group">
                        <label for="closes_at">Automatic Closing Date &amp; Time (Optional)</label>
                        <input
                            type="datetime-local"
                            id="closes_at"
                            name="closes_at"
                            value="<?= !empty($survey['closes_at']) ? e(date('Y-m-d\TH:i', strtotime($survey['closes_at']))) : '' ?>"
                        >
                    </div>

                    <button type="submit" class="btn btn-primary">Save Survey Settings</button>
                </form>
            </section>

            <section class="panel">
                <h2>Change Admin Password</h2>
                <form method="POST" action="settings.php">
                    <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
                    <input type="hidden" name="action" value="change_password">

                    <div class="form-group">
                        <label for="current_password">Current Password</label>
                        <input type="password" id="current_password" name="current_password" required>
                    </div>
                    <div class="form-group">
                        <label for="new_password">New Password (min 10 characters)</label>
                        <input type="password" id="new_password" name="new_password" required minlength="10">
                    </div>
                    <div class="form-group">
                        <label for="confirm_password">Confirm New Password</label>
                        <input type="password" id="confirm_password" name="confirm_password" required minlength="10">
                    </div>

                    <button type="submit" class="btn btn-primary">Update Password</button>
                </form>
            </section>
        </div>

        <section class="panel">
            <h2>Recent Administrative Activity Log</h2>
            <p class="muted small-note">Audit logs track administrative actions only and are never linked to anonymous survey responses.</p>
            <?php if (empty($logs)): ?>
                <p class="muted">No administrative activity recorded yet.</p>
            <?php else: ?>
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Date / Time</th>
                            <th>Admin</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($logs as $log): ?>
                            <tr>
                                <td><?= e(date('d M Y, H:i:s', strtotime($log['created_at']))) ?></td>
                                <td><?= e($log['username'] ?? 'Deleted') ?></td>
                                <td><?= e($log['action']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </section>
    </main>
</body>
</html>