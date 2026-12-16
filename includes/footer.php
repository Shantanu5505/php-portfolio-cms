<?php
/**
 * Public Portfolio Footer & Contact Section (Preserving exact Footer.tsx)
 */

declare(strict_types=1);

$portfolioUserId = $portfolioUserId ?? resolve_public_portfolio_owner($pdo)['id'];
$socialLinks = $socialLinks ?? get_social_links($pdo, true, $portfolioUserId);

function render_social_svg(string $key): string
{
    return match (strtolower($key)) {
        'github' => '<svg style="width:20px;height:20px;color:#fff;" fill="currentColor" viewBox="0 0 24 24"><path d="M12 0c-6.626 0-12 5.373-12 12 0 5.302 3.438 9.8 8.207 11.387.599.111.793-.261.793-.577v-2.234c-3.338.726-4.033-1.416-4.033-1.416-.546-1.387-1.333-1.756-1.333-1.756-1.089-.745.083-.729.083-.729 1.205.084 1.839 1.237 1.839 1.237 1.07 1.834 2.807 1.304 3.492.997.107-.775.418-1.305.762-1.604-2.665-.305-5.467-1.334-5.467-5.931 0-1.311.469-2.381 1.236-3.221-.124-.303-.535-1.524.117-3.176 0 0 1.008-.322 3.301 1.23.957-.266 1.983-.399 3.003-.404 1.02.005 2.047.138 3.006.404 2.291-1.552 3.297-1.23 3.297-1.23.653 1.653.242 2.874.118 3.176.77.84 1.235 1.911 1.235 3.221 0 4.609-2.807 5.624-5.479 5.921.43.372.823 1.102.823 2.222v3.293c0 .319.192.694.801.576 4.765-1.589 8.199-6.086 8.199-11.386 0-6.627-5.373-12-12-12z"/></svg>',
        'linkedin' => '<svg style="width:20px;height:20px;color:#fff;" fill="currentColor" viewBox="0 0 24 24"><path d="M20.447 20.452h-3.554v-5.569c0-1.328-.027-3.037-1.852-3.037-1.853 0-2.136 1.445-2.136 2.939v5.667H9.351V9h3.414v1.561h.046c.477-.9 1.637-1.85 3.37-1.85 3.601 0 4.267 2.37 4.267 5.455v6.286zM5.337 7.433c-1.144 0-2.063-.926-2.063-2.065 0-1.138.92-2.063 2.063-2.063 1.14 0 2.064.925 2.064 2.063 0 1.139-.925 2.065-2.064 2.065zm1.782 13.019H3.555V9h3.564v11.452zM22.225 0H1.771C.792 0 0 .774 0 1.729v20.542C0 23.227.792 24 1.771 24h20.451C23.2 24 24 23.227 24 22.271V1.729C24 .774 23.2 0 22.222 0h.003z"/></svg>',
        'twitter' => '<svg style="width:18px;height:18px;color:#fff;" fill="currentColor" viewBox="0 0 24 24"><path d="M18.244 2.25h3.308l-7.227 8.26 8.502 11.24H16.17l-5.214-6.817L4.99 21.75H1.68l7.73-8.835L1.254 2.25H8.08l4.713 6.231zm-1.161 17.52h1.833L7.084 4.126H5.117z"/></svg>',
        'instagram' => '<svg style="width:18px;height:18px;color:#fff;" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><rect x="2" y="2" width="20" height="20" rx="5"/><path d="M16 11.37A4 4 0 1 1 12.63 8 4 4 0 0 1 16 11.37z"/><line x1="17.5" y1="6.5" x2="17.51" y2="6.5"/></svg>',
        default => '<svg style="width:18px;height:18px;color:#fff;" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"/><line x1="2" y1="12" x2="22" y2="12"/><path d="M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10 15.3 15.3 0 0 1 4-10z"/></svg>',
    };
}
?>
  <footer id="contact" class="site-footer">
    <div class="container-6xl">
      <div class="footer-contact-header">
        <h2 class="section-heading" style="margin-bottom:1.5rem;">
          <?= e($settings['contact_heading'] ?? 'Contact') ?>
        </h2>
        <p class="footer-contact-intro">
          <?= e($settings['contact_intro'] ?? '') ?>
        </p>
        <?php if (!empty($settings['contact_email'])): ?>
          <a href="mailto:<?= e($settings['contact_email']) ?>" class="footer-email-link">
            <?= e($settings['contact_email']) ?>
          </a>
        <?php endif; ?>

        <?php if (!empty($settings['contact_phone']) || !empty($settings['contact_location'])): ?>
          <div class="contact-meta-row">
            <?php if (!empty($settings['contact_phone'])): ?>
              <span>&#9742; <?= e($settings['contact_phone']) ?></span>
            <?php endif; ?>
            <?php if (!empty($settings['contact_location'])): ?>
              <span>&#9906; <?= e($settings['contact_location']) ?></span>
            <?php endif; ?>
          </div>
        <?php endif; ?>

        <?php if (!empty($settings['show_contact_form'])): ?>
          <div class="contact-form-box glass-card">
            <form id="portfolioContactForm" method="POST" action="<?= e(app_url('ajax_contact.php')) ?>">
              <?= csrf_field() ?>
              <input type="hidden" name="portfolio_user_id" value="<?= (int)$portfolioUserId ?>">
              <div style="display:grid; grid-template-columns:repeat(auto-fit,minmax(190px,1fr)); gap:0.75rem;">
                <input type="text" name="sender_name" class="contact-input" placeholder="Your Name" required>
                <input type="email" name="sender_email" class="contact-input" placeholder="Your Email" required>
              </div>
              <input type="text" name="subject" class="contact-input" placeholder="Subject (optional)">
              <textarea name="message" rows="3" class="contact-input" placeholder="Write your message..." required style="resize:vertical;"></textarea>
              <div style="display:flex; align-items:center; justify-content:space-between; gap:1rem; flex-wrap:wrap;">
                <button type="submit" class="btn-purple-glow" style="border:none; cursor:pointer; font-family:inherit;">
                  Send Message
                </button>
                <span id="contactFormStatus" style="font-size:0.85rem;"></span>
              </div>
            </form>
          </div>
        <?php endif; ?>
      </div>

      <!-- Social Media Icons -->
      <?php if (!empty($socialLinks)): ?>
        <div class="social-icons-row">
          <?php foreach ($socialLinks as $soc): ?>
            <a
              href="<?= e(sanitize_url($soc['url'])) ?>"
              target="_blank"
              rel="noopener noreferrer"
              class="social-icon-btn"
              aria-label="<?= e($soc['platform']) ?>"
              title="<?= e($soc['platform']) ?>"
            >
              <?php if (!empty($soc['icon_path'])): ?>
                <img src="<?= e(asset_url($soc['icon_path'])) ?>" alt="<?= e($soc['platform']) ?>" style="width:20px; height:20px; object-fit:contain;">
              <?php else: ?>
                <?= render_social_svg($soc['icon_key'] ?? 'globe') ?>
              <?php endif; ?>
            </a>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>

      <div class="footer-bottom">
        <p class="footer-copy"><?= e($settings['footer_copyright'] ?? '') ?></p>
        <?php if (!empty($settings['footer_note'])): ?>
          <p class="footer-note"><?= e($settings['footer_note']) ?></p>
        <?php endif; ?>
      </div>
    </div>
  </footer>
</main>

<!-- Project Details & Multi-Image Gallery Modal -->
<div class="pm-modal-backdrop" id="projectModal" role="dialog" aria-modal="true" aria-labelledby="pmTitle">
  <div class="pm-modal-dialog">
    <div class="pm-modal-header">
      <div>
        <p id="pmCategory" class="project-kicker" style="font-size:0.9rem; margin-bottom:0.25rem;"></p>
        <h3 id="pmTitle" style="margin:0; font-size:1.5rem;"></h3>
      </div>
      <button type="button" class="pm-close-btn" id="pmClose" aria-label="Close modal">&times;</button>
    </div>
    <p id="pmDesc" style="color:rgba(255,255,255,0.86); font-size:0.96rem; line-height:1.65;"></p>
    <div id="pmTech" class="project-tech-row"></div>
    <div id="pmLinks" style="display:flex; flex-wrap:wrap; gap:0.75rem; margin-top:1.25rem;"></div>
    <div id="pmGallery" class="pm-gallery-grid"></div>
  </div>
</div>

<script src="<?= e(asset_url('assets/js/portfolio.js')) ?>"></script>
</body>
</html>
