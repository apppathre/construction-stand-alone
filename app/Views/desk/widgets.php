<?= $this->extend('layouts/portal') ?>

<?= $this->section('head') ?>
<style>
.widget-toolbar{display:flex;flex-wrap:wrap;gap:.6rem;align-items:end;margin-bottom:.85rem}
.widget-board{display:grid;grid-template-columns:repeat(auto-fill,minmax(220px,1fr));gap:.75rem}
.widget-card{border:1px solid var(--line,#e7ebf3);border-radius:.7rem;padding:.75rem;background:#fff}
.widget-card.is-off{opacity:.55}
.widget-card header{display:flex;justify-content:space-between;gap:.5rem;align-items:flex-start;margin-bottom:.5rem}
.widget-card .muted{font-size:.8rem}
</style>
<?= $this->endSection() ?>

<?= $this->section('actions') ?>
<?php if (! empty($canWrite)): ?>
<button type="button" class="btn-gold" id="widgetSave"><i class="bi bi-check2-circle"></i> Save board</button>
<?php endif; ?>
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<div class="form-callout" role="note">
    <p class="form-callout__title"><i class="bi bi-layout-wtf"></i> Role widget boards</p>
    <p class="muted--tight">Assign catalog widgets to a <strong>job role</strong>. Users then show/hide them under <a href="<?= site_url('myDashboardLayout') ?>">My dashboard layout</a>.</p>
</div>

<div class="card-panel">
    <div class="widget-toolbar">
        <label class="field"><span class="field-label">Role</span><select id="widgetRole"></select></label>
        <label class="field"><span class="field-label">Copy from</span><select id="widgetCopy"><option value="">Choose a role</option></select></label>
        <?php if (! empty($canWrite)): ?>
        <button type="button" class="btn-lite" id="widgetCopyBtn">Copy</button>
        <button type="button" class="btn-lite" id="widgetAllOn">Show all</button>
        <button type="button" class="btn-lite" id="widgetAllOff">Hide all</button>
        <?php endif; ?>
    </div>
    <div class="widget-board" id="widgetBoard"><p class="muted">Loading…</p></div>
</div>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script>
(function () {
  var canWrite = <?= ! empty($canWrite) ? 'true' : 'false' ?>;
  var roles = [], cards = [], selected = '';
  var widths = [3, 4, 5, 6, 8, 12];

  function fillRoles() {
    var rSel = document.getElementById('widgetRole');
    var cSel = document.getElementById('widgetCopy');
    rSel.innerHTML = '';
    cSel.innerHTML = '<option value="">Choose a role</option>';
    roles.forEach(function (r) {
      rSel.innerHTML += '<option value="'+esc(r.id)+'"'+(String(r.id)===String(selected)?' selected':'')+'>'+esc(r.name)+'</option>';
      cSel.innerHTML += '<option value="'+esc(r.id)+'">'+esc(r.name)+'</option>';
    });
  }

  function render() {
    var board = document.getElementById('widgetBoard');
    if (!cards.length) { board.innerHTML = '<p class="muted">No catalog widgets.</p>'; return; }
    board.innerHTML = cards.map(function (c, i) {
      var w = c.dash_width || 4;
      var opts = widths.map(function (n) {
        return '<option value="'+n+'"'+(n===w?' selected':'')+'>'+n+'</option>';
      }).join('');
      return '<article class="widget-card'+(c.is_visible?'':' is-off')+'" data-i="'+i+'">'
        + '<header><strong><i class="bi '+esc(c.icon)+'"></i> '+esc(c.label)+'</strong>'
        + '<label><input type="checkbox" class="w-vis"'+(c.is_visible?' checked':'')+(canWrite?'':' disabled')+'> Show</label></header>'
        + '<p class="muted">'+esc(c.remark||'')+'</p>'
        + '<label class="field"><span class="field-label">Width</span><select class="w-width"'+(canWrite?'':' disabled')+'>'+opts+'</select></label>'
        + '<label class="field"><span class="field-label">Order</span><input type="number" class="w-order" value="'+(c.dash_order||((i+1)*10))+'"'+(canWrite?'':' disabled')+'></label>'
        + '</article>';
    }).join('');
  }

  function collect() {
    return cards.map(function (c, i) {
      var el = document.querySelector('.widget-card[data-i="'+i+'"]');
      return {
        id: c.id, code: c.code,
        is_visible: el.querySelector('.w-vis').checked ? 1 : 0,
        dash_width: Number(el.querySelector('.w-width').value || 4),
        dash_order: Number(el.querySelector('.w-order').value || ((i+1)*10))
      };
    });
  }

  async function load(role) {
    var res = await apiGet(<?= json_encode(site_url('widgets/data')) ?> + '?role=' + encodeURIComponent(role || ''));
    if (!res || !res.ok) return;
    roles = res.roles || [];
    selected = res.selected || '';
    cards = res.cards || [];
    fillRoles(); render();
  }

  document.getElementById('widgetRole').addEventListener('change', function () { load(this.value); });
  var copyBtn = document.getElementById('widgetCopyBtn');
  if (copyBtn) copyBtn.addEventListener('click', async function () {
    var from = document.getElementById('widgetCopy').value;
    if (!from) return;
    var res = await apiGet(<?= json_encode(site_url('widgets/data')) ?> + '?role=' + encodeURIComponent(from));
    if (res && res.cards) { cards = res.cards; render(); }
  });
  var allOn = document.getElementById('widgetAllOn');
  if (allOn) allOn.addEventListener('click', function () {
    document.querySelectorAll('.w-vis').forEach(function (cb) { cb.checked = true; });
    document.querySelectorAll('.widget-card').forEach(function (c) { c.classList.remove('is-off'); });
  });
  var allOff = document.getElementById('widgetAllOff');
  if (allOff) allOff.addEventListener('click', function () {
    document.querySelectorAll('.w-vis').forEach(function (cb) { cb.checked = false; });
    document.querySelectorAll('.widget-card').forEach(function (c) { c.classList.add('is-off'); });
  });
  document.getElementById('widgetBoard').addEventListener('change', function (e) {
    if (e.target.classList.contains('w-vis')) {
      e.target.closest('.widget-card').classList.toggle('is-off', !e.target.checked);
    }
  });
  var saveBtn = document.getElementById('widgetSave');
  if (saveBtn) saveBtn.addEventListener('click', async function () {
    var res = await apiPost(<?= json_encode(site_url('widgets/save')) ?>, {
      role: document.getElementById('widgetRole').value,
      items: JSON.stringify(collect())
    });
    if (res && res.ok) {
      cards = res.cards || cards;
      render();
      toast(res.message || 'Saved', true);
    } else toast((res && res.message) || 'Save failed', false);
  });

  load('');
})();
</script>
<?= $this->endSection() ?>
