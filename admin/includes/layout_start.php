<?php
/**
 * Shared Admin Layout Header & Sidebar
 * Expects $pageTitle (string) and $activeNav (string)
 */

declare(strict_types=1);

require_once __DIR__ . '/auth.php';
$currentAdmin = $currentAdmin ?? require_admin_auth(false);
$pdo = $pdo ?? getDB();

$unreadCount = 0;
try {
    $unreadCount = (int)$pdo->query('SELECT COUNT(*) FROM contact_messages WHERE is_read = 0')->fetchColumn();
} catch (Throwable $e) {
    $unreadCount = 0;
}

$pageTitle = $pageTitle ?? 'Dashboard';
$activeNav = $activeNav ?? 'dashboard';

$navItems = [
    ['key' => 'dashboard',      'label' => 'Dashboard',        'href' => 'admin/dashboard.php',      'icon' => '&#9638;'],
    ['key' => 'resume_import',  'label' => 'Import Resume',    'href' => 'admin/resume_import.php',  'icon' => '&#9889;'],
    ['key' => 'hero',           'label' => 'Hero Section',     'href' => 'admin/hero.php',           'icon' => '&#9733;'],
    ['key' => 'about',          'label' => 'About',            'href' => 'admin/about.php',          'icon' => '&#9787;'],
    ['key' => 'skills',         'label' => 'Skills',           'href' => 'admin/skills.php',         'icon' => '&#9881;'],
    ['key' => 'projects',       'label' => 'Projects',         'href' => 'admin/projects.php',       'icon' => '&#9635;'],
    ['key' => 'experience',     'label' => 'Experience',       'href' => 'admin/experience.php',     'icon' => '&#9874;'],
    ['key' => 'education',      'label' => 'Education',        'href' => 'admin/education.php',      'icon' => '&#127891;'],
    ['key' => 'certifications', 'label' => 'Certifications',   'href' => 'admin/certificates.php',   'icon' => '&#127942;'],
    ['key' => 'social',         'label' => 'Social Links',     'href' => 'admin/social.php',         'icon' => '&#128279;'],
    ['key' => 'messages',       'label' => 'Contact Messages', 'href' => 'admin/messages.php',       'icon' => '&#9993;', 'badge' => $unreadCount],
    ['key' => 'settings',       'label' => 'Website Settings', 'href' => 'admin/settings.php',       'icon' => '&#9889;'],
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="csrf-token" content="<?= e(csrf_token()) ?>">
  <meta name="reorder-url" content="<?= e(app_url('admin/ajax/reorder.php')) ?>">
  <meta name="process-image-url" content="<?= e(app_url('admin/ajax/process_image.php')) ?>">
  <title><?= e($pageTitle) ?> — Portfolio Admin</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="<?= e(asset_url('assets/css/admin.css')) ?>">
</head>
<body class="admin-body">
<div class="admin-layout">
  <aside class="admin-sidebar" id="adminSidebar">
    <div class="sidebar-brand">
      <a href="<?= e(app_url('admin/dashboard.php')) ?>" class="brand-title">
        <span>Portfolio CMS</span>
      </a>
      <span class="brand-badge">Admin</span>
    </div>
    <ul class="sidebar-nav">
      <?php foreach ($navItems as $item): ?>
        <li>
          <a href="<?= e(app_url($item['href'])) ?>" class="<?= $activeNav === $item['key'] ? 'active' : '' ?>">
            <span class="nav-left">
              <span><?= $item['icon'] ?></span>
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
            <span>&#10162;</span>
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
        <span style="font-size:0.84rem; color:var(--admin-muted);">
          Signed in as <strong><?= e($currentAdmin['username']) ?></strong>
        </span>
        <a href="<?= e(app_url('')) ?>" target="_blank" rel="noopener" class="btn btn-outline-purple btn-sm">
          View Portfolio &#8599;
        </a>
      </div>
    </header>

    <main class="admin-content">
      <?php foreach (get_flashes() as $flash): ?>
        <div class="alert alert-<?= $flash['type'] === 'error' ? 'error' : 'success' ?>">
          <?= e($flash['message']) ?>
        </div>
      <?php endforeach; ?>
