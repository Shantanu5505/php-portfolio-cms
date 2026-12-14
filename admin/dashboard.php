<?php
/**
 * Admin Dashboard Overview
 */

declare(strict_types=1);

$pageTitle = 'Dashboard Overview';
$activeNav = 'dashboard';
require_once __DIR__ . '/includes/layout_start.php';

$counts = [
    'projects'     => (int)$pdo->query('SELECT COUNT(*) FROM projects')->fetchColumn(),
    'skills'       => (int)$pdo->query('SELECT COUNT(*) FROM skills')->fetchColumn(),
    'certificates' => (int)$pdo->query('SELECT COUNT(*) FROM certifications')->fetchColumn(),
    'experience'   => (int)$pdo->query('SELECT COUNT(*) FROM experience')->fetchColumn(),
    'education'    => (int)$pdo->query('SELECT COUNT(*) FROM education')->fetchColumn(),
    'messages'     => (int)$pdo->query('SELECT COUNT(*) FROM contact_messages')->fetchColumn(),
];

$recentLogs = $pdo->query(
    'SELECT a.*, ad.username FROM activity_logs a LEFT JOIN admins ad ON a.admin_id = ad.id ORDER BY a.created_at DESC, a.id DESC LIMIT 10'
)->fetchAll();

$recentMessages = $pdo->query(
    'SELECT * FROM contact_messages ORDER BY created_at DESC, id DESC LIMIT 5'
)->fetchAll();
?>

<div class="stats-grid">
  <div class="stat-card">
    <span class="stat-label">Total Projects</span>
    <span class="stat-value"><?= $counts['projects'] ?></span>
    <a href="<?= e(app_url('admin/projects.php')) ?>" class="stat-link">Manage Projects &rarr;</a>
  </div>
  <div class="stat-card">
    <span class="stat-label">Total Skills</span>
    <span class="stat-value"><?= $counts['skills'] ?></span>
    <a href="<?= e(app_url('admin/skills.php')) ?>" class="stat-link">Manage Skills &rarr;</a>
  </div>
  <div class="stat-card">
    <span class="stat-label">Total Certificates</span>
    <span class="stat-value"><?= $counts['certificates'] ?></span>
    <a href="<?= e(app_url('admin/certificates.php')) ?>" class="stat-link">Manage Certificates &rarr;</a>
  </div>
  <div class="stat-card">
    <span class="stat-label">Experience Entries</span>
    <span class="stat-value"><?= $counts['experience'] ?></span>
    <a href="<?= e(app_url('admin/experience.php')) ?>" class="stat-link">Manage Experience &rarr;</a>
  </div>
  <div class="stat-card">
    <span class="stat-label">Total Messages</span>
    <span class="stat-value"><?= $counts['messages'] ?></span>
    <a href="<?= e(app_url('admin/messages.php')) ?>" class="stat-link">View Messages &rarr;</a>
  </div>
</div>

<div class="grid-2">
  <div class="panel-card">
    <div class="panel-header">
      <h2>Recent Updates</h2>
      <span class="badge badge-purple">Live Activity</span>
    </div>
    <?php if (empty($recentLogs)): ?>
      <p style="color:var(--admin-muted); font-size:0.9rem;">No recent activity logged yet.</p>
    <?php else: ?>
      <div class="table-wrap">
        <table class="admin-table">
          <thead>
            <tr>
              <th>Action</th>
              <th>Module</th>
              <th>Details</th>
              <th>When</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($recentLogs as $log): ?>
              <tr>
                <td><span class="badge badge-purple"><?= e($log['action']) ?></span></td>
                <td><?= e($log['module']) ?></td>
                <td><?= e($log['details']) ?></td>
                <td style="white-space:nowrap; color:var(--admin-muted); font-size:0.78rem;">
                  <?= e(date('M d, H:i', strtotime($log['created_at']))) ?>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </div>

  <div class="panel-card">
    <div class="panel-header">
      <h2>Latest Contact Messages</h2>
      <a href="<?= e(app_url('admin/messages.php')) ?>" class="btn btn-secondary btn-sm">View All</a>
    </div>
    <?php if (empty($recentMessages)): ?>
      <p style="color:var(--admin-muted); font-size:0.9rem;">No messages submitted yet. Visitors can submit inquiries from your portfolio contact section.</p>
    <?php else: ?>
      <div class="table-wrap">
        <table class="admin-table">
          <thead>
            <tr>
              <th>Sender</th>
              <th>Message</th>
              <th>Status</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($recentMessages as $msg): ?>
              <tr>
                <td>
                  <strong><?= e($msg['sender_name']) ?></strong><br>
                  <span style="font-size:0.78rem; color:var(--admin-muted);"><?= e($msg['sender_email']) ?></span>
                </td>
                <td><?= e(mb_strimwidth($msg['message'], 0, 75, '...')) ?></td>
                <td>
                  <?php if ((int)$msg['is_read'] === 0): ?>
                    <span class="badge badge-purple">Unread</span>
                  <?php else: ?>
                    <span class="badge badge-slate">Read</span>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </div>
</div>

<div class="panel-card">
  <div class="panel-header">
    <h2>Quick Actions</h2>
  </div>
  <div style="display:flex; flex-wrap:wrap; gap:10px;">
    <a href="<?= e(app_url('admin/resume_import.php')) ?>" class="btn btn-primary">&#9889; Upload Resume &amp; Auto-Extract</a>
    <a href="<?= e(app_url('admin/settings.php#signatureStudio')) ?>" class="btn btn-outline-purple">&#9998; Signature &amp; BG Studio</a>
    <a href="<?= e(app_url('admin/projects.php')) ?>" class="btn btn-secondary">+ Add / Reorder Projects</a>
    <a href="<?= e(app_url('admin/hero.php')) ?>" class="btn btn-secondary">Edit Hero &amp; Resume</a>
    <a href="<?= e(app_url('admin/skills.php')) ?>" class="btn btn-secondary">Manage Skills</a>
    <a href="<?= e(app_url('admin/experience.php')) ?>" class="btn btn-secondary">Manage Experience</a>
    <a href="<?= e(app_url('admin/settings.php')) ?>" class="btn btn-secondary">Contact &amp; Website Settings</a>
  </div>
</div>

<?php require_once __DIR__ . '/includes/layout_end.php'; ?>
