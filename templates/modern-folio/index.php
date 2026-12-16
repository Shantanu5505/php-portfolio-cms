<?php
/**
 * Modern Reference Portfolio Template
 * Sections: 01 Hero (+Terminal), 02 What I Do, 03 Specialization, 04 Experience Timeline,
 * 05 Skills, 06 Selected Projects (Ticket Stamps), 07 About Me, 08 Education Timeline (+Certs),
 * 09 Contact (+Glass Dock)
 * Features: Top-Right Live Clock, Day (White)/Night Mode, Accent Picker, Ctrl+K Command Menu
 */

declare(strict_types=1);

require_once __DIR__ . '/helpers.php';
require_once ROOT_PATH . '/includes/qr_generator.php';
ensure_session();
csrf_token();

$ownerName = trim((string)($hero['name'] ?? ($portfolioOwner['full_name'] ?? 'Portfolio Owner')));
$siteTitle = trim((string)($settings['site_title'] ?? ($ownerName . ' — Portfolio')));
$homeHref  = !empty($portfolioSlug)
    ? portfolio_public_url($portfolioSlug)
    : app_url($portfolioUsername !== '' ? '?u=' . urlencode($portfolioUsername) : '');

// Build skill categories for Skills filter & Specialization tabs
$skillsByCat = [];
foreach ($skills as $sk) {
    $c = trim((string)($sk['category'] ?? 'Technical')) ?: 'Technical';
    $skillsByCat[$c][] = $sk;
}
$projectCategories = [];
foreach ($projects as $pr) {
    $c = trim((string)($pr['category'] ?? 'Project')) ?: 'Project';
    if (!in_array($c, $projectCategories, true)) {
        $projectCategories[] = $c;
    }
}

// What I Do (01..04) dynamically adapted from user's skills/roles/projects
$whatCards = [
    [
        'num' => '01',
        'title' => $typingRoles[0] ?? 'Full-Stack Engineering',
        'desc' => !empty($skillsByCat['Frontend']) || !empty($skillsByCat['Backend'])
            ? 'Designing responsive interfaces and resilient server APIs backed by clean relational data.'
            : 'Building end-to-end digital products focused on speed, accessibility, and clarity.',
    ],
    [
        'num' => '02',
        'title' => $typingRoles[1] ?? 'UI/UX & Product Systems',
        'desc' => 'Crafting structured interfaces, interactive workflows, and reusable component libraries.',
    ],
    [
        'num' => '03',
        'title' => $typingRoles[2] ?? 'Business Systems & Data',
        'desc' => !empty($about['headline_highlight'])
            ? 'Delivering practical software focused on ' . $about['headline_highlight'] . ' and real operational outcomes.'
            : 'Translating domain workflows into reliable dashboards, automation, and analytics.',
    ],
    [
        'num' => '04',
        'title' => 'Continuous Delivery',
        'desc' => count($projects) . ' documented project' . (count($projects) === 1 ? '' : 's') . ' spanning production web apps, architecture, and problem solving.',
    ],
];

// Specialization modules built dynamically from skill categories or clean defaults
$specModules = [];
foreach ($skillsByCat as $catName => $catSkills) {
    $matchedProjects = array_values(array_filter($projects, static function ($p) use ($catName) {
        return stripos((string)($p['category'] ?? '') . ' ' . ($p['technologies'] ?? ''), $catName) !== false;
    }));
    $specModules[] = [
        'key' => preg_replace('/[^a-z0-9]+/i', '-', strtolower($catName)),
        'name' => $catName,
        'count' => count($catSkills) . ' skills',
        'headline' => $catName . ' Capabilities & Tooling',
        'summary' => 'Core hands-on capabilities in ' . $catName . ' applied across real-world builds and team workflows.',
        'skills' => $catSkills,
        'projects' => $matchedProjects,
    ];
}
if (empty($specModules)) {
    $specModules[] = [
        'key' => 'core',
        'name' => 'Core Engineering',
        'count' => 'Primary',
        'headline' => 'Full-Stack & Interactive Development',
        'summary' => 'End-to-end architecture, responsive UI design, and scalable database systems.',
        'skills' => $skills,
        'projects' => $projects,
    ];
}

// Timeline metrics (Screenshot 1)
$expTimeline = mf_build_timeline_metrics($experiences, 'duration');
$eduTimeline = mf_build_timeline_metrics($education, 'academic_year');

// Terminal JSON payload (strictly scoped to verified portfolio owner data)
$topSkillsTxt = !empty($skills)
    ? implode(', ', array_map(static fn($s) => $s['name'] . ' (' . (int)$s['proficiency'] . '%)', $skills))
    : 'Configure skills in Admin -> Skills';
$expTxt = !empty($experiences)
    ? implode("\n", array_map(static fn($ex) => '• ' . ($ex['company_name'] ?: $ex['title']) . ' — ' . ($ex['role'] ?: 'Contributor') . ' [' . ($ex['duration'] ?? '') . ']', $experiences))
    : 'No experience entries yet.';
$eduTxt = !empty($education)
    ? implode("\n", array_map(static fn($ed) => '• ' . $ed['degree'] . ' @ ' . $ed['institution'] . ' (' . $ed['academic_year'] . (!empty($ed['grade']) ? ', ' . $ed['grade'] : '') . ')', $education))
    : 'No education entries yet.';
$projTxt = !empty($projects)
    ? implode("\n", array_map(static fn($pr) => '• ' . $pr['title'] . ' [' . ($pr['category'] ?? 'Project') . ']' . (!empty($pr['technologies']) ? ' — ' . $pr['technologies'] : ''), $projects))
    : 'No projects added yet.';
$certTxt = !empty($certifications)
    ? implode("\n", array_map(static fn($c) => '• ' . $c['name'] . ' — ' . $c['issuing_org'] . ' (' . $c['issue_date'] . ')', $certifications))
    : 'No certifications listed yet.';

$githubUrl = '';
$linkedinUrl = '';
foreach ($socialLinks as $sl) {
    $plat = strtolower((string)($sl['platform'] ?? '') . ' ' . ($sl['icon_key'] ?? ''));
    if ($githubUrl === '' && str_contains($plat, 'github')) {
        $githubUrl = sanitize_url($sl['url'] ?? '');
    }
    if ($linkedinUrl === '' && str_contains($plat, 'linkedin')) {
        $linkedinUrl = sanitize_url($sl['url'] ?? '');
    }
}

$terminalPayload = [
    'whoami' => $ownerName . ' — ' . ($hero['subtitle'] ?: ($typingRoles[0] ?? 'Developer'))
        . (!empty($settings['contact_location']) ? "\nLocation: " . $settings['contact_location'] : '')
        . (!empty($hero['current_company']) ? "\nCurrent: " . $hero['current_company'] : ''),
    'about' => trim((string)($about['description'] ?? ($hero['intro_text'] ?? 'No biography added yet.'))),
    'skills' => $topSkillsTxt,
    'exp' => $expTxt,
    'edu' => $eduTxt,
    'projects' => $projTxt,
    'certifications' => $certTxt,
    'github' => $githubUrl !== '' ? 'GitHub: ' . $githubUrl : 'GitHub profile URL not configured yet.',
    'linkedin' => $linkedinUrl !== '' ? 'LinkedIn: ' . $linkedinUrl : 'LinkedIn profile URL not configured yet.',
    'resume' => !empty($hero['resume_path']) ? 'Resume PDF available — click "Interactive Resume" or "Download Resume" in Hero.' : 'Use the Interactive Resume button to view the full 7-slide presentation.',
    'contact' => 'Email: ' . ($settings['contact_email'] ?: 'Not set')
        . (!empty($settings['contact_phone']) ? "\nPhone: " . $settings['contact_phone'] : '')
        . (!empty($settings['contact_location']) ? "\nLocation: " . $settings['contact_location'] : ''),
];

$cssHref = asset_url('assets/css/modern-folio.css') . '?v=' . (@filemtime(ROOT_PATH . '/assets/css/modern-folio.css') ?: '1');
$jsHref  = asset_url('assets/js/modern-folio.js') . '?v=' . (@filemtime(ROOT_PATH . '/assets/js/modern-folio.js') ?: '1');
$ticketThemes = ['mf-ticket--sky', 'mf-ticket--rose', 'mf-ticket--violet', 'mf-ticket--teal', 'mf-ticket--amber'];
$resumeHref = !empty($hero['resume_path']) ? asset_url($hero['resume_path']) : '#contact';
?>
<!DOCTYPE html>
<html lang="en" data-theme="dark" data-accent="violet">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= e($siteTitle) ?></title>
  <meta name="description" content="<?= e($settings['site_description'] ?? '') ?>">
  <link rel="icon" href="<?= e(asset_url('assets/images/favicon.ico')) ?>">
  <?php
  $ogScheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
  $ogHost = $_SERVER['HTTP_HOST'] ?? 'localhost';
  $ogUrl = $ogScheme . '://' . $ogHost . $homeHref;
  $ogImg = asset_url(!empty($hero['profile_image']) ? $hero['profile_image'] : 'assets/images/me.png');
  if (str_starts_with($ogImg, '/')) {
      $ogImgAbs = $ogScheme . '://' . $ogHost . $ogImg;
  } else {
      $ogImgAbs = $ogImg;
  }
  $ogDesc = trim((string)($settings['site_description'] ?: ($hero['intro_text'] ?? '')));
  ?>
  <meta property="og:type" content="website">
  <meta property="og:title" content="<?= e($siteTitle) ?>">
  <meta property="og:description" content="<?= e(mb_strimwidth($ogDesc, 0, 180, '...')) ?>">
  <meta property="og:url" content="<?= e($ogUrl) ?>">
  <meta property="og:image" content="<?= e($ogImgAbs) ?>">
  <meta name="twitter:card" content="summary_large_image">
  <script>
    (function () {
      document.documentElement.classList.add('mf-anim-ready');
      try {
        var t = localStorage.getItem('mf_theme');
        if (t === 'dark' || t === 'light') document.documentElement.setAttribute('data-theme', t);
        var a = localStorage.getItem('mf_accent');
        if (/^(violet|blue|green|orange)$/.test(a)) document.documentElement.setAttribute('data-accent', a);
      } catch (_) {}
    })();
  </script>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Geist+Mono:wght@400;500;600;700&family=Geist:wght@400;500;600;700&family=Playfair+Display:wght@600;700&family=Unbounded:wght@600;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="<?= e($cssHref) ?>">
</head>
<body class="mf-body">

<?php if (!empty($isPreviewMode)): ?>
  <div style="position:fixed;bottom:22px;left:50%;transform:translateX(-50%);z-index:160;display:inline-flex;align-items:center;gap:12px;padding:8px 16px;border-radius:999px;background:#12101C;border:1px solid #f59e0b;color:#fde68a;font-family:'Geist Mono',monospace;font-size:0.75rem;box-shadow:0 12px 32px rgba(0,0,0,0.45);">
    <span>DRAFT PREVIEW &mdash; Private to you</span>
    <a href="<?= e(app_url('admin/dashboard.php')) ?>" style="color:#22D3EE;text-decoration:underline;font-weight:700;">Publish in Dashboard &rarr;</a>
  </div>
<?php endif; ?>

<!-- GLOBAL SCROLL PROGRESS & MOUSE SPOTLIGHT -->
<div class="mf-scroll-progress" id="mfScrollProgress" aria-hidden="true"></div>
<div class="mf-spotlight" id="mfSpotlight" aria-hidden="true"></div>

<!-- 6. Subtle Ambient Agent Micro-Nodes Background -->
<div class="mf-agent-bg" id="mfAgentBgLayer" aria-hidden="true">
  <svg class="mf-agent-bg-svg" viewBox="0 0 1440 900" preserveAspectRatio="none">
    <line class="mf-agent-bg-line" x1="60" y1="210" x2="210" y2="330" />
    <line class="mf-agent-bg-line" x1="1380" y1="290" x2="1220" y2="410" />
    <line class="mf-agent-bg-line" x1="70" y1="680" x2="240" y2="590" />
    <line class="mf-agent-bg-line" x1="1370" y1="730" x2="1200" y2="630" />
  </svg>
  <span class="mf-agent-tag mf-agent-tag--1" data-bg-tag><span class="mf-agent-tag-dot"></span><span data-tag-txt>planner.agent</span></span>
  <span class="mf-agent-tag mf-agent-tag--2" data-bg-tag><span class="mf-agent-tag-dot" style="background:#A78BFA;"></span><span data-tag-txt>retriever.rag</span></span>
  <span class="mf-agent-tag mf-agent-tag--3" data-bg-tag><span class="mf-agent-tag-dot" style="background:#34d399;"></span><span data-tag-txt>mcp.router</span></span>
  <span class="mf-agent-tag mf-agent-tag--4" data-bg-tag><span class="mf-agent-tag-dot"></span><span data-tag-txt>trace.ok</span></span>
</div>

<!-- STICKY TOP NAVBAR WITH TOP-RIGHT LIVE CLOCK, DAY/NIGHT, ACCENTS & CTRL+K -->
<header class="mf-header">
  <div class="mf-header-inner">
    <a href="<?= e($homeHref) ?>" class="mf-brand">
      <?php if (!empty($settings['logo_path']) && $settings['logo_path'] !== 'assets/logo/logo-template.svg'): ?>
        <img src="<?= e(asset_url($settings['logo_path'])) ?>" alt="<?= e($ownerName) ?>" class="mf-brand-logo">
      <?php else: ?>
        <span class="mf-brand-mark"><?= e(strtoupper(substr($ownerName, 0, 1) ?: 'P')) ?></span>
      <?php endif; ?>
      <span><?= e($ownerName) ?></span>
    </a>

    <nav class="mf-nav" aria-label="Section navigation">
      <a href="#home"><span class="mf-nav-num">01</span>Hero</a>
      <a href="#about"><span class="mf-nav-num">02</span>Biography</a>
      <a href="#what"><span class="mf-nav-num">03</span>Services</a>
      <a href="#experience"><span class="mf-nav-num">04</span>Experience</a>
      <a href="#skills"><span class="mf-nav-num">05</span>Skills</a>
      <a href="#projects"><span class="mf-nav-num">06</span>Projects</a>
      <a href="#education"><span class="mf-nav-num">07</span>Education</a>
      <a href="#contact"><span class="mf-nav-num">08</span>Contact</a>
    </nav>

    <div class="mf-top-controls">
      <!-- Live Time at Right Top -->
      <div class="mf-live-clock" title="Live Local Time">
        <span class="mf-clock-dot" aria-hidden="true"></span>
        <span id="mfLiveClockTime">--:--:--</span>
      </div>

      <!-- Day (White) / Night Switcher -->
      <button type="button" id="mfThemeToggle" class="mf-icon-btn" title="Toggle Day (White) / Night Mode">
        <span data-theme-icon>☀️</span>
        <span data-theme-label>Day</span>
      </button>

      <!-- Accent Selector -->
      <div class="mf-accent-group" role="group" aria-label="Accent color selector">
        <button type="button" class="mf-accent-dot" data-set-accent="violet" title="Violet accent" aria-label="Violet accent"></button>
        <button type="button" class="mf-accent-dot" data-set-accent="blue" title="Blue accent" aria-label="Blue accent"></button>
        <button type="button" class="mf-accent-dot" data-set-accent="green" title="Green accent" aria-label="Green accent"></button>
        <button type="button" class="mf-accent-dot" data-set-accent="orange" title="Orange accent" aria-label="Orange accent"></button>
      </div>

      <!-- Ctrl + K Command Palette -->
      <button type="button" class="mf-icon-btn" data-open-cmd title="Open Command Menu (Ctrl+K)">
        <span>Menu</span>
        <span class="mf-kbd">Ctrl+K</span>
      </button>

      <!-- Multi-user SaaS Onboarding / Login -->
      <a href="<?= e(app_url('admin/register.php')) ?>" class="mf-icon-btn" title="Create your own portfolio or log in">
        <span>Create Yours</span>
      </a>

      <!-- Quick Contact -->
      <button type="button" class="mf-icon-btn mf-mobile-toggle" id="mfMobileToggle" aria-label="Toggle Menu">&#9776;</button>
    </div>
  </div>

  <div class="mf-mobile-drawer" id="mfMobileDrawer">
    <a href="#home">01. Hero</a>
    <a href="#about">02. Biography</a>
    <a href="#what">03. What I Do</a>
    <a href="#experience">04. Experience</a>
    <a href="#skills">05. Skills Stack</a>
    <a href="#projects">06. Projects</a>
    <a href="#education">07. Education</a>
    <a href="#contact">08. Contact</a>
    <a href="<?= e(app_url('admin/login.php')) ?>">Admin Portal &rarr;</a>
  </div>
</header>

<!-- HANGING ROPE DAY/NIGHT PULL-CORD (TOP RIGHT) -->
<button type="button" id="mfRopeToggle" class="mf-rope-toggle" title="Pull rope for Night / Day Mode" aria-label="Pull rope to switch Day and Night mode">
  <span class="mf-rope-cord" aria-hidden="true"></span>
  <span class="mf-rope-clasp" aria-hidden="true"></span>
  <span class="mf-rope-knob" data-rope-icon>💡</span>
  <span class="mf-rope-hint">Pull</span>
</button>

<!-- 01. HERO SECTION (IMAGE 2 LAYOUT + CUTOUT BLOB PORTRAIT + LIVE TERMINAL) -->
<?php
$heroWords = preg_split('/\s+/', trim($ownerName)) ?: [$ownerName];
$heroFirst = array_shift($heroWords) ?: $ownerName;
$heroRest  = implode(' ', $heroWords);
$portraitImg = !empty($hero['profile_image']) ? $hero['profile_image'] : 'assets/images/me.png';
?>
<section id="home" class="mf-hero-showcase">
  <div class="mf-hero-aurora" aria-hidden="true">
    <div class="mf-aurora-blob mf-aurora-blob--1"></div>
    <div class="mf-aurora-blob mf-aurora-blob--2"></div>
  </div>
  <div class="mf-container">
    <div class="mf-hero-split">
      <div>
        <div class="mf-hero-status-row mf-hero-stagger mf-hero-stagger--1">
          <div class="mf-status-pill">
            <span class="mf-clock-dot" aria-hidden="true"></span>
            <span>
              Available for Work
              <?php if (!empty($settings['contact_location'])): ?>
                &middot; <?= e($settings['contact_location']) ?>
              <?php endif; ?>
            </span>
          </div>

          <div class="mf-agent-status-pill" id="mfAgentBadge" title="Background Portfolio Agent Status">
            <span class="mf-agent-eq" aria-hidden="true"><span></span><span></span><span></span></span>
            <span>agent.core:</span>
            <span class="mf-agent-state" id="mfAgentState" data-state="ONLINE">ONLINE</span>
          </div>
        </div>

        <h1 class="mf-hero-big-title mf-hero-stagger mf-hero-stagger--2">
          <?= e($hero['greeting_prefix'] ?? "Hi, I'm") ?><br>
          <span class="mf-hero-name-accent"><?= e($heroFirst) ?></span><?= $heroRest !== '' ? ' ' . e($heroRest) : '' ?>
        </h1>

        <p class="mf-hero-subtitle-line mf-hero-stagger mf-hero-stagger--3">
          <span><?= e($hero['subtitle'] ?: ($hero['current_role_prefix'] . ' ' . $hero['current_company'])) ?></span>
          <span>&middot;</span>
          <span id="mfTypingRole" class="mf-hero-name-accent" data-roles="<?= e(json_encode($typingRoles, JSON_UNESCAPED_UNICODE)) ?>"><?= e($typingRoles[0]) ?></span>
        </p>

        <p class="mf-hero-intro mf-hero-stagger mf-hero-stagger--4"><?= e($hero['intro_text'] ?? '') ?></p>

        <div class="mf-hero-actions mf-hero-stagger mf-hero-stagger--5">
          <a href="#projects" class="mf-btn mf-btn-primary" data-magnetic>
            View My Projects &rarr;
          </a>
          <button type="button" class="mf-btn mf-btn-outline" data-open-resume data-magnetic>
            Interactive Resume
          </button>
          <?php if (!empty($hero['resume_path'])): ?>
            <a href="<?= e(asset_url($hero['resume_path'])) ?>" target="_blank" rel="noopener noreferrer" download class="mf-btn mf-btn-outline" data-magnetic>
              Download Resume &darr;
            </a>
          <?php endif; ?>
          <button type="button" class="mf-btn mf-btn-outline" data-open-quick-contact data-magnetic>
            Let's Talk
          </button>
          <button type="button" class="mf-btn mf-btn-outline" data-open-terminal data-magnetic>
            &gt;_ Terminal
          </button>
        </div>

        <?php if (!empty($socialLinks)): ?>
          <div class="mf-hero-socials" aria-label="Social Links">
            <?php foreach (array_slice($socialLinks, 0, 5) as $soc): ?>
              <?php $sMeta = mf_social_dock_meta((string)$soc['platform'], (string)($soc['icon_key'] ?? '')); ?>
              <a href="<?= e(sanitize_url($soc['url'])) ?>" target="_blank" rel="noopener noreferrer" class="mf-hero-soc-link" title="<?= e($soc['platform']) ?>">
                <?= $sMeta['svg'] ?>
              </a>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>

      <!-- Portrait Cutout Over Organic Curved Purple Blob & Orbit Ring -->
      <div class="mf-hero-blob-stage">
        <div class="mf-hero-blob-bg" aria-hidden="true"></div>
        <div class="mf-hero-blob-orbit" aria-hidden="true"></div>
        <img src="<?= e(asset_url($portraitImg)) ?>" alt="<?= e($ownerName) ?>" class="mf-hero-cutout">
      </div>
    </div>

    <!-- Interactive Developer Terminal (Preserved right inside Hero) -->
    <div id="mfHeroTerminal" class="mf-hero-terminal-dock">
      <div class="mf-terminal" aria-label="Interactive developer terminal">
        <div class="mf-term-head">
          <div class="mf-term-dots"><span></span><span></span><span></span></div>
          <div class="mf-term-title">~/<?= e($portfolioUsername ?: 'portfolio') ?> — bash</div>
          <span style="font-size:0.7rem;color:#64748b;">live interactive shell</span>
        </div>
        <div class="mf-term-body" id="mfTermBody">
          <div class="mf-term-line">
            <div class="mf-term-cmd">$ whoami</div>
            <div class="mf-term-out"><?= e($terminalPayload['whoami']) ?></div>
          </div>
          <div class="mf-term-line">
            <div class="mf-term-cmd">$ skills --summary</div>
            <div class="mf-term-out"><?= e($terminalPayload['skills']) ?></div>
          </div>
        </div>
        <div class="mf-term-chips">
          <button type="button" class="mf-term-chip" data-term-cmd="help">help</button>
          <button type="button" class="mf-term-chip" data-term-cmd="about">about</button>
          <button type="button" class="mf-term-chip" data-term-cmd="skills">skills</button>
          <button type="button" class="mf-term-chip" data-term-cmd="experience">experience</button>
          <button type="button" class="mf-term-chip" data-term-cmd="projects">projects</button>
          <button type="button" class="mf-term-chip" data-term-cmd="education">education</button>
          <button type="button" class="mf-term-chip" data-term-cmd="contact">contact</button>
          <button type="button" class="mf-term-chip" data-term-cmd="github">github</button>
          <button type="button" class="mf-term-chip" data-term-cmd="linkedin">linkedin</button>
          <button type="button" class="mf-term-chip" data-term-cmd="clear">clear</button>
        </div>
        <div class="mf-term-input-row">
          <span>$</span>
          <input type="text" id="mfTermInput" class="mf-term-input" placeholder="Type command (help, about, skills, experience, projects, github, linkedin, clear)..." autocomplete="off">
        </div>
        <script type="application/json" id="mfTerminalData"><?= json_encode($terminalPayload, JSON_UNESCAPED_UNICODE) ?></script>
      </div>
    </div>
  </div>
</section>

<!-- 02. MY BIOGRAPHY (IMMEDIATELY AFTER HERO & TERMINAL) -->
<?php
$aboutImg = !empty($about['profile_image']) ? $about['profile_image'] : ($hero['profile_image'] ?? 'assets/images/me.png');
$primaryBioRole = trim((string)($typingRoles[0] ?? 'Software Developer'));
$bioSubtitle = trim((string)($about['headline_subtext'] ?? ''));
if ($bioSubtitle === '') {
    $bioSubtitle = 'A Journey of Learning, Building and Innovating';
}
$bioParagraphs = [];
$rawAboutDesc = trim((string)($about['description'] ?? ''));
if ($rawAboutDesc === '') {
    $rawAboutDesc = trim((string)($hero['intro_text'] ?? ''));
}
if ($rawAboutDesc !== '') {
    $bioParagraphs = array_values(array_filter(array_map('trim', preg_split('/\r?\n\r?\n|\r?\n/', $rawAboutDesc) ?: [])));
    // Split a single long bio paragraph at a natural sentence midpoint to mirror the 2-paragraph card layout
    if (count($bioParagraphs) === 1 && strlen($bioParagraphs[0]) > 175) {
        $sentences = preg_split('/(?<=[.!?])\s+/', $bioParagraphs[0]) ?: [];
        if (count($sentences) >= 2) {
            $mid = (int)ceil(count($sentences) / 2);
            $bioParagraphs = [
                trim(implode(' ', array_slice($sentences, 0, $mid))),
                trim(implode(' ', array_slice($sentences, $mid))),
            ];
        }
    }
}
$rawBioNodes = json_decode((string)($about['bio_nodes'] ?? ''), true);
$customBioNodes = [];
if (is_array($rawBioNodes)) {
    foreach ($rawBioNodes as $bn) {
        $tagLow = strtolower(trim((string)($bn['tag'] ?? '')));
        $titleLow = strtolower(trim((string)($bn['title'] ?? '')));
        // Skip legacy boxed specialty cards so Biography displays the clean narrative paragraphs instead
        if (
            in_array($tagLow, ['core specialization', 'tech stack', 'industry exposure'], true)
            || str_contains($titleLow, 'generative intelligence')
            || str_contains($titleLow, 'technical engineering')
        ) {
            continue;
        }
        $customBioNodes[] = $bn;
    }
}
$hasCustomNodes = !empty($customBioNodes);
$bioLoc = trim((string)($settings['contact_location'] ?? ''));
$bioEdu = !empty($education[0])
    ? trim((string)$education[0]['degree'] . (!empty($education[0]['branch']) ? ' · ' . $education[0]['branch'] : ''))
    : trim((string)($about['education_summary'] ?? ''));
$rawAch = trim((string)($about['achievements'] ?? ''));
$bioMotto = $rawAch !== '' ? mb_strimwidth(preg_replace('/\s+/', ' ', $rawAch), 0, 90, '...') : 'Always curious. Always learning.';
$bioGoalText = trim((string)($about['headline_highlight'] ?? ''));
if ($bioGoalText === '' || strlen($bioGoalText) < 18) {
    $bioGoalText = !empty($hero['intro_text'])
        ? mb_strimwidth(trim((string)$hero['intro_text']), 0, 155, '...')
        : 'Building clean, intelligent and scalable products that solve meaningful real-world problems.';
}
?>
<section id="about" class="mf-section mf-reveal">
  <div class="mf-container">
    <div class="mf-bio-v2-head">
      <div class="mf-bio-eyebrow">
        <span class="mf-bio-rule"></span>
        <span>// About Me</span>
        <span class="mf-bio-rule"></span>
      </div>
      <h2 class="mf-bio-heading">My <span>Biography</span></h2>
      <p class="mf-bio-subtitle"><?= e($bioSubtitle) ?></p>
    </div>

    <div class="mf-bio-card-v2 mf-glow-card">
      <div class="mf-bio-photo-col">
        <div class="mf-bio-photo-frame">
          <div class="mf-bio-photo-glow" aria-hidden="true"></div>
          <svg class="mf-bio-orbit" viewBox="0 0 280 280" fill="none" aria-hidden="true">
            <ellipse cx="140" cy="150" rx="126" ry="52" stroke="url(#bioOrbitGrad)" stroke-width="1.8" transform="rotate(-14 140 150)"/>
            <defs>
              <linearGradient id="bioOrbitGrad" x1="0" y1="0" x2="1" y2="1">
                <stop offset="0%" stop-color="#A78BFA" stop-opacity="0.9"/>
                <stop offset="55%" stop-color="#22D3EE" stop-opacity="0.75"/>
                <stop offset="100%" stop-color="#8B5CF6" stop-opacity="0.2"/>
              </linearGradient>
            </defs>
          </svg>
          <?php if (!empty($aboutImg)): ?>
            <img src="<?= e(asset_url($aboutImg)) ?>" alt="<?= e($ownerName) ?>" class="mf-bio-portrait">
          <?php endif; ?>
          <div class="mf-bio-role-badge">
            <span class="mf-bio-role-ico">&lt;/&gt;</span>
            <span><?= e($primaryBioRole) ?></span>
          </div>
        </div>
      </div>

      <div class="mf-bio-text-col">
        <?php if ($hasCustomNodes): ?>
          <div class="mf-bio-blocks">
            <?php foreach ($customBioNodes as $node): ?>
              <?php $nItems = is_array($node['items'] ?? null) ? $node['items'] : []; ?>
              <div class="mf-bio-block">
                <?php if (!empty($node['title'])): ?>
                  <div class="mf-bio-block-head">
                    <span class="mf-bio-block-title"><?= e($node['title']) ?></span>
                    <?php if (!empty($node['tag'])): ?>
                      <span class="mf-bio-block-meta"><?= e($node['tag']) ?></span>
                    <?php endif; ?>
                  </div>
                <?php endif; ?>
                <?php if (!empty($nItems)): ?>
                  <div class="mf-bio-block-body">
                    <?php foreach ($nItems as $leafTxt): ?>
                      <p style="margin:0;"><?= e($leafTxt) ?></p>
                    <?php endforeach; ?>
                  </div>
                <?php endif; ?>
              </div>
            <?php endforeach; ?>
          </div>
        <?php else: ?>
          <div class="mf-bio-prose">
            <?php if (!empty($bioParagraphs)): ?>
              <?php foreach ($bioParagraphs as $pIdx => $para): ?>
                <?php
                $escaped = e($para);
                if ($pIdx === 0 && $ownerName !== '') {
                    $escapedName = e($ownerName);
                    $escaped = str_ireplace($escapedName, '<strong class="mf-bio-accent-name">' . $escapedName . '</strong>', $escaped);
                }
                ?>
                <p><?= $escaped ?></p>
              <?php endforeach; ?>
            <?php else: ?>
              <p>Hi, I'm <strong class="mf-bio-accent-name"><?= e($ownerName) ?></strong>, focused on building impactful software and solving real-world engineering challenges.</p>
            <?php endif; ?>
          </div>
        <?php endif; ?>

        <?php if ($bioLoc !== '' || $bioEdu !== ''): ?>
          <div class="mf-bio-meta-row">
            <?php if ($bioLoc !== ''): ?>
              <span>&#128205; <?= e($bioLoc) ?></span>
            <?php endif; ?>
            <?php if ($bioLoc !== '' && $bioEdu !== ''): ?>
              <span style="opacity:0.4;">|</span>
            <?php endif; ?>
            <?php if ($bioEdu !== ''): ?>
              <span>&#127891; <?= e($bioEdu) ?></span>
            <?php endif; ?>
          </div>
        <?php endif; ?>

        <div class="mf-bio-motto-pill">
          <span style="color:var(--accent);">&#9734;</span>
          <em><?= e($bioMotto) ?></em>
        </div>
      </div>
    </div>

    <div class="mf-bio-goal-bar">
      <div class="mf-bio-goal-left">
        <span class="mf-bio-goal-ico" aria-hidden="true">&#127919;</span>
        <strong>My <span>Goal</span></strong>
      </div>
      <div class="mf-bio-goal-text">
        <?= e($bioGoalText) ?>
      </div>
      <a href="#projects" class="mf-bio-goal-cta">
        Explore My Work &rarr;
      </a>
    </div>
  </div>
</section>

<!-- 03. WHAT I DO (GLOWING BENTO EXPERTISE CARDS) -->
<?php $doCards = mf_what_expertise_cards($skills, $typingRoles); ?>
<section id="what" class="mf-section mf-reveal">
  <div class="mf-container">
    <div class="mf-do-shell">
      <div class="mf-do-top">
        <div>
          <div class="mf-do-pill">
            <span class="mf-clock-dot" style="background:#a855f7;box-shadow:0 0 8px #a855f7;"></span>
            <span>03 &mdash; Expertise</span>
          </div>
          <h2 class="mf-do-title">WHAT I <span>DO.</span></h2>
          <p class="mf-do-sub">Turning ideas into <strong>intelligent</strong> digital experiences.</p>
        </div>

        <div class="mf-do-blurb">
          <?= e(!empty($about['headline_prefix']) || !empty($about['headline_highlight'])
              ? trim((string)($about['headline_prefix'] ?? '') . ' ' . ($about['headline_highlight'] ?? '') . ' ' . ($about['headline_subtext'] ?? ''))
              : 'I specialize in the intersection of AI, data and modern development, building solutions that think, learn and scale.') ?>
        </div>

        <div class="mf-do-cube" aria-hidden="true">
          <svg viewBox="0 0 110 110" fill="none">
            <ellipse cx="55" cy="56" rx="48" ry="19" stroke="#a855f7" stroke-width="1.4" opacity="0.65" transform="rotate(-18 55 56)"/>
            <g transform="rotate(14 55 55)">
              <rect x="25" y="25" width="60" height="60" rx="14" fill="#2e1065" stroke="#c084fc" stroke-width="2.2"/>
              <text x="38" y="62" fill="#e9d5ff" font-family="monospace" font-size="22" font-weight="bold">&lt;/&gt;</text>
            </g>
          </svg>
        </div>
      </div>

      <div class="mf-do-grid">
        <?php foreach ($doCards as $dc): ?>
          <article class="mf-do-card mf-glow-card mf-reveal" data-bento-cat="<?= e($dc['filterKey']) ?>">
            <div class="mf-do-visual">
              <?= mf_do_artwork_svg($dc['artwork']) ?>
            </div>
            <div>
              <div class="mf-do-card-head">
                <span class="mf-do-num"><?= e($dc['num']) ?></span>
                <span class="mf-do-arrow">&#8599;</span>
              </div>
              <h3><?= e($dc['title']) ?></h3>
              <p><?= e($dc['desc']) ?></p>
              <div class="mf-do-pills">
                <?php foreach ($dc['badges'] as $bsk): ?>
                  <span class="mf-do-chip">
                    <?= mf_tech_badge_html((string)$bsk['name'], $bsk['icon_path'] ?? null) ?>
                    <span><?= e($bsk['name']) ?></span>
                  </span>
                <?php endforeach; ?>
                <?php if ($dc['extra'] > 0): ?>
                  <span class="mf-do-more">+<?= (int)$dc['extra'] ?></span>
                <?php endif; ?>
              </div>
            </div>
          </article>
        <?php endforeach; ?>
      </div>

      <div class="mf-do-footer">
        <div class="mf-do-tags">
          <span class="mf-clock-dot" style="background:#a855f7;box-shadow:none;"></span>
          <span>INNOVATE &bull; DEVELOP &bull; TRANSFORM</span>
        </div>

        <button type="button" class="mf-stack-btn-ghost" data-open-skill-drawer style="border-radius:999px;padding:10px 22px;border-color:rgba(167,139,250,0.45);">
          <span>Explore All Services</span>
          <span>&rarr;</span>
        </button>

        <div class="mf-do-bars" aria-hidden="true">
          <span></span><span></span><span></span><span></span>
        </div>
      </div>
    </div>
  </div>
</section>

<!-- 03. EXPERIENCE TIMELINE ("My professional journey." - ANIMATED & EXPANDABLE) -->
<?php if (!empty($experiences)): ?>
<?php $displayExperiences = mf_sort_experiences_bottom_to_top($experiences); ?>
<section id="experience" class="mf-section mf-reveal">
  <div class="mf-container">
    <div class="mf-journey-shell">
      <div class="mf-tl-top" style="margin-bottom:10px;">
        <div>
          <div class="mf-sec-eyebrow" style="margin-bottom:6px;">03 &middot; Experience</div>
          <h2 class="mf-journey-title">My professional <span>journey.</span></h2>
          <p class="mf-sec-sub" style="margin-top:8px;">
            A path shaped by curiosity, continuous learning, building, and impact.
          </p>
        </div>
        <div style="display:flex;gap:10px;flex-wrap:wrap;">
          <button type="button" class="mf-tl-resume-btn" data-open-resume>
            <span>&#128187;</span>
            <span>Interactive Resume</span>
          </button>
          <a href="<?= e($resumeHref) ?>" <?= !empty($hero['resume_path']) ? 'target="_blank" rel="noopener noreferrer"' : '' ?> class="mf-tl-resume-btn">
            <span>&#128196;</span>
            <span>PDF Resume</span>
          </a>
        </div>
      </div>

      <div class="mf-journey-vlist">
        <?php foreach ($displayExperiences as $eIdx => $exp): ?>
          <?php $expBoxId = 'mfExpExtra' . (int)($exp['id'] ?? $eIdx); ?>
          <article class="mf-journey-vrow mf-reveal">
            <div class="mf-j-left">
              <?= e(!empty($exp['duration']) ? $exp['duration'] : ($exp['company_name'] ?: 'Milestone')) ?>
            </div>
            <div class="mf-j-rail" aria-hidden="true">
              <span class="mf-j-dot"></span>
            </div>
            <div class="mf-j-right">
              <h3>
                <?= e(!empty($exp['role']) ? $exp['role'] : $exp['title']) ?>
                <?php if (!empty($exp['company_name'])): ?>
                  &mdash; <?= e($exp['company_name']) ?>
                <?php endif; ?>
                <span class="mf-j-badge">node-<?= e(str_pad((string)($eIdx + 1), 2, '0', STR_PAD_LEFT)) ?></span>
              </h3>
              <p><?= e($exp['description']) ?></p>

              <button type="button" class="mf-exp-expand-btn" data-exp-expand="<?= e($expBoxId) ?>">
                View Details +
              </button>
              <div class="mf-exp-extra" id="<?= e($expBoxId) ?>">
                <div style="display:flex;align-items:center;gap:12px;flex-wrap:wrap;">
                  <?php if (!empty($exp['logo_path'])): ?>
                    <img src="<?= e(asset_url($exp['logo_path'])) ?>" alt="" style="width:28px;height:28px;border-radius:7px;object-fit:cover;">
                  <?php endif; ?>
                  <div>
                    <strong><?= e($exp['title']) ?></strong>
                    <?php if (!empty($exp['company_name'])): ?>
                      &middot; <span><?= e($exp['company_name']) ?></span>
                    <?php endif; ?>
                    <?php if (!empty($exp['duration'])): ?>
                      <span style="opacity:0.75;"> (<?= e($exp['duration']) ?>)</span>
                    <?php endif; ?>
                  </div>
                </div>
                <?php if (!empty($exp['learn_more_url']) && $exp['learn_more_url'] !== '#'): ?>
                  <div style="margin-top:8px;">
                    <a href="<?= e(sanitize_url($exp['learn_more_url'])) ?>" target="_blank" rel="noopener noreferrer" style="color:var(--accent);font-weight:600;">
                      Verified Reference / Link &nearr;
                    </a>
                  </div>
                <?php endif; ?>
              </div>
            </div>
          </article>
        <?php endforeach; ?>
      </div>
    </div>
  </div>
</section>
<?php endif; ?>

<!-- 05. SKILLS & TECHNOLOGY STACK (EXACT BENTO STACK REFERENCE IMAGE 1) -->
<?php if (!empty($skills)): ?>
<?php
$bentoBuckets = mf_bucket_skills_bento($skills);
$orbitSkills = array_slice($skills, 0, 4);
while (count($orbitSkills) < 4) {
    $orbitSkills[] = $skills[count($orbitSkills) % count($skills)];
}
?>
<section id="skills" class="mf-section mf-reveal">
  <div class="mf-container">
    <div class="mf-stack-shell">
      <div class="mf-stack-top">
        <div>
          <div class="mf-stack-eyebrow">04. SKILLS &amp; TECHNOLOGY</div>
          <h2 class="mf-stack-title">My Tech<span>Stack.</span></h2>
          <p class="mf-stack-sub">Tools I use to turn ideas into intelligent solutions.</p>
          <div class="mf-stack-btns">
            <button type="button" class="mf-stack-btn-primary" data-open-skill-drawer>
              Explore My Skills &rarr;
            </button>
            <a href="#projects" class="mf-stack-btn-ghost">
              &#9654; See Work
            </a>
          </div>
        </div>

        <!-- Center Laptop & 4 Orbiting Floating Tech Tiles -->
        <div class="mf-laptop-stage" aria-hidden="true">
          <div class="mf-orbit-ring"></div>
          <?php foreach ($orbitSkills as $oi => $oSkill): ?>
            <div class="mf-orbit-tile mf-orbit-tile--<?= (int)($oi + 1) ?>">
              <?= mf_tech_badge_html((string)$oSkill['name'], $oSkill['icon_path'] ?? null) ?>
            </div>
          <?php endforeach; ?>
          <svg width="215" height="165" viewBox="0 0 220 170" fill="none" aria-hidden="true">
            <defs>
              <linearGradient id="laptopScreen" x1="0" y1="0" x2="1" y2="1">
                <stop offset="0%" stop-color="#1e1b4b"/>
                <stop offset="100%" stop-color="#090714"/>
              </linearGradient>
              <linearGradient id="laptopBody" x1="0" y1="0" x2="1" y2="0">
                <stop offset="0%" stop-color="#4c1d95"/>
                <stop offset="100%" stop-color="#8b5cf6"/>
              </linearGradient>
            </defs>
            <ellipse cx="110" cy="148" rx="84" ry="14" fill="rgba(139,92,246,0.32)"/>
            <g transform="rotate(-14 110 85)">
              <rect x="48" y="24" width="124" height="80" rx="8" fill="url(#laptopScreen)" stroke="#a78bfa" stroke-width="2"/>
              <rect x="58" y="36" width="44" height="4" rx="2" fill="#818cf8" opacity="0.8"/>
              <rect x="58" y="45" width="60" height="4" rx="2" fill="#c084fc" opacity="0.65"/>
              <rect x="58" y="54" width="36" height="4" rx="2" fill="#38bdf8" opacity="0.7"/>
              <rect x="58" y="63" width="52" height="4" rx="2" fill="#a78bfa" opacity="0.5"/>
              <text x="122" y="74" fill="#c084fc" font-family="monospace" font-size="18" font-weight="bold">&lt;/&gt;</text>
              <polygon points="48,104 172,104 190,134 30,134" fill="url(#laptopBody)" opacity="0.92"/>
              <polygon points="56,108 164,108 175,126 45,126" fill="#1e1b4b" opacity="0.8"/>
            </g>
          </svg>
        </div>

        <!-- Right Stacked Cards -->
        <div class="mf-stack-right-col">
          <?php for ($bi = 0; $bi < 2; $bi++): $bk = $bentoBuckets[$bi]; ?>
            <div class="mf-bento-card" data-bento-cat="<?= e($bk['key']) ?>">
              <div class="mf-bento-content">
                <div class="mf-bento-head">
                  <h3 class="mf-bento-title"><?= e($bk['title']) ?></h3>
                  <span class="mf-bento-arrow">&rarr;</span>
                </div>
                <div class="mf-bento-icons">
                  <?php foreach (array_slice($bk['skills'], 0, 4) as $bsk): ?>
                    <?= mf_tech_badge_html((string)$bsk['name'], $bsk['icon_path'] ?? null) ?>
                  <?php endforeach; ?>
                </div>
              </div>
            </div>
          <?php endfor; ?>
        </div>
      </div>

      <!-- Bottom 3-Column Bento Cards -->
      <div class="mf-stack-bottom-row">
        <?php for ($bi = 2; $bi < 5; $bi++): $bk = $bentoBuckets[$bi]; ?>
          <div class="mf-bento-card" data-bento-cat="<?= e($bk['key']) ?>">
            <div class="mf-bento-content">
              <div class="mf-bento-head">
                <h3 class="mf-bento-title"><?= e($bk['title']) ?></h3>
                <span class="mf-bento-arrow">&rarr;</span>
              </div>
              <div class="mf-bento-icons">
                <?php foreach (array_slice($bk['skills'], 0, 4) as $bsk): ?>
                  <?= mf_tech_badge_html((string)$bsk['name'], $bsk['icon_path'] ?? null) ?>
                <?php endforeach; ?>
              </div>
            </div>
          </div>
        <?php endfor; ?>
      </div>

      <!-- 2. Miniature Animated Workflow Bar on Category Hover -->
      <div class="mf-skill-workflow" id="mfSkillWorkflow" aria-live="polite">
        <span class="mf-wf-label" id="mfWfLabel">workflow.trace &mdash; hover any skill category</span>
        <div class="mf-wf-chain" id="mfWfChain">
          <span class="mf-wf-node">Python</span>
          <span class="mf-wf-edge"></span>
          <span class="mf-wf-node">LLM</span>
          <span class="mf-wf-edge"></span>
          <span class="mf-wf-node">RAG</span>
          <span class="mf-wf-edge"></span>
          <span class="mf-wf-node">AI Agent</span>
        </div>
      </div>

      <!-- Bottom Divider KPI Strip -->
      <div class="mf-stack-footer">
        <div class="mf-stack-kpis">
          <div class="mf-stack-kpi">
            <span style="font-size:1.35rem;color:#c084fc;">&#127942;</span>
            <div>
              <strong><?= count($projects) ?>+</strong>
              <span>Major Projects</span>
            </div>
          </div>
          <div class="mf-stack-kpi">
            <span style="font-size:1.25rem;color:#a78bfa;font-family:monospace;font-weight:700;">&lt;/&gt;</span>
            <div>
              <strong><?= count($skills) ?>+</strong>
              <span>Technologies Mastered</span>
            </div>
          </div>
          <div class="mf-stack-kpi">
            <span style="font-size:1.35rem;color:#c084fc;">&#128640;</span>
            <div>
              <strong>100%</strong>
              <span>Passion for Innovation</span>
            </div>
          </div>
        </div>

        <a href="#contact" class="mf-stack-btn-ghost" style="border-radius:999px;padding:11px 22px;border-color:rgba(167,139,250,0.45);">
          <span>Let's Build Something Amazing</span>
          <span>&rarr;</span>
        </a>
      </div>
    </div>

    <!-- Interactive Expandable Skills Technology Tree (Animation 09) -->
    <div class="mf-skills-tree-panel mf-reveal" id="mfSkillsTree">
      <div class="mf-tree-head">
        <div>
          <div class="mf-sec-eyebrow" style="margin-bottom:4px;">Interactive Technology Tree</div>
          <h3 style="margin:0;font-size:1.15rem;">Explore Verified Technologies by Category</h3>
        </div>
        <button type="button" class="mf-pill-btn" id="mfTreeToggleAll">Expand / Collapse All</button>
      </div>

      <div class="mf-tree-branches">
        <?php $branchIdx = 0; foreach ($skillsByCat as $catName => $catList): ?>
          <div class="mf-tree-branch <?= $branchIdx < 3 ? 'is-expanded' : '' ?>" data-tree-branch="<?= e($catName) ?>">
            <button type="button" class="mf-tree-toggle" data-tree-toggle>
              <span><?= e($catName) ?></span>
              <span class="mf-kbd"><?= count($catList) ?> skills</span>
            </button>
            <div class="mf-tree-nodes">
              <?php foreach ($catList as $sk): ?>
                <button
                  type="button"
                  class="mf-tree-node-btn"
                  data-tree-node
                  data-node-name="<?= e($sk['name']) ?>"
                  data-node-cat="<?= e($catName) ?>"
                  data-node-prof="<?= (int)$sk['proficiency'] ?>"
                >
                  <span><?= e($sk['name']) ?></span>
                  <span style="font-family:'Geist Mono',monospace;color:var(--accent);font-weight:700;"><?= (int)$sk['proficiency'] ?>%</span>
                </button>
              <?php endforeach; ?>
            </div>
          </div>
        <?php $branchIdx++; endforeach; ?>
      </div>

      <div class="mf-tree-inspector" id="mfTreeInspector">
        <span>Click any technology node above to inspect verified proficiency and stack category.</span>
        <strong style="color:var(--accent);font-family:'Geist Mono',monospace;"><?= count($skills) ?> Verified Skills</strong>
      </div>
    </div>

    <!-- Expandable Detailed Proficiency Meters (Click any Bento Card 01..05 or Explore My Skills) -->
    <div class="mf-stack-drawer" id="mfSkillDrawer" hidden>
      <div class="mf-filter-pills" style="margin-bottom:16px;">
        <button type="button" class="mf-pill-btn is-active" data-skill-filter="all">All (<?= count($skills) ?>)</button>
        <?php foreach ($skillsByCat as $catName => $catList): ?>
          <button type="button" class="mf-pill-btn" data-skill-filter="<?= e($catName) ?>"><?= e($catName) ?> (<?= count($catList) ?>)</button>
        <?php endforeach; ?>
      </div>

      <div class="mf-skills-grid">
        <?php foreach ($skills as $sk): ?>
          <?php $catName = trim((string)($sk['category'] ?? 'Technical')) ?: 'Technical'; ?>
          <div class="mf-skill-card" data-skill-cat="<?= e($catName) ?>">
            <div class="mf-skill-top">
              <div class="mf-skill-icon">
                <?php if (!empty($sk['icon_path'])): ?>
                  <img src="<?= e(asset_url($sk['icon_path'])) ?>" alt="<?= e($sk['name']) ?>">
                <?php else: ?>
                  <?= e(strtoupper(substr($sk['name'], 0, 2))) ?>
                <?php endif; ?>
              </div>
              <div>
                <h3 class="mf-skill-name"><?= e($sk['name']) ?></h3>
                <span class="mf-skill-cat"><?= e($catName) ?></span>
              </div>
              <span class="mf-skill-pct"><?= (int)$sk['proficiency'] ?>%</span>
            </div>
            <div class="mf-skill-meter">
              <div class="mf-skill-meter-fill" style="width:<?= (int)$sk['proficiency'] ?>%;"></div>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    </div>
  </div>
</section>
<?php endif; ?>

<!-- 06. SELECTED PROJECTS — BOARDING-PASS TICKET STAMPS (SCREENSHOT 2) -->
<?php if (!empty($projects)): ?>
<section id="projects" class="mf-section">
  <div class="mf-container">
    <div class="mf-sec-head">
      <div>
        <div class="mf-sec-eyebrow">05 &middot; Selected Projects</div>
        <h2 class="mf-sec-title">Featured Work &amp; Project Stamps</h2>
        <p class="mf-sec-sub">Filter by category, read full build stories, or scan each project's live ticket stub.</p>
      </div>
    </div>

    <div class="mf-filter-pills">
      <button type="button" class="mf-pill-btn is-active" data-proj-filter="all">All Projects (<?= count($projects) ?>)</button>
      <?php foreach ($projectCategories as $pCat): ?>
        <button type="button" class="mf-pill-btn" data-proj-filter="<?= e($pCat) ?>"><?= e($pCat) ?></button>
      <?php endforeach; ?>
    </div>

    <div class="mf-ticket-list">
      <?php foreach ($projects as $pIdx => $proj): ?>
        <?php
        $themeCls = $ticketThemes[$pIdx % count($ticketThemes)];
        $projCat = trim((string)($proj['category'] ?? 'Project')) ?: 'Project';
        $techArr = array_values(array_filter(array_map('trim', explode(',', (string)($proj['technologies'] ?? '')))));
        $galleryArr = [asset_url($proj['thumbnail'] ?: 'assets/projects/project-1.png')];
        if (!empty($proj['images'])) {
            foreach ($proj['images'] as $gImg) {
                $galleryArr[] = asset_url($gImg['image_path']);
            }
        }
        $openHref = !empty($proj['live_url']) && $proj['live_url'] !== '#'
            ? sanitize_url($proj['live_url'])
            : (!empty($proj['github_url']) && $proj['github_url'] !== '#' ? sanitize_url($proj['github_url']) : '');
        $schemeNow = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        $hostNow = $_SERVER['HTTP_HOST'] ?? 'localhost';
        $absPortfolioUrl = $schemeNow . '://' . $hostNow . $homeHref . '#projects';
        $qrTarget = $openHref !== '' ? $openHref : $absPortfolioUrl;
        $qrFile = trim((string)($proj['qr_code_path'] ?? ''));
        $hasQrFile = $qrFile !== '' && is_file(ROOT_PATH . '/' . $qrFile);
        $storyJson = json_encode([
            'title' => $proj['title'],
            'category' => $projCat,
            'overview' => $proj['overview'] ?? '',
            'description' => $proj['description'] ?? '',
            'thumbnail' => asset_url($proj['thumbnail'] ?: 'assets/projects/project-1.png'),
            'gallery' => array_values(array_unique($galleryArr)),
            'techs' => $techArr,
            'live_url' => sanitize_url($proj['live_url'] ?? ''),
            'github_url' => sanitize_url($proj['github_url'] ?? ''),
        ], JSON_UNESCAPED_UNICODE);

        $projTitleLower = strtolower((string)$proj['title'] . ' ' . ($proj['overview'] ?? '') . ' ' . ($proj['technologies'] ?? ''));
        if (str_contains($projTitleLower, 'fe!n') || str_contains($projTitleLower, 'fein') || str_contains($projTitleLower, 'settlement')) {
            $agentTrace = 'Initializing institutional agents -> Negotiating terms -> Agreement verified.';
        } elseif (str_contains($projTitleLower, 'khoj')) {
            $agentTrace = 'Processing query -> Retrieving context -> Generating response.';
        } elseif (str_contains($projTitleLower, 'rag') || str_contains($projTitleLower, 'retrieval') || str_contains($projTitleLower, 'doc')) {
            $agentTrace = 'Loading documents -> Retrieving chunks -> Generating answer.';
        } else {
            $firstTech = $techArr[0] ?? $projCat;
            $agentTrace = 'Loading ' . $firstTech . ' -> Running ' . $projCat . ' pipeline -> Ready.';
        }
        ?>
        <article class="mf-ticket mf-glow-card mf-reveal <?= e($themeCls) ?>" data-proj-cat="<?= e($projCat) ?>" data-agent-trace="<?= e($agentTrace) ?>" data-tilt-card>
          <div class="mf-ticket-thumb-wrap">
            <img
              src="<?= e(asset_url($proj['thumbnail'] ?: 'assets/projects/project-1.png')) ?>"
              alt="<?= e($proj['title']) ?>"
              class="mf-ticket-thumb"
              loading="lazy"
              data-open-story
              data-story-json="<?= e($storyJson) ?>"
            >
          </div>

          <div class="mf-ticket-body">
            <div>
              <h3 class="mf-ticket-title"><?= e($proj['title']) ?></h3>
              <p class="mf-ticket-desc">
                <?= e(!empty($proj['overview']) ? $proj['overview'] : mb_strimwidth((string)$proj['description'], 0, 145, '...')) ?>
              </p>
              <?php if (!empty($techArr)): ?>
                <div class="mf-ticket-techs">
                  <?php foreach (array_slice($techArr, 0, 4) as $tg): ?>
                    <span class="mf-ticket-tech"><?= e($tg) ?></span>
                  <?php endforeach; ?>
                </div>
              <?php endif; ?>
            </div>

            <div class="mf-ticket-actions">
              <button type="button" class="mf-ticket-btn-ghost" data-open-story data-story-json="<?= e($storyJson) ?>">
                READ STORY
              </button>
              <?php if ($openHref !== ''): ?>
                <a href="<?= e($openHref) ?>" target="_blank" rel="noopener noreferrer" class="mf-ticket-btn-white">
                  OPEN APP &#8599;
                </a>
              <?php else: ?>
                <button type="button" class="mf-ticket-btn-white" data-open-story data-story-json="<?= e($storyJson) ?>">
                  OPEN DETAILS &#8599;
                </button>
              <?php endif; ?>
              <?php if (!empty($proj['github_url']) && $proj['github_url'] !== '#'): ?>
                <a href="<?= e(sanitize_url($proj['github_url'])) ?>" target="_blank" rel="noopener noreferrer" class="mf-ticket-btn-ghost">
                  GitHub
                </a>
              <?php endif; ?>
            </div>
            <div class="mf-proj-agent-line" aria-live="polite">
              <span style="color:#22D3EE;">&gt;</span>
              <span data-agent-trace-out>agent standby &mdash; hover to trace</span>
            </div>
          </div>

          <div class="mf-ticket-stub">
            <a href="<?= e($qrTarget) ?>" target="_blank" rel="noopener noreferrer" class="mf-ticket-qr" data-qr-url="<?= e($qrTarget) ?>" title="Scan with phone camera or click to open project link">
              <?php if ($hasQrFile): ?>
                <img src="<?= e(asset_url($qrFile)) ?>" alt="Scan QR to open <?= e($proj['title']) ?>">
              <?php else: ?>
                <?= generate_qr_svg($qrTarget, 96) ?>
              <?php endif; ?>
            </a>
            <div class="mf-ticket-stamp-label">
              <?= e($projCat) ?>
              <?php if (!empty($techArr[0])): ?>
                <br><span style="opacity:0.8;"><?= e($techArr[0]) ?></span>
              <?php endif; ?>
            </div>
          </div>
        </article>
      <?php endforeach; ?>
    </div>
  </div>
</section>
<?php endif; ?>

<!-- 07. EDUCATION (EXACT REFERENCE TO UPLOADED ACADEMIC JOURNEY IMAGE 2) + CERTIFICATIONS -->
<?php if (!empty($education) || !empty($certifications)): ?>
<section id="education" class="mf-section">
  <div class="mf-container">
    <?php if (!empty($education)): ?>
      <div class="mf-edu-header">
        <div class="mf-edu-eyebrow-wrap">
          <span class="mf-edu-rule"></span>
          <span class="mf-edu-pill">My Academic Journey</span>
          <span class="mf-edu-rule"></span>
        </div>
        <h2 class="mf-edu-title">Educ<span>ation</span></h2>
        <p class="mf-edu-sub">A journey of learning, exploring and growing in the field of technology.</p>
        <div class="mf-edu-bar"></div>
      </div>

      <div class="mf-edu-grid">
        <div class="mf-edu-vlist">
          <?php $eduIcons = ['&#127891;', '&#128214;', '&#127979;']; ?>
          <?php foreach ($education as $eIdx => $ed): ?>
            <?php
            $rawGrade = trim((string)($ed['grade'] ?? ''));
            $isCgpa = stripos($rawGrade, 'cgpa') !== false;
            $cleanScore = trim((string)preg_replace('/\bcgpa\b/i', '', $rawGrade));
            ?>
            <div class="mf-edu-vitem">
              <div class="mf-edu-vicon"><?= $eduIcons[$eIdx % 3] ?></div>
              <div class="mf-edu-vrail"><span class="mf-edu-vdot"></span></div>
              <article class="mf-edu-vcard">
                <div>
                  <h3><?= e($ed['degree']) ?><?= !empty($ed['branch']) ? ' in ' . e($ed['branch']) : '' ?></h3>
                  <p class="mf-edu-inst">
                    <?= e($ed['institution']) ?><?= !empty($ed['university']) ? ' (' . e($ed['university']) . ')' : '' ?>
                  </p>
                  <div class="mf-edu-meta">
                    <span>&#128197; <?= e($ed['academic_year']) ?></span>
                    <?php if (!empty($settings['contact_location']) || !empty($ed['description'])): ?>
                      <span>&#128205; <?= e(!empty($ed['description']) ? mb_strimwidth((string)$ed['description'], 0, 48, '...') : $settings['contact_location']) ?></span>
                    <?php endif; ?>
                  </div>
                </div>
                <?php if ($rawGrade !== ''): ?>
                  <div class="mf-edu-score-pill">
                    <?php if ($isCgpa): ?>
                      <small>CGPA</small>
                      <?= e($cleanScore ?: $rawGrade) ?>
                    <?php else: ?>
                      <?= e($rawGrade) ?>
                    <?php endif; ?>
                  </div>
                <?php endif; ?>
              </article>
            </div>
          <?php endforeach; ?>
        </div>

        <!-- Custom Graduation Cap & Stacked Books SVG Illustration -->
        <div class="mf-edu-art" aria-hidden="true">
          <svg viewBox="0 0 320 290" fill="none">
            <circle cx="160" cy="145" r="108" fill="rgba(124,58,237,0.09)"/>
            <!-- Accent spark strokes top-right -->
            <path d="M266 56 L278 44 M276 72 L292 68 M252 46 L256 30" stroke="#4f46e5" stroke-width="3.5" stroke-linecap="round"/>
            <!-- Bottom Book -->
            <rect x="46" y="190" width="218" height="44" rx="10" fill="#6d28d9"/>
            <rect x="54" y="197" width="194" height="30" rx="6" fill="#ede9fe"/>
            <path d="M46 196 C46 190 54 190 54 196 L54 228 C54 234 46 234 46 228 Z" fill="#4c1d95"/>
            <!-- Middle Book -->
            <rect x="64" y="146" width="192" height="44" rx="10" fill="#7c3aed"/>
            <rect x="72" y="153" width="168" height="30" rx="6" fill="#f5f3ff"/>
            <path d="M64 152 C64 146 72 146 72 152 L72 184 C72 190 64 190 64 184 Z" fill="#5b21b6"/>
            <!-- Graduation Cap Base -->
            <path d="M108 104 L212 104 L206 146 C180 156 140 156 114 146 Z" fill="#1e293b"/>
            <!-- Mortarboard Top Diamond -->
            <polygon points="160,36 258,76 160,118 62,76" fill="#334155" stroke="#0f172a" stroke-width="2"/>
            <circle cx="160" cy="76" r="6" fill="#0f172a"/>
            <!-- Golden Tassel -->
            <path d="M160 76 L216 96 L216 146" stroke="#f59e0b" stroke-width="4" stroke-linecap="round"/>
            <ellipse cx="216" cy="156" rx="9" ry="15" fill="#fbbf24"/>
          </svg>
        </div>
      </div>

      <div class="mf-edu-highlights">
        <div class="mf-edu-hl-title">
          <span style="color:var(--accent);font-size:1.25rem;">&#9734;</span>
          <span>Key Highlights</span>
        </div>
        <div class="mf-edu-hl-item">
          <span style="font-size:1.3rem;color:var(--accent);">&#127942;</span>
          <div>
            <strong><?= e(!empty($education[0]['grade']) ? $education[0]['grade'] : 'Top Honors') ?></strong>
            <small><?= e($education[0]['degree'] ?? 'Academic Excellence') ?></small>
          </div>
        </div>
        <div class="mf-edu-hl-item">
          <span style="font-size:1.1rem;color:var(--accent);font-family:monospace;font-weight:700;">&lt;/&gt;</span>
          <div>
            <strong>Strong Foundation</strong>
            <small><?= e(!empty($education[0]['branch']) ? 'in ' . $education[0]['branch'] : 'Core Computer Systems') ?></small>
          </div>
        </div>
        <div class="mf-edu-hl-item">
          <span style="font-size:1.25rem;color:var(--accent);">&#128161;</span>
          <div>
            <strong>Continuous Learning</strong>
            <small><?= count($certifications) > 0 ? count($certifications) . '+ Certifications Earned' : 'Emerging Technologies' ?></small>
          </div>
        </div>
      </div>
    <?php endif; ?>

    <?php if (!empty($certifications)): ?>
      <div class="mf-certs-grid">
        <?php foreach ($certifications as $cert): ?>
          <article class="mf-cert-card">
            <div>
              <div style="font-family:'Geist Mono',monospace;font-size:0.75rem;color:var(--accent);margin-bottom:4px;">
                <?= e($cert['issue_date']) ?>
              </div>
              <h3 style="margin:0 0 4px;font-size:1rem;"><?= e($cert['name']) ?></h3>
              <p style="margin:0;font-size:0.86rem;color:var(--muted);"><?= e($cert['issuing_org']) ?></p>
            </div>
            <div style="display:flex;gap:12px;font-size:0.82rem;font-weight:600;">
              <?php if (!empty($cert['credential_url'])): ?>
                <a href="<?= e(sanitize_url($cert['credential_url'])) ?>" target="_blank" rel="noopener noreferrer" style="color:var(--accent);">Verify &nearr;</a>
              <?php endif; ?>
              <?php if (!empty($cert['file_path'])): ?>
                <a href="<?= e(asset_url($cert['file_path'])) ?>" target="_blank" rel="noopener noreferrer" style="color:var(--muted);">View File</a>
              <?php endif; ?>
            </div>
          </article>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>
</section>
<?php endif; ?>

<!-- 09. CONTACT + FLOATING MACOS GLASS DOCK (SCREENSHOT 3) -->
<section id="contact" class="mf-section" style="border-bottom:none;">
  <div class="mf-container">
    <div class="mf-sec-head">
      <div>
        <div class="mf-sec-eyebrow">08 &middot; Contact</div>
        <h2 class="mf-sec-title"><?= e($settings['contact_heading'] ?? 'Get In Touch') ?></h2>
        <p class="mf-sec-sub"><?= e($settings['contact_intro'] ?? '') ?></p>
      </div>
      <button type="button" class="mf-btn mf-btn-outline" data-open-quick-contact>Quick Contact Popup</button>
    </div>

    <div class="mf-contact-grid">
      <div class="mf-contact-meta-card">
        <div class="mf-status-pill" style="margin:0;width:fit-content;">
          <span class="mf-clock-dot" aria-hidden="true"></span>
          <span>Available for new projects &amp; collaborations</span>
        </div>

        <?php if (!empty($settings['contact_email'])): ?>
          <div class="mf-contact-row">
            <div>
              <small style="display:block;color:var(--faint);">Email</small>
              <a href="mailto:<?= e($settings['contact_email']) ?>" style="font-weight:600;"><?= e($settings['contact_email']) ?></a>
            </div>
            <button type="button" id="mfCopyEmailBtn" class="mf-pill-btn" data-email="<?= e($settings['contact_email']) ?>">Copy</button>
          </div>
        <?php endif; ?>

        <?php if (!empty($settings['contact_phone'])): ?>
          <div class="mf-contact-row">
            <div>
              <small style="display:block;color:var(--faint);">Phone</small>
              <a href="tel:<?= e($settings['contact_phone']) ?>" style="font-weight:600;"><?= e($settings['contact_phone']) ?></a>
            </div>
          </div>
        <?php endif; ?>

        <?php if (!empty($settings['contact_location'])): ?>
          <div class="mf-contact-row">
            <div>
              <small style="display:block;color:var(--faint);">Location</small>
              <span style="font-weight:600;"><?= e($settings['contact_location']) ?></span>
            </div>
          </div>
        <?php endif; ?>
      </div>

      <?php if (!empty($settings['show_contact_form'])): ?>
        <div class="mf-contact-form-card">
          <form method="POST" action="<?= e(app_url('ajax_contact.php')) ?>" data-ajax-contact>
            <?= csrf_field() ?>
            <input type="hidden" name="portfolio_user_id" value="<?= (int)$portfolioUserId ?>">
            <div style="position:absolute;left:-9999px;width:1px;height:1px;overflow:hidden;" aria-hidden="true">
              <label>Leave empty</label>
              <input type="text" name="website_hp" value="" tabindex="-1" autocomplete="off">
            </div>
            <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;">
              <div class="mf-field">
                <label for="mfName">Your Name</label>
                <input id="mfName" type="text" name="sender_name" class="mf-input" placeholder="Jane Doe" required>
              </div>
              <div class="mf-field">
                <label for="mfEmail">Email Address</label>
                <input id="mfEmail" type="email" name="sender_email" class="mf-input" placeholder="jane@example.com" required>
              </div>
            </div>
            <div class="mf-field">
              <label for="mfSubject">Subject</label>
              <input id="mfSubject" type="text" name="subject" class="mf-input" placeholder="Project inquiry or role opportunity">
            </div>
            <div class="mf-field">
              <label for="mfMessage">Message</label>
              <textarea id="mfMessage" name="message" rows="4" class="mf-input" placeholder="Tell me about your project..." required></textarea>
            </div>
            <button type="submit" class="mf-btn mf-btn-primary">Send Message &rarr;</button>
            <p data-contact-status style="margin:10px 0 0;font-size:0.86rem;font-weight:500;"></p>
          </form>
        </div>
      <?php endif; ?>
    </div>

    <!-- Screenshot 3: Floating macOS-Style Glass Dock for Social & Mail Links -->
    <?php if (!empty($socialLinks) || !empty($settings['contact_email'])): ?>
      <div class="mf-dock-wrap" aria-label="Social Links Dock">
        <div class="mf-dock">
          <?php if (!empty($settings['contact_email'])): ?>
            <?php $mailMeta = mf_social_dock_meta('mail', 'mail'); ?>
            <a href="mailto:<?= e($settings['contact_email']) ?>" class="mf-dock-item <?= e($mailMeta['cls']) ?>" title="Email: <?= e($settings['contact_email']) ?>" aria-label="Email">
              <?= $mailMeta['svg'] ?>
            </a>
          <?php endif; ?>

          <?php foreach ($socialLinks as $soc): ?>
            <?php $meta = mf_social_dock_meta((string)$soc['platform'], (string)($soc['icon_key'] ?? '')); ?>
            <a
              href="<?= e(sanitize_url($soc['url'])) ?>"
              target="_blank"
              rel="noopener noreferrer"
              class="mf-dock-item <?= e($meta['cls']) ?>"
              title="<?= e($soc['platform']) ?>"
              aria-label="<?= e($soc['platform']) ?>"
            >
              <?php if (!empty($soc['icon_path'])): ?>
                <img src="<?= e(asset_url($soc['icon_path'])) ?>" alt="<?= e($soc['platform']) ?>">
              <?php else: ?>
                <?= $meta['svg'] ?>
              <?php endif; ?>
            </a>
          <?php endforeach; ?>
        </div>
      </div>
    <?php endif; ?>
  </div>
</section>

<footer class="mf-footer">
  <div class="mf-container">
    <p style="margin:0 0 4px;"><?= e($settings['footer_copyright'] ?? '') ?></p>
    <p style="margin:0;font-size:0.78rem;"><?= e($settings['footer_note'] ?? '') ?></p>
  </div>
</footer>

<!-- CTRL + K COMMAND PALETTE -->
<div class="mf-modal-backdrop" id="mfCmdModal" role="dialog" aria-modal="true" aria-label="Command Menu">
  <div class="mf-modal-card">
    <input type="text" id="mfCmdSearch" class="mf-cmd-search" placeholder="Type a section, project, or action (Day/Night, Accent, Contact)...">
    <div class="mf-cmd-list">
      <button type="button" class="mf-cmd-item" data-cmd-action="scroll" data-cmd-target="#home"><span>01. Jump to Hero</span><span class="mf-kbd">#home</span></button>
      <button type="button" class="mf-cmd-item" data-cmd-action="scroll" data-cmd-target="#what"><span>02. Jump to What I Do</span><span class="mf-kbd">#what</span></button>
      <button type="button" class="mf-cmd-item" data-cmd-action="scroll" data-cmd-target="#experience"><span>03. Jump to Experience Timeline</span><span class="mf-kbd">#experience</span></button>
      <button type="button" class="mf-cmd-item" data-cmd-action="scroll" data-cmd-target="#skills"><span>04. Jump to Skills Stack</span><span class="mf-kbd">#skills</span></button>
      <button type="button" class="mf-cmd-item" data-cmd-action="scroll" data-cmd-target="#projects"><span>05. Jump to Project Stamps</span><span class="mf-kbd">#projects</span></button>
      <button type="button" class="mf-cmd-item" data-cmd-action="scroll" data-cmd-target="#about"><span>06. Jump to About Me</span><span class="mf-kbd">#about</span></button>
      <button type="button" class="mf-cmd-item" data-cmd-action="scroll" data-cmd-target="#education"><span>07. Jump to Education Timeline</span><span class="mf-kbd">#education</span></button>
      <button type="button" class="mf-cmd-item" data-cmd-action="scroll" data-cmd-target="#contact"><span>08. Jump to Contact &amp; Dock</span><span class="mf-kbd">#contact</span></button>
      <button type="button" class="mf-cmd-item" data-cmd-action="open-resume"><span>Open Full-Screen Interactive Resume (7 Slides)</span><span class="mf-kbd">Slides</span></button>
      <button type="button" class="mf-cmd-item" data-cmd-action="quick-contact"><span>Open Quick Contact Popup</span><span class="mf-kbd">Modal</span></button>
      <button type="button" class="mf-cmd-item" data-cmd-action="open-terminal"><span>Open Interactive Terminal</span><span class="mf-kbd">&gt;_</span></button>
      <button type="button" class="mf-cmd-item" data-cmd-action="theme"><span>Toggle Day (White) / Night Mode</span><span class="mf-kbd">Theme</span></button>
      <button type="button" class="mf-cmd-item" data-cmd-action="accent" data-cmd-target="violet"><span>Accent: Violet</span><span class="mf-kbd">Color</span></button>
      <button type="button" class="mf-cmd-item" data-cmd-action="accent" data-cmd-target="blue"><span>Accent: Blue</span><span class="mf-kbd">Color</span></button>
      <button type="button" class="mf-cmd-item" data-cmd-action="accent" data-cmd-target="green"><span>Accent: Green</span><span class="mf-kbd">Color</span></button>
      <button type="button" class="mf-cmd-item" data-cmd-action="accent" data-cmd-target="orange"><span>Accent: Orange</span><span class="mf-kbd">Color</span></button>
      <button type="button" class="mf-cmd-item" data-cmd-action="link" data-cmd-target="<?= e(app_url('admin/login.php')) ?>"><span>Open Admin CMS Login / Register</span><span class="mf-kbd">Admin</span></button>
    </div>
  </div>
</div>

<!-- QUICK CONTACT MODAL -->
<div class="mf-modal-backdrop" id="mfQuickContactModal" role="dialog" aria-modal="true" aria-label="Quick Contact">
  <div class="mf-modal-card" style="padding:26px;">
    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:16px;">
      <h3 style="margin:0;font-size:1.25rem;">Quick Contact</h3>
      <button type="button" class="mf-pill-btn" data-close-modal>Close</button>
    </div>
    <form method="POST" action="<?= e(app_url('ajax_contact.php')) ?>" data-ajax-contact>
      <?= csrf_field() ?>
      <input type="hidden" name="portfolio_user_id" value="<?= (int)$portfolioUserId ?>">
      <div style="position:absolute;left:-9999px;width:1px;height:1px;overflow:hidden;" aria-hidden="true">
        <label>Leave empty</label>
        <input type="text" name="website_hp" value="" tabindex="-1" autocomplete="off">
      </div>
      <div class="mf-field">
        <label>Your Name</label>
        <input type="text" name="sender_name" class="mf-input" required>
      </div>
      <div class="mf-field">
        <label>Email Address</label>
        <input type="email" name="sender_email" class="mf-input" required>
      </div>
      <div class="mf-field">
        <label>Subject</label>
        <input type="text" name="subject" class="mf-input" placeholder="Quick hello or project brief">
      </div>
      <div class="mf-field">
        <label>Message</label>
        <textarea name="message" rows="3" class="mf-input" required></textarea>
      </div>
      <button type="submit" class="mf-btn mf-btn-primary">Send Message &rarr;</button>
      <p data-contact-status style="margin:10px 0 0;font-size:0.86rem;font-weight:500;"></p>
    </form>
  </div>
</div>

<!-- FULL-SCREEN INTERACTIVE RESUME PRESENTATION (ANIMATION 13 - 7 SLIDES) -->
<div class="mf-resume-overlay" id="mfResumeModal" role="dialog" aria-modal="true" aria-label="Interactive Resume Presentation">
  <div class="mf-resume-topbar">
    <div style="display:flex;align-items:center;gap:12px;">
      <strong style="font-family:'Unbounded',sans-serif;font-size:0.95rem;"><?= e($ownerName) ?></strong>
      <span id="mfResumeCounter" class="mf-kbd" style="color:#A78BFA;border-color:rgba(167,139,250,0.3);">01 / 07</span>
    </div>

    <div class="mf-resume-navpills" role="tablist">
      <button type="button" class="mf-resume-navpill is-active" data-res-goto="0">01 Profile</button>
      <button type="button" class="mf-resume-navpill" data-res-goto="1">02 Skills</button>
      <button type="button" class="mf-resume-navpill" data-res-goto="2">03 Experience</button>
      <button type="button" class="mf-resume-navpill" data-res-goto="3">04 Projects</button>
      <button type="button" class="mf-resume-navpill" data-res-goto="4">05 Education</button>
      <button type="button" class="mf-resume-navpill" data-res-goto="5">06 Certifications</button>
      <button type="button" class="mf-resume-navpill" data-res-goto="6">07 Contact</button>
    </div>

    <div style="display:flex;gap:8px;align-items:center;">
      <?php if (!empty($hero['resume_path'])): ?>
        <a href="<?= e(asset_url($hero['resume_path'])) ?>" target="_blank" rel="noopener noreferrer" download class="mf-pill-btn" style="background:#8B5CF6;color:#fff;border-color:#8B5CF6;">Download PDF &darr;</a>
      <?php endif; ?>
      <button type="button" class="mf-pill-btn" id="mfResumeClose">Exit &times;</button>
    </div>
  </div>

  <div class="mf-resume-progress-track">
    <div class="mf-resume-progress-fill" id="mfResumeProgress"></div>
  </div>

  <div class="mf-resume-viewport" id="mfResumeViewport">
    <div class="mf-resume-track" id="mfResumeTrack">
      <!-- SLIDE 01 — PROFESSIONAL PROFILE -->
      <div class="mf-resume-slide">
        <div class="mf-resume-card">
          <div class="mf-sec-eyebrow">Slide 01 &middot; Professional Profile</div>
          <div style="display:flex;align-items:center;gap:24px;flex-wrap:wrap;margin:14px 0 20px;">
            <img src="<?= e(asset_url($portraitImg)) ?>" alt="<?= e($ownerName) ?>" style="width:96px;height:96px;border-radius:20px;object-fit:cover;border:2px solid rgba(167,139,250,0.4);">
            <div>
              <h2 style="margin:0;font-size:2rem;"><?= e($ownerName) ?></h2>
              <p style="margin:4px 0 0;color:#A78BFA;font-weight:600;"><?= e($hero['subtitle'] ?: ($typingRoles[0] ?? 'AI & Software Engineer')) ?></p>
            </div>
          </div>
          <p style="color:#A1A1AA;font-size:1rem;line-height:1.7;margin:0 0 20px;"><?= e($hero['intro_text'] ?? ($about['description'] ?? '')) ?></p>
          <div style="display:flex;flex-wrap:wrap;gap:10px;">
            <?php if (!empty($settings['contact_email'])): ?>
              <span class="mf-spec-chip"><?= e($settings['contact_email']) ?></span>
            <?php endif; ?>
            <?php if (!empty($settings['contact_location'])): ?>
              <span class="mf-spec-chip"><?= e($settings['contact_location']) ?></span>
            <?php endif; ?>
            <?php if (!empty($settings['contact_phone'])): ?>
              <span class="mf-spec-chip"><?= e($settings['contact_phone']) ?></span>
            <?php endif; ?>
          </div>
        </div>
      </div>

      <!-- SLIDE 02 — TECHNICAL SKILLS -->
      <div class="mf-resume-slide">
        <div class="mf-resume-card">
          <div class="mf-sec-eyebrow">Slide 02 &middot; Technical Skills</div>
          <h2 style="margin:6px 0 20px;">Verified Capabilities &amp; Stack</h2>
          <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:16px;">
            <?php foreach ($skillsByCat as $catName => $catList): ?>
              <div style="padding:16px;border-radius:14px;background:#171426;border:1px solid rgba(167,139,250,0.2);">
                <strong style="color:#A78BFA;font-size:0.86rem;"><?= e($catName) ?></strong>
                <div style="display:flex;flex-wrap:wrap;gap:6px;margin-top:10px;">
                  <?php foreach ($catList as $sk): ?>
                    <span class="mf-spec-chip"><?= e($sk['name']) ?> (<?= (int)$sk['proficiency'] ?>%)</span>
                  <?php endforeach; ?>
                </div>
              </div>
            <?php endforeach; ?>
          </div>
        </div>
      </div>

      <!-- SLIDE 03 — EXPERIENCE -->
      <div class="mf-resume-slide">
        <div class="mf-resume-card">
          <div class="mf-sec-eyebrow">Slide 03 &middot; Experience</div>
          <h2 style="margin:6px 0 20px;">Roles, Internships &amp; Impact</h2>
          <?php if (empty($experiences)): ?>
            <p style="color:#A1A1AA;">No experience entries configured yet.</p>
          <?php else: ?>
            <div style="display:flex;flex-direction:column;gap:14px;">
              <?php foreach ($experiences as $exp): ?>
                <div style="padding:16px;border-radius:14px;background:#171426;border:1px solid rgba(167,139,250,0.2);">
                  <div style="display:flex;justify-content:space-between;gap:10px;flex-wrap:wrap;">
                    <strong><?= e(!empty($exp['role']) ? $exp['role'] : $exp['title']) ?><?= !empty($exp['company_name']) ? ' — ' . e($exp['company_name']) : '' ?></strong>
                    <?php if (!empty($exp['duration'])): ?><span style="color:#22D3EE;font-family:'Geist Mono',monospace;font-size:0.8rem;"><?= e($exp['duration']) ?></span><?php endif; ?>
                  </div>
                  <p style="margin:6px 0 0;color:#A1A1AA;font-size:0.9rem;"><?= e($exp['description']) ?></p>
                </div>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>
        </div>
      </div>

      <!-- SLIDE 04 — PROJECTS -->
      <div class="mf-resume-slide">
        <div class="mf-resume-card">
          <div class="mf-sec-eyebrow">Slide 04 &middot; Selected Projects</div>
          <h2 style="margin:6px 0 20px;">Built &amp; Documented Work</h2>
          <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));gap:16px;">
            <?php foreach ($projects as $proj): ?>
              <div style="padding:16px;border-radius:14px;background:#171426;border:1px solid rgba(167,139,250,0.2);display:flex;flex-direction:column;gap:8px;">
                <img src="<?= e(asset_url($proj['thumbnail'] ?: 'assets/projects/project-1.png')) ?>" alt="<?= e($proj['title']) ?>" loading="lazy" style="width:100%;height:120px;object-fit:cover;border-radius:10px;">
                <strong><?= e($proj['title']) ?></strong>
                <p style="margin:0;color:#A1A1AA;font-size:0.84rem;"><?= e($proj['overview'] ?: mb_strimwidth((string)$proj['description'], 0, 110, '...')) ?></p>
                <?php if (!empty($proj['technologies'])): ?><small style="color:#A78BFA;"><?= e($proj['technologies']) ?></small><?php endif; ?>
                <div style="display:flex;gap:10px;font-size:0.8rem;">
                  <?php if (!empty($proj['github_url']) && $proj['github_url'] !== '#'): ?><a href="<?= e(sanitize_url($proj['github_url'])) ?>" target="_blank" rel="noopener noreferrer" style="color:#22D3EE;">GitHub &nearr;</a><?php endif; ?>
                  <?php if (!empty($proj['live_url']) && $proj['live_url'] !== '#'): ?><a href="<?= e(sanitize_url($proj['live_url'])) ?>" target="_blank" rel="noopener noreferrer" style="color:#A78BFA;">Live App &nearr;</a><?php endif; ?>
                </div>
              </div>
            <?php endforeach; ?>
          </div>
        </div>
      </div>

      <!-- SLIDE 05 — EDUCATION -->
      <div class="mf-resume-slide">
        <div class="mf-resume-card">
          <div class="mf-sec-eyebrow">Slide 05 &middot; Education</div>
          <h2 style="margin:6px 0 20px;">Academic Qualifications</h2>
          <div style="display:flex;flex-direction:column;gap:14px;">
            <?php foreach ($education as $ed): ?>
              <div style="padding:16px;border-radius:14px;background:#171426;border:1px solid rgba(167,139,250,0.2);display:flex;justify-content:space-between;gap:14px;flex-wrap:wrap;">
                <div>
                  <strong><?= e($ed['degree']) ?><?= !empty($ed['branch']) ? ' — ' . e($ed['branch']) : '' ?></strong>
                  <div style="color:#A78BFA;font-size:0.9rem;margin-top:3px;"><?= e($ed['institution']) ?><?= !empty($ed['university']) ? ' (' . e($ed['university']) . ')' : '' ?></div>
                  <small style="color:#A1A1AA;"><?= e($ed['academic_year']) ?></small>
                </div>
                <?php if (!empty($ed['grade'])): ?>
                  <span class="mf-edu-score-pill" style="height:fit-content;"><?= e($ed['grade']) ?></span>
                <?php endif; ?>
              </div>
            <?php endforeach; ?>
          </div>
        </div>
      </div>

      <!-- SLIDE 06 — CERTIFICATIONS -->
      <div class="mf-resume-slide">
        <div class="mf-resume-card">
          <div class="mf-sec-eyebrow">Slide 06 &middot; Certifications</div>
          <h2 style="margin:6px 0 20px;">Verified Credentials</h2>
          <?php if (empty($certifications)): ?>
            <p style="color:#A1A1AA;">No certifications added in CMS yet.</p>
          <?php else: ?>
            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:14px;">
              <?php foreach ($certifications as $cert): ?>
                <div style="padding:16px;border-radius:14px;background:#171426;border:1px solid rgba(167,139,250,0.2);">
                  <small style="color:#22D3EE;font-family:'Geist Mono',monospace;"><?= e($cert['issue_date']) ?></small>
                  <div style="font-weight:700;margin:4px 0;"><?= e($cert['name']) ?></div>
                  <div style="color:#A1A1AA;font-size:0.86rem;"><?= e($cert['issuing_org']) ?></div>
                  <?php if (!empty($cert['credential_url'])): ?>
                    <a href="<?= e(sanitize_url($cert['credential_url'])) ?>" target="_blank" rel="noopener noreferrer" style="display:inline-block;margin-top:8px;color:#A78BFA;font-size:0.82rem;">Verify Credential &nearr;</a>
                  <?php endif; ?>
                </div>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>
        </div>
      </div>

      <!-- SLIDE 07 — CONTACT -->
      <div class="mf-resume-slide">
        <div class="mf-resume-card">
          <div class="mf-sec-eyebrow">Slide 07 &middot; Contact</div>
          <h2 style="margin:6px 0 12px;">Let's Connect</h2>
          <p style="color:#A1A1AA;margin:0 0 20px;"><?= e($settings['contact_intro'] ?? '') ?></p>
          <div style="display:flex;flex-wrap:wrap;gap:12px;">
            <?php if (!empty($settings['contact_email'])): ?>
              <a href="mailto:<?= e($settings['contact_email']) ?>" class="mf-btn mf-btn-primary"><?= e($settings['contact_email']) ?></a>
            <?php endif; ?>
            <?php foreach ($socialLinks as $soc): ?>
              <a href="<?= e(sanitize_url($soc['url'])) ?>" target="_blank" rel="noopener noreferrer" class="mf-btn mf-btn-outline"><?= e($soc['platform']) ?> &nearr;</a>
            <?php endforeach; ?>
          </div>
        </div>
      </div>
    </div>
  </div>

  <div class="mf-resume-bottom">
    <button type="button" class="mf-btn mf-btn-outline" id="mfResumePrev">&larr; Previous</button>
    <span style="font-family:'Geist Mono',monospace;font-size:0.76rem;color:#A1A1AA;">Use Arrow Keys or Swipe</span>
    <button type="button" class="mf-btn mf-btn-primary" id="mfResumeNext">Next &rarr;</button>
  </div>
</div>

<!-- 5. FLOATING MINIMAL AI ASSISTANT (BOTTOM-LEFT) -->
<button type="button" class="mf-agent-fab" id="mfAgentFab" aria-expanded="false" aria-controls="mfAgentPanel">
  <span class="mf-clock-dot" style="background:#22D3EE;box-shadow:0 0 8px #22D3EE;"></span>
  <span>AI Agent</span>
</button>
<div class="mf-agent-panel" id="mfAgentPanel" role="dialog" aria-label="AI Portfolio Navigator">
  <div class="mf-agent-panel-head">
    <span>agent.router // online</span>
    <button type="button" id="mfAgentPanelClose" style="background:none;border:none;color:inherit;cursor:pointer;">&times;</button>
  </div>
  <div class="mf-agent-panel-body">
    <button type="button" class="mf-agent-opt" data-agent-nav="#skills" data-agent-msg="Routing to Skills & Tech Stack...">
      <span>Explore my skills</span><span>&rarr;</span>
    </button>
    <button type="button" class="mf-agent-opt" data-agent-nav="#projects" data-agent-msg="Inspecting Selected Projects...">
      <span>View my projects</span><span>&rarr;</span>
    </button>
    <button type="button" class="mf-agent-opt" data-agent-nav="#experience" data-agent-msg="Loading Experience Timeline...">
      <span>Know about my experience</span><span>&rarr;</span>
    </button>
    <button type="button" class="mf-agent-opt" data-agent-nav="#contact" data-agent-msg="Opening Contact Channel...">
      <span>Contact me</span><span>&rarr;</span>
    </button>
    <div class="mf-agent-log" id="mfAgentLog">&gt; awaiting instruction</div>
  </div>
</div>

<!-- BACK TO TOP BUTTON -->
<button type="button" class="mf-back-top" id="mfBackToTop" aria-label="Back to top" title="Back to top">&uarr;</button>

<!-- PROJECT STORY MODAL -->
<div class="mf-modal-backdrop" id="mfStoryModal" role="dialog" aria-modal="true" aria-label="Project Story">
  <div class="mf-modal-card" style="padding:26px;">
    <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:12px;margin-bottom:14px;">
      <div>
        <div id="mfStoryCategory" class="mf-sec-eyebrow" style="margin-bottom:4px;"></div>
        <h3 id="mfStoryTitle" style="margin:0;font-family:'Playfair Display',Georgia,serif;font-size:1.6rem;"></h3>
      </div>
      <button type="button" class="mf-pill-btn" data-close-modal>Close</button>
    </div>
    <img id="mfStoryImg" src="" alt="" style="width:100%;max-height:300px;object-fit:cover;border-radius:14px;background:var(--surface-soft);margin-bottom:12px;">
    <div id="mfStoryGallery" style="display:flex;flex-wrap:wrap;gap:8px;margin-bottom:14px;"></div>
    <div style="display:grid;gap:12px;margin-bottom:16px;">
      <div style="padding:12px 14px;border-radius:12px;background:var(--surface-soft);border:1px solid var(--border);">
        <strong style="font-size:0.78rem;color:var(--accent);font-family:'Geist Mono',monospace;text-transform:uppercase;">Overview &amp; Problem Focus</strong>
        <p id="mfStoryOverview" style="margin:6px 0 0;color:var(--text);font-size:0.92rem;line-height:1.55;"></p>
      </div>
      <div style="padding:12px 14px;border-radius:12px;background:var(--surface-soft);border:1px solid var(--border);">
        <strong style="font-size:0.78rem;color:var(--accent);font-family:'Geist Mono',monospace;text-transform:uppercase;">Solution &amp; Implementation</strong>
        <p id="mfStoryDesc" style="margin:6px 0 0;color:var(--muted);font-size:0.92rem;line-height:1.6;"></p>
      </div>
    </div>
    <div id="mfStoryTechs" class="mf-spec-chips" style="margin-bottom:18px;"></div>
    <div style="display:flex;flex-wrap:wrap;gap:10px;">
      <a id="mfStoryLive" href="#" target="_blank" rel="noopener noreferrer" class="mf-btn mf-btn-primary">Open App &nearr;</a>
      <a id="mfStoryGit" href="#" target="_blank" rel="noopener noreferrer" class="mf-btn mf-btn-outline">View Source</a>
    </div>
  </div>
</div>

<script src="<?= e($jsHref) ?>" defer></script>
</body>
</html>
<?php
// Helper for multi-word title capitalization if needed later
