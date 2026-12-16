<?php
/**
 * Public Portfolio Header (Preserving exact Figma Portfolio Header.tsx)
 */

declare(strict_types=1);

require_once __DIR__ . '/functions.php';
ensure_session();
csrf_token();
$pdo = getDB();
$portfolioUserId = $portfolioUserId ?? resolve_public_portfolio_owner($pdo)['id'];
$settings = $settings ?? get_site_settings($pdo, $portfolioUserId);
$homeHref = !empty($_GET['u']) ? app_url('?u=' . urlencode((string)$_GET['u'])) : app_url('');
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=5">
  <title><?= e($settings['site_title'] ?? 'Portfolio') ?></title>
  <meta name="description" content="<?= e($settings['site_description'] ?? '') ?>">
  <link rel="icon" href="<?= e(asset_url('assets/images/favicon.ico')) ?>">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700;800;900&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="<?= e(asset_url('assets/css/portfolio.css')) ?>?v=<?= @filemtime(ROOT_PATH . '/assets/css/portfolio.css') ?: 2 ?>">
</head>
<body>
<main class="portfolio-main">
  <header class="site-header">
    <nav class="site-nav">
      <div class="container-6xl nav-inner">
        <a href="<?= e($homeHref) ?>" class="brand-logo-link">
          <img
            src="<?= e(asset_url($settings['logo_path'] ?? 'assets/logo/logo-template.svg')) ?>"
            alt="Logo"
            class="brand-logo-img"
          >
        </a>
        <ul class="nav-links">
          <li class="nav-item-home">
            <a href="<?= e(app_url('#home')) ?>" class="nav-link">Home</a>
          </li>
          <li>
            <a href="<?= e(app_url('#about')) ?>" class="nav-link">About</a>
          </li>
          <li>
            <a href="<?= e(app_url('#lab')) ?>" class="nav-link">Lab</a>
          </li>
          <?php if (!empty($settings['nav_pill_text']) && !empty($settings['nav_pill_url'])): ?>
            <li>
              <a
                href="<?= e(sanitize_url($settings['nav_pill_url'])) ?>"
                target="_blank"
                rel="noopener noreferrer"
                class="nav-pill-btn"
              >
                <?= e($settings['nav_pill_text']) ?>
              </a>
            </li>
          <?php endif; ?>
        </ul>
      </div>
    </nav>
  </header>
