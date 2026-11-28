<?= $this->extend('layouts/portal') ?>

<?= $this->section('head') ?>
<style>
.mdl-board{display:grid;grid-template-columns:repeat(auto-fill,minmax(220px,1fr));gap:.75rem}
.mdl-card{border:1px solid var(--line,#e7ebf3);border-radius:.7rem;padding:.75rem;background:#fff}
.mdl-card.is-off{opacity:.5}
</style>
<?= $this->endSection() ?>

<?= $this->section('actions') ?>
<button type="button" class="btn-gold" id="mdlSave"><i class="bi bi-check2"></i> Save layout</button>
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<div class="form-callout" role="note">
    <p class="form-callout__title"><i class="bi bi-grid-1x2"></i> My dashboard layout</p>
    <p class="muted--tight">Only widgets enabled for your job role appear here. Toggle visibility, order, and width. Changes apply on the <a href="<?= site_url('dashboard') ?>">Dashboard</a>.</p>
</div>
<div class="card-panel">
    <div class="mdl-board" id="mdlBoard"><p class="muted">Loading…</p></div>
</div>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script>
(function () {
  var cards = [];
  var widths = [3, 4, 5, 6, 8, 12];

  function render() {
    var board = document.getElementById('mdlBoard');
    if (!cards.length) {
      board.innerHTML = '<p class="muted">No widgets assigned to your role. Ask an admin to enable widgets.</p>';
      return;
    }
    board.innerHTML = cards.map(function (c, i) {
      var w = c.dash_width || 4;
      var opts = widths.map(function (n) {
        return '<option value="'+n+'"'+(n===w?' selected':'')+'>'+n+'</option>';
      }).join('');
      return '<article class="mdl-card'+(c.is_visible?'':' is-off')+'" data-i="'+i+'">'
        + '<header style="display:flex;justify-content:space-between;gap:.5rem"><strong><i class="bi '+esc(c.icon)+'"></i> '+esc(c.label)+'</strong>'
        + '<label><input type="checkbox" class="m-vis"'+(c.is_visible?' checked':'')+'> Show</label></header>'
        + '<p class="muted" style="font-size:.8rem">'+esc(c.remark||'')+'</p>'
        + '<label class="field"><span class="field-label">Width</span><select class="m-width">'+opts+'</select></label>'
        + '<label class="field"><span class="field-label">Order</span><input type="number" class="m-order" value="'+(c.dash_order||((i+1)*10))+'"></label>'
        + '</article>';
    }).join('');
  }

  function collect() {
    return cards.map(function (c, i) {
      var el = document.querySelector('.mdl-card[data-i="'+i+'"]');
      return {
        id: c.id,
        is_visible: el.querySelector('.m-vis').checked ? 1 : 0,
        dash_width: Number(el.querySelector('.m-width').value || 4),
        dash_order: Number(el.querySelector('.m-order').value || ((i+1)*10))
      };
    });
  }

  document.getElementById('mdlBoard').addEventListener('change', function (e) {
    if (e.target.classList.contains('m-vis')) {
      e.target.closest('.mdl-card').classList.toggle('is-off', !e.target.checked);
    }
  });
  document.getElementById('mdlSave').addEventListener('click', async function () {
    var res = await apiPost(<?= json_encode(site_url('myDashboardLayout/save')) ?>, {
      items: JSON.stringify(collect())
    });
    toast((res && res.message) || (res && res.ok ? 'Saved' : 'Save failed'), !!(res && res.ok));
  });

  apiGet(<?= json_encode(site_url('myDashboardLayout/data')) ?>).then(function (res) {
    if (res && res.ok) { cards = res.cards || []; render(); }
  });
})();
</script>
<?= $this->endSection() ?>
