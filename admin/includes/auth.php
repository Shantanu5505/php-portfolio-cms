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
    $uid = (int)$_SESSION['admin_id'];
    if (empty($_SESSION['portfolio_id']) || empty($_SESSION['portfolio_slug'])) {
        try {
            $pf = get_portfolio_by_user(getDB(), $uid);
            $_SESSION['portfolio_id'] = (int)$pf['id'];
            $_SESSION['portfolio_slug'] = (string)$pf['slug'];
        } catch (Throwable $e) {
            $_SESSION['portfolio_id'] = 0;
            $_SESSION['portfolio_slug'] = (string)$_SESSION['admin_username'];
        }
    }
    return [
        'id'             => $uid,
        'portfolio_id'   => (int)($_SESSION['portfolio_id'] ?? 0),
        'portfolio_slug' => (string)($_SESSION['portfolio_slug'] ?? $_SESSION['admin_username']),
        'username'       => (string)$_SESSION['admin_username'],
        'email'          => (string)($_SESSION['admin_email'] ?? ''),
        'full_name'      => (string)($_SESSION['admin_full_name'] ?? 'Admin'),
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

    $rateKey = 'login:' . strtolower($identifier);
    if (!check_rate_limit($pdo, $rateKey, 8, 900, false)) {
        return ['ok' => false, 'error' => 'Too many failed login attempts. Please wait 15 minutes and try again.'];
    }

    $stmt = $pdo->prepare(
        'SELECT id, username, email, password_hash, full_name FROM admins WHERE username = ? OR email = ? LIMIT 1'
    );
    $stmt->execute([$identifier, $identifier]);
    $admin = $stmt->fetch();

    if (!$admin || !password_verify($password, $admin['password_hash'])) {
        check_rate_limit($pdo, $rateKey, 8, 900, true);
        return ['ok' => false, 'error' => 'Invalid credentials. Please try again.'];
    }
    reset_rate_limit($pdo, $rateKey);

    $portfolio = get_portfolio_by_user($pdo, (int)$admin['id']);

    ensure_session();
    session_regenerate_id(true);
    $_SESSION['admin_id'] = (int)$admin['id'];
    $_SESSION['portfolio_id'] = (int)($portfolio['id'] ?? 0);
    $_SESSION['portfolio_slug'] = (string)($portfolio['slug'] ?? $admin['username']);
    $_SESSION['admin_username'] = $admin['username'];
    $_SESSION['admin_email'] = $admin['email'];
    $_SESSION['admin_full_name'] = $admin['full_name'];
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

    log_activity($pdo, (int)$admin['id'], 'Login', 'Auth', 'Admin logged in (' . $admin['username'] . ')');

    return ['ok' => true, 'admin' => current_admin()];
}

function register_admin_account(PDO $pdo, string $fullName, string $username, string $email, string $password): array
{
    ensure_multiuser_schema($pdo);

    if (!check_rate_limit($pdo, 'register_account', 20, 900, true)) {
        return ['ok' => false, 'error' => 'Too many accounts created from this network recently. Please try again shortly.'];
    }

    $fullName = trim($fullName);
    $username = strtolower(trim($username));
    $email = strtolower(trim($email));

    if ($fullName === '' || $username === '' || $email === '' || $password === '') {
        return ['ok' => false, 'error' => 'All fields are required.'];
    }
    if (!preg_match('/^[a-z0-9_-]{3,40}$/', $username)) {
        return ['ok' => false, 'error' => 'Username must be 3-40 characters (letters, numbers, - or _).'];
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return ['ok' => false, 'error' => 'Please enter a valid email address.'];
    }
    if (strlen($password) < 8) {
        return ['ok' => false, 'error' => 'Password must be at least 8 characters.'];
    }

    $chk = $pdo->prepare('SELECT id, username, email FROM admins WHERE username = ? OR email = ? LIMIT 1');
    $chk->execute([$username, $email]);
    if ($existing = $chk->fetch()) {
        if (strtolower((string)$existing['username']) === $username) {
            return ['ok' => false, 'error' => 'That username is already taken. Choose another one.'];
        }
        return ['ok' => false, 'error' => 'An account with that email already exists.'];
    }

    $hash = password_hash($password, PASSWORD_DEFAULT);

    $pdo->beginTransaction();
    try {
        $ins = $pdo->prepare('INSERT INTO admins (username, email, password_hash, full_name) VALUES (?, ?, ?, ?)');
        $ins->execute([$username, $email, $hash, mb_substr($fullName, 0, 120)]);
        $newId = (int)$pdo->lastInsertId();

        $newSlug = generate_unique_portfolio_slug($pdo, $fullName, 0);
        $pdo->prepare(
            'INSERT INTO portfolios (user_id, owner_name, slug, email, status, published_at) VALUES (?, ?, ?, ?, "draft", NULL)'
        )->execute([$newId, mb_substr($fullName, 0, 140), $newSlug, $email]);
        $newPortfolioId = (int)$pdo->lastInsertId();

        seed_user_portfolio($pdo, $newId, $fullName, $username, $email, $newPortfolioId);
        log_activity($pdo, $newId, 'Register', 'Auth', 'New portfolio account registered (' . $newSlug . ')');
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('register_admin_account error: ' . $e->getMessage());
        return ['ok' => false, 'error' => 'Could not create account right now. Please try again.'];
    }

    ensure_session();
    session_regenerate_id(true);
    $_SESSION['admin_id'] = $newId;
    $_SESSION['portfolio_id'] = $newPortfolioId;
    $_SESSION['portfolio_slug'] = $newSlug;
    $_SESSION['admin_username'] = $username;
    $_SESSION['admin_email'] = $email;
    $_SESSION['admin_full_name'] = $fullName;
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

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
