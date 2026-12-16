<?php
/**
 * Admin Login Page
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

if (is_admin_logged_in()) {
    header('Location: ' . app_url('admin/dashboard.php'));
    exit;
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) {
        $error = 'Security token mismatch. Please refresh and try again.';
    } else {
        $identifier = (string)($_POST['identifier'] ?? '');
        $password = (string)($_POST['password'] ?? '');
        $res = attempt_admin_login(getDB(), $identifier, $password);
        if ($res['ok']) {
            header('Location: ' . app_url('admin/dashboard.php'));
            exit;
        }
        $error = $res['error'] ?? 'Login failed.';
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Admin Login — Dynamic Portfolio CMS</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Geist+Mono:wght@400;500;600;700&family=Geist:wght@400;500;600;700;800&family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="<?= e(asset_url('assets/css/admin.css')) ?>">
</head>
<body class="admin-body">
  <div class="auth-wrapper">
    <div class="auth-card">
      <div class="auth-eyebrow"><span class="admin-live-dot"></span><span>portfolio.cms // auth</span></div>
      <h1>Portfolio CMS</h1>
      <p class="auth-sub">Sign in to manage your portfolio content</p>

      <?php if ($error !== ''): ?>
        <div class="alert alert-error"><?= e($error) ?></div>
      <?php endif; ?>

      <form method="POST" action="">
        <?= csrf_field() ?>
        <div class="form-group">
          <label for="identifier">Username or Email</label>
          <input
            type="text"
            id="identifier"
            name="identifier"
            class="form-control"
            placeholder="admin or admin@portfolio.local"
            value="<?= e($_POST['identifier'] ?? '') ?>"
            required
            autofocus
          >
        </div>

        <div class="form-group">
          <label for="password">Password</label>
          <input
            type="password"
            id="password"
            name="password"
            class="form-control"
            placeholder="Enter password"
            required
          >
        </div>

        <button type="submit" class="btn btn-primary" style="width:100%; padding:11px; margin-top:6px;">
          Sign In to Dashboard
        </button>
      </form>

      <div style="margin-top:20px; text-align:center; font-size:0.84rem; color:rgba(255,255,255,0.72); display:flex; flex-direction:column; gap:8px;">
        <span>New user? <a href="<?= e(app_url('admin/register.php')) ?>" style="color:#c084fc; font-weight:600; text-decoration:none;">Create an Account &rarr;</a></span>
        <a href="<?= e(app_url('')) ?>" style="color:rgba(255,255,255,0.6); text-decoration:none;">← Back to Public Portfolio</a>
      </div>
    </div>
  </div>
</body>
</html>
