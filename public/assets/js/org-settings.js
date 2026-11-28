(function () {
  var boot = window.OrgSettingsBoot || {};
  var q = document.getElementById('os-q');
  var empty = document.getElementById('os-empty');
  var clubs = Array.prototype.slice.call(document.querySelectorAll('[data-os-club]'));
  var hints = Array.prototype.slice.call(document.querySelectorAll('[data-os-club-hint]'));
  var panes = Array.prototype.slice.call(document.querySelectorAll('[data-os-pane]'));

  function activeClub() {
    var on = document.querySelector('.os-club.is-on');
    return on ? on.getAttribute('data-os-club') : '';
  }

  function showClub(id) {
    clubs.forEach(function (btn) {
      btn.classList.toggle('is-on', btn.getAttribute('data-os-club') === id);
    });
    hints.forEach(function (h) {
      h.hidden = h.getAttribute('data-os-club-hint') !== id;
    });
    applyFilter();
    try {
      var u = new URL(window.location.href);
      u.searchParams.set('club', id);
      history.replaceState({}, '', u.toString());
    } catch (e) {}
  }

  function applyFilter() {
    var club = activeClub();
    var term = (q && q.value ? q.value : '').trim().toLowerCase();
    var shown = 0;
    panes.forEach(function (pane) {
      var matchClub = pane.getAttribute('data-os-club') === club;
      var hay = (pane.getAttribute('data-os-search') || '').toLowerCase();
      var matchSearch = !term || hay.indexOf(term) !== -1;
      var vis = matchClub && matchSearch;
      pane.hidden = !vis;
      if (vis) shown++;
    });
    if (empty) empty.hidden = shown > 0 || !term;
  }

  clubs.forEach(function (btn) {
    btn.addEventListener('click', function () {
      showClub(btn.getAttribute('data-os-club'));
    });
  });
  if (q) q.addEventListener('input', applyFilter);

  panes.forEach(function (form) {
    form.addEventListener('submit', async function (e) {
      e.preventDefault();
      if (!boot.canWrite) return;
      var btn = form.querySelector('button[type="submit"]');
      if (btn) btn.disabled = true;
      var fd = new FormData(form);
      form.querySelectorAll('input[type="checkbox"]').forEach(function (cb) {
        if (!cb.checked) fd.set(cb.name, '0');
      });
      var res = await apiPost(boot.saveUrl, fd);
      if (btn) btn.disabled = false;
      toast(res.message || (res.ok ? 'Saved' : 'Failed'), !!res.ok);
    });
  });

  var logoInput = document.getElementById('logo-input');
  var logoPreview = document.getElementById('logo-preview');
  if (logoInput && boot.canWrite) {
    logoInput.addEventListener('change', async function (e) {
      var f = e.target.files && e.target.files[0];
      if (!f) return;
      if (logoPreview) {
        logoPreview.src = URL.createObjectURL(f);
        logoPreview.style.display = 'block';
      }
      var fd = new FormData();
      fd.append('logo', f);
      if (window.UploadBar) UploadBar.show('Uploading logo…');
      var res = await apiUpload(boot.logoUrl, fd, {
        onProgress: function (pct, loaded, total) {
          if (!window.UploadBar) return;
          var meta = total ? Math.round(loaded / 1024) + ' / ' + Math.round(total / 1024) + ' KB' : '';
          UploadBar.set(pct, meta);
        }
      });
      if (window.UploadBar) UploadBar.hide();
      toast(res.message || (res.ok ? 'Logo saved' : 'Failed'), !!res.ok);
      if (res.ok && res.logoUrl && logoPreview) logoPreview.src = res.logoUrl;
    });
  }

  async function loadDistricts(stateId, selected) {
    var sel = document.getElementById('os-district');
    if (!sel) return;
    sel.innerHTML = '<option value="">— Select —</option>';
    if (!stateId) return;
    var url = boot.districtsUrl + '/' + encodeURIComponent(stateId);
    try {
      var res = await fetch(url, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
      var data = await res.json();
      var rows = (data && data.rows) || (data && data.data) || [];
      rows.forEach(function (r) {
        var id = String(r.id);
        var opt = document.createElement('option');
        opt.value = id;
        opt.textContent = r.name;
        if (selected && selected === id) opt.selected = true;
        sel.appendChild(opt);
      });
    } catch (err) {}
  }

  var stateSel = document.getElementById('os-state');
  var distSel = document.getElementById('os-district');
  if (stateSel && distSel) {
    var selected = distSel.getAttribute('data-selected') || '';
    if (stateSel.value) loadDistricts(stateSel.value, selected);
    stateSel.addEventListener('change', function () {
      loadDistricts(stateSel.value, '');
    });
  }
})();
