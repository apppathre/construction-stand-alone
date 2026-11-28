<?= $this->extend('layouts/portal') ?>

<?= $this->section('content') ?>
<?php
$n = static fn ($v) => rtrim(rtrim(number_format((float) $v, 3, '.', ''), '0'), '.') ?: '0';
$bar = static function (float $p): string {
    $p = max(0, min(100, $p));

    return '<div style="min-width:140px"><div class="progress"><span style="width:' . $p . '%"></span></div><small class="muted">' . round($p, 1) . '%</small></div>';
};
?>
<form method="get" class="toolbar" action="<?= esc($base) ?>">
    <div class="field" style="min-width:240px">
        <select name="project_id" onchange="this.form.submit()" aria-label="Project">
            <option value="">Project: All</option>
            <?php foreach ($projects as $id => $label): ?>
                <option value="<?= $id ?>" <?= (int) $projectId === (int) $id ? 'selected' : '' ?>><?= esc($label) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <?php if ($projectId || $woId): ?><a class="btn btn-ghost" href="<?= esc($base) ?>">Clear</a><?php endif; ?>
</form>

<div class="card-panel" style="margin-bottom:1rem">
    <div class="toolbar"><strong><?= count($orders) ?> work order(s)</strong></div>
    <div class="table-wrap">
        <table class="data list-cardable">
            <thead><tr><th>WO</th><th>Project</th><th>Contractor</th><th>Work</th><th>Allocated</th><th>Progress</th><th>Status</th><th></th></tr></thead>
            <tbody>
            <?php if ($orders === []): ?><tr><td colspan="8" class="muted">No work orders. Create one under Work Orders first.</td></tr><?php endif; ?>
            <?php foreach ($orders as $o): ?>
                <tr>
                    <td><?= esc($o['wo_number']) ?></td>
                    <td><?= esc($o['project_name']) ?></td>
                    <td><?= esc($o['contractor_name']) ?></td>
                    <td><?= esc(mb_strimwidth((string) $o['work_description'], 0, 60, '…')) ?></td>
                    <td><?= (float) $o['allocated_qty'] > 0 ? esc($n($o['allocated_qty']) . ' ' . $o['unit']) : '<span class="muted">lump sum</span>' ?></td>
                    <td><?= $bar((float) $o['progress']) ?></td>
                    <td><span class="badge badge-<?= esc(strtolower(str_replace('_', '', $o['status'])), 'attr') ?>"><?= esc(str_replace('_', ' ', $o['status'])) ?></span></td>
                    <td class="row-actions td-nowrap">
                        <a class="btn btn-ghost" href="<?= esc($base . '?' . http_build_query(array_filter(['project_id' => $projectId, 'work_order_id' => $o['id']]))) ?>" title="History"><i class="bi bi-clock-history"></i></a>
                        <?php if ($canWrite): ?><button type="button" class="btn btn-primary" data-log="<?= (int) $o['id'] ?>"><i class="bi bi-plus-lg"></i> Log</button><?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="card-panel">
    <div class="toolbar"><strong>Progress log<?= $woId ? ' (selected work order)' : '' ?></strong></div>
    <div class="table-wrap">
        <table class="data list-cardable">
            <thead><tr><th>Date</th><th>WO</th><th>Contractor</th><th>Qty done</th><th>Cumulative %</th><th>Verified by</th><th>Remarks</th><th>Photo</th><?php if ($canDelete): ?><th></th><?php endif; ?></tr></thead>
            <tbody>
            <?php if ($logs === []): ?><tr><td colspan="9" class="muted">No progress logged yet.</td></tr><?php endif; ?>
            <?php foreach ($logs as $l): ?>
                <tr>
                    <td><?= esc($l['log_date']) ?></td>
                    <td><?= esc($l['wo_number']) ?></td>
                    <td><?= esc($l['contractor_name']) ?></td>
                    <td><?= $n($l['qty_completed']) . ' ' . esc($l['unit']) ?></td>
                    <td><?= $bar((float) $l['completion_percent']) ?></td>
                    <td><?= esc($l['verified_name']) ?></td>
                    <td><?= esc($l['remarks']) ?></td>
                    <td><?php if ($l['photo_url']): ?><a href="<?= esc($l['photo_url']) ?>" target="_blank" rel="noopener"><i class="bi bi-image"></i> View</a><?php endif; ?></td>
                    <?php if ($canDelete): ?><td><button class="btn btn-ghost" type="button" data-del-log="<?= (int) $l['id'] ?>"><i class="bi bi-trash"></i></button></td><?php endif; ?>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<p class="muted" style="margin-top:.75rem">For qty × rate measurement billing use <a href="<?= site_url('laborKhata') ?>">Khata / Day log</a>.</p>

<?php if ($canWrite): ?>
<div class="master-drawer-backdrop" id="log-modal" data-form-panel="drawer" hidden>
    <div class="master-drawer master-drawer--lg" role="dialog" aria-modal="true" aria-labelledby="log-modal-title">
        <header class="master-drawer__head">
            <div>
                <div class="ui-kit-eyebrow">Work progress</div>
                <h3 style="margin:0" id="log-modal-title">Log work progress</h3>
            </div>
            <button type="button" class="btn btn-ghost" data-close aria-label="Close">&times;</button>
        </header>
        <form id="log-form" class="master-drawer__form" autocomplete="off">
            <div class="master-drawer__body">
                <div class="form-grid">
                    <div class="field"><label>Work order *</label>
                        <select name="work_order_id" required>
                            <option value="">Select…</option>
                            <?php foreach ($orders as $o): ?>
                                <option value="<?= (int) $o['id'] ?>"><?= esc($o['wo_number'] . ' — ' . $o['contractor_name'] . ' (' . $o['project_name'] . ')') ?></option>
                            <?php endforeach; ?>
                        </select></div>
                    <div class="field"><label>Date *</label><input type="date" name="log_date" value="<?= date('Y-m-d') ?>" required></div>
                    <div class="field"><label>Qty completed (this entry)</label><input type="number" name="qty_completed" step="0.001" min="0"></div>
                    <div class="field"><label>Cumulative completion %</label><input type="number" name="completion_percent" step="0.01" min="0" max="100" placeholder="auto from qty"></div>
                    <div class="field"><label>Verified by</label>
                        <select name="verified_by"><option value="">— none —</option>
                            <?php foreach ($users as $id => $name): ?><option value="<?= $id ?>" <?= (int) $id === (int) $meId ? 'selected' : '' ?>><?= esc($name) ?></option><?php endforeach; ?>
                        </select></div>
                    <div class="field" style="grid-column:1/-1"><label>Remarks</label><textarea name="remarks" rows="2"></textarea></div>
                </div>
                <div style="margin-top:.8rem"><?= $this->include('partials/attach_box', ['label' => 'Site photo (optional)', 'field' => 'photo']) ?></div>
            </div>
            <footer class="master-drawer__foot">
                <button type="button" class="btn btn-lite" data-close>Cancel</button>
                <button type="submit" class="btn btn-gold" id="log-save">Save log</button>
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
  var form = document.getElementById('log-form');
  var panel = document.getElementById('log-modal');
  var box = document.querySelector('#log-modal [data-attach]');
  function openLogDrawer(){
    if (!panel) return;
    panel.hidden = false;
    panel.classList.add('is-open');
    document.body.classList.add('master-drawer-open');
    requestAnimationFrame(function(){ panel.classList.add('is-visible'); });
  }
  function closeLogDrawer(){
    if (!panel) return;
    panel.classList.remove('is-visible');
    panel.classList.remove('is-open');
    document.body.classList.remove('master-drawer-open');
    setTimeout(function(){ panel.hidden = true; }, 200);
  }
  document.querySelectorAll('[data-log]').forEach(function(b){
    b.addEventListener('click', function(){
      form.reset(); if (box) AttachBox.reset(box);
      form.elements.work_order_id.value = b.dataset.log;
      openLogDrawer();
    });
  });
  document.querySelectorAll('#log-modal [data-close]').forEach(function(b){
    b.addEventListener('click', closeLogDrawer);
  });
  if (panel) {
    panel.addEventListener('click', function(e){ if (e.target === panel) closeLogDrawer(); });
    document.addEventListener('keydown', function(e){
      if (e.key === 'Escape' && panel.classList.contains('is-open')) closeLogDrawer();
    });
  }
  if (form) form.addEventListener('submit', async function(e){
    e.preventDefault();
    var btn = document.getElementById('log-save'); btn.disabled = true;
    var fd = new FormData(form);
    var box = document.querySelector('#log-modal [data-attach]');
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
  document.querySelectorAll('[data-del-log]').forEach(function(b){
    b.addEventListener('click', async function(){
      if (!confirm('Delete this progress entry?')) return;
      var res = await apiPost(BASE + '/delete', { id: b.dataset.delLog });
      toast(res.message || (res.ok ? 'Deleted' : 'Failed'), !!res.ok);
      if (res.ok) setTimeout(function(){ location.reload(); }, 450);
    });
  });
})();
</script>
<?= $this->endSection() ?>
