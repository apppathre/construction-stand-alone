<?= $this->extend('layouts/portal') ?>

<?= $this->section('head') ?>
<link rel="stylesheet" href="<?= base_url('assets/css/project-check.css') ?>?v=2">
<?= $this->endSection() ?>

<?= $this->section('actions') ?>
<?php if (! empty($projectId)): ?>
    <a class="btn btn-lite" href="<?= esc(site_url('reraProjectCheck?project_id=' . (int) $projectId)) ?>">
        <i class="bi bi-clipboard-check"></i> RERA check
    </a>
    <?php if (! empty($canWrite)): ?>
        <button type="button" class="btn btn-lite" id="btn-gen-units" title="Create flats from project unit mix">
            <i class="bi bi-magic"></i> From mix
        </button>
        <button type="button" class="btn btn-gold" id="btn-add-unit">
            <i class="bi bi-plus-lg"></i> Add unit
        </button>
    <?php endif; ?>
<?php endif; ?>
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<?php
$projectId = (int) ($projectId ?? 0);
$canWrite  = ! empty($canWrite);
$canDelete = ! empty($canDelete);
$units     = $units ?? [];
$types     = $types ?? [];
$jsonFlags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_UNICODE;

$unitBadge = static function (string $st): string {
    return match ($st) {
        'BOOKED'     => 'badge-booked',
        'ALLOTTED'   => 'badge-allotted',
        'REGISTERED' => 'badge-registered',
        'CANCELLED'  => 'badge-cancelled',
        default      => 'badge-available',
    };
};

$groups = [
    'all'       => ['label' => 'All units', 'hint' => 'Full flat inventory for this project.', 'rows' => $units],
    'available' => ['label' => 'Available', 'hint' => 'Open stock — not yet booked or allotted.', 'rows' => []],
    'register'  => ['label' => 'Allotment register', 'hint' => 'Buyer, register book no. and entry date.', 'rows' => []],
];
foreach ($units as $u) {
    $st = (string) ($u['status'] ?? 'AVAILABLE');
    if ($st === 'AVAILABLE') {
        $groups['available']['rows'][] = $u;
    }
    if (in_array($st, ['BOOKED', 'ALLOTTED', 'REGISTERED'], true)) {
        $groups['register']['rows'][] = $u;
    }
}

$allotPayload = static function (array $u): array {
    return [
        'buyer_name'           => $u['buyer_name'] ?? '',
        'buyer_phone'          => $u['buyer_phone'] ?? '',
        'buyer_email'          => $u['buyer_email'] ?? '',
        'agreement_no'         => $u['agreement_no'] ?? '',
        'agreement_date'       => $u['agreement_date'] ?? '',
        'allotment_date'       => $u['allotment_date'] ?? '',
        'register_book_no'     => $u['register_book_no'] ?? '',
        'register_entry_no'    => $u['register_entry_no'] ?? '',
        'register_entry_date'  => $u['register_entry_date'] ?? '',
        'consideration_amount' => $u['consideration_amount'] ?? '',
        'notes'                => $u['allotment_notes'] ?? '',
        'unit_status'          => in_array($u['status'], ['BOOKED', 'ALLOTTED', 'REGISTERED'], true) ? $u['status'] : 'ALLOTTED',
    ];
};
$allotMap = [];
foreach ($units as $u) {
    $allotMap[(string) $u['id']] = $allotPayload($u);
}

$counts = [
    'all'       => count($units),
    'available' => count($groups['available']['rows']),
    'register'  => count($groups['register']['rows']),
];
?>

<div class="pc-shell">
    <form method="get" class="pc-bar" action="<?= esc($base) ?>">
        <select name="project_id" class="ui-kit-input ui-kit-input--grow" onchange="this.form.submit()" aria-label="Project">
            <option value="">Select project…</option>
            <?php foreach ($projects as $id => $label): ?>
                <option value="<?= (int) $id ?>" <?= $projectId === (int) $id ? 'selected' : '' ?>><?= esc($label) ?></option>
            <?php endforeach; ?>
        </select>
        <?php if ($projectId): ?>
            <span class="muted"><?= esc($project['name'] ?? '') ?></span>
        <?php endif; ?>
    </form>

    <?php if ($projectId <= 0): ?>
        <div class="pc-pane">
            <div class="pc-empty">
                <i class="bi bi-journal-bookmark" aria-hidden="true"></i>
                <strong>Choose a project</strong>
                <span>Switch tabs for inventory vs allotment register — keep the book tidy.</span>
            </div>
        </div>
    <?php else: ?>
        <div class="pc-strip" aria-label="Summary">
            <span class="pc-strip__item">Units <b><?= (int) $counts['all'] ?></b></span>
            <span class="pc-strip__item is-ok">Available <b><?= (int) $counts['available'] ?></b></span>
            <span class="pc-strip__item">In register <b><?= (int) $counts['register'] ?></b></span>
        </div>

        <div class="pc-tabs" role="tablist" aria-label="Unit views">
            <?php $first = true; foreach ($groups as $key => $g): ?>
                <button type="button" class="pc-tab<?= $first ? ' is-on' : '' ?>" role="tab"
                        aria-selected="<?= $first ? 'true' : 'false' ?>" data-ub-tab="<?= esc($key) ?>">
                    <?= esc($g['label']) ?> <span class="pc-tab__n"><?= count($g['rows']) ?></span>
                </button>
                <?php $first = false; endforeach; ?>
        </div>

        <?php $first = true; foreach ($groups as $key => $g):
            $isRegister = $key === 'register';
            ?>
            <section class="pc-pane" data-ub-pane="<?= esc($key) ?>" role="tabpanel" <?= $first ? '' : 'hidden' ?>>
                <div class="pc-pane__head">
                    <div>
                        <h2><?= esc($g['label']) ?></h2>
                        <p><?= esc($g['hint']) ?></p>
                    </div>
                    <div class="pc-pane__tools">
                        <input type="search" class="ui-kit-input ui-kit-input--md" data-ub-search placeholder="Search…" aria-label="Search">
                    </div>
                </div>
                <div class="pc-table-wrap">
                    <table class="pc-table">
                        <thead>
                        <tr>
                            <th>Unit</th>
                            <th>Type</th>
                            <th>Status</th>
                            <?php if ($isRegister): ?>
                                <th>Buyer</th>
                                <th>Book / entry</th>
                                <th class="pc-hide-sm">Dates</th>
                            <?php else: ?>
                                <th class="pc-hide-sm">Carpet</th>
                                <th class="pc-hide-sm">Built-up</th>
                                <th>Buyer</th>
                            <?php endif; ?>
                            <?php if ($canWrite || $canDelete): ?><th></th><?php endif; ?>
                        </tr>
                        </thead>
                        <tbody>
                        <?php if ($g['rows'] === []): ?>
                            <tr><td colspan="7" class="cell-empty">Nothing in this tab yet.</td></tr>
                        <?php endif; ?>
                        <?php foreach ($g['rows'] as $u):
                            $st = (string) ($u['status'] ?? 'AVAILABLE');
                            $hay = strtolower(trim(implode(' ', [
                                $u['wing_tower'] ?? '', $u['floor_no'] ?? '', $u['unit_no'] ?? '',
                                $u['type_label'] ?? '', $u['buyer_name'] ?? '', $u['register_book_no'] ?? '',
                                $u['register_entry_no'] ?? '', $u['status_label'] ?? $st,
                            ])));
                            ?>
                            <tr data-ub-row data-status="<?= esc($st) ?>" data-ml-search="<?= esc($hay) ?>">
                                <td><div class="pc-stack"><strong><?= esc($u['unit_no']) ?></strong>
                                    <span class="muted"><?= esc(trim(($u['wing_tower'] ?? '') . ($u['floor_no'] ? ' / Fl ' . $u['floor_no'] : '')) ?: '—') ?></span>
                                </div></td>
                                <td><?= esc($u['type_label'] ?? '—') ?></td>
                                <td><span class="badge <?= esc($unitBadge($st)) ?>"><?= esc($u['status_label'] ?? $st) ?></span></td>
                                <?php if ($isRegister): ?>
                                    <td>
                                        <?php if (! empty($u['buyer_name'])): ?>
                                            <div class="pc-stack"><strong><?= esc($u['buyer_name']) ?></strong>
                                            <?php if (! empty($u['buyer_phone'])): ?><span class="muted"><?= esc($u['buyer_phone']) ?></span><?php endif; ?>
                                            </div>
                                        <?php else: ?><span class="muted">—</span><?php endif; ?>
                                    </td>
                                    <td class="pc-meta">
                                        <?php if (! empty($u['register_book_no']) || ! empty($u['register_entry_no'])): ?>
                                            Book <?= esc($u['register_book_no'] ?? '—') ?>
                                            <?php if (! empty($u['register_entry_no'])): ?> / #<?= esc($u['register_entry_no']) ?><?php endif; ?>
                                            <?php if (! empty($u['register_entry_date'])): ?><br><?= esc($u['register_entry_date']) ?><?php endif; ?>
                                        <?php else: ?>—<?php endif; ?>
                                    </td>
                                    <td class="pc-meta pc-hide-sm">
                                        <?php if (! empty($u['allotment_date'])): ?>Allot: <?= esc($u['allotment_date']) ?><br><?php endif; ?>
                                        <?php if (! empty($u['agreement_date'])): ?>Agr: <?= esc($u['agreement_date']) ?><?php endif; ?>
                                        <?php if (empty($u['allotment_date']) && empty($u['agreement_date'])): ?>—<?php endif; ?>
                                    </td>
                                <?php else: ?>
                                    <td class="pc-hide-sm"><?= $u['carpet_sqft'] !== null && $u['carpet_sqft'] !== '' ? esc(number_format((float) $u['carpet_sqft'], 2)) : '—' ?></td>
                                    <td class="pc-hide-sm"><?= $u['built_up_sqft'] !== null && $u['built_up_sqft'] !== '' ? esc(number_format((float) $u['built_up_sqft'], 2)) : '—' ?></td>
                                    <td><?= ! empty($u['buyer_name']) ? esc($u['buyer_name']) : '<span class="muted">—</span>' ?></td>
                                <?php endif; ?>
                                <?php if ($canWrite || $canDelete): ?>
                                <td class="pc-actions">
                                    <?php if ($canWrite): ?>
                                        <button type="button" class="ui-kit-icon-btn btn-icon" data-edit-unit data-id="<?= (int) $u['id'] ?>" title="Edit unit" aria-label="Edit"><i class="bi bi-pencil"></i></button>
                                        <button type="button" class="ui-kit-icon-btn btn-icon" data-allot data-id="<?= (int) $u['id'] ?>" title="Allotment / register" aria-label="Allotment"><i class="bi bi-person-check"></i></button>
                                    <?php endif; ?>
                                    <?php if ($canDelete): ?>
                                        <button type="button" class="ui-kit-icon-btn btn-icon is-danger" data-del-unit data-id="<?= (int) $u['id'] ?>" title="Delete" aria-label="Delete"><i class="bi bi-trash"></i></button>
                                    <?php endif; ?>
                                </td>
                                <?php endif; ?>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </section>
            <?php $first = false; endforeach; ?>
    <?php endif; ?>
</div>

<?php if ($canWrite && $projectId > 0): ?>
<div class="master-drawer-backdrop" id="unit-drawer" data-form-panel="drawer" hidden>
    <div class="master-drawer">
        <form id="unit-form" class="master-drawer__form" autocomplete="off">
            <div class="master-drawer__head">
                <div>
                    <h2 id="unit-drawer-title">Add unit</h2>
                    <p class="muted" style="margin:.2rem 0 0">Flat / inventory row</p>
                </div>
                <button type="button" class="btn btn-ghost" data-close-unit aria-label="Close">&times;</button>
            </div>
            <div class="master-drawer__body">
                <div class="form-grid">
                    <input type="hidden" name="id" id="unit-id">
                    <input type="hidden" name="project_id" value="<?= $projectId ?>">
                    <div class="field"><label for="unit-wing">Wing / tower</label><input type="text" name="wing_tower" id="unit-wing" maxlength="80"></div>
                    <div class="field"><label for="unit-floor">Floor</label><input type="text" name="floor_no" id="unit-floor" maxlength="40"></div>
                    <div class="field"><label for="unit-no">Unit / flat no. *</label><input type="text" name="unit_no" id="unit-no" required maxlength="80"></div>
                    <div class="field">
                        <label for="unit-type">Type (from mix)</label>
                        <select name="unit_type_id" id="unit-type">
                            <option value="">—</option>
                            <?php foreach ($types as $t): ?>
                                <option value="<?= (int) $t['id'] ?>"><?= esc($t['unit_label']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="field"><label for="unit-carpet">Carpet sq.ft</label><input type="number" step="0.01" min="0" name="carpet_sqft" id="unit-carpet"></div>
                    <div class="field"><label for="unit-built">Built-up sq.ft</label><input type="number" step="0.01" min="0" name="built_up_sqft" id="unit-built"></div>
                    <div class="field">
                        <label for="unit-status">Status</label>
                        <select name="status" id="unit-status">
                            <?php foreach ($statuses as $k => $lab): ?>
                                <option value="<?= esc($k) ?>"><?= esc($lab) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="field"><label for="unit-sort">Sort</label><input type="number" name="sort_order" id="unit-sort" value="0"></div>
                </div>
            </div>
            <div class="master-drawer__foot">
                <button type="button" class="btn btn-lite" data-close-unit>Cancel</button>
                <button type="submit" class="btn btn-gold">Save unit</button>
            </div>
        </form>
    </div>
</div>

<div class="master-drawer-backdrop" id="allot-drawer" data-form-panel="drawer" hidden>
    <div class="master-drawer master-drawer--lg">
        <form id="allot-form" class="master-drawer__form" autocomplete="off">
            <div class="master-drawer__head">
                <div><h2>Allotment / register</h2><p class="muted" id="allot-sub" style="margin:.2rem 0 0"></p></div>
                <button type="button" class="btn btn-ghost" data-close-allot aria-label="Close">&times;</button>
            </div>
            <div class="master-drawer__body">
                <div class="form-grid">
                    <input type="hidden" name="project_unit_id" id="allot-unit-id">
                    <div class="field form-span"><label for="allot-buyer">Buyer name *</label><input type="text" name="buyer_name" id="allot-buyer" required maxlength="200"></div>
                    <div class="field"><label for="allot-phone">Phone</label><input type="text" name="buyer_phone" id="allot-phone" maxlength="40"></div>
                    <div class="field"><label for="allot-email">Email</label><input type="email" name="buyer_email" id="allot-email" maxlength="191"></div>
                    <div class="field">
                        <label for="allot-status">Status</label>
                        <select name="unit_status" id="allot-status">
                            <?php foreach ($allotStatuses as $k => $lab): ?>
                                <option value="<?= esc($k) ?>"><?= esc($lab) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="field"><label for="allot-amt">Consideration (₹)</label><input type="number" step="0.01" min="0" name="consideration_amount" id="allot-amt"></div>
                    <div class="field"><label for="allot-agr-no">Agreement no.</label><input type="text" name="agreement_no" id="allot-agr-no" maxlength="120"></div>
                    <div class="field"><label for="allot-agr-date">Agreement date</label><input type="date" name="agreement_date" id="allot-agr-date"></div>
                    <div class="field"><label for="allot-date">Allotment date</label><input type="date" name="allotment_date" id="allot-date"></div>
                    <div class="field"><label for="allot-book">Register book no.</label><input type="text" name="register_book_no" id="allot-book" maxlength="80" placeholder="e.g. Book-3"></div>
                    <div class="field"><label for="allot-entry">Register entry no.</label><input type="text" name="register_entry_no" id="allot-entry" maxlength="80"></div>
                    <div class="field"><label for="allot-entry-date">Register entry date</label><input type="date" name="register_entry_date" id="allot-entry-date"></div>
                    <div class="field form-span"><label for="allot-notes">Notes</label><input type="text" name="notes" id="allot-notes" maxlength="500"></div>
                </div>
            </div>
            <div class="master-drawer__foot">
                <button type="button" class="btn btn-lite" data-close-allot>Cancel</button>
                <button type="submit" class="btn btn-gold">Save allotment</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script>
(function(){
  var projectId = <?= (int) $projectId ?>;
  var UNITS = <?= json_encode(array_column($units, null, 'id') ?: new stdClass(), $jsonFlags) ?>;
  var ALLOTS = <?= json_encode($allotMap ?: new stdClass(), $jsonFlags) ?>;

  var tabs = document.querySelectorAll('[data-ub-tab]');
  var panes = document.querySelectorAll('[data-ub-pane]');
  tabs.forEach(function(tab){
    tab.addEventListener('click', function(){
      var id = tab.getAttribute('data-ub-tab');
      tabs.forEach(function(t){
        var on = t === tab;
        t.classList.toggle('is-on', on);
        t.setAttribute('aria-selected', on ? 'true' : 'false');
      });
      panes.forEach(function(p){ p.hidden = p.getAttribute('data-ub-pane') !== id; });
    });
  });

  document.querySelectorAll('[data-ub-search]').forEach(function(input){
    input.addEventListener('input', function(){
      var pane = input.closest('[data-ub-pane]');
      if (!pane) return;
      var q = (input.value || '').trim().toLowerCase();
      pane.querySelectorAll('[data-ub-row]').forEach(function(tr){
        var hay = tr.getAttribute('data-ml-search') || '';
        tr.hidden = !!(q && hay.indexOf(q) === -1);
      });
    });
  });

  if (!projectId) return;
  var unitDrawer = document.getElementById('unit-drawer');
  var allotDrawer = document.getElementById('allot-drawer');
  var unitForm = document.getElementById('unit-form');
  var allotForm = document.getElementById('allot-form');

  function setPanel(el, open) {
    if (!el) return;
    el.hidden = !open;
    el.classList.toggle('is-open', open);
    if (open) requestAnimationFrame(function(){ el.classList.add('is-visible'); });
    else {
      el.classList.remove('is-visible');
      setTimeout(function(){ if (!el.classList.contains('is-open')) el.hidden = true; }, 200);
    }
    var any = (unitDrawer && unitDrawer.classList.contains('is-open')) || (allotDrawer && allotDrawer.classList.contains('is-open'));
    document.body.classList.toggle('master-drawer-open', !!any);
  }

  document.querySelectorAll('[data-close-unit]').forEach(function(b){ b.addEventListener('click', function(){ setPanel(unitDrawer, false); }); });
  document.querySelectorAll('[data-close-allot]').forEach(function(b){ b.addEventListener('click', function(){ setPanel(allotDrawer, false); }); });
  if (unitDrawer) unitDrawer.addEventListener('click', function(e){ if (e.target === unitDrawer) setPanel(unitDrawer, false); });
  if (allotDrawer) allotDrawer.addEventListener('click', function(e){ if (e.target === allotDrawer) setPanel(allotDrawer, false); });
  document.addEventListener('keydown', function(e){
    if (e.key !== 'Escape') return;
    if (allotDrawer && allotDrawer.classList.contains('is-open')) setPanel(allotDrawer, false);
    else if (unitDrawer && unitDrawer.classList.contains('is-open')) setPanel(unitDrawer, false);
  });

  function fillUnit(row) {
    document.getElementById('unit-drawer-title').textContent = row && row.id ? 'Edit unit' : 'Add unit';
    document.getElementById('unit-id').value = row && row.id ? row.id : '';
    document.getElementById('unit-wing').value = row && row.wing_tower ? row.wing_tower : '';
    document.getElementById('unit-floor').value = row && row.floor_no ? row.floor_no : '';
    document.getElementById('unit-no').value = row && row.unit_no ? row.unit_no : '';
    document.getElementById('unit-type').value = row && row.unit_type_id ? row.unit_type_id : '';
    document.getElementById('unit-carpet').value = row && row.carpet_sqft != null ? row.carpet_sqft : '';
    document.getElementById('unit-built').value = row && row.built_up_sqft != null ? row.built_up_sqft : '';
    document.getElementById('unit-status').value = row && row.status ? row.status : 'AVAILABLE';
    document.getElementById('unit-sort').value = row && row.sort_order != null ? row.sort_order : 0;
  }

  var addUnitBtn = document.getElementById('btn-add-unit');
  if (addUnitBtn && unitForm) addUnitBtn.addEventListener('click', function(){
    fillUnit(null); setPanel(allotDrawer, false); setPanel(unitDrawer, true);
  });

  document.querySelectorAll('[data-edit-unit]').forEach(function(btn){
    btn.addEventListener('click', function(){
      fillUnit(UNITS[btn.getAttribute('data-id')] || null);
      setPanel(allotDrawer, false); setPanel(unitDrawer, true);
    });
  });

  if (unitForm) unitForm.addEventListener('submit', async function(e){
    e.preventDefault();
    var res = await apiPost(<?= json_encode(site_url('projectUnits/saveUnit')) ?>, new FormData(unitForm));
    if (!res.ok) { toast(res.message || 'Save failed', false); return; }
    toast(res.message || 'Saved', true);
    setTimeout(function(){ location.reload(); }, 350);
  });

  var genBtn = document.getElementById('btn-gen-units');
  if (genBtn) genBtn.addEventListener('click', async function(){
    if (!confirm('Generate units from the project unit mix? Only works when no units exist yet.')) return;
    var res = await apiPost(<?= json_encode(site_url('projectUnits/generate')) ?>, { project_id: projectId });
    if (!res.ok) { toast(res.message || 'Generate failed', false); return; }
    toast(res.message || 'Generated', true);
    setTimeout(function(){ location.reload(); }, 350);
  });

  document.querySelectorAll('[data-del-unit]').forEach(function(btn){
    btn.addEventListener('click', async function(){
      if (!confirm('Delete this unit and its allotment history?')) return;
      var res = await apiPost(<?= json_encode(site_url('projectUnits/deleteUnit')) ?>, { id: btn.getAttribute('data-id') });
      if (!res.ok) { toast(res.message || 'Delete failed', false); return; }
      toast(res.message || 'Deleted', true);
      setTimeout(function(){ location.reload(); }, 350);
    });
  });

  document.querySelectorAll('[data-allot]').forEach(function(btn){
    btn.addEventListener('click', function(){
      var id = btn.getAttribute('data-id');
      var unit = UNITS[id] || {};
      var row = ALLOTS[id] || {};
      document.getElementById('allot-unit-id').value = id || '';
      document.getElementById('allot-sub').textContent = (unit.wing_tower ? unit.wing_tower + ' / ' : '') + (unit.unit_no || '');
      document.getElementById('allot-buyer').value = row.buyer_name || '';
      document.getElementById('allot-phone').value = row.buyer_phone || '';
      document.getElementById('allot-email').value = row.buyer_email || '';
      document.getElementById('allot-status').value = row.unit_status || 'ALLOTTED';
      document.getElementById('allot-amt').value = row.consideration_amount || '';
      document.getElementById('allot-agr-no').value = row.agreement_no || '';
      document.getElementById('allot-agr-date').value = row.agreement_date || '';
      document.getElementById('allot-date').value = row.allotment_date || '';
      document.getElementById('allot-book').value = row.register_book_no || '';
      document.getElementById('allot-entry').value = row.register_entry_no || '';
      document.getElementById('allot-entry-date').value = row.register_entry_date || '';
      document.getElementById('allot-notes').value = row.notes || '';
      setPanel(unitDrawer, false); setPanel(allotDrawer, true);
    });
  });

  if (allotForm) allotForm.addEventListener('submit', async function(e){
    e.preventDefault();
    var res = await apiPost(<?= json_encode(site_url('projectUnits/saveAllotment')) ?>, new FormData(allotForm));
    if (!res.ok) { toast(res.message || 'Save failed', false); return; }
    toast(res.message || 'Saved', true);
    setTimeout(function(){ location.reload(); }, 350);
  });
})();
</script>
<?= $this->endSection() ?>
