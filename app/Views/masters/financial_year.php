<?= $this->extend('layouts/portal') ?>
<?= $this->section('actions') ?>
<a class="btn btn-lite" href="<?= site_url('transactionMaster') ?>"><i class="bi bi-hash"></i> Transaction Master</a>
<?php if (! empty($canWrite)): ?>
<button type="button" class="btn btn-lite" id="fy-next"><i class="bi bi-arrow-right-circle"></i> Next FY</button>
<button type="button" class="btn btn-gold" id="fy-add"><i class="bi bi-plus-lg"></i> Add year</button>
<?php endif; ?>
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<?php if (! empty($active)): ?>
<div class="kpi-grid" style="margin-bottom:1rem">
  <div class="kpi"><div class="kpi__label">Active FY</div><div class="kpi__value"><?= esc($active['name']) ?></div></div>
  <div class="kpi"><div class="kpi__label">From</div><div class="kpi__value" style="font-size:1.1rem"><?= esc($active['start_date']) ?></div></div>
  <div class="kpi"><div class="kpi__label">To</div><div class="kpi__value" style="font-size:1.1rem"><?= esc($active['end_date']) ?></div></div>
</div>
<?php endif; ?>

<div class="page-panel">
  <div class="page-panel__body">
    <div class="table-wrap">
      <table class="data">
        <thead><tr><th>Year</th><th>Start</th><th>End</th><th>Status</th><?php if (! empty($canWrite)): ?><th class="th-actions">Action</th><?php endif; ?></tr></thead>
        <tbody>
        <?php if ($rows === []): ?>
          <tr><td colspan="5" class="muted cell-empty">No financial years yet.</td></tr>
        <?php endif; ?>
        <?php foreach ($rows as $r): ?>
          <tr>
            <td><strong><?= esc($r['name']) ?></strong></td>
            <td><?= esc($r['start_date']) ?></td>
            <td><?= esc($r['end_date']) ?></td>
            <td><?= ! empty($r['is_active']) ? '<span class="ui-kit-badge is-success">Active</span>' : '<span class="ui-kit-badge">—</span>' ?></td>
            <?php if (! empty($canWrite)): ?>
            <td class="td-actions">
              <?php if (empty($r['is_active'])): ?>
                <button type="button" class="btn btn-lite btn-sm" data-activate="<?= (int) $r['id'] ?>">Activate</button>
              <?php endif; ?>
              <button type="button" class="btn btn-lite btn-sm" data-edit='<?= esc(json_encode($r), 'attr') ?>'><i class="bi bi-pencil"></i></button>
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
<div class="master-drawer-backdrop" id="fy-drawer" data-form-panel="drawer" hidden>
  <div class="master-drawer" role="dialog" aria-modal="true">
    <header class="master-drawer__head">
      <div>
        <div class="ui-kit-eyebrow">Books calendar</div>
        <h3 style="margin:0" id="fy-title">Add financial year</h3>
      </div>
      <button type="button" class="btn btn-ghost" data-fy-close>&times;</button>
    </header>
    <form id="fy-form" class="master-drawer__form">
      <input type="hidden" name="id" id="fy-id" value="">
      <div class="master-drawer__body form-grid">
        <div class="field" style="grid-column:1/-1"><label>Name *</label><input name="name" id="fy-name" required maxlength="40" placeholder="2025-26"></div>
        <div class="field"><label>Start *</label><input type="date" name="start_date" id="fy-start" required></div>
        <div class="field"><label>End *</label><input type="date" name="end_date" id="fy-end" required></div>
        <div class="field" style="grid-column:1/-1">
          <label style="display:flex;gap:.5rem;align-items:center"><input type="checkbox" name="is_active" id="fy-active" value="1" checked style="width:auto;min-height:0"> Set as active FY</label>
        </div>
        <div class="field" style="grid-column:1/-1">
          <label style="display:flex;gap:.5rem;align-items:center"><input type="checkbox" name="auto_seed" id="fy-seed" value="1" checked style="width:auto;min-height:0"> Auto-seed Transaction Master</label>
        </div>
      </div>
      <footer class="master-drawer__foot">
        <button type="button" class="btn btn-lite" data-fy-close>Cancel</button>
        <button type="submit" class="btn btn-gold">Save</button>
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
  if (!canWrite) return;
  var drawer = document.getElementById('fy-drawer');
  var form = document.getElementById('fy-form');
  function open(){ drawer.hidden=false; drawer.classList.add('is-open'); document.body.classList.add('master-drawer-open'); requestAnimationFrame(function(){ drawer.classList.add('is-visible'); }); }
  function close(){ drawer.classList.remove('is-visible','is-open'); document.body.classList.remove('master-drawer-open'); setTimeout(function(){ drawer.hidden=true; },200); }
  document.querySelectorAll('[data-fy-close]').forEach(function(b){ b.addEventListener('click', close); });
  document.getElementById('fy-add')?.addEventListener('click', function(){
    form.reset(); document.getElementById('fy-id').value=''; document.getElementById('fy-title').textContent='Add financial year';
    document.getElementById('fy-active').checked=true; document.getElementById('fy-seed').checked=true; open();
  });
  document.querySelectorAll('[data-edit]').forEach(function(b){
    b.addEventListener('click', function(){
      var r = JSON.parse(b.getAttribute('data-edit'));
      document.getElementById('fy-id').value=r.id; document.getElementById('fy-name').value=r.name;
      document.getElementById('fy-start').value=r.start_date; document.getElementById('fy-end').value=r.end_date;
      document.getElementById('fy-active').checked=!!+r.is_active; document.getElementById('fy-seed').checked=false;
      document.getElementById('fy-title').textContent='Edit financial year'; open();
    });
  });
  document.querySelectorAll('[data-activate]').forEach(function(b){
    b.addEventListener('click', async function(){
      var res = await apiPost(<?= json_encode(site_url('financialYear/activate')) ?>, { id: b.getAttribute('data-activate') });
      toast(res.message||'', !!res.ok); if (res.ok) location.reload();
    });
  });
  document.getElementById('fy-next')?.addEventListener('click', async function(){
    if (!confirm('Create and activate the next Indian FY (Apr–Mar) and seed series?')) return;
    var res = await apiPost(<?= json_encode(site_url('financialYear/createNext')) ?>, {});
    toast(res.message||'', !!res.ok); if (res.ok) location.reload();
  });
  form.addEventListener('submit', async function(e){
    e.preventDefault();
    var fd = new FormData(form);
    if (!document.getElementById('fy-active').checked) fd.set('is_active','0');
    if (!document.getElementById('fy-seed').checked) fd.set('auto_seed','0');
    var res = await apiPost(<?= json_encode(site_url('financialYear/save')) ?>, fd);
    toast(res.message||'', !!res.ok); if (res.ok) location.reload();
  });
})();
</script>
<?= $this->endSection() ?>
