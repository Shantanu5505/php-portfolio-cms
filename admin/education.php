<?php
/**
 * Admin: Education CRUD & Drag-and-Drop Reordering
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
$currentAdmin = require_admin_auth(false);
$pdo = getDB();
$uid = (int)$currentAdmin['id'];

$editId = isset($_GET['edit']) ? (int)$_GET['edit'] : 0;
$editEdu = null;
if ($editId > 0) {
    $st = $pdo->prepare('SELECT * FROM education WHERE id = ? AND user_id = ?');
    $st->execute([$editId, $uid]);
    $editEdu = $st->fetch() ?: null;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) {
        set_flash('error', 'Invalid CSRF token.');
        header('Location: ' . app_url('admin/education.php'));
        exit;
    }

    $action = (string)($_POST['action'] ?? 'save');

    if ($action === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        $st = $pdo->prepare('SELECT degree, institution FROM education WHERE id = ? AND user_id = ?');
        $st->execute([$id, $uid]);
        if ($row = $st->fetch()) {
            $pdo->prepare('DELETE FROM education WHERE id = ? AND user_id = ?')->execute([$id, $uid]);
            log_activity($pdo, $currentAdmin['id'], 'Delete', 'Education', 'Deleted education: ' . $row['degree'] . ' - ' . $row['institution']);
            set_flash('success', 'Education entry deleted.');
        }
        header('Location: ' . app_url('admin/education.php'));
        exit;
    }

    $id = (int)($_POST['id'] ?? 0);
    $institution = trim((string)($_POST['institution'] ?? ''));
    $university = trim((string)($_POST['university'] ?? ''));
    $degree = trim((string)($_POST['degree'] ?? ''));
    $branch = trim((string)($_POST['branch'] ?? ''));
    $academicYear = trim((string)($_POST['academic_year'] ?? ''));
    $grade = trim((string)($_POST['grade'] ?? ''));
    $description = trim((string)($_POST['description'] ?? ''));
    $isActive = !empty($_POST['is_active']) ? 1 : 0;

    if ($institution === '' || $degree === '' || $academicYear === '') {
        set_flash('error', 'College/Institution, Degree, and Academic Year are required.');
        header('Location: ' . app_url('admin/education.php' . ($id ? '?edit=' . $id : '')));
        exit;
    }

    if ($id > 0) {
        $st = $pdo->prepare(
            'UPDATE education SET institution = ?, university = ?, degree = ?, branch = ?, academic_year = ?, grade = ?, description = ?, is_active = ? WHERE id = ? AND user_id = ?'
        );
        $st->execute([$institution, $university, $degree, $branch, $academicYear, $grade, $description, $isActive, $id, $uid]);
        log_activity($pdo, $currentAdmin['id'], 'Update', 'Education', 'Updated education: ' . $degree);
        set_flash('success', 'Education entry updated.');
    } else {
        $stOrd = $pdo->prepare('SELECT COALESCE(MAX(sort_order), 0) + 1 FROM education WHERE user_id = ?');
        $stOrd->execute([$uid]);
        $nextOrder = (int)$stOrd->fetchColumn();
        $st = $pdo->prepare(
            'INSERT INTO education (user_id, institution, university, degree, branch, academic_year, grade, description, sort_order, is_active) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $st->execute([$uid, $institution, $university, $degree, $branch, $academicYear, $grade, $description, $nextOrder, $isActive]);
        log_activity($pdo, $currentAdmin['id'], 'Create', 'Education', 'Added education: ' . $degree);
        set_flash('success', 'New education entry added.');
    }

    header('Location: ' . app_url('admin/education.php'));
    exit;
}

$entries = get_education($pdo, false, $uid);

$pageTitle = 'Education Management';
$activeNav = 'education';
require_once __DIR__ . '/includes/layout_start.php';
?>

<div class="grid-2" style="align-items:start;">
  <div class="panel-card">
    <div class="panel-header">
      <h2><?= $editEdu ? 'Edit Education' : 'Add Education Entry' ?></h2>
      <?php if ($editEdu): ?>
        <a href="<?= e(app_url('admin/education.php')) ?>" class="btn btn-secondary btn-sm">Cancel Edit</a>
      <?php endif; ?>
    </div>

    <form method="POST">
      <?= csrf_field() ?>
      <input type="hidden" name="id" value="<?= (int)($editEdu['id'] ?? 0) ?>">

      <div class="form-group">
        <label>College / School Name</label>
        <input type="text" name="institution" class="form-control" placeholder="e.g. Institute of Computer Engineering" value="<?= e($editEdu['institution'] ?? '') ?>" required>
      </div>

      <div class="form-group">
        <label>University / Board</label>
        <input type="text" name="university" class="form-control" placeholder="e.g. State Technical University" value="<?= e($editEdu['university'] ?? '') ?>">
      </div>

      <div class="grid-2">
        <div class="form-group">
          <label>Degree</label>
          <input type="text" name="degree" class="form-control" placeholder="e.g. B.Tech / B.S." value="<?= e($editEdu['degree'] ?? '') ?>" required>
        </div>
        <div class="form-group">
          <label>Branch / Major</label>
          <input type="text" name="branch" class="form-control" placeholder="e.g. Computer Science" value="<?= e($editEdu['branch'] ?? '') ?>">
        </div>
      </div>

      <div class="grid-2">
        <div class="form-group">
          <label>Academic Year</label>
          <input type="text" name="academic_year" class="form-control" placeholder="e.g. 2021 - 2025" value="<?= e($editEdu['academic_year'] ?? '') ?>" required>
        </div>
        <div class="form-group">
          <label>CGPA / Percentage</label>
          <input type="text" name="grade" class="form-control" placeholder="e.g. 8.9 CGPA or 88%" value="<?= e($editEdu['grade'] ?? '') ?>">
        </div>
      </div>

      <div class="form-group">
        <label>Highlights / Coursework (Optional)</label>
        <textarea name="description" class="form-control" rows="3"><?= e($editEdu['description'] ?? '') ?></textarea>
      </div>

      <div class="form-group">
        <label class="checkbox-row">
          <input type="checkbox" name="is_active" value="1" <?= (!isset($editEdu['is_active']) || (int)$editEdu['is_active'] === 1) ? 'checked' : '' ?>>
          Visible on public portfolio
        </label>
      </div>

      <button type="submit" class="btn btn-primary"><?= $editEdu ? 'Update Education' : 'Add Education' ?></button>
    </form>
  </div>

  <div class="panel-card">
    <div class="panel-header">
      <h2>Education History (Drag &amp; Drop)</h2>
      <span class="badge badge-purple"><?= count($entries) ?> entries</span>
    </div>

    <?php if (empty($entries)): ?>
      <p style="color:var(--admin-muted);">No education entries added yet.</p>
    <?php else: ?>
      <div class="sortable-list" data-sortable data-table="education">
        <?php foreach ($entries as $ed): ?>
          <div class="sortable-item" data-id="<?= (int)$ed['id'] ?>">
            <div class="item-main">
              <span class="drag-handle">&#9776;</span>
              <div class="item-info">
                <div class="item-title">
                  <?= e($ed['degree']) ?><?= !empty($ed['branch']) ? ' — ' . e($ed['branch']) : '' ?>
                  <?php if (!empty($ed['grade'])): ?>
                    <span class="badge badge-green"><?= e($ed['grade']) ?></span>
                  <?php endif; ?>
                </div>
                <p class="item-meta">
                  <?= e($ed['institution']) ?>
                  <?= !empty($ed['university']) ? ' (' . e($ed['university']) . ')' : '' ?>
                  · <?= e($ed['academic_year']) ?>
                </p>
              </div>
            </div>
            <div class="item-actions">
              <a href="<?= e(app_url('admin/education.php?edit=' . (int)$ed['id'])) ?>" class="btn btn-secondary btn-sm">Edit</a>
              <form method="POST" onsubmit="return confirm('Delete this education entry?');" style="margin:0;">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="delete">
                <input type="hidden" name="id" value="<?= (int)$ed['id'] ?>">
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
