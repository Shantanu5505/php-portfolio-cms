/**
 * Frontend Portfolio Interactions
 * - Hero Typing Animation (matching original React Banner.tsx timings)
 * - Project Details & Multi-Image Gallery Modal
 * - AJAX Contact Form Submission
 */

document.addEventListener('DOMContentLoaded', () => {
  initTypingEffect();
  initProjectModal();
  initContactForm();
});

function initTypingEffect() {
  const el = document.getElementById('typingText');
  if (!el) return;

  let texts = ['Software Developer', 'Full-Stack Engineer', 'UI/UX Designer'];
  try {
    const parsed = JSON.parse(el.getAttribute('data-roles') || '[]');
    if (Array.isArray(parsed) && parsed.length > 0) {
      texts = parsed;
    }
  } catch (_) {}

  let currentTextIndex = 0;
  let displayedText = '';
  let isDeleting = false;
  let typingSpeed = 100;

  function tick() {
    const currentText = texts[currentTextIndex] || '';
    if (!isDeleting) {
      if (displayedText.length < currentText.length) {
        displayedText = currentText.slice(0, displayedText.length + 1);
        el.textContent = displayedText;
        setTimeout(tick, typingSpeed);
      } else {
        setTimeout(() => {
          isDeleting = true;
          typingSpeed = 50;
          tick();
        }, 2000);
      }
    } else {
      if (displayedText.length > 0) {
        displayedText = currentText.slice(0, displayedText.length - 1);
        el.textContent = displayedText;
        setTimeout(tick, typingSpeed);
      } else {
        isDeleting = false;
        typingSpeed = 100;
        currentTextIndex = (currentTextIndex + 1) % texts.length;
        setTimeout(tick, typingSpeed);
      }
    }
  }

  tick();
}

function initProjectModal() {
  const modal = document.getElementById('projectModal');
  if (!modal) return;

  const titleEl = document.getElementById('pmTitle');
  const catEl = document.getElementById('pmCategory');
  const descEl = document.getElementById('pmDesc');
  const techEl = document.getElementById('pmTech');
  const linksEl = document.getElementById('pmLinks');
  const galleryEl = document.getElementById('pmGallery');
  const closeBtn = document.getElementById('pmClose');

  document.querySelectorAll('[data-project-trigger]').forEach((trigger) => {
    trigger.addEventListener('click', () => {
      const card = trigger.closest('[data-project-json]');
      if (!card) return;
      try {
        const data = JSON.parse(card.getAttribute('data-project-json'));
        catEl.textContent = data.category || 'Featured Project';
        titleEl.textContent = data.title || '';
        descEl.textContent = data.description || '';

        techEl.innerHTML = '';
        if (data.technologies) {
          data.technologies.split(',').map((s) => s.trim()).filter(Boolean).forEach((t) => {
            const span = document.createElement('span');
            span.className = 'tech-tag';
            span.textContent = t;
            techEl.appendChild(span);
          });
        }

        linksEl.innerHTML = '';
        if (data.live_url) {
          const a = document.createElement('a');
          a.href = data.live_url;
          a.target = '_blank';
          a.rel = 'noopener noreferrer';
          a.className = 'btn-purple-glow';
          a.textContent = 'Live Demo / Preview';
          linksEl.appendChild(a);
        }
        if (data.github_url) {
          const a = document.createElement('a');
          a.href = data.github_url;
          a.target = '_blank';
          a.rel = 'noopener noreferrer';
          a.className = 'btn-purple-outline';
          a.textContent = 'GitHub Repository';
          linksEl.appendChild(a);
        }

        galleryEl.innerHTML = '';
        const imgs = [];
        if (data.thumbnail_url) imgs.push({ url: data.thumbnail_url, caption: data.title });
        if (Array.isArray(data.gallery)) {
          data.gallery.forEach((g) => {
            if (g.url && g.url !== data.thumbnail_url) {
              imgs.push(g);
            }
          });
        }
        imgs.forEach((im) => {
          const img = document.createElement('img');
          img.src = im.url;
          img.alt = im.caption || data.title || 'Project screenshot';
          galleryEl.appendChild(img);
        });

        modal.classList.add('open');
      } catch (_) {}
    });
  });

  if (closeBtn) {
    closeBtn.addEventListener('click', () => modal.classList.remove('open'));
  }
  modal.addEventListener('click', (e) => {
    if (e.target === modal) modal.classList.remove('open');
  });
}

function initContactForm() {
  const form = document.getElementById('portfolioContactForm');
  const statusEl = document.getElementById('contactFormStatus');
  if (!form || !statusEl) return;

  form.addEventListener('submit', async (e) => {
    e.preventDefault();
    const submitBtn = form.querySelector('button[type="submit"]');
    if (submitBtn) submitBtn.disabled = true;
    statusEl.textContent = 'Sending message...';
    statusEl.style.color = '#d8b4fe';

    try {
      const formData = new FormData(form);
      const res = await fetch(form.getAttribute('action'), {
        method: 'POST',
        body: formData,
      });
      const data = await res.json();
      if (data.ok) {
        statusEl.textContent = data.message || 'Message sent successfully!';
        statusEl.style.color = '#86efac';
        form.reset();
      } else {
        statusEl.textContent = data.error || 'Could not send message.';
        statusEl.style.color = '#fca5a5';
      }
    } catch (_) {
      statusEl.textContent = 'Network error. Please try again.';
      statusEl.style.color = '#fca5a5';
    } finally {
      if (submitBtn) submitBtn.disabled = false;
    }
  });
}
