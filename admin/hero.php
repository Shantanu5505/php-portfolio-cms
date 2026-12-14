<?php
/**
 * Admin: Hero Section Management
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/media_processor.php';
$currentAdmin = require_admin_auth(false);
$pdo = getDB();

$hero = get_hero($pdo);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) {
        set_flash('error', 'Invalid CSRF token.');
        header('Location: ' . app_url('admin/hero.php'));
        exit;
    }

    $rolesRaw = trim((string)($_POST['typing_roles'] ?? ''));
    $rolesArr = array_values(array_filter(array_map('trim', preg_split('/[\r\n,]+/', $rolesRaw) ?: [])));
    if (empty($rolesArr)) {
        $rolesArr = ['Software Engineer'];
    }

    $profileImg = $hero['profile_image'] ?? 'assets/images/me.png';
    if (!empty($_POST['remove_profile_image'])) {
        delete_uploaded_file($profileImg);
        $profileImg = 'assets/images/me.png';
    }
    $processedProfile = trim((string)($_POST['profile_image_processed'] ?? ''));
    if ($processedProfile !== '' && str_starts_with($processedProfile, 'uploads/profile/') && !str_contains($processedProfile, '..') && is_file(ROOT_PATH . '/' . $processedProfile)) {
        delete_uploaded_file($profileImg);
        $profileImg = $processedProfile;
    } elseif (!empty($_FILES['profile_image']['name'])) {
        $up = handle_file_upload($_FILES['profile_image'], 'profile', 'image');
        if ($up['ok']) {
            if (!empty($_POST['auto_remove_bg_profile'])) {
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
            header('Location: ' . app_url('admin/hero.php'));
            exit;
        }
    }

    $glowImg = $hero['profile_glow_image'] ?? 'assets/images/me-glow.png';
    if (!empty($_FILES['profile_glow_image']['name'])) {
        $up = handle_file_upload($_FILES['profile_glow_image'], 'profile', 'image');
        if ($up['ok']) {
            delete_uploaded_file($glowImg);
            $glowImg = $up['path'];
        } else {
            set_flash('error', 'Glow image: ' . $up['error']);
            header('Location: ' . app_url('admin/hero.php'));
            exit;
        }
    }

    $companyLogo = $hero['current_company_logo'] ?? '';
    $processedComp = trim((string)($_POST['company_logo_processed'] ?? ''));
    if ($processedComp !== '' && str_starts_with($processedComp, 'uploads/profile/') && !str_contains($processedComp, '..') && is_file(ROOT_PATH . '/' . $processedComp)) {
        delete_uploaded_file($companyLogo);
        $companyLogo = $processedComp;
    } elseif (!empty($_FILES['current_company_logo']['name'])) {
        $up = handle_file_upload($_FILES['current_company_logo'], 'profile', 'image');
        if ($up['ok']) {
            if (!empty($_POST['auto_remove_bg_company'])) {
                $bgRes = process_remove_background(ROOT_PATH . '/' . $up['path'], 'profile');
                if ($bgRes['ok']) {
                    delete_uploaded_file($up['path']);
                    delete_uploaded_file($companyLogo);
                    $companyLogo = $bgRes['path'];
                } else {
                    delete_uploaded_file($companyLogo);
                    $companyLogo = $up['path'];
                }
            } else {
                delete_uploaded_file($companyLogo);
                $companyLogo = $up['path'];
            }
        } else {
            set_flash('error', 'Company logo: ' . $up['error']);
            header('Location: ' . app_url('admin/hero.php'));
            exit;
        }
    }

    $resumePath = trim((string)($_POST['resume_url_text'] ?? ($hero['resume_path'] ?? '')));
    if (!empty($_POST['remove_resume'])) {
        delete_uploaded_file($hero['resume_path'] ?? '');
        $resumePath = '';
    }
    if (!empty($_FILES['resume_file']['name'])) {
        $up = handle_file_upload($_FILES['resume_file'], 'resume', 'pdf', 10485760);
        if ($up['ok']) {
            delete_uploaded_file($hero['resume_path'] ?? '');
            $resumePath = $up['path'];
        } else {
            set_flash('error', 'Resume PDF: ' . $up['error']);
            header('Location: ' . app_url('admin/hero.php'));
            exit;
        }
    }

    $stmt = $pdo->prepare(
        'UPDATE hero SET
            greeting_prefix = ?, name = ?, tagline_prefix = ?,
            headline_before = ?, headline_connector = ?, headline_highlight = ?, headline_suffix = ?,
            subtitle = ?, typing_roles = ?, current_role_prefix = ?, current_company = ?,
            current_company_logo = ?, intro_text = ?, profile_image = ?, profile_glow_image = ?,
            resume_path = ?, cta_text = ?, cta_url = ?
         WHERE id = ?'
    );
    $stmt->execute([
        trim((string)($_POST['greeting_prefix'] ?? '')),
        trim((string)($_POST['name'] ?? '')),
        trim((string)($_POST['tagline_prefix'] ?? '')),
        trim((string)($_POST['headline_before'] ?? '')),
        trim((string)($_POST['headline_connector'] ?? '')),
        trim((string)($_POST['headline_highlight'] ?? '')),
        trim((string)($_POST['headline_suffix'] ?? '')),
        trim((string)($_POST['subtitle'] ?? '')),
        json_encode($rolesArr, JSON_UNESCAPED_UNICODE),
        trim((string)($_POST['current_role_prefix'] ?? '')),
        trim((string)($_POST['current_company'] ?? '')),
        $companyLogo,
        trim((string)($_POST['intro_text'] ?? '')),
        $profileImg,
        $glowImg,
        $resumePath,
        trim((string)($_POST['cta_text'] ?? '')),
        sanitize_url($_POST['cta_url'] ?? ''),
        (int)$hero['id'],
    ]);

    log_activity($pdo, $currentAdmin['id'], 'Update', 'Hero', 'Updated Hero section content');
    set_flash('success', 'Hero section updated successfully.');
    header('Location: ' . app_url('admin/hero.php'));
    exit;
}

$rolesList = json_decode((string)($hero['typing_roles'] ?? '[]'), true);
if (!is_array($rolesList)) {
    $rolesList = ['Software Engineer'];
}

$pageTitle = 'Hero Section';
$activeNav = 'hero';
require_once __DIR__ . '/includes/layout_start.php';
?>

<form method="POST" enctype="multipart/form-data">
  <?= csrf_field() ?>

  <div class="panel-card">
    <div class="panel-header">
      <h2>Identity &amp; Headline</h2>
      <div style="display:flex; gap:8px; flex-wrap:wrap;">
        <a href="<?= e(app_url('admin/resume_import.php')) ?>" class="btn btn-primary btn-sm">&#9889; Auto-Fill from Resume</a>
        <a href="<?= e(app_url('admin/social.php')) ?>" class="btn btn-secondary btn-sm">Edit Social Media Links &rarr;</a>
      </div>
    </div>

    <div class="grid-2">
      <div class="form-group">
        <label>Greeting Prefix</label>
        <input type="text" name="greeting_prefix" class="form-control" value="<?= e($hero['greeting_prefix'] ?? '') ?>" required>
      </div>
      <div class="form-group">
        <label>Your Full Name</label>
        <input type="text" name="name" class="form-control" value="<?= e($hero['name'] ?? '') ?>" required>
      </div>
    </div>

    <div class="grid-2">
      <div class="form-group">
        <label>Tagline Prefix</label>
        <input type="text" name="tagline_prefix" class="form-control" value="<?= e($hero['tagline_prefix'] ?? '') ?>">
      </div>
      <div class="form-group">
        <label>Headline Line 1</label>
        <input type="text" name="headline_before" class="form-control" value="<?= e($hero['headline_before'] ?? '') ?>">
      </div>
    </div>

    <div class="grid-3">
      <div class="form-group">
        <label>Headline Line 2 Connector</label>
        <input type="text" name="headline_connector" class="form-control" value="<?= e($hero['headline_connector'] ?? '') ?>">
      </div>
      <div class="form-group">
        <label>Highlighted Word (Circled)</label>
        <input type="text" name="headline_highlight" class="form-control" value="<?= e($hero['headline_highlight'] ?? '') ?>">
      </div>
      <div class="form-group">
        <label>Suffix</label>
        <input type="text" name="headline_suffix" class="form-control" value="<?= e($hero['headline_suffix'] ?? '') ?>">
      </div>
    </div>

    <div class="form-group">
      <label>Headline Subtitle</label>
      <input type="text" name="subtitle" class="form-control" value="<?= e($hero['subtitle'] ?? '') ?>">
    </div>
  </div>

  <div class="panel-card">
    <div class="panel-header">
      <h2>Role Typing Animation &amp; Introduction</h2>
    </div>

    <div class="form-group">
      <label>Typing Animation Roles (one per line or comma-separated)</label>
      <textarea name="typing_roles" class="form-control" rows="3"><?= e(implode("\n", $rolesList)) ?></textarea>
      <span class="form-hint">Cycles automatically in the "I'm a ..." typing animation.</span>
    </div>

    <div class="grid-2">
      <div class="form-group">
        <label>Current Role Prefix</label>
        <input type="text" name="current_role_prefix" class="form-control" value="<?= e($hero['current_role_prefix'] ?? '') ?>">
      </div>
      <div class="form-group">
        <label>Current Company Name</label>
        <input type="text" name="current_company" class="form-control" value="<?= e($hero['current_company'] ?? '') ?>">
      </div>
    </div>

    <div class="form-group">
      <label>Introduction Paragraph</label>
      <textarea name="intro_text" class="form-control" rows="4" required><?= e($hero['intro_text'] ?? '') ?></textarea>
    </div>
  </div>

  <div class="panel-card">
    <div class="panel-header">
      <h2>Resume Download &amp; CTA Button</h2>
    </div>

    <div class="grid-2">
      <div class="form-group">
        <label>CTA Button Text (optional)</label>
        <input type="text" name="cta_text" class="form-control" placeholder="e.g. Hire Me / View Resume" value="<?= e($hero['cta_text'] ?? '') ?>">
      </div>
      <div class="form-group">
        <label>CTA Button URL (optional)</label>
        <input type="text" name="cta_url" class="form-control" placeholder="https://... or #contact" value="<?= e($hero['cta_url'] ?? '') ?>">
      </div>
    </div>

    <div class="grid-2">
      <div class="form-group">
        <label>Upload Resume PDF (Drag &amp; Drop)</label>
        <div class="dropzone" data-dropzone>
          <input type="file" name="resume_file" accept=".pdf,application/pdf">
          <div class="dropzone-label"><strong>Drag &amp; drop PDF</strong> or click to browse (max 10 MB)</div>
        </div>
        <div class="preview-strip" data-preview>
          <?php if (!empty($hero['resume_path'])): ?>
            <div class="preview-thumb"><div class="pdf-badge">Current Resume</div></div>
          <?php endif; ?>
        </div>
        <?php if (!empty($hero['resume_path'])): ?>
          <div style="margin-top:8px; display:flex; gap:12px; align-items:center;">
            <a href="<?= e(asset_url($hero['resume_path'])) ?>" target="_blank" class="btn btn-secondary btn-sm">Open Current Resume</a>
            <label class="checkbox-row"><input type="checkbox" name="remove_resume" value="1"> Remove Resume</label>
          </div>
        <?php endif; ?>
      </div>

      <div class="form-group">
        <label>Or External Resume Link</label>
        <input type="text" name="resume_url_text" class="form-control" placeholder="https://drive.google.com/..." value="<?= e($hero['resume_path'] ?? '') ?>">
        <span class="form-hint">Uploading a PDF overrides this link automatically.</span>
      </div>
    </div>
  </div>

  <div class="panel-card">
    <div class="panel-header">
      <h2>Profile Photo &amp; Company Logo (Drag &amp; Drop)</h2>
    </div>

    <div class="grid-3">
      <div class="form-group">
        <label>Profile Avatar / Photo</label>
        <input type="hidden" name="profile_image_processed" value="">
        <div class="dropzone" data-dropzone data-process-mode="remove_bg" data-subdir="profile" data-processed-target="profile_image_processed" data-bg-toggle="#heroAutoBgToggle">
          <input type="file" name="profile_image" accept="image/*">
          <div class="dropzone-label"><strong>Drop photo</strong> (auto removes background)</div>
        </div>
        <div class="preview-strip" data-preview>
          <?php if (!empty($hero['profile_image'])): ?>
            <div class="preview-thumb"><img src="<?= e(asset_url($hero['profile_image'])) ?>" alt="Profile"></div>
          <?php endif; ?>
        </div>
        <label class="checkbox-row" style="margin-top:8px;">
          <input type="checkbox" id="heroAutoBgToggle" name="auto_remove_bg_profile" value="1" checked> Auto Remove Background
        </label>
        <label class="checkbox-row" style="margin-top:6px;">
          <input type="checkbox" name="remove_profile_image" value="1"> Reset to default avatar
        </label>
      </div>

      <div class="form-group">
        <label>Glow Backdrop Image</label>
        <div class="dropzone" data-dropzone>
          <input type="file" name="profile_glow_image" accept="image/*">
          <div class="dropzone-label"><strong>Drop glow image</strong> or click</div>
        </div>
        <div class="preview-strip" data-preview>
          <?php if (!empty($hero['profile_glow_image'])): ?>
            <div class="preview-thumb"><img src="<?= e(asset_url($hero['profile_glow_image'])) ?>" alt="Glow"></div>
          <?php endif; ?>
        </div>
      </div>

      <div class="form-group">
        <label>Company Icon / Logo</label>
        <input type="hidden" name="company_logo_processed" value="">
        <div class="dropzone" data-dropzone data-process-mode="remove_bg" data-subdir="profile" data-processed-target="company_logo_processed" data-bg-toggle="#companyAutoBgToggle">
          <input type="file" name="current_company_logo" accept="image/*">
          <div class="dropzone-label"><strong>Drop company logo</strong> or click</div>
        </div>
        <div class="preview-strip" data-preview>
          <?php if (!empty($hero['current_company_logo'])): ?>
            <div class="preview-thumb"><img src="<?= e(asset_url($hero['current_company_logo'])) ?>" alt="Company"></div>
          <?php endif; ?>
        </div>
        <label class="checkbox-row" style="margin-top:8px;">
          <input type="checkbox" id="companyAutoBgToggle" name="auto_remove_bg_company" value="1" checked> Auto Remove Background
        </label>
      </div>
    </div>

    <button type="submit" class="btn btn-primary">Save Hero Section</button>
  </div>
</form>

<?php require_once __DIR__ . '/includes/layout_end.php'; ?>
