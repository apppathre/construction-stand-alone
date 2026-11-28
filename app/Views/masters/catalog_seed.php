<?= $this->extend('layouts/portal') ?>

<?= $this->section('head') ?>
<link rel="stylesheet" href="<?= base_url('assets/css/catalog-seed.css') ?>?v=<?= @filemtime(FCPATH . 'assets/css/catalog-seed.css') ?>">
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<?php
$packs    = $packs ?? [];
$pack     = $pack ?? 'all';
$summary  = $summary ?? ['total' => 0, 'in_erp' => 0, 'available' => 0, 'by_pack' => []];
$rows     = $rows ?? [];
$canWrite = ! empty($canWrite);
$byPack   = $summary['by_pack'] ?? [];
?>
<div class="cs-shell">
    <div class="cs-banner">
        <div>
            <strong>Opt-in only</strong>
            <p>Units, GST, HSN and item groups stay available from install. Material items are <em>not</em> default-seeded — tick what you need, then Add to ERP. Already-in-ERP rows stay locked.</p>
        </div>
        <div class="cs-stats">
            <span><b><?= (int) $summary['total'] ?></b> in catalog</span>
            <span><b><?= (int) $summary['in_erp'] ?></b> already in ERP</span>
            <span><b><?= (int) $summary['available'] ?></b> available</span>
        </div>
    </div>

    <div class="cs-packs" role="tablist" aria-label="Catalog packs">
        <a href="<?= site_url('catalogSeed?pack=all') ?>"
           class="cs-pack<?= $pack === 'all' ? ' is-on' : '' ?>">
            <i class="bi bi-collection"></i>
            All
            <small><?= (int) $summary['available'] ?> left</small>
        </a>
        <?php foreach ($packs as $key => $meta):
            $st = $byPack[$key] ?? ['available' => 0, 'total' => 0, 'in_erp' => 0];
            ?>
            <a href="<?= site_url('catalogSeed?pack=' . rawurlencode($key)) ?>"
               class="cs-pack<?= $pack === $key ? ' is-on' : '' ?>"
               title="<?= esc($meta['hint'] ?? '') ?>">
                <i class="bi <?= esc($meta['icon'] ?? 'bi-box') ?>"></i>
                <?= esc($meta['label'] ?? $key) ?>
                <small><?= (int) $st['available'] ?>/<?= (int) $st['total'] ?></small>
            </a>
        <?php endforeach; ?>
    </div>

    <form id="cs-form" class="cs-panel card-panel" method="post" action="<?= site_url('catalogSeed/export') ?>">
        <?= csrf_field() ?>
        <input type="hidden" name="pack" value="<?= esc($pack === 'all' ? '' : $pack) ?>">

        <div class="cs-toolbar">
            <label class="cs-search">
                <i class="bi bi-search"></i>
                <input type="search" id="cs-q" placeholder="Filter by name, SKU, HSN…" autocomplete="off">
            </label>
            <div class="cs-actions">
                <button type="button" class="btn-lite" id="cs-select-available" title="Tick only items not yet in ERP (visible rows)">
                    <i class="bi bi-check2-square"></i> Select available
                </button>
                <button type="button" class="btn-lite" id="cs-clear">
                    <i class="bi bi-x-square"></i> Clear
                </button>
                <button type="submit" class="btn-lite" id="cs-export" formaction="<?= site_url('catalogSeed/export') ?>">
                    <i class="bi bi-download"></i> Export checked
                </button>
                <?php if ($canWrite): ?>
                    <button type="button" class="btn-gold" id="cs-add">
                        <i class="bi bi-plus-circle"></i> Add checked to ERP
                    </button>
                <?php endif; ?>
            </div>
        </div>

        <p class="cs-hint" id="cs-hint">0 selected · nothing checked by default</p>

        <div class="cs-table-wrap">
            <table class="cs-table" id="cs-table">
                <thead>
                <tr>
                    <th class="cs-check">Add</th>
                    <th>SKU</th>
                    <th>Item</th>
                    <th>Pack</th>
                    <th>Group</th>
                    <th>Unit</th>
                    <th>HSN</th>
                    <th>GST</th>
                    <th title="Maker / purchase identity code">Purchase ID</th>
                    <th>Status</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($rows as $row):
                    $in = ! empty($row['in_erp']);
                    $search = strtolower(($row['sku'] ?? '') . ' ' . ($row['name'] ?? '') . ' ' . ($row['hsn'] ?? '') . ' ' . ($row['barcode'] ?? '') . ' ' . ($row['pack_label'] ?? '') . ' ' . ($row['group'] ?? ''));
                    ?>
                    <tr data-cs-row data-search="<?= esc($search) ?>" class="<?= $in ? 'is-in' : '' ?>">
                        <td class="cs-check">
                            <?php if ($in): ?>
                                <input type="checkbox" disabled title="Already in ERP">
                            <?php else: ?>
                                <input type="checkbox" name="skus[]" value="<?= esc($row['sku']) ?>" data-cs-sku>
                            <?php endif; ?>
                        </td>
                        <td><code><?= esc($row['sku']) ?></code></td>
                        <td><?= esc($row['name']) ?></td>
                        <td><?= esc($row['pack_label'] ?? $row['pack']) ?></td>
                        <td><?= esc($row['group']) ?></td>
                        <td><?= esc($row['unit']) ?></td>
                        <td><?= esc($row['hsn']) ?></td>
                        <td><?= esc(rtrim(rtrim(number_format((float) $row['gst'], 2, '.', ''), '0'), '.')) ?>%</td>
                        <td><code title="Stored as barcode for PO/GRN scan match"><?= esc($row['barcode'] ?? '') ?></code></td>
                        <td>
                            <?php if ($in): ?>
                                <span class="cs-badge cs-badge--in">In ERP</span>
                            <?php else: ?>
                                <span class="cs-badge cs-badge--new">Available</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if ($rows === []): ?>
                    <tr><td colspan="10" class="cs-empty">No items in this pack.</td></tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </form>
</div>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script>
(function () {
  var form = document.getElementById('cs-form');
  var hint = document.getElementById('cs-hint');
  var q = document.getElementById('cs-q');
  if (!form) return;

  function visibleBoxes() {
    return Array.prototype.slice.call(form.querySelectorAll('[data-cs-row]:not([hidden]) [data-cs-sku]'));
  }
  function allBoxes() {
    return Array.prototype.slice.call(form.querySelectorAll('[data-cs-sku]'));
  }
  function refreshHint() {
    var n = allBoxes().filter(function (el) { return el.checked; }).length;
    hint.textContent = n + ' selected · nothing checked by default — review carefully before Add';
  }

  form.addEventListener('change', function (e) {
    if (e.target && e.target.matches('[data-cs-sku]')) refreshHint();
  });

  document.getElementById('cs-select-available')?.addEventListener('click', function () {
    visibleBoxes().forEach(function (el) { el.checked = true; });
    refreshHint();
  });
  document.getElementById('cs-clear')?.addEventListener('click', function () {
    allBoxes().forEach(function (el) { el.checked = false; });
    refreshHint();
  });

  q?.addEventListener('input', function () {
    var needle = (q.value || '').trim().toLowerCase();
    form.querySelectorAll('[data-cs-row]').forEach(function (tr) {
      var hay = tr.getAttribute('data-search') || '';
      tr.hidden = needle !== '' && hay.indexOf(needle) === -1;
    });
  });

  document.getElementById('cs-export')?.addEventListener('click', function (e) {
    var n = allBoxes().filter(function (el) { return el.checked; }).length;
    var pack = (form.querySelector('[name=pack]') || {}).value || '';
    if (n < 1 && !pack) {
      e.preventDefault();
      alert('Tick items to export, or open a pack and export that pack’s checked rows.');
    }
  });

  document.getElementById('cs-add')?.addEventListener('click', function () {
    var skus = allBoxes().filter(function (el) { return el.checked; }).map(function (el) { return el.value; });
    if (!skus.length) {
      alert('Tick the items you want to add. Nothing is selected by default.');
      return;
    }
    if (!confirm('Add ' + skus.length + ' checked item(s) to Item Master?\n\nAlready-in-ERP rows are skipped. This cannot undo — review the list first.')) {
      return;
    }
    var fd = new FormData();
    skus.forEach(function (s) { fd.append('skus[]', s); });
    fd.append(<?= json_encode(csrf_token()) ?>, <?= json_encode(csrf_hash()) ?>);

    fetch(<?= json_encode(site_url('catalogSeed/apply')) ?>, {
      method: 'POST',
      body: fd,
      headers: { 'X-Requested-With': 'XMLHttpRequest' },
      credentials: 'same-origin'
    }).then(function (r) { return r.json().then(function (j) { return { ok: r.ok, j: j }; }); })
      .then(function (res) {
        alert((res.j && res.j.message) || (res.ok ? 'Done.' : 'Failed.'));
        if (res.ok) location.reload();
      })
      .catch(function () { alert('Network error.'); });
  });

  refreshHint();
})();
</script>
<?= $this->endSection() ?>
