/*
 * Header + lines voucher screen (PO, GRN, returns, transfers, issues, sales).
 * Configuration comes from window.VOUCHER (see app/Views/inventory/voucher.php).
 */
(function () {
  'use strict';

  var V = window.VOUCHER;
  if (!V) { return; }

  var itemMap = {};
  V.items.forEach(function (i) { itemMap[i.id] = i; });

  var modal = document.getElementById('v-modal');
  var form = document.getElementById('v-form');
  var tbody = document.querySelector('#v-lines tbody');
  var warnBox = document.getElementById('v-warn');
  var attachWrap = document.getElementById('v-attach-wrap');
  var attachBox = attachWrap.querySelector('[data-attach]');
  var uploadOnly = document.getElementById('v-upload-only');
  var saveBtn = document.getElementById('v-save');
  var receiveBtn = document.getElementById('v-receive');
  var addLineBtn = document.getElementById('v-add-line');
  var foot = document.getElementById('v-foot');
  var stockCache = {};
  var state = { id: null, status: null, readonly: false, needReload: false };
  var hasCalc = V.lineColumns.some(function (c) { return c.type === 'calc'; });

  function num(v) { var n = parseFloat(v); return isNaN(n) ? 0 : n; }
  function trimNum(v) {
    if (v === null || v === undefined || v === '') { return ''; }
    var n = parseFloat(v);
    return isNaN(n) ? v : String(Math.round(n * 1000) / 1000);
  }

  // ---------------------------------------------------------------- line editor

  function itemOptions(selected) {
    var html = '<option value="">Select item…</option>';
    V.items.forEach(function (i) {
      if (!i.active && String(i.id) !== String(selected)) { return; }
      html += '<option value="' + i.id + '"' + (String(i.id) === String(selected) ? ' selected' : '') + '>' +
        esc(i.sku + ' — ' + i.name) + '</option>';
    });
    return html;
  }

  function unitOptions(itemId, selected) {
    var item = itemMap[itemId];
    var units = item ? item.units : [];
    if (selected && units.indexOf(selected) === -1) { units = units.concat([selected]); }
    var html = '';
    units.forEach(function (u) {
      html += '<option value="' + esc(u) + '"' + (u === selected ? ' selected' : '') + '>' + esc(u) + '</option>';
    });
    return html || '<option value="">—</option>';
  }

  function cell(tr, key) { return tr.querySelector('[data-key="' + key + '"]'); }

  function addLine(data) {
    data = data || {};
    var tr = document.createElement('tr');
    tr.dataset.lineId = data.id || '';
    var hidden = '';

    V.lineColumns.forEach(function (col) {
      var td;
      var val = data[col.key];
      if (col.type === 'hidden') {
        hidden += '<input type="hidden" data-key="' + col.key + '" value="' + esc(val == null ? '' : val) + '">';
        return;
      }
      td = document.createElement('td');
      if (col.type === 'item') {
        td.style.minWidth = '220px';
        td.innerHTML = '<select data-key="' + col.key + '">' + itemOptions(val) + '</select><div class="muted" data-stock style="font-size:.75rem"></div>';
      } else if (col.type === 'unit') {
        td.innerHTML = '<select data-key="' + col.key + '" style="min-width:80px">' + unitOptions(data.item_id, val) + '</select>';
      } else if (col.type === 'number') {
        td.innerHTML = '<input type="number" data-key="' + col.key + '" min="0" step="' + (col.step || 'any') + '" value="' + esc(trimNum(val)) + '" style="width:105px">';
      } else if (col.type === 'select') {
        var opts = col.options || {};
        var sel = '<select data-key="' + col.key + '">';
        Object.keys(opts).forEach(function (k) {
          sel += '<option value="' + esc(k) + '"' + (String(val) === String(k) ? ' selected' : '') + '>' + esc(opts[k]) + '</option>';
        });
        sel += '</select>';
        td.innerHTML = sel;
      } else if (col.type === 'calc') {
        td.innerHTML = '<span data-calc="' + col.key + '">0.00</span>';
      } else if (col.type === 'info') {
        td.innerHTML = '<span class="muted" data-info="' + col.key + '">' + esc(trimNum(val)) + '</span>';
      }
      tr.appendChild(td);
    });

    var last = document.createElement('td');
    last.style.whiteSpace = 'nowrap';
    last.innerHTML = hidden + '<button type="button" class="btn btn-ghost" data-rm title="Remove line"><i class="bi bi-trash"></i></button>';
    tr.appendChild(last);
    tbody.appendChild(tr);

    var itemSel = cell(tr, 'item_id');
    if (itemSel) {
      itemSel.addEventListener('change', function () { onItemChange(tr, true); });
    }
    var unitSel = cell(tr, 'unit_code');
    if (unitSel && data.item_id && !val_isSet(data.unit_code)) { onItemChange(tr, false); }
    tr.addEventListener('input', recalc);
    last.querySelector('[data-rm]').addEventListener('click', function () { tr.remove(); recalc(); });
    refreshStock(tr);
    recalc();
    applyReadonly();
    return tr;
  }

  function val_isSet(v) { return v !== undefined && v !== null && v !== ''; }

  function onItemChange(tr, userChange) {
    var itemSel = cell(tr, 'item_id');
    var unitSel = cell(tr, 'unit_code');
    var item = itemMap[itemSel.value];
    if (unitSel) {
      unitSel.innerHTML = unitOptions(itemSel.value, item ? item.default_unit : '');
    }
    if (item && V.taxKey && userChange) {
      var taxEl = cell(tr, V.taxKey);
      if (taxEl && (!taxEl.value || num(taxEl.value) === 0)) {
        taxEl.value = trimNum(item.gst_rate || 0);
      }
    }
    var po = cell(tr, 'po_item_id');
    if (po && userChange) { po.value = ''; }
    refreshStock(tr);
    recalc();
  }

  function findItemByScan(code) {
    code = String(code || '').trim().toLowerCase();
    if (!code) { return null; }
    for (var i = 0; i < V.items.length; i++) {
      var it = V.items[i];
      if (!it.active) { continue; }
      if (String(it.sku || '').toLowerCase() === code) { return it; }
      if (String(it.barcode || '').toLowerCase() === code) { return it; }
    }
    return null;
  }

  function scanAdd(code) {
    if (!V.scanLoad || state.readonly) { return; }
    var item = findItemByScan(code);
    if (!item) {
      toast('No item matched "' + code + '". Check SKU / barcode on Item Master.', false);
      return;
    }
    var data = { item_id: item.id, unit_code: item.default_unit };
    if (V.qtyKey) { data[V.qtyKey] = 1; }
    if (V.taxKey) { data[V.taxKey] = item.gst_rate || 0; }
    // If same item+unit already on a line, bump qty instead of duplicating.
    var bumped = false;
    tbody.querySelectorAll('tr').forEach(function (tr) {
      if (bumped) { return; }
      var idEl = cell(tr, 'item_id');
      var uEl = cell(tr, 'unit_code');
      if (idEl && String(idEl.value) === String(item.id) && (!uEl || uEl.value === item.default_unit)) {
        var qEl = V.qtyKey ? cell(tr, V.qtyKey) : null;
        if (qEl) {
          qEl.value = trimNum(num(qEl.value) + 1);
          bumped = true;
          recalc();
          refreshStock(tr);
        }
      }
    });
    if (!bumped) { addLine(data); }
    toast(item.sku + ' — ' + item.name + (bumped ? ' (+1)' : ' added'), true);
  }

  function recalc() {
    var total = 0;
    tbody.querySelectorAll('tr').forEach(function (tr) {
      V.lineColumns.forEach(function (col) {
        if (col.type !== 'calc') { return; }
        var c = col.calc;
        var qty = num((cell(tr, c.qty) || {}).value);
        var rate = num((cell(tr, c.rate) || {}).value);
        var tax = c.tax ? num((cell(tr, c.tax) || {}).value) : 0;
        var amount = qty * rate * (1 + tax / 100);
        tr.querySelector('[data-calc="' + col.key + '"]').textContent = amount.toFixed(2);
        total += amount;
      });
    });
    if (foot) {
      foot.hidden = !hasCalc;
      document.getElementById('v-total').textContent = '₹ ' + total.toFixed(2);
    }
  }

  function readLines() {
    var out = [];
    tbody.querySelectorAll('tr').forEach(function (tr) {
      var row = {};
      tr.querySelectorAll('[data-key]').forEach(function (el) { row[el.dataset.key] = el.value; });
      out.push(row);
    });
    return out;
  }

  // ---------------------------------------------------------------- stock hint

  function locationValue() {
    return V.onhandField && form.elements[V.onhandField] ? form.elements[V.onhandField].value : '';
  }

  async function refreshStock(tr) {
    if (!V.onhandField) { return; }
    var hint = tr.querySelector('[data-stock]');
    var itemSel = cell(tr, 'item_id');
    if (!hint || !itemSel) { return; }
    var loc = locationValue();
    if (!loc || !itemSel.value) { hint.textContent = ''; return; }
    var key = loc + '|' + itemSel.value;
    if (!stockCache[key]) {
      var res = await apiGet(V.base + '/onhand?location_id=' + encodeURIComponent(loc) + '&item_id=' + encodeURIComponent(itemSel.value));
      stockCache[key] = res.ok ? res.buckets : [];
    }
    var buckets = stockCache[key];
    hint.textContent = buckets.length
      ? 'On hand: ' + buckets.map(function (b) { return trimNum(b.qty) + ' ' + b.unit_code; }).join(' · ')
      : 'On hand: none at this location';
  }

  function refreshAllStock() {
    stockCache = {};
    tbody.querySelectorAll('tr').forEach(refreshStock);
  }

  // ---------------------------------------------------------------- form state (form-first; list in dialog)

  function applyReadonly() {
    var ro = state.readonly;
    form.querySelectorAll('.field input, .field select').forEach(function (el) { el.disabled = ro; });
    tbody.querySelectorAll('input, select').forEach(function (el) {
      if (el.hasAttribute('data-recv')) { return; }
      el.disabled = ro;
    });
    tbody.querySelectorAll('[data-rm]').forEach(function (b) { b.hidden = ro; });
    addLineBtn.hidden = ro;
    if (saveBtn) { saveBtn.hidden = ro || !V.canWrite; }
  }

  function showWarnings(list) {
    if (!list || !list.length) { warnBox.hidden = true; warnBox.innerHTML = ''; return; }
    warnBox.hidden = false;
    warnBox.innerHTML = '<strong>Heads-up (saved anyway):</strong><ul style="margin:.3rem 0 0 1.1rem">' +
      list.map(function (w) { return '<li>' + esc(w) + '</li>'; }).join('') + '</ul>';
  }

  function renderAttachments(list) {
    var box = document.getElementById('v-attachments');
    if (!list || !list.length) { box.innerHTML = ''; return; }
    box.innerHTML = '<div class="muted" style="margin-bottom:.3rem">Attached files</div>' + list.map(function (a) {
      var rm = V.canWrite ? ' <button type="button" class="btn btn-ghost" data-rm-att="' + a.id + '" title="Remove"><i class="bi bi-x"></i></button>' : '';
      var icon = a.is_image ? 'bi-image' : 'bi-file-earmark-pdf';
      return '<div style="display:flex;align-items:center;gap:.5rem;margin:.2rem 0"><i class="bi ' + icon + '"></i>' +
        '<a href="' + esc(a.url) + '" target="_blank" rel="noopener">' + esc(a.original_name || a.file_name) + '</a>' +
        '<span class="muted">' + Math.max(1, Math.round(a.size_bytes / 1024)) + ' KB</span>' + rm + '</div>';
    }).join('');
    box.querySelectorAll('[data-rm-att]').forEach(function (b) {
      b.addEventListener('click', async function () {
        if (!confirm('Remove this attachment?')) { return; }
        var res = await apiPost(V.base + '/removeAttachment', { id: state.id, attachment_id: b.dataset.rmAtt });
        toast(res.message || (res.ok ? 'Removed' : 'Failed'), !!res.ok);
        if (res.ok) { b.closest('div').remove(); }
      });
    });
  }

  function setStatusBadge(status) {
    var el = document.getElementById('v-status');
    if (!status) { el.innerHTML = ''; return; }
    var cls = String(status).toLowerCase().replace(/_/g, '');
    if (cls === 'intransit') { cls = 'transit'; }
    el.innerHTML = '<span class="badge badge-' + cls + '">' + esc(String(status).replace(/_/g, ' ')) + '</span>';
  }

  function resetForm() {
    form.reset();
    form.elements.id.value = '';
    tbody.innerHTML = '';
    showWarnings([]);
    renderAttachments([]);
    AttachBox.reset(attachBox);
    receiveBtn.hidden = true;
    uploadOnly.hidden = true;
    state = { id: null, status: null, readonly: false, needReload: false };
  }

  function openNew() {
    resetForm();
    V.headerNames.forEach(function (name) {
      var el = form.elements[name];
      if (el && el.dataset.default) { el.value = el.dataset.default; }
    });
    attachWrap.hidden = !V.canWrite;
    document.getElementById('v-title').textContent = 'New ' + V.singular.toLowerCase();
    setStatusBadge(null);
    addLine();
    applyReadonly();
    window.scrollTo({ top: 0, behavior: 'smooth' });
  }

  async function openDoc(id, opts) {
    opts = opts || {};
    var res = await apiGet(V.base + '/get/' + id);
    if (!res.ok) { toast(res.message || 'Could not load document', false); return; }
    resetForm();
    var h = res.header;
    state.id = h.id;
    state.status = h.status || null;
    form.elements.id.value = h.id;
    V.headerNames.forEach(function (name) {
      var el = form.elements[name];
      if (el) { el.value = h[name] == null ? '' : h[name]; }
    });
    (res.lines || []).forEach(addLine);

    state.readonly = !V.canWrite || V.editable.indexOf(state.status) === -1;
    var title = V.singular + ' ' + (h.po_number || h.grn_number || h.return_no || h.transfer_no || h.issue_no || h.sale_no || h.journal_no || '');
    document.getElementById('v-title').textContent = title.trim() || V.singular;
    setStatusBadge(state.status);
    renderAttachments(res.attachments);

    attachWrap.hidden = !V.canWrite || state.status === 'CANCELLED';
    uploadOnly.hidden = !(state.readonly && !attachWrap.hidden);

    if (V.receive && state.status === 'IN_TRANSIT' && V.canWrite) {
      tbody.querySelectorAll('tr').forEach(function (tr) {
        var line = (res.lines || []).filter(function (l) { return String(l.id) === tr.dataset.lineId; })[0];
        if (!line) { return; }
        var sentQty = line.qty_sent != null ? line.qty_sent
          : (line.qty_issued != null ? line.qty_issued
            : (line.qty_returned != null ? line.qty_returned : line.qty));
        var td = tr.lastElementChild;
        td.insertAdjacentHTML('afterbegin',
          '<small class="muted">Receive</small> <input type="number" data-recv="' + line.id + '" min="0" step="0.001" max="' + trimNum(sentQty) + '" value="' + trimNum(sentQty) + '" style="width:95px"> ');
      });
      receiveBtn.hidden = false;
    }
    applyReadonly();
    if (!opts.keepList) { closeList(); }
    window.scrollTo({ top: 0, behavior: 'smooth' });
  }

  // ---------------------------------------------------------------- AJAX list (date range)

  var listDialog = document.getElementById('v-list-dialog');
  var listBody = document.getElementById('v-list-body');
  var listCount = document.getElementById('v-list-count');

  function openList() {
    if (listDialog && listDialog.showModal) { listDialog.showModal(); }
    else if (listDialog) { listDialog.setAttribute('open', 'open'); }
    loadList();
  }
  function closeList() {
    if (!listDialog) { return; }
    if (listDialog.close) { listDialog.close(); }
    else { listDialog.removeAttribute('open'); }
  }

  function fmtCell(row, col) {
    var v = row[col.key];
    if ((col.type || 'text') === 'money') {
      return '₹ ' + Number(v || 0).toFixed(2);
    }
    if (col.type === 'badge') {
      var cls = String(v || '').toLowerCase().replace(/_/g, '');
      if (cls === 'intransit') { cls = 'transit'; }
      return '<span class="badge badge-' + esc(cls) + '">' + esc(String(v || '').replace(/_/g, ' ')) + '</span>';
    }
    return esc(v == null ? '' : v);
  }

  function actionButtons(row) {
    var html = '<button type="button" class="btn btn-ghost" data-open="' + row.id + '" title="Open"><i class="bi bi-eye"></i></button> ';
    var acts = (V.actions && V.actions[row.status]) || [];
    acts.forEach(function (a) {
      if (!V.canWrite || V.aclLevel < (a.level || 2)) { return; }
      html += '<button type="button" class="btn ' + esc(a.class || 'btn-ghost') + '" data-act="' + esc(a.url) + '" data-id="' + row.id +
        '" data-params="' + encodeURIComponent(JSON.stringify(a.params || {})) + '" data-confirm="' + esc(a.confirm || '') + '" title="' + esc(a.label) + '">' +
        '<i class="bi ' + esc(a.icon || 'bi-lightning') + '"></i> ' + esc(a.label) + '</button> ';
    });
    if (V.canApprove && (row.status === 'DRAFT' || row.status === 'CANCELLED')) {
      html += '<button type="button" class="btn btn-ghost" data-del="' + row.id + '" title="Delete"><i class="bi bi-trash"></i></button>';
    }
    return html;
  }

  function attachCell(row) {
    var n = Number(row.attach_count || 0);
    if (n > 0) { return '<span class="badge badge-approved">' + n + '</span>'; }
    if (V.warnNoAttachment) { return '<span class="badge badge-submitted" title="No challan attached">none</span>'; }
    return '<span class="muted">–</span>';
  }

  function renderList(rows) {
    rows = rows || [];
    listCount.textContent = rows.length + ' document(s)';
    var cols = V.listColumns || [];
    if (!rows.length) {
      listBody.innerHTML = '<tr><td colspan="' + (cols.length + 2) + '" class="muted">No documents in this range.</td></tr>';
      return;
    }
    listBody.innerHTML = rows.map(function (row) {
      var cells = cols.map(function (c) { return '<td>' + fmtCell(row, c) + '</td>'; }).join('');
      return '<tr>' + cells + '<td>' + attachCell(row) + '</td><td style="white-space:nowrap">' + actionButtons(row) + '</td></tr>';
    }).join('');
  }

  async function loadList() {
    var params = new URLSearchParams();
    var fromEl = document.getElementById('v-f-from');
    var toEl = document.getElementById('v-f-to');
    var qEl = document.getElementById('v-f-q');
    var stEl = document.getElementById('v-f-status');
    var projEl = document.getElementById('v-f-project');
    var vendEl = document.getElementById('v-f-vendor');
    var locEl = document.getElementById('v-f-location');
    if (fromEl && fromEl.value) { params.set('from', fromEl.value); }
    if (toEl && toEl.value) { params.set('to', toEl.value); }
    if (qEl && qEl.value) { params.set('q', qEl.value); }
    if (stEl && stEl.value) { params.set('status', stEl.value); }
    if (projEl && projEl.value) { params.set('project_id', projEl.value); }
    if (vendEl && vendEl.value) { params.set('vendor_id', vendEl.value); }
    if (locEl && locEl.value) { params.set('location_id', locEl.value); }
    listBody.innerHTML = '<tr><td colspan="' + ((V.listColumns || []).length + 2) + '" class="muted">Loading…</td></tr>';
    var res = await apiGet(V.base + '/list?' + params.toString());
    if (!res.ok) {
      listBody.innerHTML = '<tr><td colspan="' + ((V.listColumns || []).length + 2) + '" class="muted">' + esc(res.message || 'Could not load list.') + '</td></tr>';
      return;
    }
    renderList(res.rows || []);
  }

  // ---------------------------------------------------------------- events

  var newBtn = document.getElementById('v-new');
  if (newBtn) { newBtn.addEventListener('click', openNew); }
  var clearBtn = document.getElementById('v-clear');
  if (clearBtn) { clearBtn.addEventListener('click', openNew); }
  addLineBtn.addEventListener('click', function () { addLine(); });

  var listOpen = document.getElementById('v-list-open');
  if (listOpen) { listOpen.addEventListener('click', openList); }
  ['v-list-close', 'v-list-close-2'].forEach(function (id) {
    var el = document.getElementById(id);
    if (el) { el.addEventListener('click', closeList); }
  });
  var getBtn = document.getElementById('v-f-get');
  if (getBtn) { getBtn.addEventListener('click', loadList); }
  ['v-f-from', 'v-f-to', 'v-f-status', 'v-f-project', 'v-f-vendor', 'v-f-location'].forEach(function (id) {
    var el = document.getElementById(id);
    if (el) { el.addEventListener('change', loadList); }
  });
  var qFilter = document.getElementById('v-f-q');
  if (qFilter) {
    qFilter.addEventListener('keydown', function (e) {
      if (e.key === 'Enter') { e.preventDefault(); loadList(); }
    });
  }

  var scanInput = document.getElementById('v-scan');
  var scanGo = document.getElementById('v-scan-go');
  var scanBar = document.getElementById('v-scan-bar');
  function runScan() {
    if (!scanInput) { return; }
    var code = scanInput.value;
    scanInput.value = '';
    scanAdd(code);
    scanInput.focus();
  }
  if (scanInput) {
    scanInput.addEventListener('keydown', function (e) {
      if (e.key === 'Enter') { e.preventDefault(); runScan(); }
    });
  }
  if (scanGo) { scanGo.addEventListener('click', runScan); }
  function syncScanBar() {
    if (scanBar) { scanBar.hidden = !V.scanLoad || !!state.readonly; }
  }
  var _applyReadonly = applyReadonly;
  applyReadonly = function () { _applyReadonly(); syncScanBar(); };
  syncScanBar();

  listBody.addEventListener('click', async function (e) {
    var open = e.target.closest('[data-open]');
    var act = e.target.closest('[data-act]');
    var del = e.target.closest('[data-del]');
    if (open) {
      await openDoc(open.getAttribute('data-open'));
      return;
    }
    if (act) {
      if (act.dataset.confirm && !confirm(act.dataset.confirm)) { return; }
      var rawParams = act.getAttribute('data-params') || '';
      var parsed = {};
      try { parsed = JSON.parse(rawParams ? decodeURIComponent(rawParams) : '{}'); } catch (err) { parsed = {}; }
      var payload = Object.assign({ id: act.dataset.id }, parsed);
      act.disabled = true;
      var res = await apiPost(V.base + '/' + act.dataset.act, payload);
      act.disabled = false;
      toast(res.message || (res.ok ? 'Done' : 'Failed'), !!res.ok);
      if (res.ok) {
        await loadList();
        if (String(state.id) === String(act.dataset.id)) { await openDoc(state.id, { keepList: true }); }
      }
      return;
    }
    if (del) {
      if (!confirm('Delete this ' + V.singular.toLowerCase() + '? This cannot be undone.')) { return; }
      var delRes = await apiPost(V.base + '/delete', { id: del.dataset.del });
      toast(delRes.message || (delRes.ok ? 'Deleted' : 'Failed'), !!delRes.ok);
      if (delRes.ok) {
        if (String(state.id) === String(del.dataset.del)) { openNew(); }
        await loadList();
      }
    }
  });

  if (V.onhandField && form.elements[V.onhandField]) {
    form.elements[V.onhandField].addEventListener('change', refreshAllStock);
  }

  if (V.linked && form.elements[V.linked.field]) {
    form.elements[V.linked.field].addEventListener('change', async function () {
      if (state.readonly || !this.value) { return; }
      var res = await apiGet(V.base + '/' + V.linked.url + '/' + encodeURIComponent(this.value));
      if (!res.ok) { toast(res.message || 'Could not load linked document', false); return; }
      var head = res[V.linked.headerKey] || {};
      Object.keys(V.linked.headerMap).forEach(function (field) {
        var el = form.elements[field];
        var v = head[V.linked.headerMap[field]];
        if (el && v != null) { el.value = v; }
      });
      tbody.innerHTML = '';
      (res.lines || []).forEach(function (l) {
        var data = Object.assign({}, l);
        Object.keys(V.linked.lineMap).forEach(function (col) { data[col] = l[V.linked.lineMap[col]]; });
        addLine(data);
      });
      if (!(res.lines || []).length) { addLine(); }
      refreshAllStock();
    });
  }

  form.addEventListener('submit', async function (e) {
    e.preventDefault();
    if (state.readonly) { return; }
    var fd = new FormData(form);
    fd.set('lines', JSON.stringify(readLines()));
    saveBtn.disabled = true;
    var hasFile = window.AttachBox && AttachBox.formHasFile(fd);
    var res = hasFile
      ? await apiUpload(V.base + '/save', fd, {
          onProgress: function (pct, loaded, total) {
            AttachBox.bindUploadProgress(attachBox, pct, loaded, total);
          }
        })
      : await apiPost(V.base + '/save', fd);
    saveBtn.disabled = false;
    if (hasFile && window.AttachBox) AttachBox.setProgress(attachBox, { hide: true });
    toast(res.message || (res.ok ? 'Saved' : 'Failed'), !!res.ok);
    if (!res.ok) { return; }
    if (res.warnings && res.warnings.length) {
      state.id = res.id;
      form.elements.id.value = res.id;
      showWarnings(res.warnings);
    }
    if (res.id) { await openDoc(res.id); }
    if (listDialog && listDialog.open) { loadList(); }
  });

  uploadOnly.addEventListener('click', async function () {
    var input = attachBox.querySelector('[data-attach-input]');
    if (!input.files.length) { toast('Choose a file or take a photo first.', false); return; }
    var fd = new FormData();
    fd.append('id', state.id);
    fd.append('attachment', input.files[0]);
    uploadOnly.disabled = true;
    var res = await apiUpload(V.base + '/attach', fd, {
      onProgress: function (pct, loaded, total) {
        AttachBox.bindUploadProgress(attachBox, pct, loaded, total);
      }
    });
    uploadOnly.disabled = false;
    AttachBox.setProgress(attachBox, { hide: true });
    toast(res.message || (res.ok ? 'Attached' : 'Failed'), !!res.ok);
    if (res.ok) { AttachBox.reset(attachBox); openDoc(state.id); }
  });

  receiveBtn.addEventListener('click', async function () {
    var fd = new FormData();
    fd.append('id', state.id);
    tbody.querySelectorAll('[data-recv]').forEach(function (inp) { fd.append('received[' + inp.dataset.recv + ']', inp.value); });
    receiveBtn.disabled = true;
    var res = await apiPost(V.base + '/receive', fd);
    receiveBtn.disabled = false;
    toast(res.message || (res.ok ? 'Received' : 'Failed'), !!res.ok);
    if (res.ok) {
      await openDoc(state.id);
      if (listDialog && listDialog.open) { loadList(); }
    }
  });

  // Start with a blank voucher form (CSO / TMS form-first).
  openNew();
})();
