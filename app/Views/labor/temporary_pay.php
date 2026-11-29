<?= $this->extend('layouts/portal') ?>

<?= $this->section('actions') ?>
<?php if (! empty($canWrite)): ?>
<button type="button" class="btn btn-gold" id="tl-add"><i class="bi bi-plus-lg"></i> New temporary pay</button>
<?php endif; ?>
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<form method="get" class="toolbar" action="<?= esc($base) ?>" style="gap:.5rem;flex-wrap:wrap">
    <div class="field" style="min-width:220px">
        <select name="project_id" onchange="this.form.submit()" aria-label="Project">
            <option value="">Project: All</option>
            <?php foreach ($projects as $id => $label): ?>
                <option value="<?= (int) $id ?>" <?= (int) $projectId === (int) $id ? 'selected' : '' ?>><?= esc($label) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <input type="text" class="dr-range-input" data-date-range data-from="#tl-from" data-to="#tl-to"
           data-start="<?= esc($from) ?>" data-end="<?= esc($to) ?>"
           value="<?= esc(date('d-m-Y', strtotime($from)) . ' — ' . date('d-m-Y', strtotime($to))) ?>"
           readonly aria-label="Date range" title="Date range" placeholder="dd-mm-yyyy — dd-mm-yyyy">
    <input type="hidden" name="from" id="tl-from" value="<?= esc($from) ?>">
    <input type="hidden" name="to" id="tl-to" value="<?= esc($to) ?>">
    <button type="submit" class="btn-gold"><i class="bi bi-search"></i> Filter</button>
</form>

<div class="card-panel">
    <div class="toolbar"><strong><?= count($rows) ?> temporary pay(s)</strong></div>
    <div class="table-wrap">
        <table class="data list-cardable">
            <thead>
            <tr><th>Pay no.</th><th>Date</th><th>Person</th><th>Project</th><th>Amount</th><th>Note</th><th>Status</th><?php if (! empty($canWrite)): ?><th></th><?php endif; ?></tr>
            </thead>
            <tbody>
            <?php if ($rows === []): ?>
                <tr><td colspan="<?= ! empty($canWrite) ? 8 : 7 ?>" class="muted cell-empty">No temporary pays yet. Use New temporary pay for casual workers not on the labourers list.</td></tr>
            <?php endif; ?>
            <?php foreach ($rows as $r): ?>
                <tr>
                    <td><strong><?= esc($r['pay_no']) ?></strong></td>
                    <td><?= esc($r['pay_date']) ?></td>
                    <td><?= esc($r['person_name']) ?></td>
                    <td><?= esc($r['project_name'] ?? '—') ?></td>
                    <td>₹ <?= number_format((float) $r['amount'], 2) ?></td>
                    <td><?= esc($r['work_note'] ?? '') ?></td>
                    <td><span class="ui-kit-badge"><?= esc($r['status']) ?></span></td>
                    <?php if (! empty($canWrite)): ?>
                    <td>
                        <?php if (($r['status'] ?? '') === 'POSTED'): ?>
                            <button type="button" class="btn btn-ghost btn-sm" data-cancel="<?= (int) $r['id'] ?>">Cancel</button>
                        <?php endif; ?>
                    </td>
                    <?php endif; ?>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?= $this->include('labor/partials/trial_footer', ['trial' => $trial ?? []]) ?>
</div>

<?php if (! empty($canWrite)): ?>
<div class="master-drawer-backdrop" id="tl-drawer" data-form-panel="drawer" hidden>
    <div class="master-drawer" role="dialog" aria-modal="true">
        <header class="master-drawer__head">
            <div>
                <div class="ui-kit-eyebrow">Casual / temporary</div>
                <h3 style="margin:0">Temporary labour pay</h3>
            </div>
            <button type="button" class="btn btn-ghost" data-tl-close aria-label="Close">&times;</button>
        </header>
        <form id="tl-form" class="master-drawer__form">
            <div class="master-drawer__body form-grid">
                <div class="field"><label>Date *</label><input type="date" name="pay_date" required value="<?= date('Y-m-d') ?>"></div>
                <div class="field"><label>Project</label>
                    <select name="project_id">
                        <option value="">— Optional —</option>
                        <?php foreach ($projects as $id => $label): ?>
                            <option value="<?= (int) $id ?>" <?= (int) $projectId === (int) $id ? 'selected' : '' ?>><?= esc($label) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <p class="muted" style="margin:.35rem 0 0;font-size:.8rem">Leave blank and this pay will not appear on Project Expense.</p>
                </div>
                <div class="field" style="grid-column:1/-1"><label>Person name *</label>
                    <input type="text" name="person_name" required maxlength="120" placeholder="Name not on labourers list">
                </div>
                <div class="field"><label>Amount *</label><input type="number" name="amount" min="0.01" step="0.01" required></div>
                <div class="field"><label>Cash / bank *</label>
                    <select name="cash_ledger_id" required>
                        <option value="">Select…</option>
                        <?php foreach ($cashLedgers as $id => $label): ?>
                            <option value="<?= (int) $id ?>" <?= (int) $defaultCash === (int) $id ? 'selected' : '' ?>><?= esc($label) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="field" style="grid-column:1/-1"><label>Work note</label>
                    <input type="text" name="work_note" maxlength="500" placeholder="e.g. site dig / loading">
                </div>
            </div>
            <footer class="master-drawer__foot">
                <button type="button" class="btn btn-lite" data-tl-close>Cancel</button>
                <button type="submit" class="btn btn-gold"><i class="bi bi-cash-coin"></i> Save &amp; post</button>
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
  var base = <?= json_encode($base) ?>;
  if (!canWrite) return;

  var drawer = document.getElementById('tl-drawer');
  var form = document.getElementById('tl-form');
  function open(){ drawer.hidden=false; drawer.classList.add('is-open'); document.body.classList.add('master-drawer-open'); requestAnimationFrame(function(){ drawer.classList.add('is-visible'); }); }
  function close(){ drawer.classList.remove('is-visible','is-open'); document.body.classList.remove('master-drawer-open'); setTimeout(function(){ drawer.hidden=true; },200); }
  document.querySelectorAll('[data-tl-close]').forEach(function(b){ b.addEventListener('click', close); });
  document.getElementById('tl-add')?.addEventListener('click', function(){ form.reset(); form.elements.pay_date.value = new Date().toISOString().slice(0,10); open(); });

  form.addEventListener('submit', async function(e){
    e.preventDefault();
    var res = await apiPost(base + '/save', new FormData(form));
    toast(res.message || '', !!res.ok);
    if (res.ok) location.reload();
  });

  document.querySelectorAll('[data-cancel]').forEach(function(b){
    b.addEventListener('click', async function(){
      if (!confirm('Cancel this temporary labour pay? Money posting will be reversed.')) return;
      var fd = new FormData();
      fd.set('id', b.getAttribute('data-cancel'));
      var res = await apiPost(base + '/cancel', fd);
      toast(res.message || '', !!res.ok);
      if (res.ok) location.reload();
    });
  });
})();
</script>
<?= $this->endSection() ?>
