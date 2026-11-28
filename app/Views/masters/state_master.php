<?= $this->extend('layouts/portal') ?>

<?= $this->section('head') ?>
<link rel="stylesheet" href="<?= base_url('assets/css/state-master.css') ?>?v=<?= @filemtime(FCPATH . 'assets/css/state-master.css') ?>">
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<?php
$tab      = $tab ?? 'states';
$canWrite = ! empty($canWrite);
$canDelete= ! empty($canDelete);
?>
<div class="sm-shell">
    <div class="sm-banner">
        <strong>State Master</strong>
        <p>Combined State · District hub (CSO pattern). Seeded geography stays; edit here when needed.</p>
    </div>

    <div class="sm-tabs" role="tablist">
        <button type="button" class="sm-tab<?= $tab === 'states' ? ' is-on' : '' ?>" data-sm-tab="states">States</button>
        <button type="button" class="sm-tab<?= $tab === 'districts' ? ' is-on' : '' ?>" data-sm-tab="districts">Districts</button>
    </div>

    <section class="sm-pane page-panel<?= $tab === 'states' ? ' is-on' : '' ?>" data-sm-pane="states" <?= $tab !== 'states' ? 'hidden' : '' ?>>
        <div class="sm-pane__head">
            <div><h2>States</h2><p>GST state codes (01–37).</p></div>
            <?php if ($canWrite): ?>
                <button type="button" class="btn-gold" id="st-add"><i class="bi bi-plus-lg"></i> Add</button>
            <?php endif; ?>
        </div>
        <div class="sm-toolbar">
            <input type="search" id="st-q" class="sm-input" placeholder="Search state…">
            <select id="st-status" class="sm-input"><option value="1">Active</option><option value="0">Inactive</option><option value="">All</option></select>
        </div>
        <div class="sm-table-wrap">
            <table class="sm-table"><thead><tr><th>#</th><th>State</th><th>GST</th><th>Alpha</th><th>Status</th><th></th></tr></thead>
                <tbody id="st-body"><tr><td colspan="6" class="muted">Loading…</td></tr></tbody>
            </table>
        </div>
    </section>

    <section class="sm-pane page-panel<?= $tab === 'districts' ? ' is-on' : '' ?>" data-sm-pane="districts" <?= $tab !== 'districts' ? 'hidden' : '' ?>>
        <div class="sm-pane__head">
            <div><h2>Districts</h2><p>Under a state.</p></div>
            <?php if ($canWrite): ?>
                <button type="button" class="btn-gold" id="di-add"><i class="bi bi-plus-lg"></i> Add</button>
            <?php endif; ?>
        </div>
        <div class="sm-toolbar">
            <select id="di-state" class="sm-input"><option value="">All states</option></select>
            <input type="search" id="di-q" class="sm-input" placeholder="Search district…">
            <select id="di-status" class="sm-input"><option value="1">Active</option><option value="0">Inactive</option><option value="">All</option></select>
        </div>
        <div class="sm-table-wrap">
            <table class="sm-table"><thead><tr><th>#</th><th>District</th><th>State</th><th>Code</th><th>Status</th><th></th></tr></thead>
                <tbody id="di-body"><tr><td colspan="6" class="muted">Loading…</td></tr></tbody>
            </table>
        </div>
    </section>
</div>

<dialog id="st-dialog" class="sm-dialog">
    <form method="post" id="st-form" class="sm-dialog__card">
        <?= csrf_field() ?>
        <header><strong id="st-title">Add State</strong><button type="button" data-sm-close aria-label="Close"><i class="bi bi-x-lg"></i></button></header>
        <div class="sm-dialog__body">
            <input type="hidden" name="id" id="st-id">
            <label class="field"><span>Name</span><input name="name" id="st-name" required maxlength="80"></label>
            <label class="field"><span>GST code</span><input name="code" id="st-code" required maxlength="2" inputmode="numeric" placeholder="33"></label>
            <label class="field"><span>Alpha</span><input name="alpha" id="st-alpha" maxlength="8" class="text-uppercase" placeholder="TN"></label>
            <label class="field field--check"><input type="checkbox" name="is_active" id="st-active" value="1" checked> Active</label>
        </div>
        <footer>
            <button type="button" class="btn-lite" data-sm-close>Cancel</button>
            <button type="submit" class="btn-gold">Save</button>
        </footer>
    </form>
</dialog>

<dialog id="di-dialog" class="sm-dialog">
    <form method="post" id="di-form" class="sm-dialog__card">
        <?= csrf_field() ?>
        <header><strong id="di-title">Add District</strong><button type="button" data-sm-close aria-label="Close"><i class="bi bi-x-lg"></i></button></header>
        <div class="sm-dialog__body">
            <input type="hidden" name="id" id="di-id">
            <label class="field"><span>State</span><select name="state_id" id="di-state-id" required><option value="">— Select —</option></select></label>
            <label class="field"><span>Name</span><input name="name" id="di-name" required maxlength="80"></label>
            <label class="field"><span>Code</span><input name="code" id="di-code" maxlength="10" class="text-uppercase"></label>
            <label class="field field--check"><input type="checkbox" name="is_active" id="di-active" value="1" checked> Active</label>
        </div>
        <footer>
            <button type="button" class="btn-lite" data-sm-close>Cancel</button>
            <button type="submit" class="btn-gold">Save</button>
        </footer>
    </form>
</dialog>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script>
(function () {
  var CFG = {
    canWrite: <?= $canWrite ? 'true' : 'false' ?>,
    canDelete: <?= $canDelete ? 'true' : 'false' ?>,
    csrfName: <?= json_encode(csrf_token()) ?>,
    csrfHash: <?= json_encode(csrf_hash()) ?>,
    statesData: <?= json_encode(site_url('stateMaster/states/data')) ?>,
    districtsData: <?= json_encode(site_url('stateMaster/districts/data')) ?>,
    saveState: <?= json_encode(site_url('stateMaster/states')) ?>,
    saveDistrict: <?= json_encode(site_url('stateMaster/districts')) ?>,
    toggleState: <?= json_encode(site_url('stateMaster/states/status')) ?>,
    toggleDistrict: <?= json_encode(site_url('stateMaster/districts/status')) ?>,
    deleteState: <?= json_encode(site_url('stateMaster/states/delete')) ?>,
    deleteDistrict: <?= json_encode(site_url('stateMaster/districts/delete')) ?>
  };

  function post(url, data) {
    var fd = new FormData();
    Object.keys(data || {}).forEach(function (k) { fd.append(k, data[k]); });
    fd.append(CFG.csrfName, CFG.csrfHash);
    return fetch(url, { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' } })
      .then(function (r) { return r.json().then(function (j) { return { ok: r.ok && j.ok !== false, j: j }; }); });
  }
  function get(url, params) {
    var q = new URLSearchParams(params || {});
    return fetch(url + '?' + q.toString(), { credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' } })
      .then(function (r) { return r.json(); });
  }
  function esc(s) {
    return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
      return ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'})[c];
    });
  }
  function badge(on) {
    return on ? '<span class="sm-badge is-on">Active</span>' : '<span class="sm-badge">Inactive</span>';
  }
  function actions(kind, row) {
    var html = '';
    if (CFG.canWrite) {
      html += '<button type="button" class="btn-lite btn-sm" data-edit="' + kind + '" data-id="' + row.id + '">Edit</button> ';
      html += '<button type="button" class="btn-lite btn-sm" data-toggle="' + kind + '" data-id="' + row.id + '">' + (Number(row.is_active) === 1 ? 'Off' : 'On') + '</button> ';
    }
    if (CFG.canDelete) {
      html += '<button type="button" class="btn-lite btn-sm" data-del="' + kind + '" data-id="' + row.id + '">Del</button>';
    }
    return html || '—';
  }

  var stateOptions = [];
  var stateById = {};
  var districtById = {};
  function fillStateSelects() {
    var opts = '<option value="">All states</option>';
    var req = '<option value="">— Select —</option>';
    stateOptions.forEach(function (s) {
      if (Number(s.is_active) !== 1) return;
      opts += '<option value="' + s.id + '">' + esc(s.name) + '</option>';
      req += '<option value="' + s.id + '">' + esc(s.name) + '</option>';
    });
    var diState = document.getElementById('di-state');
    var cur = diState.value;
    diState.innerHTML = opts;
    diState.value = cur;
    document.getElementById('di-state-id').innerHTML = req;
  }

  function loadStates() {
    get(CFG.statesData, { q: document.getElementById('st-q').value, status: document.getElementById('st-status').value })
      .then(function (j) {
        var rows = (j && j.rows) || [];
        stateById = {};
        rows.forEach(function (r) { stateById[r.id] = r; });
        get(CFG.statesData, { status: '1' }).then(function (all) {
          stateOptions = (all && all.rows) || rows;
          fillStateSelects();
        });
        var body = document.getElementById('st-body');
        if (!rows.length) { body.innerHTML = '<tr><td colspan="6" class="muted">No states.</td></tr>'; return; }
        body.innerHTML = rows.map(function (r, i) {
          return '<tr><td>' + (i + 1) + '</td><td>' + esc(r.name) + '</td><td>' + esc(r.code) + '</td><td>' + esc(r.alpha || '') + '</td><td>' + badge(Number(r.is_active) === 1) + '</td><td class="sm-acts">' + actions('st', r) + '</td></tr>';
        }).join('');
      });
  }

  function loadDistricts() {
    get(CFG.districtsData, {
      q: document.getElementById('di-q').value,
      status: document.getElementById('di-status').value,
      state_id: document.getElementById('di-state').value
    }).then(function (j) {
      var rows = (j && j.rows) || [];
      districtById = {};
      rows.forEach(function (r) { districtById[r.id] = r; });
      var body = document.getElementById('di-body');
      if (!rows.length) { body.innerHTML = '<tr><td colspan="6" class="muted">No districts.</td></tr>'; return; }
      body.innerHTML = rows.map(function (r, i) {
        return '<tr><td>' + (i + 1) + '</td><td>' + esc(r.name) + '</td><td>' + esc(r.state_name || '') + '</td><td>' + esc(r.code || '') + '</td><td>' + badge(Number(r.is_active) === 1) + '</td><td class="sm-acts">' + actions('di', r) + '</td></tr>';
      }).join('');
    });
  }

  document.querySelectorAll('[data-sm-tab]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var tab = btn.getAttribute('data-sm-tab');
      document.querySelectorAll('[data-sm-tab]').forEach(function (b) { b.classList.toggle('is-on', b === btn); });
      document.querySelectorAll('[data-sm-pane]').forEach(function (p) {
        var on = p.getAttribute('data-sm-pane') === tab;
        p.hidden = !on;
        p.classList.toggle('is-on', on);
      });
      history.replaceState(null, '', '?tab=' + tab);
      if (tab === 'districts') loadDistricts();
      else loadStates();
    });
  });

  ['st-q','st-status'].forEach(function (id) {
    document.getElementById(id).addEventListener('input', loadStates);
    document.getElementById(id).addEventListener('change', loadStates);
  });
  ['di-q','di-status','di-state'].forEach(function (id) {
    document.getElementById(id).addEventListener('input', loadDistricts);
    document.getElementById(id).addEventListener('change', loadDistricts);
  });

  function openDialog(el) { if (el.showModal) el.showModal(); else el.setAttribute('open', 'open'); }
  function closeDialog(el) { if (el.close) el.close(); else el.removeAttribute('open'); }
  document.querySelectorAll('[data-sm-close]').forEach(function (b) {
    b.addEventListener('click', function () { closeDialog(b.closest('dialog')); });
  });

  document.getElementById('st-add')?.addEventListener('click', function () {
    document.getElementById('st-title').textContent = 'Add State';
    document.getElementById('st-form').reset();
    document.getElementById('st-id').value = '';
    document.getElementById('st-active').checked = true;
    openDialog(document.getElementById('st-dialog'));
  });
  document.getElementById('di-add')?.addEventListener('click', function () {
    fillStateSelects();
    document.getElementById('di-title').textContent = 'Add District';
    document.getElementById('di-form').reset();
    document.getElementById('di-id').value = '';
    document.getElementById('di-active').checked = true;
    var filterState = document.getElementById('di-state').value;
    if (filterState) document.getElementById('di-state-id').value = filterState;
    openDialog(document.getElementById('di-dialog'));
  });

  document.getElementById('st-form').addEventListener('submit', function (e) {
    e.preventDefault();
    var fd = new FormData(e.target);
    if (!fd.get('is_active')) fd.set('is_active', '0');
    fetch(CFG.saveState, { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' } })
      .then(function (r) { return r.json().then(function (j) { return { ok: r.ok && j.ok !== false, j: j }; }); })
      .then(function (res) {
        alert((res.j && res.j.message) || (res.ok ? 'Saved.' : 'Failed.'));
        if (res.ok) { closeDialog(document.getElementById('st-dialog')); loadStates(); }
      });
  });
  document.getElementById('di-form').addEventListener('submit', function (e) {
    e.preventDefault();
    var fd = new FormData(e.target);
    if (!fd.get('is_active')) fd.set('is_active', '0');
    fetch(CFG.saveDistrict, { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' } })
      .then(function (r) { return r.json().then(function (j) { return { ok: r.ok && j.ok !== false, j: j }; }); })
      .then(function (res) {
        alert((res.j && res.j.message) || (res.ok ? 'Saved.' : 'Failed.'));
        if (res.ok) { closeDialog(document.getElementById('di-dialog')); loadDistricts(); }
      });
  });

  document.addEventListener('click', function (e) {
    var edit = e.target.closest('[data-edit]');
    var tog = e.target.closest('[data-toggle]');
    var del = e.target.closest('[data-del]');
    if (edit) {
      var id = edit.getAttribute('data-id');
      if (edit.getAttribute('data-edit') === 'st') {
        var row = stateById[id];
        if (!row) return;
        document.getElementById('st-title').textContent = 'Edit State';
        document.getElementById('st-id').value = row.id;
        document.getElementById('st-name').value = row.name || '';
        document.getElementById('st-code').value = row.code || '';
        document.getElementById('st-alpha').value = row.alpha || '';
        document.getElementById('st-active').checked = Number(row.is_active) === 1;
        openDialog(document.getElementById('st-dialog'));
      } else {
        var drow = districtById[id];
        if (!drow) return;
        fillStateSelects();
        document.getElementById('di-title').textContent = 'Edit District';
        document.getElementById('di-id').value = drow.id;
        document.getElementById('di-state-id').value = drow.state_id || '';
        document.getElementById('di-name').value = drow.name || '';
        document.getElementById('di-code').value = drow.code || '';
        document.getElementById('di-active').checked = Number(drow.is_active) === 1;
        openDialog(document.getElementById('di-dialog'));
      }
    }
    if (tog) {
      var kind = tog.getAttribute('data-toggle');
      var url = kind === 'st' ? CFG.toggleState : CFG.toggleDistrict;
      post(url, { id: tog.getAttribute('data-id') }).then(function (res) {
        if (!res.ok) alert((res.j && res.j.message) || 'Failed');
        if (kind === 'st') loadStates(); else loadDistricts();
      });
    }
    if (del) {
      if (!confirm('Delete this record? If in use it will be deactivated.')) return;
      var kind2 = del.getAttribute('data-del');
      var url2 = kind2 === 'st' ? CFG.deleteState : CFG.deleteDistrict;
      post(url2, { id: del.getAttribute('data-id') }).then(function (res) {
        alert((res.j && res.j.message) || (res.ok ? 'Done.' : 'Failed.'));
        if (kind2 === 'st') loadStates(); else loadDistricts();
      });
    }
  });

  loadStates();
  if (<?= json_encode($tab) ?> === 'districts') loadDistricts();
})();
</script>
<?= $this->endSection() ?>
