<?= $this->extend('layouts/portal') ?>

<?= $this->section('actions') ?>
<a class="btn btn-lite <?= ($tab ?? '') === 'entry' ? 'btn-gold' : '' ?>" href="<?= site_url('contractorPortal/entry') ?>">Period entry</a>
<a class="btn btn-lite <?= ($tab ?? '') === 'summary' ? 'btn-gold' : '' ?>" href="<?= site_url('contractorPortal/summary') ?>">Summary</a>
<a class="btn btn-lite <?= ($tab ?? '') === 'payments' ? 'btn-gold' : '' ?>" href="<?= site_url('contractorPortal/payments') ?>">Payments</a>
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<?php if (! empty($error)): ?>
<div class="alert alert-warn"><?= esc($error) ?></div>
<?php else: ?>

<?php if (($tab ?? '') === 'entry'): ?>
<form method="get" class="toolbar" action="<?= site_url('contractorPortal/entry') ?>">
    <div class="field" style="min-width:220px">
        <select name="project_id" onchange="this.form.submit()" aria-label="Project">
            <?php foreach ($projects as $id => $label): ?>
                <option value="<?= (int) $id ?>" <?= (int) $projectId === (int) $id ? 'selected' : '' ?>><?= esc($label) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="field">
        <input type="date" name="start" value="<?= esc($start) ?>" onchange="this.form.submit()" aria-label="Period start">
    </div>
    <span class="muted">Cadence: <strong><?= esc(str_replace('_', ' ', $cadence)) ?></strong>
        · <?= esc($period['from']) ?> → <?= esc($period['to']) ?>
        · key <?= esc($period['period_key']) ?></span>
</form>

<?php if ($projectId <= 0 || $orders === []): ?>
<div class="card-panel muted">No work orders for this contractor/project.</div>
<?php else: ?>
<div class="card-panel" id="period-pack" data-dates="<?= esc(implode(',', $period['dates']), 'attr') ?>">
    <div class="toolbar"><strong>Day grid</strong>
        <span class="muted" style="margin-left:.5rem">Enter qty × rate or mark No work for each day, then Save draft or Submit.</span>
    </div>
    <?php foreach ($period['dates'] as $d):
        $rows = $existing[$d] ?? [];
        $isNo = false;
        foreach ($rows as $r) {
            if (! empty($r['no_work'])) {
                $isNo = true;
            }
        }
        ?>
        <div class="period-day" data-date="<?= esc($d, 'attr') ?>" style="border:1px solid var(--border,#e5e7eb);border-radius:10px;padding:.75rem 1rem;margin-bottom:.75rem">
            <div class="toolbar" style="margin-bottom:.5rem">
                <strong><?= esc($d) ?></strong>
                <label style="margin-left:1rem"><input type="checkbox" class="no-work" <?= $isNo ? 'checked' : '' ?>> No work</label>
                <button type="button" class="btn btn-ghost add-line" style="margin-left:auto">+ Line</button>
            </div>
            <div class="day-lines">
                <?php if (! $isNo): foreach ($rows as $r): if (! empty($r['no_work'])) continue; ?>
                    <div class="form-grid line-row" style="margin-bottom:.4rem">
                        <div class="field"><select class="ln-wo">
                            <?php foreach ($orders as $o): ?>
                                <option value="<?= (int) $o['id'] ?>" <?= (int) $r['work_order_id'] === (int) $o['id'] ? 'selected' : '' ?>
                                    data-rate="<?= esc((string) $o['rate'], 'attr') ?>" data-unit="<?= esc($o['unit'] ?: 'Sq Ft', 'attr') ?>">
                                    <?= esc($o['wo_number']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select></div>
                        <div class="field"><input type="number" class="ln-qty" step="0.001" min="0" value="<?= esc((string) $r['qty_completed']) ?>" placeholder="Qty"></div>
                        <div class="field"><input type="number" class="ln-rate" step="0.01" min="0" value="<?= esc((string) $r['rate']) ?>" placeholder="Rate"></div>
                        <div class="field"><input type="text" class="ln-desc" value="<?= esc($r['work_desc'] ?? '') ?>" placeholder="Work note"></div>
                    </div>
                <?php endforeach; endif; ?>
            </div>
        </div>
    <?php endforeach; ?>
    <div class="labor-trial" id="period-sum" style="display:flex;gap:1.25rem;flex-wrap:wrap;padding:.5rem 0">
        <div><span class="muted">Σ Qty</span> <strong id="sum-qty">0</strong></div>
        <div><span class="muted">Σ Amount</span> <strong id="sum-amt">₹ 0.00</strong></div>
    </div>
    <?php if (! empty($canWrite)): ?>
    <div class="toolbar">
        <button type="button" class="btn btn-lite" id="btn-draft">Save draft</button>
        <button type="button" class="btn btn-gold" id="btn-submit">Submit for approval</button>
    </div>
    <?php endif; ?>
</div>
<script>
(function(){
  var BASE = <?= json_encode(site_url('contractorPortal')) ?>;
  var PROJECT = <?= (int) $projectId ?>;
  var START = <?= json_encode($start) ?>;
  var ORDERS = <?= json_encode(array_map(static fn ($o) => [
      'id' => (int) $o['id'], 'wo' => $o['wo_number'], 'rate' => (float) $o['rate'], 'unit' => $o['unit'] ?: 'Sq Ft',
  ], $orders), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;

  function woOptions(selected){
    return ORDERS.map(function(o){
      return '<option value="'+o.id+'" data-rate="'+o.rate+'" data-unit="'+o.unit+'"'+(String(selected)===String(o.id)?' selected':'')+'>'+o.wo+'</option>';
    }).join('');
  }
  function addLine(container, data){
    data = data || {};
    var div = document.createElement('div');
    div.className = 'form-grid line-row';
    div.style.marginBottom = '.4rem';
    div.innerHTML = '<div class="field"><select class="ln-wo">'+woOptions(data.work_order_id||'')+'</select></div>'+
      '<div class="field"><input type="number" class="ln-qty" step="0.001" min="0" value="'+(data.qty||'')+'" placeholder="Qty"></div>'+
      '<div class="field"><input type="number" class="ln-rate" step="0.01" min="0" value="'+(data.rate||'')+'" placeholder="Rate"></div>'+
      '<div class="field"><input type="text" class="ln-desc" value="'+(data.desc||'')+'" placeholder="Work note"></div>';
    container.appendChild(div);
    var sel = div.querySelector('.ln-wo');
    sel.addEventListener('change', function(){
      var o = sel.options[sel.selectedIndex];
      div.querySelector('.ln-rate').value = o.dataset.rate || '';
    });
    if (!data.rate && sel.options[sel.selectedIndex]) {
      div.querySelector('.ln-rate').value = sel.options[sel.selectedIndex].dataset.rate || '';
    }
    div.querySelector('.ln-qty').addEventListener('input', sum);
    div.querySelector('.ln-rate').addEventListener('input', sum);
    sum();
  }
  function sum(){
    var q=0,a=0;
    document.querySelectorAll('.period-day').forEach(function(day){
      if (day.querySelector('.no-work').checked) return;
      day.querySelectorAll('.line-row').forEach(function(row){
        var qq = parseFloat(row.querySelector('.ln-qty').value)||0;
        var rr = parseFloat(row.querySelector('.ln-rate').value)||0;
        q += qq; a += qq*rr;
      });
    });
    document.getElementById('sum-qty').textContent = q.toFixed(3);
    document.getElementById('sum-amt').textContent = '₹ ' + a.toFixed(2);
  }
  document.querySelectorAll('.period-day').forEach(function(day){
    day.querySelector('.add-line').addEventListener('click', function(){
      if (day.querySelector('.no-work').checked) return;
      addLine(day.querySelector('.day-lines'));
    });
    day.querySelector('.no-work').addEventListener('change', function(){
      var on = day.querySelector('.no-work').checked;
      day.querySelector('.day-lines').style.display = on ? 'none' : '';
      day.querySelector('.add-line').disabled = on;
      sum();
    });
    if (day.querySelector('.no-work').checked) {
      day.querySelector('.day-lines').style.display = 'none';
      day.querySelector('.add-line').disabled = true;
    }
    if (!day.querySelector('.no-work').checked && !day.querySelector('.line-row')) {
      addLine(day.querySelector('.day-lines'));
    }
  });
  document.querySelectorAll('.ln-qty,.ln-rate').forEach(function(el){ el.addEventListener('input', sum); });
  sum();

  async function save(submit){
    var days = [];
    document.querySelectorAll('.period-day').forEach(function(day){
      var d = day.dataset.date;
      if (day.querySelector('.no-work').checked) {
        days.push({ date: d, no_work: true, lines: [] });
        return;
      }
      var lines = [];
      day.querySelectorAll('.line-row').forEach(function(row){
        var qty = parseFloat(row.querySelector('.ln-qty').value)||0;
        if (qty <= 0) return;
        var sel = row.querySelector('.ln-wo');
        lines.push({
          work_order_id: parseInt(sel.value,10),
          qty_completed: qty,
          rate: parseFloat(row.querySelector('.ln-rate').value)||0,
          unit_code: sel.options[sel.selectedIndex].dataset.unit || 'Sq Ft',
          work_desc: row.querySelector('.ln-desc').value
        });
      });
      days.push({ date: d, no_work: false, lines: lines });
    });
    var res = await apiPost(BASE + '/savePeriod', {
      project_id: PROJECT,
      start_date: START,
      submit: submit ? 1 : 0,
      days: JSON.stringify(days)
    });
    toast(res.message || (res.ok ? 'Saved' : 'Failed'), !!res.ok);
    if (res.ok) setTimeout(function(){ location.reload(); }, 500);
  }
  var d = document.getElementById('btn-draft');
  var s = document.getElementById('btn-submit');
  if (d) d.addEventListener('click', function(){ save(false); });
  if (s) s.addEventListener('click', function(){ save(true); });
})();
</script>
<?php endif; ?>

<?php elseif (($tab ?? '') === 'summary'): ?>
<form method="get" class="toolbar" action="<?= site_url('contractorPortal/summary') ?>">
    <input type="hidden" name="from" id="cp-from" value="<?= esc($from) ?>">
    <input type="hidden" name="to" id="cp-to" value="<?= esc($to) ?>">
    <input type="text" class="dr-range-input" data-date-range data-from="#cp-from" data-to="#cp-to" placeholder="Date range" readonly>
    <button type="submit" class="btn btn-primary">Filter</button>
</form>
<div class="card-panel">
    <?= $this->include('labor/partials/trial_footer', ['trial' => [
        'amount' => $trial['amount'] ?? 0,
        'paid' => $trial['paid'] ?? 0,
        'balance' => $trial['balance'] ?? 0,
    ]]) ?>
    <p class="muted">Approved <?= number_format((float) ($trial['approved'] ?? 0), 2) ?> · Billed <?= number_format((float) ($trial['billed'] ?? 0), 2) ?></p>
    <div class="table-wrap">
        <table class="data list-cardable">
            <thead><tr><th>Date</th><th>Status</th><th>Work</th><th>Qty</th><th>Amount</th><th>Period</th></tr></thead>
            <tbody>
            <?php foreach ($rows as $r): ?>
                <tr>
                    <td><?= esc($r['log_date']) ?></td>
                    <td><span class="badge badge-<?= esc(strtolower($r['approval_status'] ?? ''), 'attr') ?>"><?= esc($r['approval_status'] ?? '') ?></span>
                        <?php if (! empty($r['no_work'])): ?> <span class="muted">No work</span><?php endif; ?></td>
                    <td><?= esc($r['work_desc'] ?: ($r['wo_number'] ?? '')) ?></td>
                    <td><?= esc((string) $r['qty_completed']) ?></td>
                    <td>₹ <?= number_format((float) $r['amount'], 2) ?></td>
                    <td><?= esc($r['period_key'] ?? '') ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<?php elseif (($tab ?? '') === 'payments'): ?>
<div class="card-panel">
    <div class="table-wrap">
        <table class="data list-cardable">
            <thead><tr><th>Bill</th><th>Date</th><th>Project</th><th>Gross</th><th>Paid</th><th>Status</th><th></th></tr></thead>
            <tbody>
            <?php if (empty($bills)): ?><tr><td colspan="7" class="muted">No bills yet.</td></tr><?php endif; ?>
            <?php foreach ($bills as $b): ?>
                <tr>
                    <td><?= esc($b['bill_no']) ?></td>
                    <td><?= esc($b['bill_date']) ?></td>
                    <td><?= esc($b['project_name'] ?? '') ?></td>
                    <td>₹ <?= number_format((float) $b['gross_amount'], 2) ?></td>
                    <td>₹ <?= number_format((float) $b['paid_amount'], 2) ?></td>
                    <td><span class="badge badge-<?= esc(strtolower($b['status']), 'attr') ?>"><?= esc($b['status']) ?></span></td>
                    <td class="row-actions"><a class="btn btn-ghost" href="<?= esc($b['print_url']) ?>" target="_blank"><i class="bi bi-printer"></i></a></td>
                </tr>
                <?php foreach ($b['entries'] as $e): ?>
                    <tr class="muted"><td colspan="2"></td><td colspan="5">Payment <?= esc($e['pay_date']) ?> · ₹ <?= number_format((float) $e['amount'], 2) ?> · <?= esc($e['narration'] ?? '') ?></td></tr>
                <?php endforeach; ?>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php endif; ?>

<?php endif; ?>
<?= $this->endSection() ?>
