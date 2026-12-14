<?php
/**
 * Admin: Projects CRUD, Multi-Image Gallery & Drag-and-Drop Ordering
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
$currentAdmin = require_admin_auth(false);
$pdo = getDB();

$editId = isset($_GET['edit']) ? (int)$_GET['edit'] : 0;
$editProject = null;
$editGallery = [];
if ($editId > 0) {
    $st = $pdo->prepare('SELECT * FROM projects WHERE id = ?');
    $st->execute([$editId]);
    $editProject = $st->fetch() ?: null;
    if ($editProject) {
        $gs = $pdo->prepare('SELECT * FROM project_images WHERE project_id = ? ORDER BY sort_order ASC, id ASC');
        $gs->execute([$editId]);
        $editGallery = $gs->fetchAll();
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) {
        set_flash('error', 'Invalid CSRF token.');
        header('Location: ' . app_url('admin/projects.php'));
        exit;
    }

    $action = (string)($_POST['action'] ?? 'save');

    if ($action === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        $st = $pdo->prepare('SELECT title, thumbnail FROM projects WHERE id = ?');
        $st->execute([$id]);
        if ($row = $st->fetch()) {
            delete_uploaded_file($row['thumbnail']);
            $imgs = $pdo->prepare('SELECT image_path FROM project_images WHERE project_id = ?');
            $imgs->execute([$id]);
            foreach ($imgs->fetchAll() as $im) {
                delete_uploaded_file($im['image_path']);
            }
            $pdo->prepare('DELETE FROM projects WHERE id = ?')->execute([$id]);
            log_activity($pdo, $currentAdmin['id'], 'Delete', 'Projects', 'Deleted project: ' . $row['title']);
            set_flash('success', 'Project deleted successfully.');
        }
        header('Location: ' . app_url('admin/projects.php'));
        exit;
    }

    if ($action === 'delete_gallery_image') {
        $imgId = (int)($_POST['image_id'] ?? 0);
        $projId = (int)($_POST['project_id'] ?? 0);
        $st = $pdo->prepare('SELECT image_path FROM project_images WHERE id = ? AND project_id = ?');
        $st->execute([$imgId, $projId]);
        if ($row = $st->fetch()) {
            delete_uploaded_file($row['image_path']);
            $pdo->prepare('DELETE FROM project_images WHERE id = ?')->execute([$imgId]);
            log_activity($pdo, $currentAdmin['id'], 'Delete', 'Projects', 'Removed project gallery screenshot #' . $imgId);
            set_flash('success', 'Gallery screenshot removed.');
        }
        header('Location: ' . app_url('admin/projects.php?edit=' . $projId));
        exit;
    }

    $id = (int)($_POST['id'] ?? 0);
    $title = trim((string)($_POST['title'] ?? ''));
    $category = trim((string)($_POST['category'] ?? 'Web Development'));
    $overview = trim((string)($_POST['overview'] ?? ''));
    $description = trim((string)($_POST['description'] ?? ''));
    $technologies = trim((string)($_POST['technologies'] ?? ''));
    $githubUrl = sanitize_url($_POST['github_url'] ?? '');
    $liveUrl = sanitize_url($_POST['live_url'] ?? '');
    $isFeatured = !empty($_POST['is_featured']) ? 1 : 0;
    $isActive = !empty($_POST['is_active']) ? 1 : 0;

    if ($title === '' || $description === '') {
        set_flash('error', 'Project title and description are required.');
        header('Location: ' . app_url('admin/projects.php' . ($id ? '?edit=' . $id : '')));
        exit;
    }

    $thumbnail = 'assets/projects/project-1.png';
    if ($id > 0) {
        $st = $pdo->prepare('SELECT thumbnail FROM projects WHERE id = ?');
        $st->execute([$id]);
        $thumbnail = (string)($st->fetchColumn() ?: $thumbnail);
    }

    if (!empty($_FILES['thumbnail']['name'])) {
        $up = handle_file_upload($_FILES['thumbnail'], 'projects', 'image');
        if ($up['ok']) {
            if ($id > 0) {
                delete_uploaded_file($thumbnail);
            }
            $thumbnail = $up['path'];
        } else {
            set_flash('error', 'Thumbnail: ' . $up['error']);
            header('Location: ' . app_url('admin/projects.php' . ($id ? '?edit=' . $id : '')));
            exit;
        }
    }

    if ($id > 0) {
        $st = $pdo->prepare(
            'UPDATE projects SET
                title = ?, category = ?, overview = ?, description = ?, thumbnail = ?,
                technologies = ?, github_url = ?, live_url = ?, is_featured = ?, is_active = ?
             WHERE id = ?'
        );
        $st->execute([
            $title, $category, $overview, $description, $thumbnail,
            $technologies, $githubUrl, $liveUrl, $isFeatured, $isActive, $id
        ]);
        $projectId = $id;
        log_activity($pdo, $currentAdmin['id'], 'Update', 'Projects', 'Updated project: ' . $title);
        set_flash('success', 'Project updated successfully.');
    } else {
        $nextOrder = (int)$pdo->query('SELECT COALESCE(MAX(sort_order), 0) + 1 FROM projects')->fetchColumn();
        $st = $pdo->prepare(
            'INSERT INTO projects
                (title, category, overview, description, thumbnail, technologies, github_url, live_url, is_featured, sort_order, is_active)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $st->execute([
            $title, $category, $overview, $description, $thumbnail,
            $technologies, $githubUrl, $liveUrl, $isFeatured, $nextOrder, $isActive
        ]);
        $projectId = (int)$pdo->lastInsertId();
        log_activity($pdo, $currentAdmin['id'], 'Create', 'Projects', 'Added project: ' . $title);
        set_flash('success', 'New project added.');
    }

    // Handle multiple gallery screenshots upload
    if (!empty($_FILES['gallery']['name'][0])) {
        $maxGal = (int)$pdo->query("SELECT COALESCE(MAX(sort_order), 0) FROM project_images WHERE project_id = {$projectId}")->fetchColumn();
        $galCount = count($_FILES['gallery']['name']);
        $insImg = $pdo->prepare('INSERT INTO project_images (project_id, image_path, caption, sort_order) VALUES (?, ?, ?, ?)');
        for ($i = 0; $i < $galCount; $i++) {
            if (empty($_FILES['gallery']['name'][$i])) {
                continue;
            }
            $singleFile = [
                'name'     => $_FILES['gallery']['name'][$i],
                'type'     => $_FILES['gallery']['type'][$i],
                'tmp_name' => $_FILES['gallery']['tmp_name'][$i],
                'error'    => $_FILES['gallery']['error'][$i],
                'size'     => $_FILES['gallery']['size'][$i],
            ];
            $upG = handle_file_upload($singleFile, 'projects', 'image');
            if ($upG['ok']) {
                $maxGal++;
                $insImg->execute([$projectId, $upG['path'], $title . ' Screenshot ' . $maxGal, $maxGal]);
            }
        }
    }

    header('Location: ' . app_url('admin/projects.php'));
    exit;
}

$projects = get_projects($pdo, false);

$pageTitle = 'Projects Management';
$activeNav = 'projects';
require_once __DIR__ . '/includes/layout_start.php';
?>

<div class="panel-card">
  <div class="panel-header">
    <h2><?= $editProject ? 'Edit Project' : 'Add New Project' ?></h2>
    <?php if ($editProject): ?>
      <a href="<?= e(app_url('admin/projects.php')) ?>" class="btn btn-secondary btn-sm">Cancel Edit</a>
    <?php endif; ?>
  </div>

  <form method="POST" enctype="multipart/form-data">
    <?= csrf_field() ?>
    <input type="hidden" name="id" value="<?= (int)($editProject['id'] ?? 0) ?>">

    <div class="grid-2">
      <div class="form-group">
        <label>Project Title</label>
        <input type="text" name="title" class="form-control" placeholder="e.g. SaaS Analytics Dashboard" value="<?= e($editProject['title'] ?? '') ?>" required>
      </div>
      <div class="form-group">
        <label>Category</label>
        <input type="text" name="category" class="form-control" placeholder="e.g. UI/UX Design, Full-Stack Web, Mobile App" value="<?= e($editProject['category'] ?? 'UI/UX Design') ?>">
      </div>
    </div>

    <div class="form-group">
      <label>Short Overview</label>
      <input type="text" name="overview" class="form-control" placeholder="One-line summary shown in project preview" value="<?= e($editProject['overview'] ?? '') ?>">
    </div>

    <div class="form-group">
      <label>Full Description</label>
      <textarea name="description" class="form-control" rows="4" required><?= e($editProject['description'] ?? '') ?></textarea>
    </div>

    <div class="grid-3">
      <div class="form-group">
        <label>Technologies Used (comma-separated)</label>
        <input type="text" name="technologies" class="form-control" placeholder="PHP, MySQL, Figma, Tailwind CSS" value="<?= e($editProject['technologies'] ?? '') ?>">
      </div>
      <div class="form-group">
        <label>GitHub Repository URL</label>
        <input type="text" name="github_url" class="form-control" placeholder="https://github.com/..." value="<?= e($editProject['github_url'] ?? '') ?>">
      </div>
      <div class="form-group">
        <label>Live Demo / Project URL</label>
        <input type="text" name="live_url" class="form-control" placeholder="https://..." value="<?= e($editProject['live_url'] ?? '') ?>">
      </div>
    </div>

    <div class="grid-2">
      <div class="form-group">
        <label>Project Thumbnail (Drag &amp; Drop)</label>
        <div class="dropzone" data-dropzone>
          <input type="file" name="thumbnail" accept="image/*">
          <div class="dropzone-label"><strong>Drag &amp; drop thumbnail</strong> or click to browse</div>
        </div>
        <div class="preview-strip" data-preview>
          <?php if (!empty($editProject['thumbnail'])): ?>
            <div class="preview-thumb"><img src="<?= e(asset_url($editProject['thumbnail'])) ?>" alt="Thumbnail"></div>
          <?php endif; ?>
        </div>
      </div>

      <div class="form-group">
        <label>Additional Screenshots (Multiple Drag &amp; Drop)</label>
        <div class="dropzone" data-dropzone>
          <input type="file" name="gallery[]" accept="image/*" multiple>
          <div class="dropzone-label"><strong>Drop multiple screenshots</strong> or click to select</div>
        </div>
        <div class="preview-strip" data-preview></div>
      </div>
    </div>

    <div style="display:flex; gap:22px; margin-bottom:16px; flex-wrap:wrap;">
      <label class="checkbox-row">
        <input type="checkbox" name="is_featured" value="1" <?= (!isset($editProject['is_featured']) || (int)$editProject['is_featured'] === 1) ? 'checked' : '' ?>>
        Mark as Featured Project
      </label>
      <label class="checkbox-row">
        <input type="checkbox" name="is_active" value="1" <?= (!isset($editProject['is_active']) || (int)$editProject['is_active'] === 1) ? 'checked' : '' ?>>
        Visible on public portfolio
      </label>
    </div>

    <button type="submit" class="btn btn-primary"><?= $editProject ? 'Update Project' : 'Add Project' ?></button>
  </form>

  <?php if (!empty($editGallery)): ?>
    <div style="margin-top:24px; padding-top:20px; border-top:1px solid var(--admin-border);">
      <h3 style="margin:0 0 10px; font-size:0.96rem;">Saved Project Gallery (Drag to Reorder)</h3>
      <div class="sortable-list" data-sortable data-table="project_images">
        <?php foreach ($editGallery as $img): ?>
          <div class="sortable-item" data-id="<?= (int)$img['id'] ?>">
            <div class="item-main">
              <span class="drag-handle">&#9776;</span>
              <img src="<?= e(asset_url($img['image_path'])) ?>" alt="" class="item-thumb">
              <div class="item-info">
                <div class="item-title"><?= e($img['caption'] ?: basename($img['image_path'])) ?></div>
                <p class="item-meta"><?= e($img['image_path']) ?></p>
              </div>
            </div>
            <div class="item-actions">
              <form method="POST" onsubmit="return confirm('Remove this screenshot?');" style="margin:0;">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="delete_gallery_image">
                <input type="hidden" name="image_id" value="<?= (int)$img['id'] ?>">
                <input type="hidden" name="project_id" value="<?= (int)$editProject['id'] ?>">
                <button type="submit" class="btn btn-danger btn-sm">Remove</button>
              </form>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    </div>
  <?php endif; ?>
</div>

<div class="panel-card">
  <div class="panel-header">
    <h2>All Projects (Drag &amp; Drop to Reorder)</h2>
    <span class="badge badge-purple"><?= count($projects) ?> projects</span>
  </div>
  <p class="form-hint" style="margin-bottom:14px;">Drag project cards by the &#9776; handle to update display order on your live portfolio immediately.</p>

  <?php if (empty($projects)): ?>
    <p style="color:var(--admin-muted);">No projects added yet.</p>
  <?php else: ?>
    <div class="sortable-list" data-sortable data-table="projects">
      <?php foreach ($projects as $p): ?>
        <div class="sortable-item" data-id="<?= (int)$p['id'] ?>">
          <div class="item-main">
            <span class="drag-handle" title="Drag to reorder">&#9776;</span>
            <img src="<?= e(asset_url($p['thumbnail'])) ?>" alt="" class="item-thumb">
            <div class="item-info">
              <div class="item-title">
                <?= e($p['title']) ?>
                <?php if ((int)$p['is_featured'] === 1): ?>
                  <span class="badge badge-purple">Featured</span>
                <?php endif; ?>
                <?php if ((int)$p['is_active'] === 0): ?>
                  <span class="badge badge-slate">Hidden</span>
                <?php endif; ?>
              </div>
              <p class="item-meta">
                <?= e($p['category']) ?>
                <?= !empty($p['technologies']) ? ' · ' . e($p['technologies']) : '' ?>
                <?= !empty($p['gallery']) ? ' · ' . count($p['gallery']) . ' gallery image(s)' : '' ?>
              </p>
            </div>
          </div>
          <div class="item-actions">
            <a href="<?= e(app_url('admin/projects.php?edit=' . (int)$p['id'])) ?>" class="btn btn-secondary btn-sm">Edit</a>
            <form method="POST" onsubmit="return confirm('Delete this project and its screenshots?');" style="margin:0;">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="delete">
              <input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
              <button type="submit" class="btn btn-danger btn-sm">Delete</button>
            </form>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</div>

<?php require_once __DIR__ . '/includes/layout_end.php'; ?>
