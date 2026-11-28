<?= $this->extend('layouts/portal') ?>

<?= $this->section('actions') ?>
<?php if (! empty($canWrite)): ?>
<button type="button" class="btn btn-gold" id="btn-wage-create"><i class="bi bi-plus-lg"></i> Create from muster</button>
<?php endif; ?>
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<form method="get" class="toolbar" action="<?= esc($base) ?>">
    <div class="field" style="min-width:240px">
        <select name="project_id" onchange="this.form.submit()" aria-label="Project">
            <option value="">Project: All</option>
            <?php foreach ($projects as $id => $label): ?>
                <option value="<?= (int) $id ?>" <?= (int) $projectId === (int) $id ? 'selected' : '' ?>><?= esc($label) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
</form>

<div class="card-panel">
    <div class="toolbar"><strong><?= count($rows) ?> wage payment(s)</strong></div>
    <div class="table-wrap">
        <table class="data list-cardable">
            <thead>
            <tr><th>Pay no.</th><th>Date</th><th>Project</th><th>Period</th><th>Amount</th><th>Status</th><th></th></tr>
            </thead>
            <tbody>
            <?php if ($rows === []): ?>
                <tr><td colspan="7" class="muted">No wage payments yet. Create one from muster for a date range.</td></tr>
            <?php endif; ?>
            <?php foreach ($rows as $r): ?>
                <tr>
                    <td><?= esc($r['pay_no']) ?></td>
                    <td><?= esc($r['pay_date']) ?></td>
                    <td><?= esc($r['project_name'] ?? '') ?></td>
                    <td><?= esc($r['period_from'] . ' → ' . $r['period_to']) ?></td>
                    <td>₹ <?= number_format((float) $r['total_amount'], 2) ?></td>
                    <td><span class="badge badge-<?= esc(strtolower($r['status']), 'attr') ?>"><?= esc($r['status']) ?></span></td>
                    <td class="row-actions td-nowrap">
                        <?php if (($r['status'] ?? '') === 'DRAFT' && ! empty($canWrite)): ?>
                            <button type="button" class="btn btn-primary" data-confirm="<?= (int) $r['id'] ?>"><i class="bi bi-cash-coin"></i> Post pay</button>
                        <?php endif; ?>
                        <a class="btn btn-ghost" href="<?= esc($r['print_url']) ?>" target="_blank" rel="noopener" title="Print voucher"><i class="bi bi-printer"></i></a>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?= $this->include('labor/partials/trial_footer', ['trial' => $trial ?? []]) ?>
</div>

<?php if (! empty($canWrite)): ?>
<div class="master-drawer-backdrop" id="wage-modal" data-form-panel="drawer" hidden>
    <div class="master-drawer" role="dialog" aria-modal="true">
        <header class="master-drawer__head">
            <div>
                <div class="ui-kit-eyebrow">Wage pay</div>
                <h3 style="margin:0">Create from muster</h3>
            </div>
            <button type="button" class="btn btn-ghost" data-close aria-label="Close">&times;</button>
        </header>
        <form id="wage-form" class="master-drawer__form">
            <div class="master-drawer__body form-grid">
                <div class="field" style="grid-column:1/-1"><label>Project *</label>
                    <select name="project_id" required>
                        <option value="">Select…</option>
                        <?php foreach ($projects as $id => $label): ?>
                            <option value="<?= (int) $id ?>" <?= (int) $projectId === (int) $id ? 'selected' : '' ?>><?= esc($label) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="field"><label>From *</label><input type="date" name="period_from" required value="<?= date('Y-m-01') ?>"></div>
                <div class="field"><label>To *</label><input type="date" name="period_to" required value="<?= date('Y-m-d') ?>"></div>
            </div>
            <footer class="master-drawer__foot">
                <button type="button" class="btn btn-lite" data-close>Cancel</button>
                <button type="submit" class="btn btn-gold">Create draft</button>
            </footer>
        </form>
    </div>
</div>

<div class="master-drawer-backdrop" id="pay-modal" data-form-panel="drawer" hidden>
    <div class="master-drawer" role="dialog" aria-modal="true">
        <header class="master-drawer__head">
            <div>
                <div class="ui-kit-eyebrow">Post payment</div>
                <h3 style="margin:0">Confirm wage pay</h3>
            </div>
            <button type="button" class="btn btn-ghost" data-close-pay aria-label="Close">&times;</button>
        </header>
        <form id="pay-form" class="master-drawer__form">
            <input type="hidden" name="id" id="pay-id">
            <div class="master-drawer__body form-grid">
                <div class="field" style="grid-column:1/-1"><label>Cash / bank ledger *</label>
                    <select name="cash_ledger_id" required>
                        <?php foreach ($cashLedgers as $id => $label): ?>
                            <option value="<?= (int) $id ?>" <?= (int) $defaultCash === (int) $id ? 'selected' : '' ?>><?= esc($label) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            <footer class="master-drawer__foot">
                <button type="button" class="btn btn-lite" data-close-pay>Cancel</button>
                <button type="submit" class="btn btn-gold">Post to accounts</button>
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
  function openPanel(id){
    var panel = document.getElementById(id); if (!panel) return;
    panel.hidden = false; panel.classList.add('is-open');
    document.body.classList.add('master-drawer-open');
    requestAnimationFrame(function(){ panel.classList.add('is-visible'); });
  }
  function closePanel(id){
    var panel = document.getElementById(id); if (!panel) return;
    panel.classList.remove('is-visible','is-open');
    document.body.classList.remove('master-drawer-open');
    setTimeout(function(){ panel.hidden = true; }, 200);
  }
  var add = document.getElementById('btn-wage-create');
  if (add) add.addEventListener('click', function(){ openPanel('wage-modal'); });
  document.querySelectorAll('[data-close]').forEach(function(b){ b.addEventListener('click', function(){ closePanel('wage-modal'); }); });
  document.querySelectorAll('[data-close-pay]').forEach(function(b){ b.addEventListener('click', function(){ closePanel('pay-modal'); }); });
  var form = document.getElementById('wage-form');
  if (form) form.addEventListener('submit', async function(e){
    e.preventDefault();
    var res = await apiPost(BASE + '/createFromMuster', new FormData(form));
    toast(res.message || (res.ok ? 'Created' : 'Failed'), !!res.ok);
    if (res.ok) setTimeout(function(){ location.reload(); }, 500);
  });
  document.querySelectorAll('[data-confirm]').forEach(function(b){
    b.addEventListener('click', function(){
      document.getElementById('pay-id').value = b.dataset.confirm;
      openPanel('pay-modal');
    });
  });
  var payForm = document.getElementById('pay-form');
  if (payForm) payForm.addEventListener('submit', async function(e){
    e.preventDefault();
    var res = await apiPost(BASE + '/confirm', new FormData(payForm));
    toast(res.message || (res.ok ? 'Posted' : 'Failed'), !!res.ok);
    if (res.ok) setTimeout(function(){ location.reload(); }, 500);
  });
})();
</script>
<?= $this->endSection() ?>
