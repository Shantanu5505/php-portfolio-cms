<?php
/**
 * Admin: Certifications CRUD (Image/PDF Upload) & Drag-and-Drop Reorder
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
$currentAdmin = require_admin_auth(false);
$pdo = getDB();
$uid = (int)$currentAdmin['id'];

$editId = isset($_GET['edit']) ? (int)$_GET['edit'] : 0;
$editCert = null;
if ($editId > 0) {
    $st = $pdo->prepare('SELECT * FROM certifications WHERE id = ? AND user_id = ?');
    $st->execute([$editId, $uid]);
    $editCert = $st->fetch() ?: null;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) {
        set_flash('error', 'Invalid CSRF token.');
        header('Location: ' . app_url('admin/certificates.php'));
        exit;
    }

    $action = (string)($_POST['action'] ?? 'save');

    if ($action === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        $st = $pdo->prepare('SELECT name, file_path FROM certifications WHERE id = ? AND user_id = ?');
        $st->execute([$id, $uid]);
        if ($row = $st->fetch()) {
            delete_uploaded_file($row['file_path']);
            $pdo->prepare('DELETE FROM certifications WHERE id = ? AND user_id = ?')->execute([$id, $uid]);
            log_activity($pdo, $currentAdmin['id'], 'Delete', 'Certifications', 'Deleted certificate: ' . $row['name']);
            set_flash('success', 'Certificate deleted.');
        }
        header('Location: ' . app_url('admin/certificates.php'));
        exit;
    }

    $id = (int)($_POST['id'] ?? 0);
    $name = trim((string)($_POST['name'] ?? ''));
    $issuingOrg = trim((string)($_POST['issuing_org'] ?? ''));
    $issueDate = trim((string)($_POST['issue_date'] ?? ''));
    $credentialUrl = sanitize_url($_POST['credential_url'] ?? '');
    $isActive = !empty($_POST['is_active']) ? 1 : 0;

    if ($name === '' || $issuingOrg === '') {
        set_flash('error', 'Certificate name and issuing organization are required.');
        header('Location: ' . app_url('admin/certificates.php' . ($id ? '?edit=' . $id : '')));
        exit;
    }

    $filePath = '';
    $fileType = 'url';
    if ($id > 0) {
        $st = $pdo->prepare('SELECT file_path, file_type FROM certifications WHERE id = ? AND user_id = ?');
        $st->execute([$id, $uid]);
        if ($cur = $st->fetch()) {
            $filePath = (string)$cur['file_path'];
            $fileType = (string)$cur['file_type'];
        }
    }

    if (!empty($_POST['remove_file'])) {
        delete_uploaded_file($filePath);
        $filePath = '';
        $fileType = 'url';
    }

    if (!empty($_FILES['certificate_file']['name'])) {
        $up = handle_file_upload($_FILES['certificate_file'], 'certificates', 'certificate', 10485760);
        if ($up['ok']) {
            delete_uploaded_file($filePath);
            $filePath = $up['path'];
            $fileType = ($up['ext'] === 'pdf') ? 'pdf' : 'image';
        } else {
            set_flash('error', 'Certificate upload: ' . $up['error']);
            header('Location: ' . app_url('admin/certificates.php' . ($id ? '?edit=' . $id : '')));
            exit;
        }
    }

    if ($id > 0) {
        $st = $pdo->prepare(
            'UPDATE certifications SET name = ?, issuing_org = ?, issue_date = ?, credential_url = ?, file_path = ?, file_type = ?, is_active = ? WHERE id = ? AND user_id = ?'
        );
        $st->execute([$name, $issuingOrg, $issueDate, $credentialUrl, $filePath, $fileType, $isActive, $id, $uid]);
        log_activity($pdo, $currentAdmin['id'], 'Update', 'Certifications', 'Updated certificate: ' . $name);
        set_flash('success', 'Certificate updated.');
    } else {
        $stOrd = $pdo->prepare('SELECT COALESCE(MAX(sort_order), 0) + 1 FROM certifications WHERE user_id = ?');
        $stOrd->execute([$uid]);
        $nextOrder = (int)$stOrd->fetchColumn();
        $st = $pdo->prepare(
            'INSERT INTO certifications (user_id, name, issuing_org, issue_date, credential_url, file_path, file_type, sort_order, is_active) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $st->execute([$uid, $name, $issuingOrg, $issueDate, $credentialUrl, $filePath, $fileType, $nextOrder, $isActive]);
        log_activity($pdo, $currentAdmin['id'], 'Create', 'Certifications', 'Added certificate: ' . $name);
        set_flash('success', 'New certificate added.');
    }

    header('Location: ' . app_url('admin/certificates.php'));
    exit;
}

$certs = get_certifications($pdo, false, $uid);

$pageTitle = 'Certifications Management';
$activeNav = 'certifications';
require_once __DIR__ . '/includes/layout_start.php';
?>

<div class="grid-2" style="align-items:start;">
  <div class="panel-card">
    <div class="panel-header">
      <h2><?= $editCert ? 'Edit Certificate' : 'Add Certificate' ?></h2>
      <?php if ($editCert): ?>
        <a href="<?= e(app_url('admin/certificates.php')) ?>" class="btn btn-secondary btn-sm">Cancel Edit</a>
      <?php endif; ?>
    </div>

    <form method="POST" enctype="multipart/form-data">
      <?= csrf_field() ?>
      <input type="hidden" name="id" value="<?= (int)($editCert['id'] ?? 0) ?>">

      <div class="form-group">
        <label>Certificate Name</label>
        <input type="text" name="name" class="form-control" placeholder="e.g. Google UX Design Certificate" value="<?= e($editCert['name'] ?? '') ?>" required>
      </div>

      <div class="grid-2">
        <div class="form-group">
          <label>Issuing Organization</label>
          <input type="text" name="issuing_org" class="form-control" placeholder="e.g. Google / Coursera" value="<?= e($editCert['issuing_org'] ?? '') ?>" required>
        </div>
        <div class="form-group">
          <label>Issue Date</label>
          <input type="text" name="issue_date" class="form-control" placeholder="e.g. Aug 2025" value="<?= e($editCert['issue_date'] ?? '') ?>">
        </div>
      </div>

      <div class="form-group">
        <label>Verification URL (Optional)</label>
        <input type="text" name="credential_url" class="form-control" placeholder="https://coursera.org/verify/..." value="<?= e($editCert['credential_url'] ?? '') ?>">
      </div>

      <div class="form-group">
        <label>Certificate Image or PDF (Drag &amp; Drop)</label>
        <div class="dropzone" data-dropzone>
          <input type="file" name="certificate_file" accept="image/*,.pdf,application/pdf">
          <div class="dropzone-label"><strong>Drop image or PDF</strong> or click to browse (max 10 MB)</div>
        </div>
        <div class="preview-strip" data-preview>
          <?php if (!empty($editCert['file_path'])): ?>
            <?php if (($editCert['file_type'] ?? '') === 'pdf'): ?>
              <div class="preview-thumb"><div class="pdf-badge">PDF File</div></div>
            <?php else: ?>
              <div class="preview-thumb"><img src="<?= e(asset_url($editCert['file_path'])) ?>" alt="Certificate"></div>
            <?php endif; ?>
          <?php endif; ?>
        </div>
        <?php if (!empty($editCert['file_path'])): ?>
          <label class="checkbox-row" style="margin-top:8px;">
            <input type="checkbox" name="remove_file" value="1"> Remove uploaded file
          </label>
        <?php endif; ?>
      </div>

      <div class="form-group">
        <label class="checkbox-row">
          <input type="checkbox" name="is_active" value="1" <?= (!isset($editCert['is_active']) || (int)$editCert['is_active'] === 1) ? 'checked' : '' ?>>
          Visible on public portfolio
        </label>
      </div>

      <button type="submit" class="btn btn-primary"><?= $editCert ? 'Update Certificate' : 'Add Certificate' ?></button>
    </form>
  </div>

  <div class="panel-card">
    <div class="panel-header">
      <h2>Certificates (Drag &amp; Drop)</h2>
      <span class="badge badge-purple"><?= count($certs) ?> total</span>
    </div>
    <p class="form-hint" style="margin-bottom:14px;">Drag the &#9776; handle to reorder certificates via AJAX.</p>

    <?php if (empty($certs)): ?>
      <p style="color:var(--admin-muted);">No certificates added yet.</p>
    <?php else: ?>
      <div class="sortable-list" data-sortable data-table="certifications">
        <?php foreach ($certs as $c): ?>
          <div class="sortable-item" data-id="<?= (int)$c['id'] ?>">
            <div class="item-main">
              <span class="drag-handle">&#9776;</span>
              <?php if (!empty($c['file_path']) && $c['file_type'] === 'image'): ?>
                <img src="<?= e(asset_url($c['file_path'])) ?>" alt="" class="item-thumb">
              <?php endif; ?>
              <div class="item-info">
                <div class="item-title">
                  <?= e($c['name']) ?>
                  <?php if ($c['file_type'] === 'pdf' && !empty($c['file_path'])): ?>
                    <span class="badge badge-purple">PDF</span>
                  <?php endif; ?>
                </div>
                <p class="item-meta"><?= e($c['issuing_org']) ?><?= !empty($c['issue_date']) ? ' · ' . e($c['issue_date']) : '' ?></p>
              </div>
            </div>
            <div class="item-actions">
              <?php if (!empty($c['file_path'])): ?>
                <a href="<?= e(asset_url($c['file_path'])) ?>" target="_blank" class="btn btn-secondary btn-sm">File</a>
              <?php endif; ?>
              <a href="<?= e(app_url('admin/certificates.php?edit=' . (int)$c['id'])) ?>" class="btn btn-secondary btn-sm">Edit</a>
              <form method="POST" onsubmit="return confirm('Delete this certificate?');" style="margin:0;">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="delete">
                <input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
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
