<?php
/**
 * Admin / Portfolio Owner Registration Page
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
        $fullName = (string)($_POST['full_name'] ?? '');
        $username = (string)($_POST['username'] ?? '');
        $email    = (string)($_POST['email'] ?? '');
        $password = (string)($_POST['password'] ?? '');
        $confirm  = (string)($_POST['confirm_password'] ?? '');

        if ($password !== $confirm) {
            $error = 'Passwords do not match.';
        } else {
            $res = register_admin_account(getDB(), $fullName, $username, $email, $password);
            if ($res['ok']) {
                set_flash('success', 'Welcome! Your account and starter portfolio have been created.');
                header('Location: ' . app_url('admin/dashboard.php'));
                exit;
            }
            $error = $res['error'] ?? 'Registration failed.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Create Account — Portfolio CMS</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Geist+Mono:wght@400;500;600;700&family=Geist:wght@400;500;600;700;800&family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="<?= e(asset_url('assets/css/admin.css')) ?>">
</head>
<body class="admin-body">
  <div class="auth-wrapper">
    <div class="auth-card" style="max-width:460px;">
      <div class="auth-eyebrow"><span class="admin-live-dot"></span><span>portfolio.cms // register</span></div>
      <h1>Create Account</h1>
      <p class="auth-sub">Register to build and manage your own dynamic portfolio</p>

      <?php if (!empty($_GET['deleted'])): ?>
        <div class="alert alert-success">Your portfolio and account were deleted permanently. You can create a new one anytime.</div>
      <?php endif; ?>
      <?php if ($error !== ''): ?>
        <div class="alert alert-error"><?= e($error) ?></div>
      <?php endif; ?>

      <form method="POST" action="">
        <?= csrf_field() ?>
        <div class="form-group">
          <label for="full_name">Full Name</label>
          <input
            type="text"
            id="full_name"
            name="full_name"
            class="form-control"
            placeholder="e.g. Shantanu Dhatrak"
            value="<?= e($_POST['full_name'] ?? '') ?>"
            required
            autofocus
          >
        </div>

        <div class="form-group">
          <label for="username">Username (also used for your portfolio URL)</label>
          <input
            type="text"
            id="username"
            name="username"
            class="form-control"
            placeholder="e.g. shantanu5505 (letters, numbers, - or _)"
            pattern="[A-Za-z0-9_-]{3,40}"
            value="<?= e($_POST['username'] ?? '') ?>"
            required
          >
        </div>

        <div class="form-group">
          <label for="email">Email Address</label>
          <input
            type="email"
            id="email"
            name="email"
            class="form-control"
            placeholder="you@example.com"
            value="<?= e($_POST['email'] ?? '') ?>"
            required
          >
        </div>

        <div class="grid-2">
          <div class="form-group">
            <label for="password">Password (min 8 chars)</label>
            <input
              type="password"
              id="password"
              name="password"
              class="form-control"
              placeholder="Create password"
              minlength="8"
              required
            >
          </div>
          <div class="form-group">
            <label for="confirm_password">Confirm Password</label>
            <input
              type="password"
              id="confirm_password"
              name="confirm_password"
              class="form-control"
              placeholder="Repeat password"
              minlength="8"
              required
            >
          </div>
        </div>

        <button type="submit" class="btn btn-primary" style="width:100%; padding:11px; margin-top:6px;">
          Create Account &amp; Open Dashboard
        </button>
      </form>

      <div style="margin-top:20px; text-align:center; font-size:0.84rem; color:rgba(255,255,255,0.72); display:flex; flex-direction:column; gap:8px;">
        <span>Already have an account? <a href="<?= e(app_url('admin/login.php')) ?>" style="color:#c084fc; font-weight:600; text-decoration:none;">Sign In &rarr;</a></span>
        <a href="<?= e(app_url('')) ?>" style="color:rgba(255,255,255,0.6); text-decoration:none;">&larr; Back to Public Portfolio</a>
      </div>
    </div>
  </div>
</body>
</html>
