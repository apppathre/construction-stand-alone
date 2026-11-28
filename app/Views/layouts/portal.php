<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="<?= csrf_hash() ?>">
    <meta name="csrf-header" content="<?= csrf_header() ?>">
    <title><?= esc($title ?? 'Portal') ?> | <?= esc($appShort ?? 'Construction') ?></title>
    <script>
    (function () {
      try {
        var t = localStorage.getItem('construction.shell.theme') || 'light';
        if (t === 'dark') {
          document.documentElement.classList.add('dark-only');
          document.documentElement.setAttribute('data-theme', 'dark');
          document.documentElement.style.colorScheme = 'dark';
          document.documentElement.style.backgroundColor = '#0b1220';
        }
        var d = localStorage.getItem('construction.shell.density') || 'comfortable';
        document.documentElement.setAttribute('data-density', d);
        var ll = localStorage.getItem('construction.shell.listLayout') || 'auto';
        if (ll !== 'cards' && ll !== 'table') ll = 'auto';
        document.documentElement.setAttribute('data-list-layout', ll);
      } catch (e) {}
    })();
    </script>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Fraunces:opsz,wght@9..144,600;9..144,700&family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= base_url('assets/css/portal.css') ?>?v=12">
    <link rel="stylesheet" href="<?= base_url('assets/css/ui-kit.css') ?>?v=2">
    <link rel="stylesheet" href="<?= base_url('assets/css/shell-polish.css') ?>?v=14">
    <link rel="stylesheet" href="<?= base_url('assets/css/list-mobile.css') ?>?v=2">
    <link rel="stylesheet" href="<?= base_url('assets/vendor/daterange/daterangepicker.css') ?>?v=1">
    <link rel="stylesheet" href="<?= base_url('assets/css/date-range.css') ?>?v=1">
    <?= $this->renderSection('head') ?>
</head>
<body data-site-url="<?= rtrim(site_url(), '/') ?>">
<script>try{if(localStorage.getItem('construction.shell.theme')==='dark')document.body.classList.add('dark-only');}catch(e){}</script>
<?php
$navTree = $portalNavTree ?? [];
$hasNav  = $navTree !== [];
$allowedSites = $allowedSites ?? [];
$workingSite  = $workingSite ?? null;
$workingSiteId = (int) ($workingSite['id'] ?? 0);
$workingSiteLabel = $workingSiteId && isset($allowedSites[$workingSiteId])
    ? (string) $allowedSites[$workingSiteId]
    : (string) (($workingSite['name'] ?? '') !== '' ? $workingSite['name'] : 'Select site');
$logoPath = null;
try {
    $row = db_connect()->table('app_settings')->where('setting_key', 'org_logo')->get()->getRow();
    $logoPath = $row->setting_value ?? null;
} catch (Throwable $e) {
    $logoPath = null;
}
?>
<div class="app-shell <?= $hasNav ? 'has-sidebar' : '' ?>" id="app-shell" data-shell-nav>
    <?php if ($hasNav): ?>
    <aside class="app-sidebar" id="app-sidebar" aria-label="Menus">
        <div class="app-sidebar-brand">
            <?php if ($logoPath): ?>
                <img src="<?= esc(base_url('uploads/org/' . $logoPath)) ?>" alt="Logo">
            <?php endif; ?>
            <div class="app-sidebar-brand-text">
                <strong><?= esc($appName ?? 'Construction ERP') ?></strong>
                <span><?= esc($appShort ?? 'Construction') ?></span>
            </div>
            <button type="button" class="sidebar-mini-btn" id="app-sidebar-mini" data-shell-nav-mini title="Collapse menu" aria-label="Collapse menu">
                <i class="bi bi-chevron-left"></i>
            </button>
            <button type="button" class="sidebar-close-btn" data-shell-nav-toggle aria-label="Close menu">
                <i class="bi bi-x-lg"></i>
            </button>
        </div>
        <nav class="side-nav" aria-label="Menus">
            <?= view('partials/side_nav_tree', ['items' => $navTree]) ?>
        </nav>
        <div class="side-foot">
            <a class="side-link" href="<?= site_url('profile') ?>"><span class="side-ico"><i class="bi bi-person"></i></span><span class="side-label">My Profile</span></a>
            <a class="side-logout" href="<?= site_url('logout') ?>"><span class="side-ico"><i class="bi bi-box-arrow-right"></i></span><span class="side-label">Logout</span></a>
        </div>
    </aside>
    <?php endif; ?>
    <?php if ($hasNav): ?>
    <div class="shell-nav-backdrop" id="nav-backdrop" data-shell-nav-backdrop hidden aria-hidden="true"></div>
    <?php endif; ?>
    <div class="app-content">
        <?= view('portal/partials/topbar', [
            'portalNavTree' => $navTree,
            'profileUser'   => $profileUser ?? [],
        ]) ?>
        <div class="page-header page-toolbar" id="page-header">
            <div class="page-header__title">
                <span class="page-header__icon"><i class="bi <?= esc($pageIcon ?? 'bi-building') ?>"></i></span>
                <div class="page-header__text">
                    <h1><?= esc($pageHeading ?? $title ?? 'Portal') ?></h1>
                    <?php if (! empty($pageSubheading)): ?>
                        <p class="page-header__desc" title="<?= esc($pageSubheading) ?>"><?= esc($pageSubheading) ?></p>
                        <span class="page-header__tip" role="tooltip"><?= esc($pageSubheading) ?></span>
                    <?php endif; ?>
                </div>
            </div>
            <div class="page-header__actions">
                <?= $this->renderSection('actions') ?>
            </div>
        </div>
        <main class="page-body">
            <?= $this->renderSection('content') ?>
        </main>
        <footer class="app-status-bar" role="contentinfo">
            <div class="app-status-bar__left">
                <span class="app-status-bar__brand">Accelerate <strong>v1.1</strong></span>
                <span class="app-status-bar__copy muted">© 2026</span>
            </div>
            <div class="app-status-bar__right">
                <?php if ($allowedSites !== []): ?>
                    <button type="button"
                            class="footer-work-site"
                            id="footer-site-trigger"
                            aria-haspopup="dialog"
                            aria-controls="site-drawer"
                            aria-expanded="false"
                            title="Change working site for inventory">
                        <i class="bi bi-geo-alt" aria-hidden="true"></i>
                        <span class="footer-work-site__label">Site:</span>
                        <strong id="footer-site-label"><?= esc($workingSiteLabel) ?></strong>
                    </button>
                <?php else: ?>
                    <span class="footer-work-site footer-work-site--empty">
                        <i class="bi bi-geo-alt" aria-hidden="true"></i>
                        <span>Site: <strong>None allocated</strong></span>
                    </span>
                <?php endif; ?>
            </div>
        </footer>
    </div>
</div>
<?php if ($allowedSites !== []): ?>
<div class="site-drawer-backdrop" id="site-drawer-backdrop" hidden></div>
<aside class="site-drawer" id="site-drawer" role="dialog" aria-modal="true" aria-labelledby="site-drawer-title" hidden>
    <header class="site-drawer__head">
        <div>
            <h2 id="site-drawer-title">Working site</h2>
            <p>Inventory and stock vouchers use this site. Switch, then the page reloads.</p>
        </div>
        <button type="button" class="site-drawer__close" id="site-drawer-close" aria-label="Close">&times;</button>
    </header>
    <div class="site-drawer__current">
        <span>Current</span>
        <strong id="site-drawer-current"><?= esc($workingSiteLabel) ?></strong>
    </div>
    <div class="site-drawer__search">
        <i class="bi bi-search" aria-hidden="true"></i>
        <input type="search" id="site-drawer-search" placeholder="Search sites…" autocomplete="off" aria-label="Search sites">
    </div>
    <div class="site-drawer__body" id="site-drawer-list" role="listbox" aria-label="Sites">
        <?php foreach ($allowedSites as $sid => $slabel): ?>
            <button type="button"
                    class="site-drawer__item<?= $workingSiteId === (int) $sid ? ' is-active' : '' ?>"
                    role="option"
                    aria-selected="<?= $workingSiteId === (int) $sid ? 'true' : 'false' ?>"
                    data-site-id="<?= (int) $sid ?>"
                    data-site-label="<?= esc($slabel) ?>">
                <span class="site-drawer__item-name"><?= esc($slabel) ?></span>
                <?php if ($workingSiteId === (int) $sid): ?>
                    <i class="bi bi-check2" aria-hidden="true"></i>
                <?php endif; ?>
            </button>
        <?php endforeach; ?>
        <p class="site-drawer__empty" id="site-drawer-empty" hidden>No sites match your search.</p>
    </div>
    <footer class="site-drawer__foot">
        <button type="button" class="btn" id="site-drawer-cancel">Cancel</button>
    </footer>
</aside>
<?php endif; ?>
<div class="toast" id="app-toast"></div>
<div class="upload-bar" id="app-upload-bar" hidden>
  <div class="upload-bar__label" id="app-upload-bar-label">Uploading…</div>
  <div class="upload-bar__track"><span class="upload-bar__fill" id="app-upload-bar-fill" style="width:0%"></span></div>
  <div class="upload-bar__meta" id="app-upload-bar-meta"></div>
</div>
<script>
window.CSRF = { token: document.querySelector('meta[name="csrf-token"]').content, header: document.querySelector('meta[name="csrf-header"]').content };
window.toast = function(msg, ok){
  var el = document.getElementById('app-toast');
  el.textContent = msg; el.style.display='block'; el.style.background = ok===false ? '#991b1b' : '#0f172a';
  setTimeout(function(){ el.style.display='none'; }, 2800);
};
window.UploadBar = {
  show: function(label){
    var wrap = document.getElementById('app-upload-bar');
    if (!wrap) return;
    wrap.hidden = false;
    document.getElementById('app-upload-bar-label').textContent = label || 'Uploading…';
    document.getElementById('app-upload-bar-fill').style.width = '0%';
    document.getElementById('app-upload-bar-meta').textContent = '';
  },
  set: function(pct, meta){
    var fill = document.getElementById('app-upload-bar-fill');
    if (!fill) return;
    if (pct == null) { fill.style.width = '35%'; fill.classList.add('is-indeterminate'); }
    else { fill.classList.remove('is-indeterminate'); fill.style.width = Math.max(0, Math.min(100, pct)) + '%'; }
    if (meta != null) document.getElementById('app-upload-bar-meta').textContent = meta;
  },
  hide: function(){
    var wrap = document.getElementById('app-upload-bar');
    if (wrap) wrap.hidden = true;
  }
};
window.apiPost = async function(url, data){
  var fd = data instanceof FormData ? data : new FormData();
  if (!(data instanceof FormData) && data) Object.keys(data).forEach(function(k){ fd.append(k, data[k]); });
  fd.append('<?= csrf_token() ?>', window.CSRF.token);
  try {
    var res = await fetch(url, { method:'POST', body: fd, headers: { 'X-Requested-With':'XMLHttpRequest' }, credentials: 'same-origin' });
    var text = await res.text();
    try { return JSON.parse(text); }
    catch (e) { return { ok:false, status:0, message: res.redirected || res.status === 403 ? 'Session expired or access denied. Reload the page.' : 'Unexpected server response (' + res.status + ').' }; }
  } catch (err) {
    return { ok:false, status:0, message:'Network error: ' + err.message };
  }
};
/** XHR upload with progress (for FormData that includes files). opts.onProgress(pct, loaded, total) */
window.apiUpload = function(url, data, opts){
  opts = opts || {};
  var fd = data instanceof FormData ? data : new FormData();
  if (!(data instanceof FormData) && data) Object.keys(data).forEach(function(k){ fd.append(k, data[k]); });
  try { if (!fd.has('<?= csrf_token() ?>')) fd.append('<?= csrf_token() ?>', window.CSRF.token); }
  catch (e) { fd.append('<?= csrf_token() ?>', window.CSRF.token); }
  return new Promise(function(resolve){
    var xhr = new XMLHttpRequest();
    xhr.open('POST', url, true);
    xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
    xhr.withCredentials = true;
    xhr.upload.onprogress = function(ev){
      if (!opts.onProgress) return;
      if (ev.lengthComputable && ev.total > 0) {
        opts.onProgress(Math.min(100, Math.round(ev.loaded / ev.total * 100)), ev.loaded, ev.total);
      } else {
        opts.onProgress(null, ev.loaded || 0, 0);
      }
    };
    xhr.onerror = function(){ resolve({ ok:false, status:0, message:'Network error during upload.' }); };
    xhr.onload = function(){
      var text = xhr.responseText || '';
      try { resolve(JSON.parse(text)); }
      catch (e) {
        resolve({ ok:false, status:0, message: xhr.status === 403 ? 'Session expired or access denied. Reload the page.' : 'Unexpected server response (' + xhr.status + ').' });
      }
    };
    xhr.send(fd);
  });
};
window.apiGet = async function(url){
  try {
    var res = await fetch(url, { headers: { 'X-Requested-With':'XMLHttpRequest' }, credentials: 'same-origin' });
    return JSON.parse(await res.text());
  } catch (err) { return { ok:false, message:'Request failed: ' + err.message }; }
};
<?php
try {
    $attachBoot = (new \App\Services\OrgSpecService())->attachOpts();
} catch (\Throwable $e) {
    $attachBoot = [
        'maxPdfMb' => 60, 'maxPdfBytes' => 60 * 1024 * 1024,
        'maxImageMb' => 10, 'maxImageBytes' => 10 * 1024 * 1024,
        'imageTargetKb' => 200, 'imageTargetBytes' => 200 * 1024,
        'imageMaxPx' => 1920, 'autoCompressImage' => true, 'autoReducePdf' => false,
        'pdfTargetMb' => 8, 'pdfTargetBytes' => 8 * 1024 * 1024, 'pdfJpegQuality' => 0.72,
        'pdfJsUrl' => base_url('assets/vendor/pdfjs/pdf.min.js'),
        'pdfWorkerUrl' => base_url('assets/vendor/pdfjs/pdf.worker.min.js'),
        'pdfLibUrl' => base_url('assets/vendor/pdf-lib.min.js'),
    ];
}
?>
window.ATTACH_OPTS = <?= json_encode($attachBoot, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE) ?>;
window.esc = function(s){ return String(s == null ? '' : s).replace(/[&<>"']/g, function(c){ return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]; }); };
window.openModal = function(id){ document.getElementById(id).classList.add('is-open'); };
window.closeModal = function(id){ document.getElementById(id).classList.remove('is-open'); };
</script>
<script src="https://code.jquery.com/jquery-3.7.1.min.js" integrity="sha256-/JqT3SQfawRcv/BIHPThkBvs0OEvtFFmqPF/lYI/Cxo=" crossorigin="anonymous"></script>
<script src="<?= base_url('assets/vendor/daterange/moment.min.js') ?>?v=1"></script>
<script src="<?= base_url('assets/vendor/daterange/daterangepicker.js') ?>?v=1"></script>
<script src="<?= base_url('assets/js/date-range.js') ?>?v=1"></script>
<script src="<?= base_url('assets/js/shell-nav.js') ?>?v=4"></script>
<script src="<?= base_url('assets/js/topbar.js') ?>?v=4"></script>
<script src="<?= base_url('assets/js/list-layout.js') ?>?v=2"></script>
<script>
ShellNav.init({
  shell: '#app-shell',
  toggle: '[data-shell-nav-toggle]',
  backdrop: '[data-shell-nav-backdrop]',
  mini: '#app-sidebar-mini',
  storageKey: 'construction.sidebar.mini',
  closeOnNavigate: true
});
(function(){
  var trigger = document.getElementById('footer-site-trigger');
  var drawer = document.getElementById('site-drawer');
  var backdrop = document.getElementById('site-drawer-backdrop');
  if (!trigger || !drawer || !backdrop) return;

  var search = document.getElementById('site-drawer-search');
  var empty = document.getElementById('site-drawer-empty');
  var items = Array.prototype.slice.call(drawer.querySelectorAll('.site-drawer__item'));
  var switchUrl = <?= json_encode(site_url('siteContext/switch')) ?>;
  var switching = false;

  function setOpen(open) {
    drawer.hidden = !open;
    backdrop.hidden = !open;
    document.body.classList.toggle('site-drawer-open', open);
    trigger.setAttribute('aria-expanded', open ? 'true' : 'false');
    if (open && search) {
      search.value = '';
      filterSites('');
      setTimeout(function(){ search.focus(); }, 40);
    }
  }

  function filterSites(q) {
    q = String(q || '').trim().toLowerCase();
    var shown = 0;
    items.forEach(function(btn){
      var label = (btn.getAttribute('data-site-label') || btn.textContent || '').toLowerCase();
      var match = !q || label.indexOf(q) !== -1;
      btn.hidden = !match;
      if (match) shown++;
    });
    if (empty) empty.hidden = shown > 0;
  }

  trigger.addEventListener('click', function(){ setOpen(true); });
  backdrop.addEventListener('click', function(){ setOpen(false); });
  var closeBtn = document.getElementById('site-drawer-close');
  var cancelBtn = document.getElementById('site-drawer-cancel');
  if (closeBtn) closeBtn.addEventListener('click', function(){ setOpen(false); });
  if (cancelBtn) cancelBtn.addEventListener('click', function(){ setOpen(false); });
  document.addEventListener('keydown', function(e){
    if (e.key === 'Escape' && !drawer.hidden) setOpen(false);
  });
  if (search) search.addEventListener('input', function(){ filterSites(search.value); });

  items.forEach(function(btn){
    btn.addEventListener('click', async function(){
      if (switching) return;
      var siteId = btn.getAttribute('data-site-id');
      if (!siteId) return;
      if (btn.classList.contains('is-active')) {
        setOpen(false);
        return;
      }
      switching = true;
      btn.disabled = true;
      var res = await apiPost(switchUrl, { site_id: siteId });
      if (!res.ok) {
        toast(res.message || 'Could not switch site', false);
        btn.disabled = false;
        switching = false;
        return;
      }
      toast(res.message || 'Working site updated', true);
      setTimeout(function(){ location.reload(); }, 350);
    });
  });
})();
</script>
<?= $this->renderSection('scripts') ?>
</body>
</html>
