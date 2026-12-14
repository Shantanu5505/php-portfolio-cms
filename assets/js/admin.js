/**
 * Admin Dashboard Interactive Logic
 * - Drag-and-drop ordering via SortableJS + AJAX
 * - Drag-and-drop image/PDF dropzones with instant live preview
 * - Automatic Background Removal on photo upload (live AJAX preview)
 * - Handwritten Signature -> Computerized SVG Converter (Upload / Draw Pad / Type)
 */

document.addEventListener('DOMContentLoaded', () => {
  initSidebarDrawer();
  initDropzones();
  initSortableLists();
  initSignatureStudio();
});

function showToast(message, isError = false) {
  let toast = document.getElementById('adminToast');
  if (!toast) {
    toast = document.createElement('div');
    toast.id = 'adminToast';
    toast.className = 'admin-toast';
    document.body.appendChild(toast);
  }
  toast.textContent = message;
  toast.classList.toggle('error', isError);
  toast.classList.add('show');
  clearTimeout(window.__toastTimer);
  window.__toastTimer = setTimeout(() => {
    toast.classList.remove('show');
  }, 2600);
}

function initSidebarDrawer() {
  const btn = document.getElementById('mobileMenuBtn');
  const sidebar = document.getElementById('adminSidebar');
  if (!btn || !sidebar) return;

  btn.addEventListener('click', () => {
    sidebar.classList.toggle('open');
  });

  document.addEventListener('click', (e) => {
    if (
      window.innerWidth <= 960 &&
      sidebar.classList.contains('open') &&
      !sidebar.contains(e.target) &&
      !btn.contains(e.target)
    ) {
      sidebar.classList.remove('open');
    }
  });
}

function initDropzones() {
  const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content || '';
  const processEndpoint = document.querySelector('meta[name="process-image-url"]')?.content || '';

  document.querySelectorAll('[data-dropzone]').forEach((zone) => {
    const input = zone.querySelector('input[type="file"]');
    const previewContainer = zone.parentElement.querySelector('[data-preview]');
    const processMode = zone.getAttribute('data-process-mode') || ''; // 'remove_bg' | 'signature' | ''
    const processSubdir = zone.getAttribute('data-subdir') || 'branding';
    const processedInputName = zone.getAttribute('data-processed-target') || '';
    const toggleSelector = zone.getAttribute('data-bg-toggle') || '';
    if (!input) return;

    const handleFiles = async (files) => {
      if (!files || files.length === 0) return;

      // Determine if automatic AI/image processing should run
      const toggleEl = toggleSelector ? document.querySelector(toggleSelector) : null;
      const shouldProcess =
        processMode !== '' &&
        processEndpoint !== '' &&
        files[0].type.startsWith('image/') &&
        (!toggleEl || toggleEl.checked);

      if (shouldProcess) {
        if (previewContainer) {
          previewContainer.innerHTML =
            '<div class="preview-thumb" style="width:150px;"><div class="pdf-badge">' +
            (processMode === 'signature' ? 'Computerizing sign...' : 'Removing background...') +
            '</div></div>';
        }
        try {
          const fd = new FormData();
          fd.append('csrf_token', csrfToken);
          fd.append('mode', processMode);
          fd.append('subdir', processSubdir);
          const inkSelect = document.getElementById('sigInkColor');
          if (inkSelect) fd.append('ink_color', inkSelect.value);
          fd.append('image', files[0]);

          const res = await fetch(processEndpoint, { method: 'POST', body: fd });
          const data = await res.json();
          if (data.ok && data.url) {
            if (processedInputName) {
              const hiddenEl = document.querySelector(`input[name="${processedInputName}"]`);
              if (hiddenEl) hiddenEl.value = data.path;
            }
            // Clear raw file input so server uses the processed file path directly
            try {
              input.value = '';
            } catch (_) {}

            if (previewContainer) {
              previewContainer.innerHTML =
                '<div class="preview-thumb" style="width:150px; padding:6px;">' +
                '<img src="' + data.url + '" alt="Processed preview" style="object-fit:contain;">' +
                '</div>';
            }
            // Update signature navbar preview if present
            const navSigPreview = document.getElementById('sigNavbarPreviewImg');
            if (navSigPreview && processMode === 'signature') {
              navSigPreview.src = data.url;
            }
            showToast(
              processMode === 'signature'
                ? 'Handwritten signature converted to computerized SVG!'
                : 'Background removed automatically!'
            );
            return;
          } else {
            showToast(data.error || 'Auto-processing failed, showing original.', true);
          }
        } catch (err) {
          showToast('Processing error, showing original.', true);
        }
      }

      renderPreviews(files, previewContainer);
    };

    ['dragenter', 'dragover'].forEach((evt) => {
      zone.addEventListener(evt, (e) => {
        e.preventDefault();
        zone.classList.add('dragover');
      });
    });

    ['dragleave', 'drop'].forEach((evt) => {
      zone.addEventListener(evt, (e) => {
        e.preventDefault();
        zone.classList.remove('dragover');
      });
    });

    zone.addEventListener('drop', (e) => {
      if (e.dataTransfer && e.dataTransfer.files && e.dataTransfer.files.length > 0) {
        try {
          input.files = e.dataTransfer.files;
        } catch (_) {}
        handleFiles(e.dataTransfer.files);
      }
    });

    input.addEventListener('change', () => {
      if (input.files && input.files.length > 0) {
        handleFiles(input.files);
      }
    });
  });
}

function renderPreviews(files, container) {
  if (!container) return;
  container.innerHTML = '';

  Array.from(files).forEach((file) => {
    const box = document.createElement('div');
    box.className = 'preview-thumb';

    if (file.type === 'application/pdf' || file.name.toLowerCase().endsWith('.pdf')) {
      const badge = document.createElement('div');
      badge.className = 'pdf-badge';
      badge.textContent = 'PDF: ' + file.name.slice(0, 18);
      box.appendChild(badge);
    } else if (file.type.startsWith('image/')) {
      const img = document.createElement('img');
      const reader = new FileReader();
      reader.onload = (ev) => {
        img.src = ev.target.result;
      };
      reader.readAsDataURL(file);
      box.appendChild(img);
    } else {
      const badge = document.createElement('div');
      badge.className = 'pdf-badge';
      badge.textContent = file.name;
      box.appendChild(badge);
    }
    container.appendChild(box);
  });
}

function initSortableLists() {
  if (typeof Sortable === 'undefined') return;

  const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content || '';
  const reorderEndpoint = document.querySelector('meta[name="reorder-url"]')?.content || '';

  document.querySelectorAll('[data-sortable]').forEach((list) => {
    const table = list.getAttribute('data-table');
    if (!table || !reorderEndpoint) return;

    Sortable.create(list, {
      animation: 170,
      handle: '.drag-handle',
      ghostClass: 'sortable-ghost',
      onEnd: async () => {
        const order = Array.from(list.querySelectorAll('[data-id]')).map((el) =>
          parseInt(el.getAttribute('data-id'), 10)
        );

        try {
          const res = await fetch(reorderEndpoint, {
            method: 'POST',
            headers: {
              'Content-Type': 'application/json',
              'X-CSRF-TOKEN': csrfToken,
            },
            body: JSON.stringify({ table, order, csrf_token: csrfToken }),
          });
          const data = await res.json();
          if (data.ok) {
            showToast('Order updated and saved!');
          } else {
            showToast(data.error || 'Could not save order.', true);
          }
        } catch (err) {
          showToast('Network error while saving order.', true);
        }
      },
    });
  });
}

function initSignatureStudio() {
  const canvas = document.getElementById('sigDrawCanvas');
  if (!canvas) return;

  const ctx = canvas.getContext('2d');
  const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content || '';
  const processEndpoint = document.querySelector('meta[name="process-image-url"]')?.content || '';

  ctx.lineCap = 'round';
  ctx.lineJoin = 'round';
  ctx.lineWidth = 4;
  ctx.strokeStyle = '#ffffff';

  let drawing = false;
  let hasDrawn = false;
  let lastPt = null;

  const getPos = (e) => {
    const rect = canvas.getBoundingClientRect();
    const clientX = e.touches ? e.touches[0].clientX : e.clientX;
    const clientY = e.touches ? e.touches[0].clientY : e.clientY;
    return {
      x: ((clientX - rect.left) / rect.width) * canvas.width,
      y: ((clientY - rect.top) / rect.height) * canvas.height,
    };
  };

  const startDraw = (e) => {
    e.preventDefault();
    drawing = true;
    hasDrawn = true;
    lastPt = getPos(e);
    ctx.beginPath();
    ctx.moveTo(lastPt.x, lastPt.y);
  };

  const moveDraw = (e) => {
    if (!drawing) return;
    e.preventDefault();
    const pt = getPos(e);
    const midX = (lastPt.x + pt.x) / 2;
    const midY = (lastPt.y + pt.y) / 2;
    ctx.quadraticCurveTo(lastPt.x, lastPt.y, midX, midY);
    ctx.stroke();
    lastPt = pt;
  };

  const endDraw = () => {
    if (!drawing) return;
    drawing = false;
    ctx.closePath();
  };

  canvas.addEventListener('mousedown', startDraw);
  canvas.addEventListener('mousemove', moveDraw);
  window.addEventListener('mouseup', endDraw);

  canvas.addEventListener('touchstart', startDraw, { passive: false });
  canvas.addEventListener('touchmove', moveDraw, { passive: false });
  window.addEventListener('touchend', endDraw);

  const clearBtn = document.getElementById('sigClearBtn');
  if (clearBtn) {
    clearBtn.addEventListener('click', () => {
      ctx.clearRect(0, 0, canvas.width, canvas.height);
      hasDrawn = false;
    });
  }

  const convertBtn = document.getElementById('sigConvertPadBtn');
  if (convertBtn) {
    convertBtn.addEventListener('click', async () => {
      if (!hasDrawn) {
        showToast('Please draw your signature on the pad first.', true);
        return;
      }
      convertBtn.disabled = true;
      convertBtn.textContent = 'Computerizing...';
      try {
        const fd = new FormData();
        fd.append('csrf_token', csrfToken);
        fd.append('mode', 'signature_pad');
        fd.append('subdir', 'branding');
        const inkSelect = document.getElementById('sigInkColor');
        fd.append('ink_color', inkSelect ? inkSelect.value : '#FFFFFF');
        fd.append('image_data', canvas.toDataURL('image/png'));

        const res = await fetch(processEndpoint, { method: 'POST', body: fd });
        const data = await res.json();
        if (data.ok && data.url) {
          const hiddenEl = document.querySelector('input[name="logo_processed"]');
          if (hiddenEl) hiddenEl.value = data.path;
          const navSigPreview = document.getElementById('sigNavbarPreviewImg');
          if (navSigPreview) navSigPreview.src = data.url;
          const logoPrev = document.getElementById('logoPreviewStrip');
          if (logoPrev) {
            logoPrev.innerHTML =
              '<div class="preview-thumb" style="width:150px; padding:8px;"><img src="' +
              data.url +
              '" style="object-fit:contain;"></div>';
          }
          showToast('Signature computerized into vector SVG! Click Save Settings to apply.');
        } else {
          showToast(data.error || 'Could not convert signature.', true);
        }
      } catch (err) {
        showToast('Network error during conversion.', true);
      } finally {
        convertBtn.disabled = false;
        convertBtn.textContent = 'Convert Drawn Sign to Computerized SVG';
      }
    });
  }
}
