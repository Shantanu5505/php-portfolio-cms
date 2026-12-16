<?php
/**
 * Admin: Skills CRUD & Drag-and-Drop Reordering
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/media_processor.php';
$currentAdmin = require_admin_auth(false);
$pdo = getDB();
$uid = (int)$currentAdmin['id'];

$editId = isset($_GET['edit']) ? (int)$_GET['edit'] : 0;
$editSkill = null;
if ($editId > 0) {
    $st = $pdo->prepare('SELECT * FROM skills WHERE id = ? AND user_id = ?');
    $st->execute([$editId, $uid]);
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
        if ($action === 'bulk_add') {
        $rawBulk = trim((string)($_POST['bulk_skills_input'] ?? ''));
        $bulkMode = (string)($_POST['bulk_mode'] ?? 'smart');
        if (!in_array($bulkMode, ['smart', 'proficiency_tier'], true)) {
            $bulkMode = 'smart';
        }
        $defaultProf = max(1, min(100, (int)($_POST['bulk_default_proficiency'] ?? 80)));
        $skipDuplicates = !empty($_POST['bulk_skip_duplicates']);

        $items = parse_bulk_skills_with_proficiency($rawBulk, $defaultProf, $bulkMode);
        if (empty($items)) {
            set_flash('error', 'Please enter at least one skill (for example: Python 95, React 85, MySQL 80).');
            header('Location: ' . app_url('admin/skills.php'));
            exit;
        }

        ensure_multiuser_schema($pdo);
        $portfolioId = (int)(get_portfolio_by_user($pdo, $uid)['id'] ?? ($currentAdmin['portfolio_id'] ?? 1));

        $existingMap = [];
        $stEx = $pdo->prepare('SELECT LOWER(name) FROM skills WHERE user_id = ?');
        $stEx->execute([$uid]);
        foreach ($stEx->fetchAll(PDO::FETCH_COLUMN) as $exName) {
            $existingMap[(string)$exName] = true;
        }

        $stOrd = $pdo->prepare('SELECT COALESCE(MAX(sort_order), 0) FROM skills WHERE user_id = ?');
        $stOrd->execute([$uid]);
        $order = (int)$stOrd->fetchColumn();

        $ins = $pdo->prepare(
            'INSERT INTO skills (user_id, portfolio_id, name, category, icon_path, proficiency, sort_order, is_active) VALUES (?, ?, ?, ?, "", ?, ?, 1)'
        );

        $addedCount = 0;
        $skippedCount = 0;
        $catsUsed = [];
        foreach ($items as $it) {
            $k = strtolower($it['name']);
            if ($skipDuplicates && isset($existingMap[$k])) {
                $skippedCount++;
                continue;
            }
            $order++;
            $ins->execute([
                $uid,
                $portfolioId,
                $it['name'],
                $it['category'],
                $it['proficiency'],
                $order,
            ]);
            $existingMap[$k] = true;
            $catsUsed[$it['category']] = true;
            $addedCount++;
        }

        if ($addedCount > 0) {
            log_activity($pdo, $currentAdmin['id'], 'Bulk Create', 'Skills', "Auto-categorized {$addedCount} skills across " . count($catsUsed) . ' categories');
            $msg = "Added {$addedCount} skill(s) automatically divided across " . count($catsUsed) . ' category group(s) (existing skills preserved).';
            if ($skippedCount > 0) {
                $msg .= " Skipped {$skippedCount} duplicate(s).";
            }
            set_flash('success', $msg);
        } else {
            set_flash('warning', "All {$skippedCount} entered skill(s) already exist in your portfolio.");
        }
        header('Location: ' . app_url('admin/skills.php'));
        exit;
    }

    $id = (int)($_POST['id'] ?? 0);
        $st = $pdo->prepare('SELECT name, icon_path FROM skills WHERE id = ? AND user_id = ?');
        $st->execute([$id, $uid]);
        if ($row = $st->fetch()) {
            delete_uploaded_file($row['icon_path']);
            $pdo->prepare('DELETE FROM skills WHERE id = ? AND user_id = ?')->execute([$id, $uid]);
            log_activity($pdo, $currentAdmin['id'], 'Delete', 'Skills', 'Deleted skill: ' . $row['name']);
            set_flash('success', 'Skill deleted.');
        }
        header('Location: ' . app_url('admin/skills.php'));
        exit;
    }

    if ($action === 'bulk_add') {
        $rawBulk = trim((string)($_POST['bulk_skills_input'] ?? ''));
        $bulkMode = (string)($_POST['bulk_mode'] ?? 'smart');
        if (!in_array($bulkMode, ['smart', 'proficiency_tier'], true)) {
            $bulkMode = 'smart';
        }
        $defaultProf = max(1, min(100, (int)($_POST['bulk_default_proficiency'] ?? 80)));
        $skipDuplicates = !empty($_POST['bulk_skip_duplicates']);

        $items = parse_bulk_skills_with_proficiency($rawBulk, $defaultProf, $bulkMode);
        if (empty($items)) {
            set_flash('error', 'Please enter at least one skill (for example: Python 95, React 85, MySQL 80).');
            header('Location: ' . app_url('admin/skills.php'));
            exit;
        }

        ensure_multiuser_schema($pdo);
        $portfolioId = (int)(get_portfolio_by_user($pdo, $uid)['id'] ?? ($currentAdmin['portfolio_id'] ?? 1));

        $existingMap = [];
        $stEx = $pdo->prepare('SELECT LOWER(name) FROM skills WHERE user_id = ?');
        $stEx->execute([$uid]);
        foreach ($stEx->fetchAll(PDO::FETCH_COLUMN) as $exName) {
            $existingMap[(string)$exName] = true;
        }

        $stOrd = $pdo->prepare('SELECT COALESCE(MAX(sort_order), 0) FROM skills WHERE user_id = ?');
        $stOrd->execute([$uid]);
        $order = (int)$stOrd->fetchColumn();

        $ins = $pdo->prepare(
            'INSERT INTO skills (user_id, portfolio_id, name, category, icon_path, proficiency, sort_order, is_active) VALUES (?, ?, ?, ?, "", ?, ?, 1)'
        );

        $addedCount = 0;
        $skippedCount = 0;
        $catsUsed = [];
        foreach ($items as $it) {
            $k = strtolower($it['name']);
            if ($skipDuplicates && isset($existingMap[$k])) {
                $skippedCount++;
                continue;
            }
            $order++;
            $ins->execute([
                $uid,
                $portfolioId,
                $it['name'],
                $it['category'],
                $it['proficiency'],
                $order,
            ]);
            $existingMap[$k] = true;
            $catsUsed[$it['category']] = true;
            $addedCount++;
        }

        if ($addedCount > 0) {
            log_activity($pdo, $currentAdmin['id'], 'Bulk Create', 'Skills', "Auto-categorized {$addedCount} skills across " . count($catsUsed) . ' categories');
            $msg = "Added {$addedCount} skill(s) automatically divided across " . count($catsUsed) . ' category group(s) (existing skills preserved).';
            if ($skippedCount > 0) {
                $msg .= " Skipped {$skippedCount} duplicate(s).";
            }
            set_flash('success', $msg);
        } else {
            set_flash('warning', "All {$skippedCount} entered skill(s) already exist in your portfolio.");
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
        $st = $pdo->prepare('SELECT icon_path FROM skills WHERE id = ? AND user_id = ?');
        $st->execute([$id, $uid]);
        $iconPath = (string)($st->fetchColumn() ?: '');
    }

    if (!empty($_POST['remove_icon'])) {
        delete_uploaded_file($iconPath);
        $iconPath = '';
    }

    $processedIcon = trim((string)($_POST['skill_icon_processed'] ?? ''));
    if ($processedIcon !== '' && is_valid_uploaded_asset_path($processedIcon, 'skills', (int)($currentAdmin['portfolio_id'] ?? 0))) {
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
            'UPDATE skills SET name = ?, category = ?, icon_path = ?, proficiency = ?, is_active = ? WHERE id = ? AND user_id = ?'
        );
        $st->execute([$name, $category, $iconPath, $proficiency, $isActive, $id, $uid]);
        log_activity($pdo, $currentAdmin['id'], 'Update', 'Skills', 'Updated skill: ' . $name);
        set_flash('success', 'Skill updated successfully.');
    } else {
        ensure_multiuser_schema($pdo);
        $portfolioId = (int)(get_portfolio_by_user($pdo, $uid)['id'] ?? ($currentAdmin['portfolio_id'] ?? 1));
        $stOrd = $pdo->prepare('SELECT COALESCE(MAX(sort_order), 0) + 1 FROM skills WHERE user_id = ?');
        $stOrd->execute([$uid]);
        $nextOrder = (int)$stOrd->fetchColumn();
        $st = $pdo->prepare(
            'INSERT INTO skills (user_id, portfolio_id, name, category, icon_path, proficiency, sort_order, is_active) VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $st->execute([$uid, $portfolioId, $name, $category, $iconPath, $proficiency, $nextOrder, $isActive]);
        log_activity($pdo, $currentAdmin['id'], 'Create', 'Skills', 'Added skill: ' . $name);
        set_flash('success', 'New skill added.');
    }

    header('Location: ' . app_url('admin/skills.php'));
    exit;
}

$skills = get_skills($pdo, false, $uid);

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
          <input type="text" name="category" list="skillCategoryList" class="form-control" placeholder="e.g. Generative AI, Python, Backend" value="<?= e($editSkill['category'] ?? 'Technical') ?>">
          <datalist id="skillCategoryList">
            <option value="Programming Languages">
            <option value="AI & Machine Learning">
            <option value="Generative AI & Agentic AI">
            <option value="Data Science & Libraries">
            <option value="Frameworks & Development Tools">
            <option value="Frontend">
            <option value="Backend">
            <option value="Databases">
            <option value="Cloud">
          </datalist>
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

<div class="panel-card" style="margin-top:20px;">
  <div class="panel-header">
    <h2>Bulk Auto-Categorize Skills by Proficiency (Keep Existing)</h2>
    <span class="badge badge-purple">New Function · Appends Only</span>
  </div>
  <p class="form-hint" style="margin-bottom:14px;">
    Enter all your skills along with their proficiency percentages in one place. They will be automatically divided into categories and added alongside your existing skills (never replacing your old skills).
  </p>
  <form method="POST">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="bulk_add">
    <div class="form-group">
      <label>All Skills + Proficiencies</label>
      <textarea name="bulk_skills_input" id="bulkSkillsInput" class="form-control" rows="4" placeholder="Python 95, LangChain 90%, PyTorch - 88, React: 84, MySQL 80, Docker (76%)" required></textarea>
    </div>
    <div class="grid-3">
      <div class="form-group">
        <label>Auto-Division Mode</label>
        <select name="bulk_mode" id="bulkModeSelect" class="form-control">
          <option value="smart">Auto-Divide by Domain Category + Sort by Proficiency</option>
          <option value="proficiency_tier">Divide Purely by Proficiency Level (Expert / Advanced / Intermediate)</option>
        </select>
      </div>
      <div class="form-group">
        <label>Default Proficiency % (if omitted)</label>
        <input type="number" name="bulk_default_proficiency" id="bulkDefaultProf" class="form-control" min="1" max="100" value="80">
      </div>
      <div class="form-group" style="display:flex;align-items:flex-end;padding-bottom:8px;">
        <label class="checkbox-row">
          <input type="checkbox" name="bulk_skip_duplicates" value="1" checked>
          Skip duplicate names
        </label>
      </div>
    </div>
    <div id="bulkSkillsPreview" style="display:none;flex-wrap:wrap;gap:8px;margin-bottom:14px;padding:12px;border-radius:10px;border:1px solid var(--admin-border);background:var(--admin-surface-soft);"></div>
    <button type="submit" class="btn btn-primary">Auto-Categorize &amp; Append Skills &rarr;</button>
  </form>
</div>

<?php require_once __DIR__ . '/includes/layout_end.php'; ?>
<script>
(function () {
  var inp = document.getElementById('bulkSkillsInput');
  var modeEl = document.getElementById('bulkModeSelect');
  var defEl = document.getElementById('bulkDefaultProf');
  var box = document.getElementById('bulkSkillsPreview');
  if (!inp || !box) return;

  var exactMap = {
    'python': 'Programming Languages', 'javascript': 'Programming Languages', 'typescript': 'Programming Languages', 'php': 'Programming Languages', 'java': 'Programming Languages', 'c++': 'Programming Languages', 'c#': 'Programming Languages', 'c': 'Programming Languages', 'go': 'Programming Languages', 'rust': 'Programming Languages', 'sql': 'Programming Languages',
    'openai': 'Generative AI & Agentic AI', 'llm': 'Generative AI & Agentic AI', 'llms': 'Generative AI & Agentic AI', 'rag': 'Generative AI & Agentic AI', 'langchain': 'Generative AI & Agentic AI', 'langgraph': 'Generative AI & Agentic AI', 'mcp': 'Generative AI & Agentic AI', 'crewai': 'Generative AI & Agentic AI', 'gemini': 'Generative AI & Agentic AI', 'claude': 'Generative AI & Agentic AI',
    'pytorch': 'AI & Machine Learning', 'tensorflow': 'AI & Machine Learning', 'scikit-learn': 'AI & Machine Learning', 'sklearn': 'AI & Machine Learning', 'opencv': 'AI & Machine Learning', 'machine learning': 'AI & Machine Learning', 'deep learning': 'AI & Machine Learning', 'nlp': 'AI & Machine Learning',
    'pandas': 'Data Science & Libraries', 'numpy': 'Data Science & Libraries', 'matplotlib': 'Data Science & Libraries', 'power bi': 'Data Science & Libraries', 'tableau': 'Data Science & Libraries',
    'react': 'Frontend', 'next.js': 'Frontend', 'html': 'Frontend', 'html5': 'Frontend', 'css': 'Frontend', 'css3': 'Frontend', 'tailwind css': 'Frontend', 'bootstrap': 'Frontend', 'vue': 'Frontend',
    'node.js': 'Backend', 'fastapi': 'Backend', 'flask': 'Backend', 'django': 'Backend', 'laravel': 'Backend', 'express': 'Backend',
    'mysql': 'Databases', 'postgresql': 'Databases', 'mongodb': 'Databases', 'redis': 'Databases', 'supabase': 'Databases', 'firebase': 'Databases',
    'docker': 'Cloud & DevOps', 'aws': 'Cloud & DevOps', 'azure': 'Cloud & DevOps', 'gcp': 'Cloud & DevOps', 'git': 'Cloud & DevOps', 'github': 'Cloud & DevOps', 'linux': 'Cloud & DevOps', 'kubernetes': 'Cloud & DevOps',
    'figma': 'Design & Prototyping', 'ui/ux': 'Design & Prototyping', 'canva': 'Design & Prototyping'
  };

  function classify(name, prof, mode) {
    if (mode === 'proficiency_tier') {
      if (prof >= 90) return 'Expert (90-100%)';
      if (prof >= 75) return 'Advanced (75-89%)';
      if (prof >= 50) return 'Intermediate (50-74%)';
      return 'Foundational (<50%)';
    }
    var k = name.toLowerCase().trim();
    if (exactMap[k]) return exactMap[k];
    if (prof >= 90) return 'Core Mastery (90-100%)';
    if (prof >= 75) return 'Proficient Stack (75-89%)';
    return 'Working Knowledge (<75%)';
  }

  function renderPreview() {
    var raw = inp.value.trim();
    if (!raw) { box.style.display = 'none'; box.innerHTML = ''; return; }
    var mode = modeEl ? modeEl.value : 'smart';
    var defP = Math.max(1, Math.min(100, parseInt((defEl && defEl.value) || '80', 10) || 80));
    var items = [];
    raw.split(/\r?\n/).forEach(function (line) {
      line.split(/[,;|•]+/).forEach(function (tok) {
        tok = tok.trim();
        if (!tok) return;
        var name = tok, prof = defP, m;
        if ((m = tok.match(/^(.+?)\s*(?:[:=\-–—|]|\()\s*(\d{1,3})\s*%?\s*\)?$/))) { name = m[1].trim(); prof = parseInt(m[2], 10); }
        else if ((m = tok.match(/^(.+?)\s+(\d{1,3})\s*%?$/))) { name = m[1].trim(); prof = parseInt(m[2], 10); }
        prof = Math.max(1, Math.min(100, isNaN(prof) ? defP : prof));
        if (name) items.push({ name: name, prof: prof, cat: classify(name, prof, mode) });
      });
    });
    if (!items.length) { box.style.display = 'none'; return; }
    box.style.display = 'flex';
    box.innerHTML = '';
    items.sort(function (a, b) { return b.prof - a.prof; }).forEach(function (it) {
      var pill = document.createElement('span');
      pill.className = 'badge badge-purple';
      pill.textContent = it.name + ' (' + it.prof + '%) → ' + it.cat;
      box.appendChild(pill);
    });
  }

  inp.addEventListener('input', renderPreview);
  if (modeEl) modeEl.addEventListener('change', renderPreview);
  if (defEl) defEl.addEventListener('input', renderPreview);
})();
</script>
