<?php
/**
 * Global Helper Functions, Security Utilities, File Uploads & Data Loaders
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/config/database.php';

/**
 * Escape HTML output to prevent XSS
 */
function e(mixed $value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * Resolve asset/upload URL cleanly
 */
function asset_url(?string $path): string
{
    $path = trim((string)$path);
    if ($path === '') {
        return '';
    }
    if (preg_match('#^(https?://|data:|mailto:|tel:)#i', $path)) {
        return $path;
    }
    $base = get_base_url();
    $clean = ltrim(str_replace('\\', '/', $path), '/');
    return ($base !== '' ? $base : '') . '/' . $clean;
}

/**
 * Build internal app URL
 */
function app_url(string $path = ''): string
{
    $base = get_base_url();
    $clean = ltrim($path, '/');
    if ($clean === '') {
        return $base !== '' ? $base . '/' : '/';
    }
    return ($base !== '' ? $base : '') . '/' . $clean;
}

/**
 * Ensure session is started for CSRF / flash
 */
function ensure_session(): void
{
    if (session_status() === PHP_SESSION_NONE && php_sapi_name() !== 'cli') {
        session_set_cookie_params([
            'lifetime' => 0,
            'path'     => '/',
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_start();
    }
}

/**
 * Generate or return current CSRF token
 */
function csrf_token(): string
{
    ensure_session();
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * Render hidden CSRF input field
 */
function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

/**
 * Verify CSRF token from POST or header
 */
function verify_csrf(?string $token = null): bool
{
    ensure_session();
    $submitted = $token ?? ($_POST['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ''));
    if (!is_string($submitted) || empty($_SESSION['csrf_token'])) {
        return false;
    }
    return hash_equals($_SESSION['csrf_token'], $submitted);
}

/**
 * Flash message helper
 */
function set_flash(string $type, string $message): void
{
    ensure_session();
    $_SESSION['flash_messages'][] = [
        'type'    => $type,
        'message' => $message,
    ];
}

function get_flashes(): array
{
    ensure_session();
    $flashes = $_SESSION['flash_messages'] ?? [];
    unset($_SESSION['flash_messages']);
    return $flashes;
}

/**
 * Send JSON response and exit
 */
function json_response(array $payload, int $statusCode = 200): never
{
    http_response_code($statusCode);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
}

/**
 * Validate external/internal URL safely (blocks javascript: XSS URLs)
 */
function sanitize_url(?string $url): string
{
    $url = trim((string)$url);
    if ($url === '') {
        return '';
    }
    if (str_starts_with($url, '#') || str_starts_with($url, '/')) {
        return $url;
    }
    if (preg_match('#^(https?|mailto|tel):#i', $url)) {
        return $url;
    }
    return 'https://' . ltrim($url, '/');
}

/**
 * Secure file upload handler (images / PDFs)
 *
 * @return array{ok:bool, path?:string, ext?:string, error?:string}
 */
function handle_file_upload(array $file, string $subdir, string $mode = 'image', int $maxBytes = 5242880): array
{
    if (!isset($file['error']) || is_array($file['error'])) {
        return ['ok' => false, 'error' => 'Invalid file upload payload.'];
    }

    if ($file['error'] === UPLOAD_ERR_NO_FILE) {
        return ['ok' => false, 'error' => 'No file selected.'];
    }

    if ($file['error'] !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'error' => 'Upload failed with error code ' . $file['error'] . '.'];
    }

    if (($file['size'] ?? 0) <= 0 || $file['size'] > $maxBytes) {
        $mb = round($maxBytes / 1048576, 1);
        return ['ok' => false, 'error' => "File size must be between 1 byte and {$mb} MB."];
    }

    $originalName = (string)($file['name'] ?? '');
    $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));

    $allowed = match ($mode) {
        'image' => [
            'png'  => ['image/png'],
            'jpg'  => ['image/jpeg'],
            'jpeg' => ['image/jpeg'],
            'webp' => ['image/webp'],
            'gif'  => ['image/gif'],
            'svg'  => ['image/svg+xml', 'text/plain', 'text/xml', 'application/xml'],
            'ico'  => ['image/x-icon', 'image/vnd.microsoft.icon'],
        ],
        'pdf' => [
            'pdf' => ['application/pdf'],
        ],
        'certificate' => [
            'png'  => ['image/png'],
            'jpg'  => ['image/jpeg'],
            'jpeg' => ['image/jpeg'],
            'webp' => ['image/webp'],
            'pdf'  => ['application/pdf'],
        ],
        'resume' => [
            'pdf'  => ['application/pdf'],
            'docx' => [
                'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                'application/zip',
                'application/octet-stream',
            ],
            'txt'  => ['text/plain'],
        ],
        default => [],
    };

    if (!isset($allowed[$ext])) {
        return ['ok' => false, 'error' => 'Unsupported file extension: .' . $ext];
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = (string)$finfo->file($file['tmp_name']);
    if (!in_array($mime, $allowed[$ext], true)) {
        return ['ok' => false, 'error' => 'File content MIME type (' . $mime . ') does not match .' . $ext];
    }

    // Extra sanity check for SVG to reject <script> tags
    if ($ext === 'svg') {
        $svgContent = (string)file_get_contents($file['tmp_name']);
        if (preg_match('/<script\b|on\w+\s*=|javascript:/i', $svgContent)) {
            return ['ok' => false, 'error' => 'SVG contains disallowed script content.'];
        }
    }

    $safeSubdir = preg_replace('/[^a-z0-9_-]/i', '', $subdir);
    $targetDir = ROOT_PATH . '/uploads/' . $safeSubdir;
    if (!is_dir($targetDir) && !mkdir($targetDir, 0755, true)) {
        return ['ok' => false, 'error' => 'Failed to create upload directory.'];
    }

    $filename = bin2hex(random_bytes(12)) . '.' . $ext;
    $destPath = $targetDir . '/' . $filename;

    if (!move_uploaded_file($file['tmp_name'], $destPath)) {
        return ['ok' => false, 'error' => 'Could not move uploaded file.'];
    }

    return [
        'ok'   => true,
        'path' => 'uploads/' . $safeSubdir . '/' . $filename,
        'ext'  => $ext,
    ];
}

/**
 * Safely remove a previously uploaded file inside uploads/ only
 */
function delete_uploaded_file(?string $relativePath): void
{
    $rel = str_replace('\\', '/', trim((string)$relativePath));
    if ($rel === '' || !str_starts_with($rel, 'uploads/') || str_contains($rel, '..')) {
        return;
    }
    $full = ROOT_PATH . '/' . $rel;
    if (is_file($full)) {
        @unlink($full);
    }
}

/**
 * Record admin activity log
 */
function log_activity(PDO $pdo, ?int $adminId, string $action, string $module, string $details): void
{
    $stmt = $pdo->prepare(
        'INSERT INTO activity_logs (admin_id, action, module, details) VALUES (?, ?, ?, ?)'
    );
    $stmt->execute([$adminId, $action, $module, mb_substr($details, 0, 250)]);
}

// ============================================================
// PORTFOLIO DATA LOADERS
// ============================================================

function get_site_settings(PDO $pdo): array
{
    $row = $pdo->query('SELECT * FROM site_settings ORDER BY id ASC LIMIT 1')->fetch();
    return $row ?: [];
}

function get_hero(PDO $pdo): array
{
    $row = $pdo->query('SELECT * FROM hero ORDER BY id ASC LIMIT 1')->fetch();
    return $row ?: [];
}

function get_about(PDO $pdo): array
{
    $row = $pdo->query('SELECT * FROM about ORDER BY id ASC LIMIT 1')->fetch();
    return $row ?: [];
}

function get_skills(PDO $pdo, bool $onlyActive = true): array
{
    $sql = 'SELECT * FROM skills' . ($onlyActive ? ' WHERE is_active = 1' : '') . ' ORDER BY sort_order ASC, id ASC';
    return $pdo->query($sql)->fetchAll();
}

function get_projects(PDO $pdo, bool $onlyActive = true): array
{
    $sql = 'SELECT * FROM projects' . ($onlyActive ? ' WHERE is_active = 1' : '') . ' ORDER BY sort_order ASC, id ASC';
    $projects = $pdo->query($sql)->fetchAll();
    if (!$projects) {
        return [];
    }

    $imgStmt = $pdo->query('SELECT * FROM project_images ORDER BY sort_order ASC, id ASC');
    $imagesByProject = [];
    foreach ($imgStmt->fetchAll() as $img) {
        $imagesByProject[(int)$img['project_id']][] = $img;
    }

    foreach ($projects as &$proj) {
        $proj['gallery'] = $imagesByProject[(int)$proj['id']] ?? [];
    }
    return $projects;
}

function get_experience(PDO $pdo, bool $onlyActive = true): array
{
    $sql = 'SELECT * FROM experience' . ($onlyActive ? ' WHERE is_active = 1' : '') . ' ORDER BY sort_order ASC, id ASC';
    return $pdo->query($sql)->fetchAll();
}

function get_education(PDO $pdo, bool $onlyActive = true): array
{
    $sql = 'SELECT * FROM education' . ($onlyActive ? ' WHERE is_active = 1' : '') . ' ORDER BY sort_order ASC, id ASC';
    return $pdo->query($sql)->fetchAll();
}

function get_certifications(PDO $pdo, bool $onlyActive = true): array
{
    $sql = 'SELECT * FROM certifications' . ($onlyActive ? ' WHERE is_active = 1' : '') . ' ORDER BY sort_order ASC, id ASC';
    return $pdo->query($sql)->fetchAll();
}

function get_social_links(PDO $pdo, bool $onlyActive = true): array
{
    $sql = 'SELECT * FROM social_links' . ($onlyActive ? ' WHERE is_active = 1' : '') . ' ORDER BY sort_order ASC, id ASC';
    return $pdo->query($sql)->fetchAll();
}
