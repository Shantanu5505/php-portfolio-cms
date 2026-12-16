<?php
/**
 * Admin: About Section Management
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/media_processor.php';
$currentAdmin = require_admin_auth(false);
$pdo = getDB();
$uid = (int)$currentAdmin['id'];

$about = get_about($pdo, $uid);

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
    if ($processedAbout !== '' && is_valid_uploaded_asset_path($processedAbout, 'profile', (int)($currentAdmin['portfolio_id'] ?? 0))) {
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

    $nodeTitles = is_array($_POST['node_title'] ?? null) ? $_POST['node_title'] : [];
    $nodeTags   = is_array($_POST['node_tag'] ?? null) ? $_POST['node_tag'] : [];
    $nodeItems  = is_array($_POST['node_items'] ?? null) ? $_POST['node_items'] : [];
    $bioNodesPayload = [];
    foreach ($nodeTitles as $idx => $rawTitle) {
        $title = trim((string)$rawTitle);
        $tag   = trim((string)($nodeTags[$idx] ?? ''));
        $rawList = (string)($nodeItems[$idx] ?? '');
        $items = array_values(array_filter(array_map('trim', preg_split('/\r?\n/', $rawList) ?: []), static fn($s) => $s !== ''));
        if ($title === '' && empty($items)) {
            continue;
        }
        $bioNodesPayload[] = [
            'title' => $title !== '' ? $title : 'Section ' . (count($bioNodesPayload) + 1),
            'tag'   => $tag,
            'items' => $items,
        ];
    }
    $bioNodesJson = !empty($bioNodesPayload) ? json_encode($bioNodesPayload, JSON_UNESCAPED_UNICODE) : null;

    $stmt = $pdo->prepare(
        'UPDATE about SET
            headline_prefix = ?, headline_highlight = ?, headline_subtext = ?,
            description = ?, profile_image = ?, illustration_image = ?,
            education_summary = ?, achievements = ?, bio_nodes = ?
         WHERE id = ? AND user_id = ?'
    );
    $stmt->execute([
        trim((string)($_POST['headline_prefix'] ?? ($about['headline_prefix'] ?? ''))),
        trim((string)($_POST['headline_highlight'] ?? '')),
        trim((string)($_POST['headline_subtext'] ?? ($about['headline_subtext'] ?? ''))),
        trim((string)($_POST['description'] ?? '')),
        $profileImg,
        $illusImg,
        trim((string)($_POST['education_summary'] ?? ($about['education_summary'] ?? ''))),
        trim((string)($_POST['achievements'] ?? ($about['achievements'] ?? ''))),
        $bioNodesJson,
        (int)$about['id'],
        $uid,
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
      <h2>My Biography &amp; Goal</h2>
    </div>

    <div class="form-group">
      <label>Biography Paragraphs</label>
      <textarea name="description" class="form-control" rows="5" placeholder="Write 1 or 2 short paragraphs about your journey, skills, and what you build..."><?= e($about['description'] ?? '') ?></textarea>
      <span class="form-hint">Shown cleanly beside your portrait in the My Biography section (blank line separates paragraphs).</span>
    </div>

    <div class="grid-2">
      <div class="form-group">
        <label>Biography Subtitle</label>
        <input type="text" name="headline_subtext" class="form-control" placeholder="e.g. A Journey of Learning, Building and Innovating" value="<?= e($about['headline_subtext'] ?? '') ?>">
      </div>
      <div class="form-group">
        <label>My Goal Statement</label>
        <input type="text" name="headline_highlight" class="form-control" placeholder="e.g. Building intelligent, scalable AI &amp; software solutions" value="<?= e($about['headline_highlight'] ?? '') ?>" required>
      </div>
    </div>

    <div class="form-group">
      <label>Highlight / Motto Pill (Optional)</label>
      <input type="text" name="achievements" class="form-control" placeholder="e.g. Always curious. Always learning." value="<?= e($about['achievements'] ?? '') ?>">
    </div>
  </div>

  <div class="panel-card">
    <div class="panel-header">
      <h2>Biography Portrait Photo (Optional)</h2>
    </div>

    <div class="form-group">
      <label>Profile Portrait Photo (defaults to Hero portrait if empty)</label>
      <input type="hidden" name="about_profile_processed" value="">
      <div class="dropzone" data-dropzone data-process-mode="remove_bg" data-subdir="profile" data-processed-target="about_profile_processed" data-bg-toggle="#aboutAutoBgToggle">
        <input type="file" name="profile_image" accept="image/*">
        <div class="dropzone-label"><strong>Drag &amp; drop raw photo</strong> (Auto removes background cleanly)</div>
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

    <button type="submit" class="btn btn-primary">Save Biography Section</button>
  </div>
</form>

<?php require_once __DIR__ . '/includes/layout_end.php'; ?>
