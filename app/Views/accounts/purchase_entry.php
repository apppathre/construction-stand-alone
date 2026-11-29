<?= $this->extend('layouts/portal') ?>
<?= $this->section('actions') ?>
<?php if (! empty($canWrite)): ?>
<button type="button" class="btn btn-gold" id="pe-add"><i class="bi bi-plus-lg"></i> New Purchase Entry</button>
<?php endif; ?>
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<div class="page-panel">
  <div class="page-panel__body">
    <div class="table-wrap">
      <table class="data">
        <thead><tr><th>PE No</th><th>Date</th><th>Vendor</th><th>GRN</th><th>Amount</th><th>Status</th><?php if (! empty($canWrite)): ?><th></th><?php endif; ?></tr></thead>
        <tbody>
        <?php if ($rows === []): ?>
          <tr><td colspan="7" class="muted cell-empty">No purchase entries yet. Site posts Truck Receive (or GRN), then bill unbilled receives here.</td></tr>
        <?php endif; ?>
        <?php foreach ($rows as $r): ?>
          <tr>
            <td><strong><?= esc($r['pe_number']) ?></strong></td>
            <td><?= esc($r['pe_date']) ?></td>
            <td><?= esc($r['vendor_name'] ?? '') ?></td>
            <td><?php
              $grnBits = array_filter([
                  $r['grn_number'] ?? null,
                  $r['tr_number'] ?? null,
                  $r['vehicle_no'] ?? null,
              ]);
              echo $grnBits !== [] ? esc(implode(' · ', $grnBits)) : '—';
            ?></td>
            <td>₹ <?= number_format((float) $r['total_amount'], 2) ?></td>
            <td><span class="ui-kit-badge"><?= esc($r['status']) ?></span></td>
            <?php if (! empty($canWrite) && ($r['status'] ?? '') === 'DRAFT'): ?>
            <td>
              <button type="button" class="btn btn-lite btn-sm" data-edit="<?= (int) $r['id'] ?>"><i class="bi bi-pencil"></i></button>
              <button type="button" class="btn btn-ghost btn-sm" data-cancel="<?= (int) $r['id'] ?>" title="Delete draft">×</button>
            </td>
            <?php elseif (! empty($canWrite) && ($r['status'] ?? '') === 'POSTED'): ?>
            <td><button type="button" class="btn btn-ghost btn-sm" data-cancel="<?= (int) $r['id'] ?>">Cancel</button></td>
            <?php elseif (! empty($canWrite)): ?><td></td><?php endif; ?>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<?php if (! empty($canWrite)): ?>
<div class="master-drawer-backdrop" id="pe-drawer" data-form-panel="drawer" hidden>
  <div class="master-drawer master-drawer--xl" role="dialog" aria-modal="true">
    <header class="master-drawer__head">
      <div><div class="ui-kit-eyebrow">Accounts bill</div><h3 style="margin:0" id="pe-title">New Purchase Entry</h3></div>
      <button type="button" class="btn btn-ghost" data-pe-close>&times;</button>
    </header>
    <form id="pe-form" class="master-drawer__form">
      <input type="hidden" name="id" id="pe-id" value="">
      <input type="hidden" name="do_post" id="pe-do-post" value="0">
      <div class="master-drawer__body">
        <div class="form-grid">
          <div class="field"><label>Date *</label><input type="date" name="pe_date" id="pe-date" required value="<?= date('Y-m-d') ?>"></div>
          <div class="field"><label>Vendor *</label>
            <select name="vendor_id" id="pe-vendor" required>
              <option value="">Select…</option>
              <?php foreach ($vendors as $vid => $vname): ?>
                <option value="<?= (int) $vid ?>"><?= esc($vname) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="field" style="grid-column:1/-1"><label>Unbilled receive (GRN / Truck)</label>
            <select name="grn_id" id="pe-grn">
              <option value="">— Select truck / GRN to load qty —</option>
            </select>
            <p class="muted" style="margin:.35rem 0 0;font-size:.8rem">Truck Receive posts stock as a GRN. Pick it here to bill rates on Purchase Entry.</p>
          </div>
          <div class="field"><label>Vendor bill no</label><input name="vendor_bill_no" id="pe-bill-no" maxlength="80"></div>
          <div class="field"><label>Vendor bill date</label><input type="date" name="vendor_bill_date" id="pe-bill-date"></div>
          <div class="field" style="grid-column:1/-1"><label>Narration</label><input name="narration" id="pe-narration" maxlength="500"></div>
        </div>
        <div class="table-wrap" style="margin-top:1rem">
          <table class="data" id="pe-lines">
            <thead><tr><th>Item</th><th>Unit</th><th>Qty</th><th>Rate</th><th>Amount</th></tr></thead>
            <tbody></tbody>
          </table>
        </div>
        <input type="hidden" name="lines" id="pe-lines-json" value="[]">
        <p class="muted" id="pe-msg" style="margin-top:.5rem"></p>
      </div>
      <footer class="master-drawer__foot">
        <button type="button" class="btn btn-lite" data-pe-close>Cancel</button>
        <button type="submit" class="btn btn-lite" id="pe-save">Save draft</button>
        <button type="button" class="btn btn-gold" id="pe-post">Save &amp; post</button>
      </footer>
    </form>
  </div>
</div>
<?php endif; ?>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script>
(function(){
  var canWrite = <?= ! empty($canWrite) ? 'true' : 'false' ?>;
  var UNBILLED = <?= json_encode($unbilled ?? [], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
  if (!canWrite) return;
  var drawer = document.getElementById('pe-drawer');
  var form = document.getElementById('pe-form');
  var lineState = [];

  function open(){ drawer.hidden=false; drawer.classList.add('is-open'); document.body.classList.add('master-drawer-open'); requestAnimationFrame(function(){ drawer.classList.add('is-visible'); }); }
  function close(){ drawer.classList.remove('is-visible','is-open'); document.body.classList.remove('master-drawer-open'); setTimeout(function(){ drawer.hidden=true; },200); }
  document.querySelectorAll('[data-pe-close]').forEach(function(b){ b.addEventListener('click', close); });

  function grnLabel(g){
    var parts = [g.grn_number || ('GRN#'+g.id)];
    if (g.tr_number) parts.push(g.tr_number);
    if (g.vehicle_no) parts.push(g.vehicle_no);
    if (g.grn_date) parts.push(g.grn_date);
    if (g.from_truck) parts.push('Truck');
    return parts.join(' · ');
  }
  function fillGrnOptions(vendorId){
    var sel = document.getElementById('pe-grn');
    sel.innerHTML = '<option value="">— Select truck / GRN to load qty —</option>';
    UNBILLED.forEach(function(g){
      if (vendorId && String(g.vendor_id) !== String(vendorId)) return;
      var o = document.createElement('option');
      o.value = g.id; o.textContent = grnLabel(g);
      sel.appendChild(o);
    });
  }

  function renderLines(){
    var tb = document.querySelector('#pe-lines tbody');
    tb.innerHTML = '';
    lineState.forEach(function(ln, idx){
      var tr = document.createElement('tr');
      tr.innerHTML = '<td>'+esc(ln.item_name||('#'+ln.item_id))+'<input type="hidden" data-i="'+idx+'" data-k="item_id" value="'+ln.item_id+'">'+(ln.grn_item_id?'<input type="hidden" data-i="'+idx+'" data-k="grn_item_id" value="'+ln.grn_item_id+'">':'')+'</td>'+
        '<td><input class="ui-kit-input" data-i="'+idx+'" data-k="unit_code" value="'+esc(ln.unit_code||'Nos')+'" style="width:5rem"></td>'+
        '<td><input type="number" step="0.001" class="ui-kit-input" data-i="'+idx+'" data-k="qty" value="'+ln.qty+'" style="width:6rem"></td>'+
        '<td><input type="number" step="0.01" class="ui-kit-input" data-i="'+idx+'" data-k="rate" value="'+ln.rate+'" style="width:7rem"></td>'+
        '<td class="pe-amt">'+(Math.round(ln.qty*ln.rate*100)/100).toFixed(2)+'</td>';
      tb.appendChild(tr);
    });
    tb.querySelectorAll('input[data-k]').forEach(function(inp){
      inp.addEventListener('input', function(){
        var i = +inp.getAttribute('data-i'); var k = inp.getAttribute('data-k');
        lineState[i][k] = k==='qty'||k==='rate' ? parseFloat(inp.value||0) : inp.value;
        var amt = tb.querySelectorAll('.pe-amt')[i];
        if (amt) amt.textContent = (Math.round(lineState[i].qty*lineState[i].rate*100)/100).toFixed(2);
      });
    });
    document.getElementById('pe-lines-json').value = JSON.stringify(lineState.map(function(ln){
      return { item_id: ln.item_id, grn_item_id: ln.grn_item_id||null, unit_code: ln.unit_code, qty: ln.qty, rate: ln.rate, narration: ln.narration||'' };
    }));
  }

  function loadGrn(grnId){
    var g = UNBILLED.find(function(x){ return String(x.id)===String(grnId); });
    if (!g) { lineState=[]; renderLines(); return; }
    document.getElementById('pe-vendor').value = g.vendor_id;
    lineState = (g.lines||[]).map(function(ln){
      return {
        grn_item_id: ln.id,
        item_id: ln.item_id,
        item_name: ln.item_name || ln.sku || '',
        unit_code: ln.unit_code || 'Nos',
        qty: +ln.qty_unbilled,
        rate: +ln.unit_rate || 0
      };
    });
    renderLines();
  }

  document.getElementById('pe-add')?.addEventListener('click', function(){
    form.reset(); document.getElementById('pe-id').value=''; document.getElementById('pe-do-post').value='0';
    document.getElementById('pe-date').value = new Date().toISOString().slice(0,10);
    document.getElementById('pe-title').textContent='New Purchase Entry';
    fillGrnOptions(''); lineState=[]; renderLines(); open();
  });
  document.getElementById('pe-vendor')?.addEventListener('change', function(){ fillGrnOptions(this.value); });
  document.getElementById('pe-grn')?.addEventListener('change', function(){ loadGrn(this.value); });

  document.querySelectorAll('[data-edit]').forEach(function(b){
    b.addEventListener('click', async function(){
      var res = await apiGet(<?= json_encode(site_url('purchaseEntry/get')) ?> + '/' + b.getAttribute('data-edit'));
      if (!res.ok || !res.row) { toast(res.message||'Load failed', false); return; }
      var r = res.row;
      document.getElementById('pe-id').value=r.id;
      document.getElementById('pe-date').value=r.pe_date;
      document.getElementById('pe-vendor').value=r.vendor_id;
      fillGrnOptions(r.vendor_id);
      document.getElementById('pe-grn').value=r.grn_id||'';
      document.getElementById('pe-bill-no').value=r.vendor_bill_no||'';
      document.getElementById('pe-bill-date').value=r.vendor_bill_date||'';
      document.getElementById('pe-narration').value=r.narration||'';
      document.getElementById('pe-title').textContent='Edit '+r.pe_number;
      lineState = (r.lines||[]).map(function(ln){
        return { grn_item_id: ln.grn_item_id, item_id: ln.item_id, item_name: ln.item_name||'', unit_code: ln.unit_code, qty: +ln.qty, rate: +ln.rate };
      });
      renderLines(); open();
    });
  });

  async function submit(post){
    document.getElementById('pe-do-post').value = post ? '1' : '0';
    renderLines();
    var res = await apiPost(<?= json_encode(site_url('purchaseEntry/save')) ?>, new FormData(form));
    toast(res.message||'', !!res.ok);
    if (res.ok) location.reload();
  }
  form.addEventListener('submit', function(e){ e.preventDefault(); submit(false); });
  document.getElementById('pe-post')?.addEventListener('click', function(){ submit(true); });

  document.querySelectorAll('[data-cancel]').forEach(function(b){
    b.addEventListener('click', async function(){
      if (!confirm('Cancel this Purchase Entry? Money posting will be reversed.')) return;
      var fd = new FormData();
      fd.set('id', b.getAttribute('data-cancel'));
      var res = await apiPost(<?= json_encode(site_url('purchaseEntry/cancel')) ?>, fd);
      toast(res.message || '', !!res.ok);
      if (res.ok) location.reload();
    });
  });
})();
</script>
<?= $this->endSection() ?>
