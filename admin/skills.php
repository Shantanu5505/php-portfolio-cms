<?php
/**
 * Admin: Skills CRUD & Drag-and-Drop Reordering
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/media_processor.php';
$currentAdmin = require_admin_auth(false);
$pdo = getDB();

$editId = isset($_GET['edit']) ? (int)$_GET['edit'] : 0;
$editSkill = null;
if ($editId > 0) {
    $st = $pdo->prepare('SELECT * FROM skills WHERE id = ?');
    $st->execute([$editId]);
    $editSkill = $st->fetch() ?: null;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) {
        set_flash('error', 'Invalid CSRF token.');
        header('Location: ' . app_url('admin/skills.php'));
        exit;
    }

    $action = (string)($_POST['action'] ?? 'save');

    if ($action === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        $st = $pdo->prepare('SELECT name, icon_path FROM skills WHERE id = ?');
        $st->execute([$id]);
        if ($row = $st->fetch()) {
            delete_uploaded_file($row['icon_path']);
            $pdo->prepare('DELETE FROM skills WHERE id = ?')->execute([$id]);
            log_activity($pdo, $currentAdmin['id'], 'Delete', 'Skills', 'Deleted skill: ' . $row['name']);
            set_flash('success', 'Skill deleted.');
        }
        header('Location: ' . app_url('admin/skills.php'));
        exit;
    }

    $id = (int)($_POST['id'] ?? 0);
    $name = trim((string)($_POST['name'] ?? ''));
    $category = trim((string)($_POST['category'] ?? 'Technical'));
    $proficiency = max(1, min(100, (int)($_POST['proficiency'] ?? 80)));
    $isActive = !empty($_POST['is_active']) ? 1 : 0;

    if ($name === '') {
        set_flash('error', 'Skill name is required.');
        header('Location: ' . app_url('admin/skills.php' . ($id ? '?edit=' . $id : '')));
        exit;
    }

    $iconPath = '';
    if ($id > 0) {
        $st = $pdo->prepare('SELECT icon_path FROM skills WHERE id = ?');
        $st->execute([$id]);
        $iconPath = (string)($st->fetchColumn() ?: '');
    }

    if (!empty($_POST['remove_icon'])) {
        delete_uploaded_file($iconPath);
        $iconPath = '';
    }

    $processedIcon = trim((string)($_POST['skill_icon_processed'] ?? ''));
    if ($processedIcon !== '' && str_starts_with($processedIcon, 'uploads/skills/') && !str_contains($processedIcon, '..') && is_file(ROOT_PATH . '/' . $processedIcon)) {
        delete_uploaded_file($iconPath);
        $iconPath = $processedIcon;
    } elseif (!empty($_FILES['icon']['name'])) {
        $up = handle_file_upload($_FILES['icon'], 'skills', 'image');
        if ($up['ok']) {
            if (!empty($_POST['auto_remove_bg_skill'])) {
                $bgRes = process_remove_background(ROOT_PATH . '/' . $up['path'], 'skills');
                if ($bgRes['ok']) {
                    delete_uploaded_file($up['path']);
                    delete_uploaded_file($iconPath);
                    $iconPath = $bgRes['path'];
                } else {
                    delete_uploaded_file($iconPath);
                    $iconPath = $up['path'];
                }
            } else {
                delete_uploaded_file($iconPath);
                $iconPath = $up['path'];
            }
        } else {
            set_flash('error', 'Skill icon: ' . $up['error']);
            header('Location: ' . app_url('admin/skills.php' . ($id ? '?edit=' . $id : '')));
            exit;
        }
    }

    if ($id > 0) {
        $st = $pdo->prepare(
            'UPDATE skills SET name = ?, category = ?, icon_path = ?, proficiency = ?, is_active = ? WHERE id = ?'
        );
        $st->execute([$name, $category, $iconPath, $proficiency, $isActive, $id]);
        log_activity($pdo, $currentAdmin['id'], 'Update', 'Skills', 'Updated skill: ' . $name);
        set_flash('success', 'Skill updated successfully.');
    } else {
        $nextOrder = (int)$pdo->query('SELECT COALESCE(MAX(sort_order), 0) + 1 FROM skills')->fetchColumn();
        $st = $pdo->prepare(
            'INSERT INTO skills (name, category, icon_path, proficiency, sort_order, is_active) VALUES (?, ?, ?, ?, ?, ?)'
        );
        $st->execute([$name, $category, $iconPath, $proficiency, $nextOrder, $isActive]);
        log_activity($pdo, $currentAdmin['id'], 'Create', 'Skills', 'Added skill: ' . $name);
        set_flash('success', 'New skill added.');
    }

    header('Location: ' . app_url('admin/skills.php'));
    exit;
}

$skills = get_skills($pdo, false);

$pageTitle = 'Skills Management';
$activeNav = 'skills';
require_once __DIR__ . '/includes/layout_start.php';
?>

<div class="grid-2" style="align-items:start;">
  <div class="panel-card">
    <div class="panel-header">
      <h2><?= $editSkill ? 'Edit Skill' : 'Add New Skill' ?></h2>
      <?php if ($editSkill): ?>
        <a href="<?= e(app_url('admin/skills.php')) ?>" class="btn btn-secondary btn-sm">Cancel Edit</a>
      <?php endif; ?>
    </div>

    <form method="POST" enctype="multipart/form-data">
      <?= csrf_field() ?>
      <input type="hidden" name="id" value="<?= (int)($editSkill['id'] ?? 0) ?>">

      <div class="form-group">
        <label>Skill Name</label>
        <input type="text" name="name" class="form-control" placeholder="e.g. Figma, React, PHP" value="<?= e($editSkill['name'] ?? '') ?>" required>
      </div>

      <div class="grid-2">
        <div class="form-group">
          <label>Category</label>
          <input type="text" name="category" class="form-control" placeholder="e.g. Frontend, Design, Backend" value="<?= e($editSkill['category'] ?? 'Technical') ?>">
        </div>
        <div class="form-group">
          <label>Proficiency (%)</label>
          <input type="number" name="proficiency" class="form-control" min="1" max="100" value="<?= (int)($editSkill['proficiency'] ?? 85) ?>" required>
        </div>
      </div>

      <div class="form-group">
        <label>Skill Icon (Drag &amp; Drop)</label>
        <input type="hidden" name="skill_icon_processed" value="">
        <div class="dropzone" data-dropzone data-process-mode="remove_bg" data-subdir="skills" data-processed-target="skill_icon_processed" data-bg-toggle="#skillAutoBgToggle">
          <input type="file" name="icon" accept="image/*">
          <div class="dropzone-label"><strong>Drop icon</strong> or click to browse (PNG, SVG, WEBP)</div>
        </div>
        <div class="preview-strip" data-preview>
          <?php if (!empty($editSkill['icon_path'])): ?>
            <div class="preview-thumb"><img src="<?= e(asset_url($editSkill['icon_path'])) ?>" alt="Icon"></div>
          <?php endif; ?>
        </div>
        <label class="checkbox-row" style="margin-top:8px;">
          <input type="checkbox" id="skillAutoBgToggle" name="auto_remove_bg_skill" value="1" checked> Auto Remove Background
        </label>
        <?php if (!empty($editSkill['icon_path'])): ?>
          <label class="checkbox-row" style="margin-top:6px;">
            <input type="checkbox" name="remove_icon" value="1"> Remove current icon
          </label>
        <?php endif; ?>
      </div>

      <div class="form-group">
        <label class="checkbox-row">
          <input type="checkbox" name="is_active" value="1" <?= (!isset($editSkill['is_active']) || (int)$editSkill['is_active'] === 1) ? 'checked' : '' ?>>
          Visible on public portfolio
        </label>
      </div>

      <button type="submit" class="btn btn-primary"><?= $editSkill ? 'Update Skill' : 'Add Skill' ?></button>
    </form>
  </div>

  <div class="panel-card">
    <div class="panel-header">
      <h2>Skills Order (Drag &amp; Drop)</h2>
      <span class="badge badge-purple"><?= count($skills) ?> total</span>
    </div>
    <p class="form-hint" style="margin-bottom:14px;">Drag the handle (&#9776;) to reorder skills. Changes save automatically via AJAX.</p>

    <?php if (empty($skills)): ?>
      <p style="color:var(--admin-muted);">No skills added yet.</p>
    <?php else: ?>
      <div class="sortable-list" data-sortable data-table="skills">
        <?php foreach ($skills as $sk): ?>
          <div class="sortable-item" data-id="<?= (int)$sk['id'] ?>">
            <div class="item-main">
              <span class="drag-handle" title="Drag to reorder">&#9776;</span>
              <?php if (!empty($sk['icon_path'])): ?>
                <img src="<?= e(asset_url($sk['icon_path'])) ?>" alt="" class="item-thumb" style="width:42px; height:42px; object-fit:contain; padding:4px;">
              <?php endif; ?>
              <div class="item-info">
                <div class="item-title">
                  <?= e($sk['name']) ?>
                  <span class="badge badge-purple"><?= (int)$sk['proficiency'] ?>%</span>
                  <?php if ((int)$sk['is_active'] === 0): ?>
                    <span class="badge badge-slate">Hidden</span>
                  <?php endif; ?>
                </div>
                <p class="item-meta"><?= e($sk['category']) ?></p>
              </div>
            </div>
            <div class="item-actions">
              <a href="<?= e(app_url('admin/skills.php?edit=' . (int)$sk['id'])) ?>" class="btn btn-secondary btn-sm">Edit</a>
              <form method="POST" onsubmit="return confirm('Delete this skill?');" style="margin:0;">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="delete">
                <input type="hidden" name="id" value="<?= (int)$sk['id'] ?>">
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
