<?php
/**
 * Admin: Contact Messages Inbox
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
$currentAdmin = require_admin_auth(false);
$pdo = getDB();
$uid = (int)$currentAdmin['id'];
ensure_multiuser_schema($pdo);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) {
        set_flash('error', 'Invalid CSRF token.');
        header('Location: ' . app_url('admin/messages.php'));
        exit;
    }

    $action = (string)($_POST['action'] ?? '');
    $id = (int)($_POST['id'] ?? 0);

    if ($action === 'toggle_read' && $id > 0) {
        $pdo->prepare('UPDATE contact_messages SET is_read = 1 - is_read WHERE id = ? AND user_id = ?')->execute([$id, $uid]);
        set_flash('success', 'Message status updated.');
    } elseif ($action === 'delete' && $id > 0) {
        $pdo->prepare('DELETE FROM contact_messages WHERE id = ? AND user_id = ?')->execute([$id, $uid]);
        log_activity($pdo, $currentAdmin['id'], 'Delete', 'Messages', 'Deleted contact message #' . $id);
        set_flash('success', 'Message deleted.');
    }

    header('Location: ' . app_url('admin/messages.php'));
    exit;
}

$stMsg = $pdo->prepare('SELECT * FROM contact_messages WHERE user_id = ? ORDER BY created_at DESC, id DESC');
$stMsg->execute([$uid]);
$messages = $stMsg->fetchAll();

$pageTitle = 'Contact Messages';
$activeNav = 'messages';
require_once __DIR__ . '/includes/layout_start.php';
?>

<div class="panel-card">
  <div class="panel-header">
    <h2>Submitted Messages (<?= count($messages) ?>)</h2>
    <a href="<?= e(app_url('admin/settings.php')) ?>" class="btn btn-secondary btn-sm">Edit Contact Details &rarr;</a>
  </div>

  <?php if (empty($messages)): ?>
    <p style="color:var(--admin-muted);">No contact messages received yet.</p>
  <?php else: ?>
    <div class="table-wrap">
      <table class="admin-table">
        <thead>
          <tr>
            <th>Sender</th>
            <th>Subject &amp; Message</th>
            <th>Received</th>
            <th>Status</th>
            <th>Actions</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($messages as $m): ?>
            <tr>
              <td style="min-width:170px;">
                <strong><?= e($m['sender_name']) ?></strong><br>
                <a href="mailto:<?= e($m['sender_email']) ?>" style="color:var(--admin-accent); font-size:0.82rem;"><?= e($m['sender_email']) ?></a>
              </td>
              <td>
                <?php if (!empty($m['subject'])): ?>
                  <strong><?= e($m['subject']) ?></strong><br>
                <?php endif; ?>
                <div style="white-space:pre-line; color:var(--admin-text);"><?= e($m['message']) ?></div>
              </td>
              <td style="white-space:nowrap; color:var(--admin-muted); font-size:0.8rem;">
                <?= e(date('M d, Y H:i', strtotime($m['created_at']))) ?>
              </td>
              <td>
                <?php if ((int)$m['is_read'] === 0): ?>
                  <span class="badge badge-purple">Unread</span>
                <?php else: ?>
                  <span class="badge badge-slate">Read</span>
                <?php endif; ?>
              </td>
              <td style="white-space:nowrap;">
                <div style="display:flex; gap:6px;">
                  <form method="POST" style="margin:0;">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="toggle_read">
                    <input type="hidden" name="id" value="<?= (int)$m['id'] ?>">
                    <button type="submit" class="btn btn-secondary btn-sm">
                      <?= (int)$m['is_read'] === 0 ? 'Mark Read' : 'Mark Unread' ?>
                    </button>
                  </form>
                  <form method="POST" onsubmit="return confirm('Delete this message?');" style="margin:0;">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="delete">
                    <input type="hidden" name="id" value="<?= (int)$m['id'] ?>">
                    <button type="submit" class="btn btn-danger btn-sm">Delete</button>
                  </form>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>

<?php require_once __DIR__ . '/includes/layout_end.php'; ?>
