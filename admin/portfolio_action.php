<?php
/**
 * Admin Portfolio Lifecycle Actions: Publish, Save as Draft / Unpublish, Update Slug, Delete Portfolio
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
$currentAdmin = require_admin_auth(false);
$pdo = getDB();
$uid = (int)$currentAdmin['id'];
$portfolio = get_portfolio_by_user($pdo, $uid);
$pid = (int)$portfolio['id'];

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . app_url('admin/dashboard.php'));
    exit;
}

if (!verify_csrf()) {
    set_flash('error', 'Invalid CSRF token.');
    header('Location: ' . app_url('admin/dashboard.php'));
    exit;
}

$action = (string)($_POST['action'] ?? '');

if ($action === 'publish') {
    $hero = get_hero($pdo, $uid);
    $settings = get_site_settings($pdo, $uid);
    $ownerName = trim((string)($hero['name'] ?? ($portfolio['owner_name'] ?? '')));
    $introText = trim((string)($hero['intro_text'] ?? ''));
    $email = trim((string)($settings['contact_email'] ?? ($portfolio['email'] ?? '')));

    if ($ownerName === '' || $introText === '') {
        set_flash('error', 'Please complete your Name and Introduction in Hero Section before publishing.');
        header('Location: ' . app_url('admin/hero.php'));
        exit;
    }
    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        set_flash('error', 'Please enter a valid Public Email in Website Settings before publishing.');
        header('Location: ' . app_url('admin/settings.php'));
        exit;
    }

    $requestedSlug = trim((string)($_POST['custom_slug'] ?? ($portfolio['slug'] ?? '')));
    $slugBase = $requestedSlug !== '' ? $requestedSlug : $ownerName;
    $finalSlug = generate_unique_portfolio_slug($pdo, $slugBase, $pid);

    $pdo->prepare(
        'UPDATE portfolios SET owner_name = ?, slug = ?, email = ?, status = "published", published_at = COALESCE(published_at, NOW()) WHERE id = ? AND user_id = ?'
    )->execute([mb_substr($ownerName, 0, 140), $finalSlug, $email, $pid, $uid]);

    $_SESSION['portfolio_slug'] = $finalSlug;
    log_activity($pdo, $uid, 'Publish', 'Portfolio', 'Published portfolio at /p/' . $finalSlug);
    set_flash('success', 'Portfolio published! Live at ' . portfolio_public_url($finalSlug));
    header('Location: ' . app_url('admin/dashboard.php'));
    exit;
}

if ($action === 'save_draft' || $action === 'unpublish') {
    $pdo->prepare('UPDATE portfolios SET status = "draft" WHERE id = ? AND user_id = ?')->execute([$pid, $uid]);
    log_activity($pdo, $uid, 'Unpublish', 'Portfolio', 'Saved portfolio as private draft (/p/' . ($portfolio['slug'] ?? '') . ')');
    set_flash('success', 'Portfolio saved as Draft. Public visitors will now see 404 until you publish again.');
    header('Location: ' . app_url('admin/dashboard.php'));
    exit;
}

if ($action === 'update_slug') {
    $rawSlug = trim((string)($_POST['custom_slug'] ?? ''));
    if ($rawSlug === '') {
        set_flash('error', 'Please enter a URL slug.');
        header('Location: ' . app_url('admin/dashboard.php'));
        exit;
    }
    $newSlug = generate_unique_portfolio_slug($pdo, $rawSlug, $pid);
    $pdo->prepare('UPDATE portfolios SET slug = ? WHERE id = ? AND user_id = ?')->execute([$newSlug, $pid, $uid]);
    $_SESSION['portfolio_slug'] = $newSlug;
    log_activity($pdo, $uid, 'Update', 'Portfolio', 'Updated portfolio URL slug to /p/' . $newSlug);
    set_flash('success', 'Portfolio URL updated to /p/' . $newSlug);
    header('Location: ' . app_url('admin/dashboard.php'));
    exit;
}

if ($action === 'delete_portfolio') {
    $pdo->beginTransaction();
    try {
        $imgs = $pdo->prepare('SELECT pi.image_path FROM project_images pi INNER JOIN projects p ON pi.project_id = p.id WHERE p.user_id = ?');
        $imgs->execute([$uid]);
        foreach ($imgs->fetchAll() as $im) {
            delete_uploaded_file($im['image_path'] ?? '');
        }
        foreach ([
            'hero' => ['profile_image', 'resume_path'],
            'about' => ['profile_image'],
            'skills' => ['icon_path'],
            'projects' => ['thumbnail', 'qr_code_path'],
            'experience' => ['logo_path'],
            'certifications' => ['file_path'],
            'site_settings' => ['logo_path'],
            'social_links' => ['icon_path'],
        ] as $tbl => $cols) {
            $stFiles = $pdo->prepare('SELECT ' . implode(',', $cols) . " FROM `{$tbl}` WHERE user_id = ?");
            $stFiles->execute([$uid]);
            foreach ($stFiles->fetchAll() as $row) {
                foreach ($cols as $c) {
                    delete_uploaded_file($row[$c] ?? '');
                }
            }
        }

        // Remove scoped directory uploads/p_<id> if empty/remaining
        $scopeDir = ROOT_PATH . '/uploads/p_' . $pid;
        if (is_dir($scopeDir)) {
            $it = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($scopeDir, RecursiveDirectoryIterator::SKIP_DOTS),
                RecursiveIteratorIterator::CHILD_FIRST
            );
            foreach ($it as $entry) {
                $entry->isDir() ? @rmdir($entry->getPathname()) : @unlink($entry->getPathname());
            }
            @rmdir($scopeDir);
        }

        foreach (['site_settings', 'hero', 'about', 'skills', 'projects', 'experience', 'education', 'certifications', 'social_links', 'contact_messages'] as $t) {
            $pdo->prepare("DELETE FROM `{$t}` WHERE user_id = ?")->execute([$uid]);
        }
        $pdo->prepare('DELETE FROM portfolios WHERE id = ? AND user_id = ?')->execute([$pid, $uid]);
        $pdo->prepare('DELETE FROM activity_logs WHERE admin_id = ?')->execute([$uid]);
        $pdo->prepare('DELETE FROM admins WHERE id = ?')->execute([$uid]);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        set_flash('error', 'Could not delete portfolio right now.');
        header('Location: ' . app_url('admin/dashboard.php'));
        exit;
    }

    logout_admin();
    header('Location: ' . app_url('admin/register.php?deleted=1'));
    exit;
}

header('Location: ' . app_url('admin/dashboard.php'));
exit;
