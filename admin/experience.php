<?php
/**
 * Admin: Work Experience & Internships CRUD + Drag-and-Drop Reorder
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/media_processor.php';
$currentAdmin = require_admin_auth(false);
$pdo = getDB();
$uid = (int)$currentAdmin['id'];

$editId = isset($_GET['edit']) ? (int)$_GET['edit'] : 0;
$editExp = null;
if ($editId > 0) {
    $st = $pdo->prepare('SELECT * FROM experience WHERE id = ? AND user_id = ?');
    $st->execute([$editId, $uid]);
    $editExp = $st->fetch() ?: null;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) {
        set_flash('error', 'Invalid CSRF token.');
        header('Location: ' . app_url('admin/experience.php'));
        exit;
    }

    $action = (string)($_POST['action'] ?? 'save');

    if ($action === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        $st = $pdo->prepare('SELECT title, logo_path FROM experience WHERE id = ? AND user_id = ?');
        $st->execute([$id, $uid]);
        if ($row = $st->fetch()) {
            delete_uploaded_file($row['logo_path']);
            $pdo->prepare('DELETE FROM experience WHERE id = ? AND user_id = ?')->execute([$id, $uid]);
            log_activity($pdo, $currentAdmin['id'], 'Delete', 'Experience', 'Deleted experience: ' . $row['title']);
            set_flash('success', 'Experience entry deleted.');
        }
        header('Location: ' . app_url('admin/experience.php'));
        exit;
    }

    $id = (int)($_POST['id'] ?? 0);
    $companyName = trim((string)($_POST['company_name'] ?? ''));
    $role = trim((string)($_POST['role'] ?? ''));
    $title = trim((string)($_POST['title'] ?? ''));
    if ($title === '') {
        $title = $role !== '' ? ($companyName !== '' ? "$role — $companyName" : $role) : $companyName;
    }
    if ($role === '' && $title !== '') {
        $role = $title;
    }
    $duration = trim((string)($_POST['duration'] ?? ''));
    $description = trim((string)($_POST['description'] ?? ''));
    $learnMoreUrl = sanitize_url($_POST['learn_more_url'] ?? '');
    $isActive = !empty($_POST['is_active']) ? 1 : 0;

    if ($role === '' || $description === '') {
        set_flash('error', 'Role / Position and Work Description are required.');
        header('Location: ' . app_url('admin/experience.php' . ($id ? '?edit=' . $id : '')));
        exit;
    }

    $logoPath = '';
    if ($id > 0) {
        $st = $pdo->prepare('SELECT logo_path FROM experience WHERE id = ? AND user_id = ?');
        $st->execute([$id, $uid]);
        $logoPath = (string)($st->fetchColumn() ?: $logoPath);
    }

    $processedLogo = trim((string)($_POST['exp_logo_processed'] ?? ''));
    if ($processedLogo !== '' && is_valid_uploaded_asset_path($processedLogo, 'experience', (int)($currentAdmin['portfolio_id'] ?? 0))) {
        if ($id > 0) {
            delete_uploaded_file($logoPath);
        }
        $logoPath = $processedLogo;
    } elseif (!empty($_FILES['logo']['name'])) {
        $up = handle_file_upload($_FILES['logo'], 'experience', 'image');
        if ($up['ok']) {
            if (!empty($_POST['auto_remove_bg_exp'])) {
                $bgRes = process_remove_background(ROOT_PATH . '/' . $up['path'], 'experience');
                if ($bgRes['ok']) {
                    delete_uploaded_file($up['path']);
                    if ($id > 0) {
                        delete_uploaded_file($logoPath);
                    }
                    $logoPath = $bgRes['path'];
                } else {
                    if ($id > 0) {
                        delete_uploaded_file($logoPath);
                    }
                    $logoPath = $up['path'];
                }
            } else {
                if ($id > 0) {
                    delete_uploaded_file($logoPath);
                }
                $logoPath = $up['path'];
            }
        } else {
            set_flash('error', 'Logo upload: ' . $up['error']);
            header('Location: ' . app_url('admin/experience.php' . ($id ? '?edit=' . $id : '')));
            exit;
        }
    }

    if ($id > 0) {
        $st = $pdo->prepare(
            'UPDATE experience SET title = ?, company_name = ?, role = ?, duration = ?, description = ?, logo_path = ?, learn_more_url = ?, is_active = ? WHERE id = ? AND user_id = ?'
        );
        $st->execute([$title, $companyName, $role, $duration, $description, $logoPath, $learnMoreUrl, $isActive, $id, $uid]);
        log_activity($pdo, $currentAdmin['id'], 'Update', 'Experience', 'Updated experience: ' . $title);
        set_flash('success', 'Experience entry updated.');
    } else {
        $stOrd = $pdo->prepare('SELECT COALESCE(MAX(sort_order), 0) + 1 FROM experience WHERE user_id = ?');
        $stOrd->execute([$uid]);
        $nextOrder = (int)$stOrd->fetchColumn();
        $st = $pdo->prepare(
            'INSERT INTO experience (user_id, title, company_name, role, duration, description, logo_path, learn_more_url, sort_order, is_active) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $st->execute([$uid, $title, $companyName, $role, $duration, $description, $logoPath, $learnMoreUrl, $nextOrder, $isActive]);
        log_activity($pdo, $currentAdmin['id'], 'Create', 'Experience', 'Added experience: ' . $title);
        set_flash('success', 'New experience entry added.');
    }

    header('Location: ' . app_url('admin/experience.php'));
    exit;
}

$entries = get_experience($pdo, false, $uid);

$pageTitle = 'Experience Management';
$activeNav = 'experience';
require_once __DIR__ . '/includes/layout_start.php';
?>

<div class="grid-2" style="align-items:start;">
  <div class="panel-card">
    <div class="panel-header">
      <h2><?= $editExp ? 'Edit Experience' : 'Add Experience / Internship' ?></h2>
      <?php if ($editExp): ?>
        <a href="<?= e(app_url('admin/experience.php')) ?>" class="btn btn-secondary btn-sm">Cancel Edit</a>
      <?php endif; ?>
    </div>

    <form method="POST" enctype="multipart/form-data">
      <?= csrf_field() ?>
      <input type="hidden" name="id" value="<?= (int)($editExp['id'] ?? 0) ?>">

      <div class="grid-2">
        <div class="form-group">
          <label>Role / Position</label>
          <input type="text" name="role" class="form-control" placeholder="e.g. AI Intern / Full-Stack Developer" value="<?= e(!empty($editExp['role']) ? $editExp['role'] : ($editExp['title'] ?? '')) ?>" required>
        </div>
        <div class="form-group">
          <label>Company / Organization</label>
          <input type="text" name="company_name" class="form-control" placeholder="e.g. Acme Corp" value="<?= e($editExp['company_name'] ?? '') ?>">
        </div>
      </div>

      <div class="grid-2">
        <div class="form-group">
          <label>Duration</label>
          <input type="text" name="duration" class="form-control" placeholder="e.g. Jun 2024 - Present" value="<?= e($editExp['duration'] ?? '') ?>">
        </div>
        <div class="form-group">
          <label>Reference / Verification Link (Optional)</label>
          <input type="text" name="learn_more_url" class="form-control" placeholder="https://..." value="<?= e($editExp['learn_more_url'] ?? '') ?>">
        </div>
      </div>

      <div class="form-group">
        <label>Work Description</label>
        <textarea name="description" class="form-control" rows="4" required><?= e($editExp['description'] ?? '') ?></textarea>
      </div>

      <div class="form-group">
        <label>Company Logo (Optional Drag &amp; Drop)</label>
        <input type="hidden" name="exp_logo_processed" value="">
        <div class="dropzone" data-dropzone data-process-mode="remove_bg" data-subdir="experience" data-processed-target="exp_logo_processed" data-bg-toggle="#expAutoBgToggle">
          <input type="file" name="logo" accept="image/*">
          <div class="dropzone-label"><strong>Drop company logo</strong> or click to browse</div>
        </div>
        <div class="preview-strip" data-preview>
          <?php if (!empty($editExp['logo_path']) && $editExp['logo_path'] !== 'assets/cards/card-1.png'): ?>
            <div class="preview-thumb"><img src="<?= e(asset_url($editExp['logo_path'])) ?>" alt="Logo"></div>
          <?php endif; ?>
        </div>
        <label class="checkbox-row" style="margin-top:8px;">
          <input type="checkbox" id="expAutoBgToggle" name="auto_remove_bg_exp" value="1" checked> Auto Remove Background
        </label>
      </div>

      <div class="form-group">
        <label class="checkbox-row">
          <input type="checkbox" name="is_active" value="1" <?= (!isset($editExp['is_active']) || (int)$editExp['is_active'] === 1) ? 'checked' : '' ?>>
          Visible on public portfolio
        </label>
      </div>

      <button type="submit" class="btn btn-primary"><?= $editExp ? 'Update Experience' : 'Add Experience' ?></button>
    </form>
  </div>

  <div class="panel-card">
    <div class="panel-header">
      <h2>Experience Entries (Drag &amp; Drop)</h2>
      <span class="badge badge-purple"><?= count($entries) ?> entries</span>
    </div>
    <p class="form-hint" style="margin-bottom:14px;">Drag entries to rearrange Work Experience cards via AJAX.</p>

    <?php if (empty($entries)): ?>
      <p style="color:var(--admin-muted);">No experience entries added yet.</p>
    <?php else: ?>
      <div class="sortable-list" data-sortable data-table="experience">
        <?php foreach ($entries as $exp): ?>
          <div class="sortable-item" data-id="<?= (int)$exp['id'] ?>">
            <div class="item-main">
              <span class="drag-handle">&#9776;</span>
              <img src="<?= e(asset_url($exp['logo_path'])) ?>" alt="" class="item-thumb" style="object-fit:contain; padding:4px;">
              <div class="item-info">
                <div class="item-title">
                  <?= e($exp['title']) ?>
                  <?php if ((int)$exp['is_active'] === 0): ?>
                    <span class="badge badge-slate">Hidden</span>
                  <?php endif; ?>
                </div>
                <p class="item-meta">
                  <?= e(implode(' · ', array_filter([$exp['company_name'], $exp['role'], $exp['duration']]))) ?>
                </p>
              </div>
            </div>
            <div class="item-actions">
              <a href="<?= e(app_url('admin/experience.php?edit=' . (int)$exp['id'])) ?>" class="btn btn-secondary btn-sm">Edit</a>
              <form method="POST" onsubmit="return confirm('Delete this experience entry?');" style="margin:0;">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="delete">
                <input type="hidden" name="id" value="<?= (int)$exp['id'] ?>">
                <button type="submit" class="btn btn-danger btn-sm">Delete</button>
              </form>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>
</div>

<?php require_once __DIR__ . '/includes/layout_end.php'; ?>
