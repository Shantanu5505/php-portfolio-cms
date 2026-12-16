<?php
/**
 * Admin Dashboard Overview — Synced with modern-folio Low-Box Aesthetic
 */

declare(strict_types=1);

$pageTitle = 'Dashboard Overview';
$activeNav = 'dashboard';
require_once __DIR__ . '/includes/layout_start.php';

$uid = (int)$currentAdmin['id'];
$countFor = function (string $table) use ($pdo, $uid): int {
    $st = $pdo->prepare("SELECT COUNT(*) FROM `{$table}` WHERE user_id = ?");
    $st->execute([$uid]);
    return (int)$st->fetchColumn();
};

$counts = [
    'projects'     => $countFor('projects'),
    'skills'       => $countFor('skills'),
    'certificates' => $countFor('certifications'),
    'experience'   => $countFor('experience'),
    'education'    => $countFor('education'),
    'messages'     => $countFor('contact_messages'),
];

$stLogs = $pdo->prepare(
    'SELECT a.*, ad.username FROM activity_logs a LEFT JOIN admins ad ON a.admin_id = ad.id WHERE a.admin_id = ? ORDER BY a.created_at DESC, a.id DESC LIMIT 10'
);
$stLogs->execute([$uid]);
$recentLogs = $stLogs->fetchAll();

$stMsgs = $pdo->prepare(
    'SELECT * FROM contact_messages WHERE user_id = ? ORDER BY created_at DESC, id DESC LIMIT 5'
);
$stMsgs->execute([$uid]);
$recentMessages = $stMsgs->fetchAll();

$portfolio = get_portfolio_by_user($pdo, $uid);
$slug = (string)($portfolio['slug'] ?? $currentAdmin['username']);
$isPublished = ($portfolio['status'] ?? 'draft') === 'published';
$publicUrl = portfolio_public_url($slug, true, false);
$previewUrl = portfolio_public_url($slug, false, true);
$publishedHref = portfolio_public_url($slug, false, false);
?>

<section class="admin-hero-banner">
  <div style="flex:1; min-width:260px;">
    <div style="display:flex; align-items:center; gap:10px; flex-wrap:wrap; margin-bottom:6px;">
      <span class="badge <?= $isPublished ? 'badge-green' : 'badge-purple' ?>">
        <?= $isPublished ? 'STATUS: PUBLISHED' : 'STATUS: DRAFT (Private)' ?>
      </span>
      <span style="font-family:'Geist Mono',monospace; font-size:0.74rem; color:var(--admin-muted);">
        ID #<?= (int)$portfolio['id'] ?> &middot; <?= e($currentAdmin['email'] ?? '') ?>
      </span>
    </div>
    <h2>Welcome back, <span><?= e($portfolio['owner_name'] ?: ($currentAdmin['full_name'] ?: $currentAdmin['username'])) ?></span>.</h2>
    <div class="admin-share-line">
      <span>Public URL:</span>
      <a href="<?= e($isPublished ? $publishedHref : $previewUrl) ?>" target="_blank" rel="noopener" id="publicPortfolioUrlText"><?= e($publicUrl) ?></a>
      <button type="button" class="btn btn-secondary btn-sm" id="copyPublicUrlBtn" data-copy-url="<?= e($publicUrl) ?>">Copy URL</button>
    </div>
  </div>
  <div style="display:flex; gap:8px; flex-wrap:wrap; align-items:center;">
    <a href="<?= e($previewUrl) ?>" target="_blank" rel="noopener" class="btn btn-outline-purple btn-sm">Preview Portfolio &#8599;</a>
    <?php if ($isPublished): ?>
      <a href="<?= e($publishedHref) ?>" target="_blank" rel="noopener" class="btn btn-primary btn-sm">View Published &#8599;</a>
      <form method="POST" action="<?= e(app_url('admin/portfolio_action.php')) ?>" style="margin:0;">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="save_draft">
        <button type="submit" class="btn btn-secondary btn-sm">Save as Draft / Unpublish</button>
      </form>
    <?php else: ?>
      <form method="POST" action="<?= e(app_url('admin/portfolio_action.php')) ?>" style="margin:0;">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="publish">
        <button type="submit" class="btn btn-primary btn-sm">&#9889; Publish Portfolio</button>
      </form>
    <?php endif; ?>
  </div>
</section>

<div class="panel-card" style="display:flex; align-items:center; justify-content:space-between; gap:16px; flex-wrap:wrap; padding:16px 20px;">
  <form method="POST" action="<?= e(app_url('admin/portfolio_action.php')) ?>" style="display:flex; align-items:center; gap:10px; flex-wrap:wrap; flex:1; margin:0;">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="update_slug">
    <label for="customSlugInput" style="font-family:'Geist Mono',monospace; font-size:0.78rem; color:var(--admin-muted); white-space:nowrap;">Custom URL Slug: /p/</label>
    <input id="customSlugInput" type="text" name="custom_slug" value="<?= e($slug) ?>" class="form-control" style="max-width:240px; padding:7px 11px; font-size:0.85rem;" pattern="[A-Za-z0-9_-]{2,80}" required>
    <button type="submit" class="btn btn-secondary btn-sm">Save Slug</button>
  </form>
  <form method="POST" action="<?= e(app_url('admin/portfolio_action.php')) ?>" onsubmit="return confirm('Permanently delete your entire portfolio, uploaded images, and account? This cannot be undone.');" style="margin:0;">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="delete_portfolio">
    <button type="submit" class="btn btn-danger btn-sm">Delete Portfolio</button>
  </form>
</div>

<div class="stats-grid">
  <div class="stat-card">
    <span class="stat-label">01 / Projects</span>
    <span class="stat-value"><?= $counts['projects'] ?></span>
    <a href="<?= e(app_url('admin/projects.php')) ?>" class="stat-link">Manage Projects &rarr;</a>
  </div>
  <div class="stat-card">
    <span class="stat-label">02 / Skills</span>
    <span class="stat-value"><?= $counts['skills'] ?></span>
    <a href="<?= e(app_url('admin/skills.php')) ?>" class="stat-link">Manage Skills &rarr;</a>
  </div>
  <div class="stat-card">
    <span class="stat-label">03 / Experience</span>
    <span class="stat-value"><?= $counts['experience'] ?></span>
    <a href="<?= e(app_url('admin/experience.php')) ?>" class="stat-link">Manage Experience &rarr;</a>
  </div>
  <div class="stat-card">
    <span class="stat-label">04 / Certificates</span>
    <span class="stat-value"><?= $counts['certificates'] ?></span>
    <a href="<?= e(app_url('admin/certificates.php')) ?>" class="stat-link">Manage Certificates &rarr;</a>
  </div>
  <div class="stat-card">
    <span class="stat-label">05 / Messages</span>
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
    <a href="<?= e(app_url('admin/hero.php')) ?>" class="btn btn-primary btn-sm">Edit Hero &amp; Portrait</a>
    <a href="<?= e(app_url('admin/about.php')) ?>" class="btn btn-secondary btn-sm">Edit Biography Nodes</a>
    <a href="<?= e(app_url('admin/projects.php')) ?>" class="btn btn-secondary btn-sm">+ Add / Reorder Projects</a>
    <a href="<?= e(app_url('admin/skills.php')) ?>" class="btn btn-secondary btn-sm">Manage Skills</a>
    <a href="<?= e(app_url('admin/experience.php')) ?>" class="btn btn-secondary btn-sm">Manage Experience</a>
    <a href="<?= e(app_url('admin/education.php')) ?>" class="btn btn-secondary btn-sm">Manage Education</a>
    <a href="<?= e(app_url('admin/settings.php#signatureStudio')) ?>" class="btn btn-outline-purple btn-sm">&#9998; Signature &amp; Settings</a>
  </div>
</div>

<?php require_once __DIR__ . '/includes/layout_end.php'; ?>
