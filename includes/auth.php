<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/functions.php';

function start_admin_session(): void
{
    start_secure_session('bdo_pulse_admin', 7200);
}

function is_admin_logged_in(): bool
{
    start_admin_session();
    return !empty($_SESSION['admin_id']) && !empty($_SESSION['admin_username']);
}

function require_admin(): void
{
    if (!is_admin_logged_in()) {
        header('Location: login.php');
        exit;
    }
}

function log_admin_action(PDO $pdo, ?int $adminId, string $action): void
{
    $stmt = $pdo->prepare(
        'INSERT INTO adminauditlogs (admin_id, action) VALUES (:admin_id, :action)'
    );
    $stmt->execute([
        ':admin_id' => $adminId,
        ':action'   => mb_substr($action, 0, 255),
    ]);
}

function is_login_rate_limited(PDO $pdo, string $username, int $maxAttempts = 5, int $windowMinutes = 15): bool
{
    $stmt = $pdo->prepare(
        'SELECT COUNT(*) FROM login_attempts
         WHERE username = :username
           AND attempted_at >= (NOW() - INTERVAL :minutes MINUTE)'
    );
    $stmt->bindValue(':username', $username);
    $stmt->bindValue(':minutes', $windowMinutes, PDO::PARAM_INT);
    $stmt->execute();
    return (int)$stmt->fetchColumn() >= $maxAttempts;
}

function record_login_attempt(PDO $pdo, string $username): void
{
    $stmt = $pdo->prepare('INSERT INTO login_attempts (username) VALUES (:username)');
    $stmt->execute([':username' => $username]);
}

function clear_login_attempts(PDO $pdo, string $username): void
{
    $stmt = $pdo->prepare('DELETE FROM login_attempts WHERE username = :username');
    $stmt->execute([':username' => $username]);
}