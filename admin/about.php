<?php
/**
 * Admin: About Section Management
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/media_processor.php';
$currentAdmin = require_admin_auth(false);
$pdo = getDB();

$about = get_about($pdo);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) {
        set_flash('error', 'Invalid CSRF token.');
        header('Location: ' . app_url('admin/about.php'));
        exit;
    }

    $profileImg = $about['profile_image'] ?? '';
    if (!empty($_POST['remove_profile_image'])) {
        delete_uploaded_file($profileImg);
        $profileImg = '';
    }
    $processedAbout = trim((string)($_POST['about_profile_processed'] ?? ''));
    if ($processedAbout !== '' && str_starts_with($processedAbout, 'uploads/profile/') && !str_contains($processedAbout, '..') && is_file(ROOT_PATH . '/' . $processedAbout)) {
        delete_uploaded_file($profileImg);
        $profileImg = $processedAbout;
    } elseif (!empty($_FILES['profile_image']['name'])) {
        $up = handle_file_upload($_FILES['profile_image'], 'profile', 'image');
        if ($up['ok']) {
            if (!empty($_POST['auto_remove_bg_about'])) {
                $bgRes = process_remove_background(ROOT_PATH . '/' . $up['path'], 'profile');
                if ($bgRes['ok']) {
                    delete_uploaded_file($up['path']);
                    delete_uploaded_file($profileImg);
                    $profileImg = $bgRes['path'];
                } else {
                    delete_uploaded_file($profileImg);
                    $profileImg = $up['path'];
                }
            } else {
                delete_uploaded_file($profileImg);
                $profileImg = $up['path'];
            }
        } else {
            set_flash('error', 'Profile image: ' . $up['error']);
            header('Location: ' . app_url('admin/about.php'));
            exit;
        }
    }

    $illusImg = $about['illustration_image'] ?? 'assets/images/illustration.png';
    if (!empty($_FILES['illustration_image']['name'])) {
        $up = handle_file_upload($_FILES['illustration_image'], 'profile', 'image');
        if ($up['ok']) {
            delete_uploaded_file($illusImg);
            $illusImg = $up['path'];
        } else {
            set_flash('error', 'Illustration image: ' . $up['error']);
            header('Location: ' . app_url('admin/about.php'));
            exit;
        }
    }

    $stmt = $pdo->prepare(
        'UPDATE about SET
            headline_prefix = ?, headline_highlight = ?, headline_subtext = ?,
            description = ?, profile_image = ?, illustration_image = ?,
            education_summary = ?, achievements = ?
         WHERE id = ?'
    );
    $stmt->execute([
        trim((string)($_POST['headline_prefix'] ?? '')),
        trim((string)($_POST['headline_highlight'] ?? '')),
        trim((string)($_POST['headline_subtext'] ?? '')),
        trim((string)($_POST['description'] ?? '')),
        $profileImg,
        $illusImg,
        trim((string)($_POST['education_summary'] ?? '')),
        trim((string)($_POST['achievements'] ?? '')),
        (int)$about['id'],
    ]);

    log_activity($pdo, $currentAdmin['id'], 'Update', 'About', 'Updated About section');
    set_flash('success', 'About section updated successfully.');
    header('Location: ' . app_url('admin/about.php'));
    exit;
}

$pageTitle = 'About Section';
$activeNav = 'about';
require_once __DIR__ . '/includes/layout_start.php';
?>

<form method="POST" enctype="multipart/form-data">
  <?= csrf_field() ?>

  <div class="panel-card">
    <div class="panel-header">
      <h2>About Headline &amp; Narrative</h2>
    </div>

    <div class="grid-2">
      <div class="form-group">
        <label>Headline Prefix</label>
        <input type="text" name="headline_prefix" class="form-control" value="<?= e($about['headline_prefix'] ?? '') ?>" required>
      </div>
      <div class="form-group">
        <label>Highlighted Phrase (Purple)</label>
        <input type="text" name="headline_highlight" class="form-control" value="<?= e($about['headline_highlight'] ?? '') ?>" required>
      </div>
    </div>

    <div class="form-group">
      <label>Headline Subtext</label>
      <input type="text" name="headline_subtext" class="form-control" value="<?= e($about['headline_subtext'] ?? '') ?>">
    </div>

    <div class="form-group">
      <label>About Me Description</label>
      <textarea name="description" class="form-control" rows="4"><?= e($about['description'] ?? '') ?></textarea>
    </div>

    <div class="grid-2">
      <div class="form-group">
        <label>Education Summary Highlight</label>
        <textarea name="education_summary" class="form-control" rows="3"><?= e($about['education_summary'] ?? '') ?></textarea>
      </div>
      <div class="form-group">
        <label>Key Achievements</label>
        <textarea name="achievements" class="form-control" rows="3"><?= e($about['achievements'] ?? '') ?></textarea>
      </div>
    </div>
  </div>

  <div class="panel-card">
    <div class="panel-header">
      <h2>About Images (Drag &amp; Drop)</h2>
    </div>

    <div class="grid-2">
      <div class="form-group">
        <label>About Illustration / Tech Orbit Image</label>
        <div class="dropzone" data-dropzone>
          <input type="file" name="illustration_image" accept="image/*">
          <div class="dropzone-label"><strong>Drag &amp; drop image</strong> or click to browse</div>
        </div>
        <div class="preview-strip" data-preview>
          <?php if (!empty($about['illustration_image'])): ?>
            <div class="preview-thumb"><img src="<?= e(asset_url($about['illustration_image'])) ?>" alt="Illustration"></div>
          <?php endif; ?>
        </div>
      </div>

      <div class="form-group">
        <label>About Profile Photo (Optional)</label>
        <input type="hidden" name="about_profile_processed" value="">
        <div class="dropzone" data-dropzone data-process-mode="remove_bg" data-subdir="profile" data-processed-target="about_profile_processed" data-bg-toggle="#aboutAutoBgToggle">
          <input type="file" name="profile_image" accept="image/*">
          <div class="dropzone-label"><strong>Drag &amp; drop photo</strong> (auto removes background)</div>
        </div>
        <div class="preview-strip" data-preview>
          <?php if (!empty($about['profile_image'])): ?>
            <div class="preview-thumb"><img src="<?= e(asset_url($about['profile_image'])) ?>" alt="About Profile"></div>
          <?php endif; ?>
        </div>
        <label class="checkbox-row" style="margin-top:8px;">
          <input type="checkbox" id="aboutAutoBgToggle" name="auto_remove_bg_about" value="1" checked> Auto Remove Background
        </label>
        <?php if (!empty($about['profile_image'])): ?>
          <label class="checkbox-row" style="margin-top:6px;">
            <input type="checkbox" name="remove_profile_image" value="1"> Remove About profile photo
          </label>
        <?php endif; ?>
      </div>
    </div>

    <button type="submit" class="btn btn-primary">Save About Section</button>
  </div>
</form>

<?php require_once __DIR__ . '/includes/layout_end.php'; ?>
