<?php
/**
 * Shared Admin Layout Header & Sidebar — Synced with modern-folio Design System
 * Expects $pageTitle (string) and $activeNav (string)
 */

declare(strict_types=1);

require_once __DIR__ . '/auth.php';
$currentAdmin = $currentAdmin ?? require_admin_auth(false);
$pdo = $pdo ?? getDB();

$unreadCount = 0;
$navPortfolio = ['slug' => $currentAdmin['portfolio_slug'] ?? $currentAdmin['username'], 'status' => 'draft'];
try {
    ensure_multiuser_schema($pdo);
    $stUnread = $pdo->prepare('SELECT COUNT(*) FROM contact_messages WHERE user_id = ? AND is_read = 0');
    $stUnread->execute([$currentAdmin['id']]);
    $unreadCount = (int)$stUnread->fetchColumn();
    $navPortfolio = get_portfolio_by_user($pdo, (int)$currentAdmin['id']);
} catch (Throwable $e) {
    $unreadCount = 0;
}
$navSlug = (string)($navPortfolio['slug'] ?? $currentAdmin['username']);
$navIsPublished = ($navPortfolio['status'] ?? 'draft') === 'published';
$navPreviewHref = portfolio_public_url($navSlug, false, !$navIsPublished);

$pageTitle = $pageTitle ?? 'Dashboard';
$activeNav = $activeNav ?? 'dashboard';

$navItems = [
    ['num' => '01', 'key' => 'dashboard',      'label' => 'Dashboard',        'href' => 'admin/dashboard.php'],
    ['num' => '02', 'key' => 'resume_import',  'label' => 'Import Resume',    'href' => 'admin/resume_import.php'],
    ['num' => '03', 'key' => 'hero',           'label' => 'Hero Section',     'href' => 'admin/hero.php'],
    ['num' => '04', 'key' => 'about',          'label' => 'About',            'href' => 'admin/about.php'],
    ['num' => '05', 'key' => 'skills',         'label' => 'Skills',           'href' => 'admin/skills.php'],
    ['num' => '06', 'key' => 'projects',       'label' => 'Projects',         'href' => 'admin/projects.php'],
    ['num' => '07', 'key' => 'experience',     'label' => 'Experience',       'href' => 'admin/experience.php'],
    ['num' => '08', 'key' => 'education',      'label' => 'Education',        'href' => 'admin/education.php'],
    ['num' => '09', 'key' => 'certifications', 'label' => 'Certifications',   'href' => 'admin/certificates.php'],
    ['num' => '10', 'key' => 'social',         'label' => 'Social Links',     'href' => 'admin/social.php'],
    ['num' => '11', 'key' => 'messages',       'label' => 'Contact Messages', 'href' => 'admin/messages.php', 'badge' => $unreadCount],
    ['num' => '12', 'key' => 'settings',       'label' => 'Website Settings', 'href' => 'admin/settings.php'],
];
?>
<!DOCTYPE html>
<html lang="en" data-theme="dark">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="csrf-token" content="<?= e(csrf_token()) ?>">
  <meta name="reorder-url" content="<?= e(app_url('admin/ajax/reorder.php')) ?>">
  <meta name="process-image-url" content="<?= e(app_url('admin/ajax/process_image.php')) ?>">
  <title><?= e($pageTitle) ?> — Portfolio CMS</title>
  <script>
    (function () {
      try {
        var t = localStorage.getItem('mf_theme') || 'dark';
        document.documentElement.setAttribute('data-theme', t === 'light' ? 'light' : 'dark');
      } catch (_) {}
    })();
  </script>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Geist+Mono:wght@400;500;600;700&family=Geist:wght@400;500;600;700;800&family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="<?= e(asset_url('assets/css/admin.css')) ?>">
</head>
<body class="admin-body">
<div class="admin-layout">
  <aside class="admin-sidebar" id="adminSidebar">
    <div class="sidebar-brand">
      <a href="<?= e(app_url('admin/dashboard.php')) ?>" class="brand-title">
        <span class="brand-mark">P</span>
        <span>Portfolio CMS</span>
      </a>
      <span class="brand-badge">Studio</span>
    </div>
    <ul class="sidebar-nav">
      <?php foreach ($navItems as $item): ?>
        <li>
          <a href="<?= e(app_url($item['href'])) ?>" class="<?= $activeNav === $item['key'] ? 'active' : '' ?>">
            <span class="nav-left">
              <span class="nav-num"><?= e($item['num']) ?></span>
              <span><?= e($item['label']) ?></span>
            </span>
            <?php if (!empty($item['badge'])): ?>
              <span class="nav-badge"><?= (int)$item['badge'] ?></span>
            <?php endif; ?>
          </a>
        </li>
      <?php endforeach; ?>
      <li class="nav-divider"></li>
      <li>
        <a href="<?= e(app_url('admin/logout.php')) ?>">
          <span class="nav-left">
            <span class="nav-num">&larr;</span>
            <span>Logout</span>
          </span>
        </a>
      </li>
    </ul>
  </aside>

  <div class="admin-main">
    <header class="admin-topbar">
      <div class="topbar-left">
        <button type="button" class="mobile-menu-btn" id="mobileMenuBtn" aria-label="Toggle Menu">&#9776;</button>
        <h1 class="topbar-title"><?= e($pageTitle) ?></h1>
      </div>
      <div class="topbar-actions">
        <span class="admin-pill" title="Live Local Time">
          <span class="admin-live-dot" aria-hidden="true"></span>
          <span id="adminLiveClock">--:--:--</span>
        </span>
        <button type="button" id="adminThemeToggle" class="admin-pill" title="Switch Day / Night Mode">
          <span id="adminThemeIcon">&#9728;</span>
          <span id="adminThemeLabel">Night</span>
        </button>
        <span class="badge <?= $navIsPublished ? 'badge-green' : 'badge-slate' ?>">
          <?= $navIsPublished ? 'Published' : 'Draft' ?>
        </span>
        <span style="font-size:0.82rem; color:var(--admin-muted);">
          <strong><?= e($currentAdmin['username']) ?></strong>
        </span>
        <a href="<?= e($navPreviewHref) ?>" target="_blank" rel="noopener" class="btn btn-outline-purple btn-sm">
          <?= $navIsPublished ? 'View Published &#8599;' : 'Preview Draft &#8599;' ?>
        </a>
      </div>
    </header>

    <main class="admin-content">
      <?php foreach (get_flashes() as $flash): ?>
        <div class="alert alert-<?= $flash['type'] === 'error' ? 'error' : 'success' ?>">
          <?= e($flash['message']) ?>
        </div>
      <?php endforeach; ?>
