<?php
/**
 * Admin: Social Links CRUD & Drag-and-Drop Reordering
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
$currentAdmin = require_admin_auth(false);
$pdo = getDB();
$uid = (int)$currentAdmin['id'];

$editId = isset($_GET['edit']) ? (int)$_GET['edit'] : 0;
$editSocial = null;
if ($editId > 0) {
    $st = $pdo->prepare('SELECT * FROM social_links WHERE id = ? AND user_id = ?');
    $st->execute([$editId, $uid]);
    $editSocial = $st->fetch() ?: null;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) {
        set_flash('error', 'Invalid CSRF token.');
        header('Location: ' . app_url('admin/social.php'));
        exit;
    }

    $action = (string)($_POST['action'] ?? 'save');

    if ($action === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        $st = $pdo->prepare('SELECT platform, icon_path FROM social_links WHERE id = ? AND user_id = ?');
        $st->execute([$id, $uid]);
        if ($row = $st->fetch()) {
            delete_uploaded_file($row['icon_path']);
            $pdo->prepare('DELETE FROM social_links WHERE id = ? AND user_id = ?')->execute([$id, $uid]);
            log_activity($pdo, $currentAdmin['id'], 'Delete', 'Social Links', 'Removed social link: ' . $row['platform']);
            set_flash('success', 'Social link removed.');
        }
        header('Location: ' . app_url('admin/social.php'));
        exit;
    }

    $id = (int)($_POST['id'] ?? 0);
    $platform = trim((string)($_POST['platform'] ?? ''));
    $url = sanitize_url($_POST['url'] ?? '');
    $iconKey = trim((string)($_POST['icon_key'] ?? 'globe'));
    $isActive = !empty($_POST['is_active']) ? 1 : 0;

    if ($platform === '' || $url === '') {
        set_flash('error', 'Platform name and URL are required.');
        header('Location: ' . app_url('admin/social.php' . ($id ? '?edit=' . $id : '')));
        exit;
    }

    $iconPath = '';
    if ($id > 0) {
        $st = $pdo->prepare('SELECT icon_path FROM social_links WHERE id = ? AND user_id = ?');
        $st->execute([$id, $uid]);
        $iconPath = (string)($st->fetchColumn() ?: '');
    }

    if (!empty($_POST['remove_icon'])) {
        delete_uploaded_file($iconPath);
        $iconPath = '';
    }

    if (!empty($_FILES['icon']['name'])) {
        $up = handle_file_upload($_FILES['icon'], 'branding', 'image');
        if ($up['ok']) {
            delete_uploaded_file($iconPath);
            $iconPath = $up['path'];
        } else {
            set_flash('error', 'Icon upload: ' . $up['error']);
            header('Location: ' . app_url('admin/social.php' . ($id ? '?edit=' . $id : '')));
            exit;
        }
    }

    if ($id > 0) {
        $st = $pdo->prepare(
            'UPDATE social_links SET platform = ?, url = ?, icon_path = ?, icon_key = ?, is_active = ? WHERE id = ? AND user_id = ?'
        );
        $st->execute([$platform, $url, $iconPath, $iconKey, $isActive, $id, $uid]);
        log_activity($pdo, $currentAdmin['id'], 'Update', 'Social Links', 'Updated social link: ' . $platform);
        set_flash('success', 'Social link updated.');
    } else {
        $stOrd = $pdo->prepare('SELECT COALESCE(MAX(sort_order), 0) + 1 FROM social_links WHERE user_id = ?');
        $stOrd->execute([$uid]);
        $nextOrder = (int)$stOrd->fetchColumn();
        $st = $pdo->prepare(
            'INSERT INTO social_links (user_id, platform, url, icon_path, icon_key, sort_order, is_active) VALUES (?, ?, ?, ?, ?, ?, ?)'
        );
        $st->execute([$uid, $platform, $url, $iconPath, $iconKey, $nextOrder, $isActive]);
        log_activity($pdo, $currentAdmin['id'], 'Create', 'Social Links', 'Added social link: ' . $platform);
        set_flash('success', 'Social link added.');
    }

    header('Location: ' . app_url('admin/social.php'));
    exit;
}

$links = get_social_links($pdo, false, $uid);
$iconOptions = ['instagram', 'github', 'linkedin', 'twitter', 'dribbble', 'behance', 'youtube', 'globe'];

$pageTitle = 'Social Links';
$activeNav = 'social';
require_once __DIR__ . '/includes/layout_start.php';
?>

<div class="grid-2" style="align-items:start;">
  <div class="panel-card">
    <div class="panel-header">
      <h2><?= $editSocial ? 'Edit Social Link' : 'Add Social Link' ?></h2>
      <?php if ($editSocial): ?>
        <a href="<?= e(app_url('admin/social.php')) ?>" class="btn btn-secondary btn-sm">Cancel Edit</a>
      <?php endif; ?>
    </div>

    <form method="POST" enctype="multipart/form-data">
      <?= csrf_field() ?>
      <input type="hidden" name="id" value="<?= (int)($editSocial['id'] ?? 0) ?>">

      <div class="grid-2">
        <div class="form-group">
          <label>Platform Name</label>
          <input type="text" name="platform" class="form-control" placeholder="e.g. GitHub, LinkedIn, Dribbble" value="<?= e($editSocial['platform'] ?? '') ?>" required>
        </div>
        <div class="form-group">
          <label>Built-in Vector Icon</label>
          <select name="icon_key" class="form-control">
            <?php foreach ($iconOptions as $opt): ?>
              <option value="<?= e($opt) ?>" <?= ($editSocial['icon_key'] ?? '') === $opt ? 'selected' : '' ?>>
                <?= e(ucfirst($opt)) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>
      </div>

      <div class="form-group">
        <label>Profile URL</label>
        <input type="text" name="url" class="form-control" placeholder="https://github.com/username" value="<?= e($editSocial['url'] ?? '') ?>" required>
      </div>

      <div class="form-group">
        <label>Or Upload Custom Icon Image (Optional)</label>
        <div class="dropzone" data-dropzone>
          <input type="file" name="icon" accept="image/*">
          <div class="dropzone-label"><strong>Drop icon</strong> or click to browse</div>
        </div>
        <div class="preview-strip" data-preview>
          <?php if (!empty($editSocial['icon_path'])): ?>
            <div class="preview-thumb"><img src="<?= e(asset_url($editSocial['icon_path'])) ?>" alt="Icon"></div>
          <?php endif; ?>
        </div>
        <?php if (!empty($editSocial['icon_path'])): ?>
          <label class="checkbox-row" style="margin-top:8px;">
            <input type="checkbox" name="remove_icon" value="1"> Use built-in vector icon instead
          </label>
        <?php endif; ?>
      </div>

      <div class="form-group">
        <label class="checkbox-row">
          <input type="checkbox" name="is_active" value="1" <?= (!isset($editSocial['is_active']) || (int)$editSocial['is_active'] === 1) ? 'checked' : '' ?>>
          Visible in footer
        </label>
      </div>

      <button type="submit" class="btn btn-primary"><?= $editSocial ? 'Update Social Link' : 'Add Social Link' ?></button>
    </form>
  </div>

  <div class="panel-card">
    <div class="panel-header">
      <h2>Social Links (Drag &amp; Drop)</h2>
      <span class="badge badge-purple"><?= count($links) ?> links</span>
    </div>
    <div class="sortable-list" data-sortable data-table="social_links">
      <?php foreach ($links as $lnk): ?>
        <div class="sortable-item" data-id="<?= (int)$lnk['id'] ?>">
          <div class="item-main">
            <span class="drag-handle">&#9776;</span>
            <div class="item-info">
              <div class="item-title">
                <?= e($lnk['platform']) ?>
                <span class="badge badge-slate"><?= e($lnk['icon_key']) ?></span>
              </div>
              <p class="item-meta"><?= e($lnk['url']) ?></p>
            </div>
          </div>
          <div class="item-actions">
            <a href="<?= e(app_url('admin/social.php?edit=' . (int)$lnk['id'])) ?>" class="btn btn-secondary btn-sm">Edit</a>
            <form method="POST" onsubmit="return confirm('Delete this link?');" style="margin:0;">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="delete">
              <input type="hidden" name="id" value="<?= (int)$lnk['id'] ?>">
              <button type="submit" class="btn btn-danger btn-sm">Delete</button>
            </form>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  </div>
</div>

<?php require_once __DIR__ . '/includes/layout_end.php'; ?>
