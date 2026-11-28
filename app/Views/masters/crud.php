<?= $this->extend('layouts/portal') ?>

<?= $this->section('actions') ?>
<?php
$cfg      = $cfg ?? [];
$singular = $cfg['singular'] ?? 'Record';
$canWrite = ! empty($canWrite);
foreach ($cfg['headerActions'] ?? [] as $ha): ?>
    <a class="btn btn-lite" href="<?= esc(site_url($ha['url'])) ?>">
        <i class="bi <?= esc($ha['icon'] ?? 'bi-link-45deg') ?>"></i> <?= esc($ha['label']) ?>
    </a>
<?php endforeach; ?>
<?php if ($canWrite): ?>
    <button type="button" class="btn btn-gold" id="btn-add"><i class="bi bi-plus-lg"></i> Add <?= esc($singular) ?></button>
<?php endif; ?>
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<?php
$columns   = $cfg['columns'] ?? [];
$fields    = $cfg['fields'] ?? [];
$filters   = $cfg['filters'] ?? [];
$jsonFlags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE;
$byId      = [];
foreach ($rows as $r) {
    $byId[$r['id']] = $r;
}
$hasActive = false;
foreach ($columns as $col) {
    if (($col['key'] ?? '') === 'is_active') {
        $hasActive = true;
        break;
    }
}
$fmt = static function (array $row, array $col): string {
    $v = $row[$col['key']] ?? '';
    switch ($col['type'] ?? 'text') {
        case 'money':
            return '₹ ' . number_format((float) $v, 2);
        case 'qty':
            return rtrim(rtrim(number_format((float) $v, 3, '.', ''), '0'), '.') ?: '0';
        case 'percent':
            return rtrim(rtrim(number_format((float) $v, 2, '.', ''), '0'), '.') . '%';
        case 'bool':
            if (($col['key'] ?? '') === 'is_active') {
                return (int) $v === 1
                    ? '<span class="ui-kit-badge is-success">Active</span>'
                    : '<span class="ui-kit-badge">Inactive</span>';
            }

            return (int) $v === 1 ? '<span class="badge badge-approved">Yes</span>' : '<span class="badge badge-draft">No</span>';
        case 'badge':
            return '<span class="badge badge-' . esc(strtolower(str_replace('_', '', (string) $v)), 'attr') . '">' . esc(str_replace('_', ' ', (string) $v)) . '</span>';
        case 'progress':
            $p = max(0, min(100, (float) $v));

            return '<div style="min-width:110px"><div class="progress"><span style="width:' . $p . '%"></span></div><small class="muted">' . round($p, 1) . '%</small></div>';
        case 'stack':
            $main = esc((string) ($row[$col['key']] ?? ''));
            $sub  = esc((string) ($row[$col['sub'] ?? '']));

            return '<div class="ml-stack"><strong>' . $main . '</strong>' . ($sub !== '' ? '<span class="muted">' . $sub . '</span>' : '') . '</div>';
        case 'thumb':
            $url = trim((string) ($row[$col['key']] ?? ''));
            if ($url === '') {
                return '<span class="ml-thumb ml-thumb--empty" title="No image"><i class="bi bi-image"></i></span>';
            }

            return '<img class="ml-thumb" src="' . esc($url, 'attr') . '" alt="" loading="lazy">';
        default:
            return esc((string) $v);
    }
};
$searchKeys = $cfg['searchKeys'] ?? array_column($columns, 'key');
$showActions = $canWrite || $canDelete || ! empty($cfg['rowActions']) || ! empty($cfg['rowLinks']);
?>

<?php if (! empty($summary)): ?>
<div class="kpi-grid">
    <?php foreach ($summary as $tile): ?>
        <div class="kpi"><div class="kpi__label"><?= esc($tile['label']) ?></div><div class="kpi__value"><?= esc($tile['value']) ?></div></div>
    <?php endforeach; ?>
</div>
<?php endif; ?>

<div class="page-panel">
    <div class="page-panel__body">
        <div class="toolbar-row">
            <input type="search" id="ml-search" class="ui-kit-input ui-kit-input--grow" placeholder="Search…" autocomplete="off" aria-label="Search list">
            <?php foreach ($filters as $f): ?>
                <select class="ui-kit-input ui-kit-input--md ml-filter" name="<?= esc($f['name']) ?>" data-filter="<?= esc($f['name']) ?>" aria-label="<?= esc($f['label']) ?>">
                    <?php if (! array_key_exists('default', $f)): ?>
                        <option value=""><?= esc($f['label']) ?>: All</option>
                    <?php endif; ?>
                    <?php foreach ($f['options'] as $val => $label): ?>
                        <option value="<?= esc($val) ?>" <?= (string) ($filterValues[$f['name']] ?? '') === (string) $val ? 'selected' : '' ?>><?= esc($label) ?></option>
                    <?php endforeach; ?>
                </select>
            <?php endforeach; ?>
            <span class="ml-count muted" id="ml-count"><?= count($rows) ?> record(s)</span>
        </div>
        <div class="table-wrap">
            <table class="data ml-table">
                <thead>
                <tr>
                    <th class="ml-num">#</th>
                    <?php foreach ($columns as $col): ?><th><?= esc($col['label']) ?></th><?php endforeach; ?>
                    <?php if ($showActions): ?><th class="th-actions">Action</th><?php endif; ?>
                </tr>
                </thead>
                <tbody>
                <?php if ($rows === []): ?>
                    <tr><td colspan="<?= count($columns) + 2 ?>" class="muted cell-empty">Nothing here yet.</td></tr>
                <?php endif; ?>
                <?php foreach ($rows as $i => $row):
                    $hay = [];
                    foreach ($searchKeys as $sk) {
                        $hay[] = (string) ($row[$sk] ?? '');
                    }
                    $search = strtolower(trim(implode(' ', $hay)));
                    $active = (int) ($row['is_active'] ?? 0) === 1;
                    ?>
                    <tr data-ml-search="<?= esc($search) ?>" data-id="<?= (int) $row['id'] ?>">
                        <td class="ml-num muted"><?= $i + 1 ?></td>
                        <?php foreach ($columns as $col): ?><td><?= $fmt($row, $col) ?></td><?php endforeach; ?>
                        <?php if ($showActions): ?>
                        <td class="row-actions td-nowrap">
                            <?php if ($canWrite): ?>
                                <button type="button" class="ui-kit-icon-btn btn-icon" data-edit="<?= (int) $row['id'] ?>" title="Edit" aria-label="Edit"><i class="bi bi-pencil"></i></button>
                            <?php endif; ?>
                            <?php if ($canWrite && $hasActive): ?>
                                <button type="button" class="ui-kit-icon-btn btn-icon status-toggle-btn status-toggle-btn--icon <?= $active ? 'is-on' : 'is-off' ?>" data-toggle="<?= (int) $row['id'] ?>" data-active="<?= $active ? '1' : '0' ?>" title="<?= $active ? 'Deactivate' : 'Activate' ?>" aria-label="Toggle status">
                                    <i class="bi bi-toggle2-<?= $active ? 'on' : 'off' ?>"></i>
                                </button>
                            <?php endif; ?>
                            <?php if ($canDelete): ?>
                                <button type="button" class="ui-kit-icon-btn btn-icon is-danger" data-del="<?= (int) $row['id'] ?>" title="Delete" aria-label="Delete"><i class="bi bi-trash"></i></button>
                            <?php endif; ?>
                            <?php foreach ($cfg['rowActions'] ?? [] as $act): ?>
                                <?php if (! $canWrite) { continue; } ?>
                                <button type="button" class="ui-kit-icon-btn btn-icon" data-act="<?= esc($act['url']) ?>" data-id="<?= (int) $row['id'] ?>" data-prompt="<?= esc($act['prompt'] ?? '') ?>" title="<?= esc($act['label']) ?>"><i class="bi <?= esc($act['icon'] ?? 'bi-lightning') ?>"></i></button>
                            <?php endforeach; ?>
                            <?php foreach ($cfg['rowLinks'] ?? [] as $link): ?>
                                <?php $href = (string) ($row[$link['key'] ?? ''] ?? ''); if ($href === '') { continue; } ?>
                                <a class="ui-kit-icon-btn btn-icon" href="<?= esc($href) ?>" target="_blank" rel="noopener" title="<?= esc($link['label'] ?? 'Open') ?>" aria-label="<?= esc($link['label'] ?? 'Open') ?>"><i class="bi <?= esc($link['icon'] ?? 'bi-box-arrow-up-right') ?>"></i></a>
                            <?php endforeach; ?>
                        </td>
                        <?php endif; ?>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php if ($canWrite):
    // Default: right-side drawer across masters (opt into modal with formPanel => modal).
    $formPanel   = ($cfg['formPanel'] ?? 'drawer') === 'modal' ? 'modal' : 'drawer';
    $panelClass  = $formPanel === 'drawer'
        ? 'master-drawer ' . trim((string) ($cfg['drawerClass'] ?? 'master-drawer--lg'))
        : 'modal modal--kit ' . trim((string) ($cfg['modalClass'] ?? ''));
    $headClass   = $formPanel === 'drawer' ? 'master-drawer__head' : 'modal__head';
    $bodyClass   = $formPanel === 'drawer' ? 'master-drawer__body' : 'modal__body';
    $footClass   = $formPanel === 'drawer' ? 'master-drawer__foot' : 'modal__foot';
    $wrapClass   = $formPanel === 'drawer' ? 'master-drawer-backdrop' : 'modal-backdrop';
    ?>
<div class="<?= esc($wrapClass) ?>" id="master-modal" data-form-panel="<?= esc($formPanel) ?>" <?= $formPanel === 'drawer' ? 'hidden' : '' ?>>
    <div class="<?= esc($panelClass) ?>" role="dialog" aria-modal="true" aria-labelledby="master-modal-title">
        <header class="<?= esc($headClass) ?>">
            <div>
                <div class="ui-kit-eyebrow"><?= esc($singular) ?></div>
                <h3 style="margin:0" id="master-modal-title"><?= esc($singular) ?></h3>
            </div>
            <button type="button" class="btn btn-ghost" data-close aria-label="Close">&times;</button>
        </header>
        <form id="master-form" class="<?= $formPanel === 'drawer' ? 'master-drawer__form' : '' ?>" autocomplete="off" enctype="multipart/form-data">
            <input type="hidden" name="id" value="">
            <div class="<?= esc($bodyClass) ?>">
                <div class="form-grid">
                    <?php foreach ($fields as $f):
                        $type = $f['type'] ?? 'text';
                        $name = $f['name'];
                        if ($type === 'section'): ?>
                        <div class="ml-form-section" style="grid-column:1/-1">
                            <div class="ml-form-section__title"><?= esc($f['label'] ?? '') ?></div>
                            <?php if (! empty($f['help'])): ?><p class="ml-form-section__help"><?= esc($f['help']) ?></p><?php endif; ?>
                        </div>
                        <?php continue; endif; ?>
                        <div class="field" <?= in_array($type, ['textarea', 'image', 'checklist', 'repeater'], true) || ! empty($f['span']) ? 'style="grid-column:1/-1"' : '' ?>>
                            <?php if ($type === 'checkbox'): ?>
                                <label style="display:flex;gap:.5rem;align-items:center;margin-top:1.4rem">
                                    <input type="checkbox" name="<?= esc($name) ?>" value="1" style="width:auto;min-height:0" <?= ! empty($f['default']) ? 'data-default="1"' : '' ?>>
                                    <?= esc($f['label']) ?>
                                </label>
                            <?php elseif ($type === 'checklist'): ?>
                                <label><?= esc($f['label']) ?></label>
                                <?php if (! empty($f['lockWhenRole'])): ?>
                                    <p class="ml-checklist-lock" data-checklist-lock="<?= esc($name) ?>" data-lock-role="<?= esc($f['lockWhenRole']) ?>" hidden>
                                        <?= esc($f['lockMessage'] ?? 'This role always has full access.') ?>
                                    </p>
                                <?php endif; ?>
                                <div class="ml-checklist" data-checklist="<?= esc($name) ?>"
                                     <?= ! empty($f['lockWhenRole']) ? 'data-lock-when-role="' . esc($f['lockWhenRole'], 'attr') . '"' : '' ?>>
                                    <?php if (empty($f['options'])): ?>
                                        <span class="muted">No sites defined yet.</span>
                                    <?php else: ?>
                                        <?php foreach ($f['options'] as $val => $label): ?>
                                            <label class="ml-check">
                                                <input type="checkbox" name="<?= esc($name) ?>[]" value="<?= esc($val) ?>">
                                                <span><?= esc($label) ?></span>
                                            </label>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </div>
                                <?php if (! empty($f['help'])): ?><small class="muted" data-checklist-help="<?= esc($name) ?>"><?= esc($f['help']) ?></small><?php endif; ?>
                            <?php elseif ($type === 'repeater'): ?>
                                <div class="ml-repeater-head">
                                    <label><?= esc($f['label']) ?></label>
                                    <button type="button" class="btn btn-lite btn-sm" data-repeater-add="<?= esc($name) ?>"><i class="bi bi-plus-lg"></i> Add row</button>
                                </div>
                                <div class="ml-repeater" data-repeater="<?= esc($name) ?>"
                                     data-columns="<?= esc(json_encode($f['columns'] ?? [], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT), 'attr') ?>">
                                    <div class="ml-repeater-rows"></div>
                                    <input type="hidden" name="<?= esc($name) ?>" value="[]" data-repeater-json="<?= esc($name) ?>">
                                </div>
                                <?php if (! empty($f['help'])): ?><small class="muted"><?= esc($f['help']) ?></small><?php endif; ?>
                            <?php elseif ($type === 'image'): ?>
                                <label><?= esc($f['label']) ?></label>
                                <div class="ml-image-field">
                                    <img id="f-<?= esc($name) ?>-preview" class="ml-image-preview" alt="" hidden>
                                    <input id="f-<?= esc($name) ?>" type="file" name="<?= esc($name) ?>" accept="image/*" data-image-field>
                                </div>
                                <?php if (! empty($f['help'])): ?><small class="muted"><?= esc($f['help']) ?></small><?php endif; ?>
                            <?php else: ?>
                                <label for="f-<?= esc($name) ?>"><?= esc($f['label']) ?><?= ! empty($f['required']) ? ' *' : '' ?></label>
                                <?php if ($type === 'select'): ?>
                                    <select id="f-<?= esc($name) ?>" name="<?= esc($name) ?>" <?= ! empty($f['required']) ? 'required' : '' ?>>
                                        <option value=""><?= ! empty($f['null']) ? '— none —' : 'Select…' ?></option>
                                        <?php foreach ($f['options'] ?? [] as $val => $label): ?>
                                            <option value="<?= esc($val) ?>"><?= esc($label) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                <?php elseif ($type === 'textarea'): ?>
                                    <textarea id="f-<?= esc($name) ?>" name="<?= esc($name) ?>" rows="2"></textarea>
                                <?php else:
                                    $htmlType = ['number' => 'number', 'money' => 'number', 'qty' => 'number', 'percent' => 'number', 'date' => 'date', 'email' => 'email', 'password' => 'password'][$type] ?? 'text';
                                    $step     = ['money' => '0.01', 'qty' => '0.001', 'percent' => '0.01', 'number' => $f['step'] ?? 'any'][$type] ?? null;
                                    ?>
                                    <input id="f-<?= esc($name) ?>" type="<?= $htmlType ?>" name="<?= esc($name) ?>"
                                           <?= $step ? 'step="' . esc($step) . '"' : '' ?>
                                           <?= isset($f['min']) ? 'min="' . esc($f['min']) . '"' : '' ?>
                                           <?= ! empty($f['max']) ? 'maxlength="' . (int) $f['max'] . '"' : '' ?>
                                           <?= isset($f['default']) ? 'data-default="' . esc($f['default']) . '"' : '' ?>
                                           <?= ! empty($f['required']) ? 'required' : '' ?>
                                           <?= $type === 'password' ? 'autocomplete="new-password"' : '' ?>>
                                <?php endif; ?>
                                <?php if (! empty($f['help'])): ?><small class="muted"><?= esc($f['help']) ?></small><?php endif; ?>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
            <footer class="<?= esc($footClass) ?>">
                <button type="button" class="btn btn-lite" data-close>Cancel</button>
                <button type="submit" class="btn btn-gold" id="master-save">Save</button>
            </footer>
        </form>
    </div>
</div>
<?php endif; ?>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script>
(function(){
  var BASE = <?= json_encode($base) ?>;
  var ROWS = <?= json_encode($byId, $jsonFlags) ?>;
  var FIELDS = <?= json_encode(array_map(static fn ($f) => [
      'name'         => $f['name'],
      'type'         => $f['type'] ?? 'text',
      'default'      => $f['default'] ?? null,
      'preview'      => $f['preview'] ?? 'photo_url',
      'columns'      => $f['columns'] ?? [],
      'lockWhenRole' => $f['lockWhenRole'] ?? null,
  ], $fields)) ?>;
  var SINGULAR = <?= json_encode($singular) ?>;
  var form = document.getElementById('master-form');

  function applyChecklistRoleLocks(){
    if (!form) return;
    var roleEl = form.elements['role'];
    var role = roleEl ? String(roleEl.value || '').toUpperCase() : '';
    FIELDS.forEach(function(f){
      if (f.type !== 'checklist' || !f.lockWhenRole) return;
      var locked = role === String(f.lockWhenRole).toUpperCase();
      var box = form.querySelector('[data-checklist="' + f.name + '"]');
      var note = form.querySelector('[data-checklist-lock="' + f.name + '"]');
      var help = form.querySelector('[data-checklist-help="' + f.name + '"]');
      if (box) {
        box.hidden = locked;
        box.querySelectorAll('input[type="checkbox"]').forEach(function(cb){
          cb.disabled = locked;
          if (locked) cb.checked = false;
        });
      }
      if (note) note.hidden = !locked;
      if (help) help.hidden = locked;
    });
  }

  function repeaterCols(name){
    var wrap = document.querySelector('[data-repeater="' + name + '"]');
    if (!wrap) return [];
    try { return JSON.parse(wrap.getAttribute('data-columns') || '[]'); } catch (e) { return []; }
  }
  function syncRepeater(name){
    var wrap = document.querySelector('[data-repeater="' + name + '"]');
    if (!wrap) return;
    var cols = repeaterCols(name);
    var rows = [];
    wrap.querySelectorAll('.ml-repeater-row').forEach(function(row){
      var obj = {};
      cols.forEach(function(c){
        var inp = row.querySelector('[data-key="' + c.key + '"]');
        obj[c.key] = inp ? inp.value : '';
      });
      rows.push(obj);
    });
    var hidden = wrap.querySelector('[data-repeater-json="' + name + '"]');
    if (hidden) hidden.value = JSON.stringify(rows);
  }
  function addRepeaterRow(name, values){
    var wrap = document.querySelector('[data-repeater="' + name + '"]');
    if (!wrap) return;
    var cols = repeaterCols(name);
    var box = wrap.querySelector('.ml-repeater-rows');
    var row = document.createElement('div');
    row.className = 'ml-repeater-row';
    cols.forEach(function(c){
      var cell = document.createElement('div');
      cell.className = 'ml-repeater-cell';
      var lab = document.createElement('label');
      lab.textContent = c.label || c.key;
      var inp = document.createElement('input');
      inp.type = c.type === 'number' ? 'number' : 'text';
      inp.setAttribute('data-key', c.key);
      if (c.step) inp.step = c.step;
      if (c.min != null) inp.min = c.min;
      if (c.placeholder) inp.placeholder = c.placeholder;
      inp.value = values && values[c.key] != null ? values[c.key] : '';
      inp.addEventListener('input', function(){ syncRepeater(name); });
      cell.appendChild(lab);
      cell.appendChild(inp);
      row.appendChild(cell);
    });
    var del = document.createElement('button');
    del.type = 'button';
    del.className = 'btn btn-ghost btn-sm ml-repeater-del';
    del.title = 'Remove';
    del.innerHTML = '<i class="bi bi-trash"></i>';
    del.addEventListener('click', function(){ row.remove(); syncRepeater(name); });
    row.appendChild(del);
    box.appendChild(row);
    syncRepeater(name);
  }
  function setRepeater(name, rows){
    var wrap = document.querySelector('[data-repeater="' + name + '"]');
    if (!wrap) return;
    wrap.querySelector('.ml-repeater-rows').innerHTML = '';
    (rows && rows.length ? rows : [{}]).forEach(function(r){ addRepeaterRow(name, r); });
    syncRepeater(name);
  }
  document.querySelectorAll('[data-repeater-add]').forEach(function(btn){
    btn.addEventListener('click', function(){ addRepeaterRow(btn.getAttribute('data-repeater-add'), {}); });
  });

  var search = document.getElementById('ml-search');
  var countEl = document.getElementById('ml-count');
  function applySearch(){
    var term = (search && search.value ? search.value : '').trim().toLowerCase();
    var shown = 0, n = 0;
    document.querySelectorAll('.ml-table tbody tr[data-ml-search]').forEach(function(tr){
      n++;
      var hay = tr.getAttribute('data-ml-search') || '';
      var ok = !term || hay.indexOf(term) !== -1;
      tr.hidden = !ok;
      if (ok) {
        shown++;
        var num = tr.querySelector('.ml-num');
        if (num) num.textContent = String(shown);
      }
    });
    if (countEl) countEl.textContent = (term ? shown + ' of ' + n : n) + ' record(s)';
  }
  if (search) search.addEventListener('input', applySearch);

  document.querySelectorAll('.ml-filter').forEach(function(sel){
    sel.addEventListener('change', function(){
      var u = new URL(window.location.href);
      document.querySelectorAll('.ml-filter').forEach(function(s){
        if (s.value) u.searchParams.set(s.getAttribute('data-filter'), s.value);
        else u.searchParams.delete(s.getAttribute('data-filter'));
      });
      window.location.href = u.toString();
    });
  });

  function setImagePreview(name, url){
    var img = document.getElementById('f-' + name + '-preview');
    if (!img) return;
    if (url) { img.src = url; img.hidden = false; }
    else { img.removeAttribute('src'); img.hidden = true; }
  }
  function fill(row){
    if (!form) return;
    form.reset();
    form.elements['id'].value = row ? row.id : '';
    FIELDS.forEach(function(f){
      if (f.type === 'section') { return; }
      if (f.type === 'checklist') {
        var selected = row && Array.isArray(row[f.name]) ? row[f.name].map(String) : [];
        form.querySelectorAll('input[name="' + f.name + '[]"]').forEach(function(cb){
          cb.checked = selected.indexOf(String(cb.value)) >= 0;
        });
        return;
      }
      if (f.type === 'repeater') {
        setRepeater(f.name, row && Array.isArray(row[f.name]) ? row[f.name] : []);
        return;
      }
      var el = form.elements[f.name]; if (!el) return;
      var v = row ? row[f.name] : f.default;
      if (f.type === 'image') {
        el.value = '';
        var previewKey = f.preview || 'photo_url';
        setImagePreview(f.name, row && row[previewKey] ? row[previewKey] : '');
        return;
      }
      if (f.type === 'checkbox') { el.checked = row ? String(v) === '1' : !!f.default; }
      else if (f.type === 'password') { el.value = ''; }
      else { el.value = (v === null || v === undefined) ? '' : v; }
    });
    document.getElementById('master-modal-title').textContent = (row ? 'Edit ' : 'New ') + SINGULAR;
    applyChecklistRoleLocks();
    openMasterPanel();
  }
  if (form && form.elements['role']) {
    form.elements['role'].addEventListener('change', applyChecklistRoleLocks);
  }
  function openMasterPanel(){
    var el = document.getElementById('master-modal');
    if (!el) return;
    if (el.getAttribute('data-form-panel') === 'drawer') {
      el.hidden = false;
      el.classList.add('is-open');
      document.body.classList.add('master-drawer-open');
      requestAnimationFrame(function(){ el.classList.add('is-visible'); });
      return;
    }
    openModal('master-modal');
  }
  function closeMasterPanel(){
    var el = document.getElementById('master-modal');
    if (!el) return;
    if (el.getAttribute('data-form-panel') === 'drawer') {
      el.classList.remove('is-visible');
      el.classList.remove('is-open');
      document.body.classList.remove('master-drawer-open');
      setTimeout(function(){ el.hidden = true; }, 200);
      return;
    }
    closeModal('master-modal');
  }
  document.querySelectorAll('[data-image-field]').forEach(function(inp){
    inp.addEventListener('change', function(){
      var f = inp.files && inp.files[0];
      var name = inp.name;
      if (!f) { setImagePreview(name, ''); return; }
      setImagePreview(name, URL.createObjectURL(f));
    });
  });
  var add = document.getElementById('btn-add');
  if (add) add.addEventListener('click', function(){ fill(null); });
  document.querySelectorAll('[data-edit]').forEach(function(b){
    b.addEventListener('click', function(){ fill(ROWS[b.dataset.edit]); });
  });
  document.querySelectorAll('#master-modal [data-close]').forEach(function(b){
    b.addEventListener('click', function(){ closeMasterPanel(); });
  });
  var panel = document.getElementById('master-modal');
  if (panel && panel.getAttribute('data-form-panel') === 'drawer') {
    panel.addEventListener('click', function(e){
      if (e.target === panel) closeMasterPanel();
    });
    document.addEventListener('keydown', function(e){
      if (e.key === 'Escape' && panel.classList.contains('is-open')) closeMasterPanel();
    });
  }
  if (form) form.addEventListener('submit', async function(e){
    e.preventDefault();
    FIELDS.forEach(function(f){ if (f.type === 'repeater') syncRepeater(f.name); });
    var btn = document.getElementById('master-save'); btn.disabled = true;
    var fd = new FormData(form);
    var hasFile = false;
    fd.forEach(function(v){ if (typeof File !== 'undefined' && v instanceof File && v.size > 0) hasFile = true; });
    if (hasFile && window.UploadBar) UploadBar.show('Uploading…');
    var res = hasFile
      ? await apiUpload(BASE + '/save', fd, {
          onProgress: function (pct, loaded, total) {
            if (!window.UploadBar) return;
            UploadBar.set(pct, total ? Math.round(loaded / 1024) + ' / ' + Math.round(total / 1024) + ' KB' : '');
          }
        })
      : await apiPost(BASE + '/save', fd);
    if (window.UploadBar) UploadBar.hide();
    btn.disabled = false;
    toast(res.message || (res.ok ? 'Saved' : 'Failed'), !!res.ok);
    if (res.ok) setTimeout(function(){ location.reload(); }, 450);
  });
  document.querySelectorAll('[data-del]').forEach(function(b){
    b.addEventListener('click', async function(){
      if (!confirm('Delete this ' + SINGULAR.toLowerCase() + '?')) return;
      var res = await apiPost(BASE + '/delete', { id: b.dataset.del });
      toast(res.message || (res.ok ? 'Deleted' : 'Failed'), !!res.ok);
      if (res.ok) setTimeout(function(){ location.reload(); }, 450);
    });
  });
  document.querySelectorAll('[data-toggle]').forEach(function(b){
    b.addEventListener('click', async function(){
      var res = await apiPost(BASE + '/toggle', { id: b.dataset.toggle });
      toast(res.message || (res.ok ? 'Updated' : 'Failed'), !!res.ok);
      if (res.ok) setTimeout(function(){ location.reload(); }, 400);
    });
  });
  document.querySelectorAll('[data-act]').forEach(function(b){
    b.addEventListener('click', async function(){
      var payload = { id: b.dataset.id };
      if (b.dataset.prompt) { var v = prompt(b.dataset.prompt); if (v === null) return; payload.value = v; }
      var res = await apiPost(BASE + '/' + b.dataset.act, payload);
      toast(res.message || (res.ok ? 'Done' : 'Failed'), !!res.ok);
      if (res.ok) setTimeout(function(){ location.reload(); }, 450);
    });
  });
})();
</script>
<?= $this->endSection() ?>
