<?php
/**
 * Admin: Upload Resume & Auto-Extract Portfolio Data
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/resume_parser.php';

$currentAdmin = require_admin_auth(false);
$pdo = getDB();
$uid = (int)$currentAdmin['id'];

$parsed = null;
$uploadedResumePath = '';
$rawExtractedText = '';
$extractMethod = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) {
        set_flash('error', 'Invalid CSRF token.');
        header('Location: ' . app_url('admin/resume_import.php'));
        exit;
    }

    $step = (string)($_POST['step'] ?? 'extract');

    if ($step === 'extract') {
        try {
            $pastedText = trim((string)($_POST['pasted_resume_text'] ?? ''));
            $browserText = trim((string)($_POST['browser_extracted_text'] ?? ''));

            if (!empty($_FILES['resume_file']['name'])) {
                $up = handle_file_upload($_FILES['resume_file'], 'resume', 'resume', 10485760);
                if (!$up['ok']) {
                    set_flash('error', 'Resume upload failed: ' . ($up['error'] ?? 'Unknown error'));
                    header('Location: ' . app_url('admin/resume_import.php'));
                    exit;
                }
                $uploadedResumePath = $up['path'];
                $fullPath = ROOT_PATH . '/' . $uploadedResumePath;
                $ext = $up['ext'] ?? 'pdf';

                $res = extract_resume_text($fullPath, $ext);
                $phpText = $res['ok'] ? (string)$res['text'] : '';

                // On shared hosting (no pdftotext CLI), prefer Y-ordered PDF.js text when richer
                if ($ext === 'pdf' && $browserText !== '' && (trim($phpText) === '' || substr_count($browserText, "\n") > substr_count($phpText, "\n") || ($res['method'] ?? '') !== 'pdftotext')) {
                    $rawExtractedText = normalize_resume_text($browserText);
                    $extractMethod = 'pdfjs+php';
                } elseif ($res['ok'] && trim($phpText) !== '') {
                    $rawExtractedText = $phpText;
                    $extractMethod = (string)($res['method'] ?? $ext);
                } else {
                    set_flash('error', $res['error'] ?? 'Could not extract text from resume.');
                    header('Location: ' . app_url('admin/resume_import.php'));
                    exit;
                }
                $parsed = parse_resume_text($rawExtractedText);
            } elseif ($pastedText !== '') {
                $rawExtractedText = normalize_resume_text($pastedText);
                $extractMethod = 'pasted-text';
                $parsed = parse_resume_text($rawExtractedText);
            } else {
                set_flash('error', 'Please upload a PDF/DOCX/TXT resume or paste your resume text.');
                header('Location: ' . app_url('admin/resume_import.php'));
                exit;
            }
        } catch (\Throwable $e) {
            set_flash('error', 'Could not extract resume text: ' . $e->getMessage());
            header('Location: ' . app_url('admin/resume_import.php'));
            exit;
        }
    } elseif ($step === 'apply') {
        $replaceExisting = !empty($_POST['replace_existing']);
        $attachResume = !empty($_POST['attach_resume']);
        $resumePath = trim((string)($_POST['uploaded_resume_path'] ?? ''));

        ensure_multiuser_schema($pdo);
        $portfolioRow = get_portfolio_by_user($pdo, $uid);
        $portfolioId = (int)($portfolioRow['id'] ?? ($currentAdmin['portfolio_id'] ?? 1));

        $pdo->beginTransaction();
        try {
            // 1. Hero Section
            if (!empty($_POST['apply_hero'])) {
                $hero = get_hero($pdo, $uid);
                $name = trim((string)($_POST['name'] ?? ($hero['name'] ?? 'Your Name')));
                $title = trim((string)($_POST['title'] ?? ''));
                $rolesRaw = trim((string)($_POST['typing_roles'] ?? ''));
                $rolesArr = array_values(array_filter(array_map('trim', preg_split('/[\r\n,]+/', $rolesRaw) ?: [])));
                if (empty($rolesArr)) {
                    $rolesArr = [$title !== '' ? $title : 'Software Developer'];
                }
                $summary = trim((string)($_POST['summary'] ?? ($hero['intro_text'] ?? '')));

                $newResumePath = $hero['resume_path'] ?? '';
                $validUploadedResume = $resumePath !== ''
                    && is_valid_uploaded_asset_path($resumePath, 'resume', (int)($currentAdmin['portfolio_id'] ?? 0));
                if ($attachResume && $validUploadedResume) {
                    $newResumePath = $resumePath;
                }

                // Derive current company from first experience if posted
                $expJson = json_decode((string)($_POST['experience_json'] ?? '[]'), true);
                $firstExp = is_array($expJson) && !empty($expJson[0]) ? $expJson[0] : null;
                $currentRolePrefix = $hero['current_role_prefix'] ?? 'Currently, I\'m a';
                $currentCompany = $hero['current_company'] ?? '';
                if ($firstExp && !empty($firstExp['role'])) {
                    $currentRolePrefix = 'Currently, I\'m a ' . $firstExp['role'] . ' at';
                    $currentCompany = $firstExp['company_name'] ?: ($hero['current_company'] ?? '');
                }

                $pdo->prepare(
                    'UPDATE hero SET name = ?, typing_roles = ?, current_role_prefix = ?, current_company = ?, intro_text = ?, resume_path = ? WHERE id = ? AND user_id = ?'
                )->execute([
                    $name,
                    json_encode($rolesArr, JSON_UNESCAPED_UNICODE),
                    $currentRolePrefix,
                    $currentCompany,
                    $summary,
                    $newResumePath,
                    (int)$hero['id'],
                    $uid,
                ]);
                if ($name !== '') {
                    $pdo->prepare('UPDATE portfolios SET owner_name = ? WHERE user_id = ?')->execute([$name, $uid]);
                }
            }

            // 2. About Section
            if (!empty($_POST['apply_about'])) {
                $about = get_about($pdo, $uid);
                $summary = trim((string)($_POST['summary'] ?? ''));
                $achievements = trim((string)($_POST['achievements'] ?? ''));
                $eduJson = json_decode((string)($_POST['education_json'] ?? '[]'), true);
                $eduSummary = $about['education_summary'] ?? '';
                if (is_array($eduJson) && !empty($eduJson[0])) {
                    $e0 = $eduJson[0];
                    $eduSummary = trim($e0['degree'] . (!empty($e0['branch']) ? ' in ' . $e0['branch'] : '') . ' — ' . $e0['institution']);
                }

                $newBioNodes = [];
                if ($summary !== '') {
                    $newBioNodes[] = ['title' => 'About Overview', 'tag' => trim((string)($_POST['title'] ?? 'Developer')), 'items' => [$summary]];
                }
                if ($eduSummary !== '') {
                    $newBioNodes[] = ['title' => 'Academic Track', 'tag' => (string)($eduJson[0]['academic_year'] ?? ''), 'items' => [$eduSummary]];
                }
                if ($achievements !== '') {
                    $newBioNodes[] = ['title' => 'Highlights & Focus', 'tag' => 'Milestones', 'items' => array_values(array_filter(array_map('trim', preg_split('/\r?\n/', $achievements) ?: [])))];
                }
                $pdo->prepare(
                    'UPDATE about SET description = ?, education_summary = ?, achievements = ?, bio_nodes = ? WHERE id = ? AND user_id = ?'
                )->execute([
                    $summary !== '' ? $summary : ($about['description'] ?? ''),
                    $eduSummary,
                    $achievements !== '' ? $achievements : ($about['achievements'] ?? ''),
                    !empty($newBioNodes) ? json_encode($newBioNodes, JSON_UNESCAPED_UNICODE) : null,
                    (int)$about['id'],
                    $uid,
                ]);
            }

            // 3. Contact / Site Settings
            if (!empty($_POST['apply_contact'])) {
                $settings = get_site_settings($pdo, $uid);
                $email = trim((string)($_POST['email'] ?? ''));
                $phone = trim((string)($_POST['phone'] ?? ''));
                $location = trim((string)($_POST['location'] ?? ''));
                $name = trim((string)($_POST['name'] ?? 'Portfolio'));

                $pdo->prepare(
                    'UPDATE site_settings SET site_title = ?, contact_email = ?, contact_phone = ?, contact_location = ?, footer_copyright = ? WHERE id = ? AND user_id = ?'
                )->execute([
                    $name . ' — Portfolio',
                    $email !== '' ? $email : ($settings['contact_email'] ?? ''),
                    $phone,
                    $location,
                    '© ' . date('Y') . ' ' . $name . '. All rights reserved.',
                    (int)$settings['id'],
                    $uid,
                ]);
            }

            // 4. Skills
            if (!empty($_POST['apply_skills'])) {
                $skillsArr = json_decode((string)($_POST['skills_json'] ?? '[]'), true);
                if (is_array($skillsArr) && !empty($skillsArr)) {
                    if ($replaceExisting) {
                        $pdo->prepare('DELETE FROM skills WHERE user_id = ?')->execute([$uid]);
                    }
                    $stOrd = $pdo->prepare('SELECT COALESCE(MAX(sort_order), 0) FROM skills WHERE user_id = ?');
                    $stOrd->execute([$uid]);
                    $order = (int)$stOrd->fetchColumn();
                    $ins = $pdo->prepare('INSERT INTO skills (user_id, portfolio_id, name, category, icon_path, proficiency, sort_order, is_active) VALUES (?, ?, ?, ?, "", ?, ?, 1)');
                    foreach ($skillsArr as $sk) {
                        $sName = trim((string)($sk['name'] ?? ''));
                        if ($sName === '') {
                            continue;
                        }
                        $order++;
                        $ins->execute([
                            $uid,
                            $portfolioId,
                            mb_substr($sName, 0, 95),
                            mb_substr((string)($sk['category'] ?? 'Technical'), 0, 75),
                            max(1, min(100, (int)($sk['proficiency'] ?? 85))),
                            $order,
                        ]);
                    }
                }
            }

            // 5. Experience
            if (!empty($_POST['apply_experience'])) {
                $expArr = json_decode((string)($_POST['experience_json'] ?? '[]'), true);
                if (is_array($expArr) && !empty($expArr)) {
                    if ($replaceExisting) {
                        $pdo->prepare('DELETE FROM experience WHERE user_id = ?')->execute([$uid]);
                    }
                    $stOrd = $pdo->prepare('SELECT COALESCE(MAX(sort_order), 0) FROM experience WHERE user_id = ?');
                    $stOrd->execute([$uid]);
                    $order = (int)$stOrd->fetchColumn();
                    $cardCycle = ['assets/cards/card-1.png', 'assets/cards/card-2.png', 'assets/cards/card-3.png', 'assets/cards/card-4.png'];
                    $ins = $pdo->prepare('INSERT INTO experience (user_id, portfolio_id, title, company_name, role, duration, description, logo_path, learn_more_url, sort_order, is_active) VALUES (?, ?, ?, ?, ?, ?, ?, ?, "", ?, 1)');
                    foreach ($expArr as $idx => $ex) {
                        $eTitle = trim((string)($ex['title'] ?? ''));
                        if ($eTitle === '') {
                            continue;
                        }
                        $order++;
                        $ins->execute([
                            $uid,
                            $portfolioId,
                            $eTitle,
                            (string)($ex['company_name'] ?? ''),
                            (string)($ex['role'] ?? ''),
                            (string)($ex['duration'] ?? ''),
                            (string)($ex['description'] ?? ''),
                            $cardCycle[$idx % 4],
                            $order,
                        ]);
                    }
                }
            }

            // 6. Projects
            if (!empty($_POST['apply_projects'])) {
                $projArr = json_decode((string)($_POST['projects_json'] ?? '[]'), true);
                if (is_array($projArr) && !empty($projArr)) {
                    if ($replaceExisting) {
                        $pdo->prepare('DELETE FROM projects WHERE user_id = ?')->execute([$uid]);
                    }
                    $stOrd = $pdo->prepare('SELECT COALESCE(MAX(sort_order), 0) FROM projects WHERE user_id = ?');
                    $stOrd->execute([$uid]);
                    $order = (int)$stOrd->fetchColumn();
                    $thumbCycle = ['assets/projects/project-1.png', 'assets/projects/project-2.png'];
                    $ins = $pdo->prepare('INSERT INTO projects (user_id, portfolio_id, title, category, overview, description, thumbnail, technologies, github_url, live_url, is_featured, sort_order, is_active) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1, ?, 1)');
                    foreach ($projArr as $idx => $pr) {
                        $pTitle = trim((string)($pr['title'] ?? ''));
                        if ($pTitle === '') {
                            continue;
                        }
                        $order++;
                        $ins->execute([
                            $uid,
                            $portfolioId,
                            $pTitle,
                            (string)($pr['category'] ?? 'Featured Project'),
                            (string)($pr['overview'] ?? ''),
                            (string)($pr['description'] ?? ''),
                            $thumbCycle[$idx % 2],
                            (string)($pr['technologies'] ?? ''),
                            sanitize_url($pr['github_url'] ?? ''),
                            sanitize_url($pr['live_url'] ?? ''),
                            $order,
                        ]);
                    }
                }
            }

            // 7. Education
            if (!empty($_POST['apply_education'])) {
                $eduArr = json_decode((string)($_POST['education_json'] ?? '[]'), true);
                if (is_array($eduArr) && !empty($eduArr)) {
                    if ($replaceExisting) {
                        $pdo->prepare('DELETE FROM education WHERE user_id = ?')->execute([$uid]);
                    }
                    $stOrd = $pdo->prepare('SELECT COALESCE(MAX(sort_order), 0) FROM education WHERE user_id = ?');
                    $stOrd->execute([$uid]);
                    $order = (int)$stOrd->fetchColumn();
                    $ins = $pdo->prepare('INSERT INTO education (user_id, portfolio_id, institution, university, degree, branch, academic_year, grade, description, sort_order, is_active) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1)');
                    foreach ($eduArr as $ed) {
                        $deg = trim((string)($ed['degree'] ?? ''));
                        $inst = trim((string)($ed['institution'] ?? ''));
                        if ($deg === '' && $inst === '') {
                            continue;
                        }
                        $order++;
                        $ins->execute([
                            $uid,
                            $portfolioId,
                            $inst ?: 'University / College',
                            (string)($ed['university'] ?? ''),
                            $deg ?: 'Degree',
                            (string)($ed['branch'] ?? ''),
                            (string)($ed['academic_year'] ?? ''),
                            (string)($ed['grade'] ?? ''),
                            (string)($ed['description'] ?? ''),
                            $order,
                        ]);
                    }
                }
            }

            // 8. Certifications
            if (!empty($_POST['apply_certifications'])) {
                $certArr = json_decode((string)($_POST['certifications_json'] ?? '[]'), true);
                if (is_array($certArr) && !empty($certArr)) {
                    if ($replaceExisting) {
                        $pdo->prepare('DELETE FROM certifications WHERE user_id = ?')->execute([$uid]);
                    }
                    $stOrd = $pdo->prepare('SELECT COALESCE(MAX(sort_order), 0) FROM certifications WHERE user_id = ?');
                    $stOrd->execute([$uid]);
                    $order = (int)$stOrd->fetchColumn();
                    $ins = $pdo->prepare('INSERT INTO certifications (user_id, portfolio_id, name, issuing_org, issue_date, credential_url, file_path, file_type, sort_order, is_active) VALUES (?, ?, ?, ?, ?, ?, "", "url", ?, 1)');
                    foreach ($certArr as $ct) {
                        $cName = trim((string)($ct['name'] ?? ''));
                        if ($cName === '') {
                            continue;
                        }
                        $order++;
                        $ins->execute([
                            $uid,
                            $portfolioId,
                            $cName,
                            (string)($ct['issuing_org'] ?? ''),
                            (string)($ct['issue_date'] ?? ''),
                            sanitize_url($ct['credential_url'] ?? ''),
                            $order,
                        ]);
                    }
                }
            }

            // 9. Social Links
            if (!empty($_POST['apply_social'])) {
                $socArr = json_decode((string)($_POST['social_json'] ?? '[]'), true);
                if (is_array($socArr) && !empty($socArr)) {
                    if ($replaceExisting) {
                        $pdo->prepare('DELETE FROM social_links WHERE user_id = ?')->execute([$uid]);
                    }
                    $stOrd = $pdo->prepare('SELECT COALESCE(MAX(sort_order), 0) FROM social_links WHERE user_id = ?');
                    $stOrd->execute([$uid]);
                    $order = (int)$stOrd->fetchColumn();
                    $ins = $pdo->prepare('INSERT INTO social_links (user_id, portfolio_id, platform, url, icon_path, icon_key, sort_order, is_active) VALUES (?, ?, ?, ?, "", ?, ?, 1)');
                    foreach ($socArr as $sc) {
                        $u = sanitize_url($sc['url'] ?? '');
                        if ($u === '') {
                            continue;
                        }
                        $order++;
                        $ins->execute([
                            $uid,
                            $portfolioId,
                            (string)($sc['platform'] ?? 'Website'),
                            $u,
                            (string)($sc['icon_key'] ?? 'globe'),
                            $order,
                        ]);
                    }
                }
            }

            log_activity($pdo, $currentAdmin['id'], 'Resume Import', 'Resume', 'Auto-extracted and applied resume data to portfolio');
            if ($pdo->inTransaction()) {
                $pdo->commit();
            }
            set_flash('success', 'Resume data extracted and applied to your live portfolio!');
            header('Location: ' . app_url('admin/dashboard.php'));
            exit;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            set_flash('error', 'Failed to apply extracted data: ' . $e->getMessage());
            header('Location: ' . app_url('admin/resume_import.php'));
            exit;
        }
    }
}

$pageTitle = 'Import from Resume';
$activeNav = 'resume_import';
require_once __DIR__ . '/includes/layout_start.php';
?>

<div class="panel-card">
  <div class="panel-header">
    <h2>Upload Resume &amp; Auto-Extract Portfolio Data</h2>
    <span class="badge badge-purple">PDF · DOCX · TXT</span>
  </div>
  <p class="form-hint" style="margin-bottom:16px;">
    Upload your resume (PDF, DOCX, or TXT) or paste resume text below. The CMS automatically extracts your name, role, summary, skills, work experience, projects, education, certifications, email, phone, and social links so you can review and apply them in one click.
  </p>

  <form method="POST" enctype="multipart/form-data" id="resumeExtractForm">
    <?= csrf_field() ?>
    <input type="hidden" name="step" value="extract">
    <input type="hidden" name="browser_extracted_text" id="browserExtractedText" value="">

    <div class="grid-2">
      <div class="form-group">
        <label>Upload Resume File (Drag &amp; Drop)</label>
        <div class="dropzone" data-dropzone>
          <input type="file" name="resume_file" id="resumeFileInput" accept=".pdf,.docx,.txt,application/pdf,application/vnd.openxmlformats-officedocument.wordprocessingml.document,text/plain">
          <div class="dropzone-label"><strong>Drag &amp; drop PDF / DOCX / TXT</strong> or click to browse (max 10 MB)</div>
        </div>
        <div class="preview-strip" data-preview></div>
        <p id="pdfClientStatus" class="form-hint" style="margin-top:6px;display:none;"></p>
      </div>

      <div class="form-group">
        <label>Or Paste Resume Text Directly</label>
        <textarea name="pasted_resume_text" class="form-control" rows="5" placeholder="Paste your resume content here if your PDF is image-based..."><?= e($rawExtractedText) ?></textarea>
      </div>
    </div>

    <button type="submit" class="btn btn-primary">Extract Data from Resume &rarr;</button>
  </form>
</div>

<?php if ($parsed !== null): ?>
<form method="POST">
  <?= csrf_field() ?>
  <input type="hidden" name="step" value="apply">
  <input type="hidden" name="uploaded_resume_path" value="<?= e($uploadedResumePath) ?>">
  <input type="hidden" name="skills_json" value="<?= e(json_encode($parsed['skills'], JSON_UNESCAPED_UNICODE)) ?>">
  <input type="hidden" name="experience_json" value="<?= e(json_encode($parsed['experience'], JSON_UNESCAPED_UNICODE)) ?>">
  <input type="hidden" name="projects_json" value="<?= e(json_encode($parsed['projects'], JSON_UNESCAPED_UNICODE)) ?>">
  <input type="hidden" name="education_json" value="<?= e(json_encode($parsed['education'], JSON_UNESCAPED_UNICODE)) ?>">
  <input type="hidden" name="certifications_json" value="<?= e(json_encode($parsed['certifications'], JSON_UNESCAPED_UNICODE)) ?>">
  <input type="hidden" name="social_json" value="<?= e(json_encode($parsed['social_links'], JSON_UNESCAPED_UNICODE)) ?>">

  <div class="panel-card">
    <div class="panel-header">
      <h2>Review Extracted Resume Data</h2>
      <span class="badge badge-green">Parsed via <?= e($extractMethod) ?></span>
    </div>

    <div style="display:flex; flex-wrap:wrap; gap:20px; margin-bottom:20px; padding:12px 16px; background:var(--admin-surface-soft); border-radius:10px; border:1px solid var(--admin-border);">
      <label class="checkbox-row">
        <input type="checkbox" name="replace_existing" value="1">
        Replace existing items (unchecked adds cleanly without wiping current portfolio items)
      </label>
      <?php if ($uploadedResumePath !== ''): ?>
        <label class="checkbox-row">
          <input type="checkbox" name="attach_resume" value="1" checked>
          Attach uploaded file to "Download Resume" button on portfolio
        </label>
      <?php endif; ?>
    </div>

    <div class="grid-2">
      <div class="form-group">
        <label>Detected Name</label>
        <input type="text" name="name" class="form-control" value="<?= e($parsed['name']) ?>" required>
      </div>
      <div class="form-group">
        <label>Detected Title / Role</label>
        <input type="text" name="title" class="form-control" value="<?= e($parsed['title']) ?>">
      </div>
    </div>

    <div class="grid-3">
      <div class="form-group">
        <label>Email</label>
        <input type="email" name="email" class="form-control" value="<?= e($parsed['email']) ?>">
      </div>
      <div class="form-group">
        <label>Phone</label>
        <input type="text" name="phone" class="form-control" value="<?= e($parsed['phone']) ?>">
      </div>
      <div class="form-group">
        <label>Location</label>
        <input type="text" name="location" class="form-control" value="<?= e($parsed['location']) ?>">
      </div>
    </div>

    <div class="form-group">
      <label>Typing Animation Roles</label>
      <input type="text" name="typing_roles" class="form-control" value="<?= e(implode(', ', $parsed['typing_roles'])) ?>">
    </div>

    <div class="form-group">
      <label>Summary / About Introduction</label>
      <textarea name="summary" class="form-control" rows="3"><?= e($parsed['summary']) ?></textarea>
    </div>

    <div class="form-group">
      <label>Achievements (Optional)</label>
      <textarea name="achievements" class="form-control" rows="2"><?= e($parsed['achievements']) ?></textarea>
    </div>

    <div class="grid-3" style="margin-bottom:18px;">
      <div class="panel-card" style="margin:0; padding:16px;">
        <label class="checkbox-row" style="margin-bottom:8px;">
          <input type="checkbox" name="apply_hero" value="1" checked>
          <strong>Apply Hero &amp; Resume</strong>
        </label>
        <label class="checkbox-row" style="margin-bottom:8px;">
          <input type="checkbox" name="apply_about" value="1" checked>
          <strong>Apply About Bio</strong>
        </label>
        <label class="checkbox-row">
          <input type="checkbox" name="apply_contact" value="1" checked>
          <strong>Apply Contact &amp; Site Title</strong>
        </label>
      </div>

      <div class="panel-card" style="margin:0; padding:16px;">
        <label class="checkbox-row" style="margin-bottom:8px;">
          <input type="checkbox" name="apply_skills" value="1" <?= !empty($parsed['skills']) ? 'checked' : '' ?>>
          <strong>Skills (<?= count($parsed['skills']) ?> found)</strong>
        </label>
        <p class="form-hint"><?= e(implode(', ', array_slice(array_column($parsed['skills'], 'name'), 0, 8))) ?></p>

        <label class="checkbox-row" style="margin-top:10px; margin-bottom:6px;">
          <input type="checkbox" name="apply_experience" value="1" <?= !empty($parsed['experience']) ? 'checked' : '' ?>>
          <strong>Experience (<?= count($parsed['experience']) ?> found)</strong>
        </label>
        <p class="form-hint"><?= e(implode(' · ', array_column($parsed['experience'], 'title'))) ?></p>
      </div>

      <div class="panel-card" style="margin:0; padding:16px;">
        <label class="checkbox-row" style="margin-bottom:8px;">
          <input type="checkbox" name="apply_projects" value="1" <?= !empty($parsed['projects']) ? 'checked' : '' ?>>
          <strong>Projects (<?= count($parsed['projects']) ?> found)</strong>
        </label>
        <p class="form-hint"><?= e(implode(' · ', array_column($parsed['projects'], 'title'))) ?></p>

        <label class="checkbox-row" style="margin-top:10px; margin-bottom:6px;">
          <input type="checkbox" name="apply_education" value="1" <?= !empty($parsed['education']) ? 'checked' : '' ?>>
          <strong>Education (<?= count($parsed['education']) ?>)</strong>
        </label>
        <label class="checkbox-row" style="margin-bottom:6px;">
          <input type="checkbox" name="apply_certifications" value="1" <?= !empty($parsed['certifications']) ? 'checked' : '' ?>>
          <strong>Certifications (<?= count($parsed['certifications']) ?>)</strong>
        </label>
        <label class="checkbox-row">
          <input type="checkbox" name="apply_social" value="1" <?= !empty($parsed['social_links']) ? 'checked' : '' ?>>
          <strong>Social Links (<?= count($parsed['social_links']) ?>)</strong>
        </label>
      </div>
    </div>

    <button type="submit" class="btn btn-primary" style="padding:12px 24px;">
      Apply Extracted Data to Live Portfolio &rarr;
    </button>
  </div>
</form>
<?php endif; ?>

<?php require_once __DIR__ . '/includes/layout_end.php'; ?>
<script>
(function () {
  var fileInput = document.getElementById('resumeFileInput');
  var hiddenBox = document.getElementById('browserExtractedText');
  var statusEl = document.getElementById('pdfClientStatus');
  if (!fileInput || !hiddenBox) return;

  function loadPdfJs() {
    if (window.pdfjsLib) return Promise.resolve(window.pdfjsLib);
    return new Promise(function (resolve, reject) {
      var s = document.createElement('script');
      s.src = 'https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.min.js';
      s.onload = function () {
        if (window.pdfjsLib) {
          window.pdfjsLib.GlobalWorkerOptions.workerSrc = 'https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.worker.min.js';
          resolve(window.pdfjsLib);
        } else {
          reject(new Error('pdfjs missing'));
        }
      };
      s.onerror = reject;
      document.head.appendChild(s);
    });
  }

  async function extractPdfLinesInBrowser(file) {
    var lib = await loadPdfJs();
    var buf = await file.arrayBuffer();
    var pdf = await lib.getDocument({ data: buf }).promise;
    var pagesOut = [];
    for (var p = 1; p <= pdf.numPages; p++) {
      var page = await pdf.getPage(p);
      var tc = await page.getTextContent();
      var rows = [];
      var rowMap = new Map();
      tc.items.forEach(function (it) {
        var str = (it.str || '').trim();
        if (!str) return;
        var y = Math.round((it.transform[5] || 0) / 4) * 4;
        var x = it.transform[4] || 0;
        if (!rowMap.has(y)) rowMap.set(y, []);
        rowMap.get(y).push({ x: x, str: str });
      });
      Array.from(rowMap.keys()).sort(function (a, b) { return b - a; }).forEach(function (yKey) {
        var parts = rowMap.get(yKey).sort(function (a, b) { return a.x - b.x; }).map(function (it) { return it.str; });
        rows.push(parts.join(' '));
      });
      pagesOut.push(rows.join('\n'));
    }
    return pagesOut.join('\n\n');
  }

  async function handlePdfFile(f) {
    hiddenBox.value = '';
    if (!f || !/\.pdf$/i.test(f.name)) {
      if (statusEl) statusEl.style.display = 'none';
      return;
    }
    if (statusEl) {
      statusEl.style.display = 'block';
      statusEl.textContent = 'Reading multi-line PDF layout...';
    }
    try {
      var txt = await extractPdfLinesInBrowser(f);
      if (txt && txt.trim()) {
        hiddenBox.value = txt.trim();
        if (statusEl) statusEl.textContent = 'Ready: multi-line layout extracted cleanly from PDF (' + txt.split(/\r?\n/).length + ' lines). Click Extract Data!';
      } else if (statusEl) {
        statusEl.style.display = 'none';
      }
    } catch (_) {
      if (statusEl) statusEl.style.display = 'none';
    }
  }

  fileInput.addEventListener('change', function () {
    handlePdfFile(fileInput.files && fileInput.files[0]);
  });
  var dz = fileInput.closest('[data-dropzone]');
  if (dz) {
    dz.addEventListener('drop', function (e) {
      if (e.dataTransfer && e.dataTransfer.files && e.dataTransfer.files[0]) {
        handlePdfFile(e.dataTransfer.files[0]);
      }
    });
  }
})();
</script>
