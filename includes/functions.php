<?php
/**
 * Global Helper Functions, Security Utilities, File Uploads & Data Loaders
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/config/database.php';

if (!function_exists('mb_substr')) {
    function mb_substr(string $str, int $start, ?int $length = null, ?string $encoding = null): string
    {
        return $length === null ? substr($str, $start) : substr($str, $start, $length);
    }
}

if (!function_exists('mb_strimwidth')) {
    function mb_strimwidth(string $str, int $start, int $width, string $trimmarker = '', ?string $encoding = null): string
    {
        $s = substr($str, $start);
        if (strlen($s) <= $width) {
            return $s;
        }
        return substr($s, 0, max(0, $width - strlen($trimmarker))) . $trimmarker;
    }
}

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
function emit_security_headers(): void
{
    static $sent = false;
    if ($sent || php_sapi_name() === 'cli' || headers_sent()) {
        return;
    }
    $sent = true;
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: strict-origin-when-cross-origin');
}

function ensure_session(): void
{
    emit_security_headers();
    if (session_status() === PHP_SESSION_NONE && php_sapi_name() !== 'cli' && !headers_sent()) {
        $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (($_SERVER['SERVER_PORT'] ?? '') === '443');
        session_set_cookie_params([
            'lifetime' => 0,
            'path'     => '/',
            'secure'   => $isHttps,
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

function current_upload_portfolio_scope(?int $portfolioId = null): string
{
    $pid = $portfolioId ?? (!empty($_SESSION['portfolio_id']) ? (int)$_SESSION['portfolio_id'] : 0);
    return $pid > 0 ? 'p_' . $pid . '/' : '';
}

function is_valid_uploaded_asset_path(string $rel, string $subdir, ?int $portfolioId = null): bool
{
    $clean = str_replace('\\', '/', trim($rel));
    if ($clean === '' || str_contains($clean, '..')) {
        return false;
    }
    $safeSub = preg_replace('/[^a-z0-9_-]/i', '', $subdir);
    $pid = $portfolioId ?? (!empty($_SESSION['portfolio_id']) ? (int)$_SESSION['portfolio_id'] : 0);
    if ($pid > 0 && str_starts_with($clean, "uploads/p_{$pid}/{$safeSub}/")) {
        return is_file(ROOT_PATH . '/' . $clean);
    }
    if (str_starts_with($clean, "uploads/{$safeSub}/")) {
        return is_file(ROOT_PATH . '/' . $clean);
    }
    return false;
}

/**
 * Secure file upload handler (images / PDFs), isolated per portfolio ID when set.
 *
 * @return array{ok:bool, path?:string, ext?:string, error?:string}
 */
function handle_file_upload(array $file, string $subdir, string $mode = 'image', int $maxBytes = 5242880, ?int $portfolioId = null): array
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

    // Extra sanity check for SVG to reject scriptable elements/handlers
    if ($ext === 'svg') {
        $svgContent = (string)file_get_contents($file['tmp_name']);
        if (preg_match('/<script\b|<foreignObject\b|<animate\b|<set\b|on\w+\s*=|javascript:|data:text\/html/i', $svgContent)) {
            return ['ok' => false, 'error' => 'SVG contains disallowed active content.'];
        }
    }

    $safeSubdir = preg_replace('/[^a-z0-9_-]/i', '', $subdir);
    $scope = current_upload_portfolio_scope($portfolioId);
    $relDir = $scope . $safeSubdir;
    $targetDir = ROOT_PATH . '/uploads/' . $relDir;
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
        'path' => 'uploads/' . $relDir . '/' . $filename,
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
// MULTI-USER SCHEMA MIGRATION, SEEDER & PORTFOLIO DATA LOADERS
// ============================================================

/**
 * Automatically add user_id columns to existing single-user databases without losing data
 */
function ensure_multiuser_schema(PDO $pdo): void
{
    static $checked = false;
    if ($checked) {
        return;
    }
    $checked = true;

    $tables = [
        'site_settings',
        'hero',
        'about',
        'skills',
        'projects',
        'experience',
        'education',
        'certifications',
        'social_links',
        'contact_messages',
    ];

    try {
        $firstAdminId = (int)($pdo->query('SELECT id FROM admins ORDER BY id ASC LIMIT 1')->fetchColumn() ?: 1);

        $col = $pdo->query("SHOW COLUMNS FROM `site_settings` LIKE 'user_id'")->fetch();
        if (!$col) {
            foreach ($tables as $tbl) {
                $hasCol = $pdo->query("SHOW COLUMNS FROM `{$tbl}` LIKE 'user_id'")->fetch();
                if (!$hasCol) {
                    $pdo->exec("ALTER TABLE `{$tbl}` ADD COLUMN `user_id` INT UNSIGNED NOT NULL DEFAULT {$firstAdminId} AFTER `id`");
                    $pdo->exec("ALTER TABLE `{$tbl}` ADD INDEX `idx_{$tbl}_user` (`user_id`)");
                }
            }
        }

        $tplCol = $pdo->query("SHOW COLUMNS FROM `site_settings` LIKE 'active_template'")->fetch();
        if (!$tplCol) {
            $pdo->exec("ALTER TABLE `site_settings` ADD COLUMN `active_template` VARCHAR(60) NOT NULL DEFAULT 'modern-folio' AFTER `show_contact_form`");
        }

        $modCol = $pdo->query("SHOW COLUMNS FROM `site_settings` LIKE 'ui_modern_default'")->fetch();
        if (!$modCol) {
            $pdo->exec("ALTER TABLE `site_settings` ADD COLUMN `ui_modern_default` TINYINT(1) NOT NULL DEFAULT 1 AFTER `active_template`");
            $pdo->exec("UPDATE `site_settings` SET `active_template` = 'modern-folio'");
        }

        $bioCol = $pdo->query("SHOW COLUMNS FROM `about` LIKE 'bio_nodes'")->fetch();
        if (!$bioCol) {
            $pdo->exec("ALTER TABLE `about` ADD COLUMN `bio_nodes` LONGTEXT NULL AFTER `achievements`");
        }

        $qrCol = $pdo->query("SHOW COLUMNS FROM `projects` LIKE 'qr_code_path'")->fetch();
        if (!$qrCol) {
            $pdo->exec("ALTER TABLE `projects` ADD COLUMN `qr_code_path` VARCHAR(255) NOT NULL DEFAULT '' AFTER `live_url`");
        }

        if (!$pdo->query("SHOW TABLES LIKE 'rate_limits'")->fetch()) {
            $pdo->exec(
                'CREATE TABLE IF NOT EXISTS `rate_limits` (
                    `rate_key` VARCHAR(64) NOT NULL,
                    `hits` INT UNSIGNED NOT NULL DEFAULT 1,
                    `expires_at` DATETIME NOT NULL,
                    PRIMARY KEY (`rate_key`),
                    INDEX `idx_rate_exp` (`expires_at`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
            );
        }

        if (!$pdo->query("SHOW TABLES LIKE 'portfolios'")->fetch()) {
            $pdo->exec(
                'CREATE TABLE IF NOT EXISTS `portfolios` (
                    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                    `user_id` INT UNSIGNED NOT NULL,
                    `owner_name` VARCHAR(140) NOT NULL,
                    `slug` VARCHAR(100) NOT NULL,
                    `email` VARCHAR(160) NOT NULL DEFAULT "",
                    `status` ENUM("draft", "published") NOT NULL DEFAULT "published",
                    `published_at` DATETIME NULL DEFAULT NULL,
                    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                    PRIMARY KEY (`id`),
                    UNIQUE KEY `uniq_portfolios_slug` (`slug`),
                    UNIQUE KEY `uniq_portfolios_user` (`user_id`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
            );
        }

        // Add portfolio_id to content tables if missing & backfill existing admins/portfolios
        $pidCheck = $pdo->query("SHOW COLUMNS FROM `hero` LIKE 'portfolio_id'")->fetch();
        if (!$pidCheck) {
            foreach ($tables as $tbl) {
                $hasPid = $pdo->query("SHOW COLUMNS FROM `{$tbl}` LIKE 'portfolio_id'")->fetch();
                if (!$hasPid) {
                    $pdo->exec("ALTER TABLE `{$tbl}` ADD COLUMN `portfolio_id` INT UNSIGNED NOT NULL DEFAULT 1 AFTER `user_id`");
                    $pdo->exec("ALTER TABLE `{$tbl}` ADD INDEX `idx_{$tbl}_portfolio` (`portfolio_id`)");
                }
            }
        }

        // Ensure every existing admin has a linked portfolios row
        $missingAdmins = $pdo->query(
            'SELECT a.id, a.username, a.email, a.full_name FROM admins a LEFT JOIN portfolios p ON p.user_id = a.id WHERE p.id IS NULL'
        )->fetchAll();
        foreach ($missingAdmins as $ma) {
            $owner = trim((string)($ma['full_name'] ?: $ma['username']));
            if (strtolower($owner) === 'portfolio admin' && !empty($ma['username'])) {
                $owner = $ma['username'];
            }
            $slug = generate_unique_portfolio_slug($pdo, $owner, 0);
            $pdo->prepare(
                'INSERT INTO portfolios (user_id, owner_name, slug, email, status, published_at) VALUES (?, ?, ?, ?, "published", NOW())'
            )->execute([(int)$ma['id'], $owner, $slug, (string)$ma['email']]);
            $newPid = (int)$pdo->lastInsertId();
            foreach ($tables as $tbl) {
                $pdo->prepare("UPDATE `{$tbl}` SET portfolio_id = ? WHERE user_id = ?")->execute([$newPid, (int)$ma['id']]);
            }
        }
    } catch (Throwable $e) {
        // Ignore if schema check already satisfied or non-MySQL driver
    }
}

function slugify_portfolio(string $text): string
{
    $s = strtolower(trim($text));
    $s = preg_replace('/[^a-z0-9]+/', '-', $s) ?: '';
    $s = trim($s, '-');
    if (strlen($s) < 2) {
        $s = 'portfolio';
    }
    return substr($s, 0, 75);
}

function generate_unique_portfolio_slug(PDO $pdo, string $ownerName, int $excludePortfolioId = 0): string
{
    $base = slugify_portfolio($ownerName);
    $reserved = ['admin', 'assets', 'uploads', 'config', 'includes', 'templates', 'index', 'about', 'projects', 'contact', 'p', 'install'];
    if (in_array($base, $reserved, true)) {
        $base .= '-folio';
    }

    $candidate = $base;
    $suffix = 2;
    $st = $pdo->prepare('SELECT id FROM portfolios WHERE slug = ? AND id <> ? LIMIT 1');
    while (true) {
        $st->execute([$candidate, $excludePortfolioId]);
        if (!$st->fetchColumn()) {
            return $candidate;
        }
        $candidate = substr($base, 0, 68) . '-' . $suffix;
        $suffix++;
    }
}

function get_portfolio_by_user(PDO $pdo, int $userId): array
{
    ensure_multiuser_schema($pdo);
    $st = $pdo->prepare('SELECT * FROM portfolios WHERE user_id = ? LIMIT 1');
    $st->execute([$userId]);
    $row = $st->fetch();
    if ($row) {
        return $row;
    }
    $stA = $pdo->prepare('SELECT id, username, email, full_name FROM admins WHERE id = ? LIMIT 1');
    $stA->execute([$userId]);
    $adm = $stA->fetch();
    $owner = $adm ? ($adm['full_name'] ?: $adm['username']) : 'Portfolio User';
    $email = $adm ? (string)$adm['email'] : '';
    $slug = generate_unique_portfolio_slug($pdo, (string)$owner, 0);
    $pdo->prepare(
        'INSERT INTO portfolios (user_id, owner_name, slug, email, status, published_at) VALUES (?, ?, ?, ?, "draft", NULL)'
    )->execute([$userId, $owner, $slug, $email]);
    $st->execute([$userId]);
    return $st->fetch() ?: ['id' => 0, 'user_id' => $userId, 'owner_name' => $owner, 'slug' => $slug, 'email' => $email, 'status' => 'draft'];
}

function portfolio_public_url(string $slug, bool $absolute = false, bool $preview = false): string
{
    $path = app_url('p/' . rawurlencode($slug)) . ($preview ? '?preview=1' : '');
    if (!$absolute) {
        return $path;
    }
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'] ?? '';
    return ($host !== '' ? $scheme . '://' . $host : '') . $path;
}

/**
 * Seed starter portfolio content for a newly registered user
 */
function seed_user_portfolio(PDO $pdo, int $userId, string $fullName, string $username, string $email, int $portfolioId = 0): void
{
    ensure_multiuser_schema($pdo);
    if ($portfolioId <= 0) {
        $pRow = get_portfolio_by_user($pdo, $userId);
        $portfolioId = (int)($pRow['id'] ?? 1);
    }

    $pdo->prepare(
        'INSERT INTO site_settings (
            user_id, site_title, site_description, logo_path, nav_pill_text, nav_pill_url,
            contact_heading, contact_intro, contact_email, contact_phone, contact_location,
            footer_copyright, footer_note, show_skills, show_education, show_certifications, show_contact_form, active_template
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1, 1, 1, 1, ?)'
    )->execute([
        $userId,
        $fullName . ' — Portfolio',
        'Personal portfolio of ' . $fullName . ' showcasing projects, experience, skills, education, and certifications.',
        'assets/logo/logo-template.svg',
        "Let's Talk",
        '#contact',
        'Contact',
        "Have a project in mind or want to collaborate? Let's connect.",
        $email,
        '',
        '',
        '© ' . date('Y') . ' ' . $fullName . '. All rights reserved.',
        'Powered by Dynamic PHP Portfolio CMS.',
        'modern-folio',
    ]);

    $pdo->prepare(
        'INSERT INTO hero (
            user_id, greeting_prefix, name, tagline_prefix, headline_before, headline_connector,
            headline_highlight, headline_suffix, subtitle, typing_roles,
            current_role_prefix, current_company, current_company_logo, intro_text,
            profile_image, profile_glow_image, resume_path, cta_text, cta_url
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    )->execute([
        $userId,
        'Hello! I Am',
        $fullName,
        'A Developer who',
        'Judges a book',
        'by its',
        'cover',
        '...',
        'Because if the cover does not impress you what else can?',
        json_encode(['Software Developer', 'Full-Stack Engineer', 'UI/UX Designer'], JSON_UNESCAPED_UNICODE),
        "Currently, I'm a Software Developer at",
        'My Studio',
        '',
        'A passionate developer and designer crafting meaningful, accessible digital products. Edit these details or import your resume inside your Admin Dashboard.',
        'assets/images/me.png',
        'assets/images/me-glow.png',
        '',
        '',
        '',
    ]);

    $starterNodes = json_encode([
        ['title' => 'Identity & Direction', 'tag' => 'Core Focus', 'items' => ['Passionate about human-centered interfaces and scalable applications']],
        ['title' => 'Engineering Approach', 'tag' => 'Workflow', 'items' => ['Clean architecture, modular code, and continuous learning']],
        ['title' => 'Goals & Collaboration', 'tag' => 'Open to Work', 'items' => ['Looking to collaborate on impactful digital products']],
    ], JSON_UNESCAPED_UNICODE);

    $pdo->prepare(
        'INSERT INTO about (
            user_id, headline_prefix, headline_highlight, headline_subtext,
            description, profile_image, illustration_image, education_summary, achievements, bio_nodes
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    )->execute([
        $userId,
        "I'm currently looking to join a",
        'cross-functional team',
        "that values improving people's lives through accessible design",
        'Passionate about crafting human-centered interfaces and scalable applications. Update this section manually or auto-fill it from your resume.',
        'assets/images/me.png',
        'assets/images/illustration.png',
        'Update your education details in the Education tab.',
        'Add your key achievements here or import from your resume.',
        $starterNodes,
    ]);

    $pdo->prepare(
        'INSERT INTO experience (user_id, title, company_name, role, duration, description, logo_path, learn_more_url, sort_order, is_active) VALUES
         (?, ?, ?, ?, ?, ?, ?, ?, 1, 1),
         (?, ?, ?, ?, ?, ?, ?, ?, 2, 1)'
    )->execute([
        $userId, 'Full-Stack Web Platform', 'Tech Studio', 'Software Developer', '2024 - Present', 'Built responsive web applications, REST APIs, and database-driven dashboards.', 'assets/cards/card-1.png', '#lab',
        $userId, 'Product & UI/UX Design', 'DesignHub', 'UI/UX Designer', '2023 - 2024', 'Designed modular component systems and user-friendly interfaces.', 'assets/cards/card-2.png', '#lab',
    ]);

    $pdo->prepare(
        'INSERT INTO projects (user_id, title, category, overview, description, thumbnail, technologies, github_url, live_url, is_featured, sort_order, is_active)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 1, 1, 1)'
    )->execute([
        $userId,
        'Featured Portfolio Project',
        'Featured Project',
        'Sample showcase project — replace with your own work.',
        'Add your own projects manually or via Resume Import in your Admin Dashboard.',
        'assets/projects/project-1.png',
        'PHP, MySQL, JavaScript, CSS3',
        'https://github.com/',
        '#contact',
    ]);

    $pdo->prepare(
        'INSERT INTO skills (user_id, name, category, icon_path, proficiency, sort_order, is_active) VALUES
         (?, ?, ?, "", 90, 1, 1),
         (?, ?, ?, "", 88, 2, 1),
         (?, ?, ?, "", 85, 3, 1)'
    )->execute([
        $userId, 'HTML5, CSS3 & UI Design', 'Frontend',
        $userId, 'JavaScript', 'Languages',
        $userId, 'PHP & MySQL', 'Backend',
    ]);

    $pdo->prepare(
        'INSERT INTO education (user_id, institution, university, degree, branch, academic_year, grade, description, sort_order, is_active)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1, 1)'
    )->execute([
        $userId,
        'Your College / Institute',
        'Your University',
        'Bachelor of Technology (B.Tech)',
        'Computer Science',
        '2021 - 2025',
        '8.5 CGPA',
        'Update your education details from Admin -> Education.',
    ]);

    $pdo->prepare(
        'INSERT INTO social_links (user_id, portfolio_id, platform, url, icon_path, icon_key, sort_order, is_active) VALUES
         (?, ?, ?, ?, "", ?, 1, 1),
         (?, ?, ?, ?, "", ?, 2, 1)'
    )->execute([
        $userId, $portfolioId, 'GitHub', 'https://github.com/', 'github',
        $userId, $portfolioId, 'LinkedIn', 'https://linkedin.com/', 'linkedin',
    ]);

    foreach (['site_settings', 'hero', 'about', 'skills', 'projects', 'experience', 'education'] as $tbl) {
        $pdo->prepare("UPDATE `{$tbl}` SET portfolio_id = ? WHERE user_id = ?")->execute([$portfolioId, $userId]);
    }
}

function client_ip_address(): string
{
    $ip = (string)($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1');
    return trim($ip) !== '' ? trim($ip) : '127.0.0.1';
}

/**
 * Simple DB-backed sliding rate limiter (returns true if request is within limit, false if blocked).
 */
function check_rate_limit(PDO $pdo, string $bucket, int $maxHits, int $windowSeconds, bool $consume = true): bool
{
    ensure_multiuser_schema($pdo);
    $key = hash('sha256', $bucket . '|' . client_ip_address());
    $now = date('Y-m-d H:i:s');
    try {
        $st = $pdo->prepare('SELECT hits, expires_at FROM rate_limits WHERE rate_key = ? LIMIT 1');
        $st->execute([$key]);
        $row = $st->fetch();
        if (!$row || $row['expires_at'] <= $now) {
            if ($consume) {
                $exp = date('Y-m-d H:i:s', time() + $windowSeconds);
                $pdo->prepare('REPLACE INTO rate_limits (rate_key, hits, expires_at) VALUES (?, 1, ?)')->execute([$key, $exp]);
            }
            return true;
        }
        $hits = (int)$row['hits'];
        if ($hits >= $maxHits) {
            return false;
        }
        if ($consume) {
            $pdo->prepare('UPDATE rate_limits SET hits = hits + 1 WHERE rate_key = ?')->execute([$key]);
        }
        return true;
    } catch (Throwable $e) {
        return true;
    }
}

function reset_rate_limit(PDO $pdo, string $bucket): void
{
    $key = hash('sha256', $bucket . '|' . client_ip_address());
    try {
        $pdo->prepare('DELETE FROM rate_limits WHERE rate_key = ?')->execute([$key]);
    } catch (Throwable $e) {
    }
}

/**
 * Resolve which user's public portfolio is being viewed (?slug=... from /p/{slug} or legacy ?u=username)
 * Enforces published visibility: drafts return not_found=true unless the logged-in owner passes ?preview=1.
 *
 * @return array{id:int, portfolio_id:int, slug:string, status:string, username:string, full_name:string, not_found?:bool, is_preview?:bool, platform_landing?:bool}
 */
function resolve_public_portfolio_owner(PDO $pdo): array
{
    ensure_multiuser_schema($pdo);
    $slugParam = strtolower(trim((string)($_GET['slug'] ?? '')));
    $userParam = trim((string)($_GET['u'] ?? ''));
    $isPreviewReq = !empty($_GET['preview']);
    $loggedAdminId = !empty($_SESSION['admin_id']) ? (int)$_SESSION['admin_id'] : 0;

    if ($slugParam !== '' || $userParam !== '') {
        if ($slugParam !== '') {
            $st = $pdo->prepare(
                'SELECT a.id, a.username, a.full_name, p.id AS portfolio_id, p.slug, p.owner_name, p.status
                 FROM portfolios p
                 INNER JOIN admins a ON a.id = p.user_id
                 WHERE p.slug = ? LIMIT 1'
            );
            $st->execute([$slugParam]);
        } else {
            $st = $pdo->prepare(
                'SELECT a.id, a.username, a.full_name, p.id AS portfolio_id, p.slug, p.owner_name, p.status
                 FROM admins a
                 INNER JOIN portfolios p ON p.user_id = a.id
                 WHERE a.username = ? OR p.slug = ? LIMIT 1'
            );
            $st->execute([$userParam, strtolower($userParam)]);
        }
        $row = $st->fetch();
        if (!$row) {
            return [
                'id'           => 0,
                'portfolio_id' => 0,
                'slug'         => $slugParam !== '' ? $slugParam : $userParam,
                'status'       => 'missing',
                'username'     => $userParam !== '' ? $userParam : $slugParam,
                'full_name'    => '',
                'not_found'    => true,
                'is_preview'   => false,
            ];
        }

        $isOwnerPreview = $isPreviewReq && $loggedAdminId > 0 && $loggedAdminId === (int)$row['id'];
        if (($row['status'] ?? 'draft') !== 'published' && !$isOwnerPreview) {
            return [
                'id'           => 0,
                'portfolio_id' => (int)$row['portfolio_id'],
                'slug'         => (string)$row['slug'],
                'status'       => (string)$row['status'],
                'username'     => (string)$row['username'],
                'full_name'    => '',
                'not_found'    => true,
                'is_preview'   => false,
            ];
        }

        return [
            'id'           => (int)$row['id'],
            'portfolio_id' => (int)$row['portfolio_id'],
            'slug'         => (string)$row['slug'],
            'status'       => (string)$row['status'],
            'username'     => (string)$row['username'],
            'full_name'    => (string)($row['owner_name'] ?: $row['full_name']),
            'not_found'    => false,
            'is_preview'   => ($row['status'] !== 'published') && $isOwnerPreview,
        ];
    }

    $row = $pdo->query(
        'SELECT a.id, a.username, a.full_name, p.id AS portfolio_id, p.slug, p.owner_name, p.status
         FROM portfolios p
         INNER JOIN admins a ON a.id = p.user_id
         WHERE p.status = "published"
         ORDER BY p.id ASC LIMIT 1'
    )->fetch();
    if ($row) {
        return [
            'id'           => (int)$row['id'],
            'portfolio_id' => (int)$row['portfolio_id'],
            'slug'         => (string)$row['slug'],
            'status'       => (string)$row['status'],
            'username'     => (string)$row['username'],
            'full_name'    => (string)($row['owner_name'] ?: $row['full_name']),
            'not_found'    => false,
            'is_preview'   => false,
        ];
    }

    return [
        'id'               => 0,
        'portfolio_id'     => 0,
        'slug'             => '',
        'status'           => 'draft',
        'username'         => '',
        'full_name'        => '',
        'not_found'        => false,
        'platform_landing' => true,
    ];
}

function get_site_settings(PDO $pdo, int $userId = 1): array
{
    ensure_multiuser_schema($pdo);
    $st = $pdo->prepare('SELECT * FROM site_settings WHERE user_id = ? ORDER BY id ASC LIMIT 1');
    $st->execute([$userId]);
    $row = $st->fetch();
    if (!$row && $userId === 1) {
        $row = $pdo->query('SELECT * FROM site_settings ORDER BY id ASC LIMIT 1')->fetch();
    }
    return $row ?: [];
}

function get_hero(PDO $pdo, int $userId = 1): array
{
    ensure_multiuser_schema($pdo);
    $st = $pdo->prepare('SELECT * FROM hero WHERE user_id = ? ORDER BY id ASC LIMIT 1');
    $st->execute([$userId]);
    return $st->fetch() ?: [];
}

function get_about(PDO $pdo, int $userId = 1): array
{
    ensure_multiuser_schema($pdo);
    $st = $pdo->prepare('SELECT * FROM about WHERE user_id = ? ORDER BY id ASC LIMIT 1');
    $st->execute([$userId]);
    return $st->fetch() ?: [];
}

function get_skills(PDO $pdo, bool $onlyActive = true, int $userId = 1): array
{
    ensure_multiuser_schema($pdo);
    $sql = 'SELECT * FROM skills WHERE user_id = ?' . ($onlyActive ? ' AND is_active = 1' : '') . ' ORDER BY sort_order ASC, id ASC';
    $st = $pdo->prepare($sql);
    $st->execute([$userId]);
    return $st->fetchAll();
}

function get_projects(PDO $pdo, bool $onlyActive = true, int $userId = 1): array
{
    ensure_multiuser_schema($pdo);
    $sql = 'SELECT * FROM projects WHERE user_id = ?' . ($onlyActive ? ' AND is_active = 1' : '') . ' ORDER BY sort_order ASC, id ASC';
    $st = $pdo->prepare($sql);
    $st->execute([$userId]);
    $projects = $st->fetchAll();
    if (!$projects) {
        return [];
    }

    $ids = array_map(fn($p) => (int)$p['id'], $projects);
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $imgStmt = $pdo->prepare("SELECT * FROM project_images WHERE project_id IN ({$placeholders}) ORDER BY sort_order ASC, id ASC");
    $imgStmt->execute($ids);
    $imagesByProject = [];
    foreach ($imgStmt->fetchAll() as $img) {
        $imagesByProject[(int)$img['project_id']][] = $img;
    }

    foreach ($projects as &$proj) {
        $proj['gallery'] = $imagesByProject[(int)$proj['id']] ?? [];
    }
    return $projects;
}

function get_experience(PDO $pdo, bool $onlyActive = true, int $userId = 1): array
{
    ensure_multiuser_schema($pdo);
    $sql = 'SELECT * FROM experience WHERE user_id = ?' . ($onlyActive ? ' AND is_active = 1' : '') . ' ORDER BY sort_order ASC, id ASC';
    $st = $pdo->prepare($sql);
    $st->execute([$userId]);
    return $st->fetchAll();
}

function get_education(PDO $pdo, bool $onlyActive = true, int $userId = 1): array
{
    ensure_multiuser_schema($pdo);
    $sql = 'SELECT * FROM education WHERE user_id = ?' . ($onlyActive ? ' AND is_active = 1' : '') . ' ORDER BY sort_order ASC, id ASC';
    $st = $pdo->prepare($sql);
    $st->execute([$userId]);
    return $st->fetchAll();
}

function get_certifications(PDO $pdo, bool $onlyActive = true, int $userId = 1): array
{
    ensure_multiuser_schema($pdo);
    $sql = 'SELECT * FROM certifications WHERE user_id = ?' . ($onlyActive ? ' AND is_active = 1' : '') . ' ORDER BY sort_order ASC, id ASC';
    $st = $pdo->prepare($sql);
    $st->execute([$userId]);
    return $st->fetchAll();
}

function get_social_links(PDO $pdo, bool $onlyActive = true, int $userId = 1): array
{
    ensure_multiuser_schema($pdo);
    $sql = 'SELECT * FROM social_links WHERE user_id = ?' . ($onlyActive ? ' AND is_active = 1' : '') . ' ORDER BY sort_order ASC, id ASC';
    $st = $pdo->prepare($sql);
    $st->execute([$userId]);
    return $st->fetchAll();
}

/**
 * Map a skill name + proficiency score to a structured portfolio category.
 * Mode 'smart' detects technology domain first and falls back to proficiency tiers;
 * mode 'proficiency_tier' groups purely by proficiency level.
 */
function categorize_skill_auto(string $skillName, int $proficiency = 80, string $mode = 'smart'): string
{
    $prof = max(1, min(100, $proficiency));

    if ($mode === 'proficiency_tier') {
        if ($prof >= 90) {
            return 'Expert (90-100%)';
        }
        if ($prof >= 75) {
            return 'Advanced (75-89%)';
        }
        if ($prof >= 50) {
            return 'Intermediate (50-74%)';
        }
        return 'Foundational (<50%)';
    }

    $lower = strtolower(trim($skillName));

    $exactMap = [
        'generative ai' => 'Generative AI & Agentic AI',
        'genai' => 'Generative AI & Agentic AI',
        'agentic ai' => 'Generative AI & Agentic AI',
        'ai agents' => 'Generative AI & Agentic AI',
        'llm' => 'Generative AI & Agentic AI',
        'llms' => 'Generative AI & Agentic AI',
        'rag' => 'Generative AI & Agentic AI',
        'mcp' => 'Generative AI & Agentic AI',
        'openai' => 'Generative AI & Agentic AI',
        'chatgpt' => 'Generative AI & Agentic AI',
        'claude' => 'Generative AI & Agentic AI',
        'anthropic' => 'Generative AI & Agentic AI',
        'gemini' => 'Generative AI & Agentic AI',
        'langchain' => 'Generative AI & Agentic AI',
        'langgraph' => 'Generative AI & Agentic AI',
        'llamaindex' => 'Generative AI & Agentic AI',
        'crewai' => 'Generative AI & Agentic AI',
        'autogen' => 'Generative AI & Agentic AI',
        'ollama' => 'Generative AI & Agentic AI',
        'hugging face' => 'Generative AI & Agentic AI',
        'huggingface' => 'Generative AI & Agentic AI',
        'prompt engineering' => 'Generative AI & Agentic AI',
        'pinecone' => 'Generative AI & Agentic AI',
        'chromadb' => 'Generative AI & Agentic AI',
        'chroma' => 'Generative AI & Agentic AI',
        'faiss' => 'Generative AI & Agentic AI',
        'vector database' => 'Generative AI & Agentic AI',
        'vector db' => 'Generative AI & Agentic AI',

        'machine learning' => 'AI & Machine Learning',
        'deep learning' => 'AI & Machine Learning',
        'ml' => 'AI & Machine Learning',
        'dl' => 'AI & Machine Learning',
        'ai' => 'AI & Machine Learning',
        'nlp' => 'AI & Machine Learning',
        'computer vision' => 'AI & Machine Learning',
        'neural networks' => 'AI & Machine Learning',
        'pytorch' => 'AI & Machine Learning',
        'tensorflow' => 'AI & Machine Learning',
        'scikit-learn' => 'AI & Machine Learning',
        'sklearn' => 'AI & Machine Learning',
        'keras' => 'AI & Machine Learning',
        'xgboost' => 'AI & Machine Learning',
        'lightgbm' => 'AI & Machine Learning',
        'opencv' => 'AI & Machine Learning',
        'yolo' => 'AI & Machine Learning',
        'transformers' => 'AI & Machine Learning',
        'mlflow' => 'AI & Machine Learning',
        'onnx' => 'AI & Machine Learning',

        'data science' => 'Data Science & Libraries',
        'data analysis' => 'Data Science & Libraries',
        'data analytics' => 'Data Science & Libraries',
        'data visualization' => 'Data Science & Libraries',
        'pandas' => 'Data Science & Libraries',
        'numpy' => 'Data Science & Libraries',
        'matplotlib' => 'Data Science & Libraries',
        'seaborn' => 'Data Science & Libraries',
        'plotly' => 'Data Science & Libraries',
        'scipy' => 'Data Science & Libraries',
        'jupyter' => 'Data Science & Libraries',
        'power bi' => 'Data Science & Libraries',
        'tableau' => 'Data Science & Libraries',
        'statistics' => 'Data Science & Libraries',
        'excel' => 'Data Science & Libraries',
        'etl' => 'Data Science & Libraries',

        'python' => 'Programming Languages',
        'javascript' => 'Programming Languages',
        'js' => 'Programming Languages',
        'typescript' => 'Programming Languages',
        'ts' => 'Programming Languages',
        'php' => 'Programming Languages',
        'java' => 'Programming Languages',
        'c' => 'Programming Languages',
        'c++' => 'Programming Languages',
        'cpp' => 'Programming Languages',
        'c#' => 'Programming Languages',
        'go' => 'Programming Languages',
        'golang' => 'Programming Languages',
        'rust' => 'Programming Languages',
        'kotlin' => 'Programming Languages',
        'swift' => 'Programming Languages',
        'r' => 'Programming Languages',
        'sql' => 'Programming Languages',
        'bash' => 'Programming Languages',
        'shell' => 'Programming Languages',
        'ruby' => 'Programming Languages',
        'dart' => 'Programming Languages',

        'html' => 'Frontend',
        'html5' => 'Frontend',
        'css' => 'Frontend',
        'css3' => 'Frontend',
        'react' => 'Frontend',
        'react.js' => 'Frontend',
        'reactjs' => 'Frontend',
        'next.js' => 'Frontend',
        'nextjs' => 'Frontend',
        'vue' => 'Frontend',
        'vue.js' => 'Frontend',
        'angular' => 'Frontend',
        'svelte' => 'Frontend',
        'tailwind' => 'Frontend',
        'tailwind css' => 'Frontend',
        'tailwindcss' => 'Frontend',
        'bootstrap' => 'Frontend',
        'sass' => 'Frontend',
        'scss' => 'Frontend',
        'jquery' => 'Frontend',
        'gsap' => 'Frontend',
        'three.js' => 'Frontend',
        'framer motion' => 'Frontend',

        'node.js' => 'Backend',
        'nodejs' => 'Backend',
        'express' => 'Backend',
        'express.js' => 'Backend',
        'flask' => 'Backend',
        'fastapi' => 'Backend',
        'django' => 'Backend',
        'laravel' => 'Backend',
        'spring boot' => 'Backend',
        'nestjs' => 'Backend',
        'graphql' => 'Backend',
        'rest api' => 'Backend',
        'apis' => 'Backend',
        'streamlit' => 'Backend',

        'mysql' => 'Databases',
        'postgresql' => 'Databases',
        'postgres' => 'Databases',
        'mongodb' => 'Databases',
        'sqlite' => 'Databases',
        'redis' => 'Databases',
        'supabase' => 'Databases',
        'firebase' => 'Databases',
        'mariadb' => 'Databases',
        'oracle' => 'Databases',
        'dynamodb' => 'Databases',

        'aws' => 'Cloud & DevOps',
        'azure' => 'Cloud & DevOps',
        'gcp' => 'Cloud & DevOps',
        'google cloud' => 'Cloud & DevOps',
        'docker' => 'Cloud & DevOps',
        'kubernetes' => 'Cloud & DevOps',
        'git' => 'Cloud & DevOps',
        'github' => 'Cloud & DevOps',
        'gitlab' => 'Cloud & DevOps',
        'ci/cd' => 'Cloud & DevOps',
        'linux' => 'Cloud & DevOps',
        'nginx' => 'Cloud & DevOps',
        'apache' => 'Cloud & DevOps',
        'vercel' => 'Cloud & DevOps',
        'netlify' => 'Cloud & DevOps',
        'railway' => 'Cloud & DevOps',
        'terraform' => 'Cloud & DevOps',
        'vs code' => 'Cloud & DevOps',
        'postman' => 'Cloud & DevOps',

        'figma' => 'Design & Prototyping',
        'ui/ux' => 'Design & Prototyping',
        'ui ux' => 'Design & Prototyping',
        'canva' => 'Design & Prototyping',
        'photoshop' => 'Design & Prototyping',
        'illustrator' => 'Design & Prototyping',
        'adobe xd' => 'Design & Prototyping',
    ];

    if (isset($exactMap[$lower])) {
        return $exactMap[$lower];
    }

    foreach ($exactMap as $kw => $cat) {
        if (strlen($kw) >= 3 && preg_match('/\b' . preg_quote($kw, '/') . '\b/i', $lower)) {
            return $cat;
        }
    }

    if ($prof >= 90) {
        return 'Core Mastery (90-100%)';
    }
    if ($prof >= 75) {
        return 'Proficient Stack (75-89%)';
    }
    return 'Working Knowledge (<75%)';
}

/**
 * Parse a bulk string of skills + proficiencies (e.g. "Python 95, React: 85%, MySQL - 80")
 * and automatically categorize each entry while preserving proficiency sorting.
 *
 * @return array<int, array{name:string, category:string, proficiency:int}>
 */
function parse_bulk_skills_with_proficiency(string $rawText, int $defaultProficiency = 80, string $mode = 'smart'): array
{
    $defaultProficiency = max(1, min(100, $defaultProficiency));
    $normalized = str_replace(["\r\n", "\r"], "\n", trim($rawText));
    if ($normalized === '') {
        return [];
    }

    $parsed = [];
    $seen = [];

    foreach (explode("\n", $normalized) as $line) {
        $line = trim($line);
        if ($line === '') {
            continue;
        }

        // Support optional line prefix "CategoryName: skill1 90, skill2 85" ONLY when multiple comma items follow
        $explicitCat = '';
        if (preg_match('/^([A-Za-z0-9\s&\/+\-]{2,36}):\s*(.+,.+)$/', $line, $catMatch)) {
            $explicitCat = trim($catMatch[1]);
            $line = trim($catMatch[2]);
        }

        $tokens = preg_split('/\s*[,;|•]+\s*/', $line) ?: [];
        foreach ($tokens as $tok) {
            $tok = trim($tok, " \t\n\r\0\x0B-*");
            if ($tok === '') {
                continue;
            }

            $prof = $defaultProficiency;
            $name = $tok;

            // Formats: "Python 95%", "Python: 95", "Python - 95%", "Python (95%)", "95% Python"
            if (preg_match('/^(.+?)\s*(?:[:=\-–—|]|\()\s*(\d{1,3})\s*%?\s*\)?$/', $tok, $m)) {
                $name = trim($m[1]);
                $prof = (int)$m[2];
            } elseif (preg_match('/^(.+?)\s+(\d{1,3})\s*%?$/', $tok, $m)) {
                $name = trim($m[1]);
                $prof = (int)$m[2];
            } elseif (preg_match('/^(\d{1,3})\s*%?\s*(?:[:=\-–—|]\s*)?(.+)$/', $tok, $m)) {
                $prof = (int)$m[1];
                $name = trim($m[2]);
            }

            $name = trim($name, " \t\n\r\0\x0B:-–—|,.;");
            if ($name === '' || mb_strlen($name) > 95) {
                continue;
            }
            $prof = max(1, min(100, $prof));

            $key = strtolower($name);
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;

            $category = ($mode === 'proficiency_tier')
                ? categorize_skill_auto($name, $prof, 'proficiency_tier')
                : ($explicitCat !== '' ? mb_substr($explicitCat, 0, 75) : categorize_skill_auto($name, $prof, 'smart'));

            $parsed[] = [
                'name'        => $name,
                'category'    => $category,
                'proficiency' => $prof,
            ];
        }
    }

    // Order within batch by highest proficiency first while keeping stable grouping
    usort($parsed, static fn(array $a, array $b): int => $b['proficiency'] <=> $a['proficiency']);
    return $parsed;
}
