<?= $this->extend('layouts/portal') ?>

<?= $this->section('head') ?>
<link rel="stylesheet" href="<?= base_url('assets/css/manage-menu.css') ?>?v=<?= @filemtime(FCPATH . 'assets/css/manage-menu.css') ?>">
<?= $this->endSection() ?>

<?= $this->section('actions') ?>
<?php if (! empty($canWrite)): ?>
<button type="button" class="btn-lite" id="btnSortMode" data-sort-active="false"><i class="bi bi-arrows-move"></i> Enable sort</button>
<button type="button" class="btn-gold" id="btnAddMenu"><i class="bi bi-plus-lg"></i> Add menu</button>
<?php endif; ?>
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<?php $canWrite = ! empty($canWrite); $modules = $modules ?? []; ?>
<div class="form-callout" role="note">
    <p class="form-callout__title"><i class="bi bi-info-circle"></i> Menu setup tips</p>
    <p>Change name, parent, position, and enable/disable freely. Access levels (View / Add / Edit / Delete) are set on <strong><a href="<?= site_url('roleGroups') ?>">Role Menu Groups</a></strong>, not as separate menus — same pattern as ERP Manage Menu.</p>
    <p class="form-callout__more">Pick icons from the grid on Add/Edit — they show in the sidebar and this tree. Use <strong>Enable sort</strong> to drag-reorder siblings. Level chips collapse branch depth.</p>
</div>

<div class="menu-sort-hint" id="sortHint" role="status">
    <strong>Sort mode:</strong> Drag a row onto another row at the <em>same level under the same parent</em>. Drop above or below the target. Up/down arrows also work when sort mode is off.
</div>

<div class="level-wrap" id="levelFilters" aria-label="Collapse menu levels">
    <div class="level-card" role="button" tabindex="0" data-level="0" title="Collapse / expand base menus">
        <span class="badge">BM</span>
        <div class="level-caption"><strong>Base</strong><div>Level 0</div></div>
    </div>
    <div class="level-card" role="button" tabindex="0" data-level="1" title="Collapse / expand 1st level">
        <span class="badge">L1</span>
        <div class="level-caption"><strong>1st level</strong><div>Children</div></div>
    </div>
    <div class="level-card" role="button" tabindex="0" data-level="2" title="Collapse / expand 2nd level">
        <span class="badge">L2</span>
        <div class="level-caption"><strong>2nd level</strong><div>Nested</div></div>
    </div>
    <div class="level-card" role="button" tabindex="0" data-level="3" title="Collapse / expand 3rd level">
        <span class="badge">L3</span>
        <div class="level-caption"><strong>3rd level</strong><div>Deep</div></div>
    </div>
</div>

<div class="page-panel">
    <div class="page-panel__head">
        <div>
            <h2><i class="bi bi-diagram-3"></i> Menu tree</h2>
            <p>Enable sort to drag-reorder siblings. Level chips collapse that branch depth.</p>
        </div>
    </div>
    <div class="page-panel__body--flush">
        <div class="menu-tree" id="menuTreeHost">
            <p class="muted cell-empty">Loading menus…</p>
        </div>
    </div>
</div>

<dialog id="menuDialog" class="ui-kit-modal is-lg">
    <form class="ui-kit-modal__card is-lg" id="menuForm" action="#" method="post">
        <header class="ui-kit-modal__head">
            <div>
                <div class="ui-kit-eyebrow">Menu</div>
                <h2 id="menuModalTitle">Add menu</h2>
            </div>
            <button type="button" class="ui-kit-icon-btn" id="menuClose" aria-label="Close"><i class="bi bi-x-lg"></i></button>
        </header>
        <div class="ui-kit-modal__body">
            <div class="modal-grid">
                <input type="hidden" name="menuId" id="menuId" value="">
                <label class="field form-span"><span class="field-label">Name</span><input name="menuName" id="menuName" required maxlength="120" placeholder="e.g. Dashboard"></label>
                <label class="field"><span class="field-label">Level</span>
                    <select name="menuLevel" id="menuLevel">
                        <option value="0">0 · Base</option>
                        <option value="1">1</option>
                        <option value="2">2</option>
                        <option value="3">3</option>
                    </select>
                </label>
                <label class="field"><span class="field-label">Parent menu</span>
                    <select name="menuMappedUnder" id="menuMappedUnder">
                        <option value="0">— Base (no parent) —</option>
                    </select>
                </label>
                <label class="field"><span class="field-label">Controller / route</span>
                    <input name="menuController" id="menuController" required maxlength="80" placeholder="dashboard">
                </label>
                <div class="field form-span icon-pick" id="menuIconPick" data-icon-pick>
                    <span class="field-label">Icon</span>
                    <div class="icon-pick__bar">
                        <span class="icon-pick__preview-wrap" title="Selected icon"><i class="bi bi-circle" data-icon-preview id="menuIconPreview"></i></span>
                        <input type="search" class="ui-kit-input" data-icon-search id="menuIconSearch" placeholder="Search icons…" autocomplete="off">
                        <input type="hidden" name="menuIcon" id="menuIcon" data-icon-input value="bi-circle">
                    </div>
                    <div class="icon-pick__grid" data-icon-grid id="menuIconGrid" role="listbox" aria-label="Menu icons"></div>
                    <p class="muted form-msg">Pick a Bootstrap Icon for the sidebar and menu tree. Search by name (e.g. people, truck, gear).</p>
                </div>
                <label class="field"><span class="field-label">Position in group</span>
                    <select name="menuPositionTarget" id="menuPositionTarget">
                        <option value="0">At end</option>
                    </select>
                </label>
                <label class="field"><span class="field-label">Dropdown?</span>
                    <select name="isDropDownMenu" id="isDropDownMenu">
                        <option value="0">No (link)</option>
                        <option value="1">Yes (folder)</option>
                    </select>
                </label>
                <label class="field form-span"><span class="field-label">Module</span>
                    <select name="menuModuleId" id="menuModuleId">
                        <option value="">—</option>
                        <?php foreach ($modules as $mod): ?>
                            <option value="<?= (int) $mod->id ?>"><?= esc($mod->name) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
            </div>
        </div>
        <footer class="ui-kit-modal__foot">
            <button type="button" class="btn-lite" id="menuCancel">Cancel</button>
            <?php if ($canWrite): ?>
            <button type="submit" class="btn-gold" id="btnSaveMenu">Save menu</button>
            <?php endif; ?>
        </footer>
    </form>
</dialog>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script src="<?= base_url('assets/js/cso-menu-icons.js') ?>?v=<?= @filemtime(FCPATH . 'assets/js/cso-menu-icons.js') ?>"></script>
<script>
(function () {
  var canWrite = <?= $canWrite ? 'true' : 'false' ?>;
  var menuList = [];
  var levelOpen = {0: true, 1: true, 2: true, 3: true};
  var sortMode = false;
  var dragged = null;
  var dialog = document.getElementById('menuDialog');
  var host = document.getElementById('menuTreeHost');
  var badges = ['BM', 'L1', 'L2', 'L3'];
  var iconPicker = null;
  var protectedKeys = <?= json_encode(array_values($protected ?? [])) ?>;

  function iconClass(raw, fallback) {
    if (window.CsoMenuIcons && CsoMenuIcons.normalize) {
      return CsoMenuIcons.normalize(raw || fallback || 'bi-circle');
    }
    return String(raw || fallback || 'bi-circle');
  }
  function ensureIconPicker(value) {
    if (!window.CsoMenuIcons) return;
    if (!iconPicker) {
      iconPicker = CsoMenuIcons.mount({
        root: '#menuIconPick',
        value: value || 'bi-circle',
        extra: menuList.map(function (m) { return m.menuIcon; })
      });
    } else {
      iconPicker.set(value || 'bi-circle');
    }
  }

  function byParent(parentId) {
    parentId = String(parentId || 0);
    return menuList
      .filter(function (m) { return String(m.menuMappedUnder || 0) === parentId; })
      .sort(function (a, b) {
        var pa = parseInt(a.menuPosition, 10) || 0;
        var pb = parseInt(b.menuPosition, 10) || 0;
        if (pa !== pb) return pa - pb;
        return (parseInt(a.menuId, 10) || 0) - (parseInt(b.menuId, 10) || 0);
      });
  }

  function childrenMap() {
    var map = {};
    menuList.forEach(function (m) {
      var p = String(m.menuMappedUnder || 0);
      if (!map[p]) map[p] = [];
      map[p].push(m);
    });
    Object.keys(map).forEach(function (k) {
      map[k].sort(function (a, b) {
        var pa = parseInt(a.menuPosition, 10) || 0;
        var pb = parseInt(b.menuPosition, 10) || 0;
        if (pa !== pb) return pa - pb;
        return (parseInt(a.menuId, 10) || 0) - (parseInt(b.menuId, 10) || 0);
      });
    });
    return map;
  }

  function refreshParentOptions() {
    var level = parseInt(document.getElementById('menuLevel').value, 10) || 0;
    var parent = document.getElementById('menuMappedUnder');
    var cur = parent.value || '0';
    parent.innerHTML = '';
    if (level === 0) {
      parent.innerHTML = '<option value="0">— Base (no parent) —</option>';
      parent.disabled = true;
      parent.value = '0';
    } else {
      parent.disabled = false;
      parent.innerHTML = '<option value="">Select parent…</option>';
      menuList.filter(function (m) {
        return parseInt(m.menuLevel, 10) === (level - 1) && String(m.isDropDownMenu) === '1';
      }).forEach(function (m) {
        parent.innerHTML += '<option value="' + m.menuId + '">' + esc(m.menuName) + ' (#' + m.menuId + ')</option>';
      });
      if (cur) parent.value = cur;
    }
    refreshPositionOptions();
  }

  function refreshPositionOptions() {
    var level = parseInt(document.getElementById('menuLevel').value, 10) || 0;
    var parentId = level === 0 ? 0 : (document.getElementById('menuMappedUnder').value || 0);
    var editId = document.getElementById('menuId').value;
    var siblings = byParent(parentId).filter(function (m) { return String(m.menuId) !== String(editId); });
    var pos = document.getElementById('menuPositionTarget');
    pos.innerHTML = '<option value="0">At end</option>';
    siblings.forEach(function (s, i) {
      pos.innerHTML += '<option value="' + (i + 1) + '">' + (i + 1) + '. Before ' + esc(s.menuName) + '</option>';
    });
  }

  function applySortModeAttrs() {
    host.classList.toggle('is-sort', sortMode);
    host.querySelectorAll('.menu-tree-row').forEach(function (row) {
      row.setAttribute('draggable', sortMode && canWrite ? 'true' : 'false');
    });
  }

  function applyLevelCollapse() {
    host.querySelectorAll('.menu-children').forEach(function (box) {
      var parentId = box.getAttribute('data-parent');
      var row = host.querySelector('.menu-tree-row[data-id="' + parentId + '"]');
      var parentLevel = row ? parseInt(row.getAttribute('data-level'), 10) : 0;
      if (isNaN(parentLevel)) parentLevel = 0;
      var show = levelOpen[parentLevel] !== false;
      box.style.display = show ? '' : 'none';
      if (row) {
        var tog = row.querySelector('.menu-tree-toggle i');
        if (tog) tog.className = show ? 'bi bi-chevron-down' : 'bi bi-chevron-right';
      }
    });
    document.querySelectorAll('#levelFilters .level-card').forEach(function (card) {
      var lv = String(card.getAttribute('data-level'));
      card.classList.toggle('is-off', levelOpen[lv] === false);
    });
  }

  function rowHtml(m, kids) {
    var level = parseInt(m.menuLevel, 10) || 0;
    var parentId = String(m.menuMappedUnder || 0);
    var isFolder = String(m.isDropDownMenu) === '1';
    var on = String(m.menuStatus) === '1';
    var badgeClass = level === 0 ? '' : (' is-l' + level);
    var badge = badges[level] || ('L' + level);
    var sibs = byParent(parentId);
    var idx = sibs.findIndex(function (s) { return String(s.menuId) === String(m.menuId); });
    var prev = idx > 0 ? sibs[idx - 1] : null;
    var next = idx >= 0 && idx < sibs.length - 1 ? sibs[idx + 1] : null;
    var hasKids = !!(kids && kids.length);
    var chevron = (hasKids || isFolder)
      ? '<button type="button" class="menu-tree-toggle" data-parent-toggle="' + m.menuId + '" title="Collapse/expand"><i class="bi ' + (hasKids ? 'bi-chevron-down' : 'bi-chevron-right') + '"></i></button>'
      : '<span class="menu-tree-toggle" aria-hidden="true"></span>';
    var ico = iconClass(m.menuIcon, isFolder ? 'bi-folder2' : 'bi-circle');
    var canDisable = canWrite && !m.protected;
    var actions = '';
    if (canWrite) {
      actions = '<span class="menu-tree-actions">'
        + '<button type="button" class="ui-kit-icon-btn btn-move-nudge" data-id="' + m.menuId + '" data-target="' + (prev ? prev.menuId : '') + '" data-before="1" title="Move up"' + (prev ? '' : ' disabled') + '><i class="bi bi-arrow-up"></i></button>'
        + '<button type="button" class="ui-kit-icon-btn btn-move-nudge" data-id="' + m.menuId + '" data-target="' + (next ? next.menuId : '') + '" data-before="0" title="Move down"' + (next ? '' : ' disabled') + '><i class="bi bi-arrow-down"></i></button>'
        + '<button type="button" class="btn-lite btn-edit">Edit</button>'
        + '<button type="button" class="btn-lite btn-toggle" data-id="' + m.menuId + '" data-st="' + (on ? 0 : 1) + '"' + (canDisable || on === false ? '' : ' disabled') + '>' + (on ? 'Disable' : 'Enable') + '</button>'
        + '</span>';
    }

    return '<div class="menu-tree-row menu-pad-' + Math.min(level, 3)
      + (isFolder ? ' is-folder' : '')
      + (on ? '' : ' is-off-row')
      + '" draggable="false" data-id="' + m.menuId + '" data-parent="' + parentId
      + '" data-level="' + level + '" data-position="' + (m.menuPosition || 0) + '">'
      + '<span class="menu-tree-handle" title="Drag to reorder"><i class="bi bi-grip-vertical"></i></span>'
      + '<span class="menu-tree-badge' + badgeClass + '">' + badge + '</span>'
      + chevron
      + '<span class="menu-tree-ico" title="' + esc(ico) + '"><i class="bi ' + esc(ico) + '"></i></span>'
      + '<strong class="menu-tree-name">' + esc(m.menuName)
      + ' <code>' + esc(m.menuController) + '</code></strong>'
      + '<span class="menu-tree-meta">' + (isFolder ? 'Folder' : 'Link') + ' · ' + (on ? 'On' : 'Off') + '</span>'
      + actions
      + '</div>';
  }

  function renderTree(highlightId) {
    var map = childrenMap();
    var html = '';
    function walk(items) {
      (items || []).forEach(function (m) {
        var kids = map[String(m.menuId)] || [];
        html += rowHtml(m, kids);
        if (kids.length) {
          html += '<div class="menu-children" data-parent="' + m.menuId + '">';
          walk(kids);
          html += '</div>';
        }
      });
    }
    walk(map['0'] || []);
    host.innerHTML = html || '<p class="muted cell-empty">No menus yet</p>';
    applySortModeAttrs();
    applyLevelCollapse();
    if (highlightId) {
      var moved = host.querySelector('.menu-tree-row[data-id="' + highlightId + '"]');
      if (moved) {
        moved.classList.add('is-highlight');
        try { moved.scrollIntoView({ behavior: 'smooth', block: 'center' }); } catch (e) {}
      }
    }
  }

  function applyList(list, highlightId) {
    menuList = Array.isArray(list) ? list : [];
    refreshParentOptions();
    renderTree(highlightId);
  }

  async function loadMenus(opts) {
    opts = opts || {};
    if (!opts.silent) host.innerHTML = '<p class="muted cell-empty">Loading menus…</p>';
    var res = await apiGet(<?= json_encode(site_url('menus/list')) ?>);
    if (res && res.ok) applyList(res.menuList || [], opts.highlightId);
    else host.innerHTML = '<p class="muted cell-empty">' + esc((res && res.message) || 'Could not load menus.') + '</p>';
  }

  async function relocate(menuId, targetId, insertBefore, highlightId) {
    var res = await apiPost(<?= json_encode(site_url('menus/relocate')) ?>, {
      menu_id: menuId,
      target_id: targetId,
      insert_before: insertBefore ? 1 : 0
    });
    if (!res || !res.ok) {
      toast((res && res.message) || 'Move failed', false);
      return;
    }
    if (res.menuList) applyList(res.menuList, highlightId || menuId);
    else await loadMenus({ silent: true, highlightId: highlightId || menuId });
    toast(res.message || 'Menu reordered', true);
  }

  function openForm(m) {
    document.getElementById('menuForm').reset();
    document.getElementById('menuId').value = m ? m.menuId : '';
    document.getElementById('menuModalTitle').textContent = m ? 'Edit menu' : 'Add menu';
    if (m) {
      document.getElementById('menuName').value = m.menuName || '';
      document.getElementById('menuController').value = m.menuController || '';
      document.getElementById('menuLevel').value = String(m.menuLevel || 0);
      refreshParentOptions();
      document.getElementById('menuMappedUnder').value = String(m.menuMappedUnder || 0);
      refreshPositionOptions();
      document.getElementById('isDropDownMenu').value = String(m.isDropDownMenu || '0');
      document.getElementById('menuModuleId').value = m.menuModuleId ? String(m.menuModuleId) : '';
    } else {
      refreshParentOptions();
    }
    ensureIconPicker(m ? (m.menuIcon || 'bi-circle') : 'bi-circle');
    dialog.showModal();
  }

  function clearDropUi() {
    host.querySelectorAll('.is-drag-over, .menu-drop-indicator').forEach(function (node) {
      node.classList.remove('is-drag-over');
      if (node.classList.contains('menu-drop-indicator')) node.remove();
    });
  }

  document.getElementById('levelFilters').addEventListener('click', function (e) {
    var card = e.target.closest('.level-card');
    if (!card) return;
    var lv = String(card.getAttribute('data-level'));
    levelOpen[lv] = !levelOpen[lv];
    applyLevelCollapse();
  });

  var btnSort = document.getElementById('btnSortMode');
  if (btnSort) btnSort.addEventListener('click', function () {
    sortMode = !sortMode;
    btnSort.setAttribute('data-sort-active', sortMode ? 'true' : 'false');
    if (sortMode) {
      btnSort.innerHTML = '<i class="bi bi-x-circle"></i> Disable sort';
      btnSort.classList.add('is-danger');
      document.getElementById('sortHint').classList.add('is-on');
    } else {
      btnSort.innerHTML = '<i class="bi bi-arrows-move"></i> Enable sort';
      btnSort.classList.remove('is-danger');
      document.getElementById('sortHint').classList.remove('is-on');
      clearDropUi();
      dragged = null;
    }
    applySortModeAttrs();
  });

  document.getElementById('menuLevel').addEventListener('change', refreshParentOptions);
  document.getElementById('menuMappedUnder').addEventListener('change', refreshPositionOptions);

  var btnAdd = document.getElementById('btnAddMenu');
  if (btnAdd) btnAdd.addEventListener('click', function () { openForm(null); });
  document.getElementById('menuClose').addEventListener('click', function () { dialog.close(); });
  document.getElementById('menuCancel').addEventListener('click', function () { dialog.close(); });

  document.getElementById('menuForm').addEventListener('submit', async function (e) {
    e.preventDefault();
    if (!canWrite) return;
    var parent = document.getElementById('menuMappedUnder');
    var wasDisabled = parent.disabled;
    if (wasDisabled) parent.disabled = false;
    var res = await apiPost(<?= json_encode(site_url('menus/save')) ?>, {
      menuId: document.getElementById('menuId').value,
      menuName: document.getElementById('menuName').value,
      menuController: document.getElementById('menuController').value,
      menuLevel: document.getElementById('menuLevel').value,
      menuMappedUnder: parent.value || 0,
      menuIcon: document.getElementById('menuIcon').value,
      menuPositionTarget: document.getElementById('menuPositionTarget').value,
      isDropDownMenu: document.getElementById('isDropDownMenu').value,
      menuModuleId: document.getElementById('menuModuleId').value
    });
    if (wasDisabled) parent.disabled = true;
    if (res && res.ok) {
      dialog.close();
      if (res.menuList) applyList(res.menuList);
      else await loadMenus({ silent: true });
      toast(res.message || 'Saved', true);
    } else toast((res && res.message) || 'Save failed', false);
  });

  host.addEventListener('click', async function (e) {
    var edit = e.target.closest('.btn-edit');
    if (edit) {
      e.stopPropagation();
      if (sortMode) return;
      var id = edit.closest('[data-id]').getAttribute('data-id');
      var m = menuList.find(function (r) { return String(r.menuId) === String(id); });
      if (m) openForm(m);
      return;
    }
    var togStatus = e.target.closest('.btn-toggle');
    if (togStatus) {
      e.stopPropagation();
      if (sortMode || togStatus.disabled) return;
      var res = await apiPost(<?= json_encode(site_url('menus/status')) ?>, {
        menuId: togStatus.getAttribute('data-id'),
        updatedStatus: togStatus.getAttribute('data-st')
      });
      if (res && res.ok && res.menuList) applyList(res.menuList, togStatus.getAttribute('data-id'));
      else if (res && !res.ok) toast(res.message || 'Update failed', false);
      return;
    }
    var nudge = e.target.closest('.btn-move-nudge');
    if (nudge) {
      e.stopPropagation();
      if (nudge.disabled || !nudge.getAttribute('data-target')) return;
      relocate(nudge.getAttribute('data-id'), nudge.getAttribute('data-target'), String(nudge.getAttribute('data-before')) === '1');
      return;
    }
    var chev = e.target.closest('.menu-tree-toggle');
    if (chev && chev.getAttribute('data-parent-toggle')) {
      e.stopPropagation();
      var parentId = chev.getAttribute('data-parent-toggle');
      var box = host.querySelector('.menu-children[data-parent="' + parentId + '"]');
      if (!box) return;
      var hide = box.style.display !== 'none';
      box.style.display = hide ? 'none' : '';
      var icon = chev.querySelector('i');
      if (icon) icon.className = hide ? 'bi bi-chevron-right' : 'bi bi-chevron-down';
    }
  });

  host.addEventListener('dragstart', function (event) {
    var row = event.target.closest('.menu-tree-row');
    if (!sortMode || !row || !canWrite) { event.preventDefault(); return; }
    dragged = row;
    row.classList.add('is-dragging');
    try { event.dataTransfer.effectAllowed = 'move'; event.dataTransfer.setData('text/plain', row.getAttribute('data-id')); } catch (err) {}
  });
  host.addEventListener('dragend', function () {
    if (dragged) dragged.classList.remove('is-dragging');
    dragged = null;
    clearDropUi();
  });
  host.addEventListener('dragover', function (event) {
    var row = event.target.closest('.menu-tree-row');
    if (!sortMode || !dragged || !row || row === dragged) return;
    if (row.getAttribute('data-level') !== dragged.getAttribute('data-level')
      || row.getAttribute('data-parent') !== dragged.getAttribute('data-parent')) {
      return;
    }
    event.preventDefault();
    clearDropUi();
    row.classList.add('is-drag-over');
    var rect = row.getBoundingClientRect();
    var before = event.clientY < rect.top + rect.height / 2;
    var marker = document.createElement('div');
    marker.className = 'menu-drop-indicator';
    row.parentNode.insertBefore(marker, before ? row : row.nextSibling);
  });
  host.addEventListener('drop', function (event) {
    var row = event.target.closest('.menu-tree-row');
    if (!sortMode || !dragged || !row) return;
    event.preventDefault();
    if (row.getAttribute('data-level') !== dragged.getAttribute('data-level')) {
      toast('Stay on the same menu level.', false); return;
    }
    if (row.getAttribute('data-parent') !== dragged.getAttribute('data-parent')) {
      toast('Keep the item under the same parent.', false); return;
    }
    var rect = row.getBoundingClientRect();
    var before = event.clientY < rect.top + rect.height / 2;
    var movedId = dragged.getAttribute('data-id');
    var targetId = row.getAttribute('data-id');
    if (String(movedId) === String(targetId)) return;
    clearDropUi();
    relocate(movedId, targetId, before, movedId);
  });

  loadMenus();
})();
</script>
<?= $this->endSection() ?>
