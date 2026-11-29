<?= $this->extend('layouts/portal') ?>

<?= $this->section('content') ?>
<?php
$data = $data ?? [];
$ok   = ! empty($data['ok']);
$sum  = $data['summary'] ?? null;
$view = $view ?? 'summary';
$money = static fn ($v) => number_format((float) $v, 2);
?>
<div class="page-panel">
  <div class="page-panel__body">
    <form method="get" class="toolbar" id="pexp-form" style="gap:.5rem;flex-wrap:wrap;margin-bottom:1rem" action="<?= esc($base) ?>">
      <select name="project_id" id="pexp-project" required aria-label="Project">
        <option value="">Select project…</option>
        <?php foreach ($projects as $id => $label): ?>
          <option value="<?= (int) $id ?>" <?= (int) $project_id === (int) $id ? 'selected' : '' ?>><?= esc($label) ?></option>
        <?php endforeach; ?>
      </select>

      <input type="text" class="dr-range-input" data-date-range data-from="#pexp-from" data-to="#pexp-to"
             data-start="<?= esc($from) ?>" data-end="<?= esc($to) ?>"
             value="<?= esc(date('d-m-Y', strtotime($from)) . ' — ' . date('d-m-Y', strtotime($to))) ?>"
             readonly aria-label="Date range" title="Movement / pay date range" placeholder="dd-mm-yyyy — dd-mm-yyyy">
      <input type="hidden" name="from" id="pexp-from" value="<?= esc($from) ?>">
      <input type="hidden" name="to" id="pexp-to" value="<?= esc($to) ?>">

      <select name="view" aria-label="Report view">
        <option value="summary" <?= $view === 'summary' ? 'selected' : '' ?>>Summary</option>
        <option value="detail" <?= $view === 'detail' ? 'selected' : '' ?>>Detail</option>
      </select>

      <button type="submit" class="btn-gold"><i class="bi bi-search"></i> Run</button>
      <button type="button" class="btn btn-lite" id="pexp-reset-range" title="Project start → today">Full project range</button>
    </form>

    <?php if ($project_id <= 0): ?>
      <div class="alert alert-warn">Choose a project. Date range defaults from project start to today (or pick any range).</div>
    <?php elseif (! $ok): ?>
      <div class="alert alert-warn"><?= esc($data['message'] ?? 'Could not run report.') ?></div>
    <?php elseif ($sum): ?>
      <p class="muted" style="margin-top:0">
        <?= esc(($data['project']['code'] ?? '') . ' — ' . ($data['project']['name'] ?? '')) ?>
        · <?= esc(date('d-m-Y', strtotime($from))) ?> → <?= esc(date('d-m-Y', strtotime($to))) ?>
      </p>

      <?php $bud = $sum['budget'] ?? []; ?>
      <div class="form-grid" style="grid-template-columns:1fr 1fr;gap:1rem;margin-bottom:1.25rem">
        <div class="card-panel" style="margin:0">
          <h4 style="margin-top:0">Budget (plan)</h4>
          <p style="margin:.35rem 0">Material estimates: <strong>₹ <?= $money($bud['material_estimate'] ?? 0) ?></strong></p>
          <p style="margin:.35rem 0">Contract estimate: <strong>₹ <?= $money($bud['contract_estimate'] ?? 0) ?></strong></p>
          <p class="muted" style="margin:.5rem 0 0;font-size:.85rem">
            Target used: <?= ($bud['budget_basis'] ?? '') === 'contract' ? 'Contract estimate' : 'Material estimate total' ?>
            · ₹ <?= $money($bud['budget_total'] ?? 0) ?>
          </p>
        </div>
        <div class="card-panel" style="margin:0">
          <h4 style="margin-top:0">Actual (selected dates)</h4>
          <p style="margin:.35rem 0">Purchase (PE): <strong>₹ <?= $money($sum['purchase'] ?? 0) ?></strong></p>
          <p style="margin:.35rem 0">Material issues: <strong>₹ <?= $money($sum['material'] ?? 0) ?></strong></p>
          <p style="margin:.35rem 0">Labor paid: <strong>₹ <?= $money($sum['labor'] ?? 0) ?></strong></p>
          <p style="margin:.5rem 0 0;font-size:1.15rem">Total actual: <strong>₹ <?= $money($sum['total'] ?? 0) ?></strong></p>
        </div>
      </div>

      <div class="card-panel" style="margin-bottom:1rem">
        <div class="toolbar" style="justify-content:space-between;flex-wrap:wrap;gap:.5rem">
          <strong>Variance (budget − actual)</strong>
          <span style="font-size:1.15rem">
            ₹ <?= $money($sum['variance'] ?? 0) ?>
            <?php if (isset($sum['variance_pct'])): ?>
              <span class="muted">(<?= esc((string) $sum['variance_pct']) ?>%)</span>
            <?php endif; ?>
          </span>
        </div>
        <div class="table-wrap">
          <table class="data">
            <thead><tr><th>Bucket</th><th style="text-align:right">Actual</th></tr></thead>
            <tbody>
            <?php foreach ($sum['buckets'] ?? [] as $b): ?>
              <tr>
                <td><?= esc($b['label']) ?></td>
                <td style="text-align:right">₹ <?= $money($b['amount']) ?></td>
              </tr>
            <?php endforeach; ?>
            <tr>
              <td><strong>Complete expense</strong></td>
              <td style="text-align:right"><strong>₹ <?= $money($sum['total'] ?? 0) ?></strong></td>
            </tr>
            </tbody>
          </table>
        </div>
      </div>

      <?php if ($view === 'detail' && ! empty($data['details'])): ?>
        <?php
        $estRows = $data['details']['estimates'] ?? [];
        ?>
        <div class="card-panel" style="margin-bottom:1rem">
          <h4 style="margin-top:0">Estimate lines (plan)</h4>
          <div class="table-wrap">
            <table class="data list-cardable">
              <thead><tr><th>Item</th><th>Est. qty</th><th>Est. value</th><th>Ordered</th><th>Issued</th><th>Left vs issue</th></tr></thead>
              <tbody>
              <?php if ($estRows === []): ?>
                <tr><td colspan="6" class="muted cell-empty">No estimate lines for this project.</td></tr>
              <?php endif; ?>
              <?php foreach ($estRows as $r): ?>
                <tr>
                  <td><?= esc($r['item_name'] ?? $r['sku'] ?? '') ?></td>
                  <td><?= esc((string) ($r['estimated_qty'] ?? 0)) ?> <?= esc($r['unit'] ?? '') ?></td>
                  <td>₹ <?= $money($r['amount'] ?? 0) ?></td>
                  <td><?= esc((string) ($r['ordered_qty'] ?? 0)) ?></td>
                  <td><?= esc((string) ($r['issued_qty'] ?? 0)) ?></td>
                  <td><?= esc((string) ($r['remaining_issue_qty'] ?? 0)) ?></td>
                </tr>
              <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        </div>
        <?php
        $sections = [
          'purchase' => 'Purchase (PE)',
          'material' => 'Material consumption (issues)',
          'labor'    => 'Labor',
        ];
        foreach ($sections as $key => $label):
          $rows = $data['details'][$key] ?? [];
        ?>
        <div class="card-panel" style="margin-bottom:1rem">
          <h4 style="margin-top:0"><?= esc($label) ?></h4>
          <div class="table-wrap">
            <table class="data list-cardable">
              <thead><tr><th>Date</th><th>Ref</th><th>Party / item</th><th>Note</th><th style="text-align:right">Amount</th></tr></thead>
              <tbody>
              <?php if ($rows === []): ?>
                <tr><td colspan="5" class="muted cell-empty">No lines in this range.</td></tr>
              <?php endif; ?>
              <?php foreach ($rows as $r): ?>
                <tr>
                  <td><?= esc($r['date']) ?></td>
                  <td><?= esc($r['ref']) ?></td>
                  <td><?= esc($r['party']) ?></td>
                  <td><?= esc($r['note']) ?></td>
                  <td style="text-align:right">₹ <?= $money($r['amount']) ?></td>
                </tr>
              <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        </div>
        <?php endforeach; ?>
      <?php endif; ?>
    <?php endif; ?>
  </div>
</div>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script>
(function(){
  var starts = <?= json_encode($projectStarts ?? [], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
  var today = new Date().toISOString().slice(0,10);
  var sel = document.getElementById('pexp-project');
  var fromEl = document.getElementById('pexp-from');
  var toEl = document.getElementById('pexp-to');

  function applyFullRange(){
    var id = sel.value;
    if (!id || !starts[id]) return;
    fromEl.value = starts[id];
    toEl.value = today;
    var disp = document.querySelector('[data-from="#pexp-from"]');
    if (disp) {
      var f = starts[id].split('-');
      var t = today.split('-');
      disp.value = f[2]+'-'+f[1]+'-'+f[0]+' — '+t[2]+'-'+t[1]+'-'+t[0];
      disp.setAttribute('data-start', starts[id]);
      disp.setAttribute('data-end', today);
    }
  }

  document.getElementById('pexp-reset-range')?.addEventListener('click', function(){
    applyFullRange();
  });

  sel?.addEventListener('change', function(){
    if (this.value) applyFullRange();
  });
})();
</script>
<?= $this->endSection() ?>
