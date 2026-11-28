/*
 * Attachment picker: image (all contexts) or PDF (RERA only via data-allow-pdf).
 * Limits / compress from window.ATTACH_OPTS (Org Settings).
 * Default: keep PDF as-is. Reduce only when attach_auto_reduce_pdf is on.
 */
(function () {
  'use strict';

  function opts() {
    var o = window.ATTACH_OPTS || {};
    return {
      maxPdfBytes: o.maxPdfBytes || 60 * 1024 * 1024,
      maxImageBytes: o.maxImageBytes || 10 * 1024 * 1024,
      imageTargetBytes: o.imageTargetBytes || 200 * 1024,
      imageMaxPx: o.imageMaxPx || 1920,
      autoCompressImage: o.autoCompressImage !== false,
      autoReducePdf: !!o.autoReducePdf,
      pdfTargetBytes: o.pdfTargetBytes || 8 * 1024 * 1024,
      pdfJpegQuality: typeof o.pdfJpegQuality === 'number' ? o.pdfJpegQuality : 0.72,
      pdfJsUrl: o.pdfJsUrl || '',
      pdfWorkerUrl: o.pdfWorkerUrl || '',
      pdfLibUrl: o.pdfLibUrl || '',
      maxPdfMb: o.maxPdfMb || 60,
      maxImageMb: o.maxImageMb || 10,
      imageTargetKb: o.imageTargetKb || 200
    };
  }

  function say(msg, ok) {
    if (window.toast) { window.toast(msg, ok); } else { window.alert(msg); }
  }

  function kb(bytes) {
    if (bytes >= 1024 * 1024) return (bytes / (1024 * 1024)).toFixed(bytes >= 10 * 1024 * 1024 ? 0 : 1) + ' MB';
    return (bytes / 1024).toFixed(bytes < 10240 ? 1 : 0) + ' KB';
  }

  function allowPdf(box) {
    return box.getAttribute('data-allow-pdf') === '1';
  }

  function progressEls(box) {
    return {
      wrap: box.querySelector('[data-attach-progress]'),
      label: box.querySelector('[data-attach-progress-label]'),
      bar: box.querySelector('[data-attach-progress-bar]'),
      meta: box.querySelector('[data-attach-progress-meta]')
    };
  }

  function setProgress(box, state) {
    var p = progressEls(box);
    if (!p.wrap) return;
    if (!state || state.hide) {
      p.wrap.hidden = true;
      if (p.bar) p.bar.style.width = '0%';
      return;
    }
    p.wrap.hidden = false;
    if (p.label) p.label.textContent = state.label || 'Working…';
    if (p.meta) p.meta.textContent = state.meta || '';
    if (p.bar) {
      if (state.pct == null) {
        p.bar.style.width = '35%';
        p.bar.classList.add('is-indeterminate');
      } else {
        p.bar.classList.remove('is-indeterminate');
        p.bar.style.width = Math.max(0, Math.min(100, state.pct)) + '%';
      }
    }
  }

  function loadImage(file) {
    return new Promise(function (resolve, reject) {
      var url = URL.createObjectURL(file);
      var img = new Image();
      img.onload = function () { URL.revokeObjectURL(url); resolve(img); };
      img.onerror = function () { URL.revokeObjectURL(url); reject(new Error('Could not read the image.')); };
      img.src = url;
    });
  }

  function toBlob(canvas, quality) {
    return new Promise(function (resolve) { canvas.toBlob(resolve, 'image/jpeg', quality); });
  }

  async function compressImage(file, maxBytes, maxDim, onStep) {
    var img = await loadImage(file);
    var scale = Math.min(1, maxDim / Math.max(img.width, img.height));
    var w = Math.max(1, Math.round(img.width * scale));
    var h = Math.max(1, Math.round(img.height * scale));
    var quality = 0.85;
    var canvas = document.createElement('canvas');
    var ctx = canvas.getContext('2d');
    var blob = null;

    for (var i = 0; i < 16; i++) {
      if (onStep) onStep('Compressing image…', kb(file.size) + ' → target ' + kb(maxBytes));
      canvas.width = w;
      canvas.height = h;
      ctx.fillStyle = '#ffffff';
      ctx.fillRect(0, 0, w, h);
      ctx.drawImage(img, 0, 0, w, h);
      blob = await toBlob(canvas, quality);
      if (!blob || blob.size <= maxBytes) { break; }
      if (quality > 0.45) {
        quality = Math.round((quality - 0.1) * 100) / 100;
      } else {
        if (Math.max(w, h) <= 360) { break; }
        w = Math.max(1, Math.round(w * 0.8));
        h = Math.max(1, Math.round(h * 0.8));
      }
    }
    if (!blob) { throw new Error('Image compression failed.'); }
    var base = (file.name || 'photo').replace(/\.[^.]+$/, '') || 'photo';
    return new File([blob], base + '.jpg', { type: 'image/jpeg', lastModified: Date.now() });
  }

  function loadScript(src) {
    return new Promise(function (resolve, reject) {
      if (!src) { reject(new Error('Missing script URL')); return; }
      var existing = document.querySelector('script[data-attach-lib="' + src + '"]');
      if (existing) {
        if (existing.getAttribute('data-loaded') === '1') { resolve(); return; }
        existing.addEventListener('load', function () { resolve(); });
        existing.addEventListener('error', function () { reject(new Error('Failed to load ' + src)); });
        return;
      }
      var s = document.createElement('script');
      s.src = src;
      s.async = true;
      s.setAttribute('data-attach-lib', src);
      s.onload = function () { s.setAttribute('data-loaded', '1'); resolve(); };
      s.onerror = function () { reject(new Error('Failed to load ' + src)); };
      document.head.appendChild(s);
    });
  }

  async function ensurePdfLibs(cfg) {
    if (!window.pdfjsLib) await loadScript(cfg.pdfJsUrl);
    if (!window.PDFLib) await loadScript(cfg.pdfLibUrl);
    if (window.pdfjsLib && cfg.pdfWorkerUrl) {
      window.pdfjsLib.GlobalWorkerOptions.workerSrc = cfg.pdfWorkerUrl;
    }
  }

  async function reducePdf(file, cfg, onStep) {
    await ensurePdfLibs(cfg);
    if (!window.pdfjsLib || !window.PDFLib) {
      throw new Error('PDF reduce libraries are not available.');
    }
    onStep('Reducing PDF…', 'Loading document');
    var buf = await file.arrayBuffer();
    var pdf = await window.pdfjsLib.getDocument({ data: buf.slice(0) }).promise;
    var out = await window.PDFLib.PDFDocument.create();
    var n = pdf.numPages;
    var quality = cfg.pdfJpegQuality;

    for (var i = 1; i <= n; i++) {
      onStep('Reducing PDF… page ' + i + ' / ' + n, null);
      var page = await pdf.getPage(i);
      var viewport = page.getViewport({ scale: 1.25 });
      var canvas = document.createElement('canvas');
      canvas.width = Math.max(1, Math.floor(viewport.width));
      canvas.height = Math.max(1, Math.floor(viewport.height));
      await page.render({ canvasContext: canvas.getContext('2d'), viewport: viewport }).promise;
      var blob = await toBlob(canvas, quality);
      if (!blob) continue;
      var jpg = await blob.arrayBuffer();
      var embedded = await out.embedJpg(jpg);
      var p = out.addPage([embedded.width, embedded.height]);
      p.drawImage(embedded, { x: 0, y: 0, width: embedded.width, height: embedded.height });
    }

    var bytes = await out.save();
    var base = (file.name || 'document').replace(/\.[^.]+$/, '') || 'document';
    return new File([bytes], base + '.pdf', { type: 'application/pdf', lastModified: Date.now() });
  }

  function setInputFile(input, file) {
    var dt = new DataTransfer();
    dt.items.add(file);
    input.files = dt.files;
  }

  function parts(box) {
    return {
      input: box.querySelector('[data-attach-input]'),
      capture: box.querySelector('[data-attach-capture]'),
      preview: box.querySelector('[data-attach-preview]'),
      clear: box.querySelector('[data-attach-clear]'),
      choose: box.querySelector('[data-attach-choose]'),
      camera: box.querySelector('[data-attach-camera]')
    };
  }

  function reset(box) {
    var p = parts(box);
    p.input.value = '';
    if (p.capture) { p.capture.value = ''; }
    p.preview.innerHTML = '';
    p.clear.hidden = true;
    setProgress(box, { hide: true });
  }

  function showPreview(box, file) {
    var p = parts(box);
    p.preview.innerHTML = '';
    var row = document.createElement('div');
    row.style.cssText = 'display:flex;align-items:center;gap:.6rem;margin:.4rem 0';
    if (file.type.indexOf('image/') === 0) {
      var img = document.createElement('img');
      img.src = URL.createObjectURL(file);
      img.alt = 'Preview';
      img.style.cssText = 'max-width:140px;max-height:110px;border-radius:8px;border:1px solid #e2e8f0;object-fit:contain;background:#fff';
      row.appendChild(img);
    } else {
      var ico = document.createElement('i');
      ico.className = 'bi bi-file-earmark-pdf';
      ico.style.cssText = 'font-size:2rem;color:#dc2626';
      row.appendChild(ico);
    }
    var label = document.createElement('span');
    label.textContent = file.name + ' · ' + kb(file.size);
    row.appendChild(label);
    p.preview.appendChild(row);
    p.clear.hidden = false;
  }

  async function handleFile(box, file) {
    var p = parts(box);
    var cfg = opts();
    if (!file) { return; }
    try {
      setProgress(box, { label: 'Preparing…', pct: null });
      if (file.type === 'application/pdf') {
        if (!allowPdf(box)) {
          say('PDF attachments are only for RERA documents. Use a photo here.', false);
          reset(box);
          return;
        }
        if (file.size > cfg.maxPdfBytes) {
          say('PDF must be ' + cfg.maxPdfMb + ' MB or smaller (this one is ' + kb(file.size) + ').', false);
          reset(box);
          return;
        }
        if (cfg.autoReducePdf && file.size > cfg.pdfTargetBytes) {
          var before = file.size;
          file = await reducePdf(file, cfg, function (label, meta) {
            setProgress(box, { label: label, meta: meta || '', pct: null });
          });
          if (file.size > cfg.maxPdfBytes) {
            say('PDF is still over ' + cfg.maxPdfMb + ' MB after reduce (' + kb(file.size) + ').', false);
            reset(box);
            return;
          }
          setProgress(box, { label: 'PDF reduced', meta: kb(before) + ' → ' + kb(file.size), pct: 100 });
        } else {
          setProgress(box, { label: 'PDF ready (kept as-is)', meta: kb(file.size), pct: 100 });
        }
      } else if (file.type.indexOf('image/') === 0) {
        if (file.size > cfg.maxImageBytes && !cfg.autoCompressImage) {
          say('Image must be ' + cfg.maxImageMb + ' MB or smaller (this one is ' + kb(file.size) + ').', false);
          reset(box);
          return;
        }
        if (cfg.autoCompressImage && (file.size > cfg.imageTargetBytes || file.type !== 'image/jpeg')) {
          var beforeImg = file.size;
          file = await compressImage(file, cfg.imageTargetBytes, cfg.imageMaxPx, function (label, meta) {
            setProgress(box, { label: label, meta: meta || '', pct: null });
          });
          if (file.size > cfg.maxImageBytes) {
            say('Image is still over ' + cfg.maxImageMb + ' MB after compress.', false);
            reset(box);
            return;
          }
          setProgress(box, { label: 'Image compressed', meta: kb(beforeImg) + ' → ' + kb(file.size), pct: 100 });
        } else {
          if (file.size > cfg.maxImageBytes) {
            say('Image must be ' + cfg.maxImageMb + ' MB or smaller.', false);
            reset(box);
            return;
          }
          setProgress(box, { label: 'Image ready', meta: kb(file.size), pct: 100 });
        }
      } else {
        say(allowPdf(box) ? 'Only PDF or image files can be attached.' : 'Only image files can be attached.', false);
        reset(box);
        return;
      }
      setInputFile(p.input, file);
      showPreview(box, file);
      setTimeout(function () { setProgress(box, { hide: true }); }, 1200);
    } catch (err) {
      say(err.message || 'Could not attach the file.', false);
      reset(box);
    }
  }

  function openCamera(box) {
    var p = parts(box);
    if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
      if (p.capture) { p.capture.click(); }
      return;
    }
    var overlay = document.createElement('div');
    overlay.className = 'modal-backdrop is-open';
    overlay.style.zIndex = 120;
    overlay.innerHTML =
      '<div class="modal" style="max-width:560px">' +
      '<video class="camera-preview" autoplay playsinline muted></video>' +
      '<div class="toolbar" style="margin-top:.75rem;justify-content:flex-end">' +
      '<button type="button" class="btn btn-ghost" data-cam-cancel>Cancel</button>' +
      '<button type="button" class="btn btn-primary" data-cam-shot><i class="bi bi-camera"></i> Capture</button>' +
      '</div></div>';
    document.body.appendChild(overlay);
    var video = overlay.querySelector('video');
    var stream = null;

    function stop() {
      if (stream) { stream.getTracks().forEach(function (t) { t.stop(); }); }
      overlay.remove();
    }

    navigator.mediaDevices.getUserMedia({ video: { facingMode: { ideal: 'environment' } }, audio: false })
      .then(function (s) { stream = s; video.srcObject = s; })
      .catch(function () {
        stop();
        if (p.capture) { p.capture.click(); } else { say('Camera is not available.', false); }
      });

    overlay.querySelector('[data-cam-cancel]').addEventListener('click', stop);
    overlay.querySelector('[data-cam-shot]').addEventListener('click', function () {
      if (!video.videoWidth) { return; }
      var canvas = document.createElement('canvas');
      canvas.width = video.videoWidth;
      canvas.height = video.videoHeight;
      canvas.getContext('2d').drawImage(video, 0, 0);
      canvas.toBlob(function (blob) {
        stop();
        if (blob) {
          handleFile(box, new File([blob], 'camera-' + Date.now() + '.jpg', { type: 'image/jpeg' }));
        }
      }, 'image/jpeg', 0.92);
    });
  }

  function init(box) {
    if (box.__attachReady) { return; }
    box.__attachReady = true;
    var p = parts(box);
    p.choose.addEventListener('click', function () { p.input.click(); });
    p.camera.addEventListener('click', function () { openCamera(box); });
    p.clear.addEventListener('click', function () { reset(box); });
    p.input.addEventListener('change', function () {
      var f = p.input.files && p.input.files[0];
      if (f) { handleFile(box, f); }
    });
    if (p.capture) {
      p.capture.addEventListener('change', function () {
        var f = p.capture.files && p.capture.files[0];
        if (f) { handleFile(box, f); }
      });
    }
  }

  /** Drive the attach-box progress bar during an XHR upload. */
  function bindUploadProgress(box, pct, loaded, total) {
    if (!box) return;
    if (pct == null) {
      setProgress(box, { label: 'Uploading…', meta: total ? kb(loaded) + ' / ' + kb(total) : kb(loaded), pct: null });
      return;
    }
    setProgress(box, {
      label: 'Uploading… ' + pct + '%',
      meta: total ? kb(loaded) + ' / ' + kb(total) : '',
      pct: pct
    });
  }

  function formHasFile(fd) {
    if (!(fd instanceof FormData)) return false;
    var found = false;
    fd.forEach(function (v) {
      if (typeof File !== 'undefined' && v instanceof File && v.size > 0) found = true;
    });
    return found;
  }

  window.AttachBox = {
    init: init,
    reset: reset,
    hasFile: function (box) { var i = box.querySelector('[data-attach-input]'); return !!(i && i.files && i.files.length); },
    setProgress: setProgress,
    bindUploadProgress: bindUploadProgress,
    formHasFile: formHasFile,
    opts: opts
  };

  function initAll() { document.querySelectorAll('[data-attach]').forEach(init); }
  if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', initAll); } else { initAll(); }
})();
