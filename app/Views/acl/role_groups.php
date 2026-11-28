<?= $this->extend('layouts/portal') ?>

<?= $this->section('head') ?>
<style>
.rmg-shell{display:grid;grid-template-columns:minmax(280px,1fr) minmax(320px,1.2fr);gap:1rem;align-items:start}
@media(max-width:960px){.rmg-shell{grid-template-columns:1fr}}
.rmg-menu-scroll{max-height:28rem;overflow:auto;border:1px solid var(--line,#e7ebf3);border-radius:.6rem;padding:.5rem .65rem;background:#fff}
.rmg-node{display:flex;align-items:center;gap:.5rem;padding:.28rem 0;flex-wrap:wrap}
.rmg-node-check{display:flex;align-items:center;gap:.4rem;flex:1 1 auto;min-width:10rem;cursor:pointer}
.rmg-access-select{width:7.5rem;font-size:.85rem}
.rmg-level-chip{font-size:.65rem;font-weight:700;padding:.1rem .35rem;border-radius:.3rem;background:#eef2ff;color:#3730a3}
.rmg-pad-1{padding-left:1rem}.rmg-pad-2{padding-left:2rem}.rmg-pad-3{padding-left:3rem}
.rmg-tools{display:flex;flex-wrap:wrap;gap:.5rem;margin-bottom:.5rem;align-items:end}
.rmg-tools .field{margin:0;flex:1 1 10rem}
.rmg-group-row{cursor:pointer}.rmg-group-row.is-on{background:#f0f7ff}
</style>
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<?php $canWrite = ! empty($canWrite); ?>
<div class="form-callout" role="note">
    <p class="form-callout__title"><i class="bi bi-shield-lock"></i> Role menu groups</p>
    <p class="muted--tight">Create access packs, tick menus, and set View / Add / Edit / Delete. Assign packs to users on <a href="<?= site_url('userMenuAccess') ?>">User Menu Access</a>.</p>
</div>

<div class="rmg-shell">
    <div class="card-panel">
        <div class="toolbar"><strong><i class="bi bi-collection"></i> Groups</strong></div>
        <label class="field" style="margin:.5rem 0">
            <span class="field-label">Filter</span>
            <input type="search" id="rmgSearch" placeholder="Search group…" autocomplete="off">
        </label>
        <div class="table-wrap">
            <table class="data" id="groupTable">
                <thead><tr><th>Name</th><th>Menus</th><th>Status</th></tr></thead>
                <tbody></tbody>
            </table>
        </div>
    </div>

    <div class="card-panel">
        <div class="toolbar">
            <strong><i class="bi bi-shield-lock"></i> Pack editor</strong>
            <?php if ($canWrite): ?>
                <span style="flex:1"></span>
                <button type="button" class="btn-lite" id="btnNewGroup"><i class="bi bi-plus"></i> New</button>
            <?php endif; ?>
        </div>
        <form id="groupForm" autocomplete="off">
            <input type="hidden" name="group_id" id="group_id" value="0">
            <input type="hidden" name="selected_menu" id="selected_menu">
            <input type="hidden" name="selected_access" id="selected_access">
            <div class="form-grid" style="grid-template-columns:1fr 1fr;gap:.75rem">
                <label class="field"><span class="field-label">Name</span><input name="name" id="group_name" required maxlength="100" <?= $canWrite ? '' : 'readonly' ?>></label>
                <label class="field"><span class="field-label">Remark</span><input name="remark" id="group_remark" maxlength="200" <?= $canWrite ? '' : 'readonly' ?>></label>
            </div>
            <div class="rmg-tools">
                <label class="field"><span class="field-label">Search menu</span><input type="search" id="menuFilterSearch" placeholder="Filter tree…" autocomplete="off"></label>
                <label style="display:flex;align-items:center;gap:.35rem;margin-bottom:.35rem">
                    <input type="checkbox" id="showSelectedOnly"><span>Selected only</span>
                </label>
            </div>
            <div id="manipulateMenu" class="rmg-menu-scroll" aria-label="Menu tree"></div>
            <?php if ($canWrite): ?>
            <div class="form-actions" style="margin-top:.75rem;display:flex;gap:.5rem">
                <button class="btn-gold" type="submit"><i class="bi bi-check2"></i> Save group</button>
                <button class="btn-lite" type="button" id="btnResetGroup">Reset</button>
            </div>
            <?php endif; ?>
        </form>
    </div>
</div>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script>
(function () {
  var canWrite = <?= $canWrite ? 'true' : 'false' ?>;
  var menuList = [], groups = [], maps = {}, selectedId = 0;

  function accessSelect(id, val) {
    var opts = [[1,'View'],[2,'Add'],[3,'Edit'],[4,'Delete']];
    var s = '<select class="rmg-access-select" data-access="'+id+'"'+(canWrite?'':' disabled')+'>';
    opts.forEach(function (o) {
      s += '<option value="'+o[0]+'"'+(Number(val)===o[0]?' selected':'')+'>'+o[1]+'</option>';
    });
    return s + '</select>';
  }

  function applyMenuFilters() {
    var q = (document.getElementById('menuFilterSearch').value || '').toLowerCase().trim();
    var only = document.getElementById('showSelectedOnly').checked;
    document.querySelectorAll('#manipulateMenu [data-menu-node]').forEach(function (n) {
      var name = String(n.getAttribute('data-menu-name') || '');
      var checked = n.querySelector('.rmg-cb') && n.querySelector('.rmg-cb').checked;
      n.hidden = !((!q || name.indexOf(q) !== -1) && (!only || checked));
    });
  }

  function renderTree() {
    var html = '';
    menuList.forEach(function (m) {
      var depth = Number(m.menuLevel) || 0;
      var pad = depth > 0 ? (' rmg-pad-'+Math.min(depth,3)) : '';
      var checked = maps[m.menuId] > 0;
      var level = maps[m.menuId] || 1;
      html += '<div class="rmg-node'+pad+'" data-menu-node="1" data-menu-id="'+m.menuId+'" data-menu-name="'+esc((m.menuName||'').toLowerCase())+'">'
        + '<span class="rmg-level-chip">L'+depth+'</span>'
        + '<label class="rmg-node-check"><input type="checkbox" class="rmg-cb" data-id="'+m.menuId+'"'+(checked?' checked':'')+(canWrite?'':' disabled')+'>'
        + '<span><i class="bi '+esc(m.menuIcon||'bi-circle')+'"></i> '+esc(m.menuName)+'</span></label>'
        + '<span class="rmg-access-slot" data-slot="'+m.menuId+'">'+(checked ? accessSelect(m.menuId, level) : '')+'</span></div>';
    });
    document.getElementById('manipulateMenu').innerHTML = html || '<p class="muted">No menus.</p>';
    applyMenuFilters();
  }

  function renderGroups() {
    var q = (document.getElementById('rmgSearch').value || '').toLowerCase();
    var html = '';
    groups.forEach(function (g) {
      if (q && (g.name + ' ' + (g.remark || '')).toLowerCase().indexOf(q) === -1) return;
      html += '<tr class="rmg-group-row'+(g.id===selectedId?' is-on':'')+'" data-id="'+g.id+'">'
        + '<td><strong>'+esc(g.name)+'</strong>'+(g.protected?' <span class="badge">ADMIN</span>':'')
        + '<br><small class="muted">'+esc(g.remark||'')+'</small></td>'
        + '<td>'+g.menu_count+'</td><td>'+(g.is_active? 'Active':'Inactive');
      if (canWrite && !g.protected) {
        html += ' <button type="button" class="btn-lite rmg-toggle" data-id="'+g.id+'" data-on="'+(g.is_active?0:1)+'">'
          +(g.is_active?'Disable':'Enable')+'</button>';
      }
      html += '</td></tr>';
    });
    document.querySelector('#groupTable tbody').innerHTML = html || '<tr><td colspan="3" class="muted">No groups.</td></tr>';
  }

  function collectSelection() {
    var menus = [], access = [];
    document.querySelectorAll('#manipulateMenu .rmg-cb:checked').forEach(function (cb) {
      var id = cb.getAttribute('data-id');
      menus.push(id);
      var sel = document.querySelector('[data-access="'+id+'"]');
      access.push(sel ? sel.value : '1');
    });
    document.getElementById('selected_menu').value = menus.join(',');
    document.getElementById('selected_access').value = access.join(',');
  }

  function resetForm() {
    selectedId = 0; maps = {};
    document.getElementById('group_id').value = 0;
    document.getElementById('group_name').value = '';
    document.getElementById('group_remark').value = '';
    renderGroups(); renderTree();
  }

  async function loadGroup(id) {
    var res = await apiPost(<?= json_encode(site_url('roleGroups/detail')) ?>, { group_id: id });
    if (!res || !res.ok) return;
    selectedId = res.group.id;
    document.getElementById('group_id').value = res.group.id;
    document.getElementById('group_name').value = res.group.name;
    document.getElementById('group_remark').value = res.group.remark || '';
    maps = res.maps || {};
    renderGroups(); renderTree();
  }

  async function loadAll() {
    var res = await apiGet(<?= json_encode(site_url('roleGroups/list')) ?>);
    if (!res || !res.ok) return;
    menuList = res.menuList || [];
    groups = res.groups || [];
    renderGroups(); renderTree();
  }

  document.getElementById('groupTable').addEventListener('click', function (e) {
    var toggle = e.target.closest('.rmg-toggle');
    if (toggle) {
      e.stopPropagation();
      apiPost(<?= json_encode(site_url('roleGroups/status')) ?>, {
        group_id: toggle.getAttribute('data-id'),
        is_active: toggle.getAttribute('data-on')
      }).then(function (res) {
        if (res && res.ok) { groups = res.groups || groups; renderGroups(); }
        else toast((res && res.message) || 'Failed', false);
      });
      return;
    }
    var row = e.target.closest('.rmg-group-row');
    if (row) loadGroup(Number(row.getAttribute('data-id')));
  });

  document.getElementById('manipulateMenu').addEventListener('change', function (e) {
    if (!e.target.classList.contains('rmg-cb')) return;
    var id = e.target.getAttribute('data-id');
    var slot = document.querySelector('[data-slot="'+id+'"]');
    if (slot) slot.innerHTML = e.target.checked ? accessSelect(id, 1) : '';
    applyMenuFilters();
  });

  document.getElementById('menuFilterSearch').addEventListener('input', applyMenuFilters);
  document.getElementById('showSelectedOnly').addEventListener('change', applyMenuFilters);
  document.getElementById('rmgSearch').addEventListener('input', renderGroups);
  var btnNew = document.getElementById('btnNewGroup');
  if (btnNew) btnNew.addEventListener('click', resetForm);
  var btnReset = document.getElementById('btnResetGroup');
  if (btnReset) btnReset.addEventListener('click', function () {
    if (selectedId) loadGroup(selectedId); else resetForm();
  });

  document.getElementById('groupForm').addEventListener('submit', async function (e) {
    e.preventDefault();
    if (!canWrite) return;
    collectSelection();
    var res = await apiPost(<?= json_encode(site_url('roleGroups/save')) ?>, {
      group_id: document.getElementById('group_id').value,
      name: document.getElementById('group_name').value,
      remark: document.getElementById('group_remark').value,
      selected_menu: document.getElementById('selected_menu').value,
      selected_access: document.getElementById('selected_access').value
    });
    if (res && res.ok) {
      groups = res.groups || groups;
      if (res.id) selectedId = res.id;
      document.getElementById('group_id').value = selectedId;
      renderGroups();
      toast(res.message || 'Saved', true);
    } else toast((res && res.message) || 'Save failed', false);
  });

  loadAll();
})();
</script>
<?= $this->endSection() ?>
