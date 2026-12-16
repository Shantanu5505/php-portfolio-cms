<?php
/**
 * Database Configuration & Singleton PDO Connection
 * Supports both local XAMPP and cloud environment variables (Railway / Render / Docker)
 */

declare(strict_types=1);

if (php_sapi_name() !== 'cli') {
    @ini_set('display_errors', '0');
    @ini_set('log_errors', '1');
}

$envUrl = getenv('MYSQL_URL') ?: (getenv('DATABASE_URL') ?: '');
if ($envUrl !== '' && ($parsedUrl = parse_url($envUrl)) !== false && !empty($parsedUrl['host'])) {
    define('DB_HOST', $parsedUrl['host']);
    define('DB_PORT', (string)($parsedUrl['port'] ?? '3306'));
    define('DB_NAME', ltrim((string)($parsedUrl['path'] ?? '/portfolio_cms'), '/'));
    define('DB_USER', urldecode((string)($parsedUrl['user'] ?? 'root')));
    define('DB_PASS', urldecode((string)($parsedUrl['pass'] ?? '')));
} else {
    define('DB_HOST', getenv('MYSQLHOST') ?: (getenv('DB_HOST') ?: '127.0.0.1'));
    define('DB_PORT', getenv('MYSQLPORT') ?: (getenv('DB_PORT') ?: '3306'));
    define('DB_NAME', getenv('MYSQLDATABASE') ?: (getenv('DB_NAME') ?: 'portfolio_cms'));
    define('DB_USER', getenv('MYSQLUSER') ?: (getenv('DB_USER') ?: 'root'));
    define('DB_PASS', getenv('MYSQLPASSWORD') !== false ? (string)getenv('MYSQLPASSWORD') : (getenv('DB_PASS') !== false ? (string)getenv('DB_PASS') : ''));
}

define('DB_CHARSET', 'utf8mb4');
define('ROOT_PATH', dirname(__DIR__));

/**
 * Compute base URL dynamically (e.g. /portfolio or '')
 */
function get_base_url(): string
{
    static $baseUrl = null;
    if ($baseUrl !== null) {
        return $baseUrl;
    }

    if (php_sapi_name() === 'cli') {
        $baseUrl = '';
        return $baseUrl;
    }

    $docRoot = str_replace('\\', '/', realpath($_SERVER['DOCUMENT_ROOT'] ?? '') ?: '');
    $rootDir = str_replace('\\', '/', realpath(ROOT_PATH) ?: '');

    if ($docRoot !== '' && str_starts_with(strtolower($rootDir), strtolower($docRoot))) {
        $rel = substr($rootDir, strlen($docRoot));
        $baseUrl = rtrim($rel, '/');
    } else {
        $scriptName = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
        if (preg_match('#^(/[^/]+)/#', $scriptName, $m) && is_dir($docRoot . $m[1] . '/admin')) {
            $baseUrl = $m[1];
        } else {
            $baseUrl = '';
        }
    }

    return $baseUrl;
}

/**
 * Get PDO database connection instance
 */
function getDB(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $dsn = sprintf(
        'mysql:host=%s;port=%s;dbname=%s;charset=%s',
        DB_HOST,
        DB_PORT,
        DB_NAME,
        DB_CHARSET
    );

    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ];

    $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
    return $pdo;
}
