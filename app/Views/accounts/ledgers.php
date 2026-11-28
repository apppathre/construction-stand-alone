<?= $this->extend('layouts/portal') ?>
<?php
$kinds       = is_array($kinds ?? null) ? $kinds : [];
$tdsSections = is_array($tdsSections ?? null) ? $tdsSections : [];
$kindIcons   = [
    'general' => 'bi-journal-text',
    'cash'    => 'bi-cash-stack',
    'bank'    => 'bi-bank',
    'upi'     => 'bi-phone',
    'tds'     => 'bi-percent',
];
$kindBadge = [
    'general' => '',
    'cash'    => 'is-success',
    'bank'    => 'is-info',
    'upi'     => 'is-warning',
    'tds'     => 'is-danger',
];
$jsonFlags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE;
?>
<?= $this->section('actions') ?>
<?php if (! empty($canWrite)): ?>
<button type="button" class="btn btn-gold" id="led-add"><i class="bi bi-plus-lg"></i> Add ledger</button>
<?php endif; ?>
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<div class="page-panel">
  <div class="page-panel__body">
    <div class="toolbar-row">
      <input type="search" id="led-search" class="ui-kit-input ui-kit-input--grow" placeholder="Search code, name, bank, UPI, TDS…" autocomplete="off" aria-label="Search ledgers">
      <select id="led-filter-kind" class="ui-kit-input ui-kit-input--md" aria-label="Filter by type">
        <option value="">All types</option>
        <?php foreach ($kinds as $k => $m): ?>
          <option value="<?= esc($k) ?>"><?= esc($m['label']) ?></option>
        <?php endforeach; ?>
      </select>
      <span class="ml-count muted" id="led-count"><?= count($rows) ?> ledger(s)</span>
    </div>

    <div class="table-wrap">
      <table class="data ml-table" id="led-table">
        <thead>
          <tr>
            <th class="ml-num">#</th>
            <th>Ledger</th>
            <th>Type</th>
            <th>Details</th>
            <th>Nature</th>
            <th>Opening</th>
            <th>Status</th>
            <?php if (! empty($canWrite)): ?><th class="th-actions">Action</th><?php endif; ?>
          </tr>
        </thead>
        <tbody>
        <?php if ($rows === []): ?>
          <tr><td colspan="<?= ! empty($canWrite) ? 8 : 7 ?>" class="muted cell-empty">No ledgers yet.</td></tr>
        <?php endif; ?>
        <?php foreach ($rows as $i => $r):
            $kind = (string) ($r['account_kind'] ?? 'general');
            $hay  = strtolower(trim(implode(' ', [
                $r['code'] ?? '',
                $r['name'] ?? '',
                $r['group_name'] ?? '',
                $r['detail_summary'] ?? '',
                $r['bank_name'] ?? '',
                $r['upi_id'] ?? '',
                $r['tds_section'] ?? '',
                $kind,
            ])));
            ?>
          <tr data-search="<?= esc($hay, 'attr') ?>" data-kind="<?= esc($kind, 'attr') ?>">
            <td class="ml-num"><?= $i + 1 ?></td>
            <td>
              <div class="ml-stack">
                <strong><?= esc($r['name']) ?></strong>
                <span class="muted"><?= esc($r['code'] ?: '—') ?> · <?= esc($r['group_name'] ?? '') ?></span>
              </div>
            </td>
            <td>
              <span class="ui-kit-badge <?= esc($kindBadge[$kind] ?? '') ?>">
                <i class="bi <?= esc($kindIcons[$kind] ?? 'bi-journal-text') ?>"></i>
                <?= esc($r['account_kind_label'] ?? $kind) ?>
              </span>
            </td>
            <td class="led-detail-cell"><?= esc($r['detail_summary'] ?? '—') ?></td>
            <td><?= esc(ucfirst((string) ($r['nature'] ?? ''))) ?></td>
            <td>₹ <?= number_format((float) ($r['opening_balance'] ?? 0), 2) ?></td>
            <td>
              <?= ! empty($r['is_active'])
                  ? '<span class="ui-kit-badge is-success">Active</span>'
                  : '<span class="ui-kit-badge">Inactive</span>' ?>
            </td>
            <?php if (! empty($canWrite)): ?>
            <td class="td-actions">
              <button type="button" class="btn btn-lite btn-sm" data-edit="<?= (int) $r['id'] ?>" title="Edit">
                <i class="bi bi-pencil"></i>
              </button>
            </td>
            <?php endif; ?>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<?php if (! empty($canWrite)): ?>
<div class="master-drawer-backdrop" id="led-drawer" data-form-panel="drawer" hidden>
  <div class="master-drawer master-drawer--lg" role="dialog" aria-modal="true" aria-labelledby="led-drawer-title">
    <header class="master-drawer__head">
      <div>
        <div class="ui-kit-eyebrow">Chart of accounts</div>
        <h3 style="margin:0" id="led-drawer-title">Add ledger</h3>
      </div>
      <button type="button" class="btn btn-ghost" data-led-close aria-label="Close">&times;</button>
    </header>
    <form id="led-form" class="master-drawer__form" autocomplete="off">
      <input type="hidden" name="id" id="led-id" value="">
      <div class="master-drawer__body">
        <div class="form-grid">
          <div class="field" style="grid-column:1/-1">
            <label for="led-kind">Account type *</label>
            <div class="led-kind-pills" id="led-kind-pills" role="radiogroup" aria-label="Account type">
              <?php foreach ($kinds as $k => $m): ?>
                <button type="button" class="led-kind-pill" data-kind="<?= esc($k) ?>" aria-pressed="false">
                  <i class="bi <?= esc($kindIcons[$k] ?? 'bi-journal-text') ?>"></i>
                  <span><?= esc($m['label']) ?></span>
                </button>
              <?php endforeach; ?>
            </div>
            <select name="account_kind" id="led-kind" hidden>
              <?php foreach ($kinds as $k => $m): ?>
                <option value="<?= esc($k) ?>"><?= esc($m['label']) ?></option>
              <?php endforeach; ?>
            </select>
            <small class="muted" id="led-kind-hint">Cash, Bank and UPI appear in receipt / payment / contra pickers.</small>
          </div>

          <div class="field"><label for="led-code">Code</label><input name="code" id="led-code" maxlength="40" placeholder="e.g. HDFC-CA"></div>
          <div class="field"><label for="led-name">Name *</label><input name="name" id="led-name" required maxlength="160" placeholder="Display name"></div>
          <div class="field"><label for="led-group">Group</label><input name="group_name" id="led-group" maxlength="80" placeholder="Auto from type"></div>
          <div class="field"><label for="led-nature">Nature</label>
            <select name="nature" id="led-nature">
              <?php foreach (['asset' => 'Asset', 'liability' => 'Liability', 'equity' => 'Equity', 'income' => 'Income', 'expense' => 'Expense'] as $k => $v): ?>
                <option value="<?= $k ?>"><?= $v ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="field"><label for="led-open">Opening balance</label><input type="number" name="opening_balance" id="led-open" step="0.01" value="0"></div>
          <div class="field">
            <label style="display:flex;gap:.5rem;align-items:center;margin-top:1.4rem">
              <input type="checkbox" name="is_active" id="led-active" value="1" checked style="width:auto;min-height:0"> Active
            </label>
          </div>

          <div class="led-panel" id="led-bank-panel" hidden style="grid-column:1/-1">
            <div class="ml-form-section">
              <div class="ml-form-section__title"><i class="bi bi-bank"></i> Bank details</div>
              <p class="ml-form-section__help">Account number &amp; IFSC for reconciliation and payment references. Stored on this ledger only.</p>
            </div>
            <div class="form-grid" style="margin-top:.65rem">
              <div class="field"><label for="led-bank-name">Bank name</label><input name="bank_name" id="led-bank-name" maxlength="120" placeholder="e.g. HDFC Bank"></div>
              <div class="field"><label for="led-bank-branch">Branch</label><input name="bank_branch" id="led-bank-branch" maxlength="120" placeholder="Branch / city"></div>
              <div class="field"><label for="led-bank-ac">Account no.</label><input name="bank_account" id="led-bank-ac" maxlength="60" inputmode="numeric" placeholder="Account number"></div>
              <div class="field"><label for="led-bank-ifsc">IFSC</label><input name="bank_ifsc" id="led-bank-ifsc" maxlength="11" class="text-uppercase" placeholder="SBIN0001234"></div>
              <div class="field"><label for="led-bank-pan">PAN (optional)</label><input name="pan" id="led-bank-pan" maxlength="10" class="text-uppercase" placeholder="ABCDE1234F"></div>
            </div>
          </div>

          <div class="led-panel" id="led-upi-panel" hidden style="grid-column:1/-1">
            <div class="ml-form-section">
              <div class="ml-form-section__title"><i class="bi bi-phone"></i> UPI / wallet</div>
              <p class="ml-form-section__help">VPA used as payment reference on receipts and contractor pays. Format: payee@bank.</p>
            </div>
            <div class="form-grid" style="margin-top:.65rem">
              <div class="field"><label for="led-upi-id">UPI ID / VPA *</label><input name="upi_id" id="led-upi-id" maxlength="120" placeholder="site@okhdfcbank"></div>
              <div class="field"><label for="led-upi-payee">Payee name</label><input name="upi_payee_name" id="led-upi-payee" maxlength="160" placeholder="As shown in UPI app"></div>
              <div class="field"><label for="led-upi-pan">PAN (optional)</label><input name="pan" id="led-upi-pan" maxlength="10" class="text-uppercase" placeholder="ABCDE1234F"></div>
            </div>
          </div>

          <div class="led-panel" id="led-tds-panel" hidden style="grid-column:1/-1">
            <div class="ml-form-section">
              <div class="ml-form-section__title"><i class="bi bi-percent"></i> TDS ledger</div>
              <p class="ml-form-section__help">Liability book for tax deducted at source. Use on contractor / vendor payments; section &amp; rate drive reporting.</p>
            </div>
            <div class="form-grid" style="margin-top:.65rem">
              <div class="field"><label for="led-tds-section">Section *</label>
                <select name="tds_section" id="led-tds-section">
                  <option value="">Select section…</option>
                  <?php foreach ($tdsSections as $k => $label): ?>
                    <option value="<?= esc($k) ?>"><?= esc($label) ?></option>
                  <?php endforeach; ?>
                </select>
              </div>
              <div class="field"><label for="led-tds-rate">Rate % *</label><input type="number" name="tds_rate" id="led-tds-rate" min="0" max="100" step="0.001" placeholder="e.g. 1 or 2"></div>
              <div class="field"><label for="led-tds-pan">Deductee PAN</label><input name="pan" id="led-tds-pan" maxlength="10" class="text-uppercase" placeholder="Party PAN if fixed"></div>
            </div>
          </div>

          <div class="field" style="grid-column:1/-1">
            <label for="led-notes">Notes / narration</label>
            <textarea name="notes" id="led-notes" rows="2" maxlength="500" placeholder="Optional accounting note"></textarea>
          </div>
          <p class="muted form-msg" id="led-form-msg" style="grid-column:1/-1;margin:0"></p>
        </div>
      </div>
      <footer class="master-drawer__foot">
        <button type="button" class="btn btn-lite" data-led-close>Cancel</button>
        <button type="submit" class="btn btn-gold"><i class="bi bi-save"></i> Save ledger</button>
      </footer>
    </form>
  </div>
</div>
<?php endif; ?>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script>
(function () {
  var KINDS = <?= json_encode($kinds, $jsonFlags) ?>;
  var canWrite = <?= ! empty($canWrite) ? 'true' : 'false' ?>;
  var GET_URL = <?= json_encode(site_url('ledgers/get'), $jsonFlags) ?>;
  var SAVE_URL = <?= json_encode(site_url('ledgers/save'), $jsonFlags) ?>;

  var search = document.getElementById('led-search');
  var kindFilter = document.getElementById('led-filter-kind');
  var countEl = document.getElementById('led-count');

  function applyFilters() {
    var q = (search && search.value || '').trim().toLowerCase();
    var k = kindFilter && kindFilter.value || '';
    var n = 0;
    document.querySelectorAll('#led-table tbody tr[data-search]').forEach(function (tr) {
      var ok = (!q || (tr.getAttribute('data-search') || '').indexOf(q) !== -1)
        && (!k || tr.getAttribute('data-kind') === k);
      tr.hidden = !ok;
      if (ok) n++;
    });
    if (countEl) countEl.textContent = n + ' ledger(s)';
  }
  search && search.addEventListener('input', applyFilters);
  kindFilter && kindFilter.addEventListener('change', applyFilters);

  if (!canWrite) return;

  var drawer = document.getElementById('led-drawer');
  var form = document.getElementById('led-form');
  var title = document.getElementById('led-drawer-title');
  var kindSel = document.getElementById('led-kind');
  var msg = document.getElementById('led-form-msg');
  var panFields = ['led-bank-pan', 'led-upi-pan', 'led-tds-pan'];

  function openDrawer() {
    drawer.hidden = false;
    drawer.classList.add('is-open');
    document.body.classList.add('master-drawer-open');
    requestAnimationFrame(function () { drawer.classList.add('is-visible'); });
  }
  function closeDrawer() {
    drawer.classList.remove('is-visible', 'is-open');
    document.body.classList.remove('master-drawer-open');
    setTimeout(function () { drawer.hidden = true; }, 200);
  }
  document.querySelectorAll('[data-led-close]').forEach(function (btn) {
    btn.addEventListener('click', closeDrawer);
  });
  drawer.addEventListener('click', function (e) {
    if (e.target === drawer) closeDrawer();
  });

  function setKind(kind) {
    if (!KINDS[kind]) kind = 'general';
    kindSel.value = kind;
    document.querySelectorAll('.led-kind-pill').forEach(function (btn) {
      var on = btn.getAttribute('data-kind') === kind;
      btn.classList.toggle('is-active', on);
      btn.setAttribute('aria-pressed', on ? 'true' : 'false');
    });
    document.getElementById('led-bank-panel').hidden = kind !== 'bank';
    document.getElementById('led-upi-panel').hidden = kind !== 'upi';
    document.getElementById('led-tds-panel').hidden = kind !== 'tds';

    // Only one PAN input posts; disable siblings so FormData stays clean.
    panFields.forEach(function (id) {
      var el = document.getElementById(id);
      if (!el) return;
      var enable = (kind === 'bank' && id === 'led-bank-pan')
        || (kind === 'upi' && id === 'led-upi-pan')
        || (kind === 'tds' && id === 'led-tds-pan');
      el.disabled = !enable;
      if (!enable) el.value = '';
    });

    var meta = KINDS[kind] || {};
    var group = document.getElementById('led-group');
    var nature = document.getElementById('led-nature');
    if (group && (!group.value || group.dataset.auto === '1')) {
      group.value = meta.group || 'General';
      group.dataset.auto = '1';
    }
    if (nature && (!nature.dataset.touched || nature.dataset.auto === '1')) {
      nature.value = meta.nature || 'asset';
      nature.dataset.auto = '1';
    }
    var hint = document.getElementById('led-kind-hint');
    if (hint) {
      if (kind === 'cash' || kind === 'bank' || kind === 'upi') {
        hint.textContent = 'Marked as cash/bank for receipts, payments and contra.';
      } else if (kind === 'tds') {
        hint.textContent = 'Liability ledger — use when deducting TDS on contractor / vendor pays.';
      } else {
        hint.textContent = 'General P&L or balance-sheet account. Not a payment channel.';
      }
    }
  }

  document.querySelectorAll('.led-kind-pill').forEach(function (btn) {
    btn.addEventListener('click', function () { setKind(btn.getAttribute('data-kind')); });
  });
  document.getElementById('led-group')?.addEventListener('input', function () {
    this.dataset.auto = this.value ? '0' : '1';
  });
  document.getElementById('led-nature')?.addEventListener('change', function () {
    this.dataset.auto = '0';
    this.dataset.touched = '1';
  });

  function resetForm() {
    form.reset();
    document.getElementById('led-id').value = '';
    document.getElementById('led-active').checked = true;
    document.getElementById('led-open').value = '0';
    document.getElementById('led-group').dataset.auto = '1';
    document.getElementById('led-nature').dataset.auto = '1';
    document.getElementById('led-nature').dataset.touched = '';
    if (msg) msg.textContent = '';
    setKind('general');
  }

  function fillForm(row) {
    document.getElementById('led-id').value = row.id || '';
    document.getElementById('led-code').value = row.code || '';
    document.getElementById('led-name').value = row.name || '';
    document.getElementById('led-group').value = row.group_name || '';
    document.getElementById('led-group').dataset.auto = '0';
    document.getElementById('led-nature').value = row.nature || 'asset';
    document.getElementById('led-nature').dataset.auto = '0';
    document.getElementById('led-nature').dataset.touched = '1';
    document.getElementById('led-open').value = row.opening_balance != null ? row.opening_balance : 0;
    document.getElementById('led-active').checked = String(row.is_active) !== '0';
    document.getElementById('led-notes').value = row.notes || '';
    setKind(row.account_kind || 'general');
    document.getElementById('led-bank-name').value = row.bank_name || '';
    document.getElementById('led-bank-branch').value = row.bank_branch || '';
    document.getElementById('led-bank-ac').value = row.bank_account || '';
    document.getElementById('led-bank-ifsc').value = row.bank_ifsc || '';
    document.getElementById('led-upi-id').value = row.upi_id || '';
    document.getElementById('led-upi-payee').value = row.upi_payee_name || '';
    document.getElementById('led-tds-section').value = row.tds_section || '';
    document.getElementById('led-tds-rate').value = row.tds_rate != null ? row.tds_rate : '';
    var pan = row.pan || '';
    panFields.forEach(function (id) {
      var el = document.getElementById(id);
      if (el && !el.disabled) el.value = pan;
    });
  }

  document.getElementById('led-add')?.addEventListener('click', function () {
    resetForm();
    title.textContent = 'Add ledger';
    openDrawer();
  });

  document.querySelectorAll('[data-edit]').forEach(function (btn) {
    btn.addEventListener('click', async function () {
      var id = btn.getAttribute('data-edit');
      title.textContent = 'Edit ledger';
      resetForm();
      openDrawer();
      try {
        var res = await fetch(GET_URL + '/' + id, { headers: { 'X-Requested-With': 'XMLHttpRequest' } });
        var data = await res.json();
        if (!data.ok || !data.row) {
          toast(data.message || 'Could not load ledger', false);
          closeDrawer();
          return;
        }
        fillForm(data.row);
      } catch (err) {
        toast('Could not load ledger', false);
        closeDrawer();
      }
    });
  });

  form.addEventListener('submit', async function (e) {
    e.preventDefault();
    if (msg) msg.textContent = '';
    var fd = new FormData(form);
    if (!document.getElementById('led-active').checked) {
      fd.set('is_active', '0');
    }
    var res = await apiPost(SAVE_URL, fd);
    if (msg) msg.textContent = res.message || '';
    toast(res.message || '', !!res.ok);
    if (res.ok) location.reload();
  });
})();
</script>
<?= $this->endSection() ?>
