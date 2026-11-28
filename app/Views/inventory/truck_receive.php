<?= $this->extend('layouts/portal') ?>
<?= $this->section('actions') ?>
<?php if (! empty($canWrite)): ?>
<button type="button" class="btn btn-gold" id="tr-add"><i class="bi bi-plus-lg"></i> New truck receive</button>
<?php endif; ?>
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<?php
$jsonFlags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE;
$filters   = $filters ?? [];
?>
<div class="page-panel">
  <div class="page-panel__body">
    <form method="get" class="toolbar-row" style="margin-bottom:1rem">
      <select name="status" class="ui-kit-input ui-kit-input--md" onchange="this.form.submit()">
        <option value="">All status</option>
        <?php foreach (['DRAFT' => 'Draft', 'POSTED' => 'Posted'] as $k => $lab): ?>
          <option value="<?= $k ?>" <?= ($filters['status'] ?? '') === $k ? 'selected' : '' ?>><?= $lab ?></option>
        <?php endforeach; ?>
      </select>
      <select name="vendor_id" class="ui-kit-input ui-kit-input--md" onchange="this.form.submit()">
        <option value="">All suppliers</option>
        <?php foreach ($vendors as $vid => $vname): ?>
          <option value="<?= (int) $vid ?>" <?= (int) ($filters['vendor_id'] ?? 0) === (int) $vid ? 'selected' : '' ?>><?= esc($vname) ?></option>
        <?php endforeach; ?>
      </select>
      <span class="muted ml-count"><?= count($rows) ?> receive(s)</span>
    </form>
    <div class="table-wrap">
      <table class="data">
        <thead>
          <tr>
            <th>TR No</th><th>Date</th><th>Supplier</th><th>Site</th><th>Vehicle</th><th>Arrived</th><th>Left</th><th>GRN</th><th>Status</th><th></th>
          </tr>
        </thead>
        <tbody>
        <?php if ($rows === []): ?>
          <tr><td colspan="10" class="muted cell-empty">No truck receives yet. Record a gate arrival to put stock on site.</td></tr>
        <?php endif; ?>
        <?php foreach ($rows as $r): ?>
          <tr>
            <td><strong><?= esc($r['tr_number']) ?></strong></td>
            <td><?= esc($r['tr_date']) ?></td>
            <td><?= esc($r['vendor_name'] ?? '') ?></td>
            <td><?= esc($r['location_name'] ?? '') ?></td>
            <td><?= esc($r['vehicle_no'] ?? '—') ?></td>
            <td><?= esc($r['arrived_at'] ?? '—') ?></td>
            <td><?= esc($r['left_at'] ?? '—') ?></td>
            <td><?= esc($r['grn_number'] ?? '—') ?></td>
            <td><span class="ui-kit-badge <?= ($r['status'] ?? '') === 'POSTED' ? 'is-success' : '' ?>"><?= esc($r['status']) ?></span></td>
            <td>
              <?php if (! empty($canWrite) && ($r['status'] ?? '') === 'DRAFT'): ?>
                <button type="button" class="btn btn-lite btn-sm" data-edit="<?= (int) $r['id'] ?>" title="Edit"><i class="bi bi-pencil"></i></button>
              <?php else: ?>
                <button type="button" class="btn btn-lite btn-sm" data-view="<?= (int) $r['id'] ?>" title="View"><i class="bi bi-eye"></i></button>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<div class="master-drawer-backdrop" id="tr-drawer" data-form-panel="drawer" hidden>
  <div class="master-drawer master-drawer--xl" role="dialog" aria-modal="true">
    <header class="master-drawer__head">
      <div>
        <div class="ui-kit-eyebrow">Site gate</div>
        <h3 style="margin:0" id="tr-title">New truck receive</h3>
      </div>
      <button type="button" class="btn btn-ghost" data-tr-close>&times;</button>
    </header>
    <form id="tr-form" class="master-drawer__form" enctype="multipart/form-data">
      <input type="hidden" name="id" id="tr-id" value="">
      <input type="hidden" name="do_post" id="tr-do-post" value="0">
      <div class="master-drawer__body">
        <div class="form-grid">
          <div class="field"><label>Date *</label><input type="date" name="tr_date" id="tr-date" required value="<?= date('Y-m-d') ?>"></div>
          <div class="field"><label>Site *</label>
            <select name="location_id" id="tr-site" required>
              <option value="">Select…</option>
              <?php foreach ($sites as $sid => $slabel): ?>
                <option value="<?= (int) $sid ?>" <?= (int) ($workingSite ?? 0) === (int) $sid ? 'selected' : '' ?>><?= esc($slabel) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="field"><label>Supplier *</label>
            <select name="vendor_id" id="tr-vendor" required>
              <option value="">Select…</option>
              <?php foreach ($vendors as $vid => $vname): ?>
                <option value="<?= (int) $vid ?>"><?= esc($vname) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="field"><label>Vehicle no.</label><input name="vehicle_no" id="tr-vehicle" maxlength="40" placeholder="MH12AB1234"></div>
          <div class="field"><label>Arrived *</label><input type="datetime-local" name="arrived_at" id="tr-arrived"></div>
          <div class="field"><label>Left</label><input type="datetime-local" name="left_at" id="tr-left"></div>
          <div class="field"><label>Challan / DN no.</label><input name="challan_no" id="tr-challan" maxlength="60"></div>
          <div class="field" style="grid-column:1/-1"><label>Narration</label><input name="narration" id="tr-narration" maxlength="500"></div>
        </div>

        <div class="ml-form-section" style="margin-top:1rem">
          <div class="ml-form-section__title">Items received</div>
          <p class="ml-form-section__help">Qty can auto-fill from the last posted truck for the same supplier + item.</p>
        </div>
        <div class="toolbar" style="margin:.5rem 0">
          <button type="button" class="btn btn-lite btn-sm" id="tr-add-line"><i class="bi bi-plus"></i> Add line</button>
        </div>
        <div class="table-wrap">
          <table class="data" id="tr-lines">
            <thead><tr><th>Item</th><th>Unit</th><th>Qty</th><th>Rate (hint)</th><th>Suggest</th><th></th></tr></thead>
            <tbody></tbody>
          </table>
        </div>
        <input type="hidden" name="lines" id="tr-lines-json" value="[]">

        <div style="margin-top:1rem" id="tr-attach-wrap">
          <?= view('partials/attach_box', ['label' => 'Challan / weigh photo (optional)', 'field' => 'photo', 'allowPdf' => false]) ?>
        </div>
        <div id="tr-existing-att" class="muted" style="margin-top:.5rem"></div>
        <p class="muted" id="tr-msg" style="margin-top:.5rem"></p>
      </div>
      <footer class="master-drawer__foot">
        <button type="button" class="btn btn-lite" data-tr-close>Cancel</button>
        <button type="submit" class="btn btn-lite" id="tr-save">Save draft</button>
        <button type="button" class="btn btn-gold" id="tr-post">Save &amp; post stock</button>
      </footer>
    </form>
  </div>
</div>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script src="<?= base_url('assets/js/attach.js') ?>?v=<?= @filemtime(FCPATH . 'assets/js/attach.js') ?>"></script>
<script>
(function(){
  var canWrite = <?= ! empty($canWrite) ? 'true' : 'false' ?>;
  var ITEMS = <?= json_encode($items ?? [], $jsonFlags) ?>;
  var SUGGEST_URL = <?= json_encode(site_url('truckReceive/suggestQty'), $jsonFlags) ?>;
  var GET_URL = <?= json_encode(site_url('truckReceive/get'), $jsonFlags) ?>;
  var SAVE_URL = <?= json_encode(site_url('truckReceive/save'), $jsonFlags) ?>;
  var esc = window.esc || function(s){ return String(s==null?'':s).replace(/[&<>"']/g,function(c){return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c];}); };

  var drawer = document.getElementById('tr-drawer');
  var form = document.getElementById('tr-form');
  var lineState = [];
  var readOnly = false;

  function open(){ drawer.hidden=false; drawer.classList.add('is-open'); document.body.classList.add('master-drawer-open'); requestAnimationFrame(function(){ drawer.classList.add('is-visible'); }); }
  function close(){ drawer.classList.remove('is-visible','is-open'); document.body.classList.remove('master-drawer-open'); setTimeout(function(){ drawer.hidden=true; },200); }
  document.querySelectorAll('[data-tr-close]').forEach(function(b){ b.addEventListener('click', close); });

  function itemOptions(sel){
    var h = '<option value="">Select item…</option>';
    ITEMS.forEach(function(i){
      h += '<option value="'+i.id+'"'+(String(sel)===String(i.id)?' selected':'')+'>'+esc((i.sku?i.sku+' — ':'')+i.name)+'</option>';
    });
    return h;
  }

  function syncJson(){
    document.getElementById('tr-lines-json').value = JSON.stringify(lineState.map(function(ln){
      return { item_id: ln.item_id, unit_code: ln.unit_code, qty: ln.qty, rate: ln.rate };
    }));
  }

  function renderLines(){
    var tb = document.querySelector('#tr-lines tbody');
    tb.innerHTML = '';
    lineState.forEach(function(ln, idx){
      var tr = document.createElement('tr');
      tr.innerHTML =
        '<td><select class="ui-kit-input" data-i="'+idx+'" data-k="item_id" '+(readOnly?'disabled':'')+'>'+itemOptions(ln.item_id)+'</select></td>'+
        '<td><input class="ui-kit-input" data-i="'+idx+'" data-k="unit_code" value="'+esc(ln.unit_code||'Nos')+'" style="width:5rem" '+(readOnly?'readonly':'')+'></td>'+
        '<td><input type="number" step="0.001" class="ui-kit-input" data-i="'+idx+'" data-k="qty" value="'+(ln.qty||'')+'" style="width:6rem" '+(readOnly?'readonly':'')+'></td>'+
        '<td><input type="number" step="0.01" class="ui-kit-input" data-i="'+idx+'" data-k="rate" value="'+(ln.rate||0)+'" style="width:6rem" '+(readOnly?'readonly':'')+'></td>'+
        '<td class="muted" style="font-size:.78rem" data-suggest-meta="'+idx+'">'+(ln._hint||'')+'</td>'+
        '<td>'+(readOnly?'':'<button type="button" class="btn btn-ghost btn-sm" data-rm="'+idx+'">&times;</button>')+'</td>';
      tb.appendChild(tr);
    });
    tb.querySelectorAll('input[data-k],select[data-k]').forEach(function(el){
      el.addEventListener('change', function(){ onLineChange(el); });
      el.addEventListener('input', function(){ onLineChange(el); });
    });
    tb.querySelectorAll('[data-rm]').forEach(function(b){
      b.addEventListener('click', function(){ lineState.splice(+b.getAttribute('data-rm'),1); renderLines(); });
    });
    syncJson();
  }

  async function onLineChange(el){
    var i = +el.getAttribute('data-i'); var k = el.getAttribute('data-k');
    var v = el.value;
    if (k==='item_id') {
      lineState[i].item_id = +v||0;
      var it = ITEMS.find(function(x){ return String(x.id)===String(v); });
      if (it && !lineState[i].unit_code) lineState[i].unit_code = it.unit || 'Nos';
      await applySuggest(i);
      renderLines();
      return;
    }
    if (k==='qty' || k==='rate') lineState[i][k] = parseFloat(v||0);
    else lineState[i][k] = v;
    syncJson();
  }

  async function applySuggest(idx){
    var ln = lineState[idx];
    var vendorId = document.getElementById('tr-vendor').value;
    var locId = document.getElementById('tr-site').value;
    if (!vendorId || !ln.item_id) return;
    try {
      var res = await apiGet(SUGGEST_URL + '?vendor_id='+encodeURIComponent(vendorId)+'&item_id='+encodeURIComponent(ln.item_id)+'&location_id='+encodeURIComponent(locId||''));
      if (res && res.qty != null) {
        if (!ln.qty) ln.qty = res.qty;
        if (res.unit_code) ln.unit_code = res.unit_code;
        if (res.rate != null && !ln.rate) ln.rate = res.rate;
        ln._hint = 'Last: '+res.qty+(res.from?' ('+res.from+')':'');
      } else {
        ln._hint = '';
      }
    } catch (e) {}
  }

  document.getElementById('tr-add-line')?.addEventListener('click', function(){
    lineState.push({ item_id:0, unit_code:'Nos', qty:'', rate:0, _hint:'' });
    renderLines();
  });

  function resetForm(){
    form.reset();
    document.getElementById('tr-id').value='';
    document.getElementById('tr-do-post').value='0';
    document.getElementById('tr-date').value = new Date().toISOString().slice(0,10);
    document.getElementById('tr-existing-att').innerHTML='';
    readOnly=false;
    lineState=[{ item_id:0, unit_code:'Nos', qty:'', rate:0, _hint:'' }];
    var box = drawer.querySelector('[data-attach]');
    if (box && window.AttachBox) AttachBox.reset(box);
    renderLines();
    document.getElementById('tr-save').hidden=false;
    document.getElementById('tr-post').hidden=false;
    document.getElementById('tr-add-line').hidden=false;
  }

  function setEditable(on){
    readOnly = !on;
    ['tr-date','tr-site','tr-vendor','tr-vehicle','tr-arrived','tr-left','tr-challan','tr-narration'].forEach(function(id){
      var el = document.getElementById(id);
      if (!el) return;
      if (el.tagName === 'SELECT' || el.tagName === 'INPUT') {
        if (el.tagName === 'SELECT') el.disabled = !on;
        else el.readOnly = !on;
      }
    });
    document.getElementById('tr-save').hidden = !on;
    document.getElementById('tr-post').hidden = !on;
    document.getElementById('tr-add-line').hidden = !on;
    var att = document.getElementById('tr-attach-wrap');
    if (att) att.hidden = !on;
  }

  document.getElementById('tr-add')?.addEventListener('click', function(){
    if (!canWrite) return;
    resetForm();
    setEditable(true);
    document.getElementById('tr-title').textContent='New truck receive';
    open();
  });

  async function loadRow(id, viewOnly){
    var res = await apiGet(GET_URL + '/' + id);
    if (!res.ok || !res.row) { toast(res.message||'Load failed', false); return; }
    var r = res.row;
    var editable = canWrite && !viewOnly && r.status==='DRAFT';
    setEditable(editable);
    document.getElementById('tr-id').value=r.id;
    document.getElementById('tr-date').value=r.tr_date;
    document.getElementById('tr-site').value=r.location_id;
    document.getElementById('tr-vendor').value=r.vendor_id;
    document.getElementById('tr-vehicle').value=r.vehicle_no||'';
    document.getElementById('tr-arrived').value = r.arrived_at ? String(r.arrived_at).replace(' ','T').slice(0,16) : '';
    document.getElementById('tr-left').value = r.left_at ? String(r.left_at).replace(' ','T').slice(0,16) : '';
    document.getElementById('tr-challan').value=r.challan_no||'';
    document.getElementById('tr-narration').value=r.narration||'';
    document.getElementById('tr-title').textContent=(editable?'Edit ':'View ')+r.tr_number;
    lineState = (r.lines||[]).map(function(ln){
      return { item_id:+ln.item_id, unit_code:ln.unit_code||'Nos', qty:+ln.qty, rate:+ln.rate, _hint:'' };
    });
    if (!lineState.length) lineState=[{ item_id:0, unit_code:'Nos', qty:'', rate:0, _hint:'' }];
    renderLines();
    var attHtml='';
    (r.attachments||[]).forEach(function(a){
      attHtml += '<div><a href="'+esc(a.url)+'" target="_blank" rel="noopener">'+esc(a.original_name||a.file_name)+'</a></div>';
    });
    document.getElementById('tr-existing-att').innerHTML = attHtml;
    open();
  }

  document.querySelectorAll('[data-edit]').forEach(function(b){ b.addEventListener('click', function(){ loadRow(b.getAttribute('data-edit'), false); }); });
  document.querySelectorAll('[data-view]').forEach(function(b){ b.addEventListener('click', function(){ loadRow(b.getAttribute('data-view'), true); }); });

  async function submit(doPost){
    if (readOnly || !canWrite) return;
    document.getElementById('tr-do-post').value = doPost ? '1' : '0';
    syncJson();
    var fd = new FormData(form);
    var fileInput = drawer.querySelector('[data-attach-input]');
    var hasFile = !!(fileInput && fileInput.files && fileInput.files[0]);
    var res = hasFile
      ? await apiUpload(SAVE_URL, fd, {
          onProgress: function(pct, loaded, total){
            var ab = drawer.querySelector('[data-attach]');
            if (ab && window.AttachBox) AttachBox.bindUploadProgress(ab, pct, loaded, total);
          }
        })
      : await apiPost(SAVE_URL, fd);
    var ab = drawer.querySelector('[data-attach]');
    if (ab && window.AttachBox) AttachBox.setProgress(ab, { hide:true });
    toast(res.message||'', !!res.ok);
    if (res.ok) location.reload();
  }
  form.addEventListener('submit', function(e){ e.preventDefault(); submit(false); });
  document.getElementById('tr-post')?.addEventListener('click', function(){ submit(true); });
})();
</script>
<?= $this->endSection() ?>
