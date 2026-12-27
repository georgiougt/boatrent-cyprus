<?php
/** Admin authentication helpers. Include at the top of every protected admin page. */
require_once __DIR__ . '/../../includes/functions.php';

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}
apply_admin_password_reset();

/**
 * A short fingerprint of the admin's password hash, kept in the session. When
 * the password changes the fingerprint stops matching, which signs out every
 * other session that was opened with the old password.
 */
function admin_password_fingerprint(int $adminId): string
{
    $stmt = db()->prepare('SELECT password_hash FROM admins WHERE id = ?');
    $stmt->execute([$adminId]);
    return hash('sha256', (string) $stmt->fetchColumn());
}

function admin_logged_in(): bool
{
    if (empty($_SESSION['admin_id'])) {
        return false;
    }
    if (!hash_equals(admin_password_fingerprint((int) $_SESSION['admin_id']), (string) ($_SESSION['admin_pw'] ?? ''))) {
        unset($_SESSION['admin_id'], $_SESSION['admin_username'], $_SESSION['admin_pw']);
        return false;
    }
    return true;
}

function require_admin(): void
{
    if (!admin_logged_in()) {
        header('Location: /admin/login.php');
        exit;
    }
}

function admin_username(): string
{
    return $_SESSION['admin_username'] ?? 'admin';
}

/** Failed logins allowed per IP within LOGIN_WINDOW seconds before it is locked out. */
const LOGIN_MAX_FAILURES = 5;
const LOGIN_WINDOW = 900;

/** Passwords that were ever published (the old demo login) and must never work again. */
const ADMIN_BANNED_PASSWORDS = ['admin123', 'admin', 'password'];

/** Minimum length for a new admin password. */
const ADMIN_MIN_PASSWORD = 12;

function login_client_ip(): string
{
    return $_SERVER['REMOTE_ADDR'] ?? 'unknown';
}

/** True while this IP has used up its failed-login allowance. */
function login_locked_out(): bool
{
    return rate_limit_count('login', login_client_ip(), LOGIN_WINDOW) >= LOGIN_MAX_FAILURES;
}

/**
 * One-time password reset: if data/admin-password.hash exists (a bcrypt hash
 * uploaded by the site owner — the data/ folder is never web-readable), it
 * becomes the "admin" user's password and the file is deleted.
 */
function apply_admin_password_reset(): void
{
    $file = __DIR__ . '/../../data/admin-password.hash';
    if (!is_file($file)) {
        return;
    }
    $hash = trim((string) file_get_contents($file));
    if (password_get_info($hash)['algo'] !== null) {
        db()->prepare("UPDATE admins SET password_hash = ? WHERE username = 'admin'")->execute([$hash]);
    }
    @unlink($file);
}

/**
 * True if $hash is the hash of a published password. Checked against the stored
 * hash, not the typed text: bcrypt ignores everything after a NUL byte, so
 * "admin123" plus NUL plus anything would otherwise get past a text comparison.
 */
function is_banned_password_hash(string $hash): bool
{
    foreach (ADMIN_BANNED_PASSWORDS as $banned) {
        if (password_verify($banned, $hash)) {
            return true;
        }
    }
    return false;
}

function attempt_login(string $username, string $password): bool
{
    $ip = login_client_ip();
    if (login_locked_out()) {
        return false;
    }

    $stmt = db()->prepare('SELECT * FROM admins WHERE username = ?');
    $stmt->execute([$username]);
    $admin = $stmt->fetch();
    $ok = $admin
        && strpos($password, "\0") === false
        && password_verify($password, $admin['password_hash'])
        && !is_banned_password_hash($admin['password_hash']);

    if (!$ok) {
        rate_limit_hit('login', $ip, LOGIN_MAX_FAILURES, LOGIN_WINDOW);
        return false;
    }

    rate_limit_clear('login', $ip);
    session_regenerate_id(true);
    $_SESSION['admin_id'] = (int) $admin['id'];
    $_SESSION['admin_username'] = $admin['username'];
    $_SESSION['admin_pw'] = admin_password_fingerprint((int) $admin['id']);
    return true;
}

/** Change the signed-in admin's password. Returns an error message, or '' on success. */
function change_admin_password(string $current, string $new, string $confirm): string
{
    $stmt = db()->prepare('SELECT password_hash FROM admins WHERE id = ?');
    $stmt->execute([(int) ($_SESSION['admin_id'] ?? 0)]);
    $hash = $stmt->fetchColumn();
    if (!$hash || !password_verify($current, $hash)) {
        return 'Your current password is incorrect.';
    }
    if (strlen($new) < ADMIN_MIN_PASSWORD) {
        return 'The new password must be at least ' . ADMIN_MIN_PASSWORD . ' characters.';
    }
    if (strpos($new, "\0") !== false) {
        return 'The new password contains a character that is not allowed.';
    }
    if (in_array(strtolower($new), ADMIN_BANNED_PASSWORDS, true)) {
        return 'That password is too easy to guess.';
    }
    if ($new !== $confirm) {
        return 'The two new passwords do not match.';
    }
    db()->prepare('UPDATE admins SET password_hash = ? WHERE id = ?')
        ->execute([password_hash($new, PASSWORD_DEFAULT), (int) $_SESSION['admin_id']]);
    session_regenerate_id(true);
    $_SESSION['admin_pw'] = admin_password_fingerprint((int) $_SESSION['admin_id']);
    return '';
}

/* Dashboard metric helpers */
function admin_stats(): array
{
    $pdo = db();
    return [
        'boats'      => (int) $pdo->query('SELECT COUNT(*) FROM boats')->fetchColumn(),
        'active'     => (int) $pdo->query("SELECT COUNT(*) FROM boats WHERE status='active'")->fetchColumn(),
        'inquiries'  => (int) $pdo->query("SELECT COUNT(*) FROM inquiries WHERE status<>'spam'")->fetchColumn(),
        'new'        => (int) $pdo->query("SELECT COUNT(*) FROM inquiries WHERE status='new'")->fetchColumn(),
        'reels'      => (int) $pdo->query('SELECT COUNT(*) FROM reels')->fetchColumn(),
        'reelsNew'   => (int) $pdo->query("SELECT COUNT(*) FROM reels WHERE status='pending'")->fetchColumn(),
    ];
}
