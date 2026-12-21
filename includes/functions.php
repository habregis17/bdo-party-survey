<?php
declare(strict_types=1);

/**
 * Start a short-lived, privacy-safe session for CSRF & accidental double-submission checks.
 */
function start_secure_session(string $cookieName = 'bdo_pulse_sess', int $lifetime = 3600): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['SERVER_PORT'] ?? null) == 443);

    session_name($cookieName);
    session_set_cookie_params([
        'lifetime' => $lifetime,
        'path'     => '/',
        'domain'   => '',
        'secure'   => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

/**
 * Output escaping to prevent XSS.
 */
function e(?string $value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * Generate or return the current CSRF token.
 */
function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * Validate a submitted CSRF token using constant-time comparison.
 */
function verify_csrf(?string $token): bool
{
    if (empty($token) || empty($_SESSION['csrf_token'])) {
        return false;
    }
    return hash_equals($_SESSION['csrf_token'], $token);
}

/**
 * Generate a random UUID v4 (strictly non-identifying internal database key).
 */
function generate_uuid_v4(): string
{
    $bytes = random_bytes(16);
    $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
    $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);
    return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
}

/**
 * Check whether the active survey is currently open.
 */
function is_survey_open(array $survey): bool
{
    if (($survey['status'] ?? 'closed') !== 'open') {
        return false;
    }
    if (!empty($survey['closes_at'])) {
        $closesAt = strtotime($survey['closes_at']);
        if ($closesAt !== false && time() > $closesAt) {
            return false;
        }
    }
    return true;
}

/**
 * Protect spreadsheet/CSV exports against formula injection (=, +, -, @, tab, CR).
 */
function csv_safe(?string $value): string
{
    $str = (string)$value;
    if ($str === '') {
        return '';
    }
    $firstChar = $str[0];
    if (in_array($firstChar, ['=', '+', '-', '@', "\t", "\r"], true)) {
        return "'" . $str;
    }
    return $str;
}