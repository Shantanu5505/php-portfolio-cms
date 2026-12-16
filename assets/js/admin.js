/**
 * Admin Dashboard Interactive Logic
 * - Drag-and-drop ordering via SortableJS + AJAX
 * - Drag-and-drop image/PDF dropzones with instant live preview
 * - Automatic Background Removal on photo upload (live AJAX preview)
 * - Handwritten Signature -> Computerized SVG Converter (Upload / Draw Pad / Type)
 */

document.addEventListener('DOMContentLoaded', () => {
  initAdminThemeAndClock();
  initSidebarDrawer();
  initDropzones();
  initSortableLists();
  initSignatureStudio();
  initBioNodesBuilder();
});

function initAdminThemeAndClock() {
  const clockEl = document.getElementById('adminLiveClock');
  const tick = () => {
    if (!clockEl) return;
    const now = new Date();
    clockEl.textContent = now.toLocaleTimeString([], {
      hour: '2-digit',
      minute: '2-digit',
      second: '2-digit',
    });
  };
  if (clockEl) {
    tick();
    setInterval(tick, 1000);
  }

  const toggleBtn = document.getElementById('adminThemeToggle');
  const iconEl = document.getElementById('adminThemeIcon');
  const labelEl = document.getElementById('adminThemeLabel');
  const applyTheme = (t) => {
    const clean = t === 'light' ? 'light' : 'dark';
    document.documentElement.setAttribute('data-theme', clean);
    try {
      localStorage.setItem('mf_theme', clean);
    } catch (_) {}
    if (iconEl) iconEl.innerHTML = clean === 'light' ? '&#9790;' : '&#9728;';
    if (labelEl) labelEl.textContent = clean === 'light' ? 'Day' : 'Night';
  };
  applyTheme(document.documentElement.getAttribute('data-theme') || 'dark');
  if (toggleBtn) {
    toggleBtn.addEventListener('click', () => {
      const curr = document.documentElement.getAttribute('data-theme') === 'light' ? 'light' : 'dark';
      applyTheme(curr === 'light' ? 'dark' : 'light');
    });
  }

  const copyBtn = document.getElementById('copyPublicUrlBtn');
  if (copyBtn) {
    copyBtn.addEventListener('click', async () => {
      const url = copyBtn.getAttribute('data-copy-url') || '';
      if (!url) return;
      try {
        await navigator.clipboard.writeText(url);
        showToast('Public portfolio URL copied!');
      } catch (_) {
        const tmp = document.createElement('input');
        tmp.value = url;
        document.body.appendChild(tmp);
        tmp.select();
        document.execCommand('copy');
        tmp.remove();
        showToast('Public portfolio URL copied!');
      }
    });
  }
}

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
            (processMode === 'signature' ? 'Computerizing sign...' : 'AI Removing background...') +
            '</div></div>';
        }
        try {
          const uploadFile = files[0];
          const effectiveMode = processMode;

          const fd = new FormData();
          fd.append('csrf_token', csrfToken);
          fd.append('mode', effectiveMode);
          fd.append('subdir', processSubdir);
          const inkSelect = document.getElementById('sigInkColor');
          if (inkSelect) fd.append('ink_color', inkSelect.value);
          fd.append('image', uploadFile);

          const res = await fetch(processEndpoint, { method: 'POST', body: fd });
          let data = await res.json().catch(() => ({ ok: false }));

          // Browser Canvas fallback when shared hosting lacks Python/ONNX or GD fails
          if (!data.ok && effectiveMode === 'remove_bg') {
            try {
              const cutoutBlob = await canvasRemoveBackgroundFallback(uploadFile);
              if (cutoutBlob) {
                const fdCut = new FormData();
                fdCut.append('csrf_token', csrfToken);
                fdCut.append('mode', 'save_cutout');
                fdCut.append('subdir', processSubdir);
                fdCut.append('image', new File([cutoutBlob], 'cutout.png', { type: 'image/png' }));
                const rCut = await fetch(processEndpoint, { method: 'POST', body: fdCut });
                data = await rCut.json().catch(() => ({ ok: false }));
              }
            } catch (_) {}
          }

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

let __mfSegmenterPromise = null;
async function getNeuralSegmenter() {
  if (__mfSegmenterPromise) return __mfSegmenterPromise;
  __mfSegmenterPromise = (async () => {
    const vision = await import('https://cdn.jsdelivr.net/npm/@mediapipe/tasks-vision@0.10.14/+esm');
    const fileset = await vision.FilesetResolver.forVisionTasks(
      'https://cdn.jsdelivr.net/npm/@mediapipe/tasks-vision@0.10.14/wasm'
    );
    return vision.ImageSegmenter.createFromOptions(fileset, {
      baseOptions: {
        modelAssetPath:
          'https://storage.googleapis.com/mediapipe-models/image_segmenter/selfie_segmenter/float16/latest/selfie_segmenter.tflite',
        delegate: 'GPU',
      },
      outputCategoryMask: false,
      outputConfidenceMasks: true,
      runningMode: 'IMAGE',
    });
  })();
  return __mfSegmenterPromise;
}

async function tryClientNeuralBgRemoval(file) {
  try {
    const imgUrl = URL.createObjectURL(file);
    const img = await new Promise((resolve, reject) => {
      const i = new Image();
      i.onload = () => resolve(i);
      i.onerror = reject;
      i.src = imgUrl;
    });

    const maxDim = 1000;
    const scale = Math.min(1, maxDim / Math.max(img.naturalWidth, img.naturalHeight));
    const w = Math.max(16, Math.round(img.naturalWidth * scale));
    const h = Math.max(16, Math.round(img.naturalHeight * scale));

    const canvas = document.createElement('canvas');
    canvas.width = w;
    canvas.height = h;
    const ctx = canvas.getContext('2d', { willReadFrequently: true });
    ctx.drawImage(img, 0, 0, w, h);
    URL.revokeObjectURL(imgUrl);

    const segmenter = await Promise.race([
      getNeuralSegmenter(),
      new Promise((_, rej) => setTimeout(() => rej(new Error('timeout')), 7500)),
    ]);

    let maskData = null;
    segmenter.segment(canvas, (res) => {
      if (res && res.confidenceMasks && res.confidenceMasks[0]) {
        maskData = new Float32Array(res.confidenceMasks[0].getAsFloat32Array());
      }
    });
    if (!maskData || maskData.length !== w * h) return null;

    // Validate portrait coverage (avoid cropping logos/non-person objects accidentally)
    let fgCount = 0;
    for (let i = 0; i < maskData.length; i++) {
      if (maskData[i] > 0.5) fgCount++;
    }
    const fgRatio = fgCount / maskData.length;
    if (fgRatio < 0.08 || fgRatio > 0.96) return null;

    const imgData = ctx.getImageData(0, 0, w, h);
    const px = imgData.data;
    let minX = w, minY = h, maxX = 0, maxY = 0;

    for (let y = 0; y < h; y++) {
      for (let x = 0; x < w; x++) {
        const idx = y * w + x;
        const conf = maskData[idx];
        // Clean S-curve matte + edge fringe suppression
        const soft = Math.max(0, Math.min(1, (conf - 0.34) / 0.44));
        const alpha = Math.round(soft * 255);
        px[idx * 4 + 3] = Math.min(px[idx * 4 + 3], alpha);
        if (alpha > 18) {
          if (x < minX) minX = x;
          if (x > maxX) maxX = x;
          if (y < minY) minY = y;
          if (y > maxY) maxY = y;
        }
      }
    }
    ctx.putImageData(imgData, 0, 0);

    if (maxX <= minX || maxY <= minY) return null;
    const pad = 10;
    const cx = Math.max(0, minX - pad);
    const cy = Math.max(0, minY - pad);
    const cw = Math.min(w - cx, maxX - minX + pad * 2);
    const ch = Math.min(h - cy, maxY - minY + pad * 2);

    const outCanvas = document.createElement('canvas');
    outCanvas.width = cw;
    outCanvas.height = ch;
    outCanvas.getContext('2d').drawImage(canvas, cx, cy, cw, ch, 0, 0, cw, ch);

    return await new Promise((resolve) => outCanvas.toBlob(resolve, 'image/png'));
  } catch (_) {
    // Fallback smoothly to upgraded Python media_processor.py
    return null;
  }
}

function initBioNodesBuilder() {
  const container = document.getElementById('bioNodesList');
  const addBtn = document.getElementById('addBioNodeBtn');
  const tpl = document.getElementById('bioNodeTemplate');
  if (!container || !addBtn || !tpl) return;

  const updateBadges = () => {
    container.querySelectorAll('.bio-node-card').forEach((card, idx) => {
      const numEl = card.querySelector('[data-node-index]');
      if (numEl) numEl.textContent = String(idx + 1).padStart(2, '0');
    });
  };

  container.addEventListener('click', (e) => {
    const rmBtn = e.target.closest('[data-remove-node]');
    if (rmBtn) {
      const card = rmBtn.closest('.bio-node-card');
      if (card) card.remove();
      updateBadges();
    }
  });

  addBtn.addEventListener('click', () => {
    const clone = tpl.content.cloneNode(true);
    container.appendChild(clone);
    updateBadges();
  });

  updateBadges();
}

async function canvasRemoveBackgroundFallback(file) {
  return new Promise((resolve) => {
    const img = new Image();
    const objUrl = URL.createObjectURL(file);
    img.onload = () => {
      URL.revokeObjectURL(objUrl);
      const maxDim = 900;
      const scale = Math.min(1, maxDim / Math.max(img.width, img.height));
      const w = Math.max(1, Math.round(img.width * scale));
      const h = Math.max(1, Math.round(img.height * scale));
      const canvas = document.createElement('canvas');
      canvas.width = w;
      canvas.height = h;
      const ctx = canvas.getContext('2d');
      ctx.drawImage(img, 0, 0, w, h);
      const imgData = ctx.getImageData(0, 0, w, h);
      const d = imgData.data;

      const corners = [0, (w - 1) * 4, ((h - 1) * w) * 4, (h * w - 1) * 4, (Math.floor(w / 2)) * 4];
      const refs = corners.map((o) => [d[o], d[o + 1], d[o + 2]]);
      const tolSq = 44 * 44;

      const visited = new Uint8Array(w * h);
      const bg = new Uint8Array(w * h);
      const q = [];
      const pushIfBg = (x, y) => {
        const idx = y * w + x;
        if (visited[idx]) return;
        visited[idx] = 1;
        const o = idx * 4;
        const r = d[o], g = d[o + 1], b = d[o + 2], a = d[o + 3];
        if (a < 25 || refs.some(([rr, rg, rb]) => (r - rr) ** 2 + (g - rg) ** 2 + (b - rb) ** 2 <= tolSq)) {
          bg[idx] = 1;
          q.push(idx);
        }
      };
      for (let x = 0; x < w; x++) { pushIfBg(x, 0); pushIfBg(x, h - 1); }
      for (let y = 0; y < h; y++) { pushIfBg(0, y); pushIfBg(w - 1, y); }

      let head = 0;
      while (head < q.length) {
        const cur = q[head++];
        const cx = cur % w, cy = (cur / w) | 0;
        const co = cur * 4;
        const cr = d[co], cg = d[co + 1], cb = d[co + 2];
        const nbrs = [[cx - 1, cy], [cx + 1, cy], [cx, cy - 1], [cx, cy + 1]];
        for (let k = 0; k < 4; k++) {
          const nx = nbrs[k][0], ny = nbrs[k][1];
          if (nx < 0 || nx >= w || ny < 0 || ny >= h) continue;
          const nIdx = ny * w + nx;
          if (visited[nIdx]) continue;
          visited[nIdx] = 1;
          const no = nIdx * 4;
          const nr = d[no], ng = d[no + 1], nb = d[no + 2];
          const nearRef = refs.some(([rr, rg, rb]) => (nr - rr) ** 2 + (ng - rg) ** 2 + (nb - rb) ** 2 <= tolSq);
          const nearNbr = (nr - cr) ** 2 + (ng - cg) ** 2 + (nb - cb) ** 2 <= (24 * 24);
          if (nearRef || nearNbr) {
            bg[nIdx] = 1;
            q.push(nIdx);
          }
        }
      }

      for (let i = 0; i < w * h; i++) {
        if (bg[i]) {
          d[i * 4 + 3] = 0;
        } else {
          const x = i % w, y = (i / w) | 0;
          if ((x > 0 && bg[i - 1]) || (x + 1 < w && bg[i + 1]) || (y > 0 && bg[i - w]) || (y + 1 < h && bg[i + w])) {
            d[i * 4 + 3] = Math.min(d[i * 4 + 3], 170);
          }
        }
      }
      ctx.putImageData(imgData, 0, 0);
      canvas.toBlob((blob) => resolve(blob), 'image/png');
    };
    img.onerror = () => {
      URL.revokeObjectURL(objUrl);
      resolve(null);
    };
    img.src = objUrl;
  });
}
