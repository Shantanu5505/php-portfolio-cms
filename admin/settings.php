<?php
/**
 * Admin: Website Settings, Contact Details & Security Credentials
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/media_processor.php';
$currentAdmin = require_admin_auth(false);
$pdo = getDB();
$uid = (int)$currentAdmin['id'];

$settings = get_site_settings($pdo, $uid);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) {
        set_flash('error', 'Invalid CSRF token.');
        header('Location: ' . app_url('admin/settings.php'));
        exit;
    }

    $action = (string)($_POST['action'] ?? 'save_settings');

    if ($action === 'change_password') {
        $currentPw = (string)($_POST['current_password'] ?? '');
        $newPw = (string)($_POST['new_password'] ?? '');
        $confirmPw = (string)($_POST['confirm_password'] ?? '');

        $st = $pdo->prepare('SELECT password_hash FROM admins WHERE id = ?');
        $st->execute([$currentAdmin['id']]);
        $hash = (string)$st->fetchColumn();

        if (!password_verify($currentPw, $hash)) {
            set_flash('error', 'Current password is incorrect.');
        } elseif (strlen($newPw) < 8) {
            set_flash('error', 'New password must be at least 8 characters.');
        } elseif ($newPw !== $confirmPw) {
            set_flash('error', 'New passwords do not match.');
        } else {
            $newHash = password_hash($newPw, PASSWORD_DEFAULT);
            $pdo->prepare('UPDATE admins SET password_hash = ? WHERE id = ?')->execute([$newHash, $currentAdmin['id']]);
            log_activity($pdo, $currentAdmin['id'], 'Security', 'Settings', 'Updated admin account password');
            set_flash('success', 'Admin password updated successfully.');
        }

        header('Location: ' . app_url('admin/settings.php'));
        exit;
    }

    $logoPath = $settings['logo_path'] ?? 'assets/logo/logo-template.svg';
    if (!empty($_POST['reset_logo'])) {
        delete_uploaded_file($logoPath);
        $logoPath = 'assets/logo/logo-template.svg';
    }
    $processedLogo = trim((string)($_POST['logo_processed'] ?? ''));
    if ($processedLogo !== '' && is_valid_uploaded_asset_path($processedLogo, 'branding', (int)($currentAdmin['portfolio_id'] ?? 0))) {
        delete_uploaded_file($logoPath);
        $logoPath = $processedLogo;
    } elseif (!empty($_FILES['logo']['name'])) {
        $up = handle_file_upload($_FILES['logo'], 'branding', 'image');
        if ($up['ok']) {
            if (!empty($_POST['convert_handwritten_sign'])) {
                $inkColor = (string)($_POST['sig_ink_color'] ?? '#FFFFFF');
                $sigRes = process_computerize_signature(ROOT_PATH . '/' . $up['path'], 'branding', $inkColor);
                delete_uploaded_file($up['path']);
                if ($sigRes['ok']) {
                    delete_uploaded_file($logoPath);
                    $logoPath = $sigRes['path'];
                } else {
                    set_flash('error', 'Signature conversion: ' . ($sigRes['error'] ?? 'Failed'));
                    header('Location: ' . app_url('admin/settings.php'));
                    exit;
                }
            } else {
                delete_uploaded_file($logoPath);
                $logoPath = $up['path'];
            }
        } else {
            set_flash('error', 'Logo upload: ' . $up['error']);
            header('Location: ' . app_url('admin/settings.php'));
            exit;
        }
    }

    if ($action === 'update_profile') {
        $newFullName = trim((string)($_POST['account_full_name'] ?? ''));
        if ($newFullName === '') {
            set_flash('error', 'Full name cannot be empty.');
        } else {
            $pdo->prepare('UPDATE admins SET full_name = ? WHERE id = ?')->execute([mb_substr($newFullName, 0, 120), $uid]);
            $_SESSION['admin_full_name'] = $newFullName;
            log_activity($pdo, $uid, 'Update', 'Account', 'Updated account display name');
            set_flash('success', 'Account profile updated.');
        }
        header('Location: ' . app_url('admin/settings.php'));
        exit;
    }

    if ($action === 'delete_account') {
        $confirmPw = (string)($_POST['delete_confirm_password'] ?? '');
        $st = $pdo->prepare('SELECT password_hash FROM admins WHERE id = ?');
        $st->execute([$uid]);
        $hash = (string)$st->fetchColumn();
        if (!password_verify($confirmPw, $hash)) {
            set_flash('error', 'Password incorrect. Account was not deleted.');
            header('Location: ' . app_url('admin/settings.php'));
            exit;
        }
        $pdo->beginTransaction();
        try {
            $imgs = $pdo->prepare('SELECT pi.image_path FROM project_images pi INNER JOIN projects p ON pi.project_id = p.id WHERE p.user_id = ?');
            $imgs->execute([$uid]);
            foreach ($imgs->fetchAll() as $im) {
                delete_uploaded_file($im['image_path'] ?? '');
            }
            foreach (['hero' => ['profile_image', 'resume_path'], 'about' => ['profile_image'], 'skills' => ['icon_path'], 'projects' => ['thumbnail', 'qr_code_path'], 'experience' => ['logo_path'], 'certifications' => ['file_path'], 'site_settings' => ['logo_path'], 'social_links' => ['icon_path']] as $tbl => $cols) {
                $stFiles = $pdo->prepare('SELECT ' . implode(',', $cols) . " FROM `{$tbl}` WHERE user_id = ?");
                $stFiles->execute([$uid]);
                foreach ($stFiles->fetchAll() as $row) {
                    foreach ($cols as $c) {
                        delete_uploaded_file($row[$c] ?? '');
                    }
                }
            }
            foreach (['site_settings', 'hero', 'about', 'skills', 'projects', 'experience', 'education', 'certifications', 'social_links', 'contact_messages'] as $t) {
                $pdo->prepare("DELETE FROM `{$t}` WHERE user_id = ?")->execute([$uid]);
            }
            $pdo->prepare('DELETE FROM activity_logs WHERE admin_id = ?')->execute([$uid]);
            $pdo->prepare('DELETE FROM admins WHERE id = ?')->execute([$uid]);
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            set_flash('error', 'Could not delete account right now.');
            header('Location: ' . app_url('admin/settings.php'));
            exit;
        }
        logout_admin();
        header('Location: ' . app_url('admin/login.php'));
        exit;
    }

    $tplChoice = 'modern-folio';

    $stmt = $pdo->prepare(
        'UPDATE site_settings SET
            site_title = ?, site_description = ?, logo_path = ?,
            nav_pill_text = ?, nav_pill_url = ?,
            contact_heading = ?, contact_intro = ?, contact_email = ?, contact_phone = ?, contact_location = ?,
            footer_copyright = ?, footer_note = ?,
            show_skills = ?, show_education = ?, show_certifications = ?, show_contact_form = ?,
            active_template = ?
         WHERE id = ? AND user_id = ?'
    );
    $stmt->execute([
        trim((string)($_POST['site_title'] ?? '')),
        trim((string)($_POST['site_description'] ?? ($settings['site_description'] ?? ''))),
        $logoPath,
        trim((string)($_POST['nav_pill_text'] ?? ($settings['nav_pill_text'] ?? ''))),
        isset($_POST['nav_pill_url']) ? sanitize_url($_POST['nav_pill_url']) : ($settings['nav_pill_url'] ?? ''),
        trim((string)($_POST['contact_heading'] ?? 'Contact')),
        trim((string)($_POST['contact_intro'] ?? '')),
        trim((string)($_POST['contact_email'] ?? '')),
        trim((string)($_POST['contact_phone'] ?? '')),
        trim((string)($_POST['contact_location'] ?? '')),
        trim((string)($_POST['footer_copyright'] ?? '')),
        trim((string)($_POST['footer_note'] ?? '')),
        !empty($_POST['show_skills']) ? 1 : 0,
        !empty($_POST['show_education']) ? 1 : 0,
        !empty($_POST['show_certifications']) ? 1 : 0,
        !empty($_POST['show_contact_form']) ? 1 : 0,
        $tplChoice,
        (int)$settings['id'],
        $uid,
    ]);

    $setEmail = trim((string)($_POST['contact_email'] ?? ''));
    if ($setEmail !== '') {
        $pdo->prepare('UPDATE portfolios SET email = ? WHERE user_id = ?')->execute([$setEmail, $uid]);
    }
    log_activity($pdo, $currentAdmin['id'], 'Update', 'Settings', 'Updated website & contact settings');
    set_flash('success', 'Website settings saved.');
    header('Location: ' . app_url('admin/settings.php'));
    exit;
}

$pageTitle = 'Website Settings';
$activeNav = 'settings';
require_once __DIR__ . '/includes/layout_start.php';
?>

<form method="POST" enctype="multipart/form-data">
  <?= csrf_field() ?>
  <input type="hidden" name="action" value="save_settings">

  <div class="panel-card">
    <div class="panel-header">
      <h2>General &amp; Branding Settings</h2>
    </div>

    <div class="grid-2">
      <div class="form-group">
        <label>Website Title (Browser Tab)</label>
        <input type="text" name="site_title" class="form-control" value="<?= e($settings['site_title'] ?? '') ?>" required>
      </div>
      <div class="form-group">
        <label>Site Meta Description</label>
        <input type="text" name="site_description" class="form-control" value="<?= e($settings['site_description'] ?? '') ?>">
      </div>
    </div>

    <input type="hidden" name="active_template" value="modern-folio">
    <div class="form-group">
      <label>Active Portfolio Design Template</label>
      <div style="padding:10px 14px; border-radius:10px; border:1px solid var(--admin-border); background:var(--admin-surface-soft); font-size:0.86rem; color:var(--admin-muted);">
        Modern Portfolio Studio (Dark / Day Modes, Timelines, Tech Stack &amp; QR Project Stamps)
      </div>
    </div>

    <div class="form-group" id="signatureStudio" style="margin-top:8px; padding-top:16px; border-top:1px solid var(--admin-border);">
      <label style="font-size:0.95rem;">Navbar Signature Studio (Humanized Sign &rarr; Computerized Vector SVG)</label>
      <p class="form-hint" style="margin-bottom:12px;">
        Upload a photo of your handwritten signature on paper OR draw with your mouse/touch below. Background/paper is removed automatically and strokes are smoothed into a crisp computerized SVG for the navbar.
      </p>

      <input type="hidden" name="logo_processed" value="">

      <div class="grid-2">
        <div>
          <div style="display:flex; gap:12px; align-items:center; margin-bottom:10px; flex-wrap:wrap;">
            <label class="checkbox-row" style="margin:0;">
              <input type="checkbox" id="sigConvertToggle" name="convert_handwritten_sign" value="1" checked>
              Auto-Remove BG &amp; Convert Sign to Computerized SVG
            </label>
            <select id="sigInkColor" name="sig_ink_color" class="form-control" style="width:auto; padding:5px 10px; font-size:0.82rem;">
              <option value="#FFFFFF">White Ink (#FFFFFF — Dark Navbar)</option>
              <option value="#c084fc">Purple Ink (#c084fc)</option>
              <option value="#110720">Dark Ink (#110720)</option>
            </select>
          </div>

          <div class="dropzone" data-dropzone data-process-mode="signature" data-subdir="branding" data-processed-target="logo_processed" data-bg-toggle="#sigConvertToggle">
            <input type="file" name="logo" accept="image/*">
            <div class="dropzone-label"><strong>Drop handwritten sign photo or logo</strong> or click to browse</div>
          </div>
          <div class="preview-strip" data-preview id="logoPreviewStrip">
            <?php if (!empty($settings['logo_path'])): ?>
              <div class="preview-thumb" style="width:150px; padding:10px;">
                <img src="<?= e(asset_url($settings['logo_path'])) ?>" alt="Logo" style="object-fit:contain;">
              </div>
            <?php endif; ?>
          </div>
          <label class="checkbox-row" style="margin-top:8px;">
            <input type="checkbox" name="reset_logo" value="1"> Reset to default template logo
          </label>
        </div>

        <div>
          <label style="font-size:0.82rem; font-weight:600; margin-bottom:6px; display:block;">Or Draw Handwritten Signature &rarr; Computerize</label>
          <canvas id="sigDrawCanvas" width="420" height="140" style="width:100%; height:140px; background:#110720; border:1px solid rgba(168,85,247,0.45); border-radius:10px; cursor:crosshair; touch-action:none;"></canvas>
          <div style="display:flex; gap:8px; margin-top:8px; flex-wrap:wrap;">
            <button type="button" id="sigConvertPadBtn" class="btn btn-outline-purple btn-sm">Convert Drawn Sign to Computerized SVG</button>
            <button type="button" id="sigClearBtn" class="btn btn-secondary btn-sm">Clear Pad</button>
          </div>
        </div>
      </div>

      <div style="margin-top:14px; background:#110720; padding:12px 18px; border-radius:10px; display:flex; align-items:center; justify-content:space-between; border:1px solid rgba(255,255,255,0.1);">
        <img id="sigNavbarPreviewImg" src="<?= e(asset_url($settings['logo_path'] ?? 'assets/logo/logo-template.svg')) ?>" alt="Navbar preview" style="max-height:42px; width:auto;">
        <span style="color:rgba(255,255,255,0.6); font-size:0.78rem;">Live Navbar Signature Preview</span>
      </div>
    </div>
  </div>

  <div class="panel-card">
    <div class="panel-header">
      <h2>Contact &amp; Footer Configuration</h2>
    </div>

    <div class="grid-2">
      <div class="form-group">
        <label>Contact Section Heading</label>
        <input type="text" name="contact_heading" class="form-control" value="<?= e($settings['contact_heading'] ?? 'Contact') ?>">
      </div>
      <div class="form-group">
        <label>Public Email Address</label>
        <input type="email" name="contact_email" class="form-control" value="<?= e($settings['contact_email'] ?? '') ?>" required>
      </div>
    </div>

    <div class="grid-2">
      <div class="form-group">
        <label>Phone Number (Optional)</label>
        <input type="text" name="contact_phone" class="form-control" value="<?= e($settings['contact_phone'] ?? '') ?>">
      </div>
      <div class="form-group">
        <label>Location (Optional)</label>
        <input type="text" name="contact_location" class="form-control" value="<?= e($settings['contact_location'] ?? '') ?>">
      </div>
    </div>

    <div class="form-group">
      <label>Contact Intro Message</label>
      <textarea name="contact_intro" class="form-control" rows="3"><?= e($settings['contact_intro'] ?? '') ?></textarea>
    </div>

    <div class="grid-2">
      <div class="form-group">
        <label>Footer Copyright Text</label>
        <input type="text" name="footer_copyright" class="form-control" value="<?= e($settings['footer_copyright'] ?? '') ?>">
      </div>
      <div class="form-group">
        <label>Footer Sub-Note</label>
        <input type="text" name="footer_note" class="form-control" value="<?= e($settings['footer_note'] ?? '') ?>">
      </div>
    </div>
  </div>

  <div class="panel-card">
    <div class="panel-header">
      <h2>Dynamic Section Visibility</h2>
    </div>
    <p class="form-hint" style="margin-bottom:14px;">Control whether additional CMS sections appear alongside the core Figma Portfolio sections.</p>

    <div style="display:flex; flex-wrap:wrap; gap:20px; margin-bottom:18px;">
      <label class="checkbox-row">
        <input type="checkbox" name="show_skills" value="1" <?= !empty($settings['show_skills']) ? 'checked' : '' ?>>
        Show Skills Grid
      </label>
      <label class="checkbox-row">
        <input type="checkbox" name="show_education" value="1" <?= !empty($settings['show_education']) ? 'checked' : '' ?>>
        Show Education Section
      </label>
      <label class="checkbox-row">
        <input type="checkbox" name="show_certifications" value="1" <?= !empty($settings['show_certifications']) ? 'checked' : '' ?>>
        Show Certifications Section
      </label>
      <label class="checkbox-row">
        <input type="checkbox" name="show_contact_form" value="1" <?= !empty($settings['show_contact_form']) ? 'checked' : '' ?>>
        Show Contact Form
      </label>
    </div>

    <button type="submit" class="btn btn-primary">Save All Settings</button>
  </div>
</form>

<div class="panel-card">
  <div class="panel-header">
    <h2>Change Admin Password</h2>
  </div>
  <form method="POST">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="change_password">
    <div class="grid-3">
      <div class="form-group">
        <label>Current Password</label>
        <input type="password" name="current_password" class="form-control" required>
      </div>
      <div class="form-group">
        <label>New Password (min 8 chars)</label>
        <input type="password" name="new_password" class="form-control" minlength="8" required>
      </div>
      <div class="form-group">
        <label>Confirm New Password</label>
        <input type="password" name="confirm_password" class="form-control" minlength="8" required>
      </div>
    </div>
    <button type="submit" class="btn btn-secondary">Update Password</button>
  </form>
</div>

<div class="panel-card">
  <div class="panel-header">
    <h2>Account Profile &amp; Deletion</h2>
  </div>
  <form method="POST" style="margin-bottom:20px;">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="update_profile">
    <div class="grid-2" style="align-items:end;">
      <div class="form-group" style="margin-bottom:0;">
        <label>Account Display Name</label>
        <input type="text" name="account_full_name" class="form-control" value="<?= e($currentAdmin['full_name'] ?? '') ?>" required>
      </div>
      <div>
        <button type="submit" class="btn btn-secondary">Save Display Name</button>
      </div>
    </div>
  </form>

  <form method="POST" onsubmit="return confirm('Permanently delete your account and all portfolio data? This cannot be undone.');" style="padding-top:16px; border-top:1px solid var(--admin-border);">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="delete_account">
    <div class="grid-2" style="align-items:end;">
      <div class="form-group" style="margin-bottom:0;">
        <label style="color:var(--admin-danger);">Confirm Password to Permanently Delete Account</label>
        <input type="password" name="delete_confirm_password" class="form-control" placeholder="Enter your current password" required>
      </div>
      <div>
        <button type="submit" class="btn btn-danger">Delete My Account</button>
      </div>
    </div>
  </form>
</div>

<?php require_once __DIR__ . '/includes/layout_end.php'; ?>
