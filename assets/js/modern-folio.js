/* ==========================================================================
   Modern Reference Portfolio — Interactive Client Behaviors
   ========================================================================== */
(function () {
  'use strict';

  const root = document.documentElement;

  // 1. Live Clock at Top Right
  const clockEl = document.getElementById('mfLiveClockTime');
  function updateClock() {
    if (!clockEl) return;
    const now = new Date();
    const timeStr = now.toLocaleTimeString([], {
      hour: '2-digit',
      minute: '2-digit',
      second: '2-digit',
    });
    const dayStr = now.toLocaleDateString([], { weekday: 'short', month: 'short', day: 'numeric' });
    clockEl.textContent = `${timeStr} · ${dayStr}`;
  }
  updateClock();
  setInterval(updateClock, 1000);

  // 2. Day / Night Theme Switcher + Hanging Pull-Rope Cord
  const themeBtn = document.getElementById('mfThemeToggle');
  const ropeBtn = document.getElementById('mfRopeToggle');
  function applyTheme(mode) {
    const next = mode === 'dark' ? 'dark' : 'light';
    root.setAttribute('data-theme', next);
    try { localStorage.setItem('mf_theme', next); } catch (_) {}
    if (themeBtn) {
      themeBtn.setAttribute('aria-label', next === 'dark' ? 'Switch to Day Mode' : 'Switch to Night Mode');
      const lbl = themeBtn.querySelector('[data-theme-label]');
      const ico = themeBtn.querySelector('[data-theme-icon]');
      if (lbl) lbl.textContent = next === 'dark' ? 'Night' : 'Day';
      if (ico) ico.textContent = next === 'dark' ? '🌙' : '☀️';
    }
    if (ropeBtn) {
      const rIco = ropeBtn.querySelector('[data-rope-icon]');
      if (rIco) rIco.textContent = next === 'dark' ? '🌙' : '💡';
      ropeBtn.setAttribute('title', next === 'dark' ? 'Pull rope for Day (White) Mode' : 'Pull rope for Night Mode');
    }
  }
  applyTheme(root.getAttribute('data-theme') || 'dark');
  function toggleThemeMode() {
    const cur = root.getAttribute('data-theme') === 'dark' ? 'light' : 'dark';
    applyTheme(cur);
  }
  if (themeBtn) {
    themeBtn.addEventListener('click', toggleThemeMode);
  }
  if (ropeBtn) {
    ropeBtn.addEventListener('click', () => {
      ropeBtn.classList.remove('is-pulled');
      void ropeBtn.offsetWidth;
      ropeBtn.classList.add('is-pulled');
      toggleThemeMode();
    });
  }

  // 3. Accent Switcher (Violet, Blue, Green, Orange)
  const accentBtns = document.querySelectorAll('[data-set-accent]');
  function applyAccent(acc) {
    const valid = ['violet', 'blue', 'green', 'orange'].includes(acc) ? acc : 'violet';
    root.setAttribute('data-accent', valid);
    try { localStorage.setItem('mf_accent', valid); } catch (_) {}
    accentBtns.forEach((b) => {
      b.classList.toggle('is-active', b.getAttribute('data-set-accent') === valid);
    });
  }
  applyAccent(root.getAttribute('data-accent') || 'violet');
  accentBtns.forEach((btn) => {
    btn.addEventListener('click', () => applyAccent(btn.getAttribute('data-set-accent')));
  });

  // 4. Mobile Drawer
  const mobileToggle = document.getElementById('mfMobileToggle');
  const mobileDrawer = document.getElementById('mfMobileDrawer');
  if (mobileToggle && mobileDrawer) {
    mobileToggle.addEventListener('click', () => {
      mobileDrawer.classList.toggle('is-open');
    });
    mobileDrawer.querySelectorAll('a').forEach((a) => {
      a.addEventListener('click', () => mobileDrawer.classList.remove('is-open'));
    });
  }

  // 5. Spiral Notebook Role Flipper + Typing Animation in Hero
  const flipEl = document.getElementById('mfFlipRole');
  if (flipEl) {
    let roles = [];
    try { roles = JSON.parse(flipEl.getAttribute('data-roles') || '[]'); } catch (_) {}
    if (Array.isArray(roles) && roles.length > 1) {
      let rIdx = 0;
      setInterval(() => {
        flipEl.classList.add('is-flipping');
        setTimeout(() => {
          rIdx = (rIdx + 1) % roles.length;
          flipEl.textContent = String(roles[rIdx] || '');
          flipEl.classList.remove('is-flipping');
        }, 230);
      }, 2400);
    }
  }
  const typingEl = document.getElementById('mfTypingRole');
  if (typingEl) {
    let roles = [];
    try { roles = JSON.parse(typingEl.getAttribute('data-roles') || '[]'); } catch (_) {}
    if (Array.isArray(roles) && roles.length > 1) {
      let idx = 0, charIdx = roles[0].length, deleting = true;
      function tickTyping() {
        const word = String(roles[idx] || '');
        if (deleting) {
          charIdx--;
          typingEl.textContent = word.slice(0, charIdx);
          if (charIdx <= 0) {
            deleting = false;
            idx = (idx + 1) % roles.length;
            setTimeout(tickTyping, 280);
            return;
          }
          setTimeout(tickTyping, 42);
        } else {
          charIdx++;
          typingEl.textContent = word.slice(0, charIdx);
          if (charIdx >= word.length) {
            deleting = true;
            setTimeout(tickTyping, 1750);
            return;
          }
          setTimeout(tickTyping, 75);
        }
      }
      setTimeout(tickTyping, 1600);
    }
  }

  // 6. Interactive Terminal Widget (with Command History)
  const termDataEl = document.getElementById('mfTerminalData');
  const termBody = document.getElementById('mfTermBody');
  const termInput = document.getElementById('mfTermInput');
  let termData = {};
  if (termDataEl) {
    try { termData = JSON.parse(termDataEl.textContent || '{}'); } catch (_) {}
  }
  const cmdHistory = [];
  let histPos = -1;

  function appendTermLine(cmd, out) {
    if (!termBody) return;
    const wrap = document.createElement('div');
    wrap.className = 'mf-term-line';
    const cmdDiv = document.createElement('div');
    cmdDiv.className = 'mf-term-cmd';
    cmdDiv.textContent = '$ ' + cmd;
    const outDiv = document.createElement('div');
    outDiv.className = 'mf-term-out';
    outDiv.textContent = out;
    wrap.appendChild(cmdDiv);
    wrap.appendChild(outDiv);
    termBody.appendChild(wrap);
    termBody.scrollTop = termBody.scrollHeight;
  }
  function runTermCommand(rawCmd) {
    const cleanRaw = String(rawCmd || '').trim();
    const cmd = cleanRaw.toLowerCase();
    if (!cmd) return;
    cmdHistory.push(cleanRaw);
    histPos = cmdHistory.length;

    if (cmd === 'clear') {
      if (termBody) termBody.innerHTML = '';
      return;
    }
    if (cmd === 'theme') {
      const next = root.getAttribute('data-theme') === 'dark' ? 'light' : 'dark';
      applyTheme(next);
      appendTermLine(cleanRaw, `Switched theme to ${next === 'dark' ? 'Night Mode (#090810)' : 'Day Mode (#FFFFFF)'}.`);
      return;
    }
    if (cmd === 'help') {
      appendTermLine(cleanRaw, 'Commands: help, about, whoami, skills, experience, projects, education, certifications, contact, github, linkedin, resume, theme, clear');
      return;
    }
    const map = {
      whoami: termData.whoami || 'Portfolio Owner',
      about: termData.about || termData.whoami || 'Portfolio Owner',
      skills: termData.skills || 'No skills added yet.',
      exp: termData.exp || 'No experience entries yet.',
      experience: termData.exp || 'No experience entries yet.',
      edu: termData.edu || 'No education entries yet.',
      education: termData.edu || 'No education entries yet.',
      certifications: termData.certifications || 'No certifications added yet.',
      projects: termData.projects || 'No projects added yet.',
      contact: termData.contact || 'No public contact set.',
      github: termData.github || 'GitHub profile URL not configured.',
      linkedin: termData.linkedin || 'LinkedIn profile URL not configured.',
      resume: termData.resume || 'Use Interactive Resume button above.',
    };
    appendTermLine(cleanRaw, map[cmd] || `Command not found: "${cleanRaw}". Type "help" for available commands.`);
  }
  document.querySelectorAll('[data-term-cmd]').forEach((chip) => {
    chip.addEventListener('click', () => runTermCommand(chip.getAttribute('data-term-cmd')));
  });
  if (termInput) {
    termInput.addEventListener('keydown', (e) => {
      if (e.key === 'Enter') {
        e.preventDefault();
        runTermCommand(termInput.value);
        termInput.value = '';
      } else if (e.key === 'ArrowUp') {
        if (cmdHistory.length > 0 && histPos > 0) {
          e.preventDefault();
          histPos--;
          termInput.value = cmdHistory[histPos] || '';
        }
      } else if (e.key === 'ArrowDown') {
        if (histPos < cmdHistory.length - 1) {
          e.preventDefault();
          histPos++;
          termInput.value = cmdHistory[histPos] || '';
        } else {
          histPos = cmdHistory.length;
          termInput.value = '';
        }
      }
    });
  }

  // 7. Interactive Expandable Skills Technology Tree (Animation 09)
  const treePanel = document.getElementById('mfSkillsTree');
  const treeToggleAll = document.getElementById('mfTreeToggleAll');
  const treeInspector = document.getElementById('mfTreeInspector');
  if (treePanel) {
    treePanel.querySelectorAll('[data-tree-toggle]').forEach((btn) => {
      btn.addEventListener('click', () => {
        const branch = btn.closest('.mf-tree-branch');
        if (branch) branch.classList.toggle('is-expanded');
      });
    });
    treePanel.querySelectorAll('[data-tree-node]').forEach((nodeBtn) => {
      nodeBtn.addEventListener('click', () => {
        treePanel.querySelectorAll('[data-tree-node]').forEach((n) => n.classList.remove('is-selected'));
        nodeBtn.classList.add('is-selected');
        const name = nodeBtn.getAttribute('data-node-name') || '';
        const cat = nodeBtn.getAttribute('data-node-cat') || '';
        const prof = nodeBtn.getAttribute('data-node-prof') || '';
        if (treeInspector) {
          treeInspector.innerHTML =
            `<span><strong>${name}</strong> &mdash; verified in <em>${cat}</em> stack.</span>` +
            `<strong style="color:var(--accent);font-family:'Geist Mono',monospace;">${prof}% Proficiency</strong>`;
        }
      });
    });
    if (treeToggleAll) {
      treeToggleAll.addEventListener('click', () => {
        const branches = Array.from(treePanel.querySelectorAll('.mf-tree-branch'));
        const anyClosed = branches.some((b) => !b.classList.contains('is-expanded'));
        branches.forEach((b) => b.classList.toggle('is-expanded', anyClosed));
      });
    }
  }

  // 8. Skills Bento Grid + Detailed Filterable Drawer
  const skillDrawer = document.getElementById('mfSkillDrawer');
  const skillFilterBtns = document.querySelectorAll('[data-skill-filter]');
  const skillCards = document.querySelectorAll('[data-skill-cat]');
  const bentoCards = document.querySelectorAll('[data-bento-cat]');
  function filterSkillsByCat(cat) {
    skillFilterBtns.forEach((b) => b.classList.toggle('is-active', b.getAttribute('data-skill-filter') === cat));
    bentoCards.forEach((c) => c.classList.toggle('is-selected', c.getAttribute('data-bento-cat') === cat));
    skillCards.forEach((c) => {
      c.classList.toggle('is-hidden', cat !== 'all' && c.getAttribute('data-skill-cat') !== cat);
    });
  }
  skillFilterBtns.forEach((btn) => {
    btn.addEventListener('click', () => filterSkillsByCat(btn.getAttribute('data-skill-filter')));
  });
  bentoCards.forEach((card) => {
    card.addEventListener('click', () => {
      const cat = card.getAttribute('data-bento-cat') || 'all';
      filterSkillsByCat(cat);
      if (skillDrawer) {
        skillDrawer.hidden = false;
        skillDrawer.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
      }
    });
  });
  document.querySelectorAll('[data-open-skill-drawer]').forEach((btn) => {
    btn.addEventListener('click', () => {
      if (skillDrawer) {
        skillDrawer.hidden = !skillDrawer.hidden;
        if (!skillDrawer.hidden) {
          filterSkillsByCat('all');
          skillDrawer.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
        }
      }
    });
  });

  // 9. Projects Filter
  const projFilterBtns = document.querySelectorAll('[data-proj-filter]');
  const projTickets = document.querySelectorAll('[data-proj-cat]');
  projFilterBtns.forEach((btn) => {
    btn.addEventListener('click', () => {
      const cat = btn.getAttribute('data-proj-filter');
      projFilterBtns.forEach((b) => b.classList.toggle('is-active', b === btn));
      projTickets.forEach((t) => {
        t.classList.toggle('is-hidden', cat !== 'all' && t.getAttribute('data-proj-cat') !== cat);
      });
    });
  });

  // 10. QR Codes on Project Ticket Stubs are rendered directly as scannable ISO-18004 SVGs by the PHP backend.

  // 11. Modals Helper (Body Scroll Lock + Focus Restoration)
  let lastFocusedEl = null;
  function openModal(id) {
    const m = document.getElementById(id);
    if (m) {
      lastFocusedEl = document.activeElement;
      m.classList.add('is-open');
      document.body.style.overflow = 'hidden';
    }
  }
  function closeAllModals() {
    document.querySelectorAll('.mf-modal-backdrop.is-open, .mf-resume-overlay.is-open').forEach((m) => m.classList.remove('is-open'));
    document.body.style.overflow = '';
    if (lastFocusedEl && typeof lastFocusedEl.focus === 'function') {
      try { lastFocusedEl.focus(); } catch (_) {}
    }
  }
  document.querySelectorAll('.mf-modal-backdrop').forEach((m) => {
    m.addEventListener('click', (e) => {
      if (e.target === m) closeAllModals();
    });
  });
  document.querySelectorAll('[data-close-modal]').forEach((btn) => {
    btn.addEventListener('click', closeAllModals);
  });

  // Command Palette (Ctrl + K)
  const cmdSearch = document.getElementById('mfCmdSearch');
  const cmdItems = document.querySelectorAll('.mf-cmd-item');
  document.querySelectorAll('[data-open-cmd]').forEach((btn) => {
    btn.addEventListener('click', () => {
      openModal('mfCmdModal');
      if (cmdSearch) {
        cmdSearch.value = '';
        cmdItems.forEach((i) => i.classList.remove('is-hidden'));
        setTimeout(() => cmdSearch.focus(), 40);
      }
    });
  });
  if (cmdSearch) {
    cmdSearch.addEventListener('input', () => {
      const q = cmdSearch.value.trim().toLowerCase();
      cmdItems.forEach((item) => {
        item.classList.toggle('is-hidden', q !== '' && !item.textContent.toLowerCase().includes(q));
      });
    });
  }
  cmdItems.forEach((item) => {
    item.addEventListener('click', () => {
      const action = item.getAttribute('data-cmd-action');
      const target = item.getAttribute('data-cmd-target');
      closeAllModals();
      if (action === 'scroll' && target) {
        const el = document.querySelector(target);
        if (el) el.scrollIntoView({ behavior: 'smooth' });
      } else if (action === 'theme') {
        applyTheme(root.getAttribute('data-theme') === 'dark' ? 'light' : 'dark');
      } else if (action === 'accent' && target) {
        applyAccent(target);
      } else if (action === 'quick-contact') {
        openModal('mfQuickContactModal');
      } else if (action === 'open-resume') {
        openResumePresentation(0);
      } else if (action === 'open-terminal') {
        const termDock = document.getElementById('mfHeroTerminal');
        if (termDock) termDock.scrollIntoView({ behavior: 'smooth', block: 'center' });
        if (termInput) setTimeout(() => termInput.focus(), 220);
      } else if (action === 'link' && target) {
        window.location.href = target;
      }
    });
  });

  document.addEventListener('keydown', (e) => {
    if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') {
      e.preventDefault();
      openModal('mfCmdModal');
      if (cmdSearch) {
        cmdSearch.value = '';
        cmdItems.forEach((i) => i.classList.remove('is-hidden'));
        setTimeout(() => cmdSearch.focus(), 40);
      }
    } else if (e.key === 'Escape') {
      closeAllModals();
    }
  });

  // Quick Contact & Terminal Modal Triggers
  document.querySelectorAll('[data-open-quick-contact]').forEach((btn) => {
    btn.addEventListener('click', () => openModal('mfQuickContactModal'));
  });
  document.querySelectorAll('[data-open-terminal]').forEach((btn) => {
    btn.addEventListener('click', () => {
      const termDock = document.getElementById('mfHeroTerminal');
      if (termDock) termDock.scrollIntoView({ behavior: 'smooth', block: 'center' });
      if (termInput) setTimeout(() => termInput.focus(), 220);
    });
  });

  // Project Story Modal
  const storyTitle = document.getElementById('mfStoryTitle');
  const storyCat = document.getElementById('mfStoryCategory');
  const storyImg = document.getElementById('mfStoryImg');
  const storyGallery = document.getElementById('mfStoryGallery');
  const storyOverview = document.getElementById('mfStoryOverview');
  const storyDesc = document.getElementById('mfStoryDesc');
  const storyTechs = document.getElementById('mfStoryTechs');
  const storyLive = document.getElementById('mfStoryLive');
  const storyGit = document.getElementById('mfStoryGit');

  document.querySelectorAll('[data-open-story]').forEach((btn) => {
    btn.addEventListener('click', () => {
      let d = {};
      try { d = JSON.parse(btn.getAttribute('data-story-json') || '{}'); } catch (_) {}
      if (storyTitle) storyTitle.textContent = d.title || '';
      if (storyCat) storyCat.textContent = d.category || '';
      if (storyOverview) storyOverview.textContent = d.overview || d.description || '';
      if (storyDesc) storyDesc.textContent = d.description || d.overview || '';
      if (storyImg) storyImg.src = d.thumbnail || '';

      if (storyGallery) {
        storyGallery.innerHTML = '';
        const imgs = Array.isArray(d.gallery) ? d.gallery : [];
        if (imgs.length > 1) {
          imgs.forEach((src) => {
            const im = document.createElement('img');
            im.src = src;
            im.alt = '';
            im.style.cssText = 'width:68px;height:50px;object-fit:cover;border-radius:8px;cursor:pointer;border:1px solid var(--border-strong);';
            im.addEventListener('click', () => { if (storyImg) storyImg.src = src; });
            storyGallery.appendChild(im);
          });
        }
      }

      if (storyTechs) {
        storyTechs.innerHTML = '';
        (d.techs || []).forEach((t) => {
          const sp = document.createElement('span');
          sp.className = 'mf-spec-chip';
          sp.textContent = t;
          storyTechs.appendChild(sp);
        });
      }

      if (storyLive) {
        if (d.live_url && d.live_url !== '#') {
          storyLive.href = d.live_url;
          storyLive.style.display = 'inline-flex';
        } else {
          storyLive.style.display = 'none';
        }
      }
      if (storyGit) {
        if (d.github_url && d.github_url !== '#') {
          storyGit.href = d.github_url;
          storyGit.style.display = 'inline-flex';
        } else {
          storyGit.style.display = 'none';
        }
      }
      openModal('mfStoryModal');
    });
  });

  // 12. Copy Email Button
  const copyBtn = document.getElementById('mfCopyEmailBtn');
  if (copyBtn) {
    copyBtn.addEventListener('click', () => {
      const email = copyBtn.getAttribute('data-email') || '';
      if (!email) return;
      navigator.clipboard.writeText(email).then(() => {
        const prev = copyBtn.textContent;
        copyBtn.textContent = 'Copied!';
        setTimeout(() => { copyBtn.textContent = prev; }, 1600);
      }).catch(() => {});
    });
  }

  // 13. Contact Forms (Inline + Quick Popup) via ajax_contact.php
  document.querySelectorAll('[data-ajax-contact]').forEach((form) => {
    form.addEventListener('submit', async (e) => {
      e.preventDefault();
      const statusEl = form.querySelector('[data-contact-status]');
      const submitBtn = form.querySelector('button[type="submit"]');
      if (submitBtn) submitBtn.disabled = true;
      if (statusEl) {
        statusEl.textContent = 'Sending message...';
        statusEl.style.color = 'var(--muted)';
      }
      try {
        const res = await fetch(form.getAttribute('action') || 'ajax_contact.php', {
          method: 'POST',
          body: new FormData(form),
        });
        const data = await res.json();
        if (data.ok) {
          form.reset();
          if (statusEl) {
            statusEl.textContent = data.message || 'Message sent successfully!';
            statusEl.style.color = '#10b981';
          }
        } else {
          if (statusEl) {
            statusEl.textContent = data.error || 'Could not send message.';
            statusEl.style.color = '#ef4444';
          }
        }
      } catch (_) {
        if (statusEl) {
          statusEl.textContent = 'Network error. Please try again.';
          statusEl.style.color = '#ef4444';
        }
      } finally {
        if (submitBtn) submitBtn.disabled = false;
      }
    });
  });

  // 14. Expandable Experience Details (Animation 12)
  document.querySelectorAll('[data-exp-expand]').forEach((btn) => {
    btn.addEventListener('click', () => {
      const id = btn.getAttribute('data-exp-expand');
      const box = id ? document.getElementById(id) : null;
      if (!box) return;
      const open = box.classList.toggle('is-open');
      btn.textContent = open ? 'Hide Details −' : 'View Details +';
    });
  });

  // 15. Full-Screen Horizontal Interactive Resume (Animation 13 — 7 Slides)
  const resumeOverlay = document.getElementById('mfResumeModal');
  const resumeTrack = document.getElementById('mfResumeTrack');
  const resumeViewport = document.getElementById('mfResumeViewport');
  const resumeCounter = document.getElementById('mfResumeCounter');
  const resumeProgress = document.getElementById('mfResumeProgress');
  const resumePrev = document.getElementById('mfResumePrev');
  const resumeNext = document.getElementById('mfResumeNext');
  const resumeClose = document.getElementById('mfResumeClose');
  const resumePills = document.querySelectorAll('[data-res-goto]');
  const totalSlides = 7;
  let resumeIdx = 0;

  function goToResumeSlide(i) {
    resumeIdx = Math.max(0, Math.min(totalSlides - 1, i));
    if (resumeTrack) resumeTrack.style.transform = `translate3d(-${resumeIdx * 100}%, 0, 0)`;
    if (resumeCounter) resumeCounter.textContent = `${String(resumeIdx + 1).padStart(2, '0')} / 0${totalSlides}`;
    if (resumeProgress) resumeProgress.style.width = `${((resumeIdx + 1) / totalSlides) * 100}%`;
    resumePills.forEach((p, idx) => p.classList.toggle('is-active', idx === resumeIdx));
    if (resumePrev) resumePrev.disabled = resumeIdx === 0;
    if (resumeNext) resumeNext.disabled = resumeIdx === totalSlides - 1;
  }

  function openResumePresentation(startSlide = 0) {
    if (!resumeOverlay) return;
    goToResumeSlide(startSlide);
    lastFocusedEl = document.activeElement;
    resumeOverlay.classList.add('is-open');
    document.body.style.overflow = 'hidden';
  }

  document.querySelectorAll('[data-open-resume]').forEach((btn) => {
    btn.addEventListener('click', () => openResumePresentation(0));
  });
  resumePills.forEach((pill) => {
    pill.addEventListener('click', () => goToResumeSlide(Number(pill.getAttribute('data-res-goto') || 0)));
  });
  if (resumePrev) resumePrev.addEventListener('click', () => goToResumeSlide(resumeIdx - 1));
  if (resumeNext) resumeNext.addEventListener('click', () => goToResumeSlide(resumeIdx + 1));
  if (resumeClose) resumeClose.addEventListener('click', closeAllModals);

  document.addEventListener('keydown', (e) => {
    if (!resumeOverlay || !resumeOverlay.classList.contains('is-open')) return;
    if (e.key === 'ArrowRight') goToResumeSlide(resumeIdx + 1);
    else if (e.key === 'ArrowLeft') goToResumeSlide(resumeIdx - 1);
  });

  if (resumeViewport) {
    let touchStartX = 0;
    resumeViewport.addEventListener('touchstart', (e) => {
      if (e.touches && e.touches[0]) touchStartX = e.touches[0].clientX;
    }, { passive: true });
    resumeViewport.addEventListener('touchend', (e) => {
      if (!e.changedTouches || !e.changedTouches[0]) return;
      const dx = e.changedTouches[0].clientX - touchStartX;
      if (Math.abs(dx) > 48) {
        goToResumeSlide(dx < 0 ? resumeIdx + 1 : resumeIdx - 1);
      }
    }, { passive: true });
  }

  // 16. Scroll Progress Bar, Active Nav Scroll-Spy & Back-to-Top Button
  const scrollBar = document.getElementById('mfScrollProgress');
  const backTopBtn = document.getElementById('mfBackToTop');
  const headerNavLinks = document.querySelectorAll('.mf-nav a[href^="#"]');
  const spySections = Array.from(headerNavLinks)
    .map((a) => document.querySelector(a.getAttribute('href')))
    .filter(Boolean);

  function onScrollUpdate() {
    const docH = document.documentElement.scrollHeight - window.innerHeight;
    const pct = docH > 0 ? Math.min(100, Math.max(0, (window.scrollY / docH) * 100)) : 0;
    if (scrollBar) scrollBar.style.width = pct.toFixed(2) + '%';
    if (backTopBtn) backTopBtn.classList.toggle('is-visible', window.scrollY > 420);

    const pos = window.scrollY + 140;
    let activeId = spySections[0] ? spySections[0].id : '';
    for (const sec of spySections) {
      if (sec.offsetTop <= pos) activeId = sec.id;
    }
    headerNavLinks.forEach((a) => {
      a.classList.toggle('is-active', a.getAttribute('href') === '#' + activeId);
    });
  }
  window.addEventListener('scroll', onScrollUpdate, { passive: true });
  onScrollUpdate();
  if (backTopBtn) {
    backTopBtn.addEventListener('click', () => window.scrollTo({ top: 0, behavior: 'smooth' }));
  }

  // 17. Staggered Scroll Reveal (Intersection Observer — Anim 05)
  const revealEls = document.querySelectorAll('.mf-reveal');
  if ('IntersectionObserver' in window && revealEls.length > 0) {
    const obs = new IntersectionObserver((entries) => {
      entries.forEach((entry) => {
        if (entry.isIntersecting) {
          entry.target.classList.add('is-visible');
          obs.unobserve(entry.target);
        }
      });
    }, { threshold: 0.08, rootMargin: '0px 0px -30px 0px' });
    revealEls.forEach((el) => obs.observe(el));
  } else {
    revealEls.forEach((el) => el.classList.add('is-visible'));
  }

  // 18. Desktop-Only Fine-Pointer Effects (Spotlight, Magnetic Buttons, 3D Tilts)
  const isFinePointer = window.matchMedia && window.matchMedia('(pointer: fine)').matches;
  const prefersReducedMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  if (isFinePointer && !prefersReducedMotion) {
    // Global Spotlight (Anim 03)
    const spotlight = document.getElementById('mfSpotlight');
    if (spotlight) {
      let sx = -999, sy = -999, tx = -999, ty = -999, rafId = 0;
      const tickSpotlight = () => {
        sx += (tx - sx) * 0.14;
        sy += (ty - sy) * 0.14;
        spotlight.style.transform = `translate3d(${sx - 280}px, ${sy - 280}px, 0)`;
        if (Math.abs(tx - sx) > 0.4 || Math.abs(ty - sy) > 0.4) {
          rafId = requestAnimationFrame(tickSpotlight);
        } else {
          rafId = 0;
        }
      };
      document.addEventListener('mousemove', (e) => {
        tx = e.clientX;
        ty = e.clientY;
        spotlight.classList.add('is-active');
        if (!rafId) rafId = requestAnimationFrame(tickSpotlight);
      }, { passive: true });
      document.addEventListener('mouseleave', () => spotlight.classList.remove('is-active'));
    }

    // Hero Profile 3D Tilt (Anim 04)
    const blobStage = document.querySelector('.mf-hero-blob-stage');
    const heroCutout = blobStage ? blobStage.querySelector('.mf-hero-cutout') : null;
    if (blobStage && heroCutout) {
      blobStage.addEventListener('mousemove', (e) => {
        const r = blobStage.getBoundingClientRect();
        const nx = (e.clientX - r.left) / r.width - 0.5;
        const ny = (e.clientY - r.top) / r.height - 0.5;
        blobStage.classList.add('is-tilting');
        heroCutout.style.transform = `rotateX(${(-ny * 8).toFixed(2)}deg) rotateY(${(nx * 8).toFixed(2)}deg) translateY(-4px)`;
      });
      blobStage.addEventListener('mouseleave', () => {
        blobStage.classList.remove('is-tilting');
        heroCutout.style.transform = '';
      });
    }

    // Magnetic Buttons (Anim 07)
    document.querySelectorAll('[data-magnetic]').forEach((btn) => {
      btn.addEventListener('mousemove', (e) => {
        const r = btn.getBoundingClientRect();
        const dx = (e.clientX - (r.left + r.width / 2)) * 0.16;
        const dy = (e.clientY - (r.top + r.height / 2)) * 0.22;
        btn.style.transform = `translate3d(${dx.toFixed(1)}px, ${dy.toFixed(1)}px, 0)`;
      });
      btn.addEventListener('mouseleave', () => {
        btn.style.transform = '';
      });
    });

    // Subtle 3D Tilt on Project Tickets (Anim 10)
    document.querySelectorAll('[data-tilt-card]').forEach((card) => {
      card.addEventListener('mousemove', (e) => {
        const r = card.getBoundingClientRect();
        const nx = (e.clientX - r.left) / r.width - 0.5;
        const ny = (e.clientY - r.top) / r.height - 0.5;
        card.style.transform = `perspective(1000px) rotateX(${(-ny * 3.5).toFixed(2)}deg) rotateY(${(nx * 3.5).toFixed(2)}deg) translateY(-3px)`;
      });
      card.addEventListener('mouseleave', () => {
        card.style.transform = '';
      });
    });

    // 6. Subtle Cursor Parallax on Background Micro-Nodes
    const bgTags = document.querySelectorAll('[data-bg-tag]');
    if (bgTags.length > 0) {
      document.addEventListener('mousemove', (e) => {
        const nx = (e.clientX / window.innerWidth) - 0.5;
        const ny = (e.clientY / window.innerHeight) - 0.5;
        bgTags.forEach((tag, idx) => {
          const factor = (idx % 2 === 0 ? 1 : -1) * 7;
          tag.style.transform = `translate3d(${(nx * factor).toFixed(1)}px, ${(ny * factor).toFixed(1)}px, 0)`;
        });
      }, { passive: true });
    }
  }

  // 19. AI-Agent Micro-Interactions (Hero Status, Skills Workflow, Project Hover Trace, Floating Nav)
  const agentStateEl = document.getElementById('mfAgentState');
  if (agentStateEl && !prefersReducedMotion) {
    const states = ['ONLINE', 'THINKING', 'READY'];
    let sIdx = 0;
    setInterval(() => {
      sIdx = (sIdx + 1) % states.length;
      const st = states[sIdx];
      agentStateEl.textContent = st;
      agentStateEl.setAttribute('data-state', st);
    }, 3200);
  }

  // Skills Hover Workflow Pipeline
  const wfBar = document.getElementById('mfSkillWorkflow');
  const wfLabel = document.getElementById('mfWfLabel');
  const wfChain = document.getElementById('mfWfChain');
  function setWorkflowChain(catName) {
    if (!wfChain || !wfLabel) return;
    const key = String(catName || '').toLowerCase();
    let steps = ['Input', 'Process', 'Model', 'Output'];
    if (key.includes('gen') || key.includes('agent') || key.includes('ai')) {
      steps = ['Python', 'LLM', 'RAG', 'AI Agent'];
    } else if (key.includes('machine') || key.includes('ml')) {
      steps = ['Dataset', 'Features', 'Model', 'Predict'];
    } else if (key.includes('data') || key.includes('sql')) {
      steps = ['Raw Data', 'Pandas', 'SQL', 'Insights'];
    } else if (key.includes('prog') || key.includes('lang')) {
      steps = ['Python', 'PHP', 'JavaScript', 'Runtime'];
    } else if (key.includes('tool') || key.includes('frame') || key.includes('web')) {
      steps = ['Code', 'API', 'Build', 'Deploy'];
    }
    wfLabel.textContent = `workflow.trace — ${catName}`;
    wfChain.innerHTML = steps
      .map((s) => `<span class="mf-wf-node">${s}</span>`)
      .join('<span class="mf-wf-edge"></span>');
    if (wfBar) wfBar.classList.add('is-active');
  }
  document.querySelectorAll('.mf-bento-card[data-bento-cat], .mf-tree-branch[data-tree-branch]').forEach((el) => {
    const cat = el.getAttribute('data-bento-cat') || el.getAttribute('data-tree-branch') || 'AI Stack';
    el.addEventListener('mouseenter', () => setWorkflowChain(cat));
    el.addEventListener('focusin', () => setWorkflowChain(cat));
  });

  // Project Hover Terminal Typing Trace
  document.querySelectorAll('.mf-ticket[data-agent-trace]').forEach((card) => {
    const msg = card.getAttribute('data-agent-trace') || '';
    const outEl = card.querySelector('[data-agent-trace-out]');
    if (!outEl || !msg) return;
    let timer = 0;
    const startTrace = () => {
      clearInterval(timer);
      if (prefersReducedMotion) {
        outEl.textContent = msg;
        return;
      }
      let i = 0;
      outEl.textContent = '';
      timer = setInterval(() => {
        i += 2;
        outEl.textContent = msg.slice(0, i);
        if (i >= msg.length) clearInterval(timer);
      }, 22);
    };
    const resetTrace = () => {
      clearInterval(timer);
      outEl.textContent = 'agent standby — hover to trace';
    };
    card.addEventListener('mouseenter', startTrace);
    card.addEventListener('focusin', startTrace);
    card.addEventListener('mouseleave', resetTrace);
  });

  // Minimal Floating AI Assistant Panel (Bottom-Left)
  const agentFab = document.getElementById('mfAgentFab');
  const agentPanel = document.getElementById('mfAgentPanel');
  const agentClose = document.getElementById('mfAgentPanelClose');
  const agentLog = document.getElementById('mfAgentLog');
  if (agentFab && agentPanel) {
    agentFab.addEventListener('click', () => {
      const open = agentPanel.classList.toggle('is-open');
      agentFab.setAttribute('aria-expanded', open ? 'true' : 'false');
    });
  }
  if (agentClose && agentPanel && agentFab) {
    agentClose.addEventListener('click', () => {
      agentPanel.classList.remove('is-open');
      agentFab.setAttribute('aria-expanded', 'false');
    });
  }
  document.querySelectorAll('[data-agent-nav]').forEach((btn) => {
    btn.addEventListener('click', () => {
      const sel = btn.getAttribute('data-agent-nav');
      const msg = btn.getAttribute('data-agent-msg') || 'Navigating...';
      if (agentLog) agentLog.textContent = '> ' + msg;
      const target = sel ? document.querySelector(sel) : null;
      if (target) target.scrollIntoView({ behavior: 'smooth' });
      if (agentPanel && agentFab) {
        setTimeout(() => {
          agentPanel.classList.remove('is-open');
          agentFab.setAttribute('aria-expanded', 'false');
        }, 420);
      }
    });
  });

  // Occasional Ambient Background Label Refresh
  const bgTagTxts = document.querySelectorAll('[data-tag-txt]');
  if (bgTagTxts.length >= 4 && !prefersReducedMotion) {
    const tagCycles = [
      ['planner.agent', 'memory.sync'],
      ['retriever.rag', 'context.ok'],
      ['mcp.router', 'tool.ready'],
      ['trace.ok', 'stream.idle'],
    ];
    let step = 0;
    setInterval(() => {
      step++;
      bgTagTxts.forEach((el, i) => {
        const pair = tagCycles[i % tagCycles.length];
        el.textContent = pair[step % pair.length];
      });
    }, 5200);
  }
})();
