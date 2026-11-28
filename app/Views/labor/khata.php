<?= $this->extend('layouts/portal') ?>

<?= $this->section('actions') ?>
<?php if (! empty($canWrite)): ?>
<button type="button" class="btn btn-gold" id="btn-khata-add"><i class="bi bi-plus-lg"></i> Day log</button>
<?php endif; ?>
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<?php
$n = static fn ($v) => rtrim(rtrim(number_format((float) $v, 3, '.', ''), '0'), '.') ?: '0';
$filters = $filters ?? [];
?>
<form method="get" class="toolbar" action="<?= esc($base) ?>" id="khata-filter">
    <div class="field" style="min-width:200px">
        <select name="project_id" aria-label="Project">
            <option value="">Project: All</option>
            <?php foreach ($projects as $id => $label): ?>
                <option value="<?= (int) $id ?>" <?= (int) ($filters['project_id'] ?? 0) === (int) $id ? 'selected' : '' ?>><?= esc($label) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="field" style="min-width:180px">
        <select name="contractor_id" aria-label="Contractor">
            <option value="">Contractor: All</option>
            <?php foreach ($contractors as $id => $label): ?>
                <option value="<?= (int) $id ?>" <?= (int) ($filters['contractor_id'] ?? 0) === (int) $id ? 'selected' : '' ?>><?= esc($label) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="field" style="min-width:220px">
        <select name="work_order_id" aria-label="Work order">
            <option value="">WO: All</option>
            <?php foreach ($orders as $o): ?>
                <option value="<?= (int) $o['id'] ?>" <?= (int) ($filters['work_order_id'] ?? 0) === (int) $o['id'] ? 'selected' : '' ?>><?= esc($o['wo_number'] . ' — ' . $o['contractor_name']) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="field" style="min-width:240px">
        <input type="hidden" name="from" id="khata-from" value="<?= esc($filters['from'] ?? '') ?>">
        <input type="hidden" name="to" id="khata-to" value="<?= esc($filters['to'] ?? '') ?>">
        <input type="text" class="dr-range-input" data-date-range data-from="#khata-from" data-to="#khata-to" placeholder="Date range" aria-label="Date range" readonly>
    </div>
    <button type="submit" class="btn btn-primary">Filter</button>
    <a class="btn btn-ghost" href="<?= esc($base) ?>">Clear</a>
</form>

<div class="card-panel">
    <div class="toolbar"><strong><?= count($rows) ?> khata line(s)</strong></div>
    <div class="table-wrap">
        <table class="data list-cardable">
            <thead>
            <tr>
                <th>Date</th><th>Contractor</th><th>WO</th><th>Work</th>
                <th>Qty</th><th>Unit</th><th>Rate</th><th>Amount</th><th>Status</th><th>Period</th><th>Remarks</th><th>Photo</th>
                <th></th>
            </tr>
            </thead>
            <tbody>
            <?php if ($rows === []): ?>
                <tr><td colspan="13" class="muted">No khata logs yet. Add a day log against a unit-rate work order.</td></tr>
            <?php endif; ?>
            <?php
            $packs = [];
            foreach ($rows as $r) {
                $pk = (string) ($r['period_key'] ?? '');
                $cid = (int) ($r['contractor_id'] ?? 0);
                if ($pk !== '' && ($r['approval_status'] ?? '') === 'SUBMITTED') {
                    $packs[$pk . ':' . $cid] = ['period_key' => $pk, 'contractor_id' => $cid];
                }
            }
            ?>
            <?php foreach ($rows as $r): ?>
                <tr>
                    <td><?= esc($r['log_date']) ?></td>
                    <td><?= esc($r['contractor_name']) ?></td>
                    <td><?= esc($r['wo_number']) ?></td>
                    <td><?php if (! empty($r['no_work'])): ?><em class="muted">No work</em><?php else: ?><?= esc($r['work_desc'] ?: mb_strimwidth((string) ($r['work_description'] ?? ''), 0, 48, '…')) ?><?php endif; ?></td>
                    <td><?= $n($r['qty_completed']) ?></td>
                    <td><?= esc($r['unit_code'] ?: ($r['wo_unit'] ?? '')) ?></td>
                    <td>₹ <?= number_format((float) $r['rate'], 2) ?></td>
                    <td>₹ <?= number_format((float) $r['amount'], 2) ?></td>
                    <td><span class="badge badge-<?= esc(strtolower((string) ($r['approval_status'] ?? '')), 'attr') ?>"><?= esc($r['approval_status'] ?? '') ?></span></td>
                    <td><?= esc($r['period_key'] ?? '') ?></td>
                    <td><?= esc($r['remarks'] ?? '') ?></td>
                    <td><?php if (! empty($r['photo_url'])): ?><a href="<?= esc($r['photo_url']) ?>" target="_blank" rel="noopener"><i class="bi bi-image"></i></a><?php endif; ?></td>
                    <td class="row-actions td-nowrap">
                        <?php if (! empty($canDelete)): ?>
                            <button type="button" class="btn btn-ghost" data-del="<?= (int) $r['id'] ?>"><i class="bi bi-trash"></i></button>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?= $this->include('labor/partials/trial_footer', ['trial' => $trial ?? []]) ?>
    <?php if (! empty($canApprove) && $packs !== []): ?>
    <div class="toolbar" style="margin-top:.75rem;flex-wrap:wrap;gap:.5rem">
        <strong class="muted">Pending packs</strong>
        <?php foreach ($packs as $pack): ?>
            <button type="button" class="btn btn-primary" data-pack-approve="<?= esc($pack['period_key'], 'attr') ?>" data-cid="<?= (int) $pack['contractor_id'] ?>">Approve <?= esc($pack['period_key']) ?></button>
            <button type="button" class="btn btn-lite" data-pack-reject="<?= esc($pack['period_key'], 'attr') ?>" data-cid="<?= (int) $pack['contractor_id'] ?>">Reject</button>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>
</div>

<?php if (! empty($canWrite)): ?>
<div class="master-drawer-backdrop" id="khata-modal" data-form-panel="drawer" hidden>
    <div class="master-drawer master-drawer--lg" role="dialog" aria-modal="true">
        <header class="master-drawer__head">
            <div>
                <div class="ui-kit-eyebrow">Measurement khata</div>
                <h3 style="margin:0">Day log (qty × rate)</h3>
            </div>
            <button type="button" class="btn btn-ghost" data-close aria-label="Close">&times;</button>
        </header>
        <form id="khata-form" class="master-drawer__form" autocomplete="off">
            <div class="master-drawer__body">
                <div class="form-grid">
                    <div class="field" style="grid-column:1/-1"><label>Work order *</label>
                        <select name="work_order_id" id="khata-wo" required>
                            <option value="">Select…</option>
                            <?php foreach ($orders as $o): ?>
                                <option value="<?= (int) $o['id'] ?>"
                                    data-unit="<?= esc($o['unit'] ?: 'Sq Ft', 'attr') ?>"
                                    data-rate="<?= esc((string) $o['rate'], 'attr') ?>">
                                    <?= esc($o['wo_number'] . ' — ' . $o['contractor_name'] . ' (' . $o['project_name'] . ')') ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="field"><label>Date *</label><input type="date" name="log_date" value="<?= date('Y-m-d') ?>" required></div>
                    <div class="field"><label>Qty completed *</label><input type="number" name="qty_completed" id="khata-qty" step="0.001" min="0" required></div>
                    <div class="field"><label>Unit</label><input type="text" name="unit_code" id="khata-unit" value="Sq Ft" maxlength="20"></div>
                    <div class="field"><label>Rate (₹)</label><input type="number" name="rate" id="khata-rate" step="0.01" min="0"></div>
                    <div class="field"><label>Amount</label><input type="text" id="khata-amt" readonly class="muted" value="₹ 0.00"></div>
                    <div class="field" style="grid-column:1/-1"><label>Work description</label><input type="text" name="work_desc" maxlength="255"></div>
                    <div class="field" style="grid-column:1/-1"><label>Remarks</label><textarea name="remarks" rows="2"></textarea></div>
                </div>
                <div style="margin-top:.8rem"><?= $this->include('partials/attach_box', ['label' => 'Site photo (optional)', 'field' => 'photo']) ?></div>
            </div>
            <footer class="master-drawer__foot">
                <button type="button" class="btn btn-lite" data-close>Cancel</button>
                <button type="submit" class="btn btn-gold" id="khata-save">Save log</button>
            </footer>
        </form>
    </div>
</div>
<?php endif; ?>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script src="<?= base_url('assets/js/attach.js') ?>?v=3"></script>
<script>
(function(){
  var BASE = <?= json_encode($base) ?>;
  var form = document.getElementById('khata-form');
  var panel = document.getElementById('khata-modal');
  var box = document.querySelector('#khata-modal [data-attach]');
  function openDrawer(){
    if (!panel) return;
    panel.hidden = false; panel.classList.add('is-open');
    document.body.classList.add('master-drawer-open');
    requestAnimationFrame(function(){ panel.classList.add('is-visible'); });
  }
  function closeDrawer(){
    if (!panel) return;
    panel.classList.remove('is-visible','is-open');
    document.body.classList.remove('master-drawer-open');
    setTimeout(function(){ panel.hidden = true; }, 200);
  }
  function syncAmt(){
    var q = parseFloat(document.getElementById('khata-qty').value)||0;
    var r = parseFloat(document.getElementById('khata-rate').value)||0;
    document.getElementById('khata-amt').value = '₹ ' + (q*r).toFixed(2);
  }
  var wo = document.getElementById('khata-wo');
  if (wo) wo.addEventListener('change', function(){
    var o = wo.options[wo.selectedIndex];
    if (!o) return;
    document.getElementById('khata-unit').value = o.dataset.unit || 'Sq Ft';
    document.getElementById('khata-rate').value = o.dataset.rate || '0';
    syncAmt();
  });
  ['khata-qty','khata-rate'].forEach(function(id){
    var el = document.getElementById(id); if (el) el.addEventListener('input', syncAmt);
  });
  var addBtn = document.getElementById('btn-khata-add');
  if (addBtn) addBtn.addEventListener('click', function(){
    if (form) form.reset(); if (box) AttachBox.reset(box);
    document.getElementById('khata-unit').value = 'Sq Ft';
    syncAmt(); openDrawer();
  });
  document.querySelectorAll('#khata-modal [data-close]').forEach(function(b){ b.addEventListener('click', closeDrawer); });
  if (panel) {
    panel.addEventListener('click', function(e){ if (e.target === panel) closeDrawer(); });
    document.addEventListener('keydown', function(e){ if (e.key === 'Escape' && panel.classList.contains('is-open')) closeDrawer(); });
  }
  if (form) form.addEventListener('submit', async function(e){
    e.preventDefault();
    var btn = document.getElementById('khata-save'); btn.disabled = true;
    var fd = new FormData(form);
    var hasFile = window.AttachBox && AttachBox.formHasFile(fd);
    var res = hasFile
      ? await apiUpload(BASE + '/save', fd, {
          onProgress: function (pct, loaded, total) {
            if (box) AttachBox.bindUploadProgress(box, pct, loaded, total);
          }
        })
      : await apiPost(BASE + '/save', fd);
    btn.disabled = false;
    if (hasFile && box && window.AttachBox) AttachBox.setProgress(box, { hide: true });
    toast(res.message || (res.ok ? 'Saved' : 'Failed'), !!res.ok);
    if (res.ok) setTimeout(function(){ location.reload(); }, 600);
  });
  document.querySelectorAll('[data-del]').forEach(function(b){
    b.addEventListener('click', async function(){
      if (!confirm('Delete this khata line?')) return;
      var res = await apiPost(BASE + '/delete', { id: b.dataset.del });
      toast(res.message || (res.ok ? 'Deleted' : 'Failed'), !!res.ok);
      if (res.ok) setTimeout(function(){ location.reload(); }, 450);
    });
  });
  async function packStatus(key, cid, status){
    var reason = status === 'REJECTED' ? (prompt('Reject reason?') || '') : '';
    if (status === 'REJECTED' && reason === null) return;
    var res = await apiPost(BASE + '/setPackStatus', { period_key: key, contractor_id: cid, status: status, reason: reason });
    toast(res.message || (res.ok ? 'Done' : 'Failed'), !!res.ok);
    if (res.ok) setTimeout(function(){ location.reload(); }, 450);
  }
  document.querySelectorAll('[data-pack-approve]').forEach(function(b){
    b.addEventListener('click', function(){ packStatus(b.dataset.packApprove, b.dataset.cid, 'APPROVED'); });
  });
  document.querySelectorAll('[data-pack-reject]').forEach(function(b){
    b.addEventListener('click', function(){ packStatus(b.dataset.packReject, b.dataset.cid, 'REJECTED'); });
  });
})();
</script>
<?= $this->endSection() ?>
