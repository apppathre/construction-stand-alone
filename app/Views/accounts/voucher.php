<?= $this->extend('layouts/portal') ?>
<?= $this->section('content') ?>
<?php
$kind = $kind ?? 'receipt';
$isJournal = $kind === 'journal';
$isContra = $kind === 'contra';
$cashDefault = (int) (($defaults['cash'] ?? 0) ?: ($cashBank[0]['id'] ?? 0));
?>
<div class="page-panel">
  <div class="page-panel__body">
    <form id="acc-form" class="v-form" autocomplete="off">
      <input type="hidden" name="id" value="">
      <div class="form-grid">
        <div class="field">
          <label>Date *</label>
          <input type="date" name="voucher_date" value="<?= esc(date('Y-m-d')) ?>" required>
        </div>
        <?php if (! $isJournal): ?>
          <?php if ($isContra): ?>
            <div class="field">
              <label>From cash/bank *</label>
              <select name="cash_ledger_id" required>
                <option value="">Select…</option>
                <?php foreach ($cashBank as $l): ?>
                  <option value="<?= (int) $l['id'] ?>" <?= (int) $l['id'] === $cashDefault ? 'selected' : '' ?>><?= esc($l['name']) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="field">
              <label>To cash/bank *</label>
              <select name="party_ledger_id" required>
                <option value="">Select…</option>
                <?php foreach ($cashBank as $l): ?>
                  <option value="<?= (int) $l['id'] ?>"><?= esc($l['name']) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
          <?php else: ?>
            <div class="field">
              <label>Party ledger *</label>
              <select name="party_ledger_id" id="acc-party" required>
                <option value="">Select…</option>
                <?php foreach ($ledgers as $l): if (! empty($l['is_cash_bank'])) continue; ?>
                  <option value="<?= (int) $l['id'] ?>"><?= esc($l['name']) ?></option>
                <?php endforeach; ?>
              </select>
              <?php if (($kind ?? '') === 'payment'): ?>
                <p class="muted" id="acc-party-bal" style="margin:.35rem 0 0;font-size:.8rem">Outstanding: —</p>
              <?php endif; ?>
            </div>
            <div class="field">
              <label>Cash / bank *</label>
              <select name="cash_ledger_id" required>
                <option value="">Select…</option>
                <?php foreach ($cashBank as $l): ?>
                  <option value="<?= (int) $l['id'] ?>" <?= (int) $l['id'] === $cashDefault ? 'selected' : '' ?>><?= esc($l['name']) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
          <?php endif; ?>
          <div class="field">
            <label>Amount *</label>
            <input type="number" name="amount" min="0.01" step="0.01" required>
          </div>
        <?php endif; ?>
        <div class="field" style="grid-column:1/-1">
          <label>Narration</label>
          <input type="text" name="narration" maxlength="500">
        </div>
      </div>

      <?php if ($isJournal): ?>
        <h4 class="v-lines-title">Lines (Dr = Cr)</h4>
        <div class="table-wrap">
          <table class="data" id="acc-lines">
            <thead><tr><th>Ledger</th><th>Side</th><th>Amount</th><th></th></tr></thead>
            <tbody></tbody>
          </table>
        </div>
        <button type="button" class="btn btn-ghost" id="acc-add-line"><i class="bi bi-plus"></i> Add line</button>
      <?php endif; ?>

      <div class="v-form-foot" style="margin-top:1rem">
        <button type="button" class="btn-lite" id="acc-clear">Clear</button>
        <?php if ($canWrite): ?>
          <button type="submit" class="btn-gold"><i class="bi bi-save"></i> Save</button>
        <?php endif; ?>
      </div>
    </form>

    <hr style="margin:1.5rem 0;border:0;border-top:1px solid var(--line)">
    <div class="toolbar" style="gap:.5rem;margin-bottom:.75rem">
      <input type="text" class="dr-range-input" data-date-range data-from="#acc-from" data-to="#acc-to"
             data-start="<?= esc($from) ?>" data-end="<?= esc($to) ?>"
             value="<?= esc(date('d-m-Y', strtotime($from)) . ' — ' . date('d-m-Y', strtotime($to))) ?>"
             readonly aria-label="Date range" title="Date range (dd-mm-yyyy)" placeholder="dd-mm-yyyy — dd-mm-yyyy">
      <input type="hidden" id="acc-from" value="<?= esc($from) ?>">
      <input type="hidden" id="acc-to" value="<?= esc($to) ?>">
      <button type="button" class="btn-gold" id="acc-load"><i class="bi bi-search"></i> List</button>
    </div>
    <div class="table-wrap">
      <table class="data">
        <thead><tr><th>No.</th><th>Date</th><th>Party / notes</th><th>Amount</th><th></th></tr></thead>
        <tbody id="acc-list"><tr><td colspan="5" class="muted">Press List.</td></tr></tbody>
      </table>
    </div>
  </div>
</div>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script>
(function(){
  var base = <?= json_encode($base) ?>;
  var kind = <?= json_encode($kind) ?>;
  var ledgers = <?= json_encode($ledgers) ?>;
  var form = document.getElementById('acc-form');
  var tbody = document.querySelector('#acc-lines tbody');

  function ledgerOptions(sel){
    var h = '<option value="">Select…</option>';
    ledgers.forEach(function(l){
      h += '<option value="'+l.id+'"'+(String(sel)===String(l.id)?' selected':'')+'>'+esc(l.name)+'</option>';
    });
    return h;
  }
  function addLine(data){
    if (!tbody) return;
    data = data || {};
    var tr = document.createElement('tr');
    tr.innerHTML = '<td><select data-k="ledger_id">'+ledgerOptions(data.ledger_id)+'</select></td>'+
      '<td><select data-k="side"><option value="dr"'+(data.side==='cr'?'':' selected')+'>Dr</option><option value="cr"'+(data.side==='cr'?' selected':'')+'>Cr</option></select></td>'+
      '<td><input type="number" data-k="amount" min="0" step="0.01" value="'+(data.amount||'')+'" style="width:110px"></td>'+
      '<td><button type="button" class="btn btn-ghost" data-rm><i class="bi bi-trash"></i></button></td>';
    tbody.appendChild(tr);
    tr.querySelector('[data-rm]').onclick = function(){ tr.remove(); };
  }
  if (tbody) {
    document.getElementById('acc-add-line').onclick = function(){ addLine(); };
    addLine({side:'dr'}); addLine({side:'cr'});
  }

  form.addEventListener('submit', async function(e){
    e.preventDefault();
    var fd = new FormData(form);
    if (kind === 'journal') {
      var lines = [];
      tbody.querySelectorAll('tr').forEach(function(tr){
        lines.push({
          ledger_id: tr.querySelector('[data-k="ledger_id"]').value,
          side: tr.querySelector('[data-k="side"]').value,
          amount: tr.querySelector('[data-k="amount"]').value
        });
      });
      fd.set('lines', JSON.stringify(lines));
    }
    var res = await apiPost(base + '/save', fd);
    toast(res.message || (res.ok?'Saved':'Failed'), !!res.ok);
    if (res.ok) { form.reset(); loadList(); }
  });
  document.getElementById('acc-clear').onclick = function(){ form.reset(); form.elements.id.value=''; };

  async function loadList(){
    var from = document.getElementById('acc-from').value;
    var to = document.getElementById('acc-to').value;
    var res = await apiGet(base + '/list?from='+encodeURIComponent(from)+'&to='+encodeURIComponent(to));
    var box = document.getElementById('acc-list');
    if (!res.ok || !(res.rows||[]).length) {
      box.innerHTML = '<tr><td colspan="5" class="muted">No vouchers.</td></tr>';
      return;
    }
    box.innerHTML = res.rows.map(function(r){
      return '<tr><td>'+esc(r.voucher_no)+'</td><td>'+esc(r.voucher_date)+'</td><td>'+esc(r.party_name||r.narration||'')+'</td><td>₹ '+Number(r.total_amount||0).toFixed(2)+'</td>'+
        '<td><button type="button" class="btn btn-ghost" data-cancel="'+r.id+'">Cancel</button></td></tr>';
    }).join('');
    box.querySelectorAll('[data-cancel]').forEach(function(b){
      b.onclick = async function(){
        if (!confirm('Cancel this voucher?')) return;
        var fd = new FormData(); fd.set('id', b.getAttribute('data-cancel'));
        var res = await apiPost(base + '/cancel', fd);
        toast(res.message||'', !!res.ok); if (res.ok) loadList();
      };
    });
  }
  document.getElementById('acc-load').onclick = loadList;

  var partySel = document.getElementById('acc-party');
  var balEl = document.getElementById('acc-party-bal');
  async function refreshPartyBal(){
    if (!balEl || !partySel) return;
    var id = partySel.value;
    if (!id) { balEl.textContent = 'Outstanding: —'; return; }
    var res = await apiGet(base + '/partyBalance?ledger_id=' + encodeURIComponent(id));
    if (!res.ok) { balEl.textContent = 'Outstanding: —'; return; }
    var bal = Number(res.balance || 0);
    if (bal < 0) {
      balEl.textContent = 'Outstanding (credit): ₹ ' + Math.abs(bal).toFixed(2);
    } else if (bal > 0) {
      balEl.textContent = 'Balance (debit): ₹ ' + bal.toFixed(2);
    } else {
      balEl.textContent = 'Outstanding: ₹ 0.00';
    }
  }
  if (partySel && balEl) {
    partySel.addEventListener('change', refreshPartyBal);
  }
})();
</script>
<?= $this->endSection() ?>
