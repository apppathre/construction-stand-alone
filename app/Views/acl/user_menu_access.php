<?= $this->extend('layouts/portal') ?>

<?= $this->section('content') ?>
<?php $canWrite = ! empty($canWrite); ?>
<div class="form-callout" role="note">
    <p class="form-callout__title"><i class="bi bi-person-check"></i> User Menu Access</p>
    <p class="muted--tight">Assign role packs per user. Use <strong>Role-based auto allocation</strong> for defaults applied when a user is created or their job role changes.</p>
</div>

<div class="card-panel">
    <div class="toolbar">
        <strong><i class="bi bi-person-check"></i> User ↔ group mapping</strong>
        <span style="flex:1"></span>
        <?php if ($canWrite): ?>
        <button type="button" class="btn-gold" id="openAutoAlloc"><i class="bi bi-magic"></i> Role-based auto allocation</button>
        <?php endif; ?>
    </div>
    <div class="table-wrap">
        <table class="data" id="userAccessTable">
            <thead><tr><th>#</th><th>User</th><th>Job role</th><th>Allocated packs</th><th></th></tr></thead>
            <tbody></tbody>
        </table>
    </div>
</div>

<dialog id="userAllocDialog" style="border:0;border-radius:.75rem;padding:0;max-width:32rem;width:calc(100% - 2rem)">
    <form id="userAllocForm" method="dialog" style="padding:1rem 1.1rem">
        <input type="hidden" id="userAllocUserId">
        <h3 style="margin:0 0 .75rem">Assign menu packs</h3>
        <label class="field"><span class="field-label">User</span><input type="text" id="userAllocUserName" readonly></label>
        <label class="field"><span class="field-label">Job role</span><input type="text" id="userAllocUserRole" readonly></label>
        <div class="field" style="margin-top:.5rem">
            <span class="field-label">Menu packs</span>
            <div id="userGroupChecks" style="display:flex;flex-wrap:wrap;gap:.4rem;margin-top:.35rem"></div>
        </div>
        <div style="display:flex;gap:.5rem;justify-content:flex-end;margin-top:1rem">
            <button type="button" class="btn-lite" id="userAllocCancel">Cancel</button>
            <?php if ($canWrite): ?><button type="submit" class="btn-gold">Save</button><?php endif; ?>
        </div>
    </form>
</dialog>

<dialog id="autoAllocDialog" style="border:0;border-radius:.75rem;padding:0;max-width:36rem;width:calc(100% - 2rem)">
    <div style="padding:1rem 1.1rem">
        <h3 style="margin:0 0 .5rem"><i class="bi bi-magic"></i> Role-based auto allocation</h3>
        <p class="muted" style="margin:0 0 .75rem">Applied when a user is saved without packs, or when their job role changes.</p>
        <table class="data" id="autoAllocTable">
            <thead><tr><th>Job role</th><th>Auto packs</th><th></th></tr></thead>
            <tbody></tbody>
        </table>
        <div style="display:flex;justify-content:flex-end;margin-top:.75rem">
            <button type="button" class="btn-lite" id="autoAllocClose">Close</button>
        </div>
    </div>
</dialog>

<dialog id="autoEditDialog" style="border:0;border-radius:.75rem;padding:0;max-width:28rem;width:calc(100% - 2rem)">
    <form id="autoEditForm" method="dialog" style="padding:1rem 1.1rem">
        <input type="hidden" id="autoRoleCode">
        <h3 style="margin:0 0 .75rem">Edit auto packs</h3>
        <p id="autoRoleLabel" class="muted"></p>
        <div id="autoGroupChecks" style="display:flex;flex-wrap:wrap;gap:.4rem;margin-top:.35rem"></div>
        <div style="display:flex;gap:.5rem;justify-content:flex-end;margin-top:1rem">
            <button type="button" class="btn-lite" id="autoEditCancel">Cancel</button>
            <button type="submit" class="btn-gold">Save</button>
        </div>
    </form>
</dialog>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script>
(function () {
  var canWrite = <?= $canWrite ? 'true' : 'false' ?>;
  var users = [], groupOpts = [], auto = [], jobRoles = {};

  function checksHtml(container, selectedIds) {
    var sel = {};
    (selectedIds || []).forEach(function (id) { sel[String(id)] = true; });
    var html = '';
    groupOpts.forEach(function (g) {
      html += '<label style="display:inline-flex;align-items:center;gap:.3rem;border:1px solid #e2e8f0;border-radius:999px;padding:.2rem .55rem;font-size:.85rem">'
        + '<input type="checkbox" value="'+g.id+'"'+(sel[String(g.id)]?' checked':'')+(canWrite?'':' disabled')+'> '+esc(g.name)+'</label>';
    });
    document.querySelector(container).innerHTML = html || '<span class="muted">No active packs.</span>';
  }

  function renderUsers() {
    var html = '';
    users.forEach(function (u, i) {
      var packs = (u.groups || []).map(function (g) { return esc(g.name); }).join(', ') || '<span class="muted">None</span>';
      html += '<tr><td>'+(i+1)+'</td><td><strong>'+esc(u.name)+'</strong><br><small class="muted">'+esc(u.email)+'</small></td>'
        + '<td>'+esc(jobRoles[u.role] || u.role)+'</td><td>'+packs+'</td><td>'
        + (canWrite ? '<button type="button" class="btn-lite btn-assign" data-i="'+i+'">Assign</button>' : '')
        + '</td></tr>';
    });
    document.querySelector('#userAccessTable tbody').innerHTML = html || '<tr><td colspan="5" class="muted">No users.</td></tr>';
  }

  function renderAuto() {
    var html = '';
    auto.forEach(function (row, i) {
      var packs = (row.groups || []).map(function (g) { return esc(g.name); }).join(', ') || '<span class="muted">None</span>';
      html += '<tr><td>'+esc(row.role_name)+'</td><td>'+packs+'</td><td>'
        + (canWrite ? '<button type="button" class="btn-lite btn-auto-edit" data-i="'+i+'">Edit</button>' : '')
        + '</td></tr>';
    });
    document.querySelector('#autoAllocTable tbody').innerHTML = html;
  }

  async function load() {
    var res = await apiGet(<?= json_encode(site_url('userMenuAccess/data')) ?>);
    if (!res || !res.ok) return;
    users = res.users || [];
    groupOpts = (res.groups || []).filter(function (g) { return g.is_active !== 0; }).map(function (g) {
      return { id: g.id, name: g.name };
    });
    auto = res.auto || [];
    jobRoles = res.job_roles || {};
    renderUsers(); renderAuto();
  }

  document.getElementById('userAccessTable').addEventListener('click', function (e) {
    var btn = e.target.closest('.btn-assign');
    if (!btn) return;
    var u = users[Number(btn.getAttribute('data-i'))];
    if (!u) return;
    document.getElementById('userAllocUserId').value = u.id;
    document.getElementById('userAllocUserName').value = u.name + ' (' + u.email + ')';
    document.getElementById('userAllocUserRole').value = jobRoles[u.role] || u.role;
    checksHtml('#userGroupChecks', (u.groups || []).map(function (g) { return g.id; }));
    document.getElementById('userAllocDialog').showModal();
  });

  document.getElementById('userAllocCancel').addEventListener('click', function () {
    document.getElementById('userAllocDialog').close();
  });
  document.getElementById('userAllocForm').addEventListener('submit', async function (e) {
    e.preventDefault();
    var ids = [];
    document.querySelectorAll('#userGroupChecks input:checked').forEach(function (cb) { ids.push(cb.value); });
    var res = await apiPost(<?= json_encode(site_url('userMenuAccess/saveUser')) ?>, {
      user_id: document.getElementById('userAllocUserId').value,
      group_ids: ids.join(',')
    });
    if (res && res.ok) {
      users = res.users || users;
      renderUsers();
      document.getElementById('userAllocDialog').close();
      toast(res.message || 'Saved', true);
    } else toast((res && res.message) || 'Save failed', false);
  });

  var openAuto = document.getElementById('openAutoAlloc');
  if (openAuto) openAuto.addEventListener('click', function () {
    document.getElementById('autoAllocDialog').showModal();
  });
  document.getElementById('autoAllocClose').addEventListener('click', function () {
    document.getElementById('autoAllocDialog').close();
  });
  document.getElementById('autoAllocTable').addEventListener('click', function (e) {
    var btn = e.target.closest('.btn-auto-edit');
    if (!btn) return;
    var row = auto[Number(btn.getAttribute('data-i'))];
    if (!row) return;
    document.getElementById('autoRoleCode').value = row.role_code;
    document.getElementById('autoRoleLabel').textContent = row.role_name;
    checksHtml('#autoGroupChecks', (row.groups || []).map(function (g) { return g.id; }));
    document.getElementById('autoEditDialog').showModal();
  });
  document.getElementById('autoEditCancel').addEventListener('click', function () {
    document.getElementById('autoEditDialog').close();
  });
  document.getElementById('autoEditForm').addEventListener('submit', async function (e) {
    e.preventDefault();
    var ids = [];
    document.querySelectorAll('#autoGroupChecks input:checked').forEach(function (cb) { ids.push(cb.value); });
    var res = await apiPost(<?= json_encode(site_url('userMenuAccess/saveAuto')) ?>, {
      role_code: document.getElementById('autoRoleCode').value,
      group_ids: ids.join(',')
    });
    if (res && res.ok) {
      auto = res.auto || auto;
      renderAuto();
      document.getElementById('autoEditDialog').close();
      toast(res.message || 'Saved', true);
    } else toast((res && res.message) || 'Save failed', false);
  });

  load();
})();
</script>
<?= $this->endSection() ?>
