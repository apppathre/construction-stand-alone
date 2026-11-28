<?= $this->extend('layouts/portal') ?>

<?= $this->section('actions') ?>
<?php if (! empty($canWrite)): ?>
<button type="button" class="btn btn-gold" id="btn-muster-save"><i class="bi bi-check2"></i> Save muster</button>
<?php endif; ?>
<?php if (! empty($canApprove)): ?>
<button type="button" class="btn btn-primary" id="btn-muster-approve"><i class="bi bi-check2-all"></i> Approve day</button>
<button type="button" class="btn btn-lite" id="btn-muster-reject">Reject day</button>
<?php endif; ?>
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<form method="get" class="toolbar" action="<?= esc($base) ?>">
    <div class="field" style="min-width:240px">
        <select name="project_id" onchange="this.form.submit()" aria-label="Project" required>
            <option value="">Select project…</option>
            <?php foreach ($projects as $id => $label): ?>
                <option value="<?= (int) $id ?>" <?= (int) $projectId === (int) $id ? 'selected' : '' ?>><?= esc($label) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="field">
        <input type="date" name="date" value="<?= esc($date) ?>" onchange="this.form.submit()" aria-label="Date">
    </div>
</form>

<div class="card-panel">
    <div class="toolbar"><strong>Muster — <?= esc($date) ?></strong>
        <span class="muted" style="margin-left:.5rem">Tick present / half-day. Day rate shown per worker.</span>
    </div>
    <div class="table-wrap">
        <table class="data list-cardable" id="muster-table">
            <thead>
            <tr><th>Labourer</th><th>Basis</th><th>Day rate</th><th>Present</th><th>OT hrs</th><th>Work note</th><th>Amount</th><th>Status</th><th></th></tr>
            </thead>
            <tbody>
            <?php if ($rows === []): ?>
                <tr><td colspan="9" class="muted">No active labourers for this project. Add them under Labourers.</td></tr>
            <?php endif; ?>
            <?php foreach ($rows as $r): ?>
                <tr data-lid="<?= (int) $r['labourer_id'] ?>" data-rate="<?= esc((string) $r['day_rate'], 'attr') ?>">
                    <td><?= esc($r['name']) ?></td>
                    <td><?php if (($r['pay_basis'] ?? 'wage') === 'salary'): ?><span class="badge">Salary</span><?php else: ?>Wage<?php endif; ?></td>
                    <td>₹ <?= number_format((float) $r['day_rate'], 2) ?></td>
                    <td>
                        <select class="m-present" <?= ! empty($r['paid']) ? 'disabled' : '' ?>>
                            <option value="N" <?= ($r['present'] ?? 'N') === 'N' ? 'selected' : '' ?>>Absent</option>
                            <option value="Y" <?= ($r['present'] ?? '') === 'Y' ? 'selected' : '' ?>>Present</option>
                            <option value="HALF" <?= ($r['present'] ?? '') === 'HALF' ? 'selected' : '' ?>>Half</option>
                        </select>
                    </td>
                    <td><input type="number" class="m-ot" step="0.25" min="0" value="<?= esc((string) $r['ot_hours']) ?>" style="width:5rem" <?= ! empty($r['paid']) ? 'disabled' : '' ?>></td>
                    <td><input type="text" class="m-note" value="<?= esc($r['work_note'] ?? '') ?>" maxlength="255" <?= ! empty($r['paid']) ? 'disabled' : '' ?>></td>
                    <td class="m-amt">₹ <?= number_format((float) $r['amount'], 2) ?></td>
                    <td><span class="badge badge-<?= esc(strtolower((string) ($r['approval_status'] ?? '')), 'attr') ?>"><?= esc($r['approval_status'] ?? '') ?></span></td>
                    <td><?php if (! empty($r['paid'])): ?><span class="badge badge-paid">Paid</span><?php endif; ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?= $this->include('labor/partials/trial_footer', ['trial' => $trial ?? []]) ?>
</div>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script>
(function(){
  var BASE = <?= json_encode($base) ?>;
  var PROJECT = <?= (int) $projectId ?>;
  var DATE = <?= json_encode($date) ?>;
  var canWrite = <?= ! empty($canWrite) ? 'true' : 'false' ?>;

  function recalc(tr){
    var rate = parseFloat(tr.dataset.rate)||0;
    var p = tr.querySelector('.m-present').value;
    var days = p === 'Y' ? 1 : (p === 'HALF' ? 0.5 : 0);
    tr.querySelector('.m-amt').textContent = '₹ ' + (days * rate).toFixed(2);
  }
  document.querySelectorAll('#muster-table tbody tr[data-lid]').forEach(function(tr){
    var sel = tr.querySelector('.m-present');
    if (sel) sel.addEventListener('change', function(){ recalc(tr); });
  });

  async function setMusterStatus(status){
    var reason = status === 'REJECTED' ? (prompt('Reject reason?') || '') : '';
    var res = await apiPost(BASE + '/setStatus', { project_id: PROJECT, attend_date: DATE, status: status, reason: reason });
    toast(res.message || (res.ok ? 'Done' : 'Failed'), !!res.ok);
    if (res.ok) setTimeout(function(){ location.reload(); }, 450);
  }
  var ap = document.getElementById('btn-muster-approve');
  var rj = document.getElementById('btn-muster-reject');
  if (ap) ap.addEventListener('click', function(){ setMusterStatus('APPROVED'); });
  if (rj) rj.addEventListener('click', function(){ setMusterStatus('REJECTED'); });

  var btn = document.getElementById('btn-muster-save');
  if (btn && canWrite) btn.addEventListener('click', async function(){
    if (!PROJECT) { toast('Select a project', false); return; }
    var rows = [];
    document.querySelectorAll('#muster-table tbody tr[data-lid]').forEach(function(tr){
      if (tr.querySelector('.m-present').disabled) return;
      rows.push({
        labourer_id: parseInt(tr.dataset.lid, 10),
        present: tr.querySelector('.m-present').value,
        ot_hours: parseFloat(tr.querySelector('.m-ot').value)||0,
        work_note: tr.querySelector('.m-note').value,
        day_rate: parseFloat(tr.dataset.rate)||0
      });
    });
    btn.disabled = true;
    var res = await apiPost(BASE + '/save', {
      project_id: PROJECT,
      attend_date: DATE,
      rows: JSON.stringify(rows)
    });
    btn.disabled = false;
    toast(res.message || (res.ok ? 'Saved' : 'Failed'), !!res.ok);
    if (res.ok) setTimeout(function(){ location.reload(); }, 500);
  });
})();
</script>
<?= $this->endSection() ?>
