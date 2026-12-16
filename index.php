<?php
/**
 * Main Dynamic Portfolio Entry Point (Preserves exact Figma Portfolio layout & styling)
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/functions.php';
ensure_session();
csrf_token();

$pdo = getDB();
$portfolioOwner = resolve_public_portfolio_owner($pdo);
if (!empty($portfolioOwner['platform_landing'])) {
    ?>
    <!DOCTYPE html>
    <html lang="en">
    <head>
      <meta charset="UTF-8">
      <meta name="viewport" content="width=device-width, initial-scale=1.0">
      <title>CreatePortfolio — Build &amp; Publish Your Developer Portfolio</title>
      <link rel="icon" href="<?= e(asset_url('assets/images/favicon.ico')) ?>">
      <link href="https://fonts.googleapis.com/css2?family=Geist:wght@400;600;800&family=Geist+Mono:wght@500;700&display=swap" rel="stylesheet">
      <style>
        body { margin:0; min-height:100vh; display:flex; align-items:center; justify-content:center; padding:24px; background:#090810; color:#F8FAFC; font-family:'Geist',sans-serif; }
        .card { max-width:540px; width:100%; border:1px solid rgba(167,139,250,0.24); border-radius:20px; padding:38px 32px; background:#12101C; text-align:center; }
        .tag { font-family:'Geist Mono',monospace; font-size:0.75rem; color:#22D3EE; letter-spacing:0.08em; text-transform:uppercase; }
        h1 { margin:12px 0 10px; font-size:1.85rem; }
        p { margin:0 0 24px; color:#A1A1AA; font-size:0.95rem; line-height:1.55; }
        .actions { display:flex; gap:12px; justify-content:center; flex-wrap:wrap; }
        a { padding:11px 20px; border-radius:10px; font-size:0.88rem; font-weight:600; text-decoration:none; }
        .btn1 { background:linear-gradient(135deg,#7C3AED,#6366F1); color:#fff; }
        .btn2 { border:1px solid rgba(167,139,250,0.3); color:#F8FAFC; }
      </style>
    </head>
    <body>
      <div class="card">
        <div class="tag">Multi-User Portfolio Platform</div>
        <h1>Launch Your Portfolio at /p/your-name</h1>
        <p>Create your account, customize your Hero, Skills, Projects with auto-QR codes, Experience timelines, and publish your personal URL in minutes.</p>
        <div class="actions">
          <a href="<?= e(app_url('admin/register.php')) ?>" class="btn1">Create Your Portfolio</a>
          <a href="<?= e(app_url('admin/login.php')) ?>" class="btn2">Sign In</a>
        </div>
      </div>
    </body>
    </html>
    <?php
    exit;
}
if (!empty($portfolioOwner['not_found'])) {
    http_response_code(404);
    ?>
    <!DOCTYPE html>
    <html lang="en">
    <head>
      <meta charset="UTF-8">
      <meta name="viewport" content="width=device-width, initial-scale=1.0">
      <title>Portfolio Not Found</title>
      <link rel="icon" href="<?= e(asset_url('assets/images/favicon.ico')) ?>">
      <link href="https://fonts.googleapis.com/css2?family=Geist:wght@400;600;800&family=Geist+Mono:wght@500;700&display=swap" rel="stylesheet">
      <style>
        body { margin:0; min-height:100vh; display:flex; align-items:center; justify-content:center; padding:24px; background:#090810; color:#F8FAFC; font-family:'Geist',sans-serif; }
        .card { max-width:460px; width:100%; border:1px solid rgba(167,139,250,0.22); border-radius:20px; padding:34px 28px; background:#12101C; text-align:center; }
        .tag { font-family:'Geist Mono',monospace; font-size:0.75rem; color:#22D3EE; letter-spacing:0.08em; text-transform:uppercase; }
        h1 { margin:10px 0 8px; font-size:1.6rem; }
        p { margin:0 0 22px; color:#A1A1AA; font-size:0.92rem; line-height:1.5; }
        .actions { display:flex; gap:10px; justify-content:center; flex-wrap:wrap; }
        a { padding:10px 18px; border-radius:10px; font-size:0.86rem; font-weight:600; text-decoration:none; }
        .btn1 { background:linear-gradient(135deg,#7C3AED,#6366F1); color:#fff; }
        .btn2 { border:1px solid rgba(167,139,250,0.3); color:#F8FAFC; }
      </style>
    </head>
    <body>
      <div class="card">
        <div class="tag">404 // Unknown or Unpublished Handle</div>
        <h1>Portfolio /p/<?= e($portfolioOwner['slug'] ?: $portfolioOwner['username']) ?> not found</h1>
        <p>This portfolio does not exist or is currently saved as a private draft.</p>
        <div class="actions">
          <a href="<?= e(app_url('admin/register.php')) ?>" class="btn1">Create Your Portfolio</a>
          <a href="<?= e(app_url('')) ?>" class="btn2">Go to Main Showcase</a>
        </div>
      </div>
    </body>
    </html>
    <?php
    exit;
}
$portfolioUserId = (int)$portfolioOwner['id'];
$portfolioId = (int)($portfolioOwner['portfolio_id'] ?? 0);
$portfolioSlug = (string)($portfolioOwner['slug'] ?? '');
$portfolioUsername = (string)($portfolioOwner['username'] ?? '');
$isPreviewMode = !empty($portfolioOwner['is_preview']);

$settings       = get_site_settings($pdo, $portfolioUserId);
$hero           = get_hero($pdo, $portfolioUserId);
$about          = get_about($pdo, $portfolioUserId);
$experiences    = get_experience($pdo, true, $portfolioUserId);
$projects       = get_projects($pdo, true, $portfolioUserId);
$skills         = !empty($settings['show_skills']) ? get_skills($pdo, true, $portfolioUserId) : [];
$education      = !empty($settings['show_education']) ? get_education($pdo, true, $portfolioUserId) : [];
$certifications = !empty($settings['show_certifications']) ? get_certifications($pdo, true, $portfolioUserId) : [];
$socialLinks    = get_social_links($pdo, true, $portfolioUserId);

$typingRoles = json_decode((string)($hero['typing_roles'] ?? '[]'), true);
if (!is_array($typingRoles) || empty($typingRoles)) {
    $typingRoles = ['Software Engineer', 'UI/UX Designer', 'Full-Stack Developer'];
}

$activeTemplate = (string)($_GET['tpl'] ?? ($settings['active_template'] ?? 'modern-folio'));
if ($activeTemplate !== 'figma-portfolio') {
    require __DIR__ . '/templates/modern-folio/index.php';
    exit;
}

require_once __DIR__ . '/includes/header.php';
?>

<!-- HERO / BANNER SECTION -->
<section id="home" class="hero-section">
  <div class="container-6xl">
    <div class="hero-top-row">
      <!-- Left side: Avatar + Glow -->
      <div class="hero-avatar-col">
        <div class="hero-avatar-stack">
          <!-- Mobile greeting above avatar -->
          <div class="hero-hello-mobile">
            <div class="hero-hello-inner">
              <img src="<?= e(asset_url('assets/images/arrow.png')) ?>" alt="Arrow pointer" class="hero-arrow-mobile">
              <p class="hero-hello-text">
                <?= e($hero['greeting_prefix'] ?? 'Hello! I Am') ?>
                <span class="text-purple-accent"><?= e($hero['name'] ?? '') ?></span>
              </p>
            </div>
          </div>

          <img
            src="<?= e(asset_url($hero['profile_image'] ?? 'assets/images/me.png')) ?>"
            alt="<?= e($hero['name'] ?? 'Profile') ?>"
            class="hero-avatar-fg"
          >
          <img
            src="<?= e(asset_url($hero['profile_glow_image'] ?? 'assets/images/me-glow.png')) ?>"
            alt=""
            class="hero-avatar-glow"
          >
        </div>
      </div>

      <!-- Right side: Headline -->
      <div class="hero-text-col">
        <div class="hero-hello-desktop">
          <img src="<?= e(asset_url('assets/images/arrow.png')) ?>" alt="Arrow pointer" class="hero-arrow-desktop">
          <div class="hero-hello-desktop-box">
            <p class="hero-hello-text">
              <?= e($hero['greeting_prefix'] ?? 'Hello! I Am') ?>
              <span class="text-purple-accent"><?= e($hero['name'] ?? '') ?></span>
            </p>
          </div>
        </div>

        <div>
          <p class="hero-tagline-prefix"><?= e($hero['tagline_prefix'] ?? 'A Designer who') ?></p>
          <h1 class="hero-h1">
            <?= e($hero['headline_before'] ?? 'Judges a book') ?>
            <br>
            <?= e($hero['headline_connector'] ?? 'by its') ?>
            <span class="hero-cover-wrap">
              <img src="<?= e(asset_url('assets/images/circle.png')) ?>" alt="" class="hero-circle-img">
              <span class="hero-cover-gradient"><?= e($hero['headline_highlight'] ?? 'cover') ?></span>
            </span><?= e($hero['headline_suffix'] ?? '...') ?>
          </h1>
          <p class="hero-subtitle">
            <?= e($hero['subtitle'] ?? '') ?>
          </p>
        </div>
      </div>
    </div>

    <!-- Bottom Typing Effect & Intro -->
    <div class="hero-bottom-block">
      <p class="hero-typing-line">
        I'm a <span id="typingText" data-roles="<?= e(json_encode($typingRoles, JSON_UNESCAPED_UNICODE)) ?>"><?= e($typingRoles[0]) ?></span><span class="typing-cursor">|</span>
      </p>

      <p class="hero-company-line">
        <span><?= e($hero['current_role_prefix'] ?? '') ?></span>
        <span class="hero-company-badge">
          <?php if (!empty($hero['current_company_logo'])): ?>
            <img src="<?= e(asset_url($hero['current_company_logo'])) ?>" alt="<?= e($hero['current_company'] ?? '') ?>" class="hero-company-logo">
          <?php endif; ?>
          <span class="hero-company-name"><?= e($hero['current_company'] ?? '') ?></span>
        </span>
      </p>

      <p class="hero-intro">
        <?= e($hero['intro_text'] ?? '') ?>
      </p>

      <?php if (!empty($hero['cta_text']) || !empty($hero['resume_path'])): ?>
        <div class="hero-cta-row">
          <?php if (!empty($hero['cta_text']) && !empty($hero['cta_url'])): ?>
            <a href="<?= e(sanitize_url($hero['cta_url'])) ?>" class="btn-purple-glow">
              <?= e($hero['cta_text']) ?>
            </a>
          <?php endif; ?>
          <?php if (!empty($hero['resume_path'])): ?>
            <a href="<?= e(asset_url($hero['resume_path'])) ?>" target="_blank" rel="noopener noreferrer" download class="btn-purple-outline">
              Download Resume &darr;
            </a>
          <?php endif; ?>
        </div>
      <?php endif; ?>
    </div>
  </div>
</section>

<!-- WORK EXPERIENCE SECTION -->
<?php if (!empty($experiences)): ?>
<section id="experience" class="section-block">
  <div class="container-6xl">
    <h2 class="section-heading">Work Experience</h2>
    <div class="experience-grid">
      <?php foreach ($experiences as $exp): ?>
        <div class="experience-card">
          <div class="exp-icon-wrap">
            <img src="<?= e(asset_url($exp['logo_path'] ?: 'assets/cards/card-1.png')) ?>" alt="<?= e($exp['title']) ?>" class="exp-icon-img">
          </div>
          <div>
            <h3 class="exp-card-title"><?= e($exp['title']) ?></h3>
            <?php if (!empty($exp['role']) || !empty($exp['duration'])): ?>
              <p class="exp-card-meta">
                <?= e(implode(' · ', array_filter([$exp['role'], $exp['duration']]))) ?>
              </p>
            <?php endif; ?>
            <p class="exp-card-desc"><?= e($exp['description']) ?></p>
            <?php if (!empty($exp['learn_more_url'])): ?>
              <a
                href="<?= e(sanitize_url($exp['learn_more_url'])) ?>"
                target="_blank"
                rel="noopener noreferrer"
                class="exp-learn-more"
              >
                LEARN MORE &rarr;
              </a>
            <?php endif; ?>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  </div>
</section>
<?php endif; ?>

<!-- ABOUT & SKILLS SECTION -->
<section id="about" class="section-block">
  <div class="container-6xl">
    <div class="about-header">
      <p class="about-headline">
        <?= e($about['headline_prefix'] ?? '') ?>
        <span class="text-purple-accent"><?= e($about['headline_highlight'] ?? '') ?></span><br>
        <span class="about-subtext"><?= e($about['headline_subtext'] ?? '') ?></span>
      </p>
    </div>

    <?php if (!empty($about['illustration_image'])): ?>
      <img
        src="<?= e(asset_url($about['illustration_image'])) ?>"
        alt="Skills"
        class="about-illustration"
      >
    <?php endif; ?>

    <?php if (!empty($about['description']) || !empty($about['achievements'])): ?>
      <div class="about-extra-grid">
        <?php if (!empty($about['description'])): ?>
          <div class="glass-card">
            <h3 style="margin:0 0 0.6rem; font-size:1.15rem; color:#d8b4fe;">About Me</h3>
            <p style="margin:0; color:rgba(255,255,255,0.85); font-size:0.95rem;"><?= e($about['description']) ?></p>
          </div>
        <?php endif; ?>
        <?php if (!empty($about['achievements']) || !empty($about['education_summary'])): ?>
          <div class="glass-card">
            <?php if (!empty($about['education_summary'])): ?>
              <h3 style="margin:0 0 0.45rem; font-size:1.05rem; color:#d8b4fe;">Academic Background</h3>
              <p style="margin:0 0 0.9rem; color:rgba(255,255,255,0.85); font-size:0.9rem;"><?= e($about['education_summary']) ?></p>
            <?php endif; ?>
            <?php if (!empty($about['achievements'])): ?>
              <h3 style="margin:0 0 0.45rem; font-size:1.05rem; color:#d8b4fe;">Highlights &amp; Achievements</h3>
              <p style="margin:0; color:rgba(255,255,255,0.85); font-size:0.9rem;"><?= e($about['achievements']) ?></p>
            <?php endif; ?>
          </div>
        <?php endif; ?>
      </div>
    <?php endif; ?>

    <?php if (!empty($skills)): ?>
      <div class="skills-grid">
        <?php foreach ($skills as $sk): ?>
          <div class="skill-pill-card">
            <div class="skill-top">
              <span class="skill-name-row">
                <?php if (!empty($sk['icon_path'])): ?>
                  <img src="<?= e(asset_url($sk['icon_path'])) ?>" alt="" class="skill-icon-img">
                <?php endif; ?>
                <span><?= e($sk['name']) ?></span>
              </span>
              <span class="skill-pct"><?= (int)$sk['proficiency'] ?>%</span>
            </div>
            <div class="skill-bar-track">
              <div class="skill-bar-fill" style="width: <?= (int)$sk['proficiency'] ?>%;"></div>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>
</section>

<!-- PROJECTS SECTION -->
<?php if (!empty($projects)): ?>
<section id="lab" class="section-block">
  <div class="container-7xl">
    <?php foreach ($projects as $index => $project):
      $isEven = ($index % 2 === 1);
      $galleryItems = [];
      foreach ($project['gallery'] ?? [] as $gImg) {
          $galleryItems[] = [
              'url'     => asset_url($gImg['image_path']),
              'caption' => $gImg['caption'],
          ];
      }
      $modalPayload = json_encode([
          'title'         => $project['title'],
          'category'      => (int)$project['is_featured'] === 1 ? 'Featured Project' : $project['category'],
          'description'   => $project['description'],
          'technologies'  => $project['technologies'],
          'github_url'    => sanitize_url($project['github_url']),
          'live_url'      => sanitize_url($project['live_url']),
          'thumbnail_url' => asset_url($project['thumbnail']),
          'gallery'       => $galleryItems,
      ], JSON_UNESCAPED_UNICODE);
    ?>
      <div class="project-item" data-project-json="<?= e($modalPayload) ?>">
        <div class="project-grid <?= $isEven ? 'project-grid-even' : '' ?>">
          <!-- Text Content -->
          <div class="project-text-col">
            <p class="project-kicker">
              <?= (int)$project['is_featured'] === 1 ? 'Featured Project' : e($project['category']) ?>
            </p>
            <h3 class="project-title"><?= e($project['title']) ?></h3>

            <!-- Overlapping Frosted Glass Description Card -->
            <div class="project-desc-wrap">
              <div class="project-desc-card <?= $isEven ? 'project-desc-overlap-left' : 'project-desc-overlap-right' ?>">
                <p class="project-desc-text"><?= e($project['description']) ?></p>
                <?php if (!empty($project['technologies'])): ?>
                  <div class="project-tech-row">
                    <?php foreach (array_filter(array_map('trim', explode(',', $project['technologies']))) as $tech): ?>
                      <span class="tech-tag"><?= e($tech) ?></span>
                    <?php endforeach; ?>
                  </div>
                <?php endif; ?>
              </div>
            </div>

            <!-- Links Row -->
            <div class="project-links-row">
              <?php if (!empty($project['live_url'])): ?>
                <a
                  href="<?= e(sanitize_url($project['live_url'])) ?>"
                  target="_blank"
                  rel="noopener noreferrer"
                  class="project-icon-link"
                  aria-label="Visit project website"
                  title="Live Preview"
                >
                  <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="width:24px;height:24px;">
                    <circle cx="12" cy="12" r="10" />
                    <line x1="2" y1="12" x2="22" y2="12" />
                    <path d="M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10 15.3 15.3 0 0 1 4-10z" />
                  </svg>
                </a>
              <?php endif; ?>

              <?php if (!empty($project['github_url'])): ?>
                <a
                  href="<?= e(sanitize_url($project['github_url'])) ?>"
                  target="_blank"
                  rel="noopener noreferrer"
                  class="project-icon-link"
                  aria-label="GitHub repository"
                  title="GitHub Repository"
                >
                  <svg style="width:22px;height:22px;" fill="currentColor" viewBox="0 0 24 24">
                    <path d="M12 0c-6.626 0-12 5.373-12 12 0 5.302 3.438 9.8 8.207 11.387.599.111.793-.261.793-.577v-2.234c-3.338.726-4.033-1.416-4.033-1.416-.546-1.387-1.333-1.756-1.333-1.756-1.089-.745.083-.729.083-.729 1.205.084 1.839 1.237 1.839 1.237 1.07 1.834 2.807 1.304 3.492.997.107-.775.418-1.305.762-1.604-2.665-.305-5.467-1.334-5.467-5.931 0-1.311.469-2.381 1.236-3.221-.124-.303-.535-1.524.117-3.176 0 0 1.008-.322 3.301 1.23.957-.266 1.983-.399 3.003-.404 1.02.005 2.047.138 3.006.404 2.291-1.552 3.297-1.23 3.297-1.23.653 1.653.242 2.874.118 3.176.77.84 1.235 1.911 1.235 3.221 0 4.609-2.807 5.624-5.479 5.921.43.372.823 1.102.823 2.222v3.293c0 .319.192.694.801.576 4.765-1.589 8.199-6.086 8.199-11.386 0-6.627-5.373-12-12-12z"/>
                  </svg>
                </a>
              <?php endif; ?>

              <button type="button" class="project-icon-link" data-project-trigger style="color:#c084fc;">
                View Details<?= !empty($project['gallery']) ? ' (' . count($project['gallery']) . ')' : '' ?> &rarr;
              </button>
            </div>
          </div>

          <!-- Project Thumbnail Image -->
          <div class="project-img-col">
            <div class="project-image-frame" data-project-trigger>
              <div class="project-image-inner">
                <img src="<?= e(asset_url($project['thumbnail'])) ?>" alt="<?= e($project['title']) ?>">
              </div>
            </div>
          </div>
        </div>
      </div>
    <?php endforeach; ?>
  </div>
</section>
<?php endif; ?>

<!-- EDUCATION & CERTIFICATIONS SECTION -->
<?php if (!empty($education) || !empty($certifications)): ?>
<section id="credentials" class="section-block">
  <div class="container-6xl">
    <h2 class="section-heading">Education &amp; Certifications</h2>
    <div class="edu-cert-grid">
      <?php foreach ($education as $ed): ?>
        <div class="experience-card" style="flex-direction:column; align-items:flex-start;">
          <span class="tech-tag">Education · <?= e($ed['academic_year']) ?></span>
          <h3 class="exp-card-title" style="margin-bottom:0.2rem;">
            <?= e($ed['degree']) ?><?= !empty($ed['branch']) ? ' — ' . e($ed['branch']) : '' ?>
          </h3>
          <p class="exp-card-meta">
            <?= e($ed['institution']) ?><?= !empty($ed['university']) ? ' (' . e($ed['university']) . ')' : '' ?>
            <?= !empty($ed['grade']) ? ' · ' . e($ed['grade']) : '' ?>
          </p>
          <?php if (!empty($ed['description'])): ?>
            <p class="exp-card-desc" style="margin-bottom:0;"><?= e($ed['description']) ?></p>
          <?php endif; ?>
        </div>
      <?php endforeach; ?>

      <?php foreach ($certifications as $cert): ?>
        <div class="experience-card" style="flex-direction:column; align-items:flex-start;">
          <span class="tech-tag">Certificate<?= !empty($cert['issue_date']) ? ' · ' . e($cert['issue_date']) : '' ?></span>
          <h3 class="exp-card-title" style="margin-bottom:0.2rem;"><?= e($cert['name']) ?></h3>
          <p class="exp-card-meta"><?= e($cert['issuing_org']) ?></p>
          <div style="display:flex; gap:1rem; flex-wrap:wrap; margin-top:0.4rem;">
            <?php if (!empty($cert['credential_url'])): ?>
              <a href="<?= e(sanitize_url($cert['credential_url'])) ?>" target="_blank" rel="noopener noreferrer" class="exp-learn-more">
                VERIFY CREDENTIAL &rarr;
              </a>
            <?php endif; ?>
            <?php if (!empty($cert['file_path'])): ?>
              <a href="<?= e(asset_url($cert['file_path'])) ?>" target="_blank" rel="noopener noreferrer" class="exp-learn-more">
                VIEW CERTIFICATE <?= $cert['file_type'] === 'pdf' ? '(PDF)' : '' ?> &rarr;
              </a>
            <?php endif; ?>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  </div>
</section>
<?php endif; ?>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
