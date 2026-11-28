<?= $this->extend('layouts/portal') ?>
<?= $this->section('actions') ?>
<a class="btn btn-lite" href="<?= site_url('financialYear') ?>"><i class="bi bi-calendar3"></i> Financial Year</a>
<?php if (! empty($canWrite)): ?>
<button type="button" class="btn btn-gold" id="tm-seed"><i class="bi bi-magic"></i> Seed missing</button>
<?php endif; ?>
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<div class="page-panel">
  <div class="page-panel__body">
    <div class="toolbar-row">
      <form method="get" class="toolbar-row" style="flex:1;margin:0">
        <select name="fy_id" class="ui-kit-input ui-kit-input--md" onchange="this.form.submit()" aria-label="Financial year">
          <?php foreach ($years as $y): ?>
            <option value="<?= (int) $y['id'] ?>" <?= (int) $fyId === (int) $y['id'] ? 'selected' : '' ?>><?= esc($y['name']) ?><?= ! empty($y['is_active']) ? ' (active)' : '' ?></option>
          <?php endforeach; ?>
        </select>
      </form>
      <?php if (! empty($ready['missing'])): ?>
        <span class="ui-kit-badge is-warning"><?= count($ready['missing']) ?> series missing</span>
      <?php else: ?>
        <span class="ui-kit-badge is-success">All types seeded</span>
      <?php endif; ?>
      <span class="muted"><?= count($rows) ?> series · template <?= esc($template) ?></span>
    </div>
    <div class="table-wrap">
      <table class="data">
        <thead><tr><th>Type</th><th>Prefix</th><th>Pad</th><th>Starter</th><th>Template</th><th>Status</th><?php if (! empty($canWrite)): ?><th class="th-actions">Edit</th><?php endif; ?></tr></thead>
        <tbody>
        <?php if ($rows === []): ?>
          <tr><td colspan="7" class="muted cell-empty">No series for this FY. Click Seed missing.</td></tr>
        <?php endif; ?>
        <?php foreach ($rows as $r): ?>
          <tr>
            <td><strong><?= esc($r['type_code']) ?></strong><div class="muted"><?= esc($r['type_label'] ?? $r['title'] ?? '') ?></div></td>
            <td><?= esc($r['prefix']) ?></td>
            <td><?= (int) $r['pad_width'] ?></td>
            <td><?= (int) $r['num_starter'] ?></td>
            <td><code style="font-size:.78rem"><?= esc($r['format_tpl']) ?></code></td>
            <td><?= ! empty($r['is_active']) ? '<span class="ui-kit-badge is-success">Active</span>' : '<span class="ui-kit-badge">Off</span>' ?></td>
            <?php if (! empty($canWrite)): ?>
            <td><button type="button" class="btn btn-lite btn-sm" data-edit='<?= esc(json_encode($r), 'attr') ?>'><i class="bi bi-pencil"></i></button></td>
            <?php endif; ?>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<?php if (! empty($canWrite)): ?>
<div class="master-drawer-backdrop" id="tm-drawer" data-form-panel="drawer" hidden>
  <div class="master-drawer" role="dialog" aria-modal="true">
    <header class="master-drawer__head">
      <div><div class="ui-kit-eyebrow">Number series</div><h3 style="margin:0" id="tm-title">Edit series</h3></div>
      <button type="button" class="btn btn-ghost" data-tm-close>&times;</button>
    </header>
    <form id="tm-form" class="master-drawer__form">
      <input type="hidden" name="id" id="tm-id">
      <div class="master-drawer__body form-grid">
        <div class="field"><label>Prefix</label><input name="prefix" id="tm-prefix" maxlength="20"></div>
        <div class="field"><label>Pad width</label><input type="number" name="pad_width" id="tm-pad" min="1" max="8" value="4"></div>
        <div class="field"><label>Starter</label><input type="number" name="num_starter" id="tm-starter" min="1" value="1"></div>
        <div class="field" style="grid-column:1/-1"><label>Template</label><input name="format_tpl" id="tm-tpl" maxlength="120" placeholder="{PREFIX}{NUM}/{FYLABEL}"></div>
        <div class="field" style="grid-column:1/-1">
          <label style="display:flex;gap:.5rem;align-items:center"><input type="checkbox" name="is_active" id="tm-active" value="1" checked style="width:auto;min-height:0"> Active</label>
        </div>
        <p class="muted" style="grid-column:1/-1;margin:0">Tokens: {PREFIX} {NUM} {FYLABEL} {YYYY} {YY} {SUFFIX}</p>
      </div>
      <footer class="master-drawer__foot">
        <button type="button" class="btn btn-lite" data-tm-close>Cancel</button>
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
  var fyId = <?= (int) $fyId ?>;
  document.getElementById('tm-seed')?.addEventListener('click', async function(){
    var res = await apiPost(<?= json_encode(site_url('transactionMaster/seedMissing')) ?>, { fy_id: fyId });
    toast(res.message||'', !!res.ok); if (res.ok) location.reload();
  });
  if (!canWrite) return;
  var drawer = document.getElementById('tm-drawer');
  var form = document.getElementById('tm-form');
  function open(){ drawer.hidden=false; drawer.classList.add('is-open'); document.body.classList.add('master-drawer-open'); requestAnimationFrame(function(){ drawer.classList.add('is-visible'); }); }
  function close(){ drawer.classList.remove('is-visible','is-open'); document.body.classList.remove('master-drawer-open'); setTimeout(function(){ drawer.hidden=true; },200); }
  document.querySelectorAll('[data-tm-close]').forEach(function(b){ b.addEventListener('click', close); });
  document.querySelectorAll('[data-edit]').forEach(function(b){
    b.addEventListener('click', function(){
      var r = JSON.parse(b.getAttribute('data-edit'));
      document.getElementById('tm-id').value=r.id;
      document.getElementById('tm-prefix').value=r.prefix||'';
      document.getElementById('tm-pad').value=r.pad_width||4;
      document.getElementById('tm-starter').value=r.num_starter||1;
      document.getElementById('tm-tpl').value=r.format_tpl||'';
      document.getElementById('tm-active').checked=!!+r.is_active;
      document.getElementById('tm-title').textContent='Edit '+r.type_code; open();
    });
  });
  form.addEventListener('submit', async function(e){
    e.preventDefault();
    var fd = new FormData(form);
    if (!document.getElementById('tm-active').checked) fd.set('is_active','0');
    var res = await apiPost(<?= json_encode(site_url('transactionMaster/save')) ?>, fd);
    toast(res.message||'', !!res.ok); if (res.ok) location.reload();
  });
})();
</script>
<?= $this->endSection() ?>
