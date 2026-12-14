<?php
/**
 * Admin Session Authentication Guard & Login/Logout Helpers
 */

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/includes/functions.php';

function is_admin_logged_in(): bool
{
    ensure_session();
    return !empty($_SESSION['admin_id']) && !empty($_SESSION['admin_username']);
}

function current_admin(): ?array
{
    if (!is_admin_logged_in()) {
        return null;
    }
    return [
        'id'        => (int)$_SESSION['admin_id'],
        'username'  => (string)$_SESSION['admin_username'],
        'email'     => (string)($_SESSION['admin_email'] ?? ''),
        'full_name' => (string)($_SESSION['admin_full_name'] ?? 'Admin'),
    ];
}

function require_admin_auth(bool $isApi = false): array
{
    if (!is_admin_logged_in()) {
        if ($isApi) {
            json_response(['ok' => false, 'error' => 'Unauthorized. Please log in.'], 401);
        }
        header('Location: ' . app_url('admin/login.php'));
        exit;
    }
    return current_admin();
}

function attempt_admin_login(PDO $pdo, string $identifier, string $password): array
{
    $identifier = trim($identifier);
    if ($identifier === '' || $password === '') {
        return ['ok' => false, 'error' => 'Please enter both username/email and password.'];
    }

    $stmt = $pdo->prepare(
        'SELECT id, username, email, password_hash, full_name FROM admins WHERE username = ? OR email = ? LIMIT 1'
    );
    $stmt->execute([$identifier, $identifier]);
    $admin = $stmt->fetch();

    if (!$admin || !password_verify($password, $admin['password_hash'])) {
        return ['ok' => false, 'error' => 'Invalid credentials. Please try again.'];
    }

    ensure_session();
    session_regenerate_id(true);
    $_SESSION['admin_id'] = (int)$admin['id'];
    $_SESSION['admin_username'] = $admin['username'];
    $_SESSION['admin_email'] = $admin['email'];
    $_SESSION['admin_full_name'] = $admin['full_name'];
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

    log_activity($pdo, (int)$admin['id'], 'Login', 'Auth', 'Admin logged in (' . $admin['username'] . ')');

    return ['ok' => true, 'admin' => current_admin()];
}

function logout_admin(): void
{
    ensure_session();
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            time() - 42000,
            $params['path'],
            $params['domain'],
            $params['secure'],
            $params['httponly']
        );
    }
    session_destroy();
}
