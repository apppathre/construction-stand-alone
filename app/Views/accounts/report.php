<?= $this->extend('layouts/portal') ?>
<?= $this->section('content') ?>
<?php $data = $data ?? []; $ok = ! empty($data['ok']); ?>
<div class="page-panel">
  <div class="page-panel__body">
    <p class="muted" style="margin-top:0"><?= esc($org_name ?? '') ?><?php if (! empty($fy)): ?> · <span class="ui-kit-badge is-info">FY <?= esc($fy['name']) ?></span><?php endif; ?></p>
    <form method="get" class="toolbar" style="gap:.5rem;flex-wrap:wrap;margin-bottom:1rem">
      <?php if (in_array($report, ['dayBook', 'ledger', 'profitLoss'], true)): ?>
        <input type="text" class="dr-range-input" data-date-range data-from="#rpt-from" data-to="#rpt-to"
               data-start="<?= esc($from) ?>" data-end="<?= esc($to) ?>"
               value="<?= esc(date('d-m-Y', strtotime($from)) . ' — ' . date('d-m-Y', strtotime($to))) ?>"
               readonly aria-label="Date range" title="Date range (dd-mm-yyyy)" placeholder="dd-mm-yyyy — dd-mm-yyyy">
        <input type="hidden" name="from" id="rpt-from" value="<?= esc($from) ?>">
        <input type="hidden" name="to" id="rpt-to" value="<?= esc($to) ?>">
      <?php else: ?>
        <label class="muted">As of</label>
        <input type="text" class="dr-range-input" data-date-range data-single="1" data-from="#rpt-asof" data-to="#rpt-asof"
               data-start="<?= esc($as_of) ?>" data-end="<?= esc($as_of) ?>"
               value="<?= esc(date('d-m-Y', strtotime($as_of))) ?>"
               readonly aria-label="As of date" title="As of (dd-mm-yyyy)" placeholder="dd-mm-yyyy">
        <input type="hidden" name="as_of" id="rpt-asof" value="<?= esc($as_of) ?>">
      <?php endif; ?>
      <?php if ($report === 'ledger'): ?>
        <select name="ledger_id">
          <option value="">Choose ledger…</option>
          <?php foreach ($ledgers as $l): ?>
            <option value="<?= (int) $l['id'] ?>" <?= (int) $ledger_id === (int) $l['id'] ? 'selected' : '' ?>><?= esc($l['name']) ?></option>
          <?php endforeach; ?>
        </select>
      <?php endif; ?>
      <button type="submit" class="btn-gold"><i class="bi bi-search"></i> Run</button>
    </form>

    <?php if (! $ok): ?>
      <div class="alert alert-warn"><?= esc($data['message'] ?? 'Could not run report.') ?></div>
    <?php elseif ($report === 'dayBook'): ?>
      <div class="table-wrap"><table class="data list-cardable">
        <thead><tr><th>Date</th><th>Voucher</th><th>Type</th><th>Ledger</th><th>Dr</th><th>Cr</th><th>Narration</th></tr></thead>
        <tbody>
        <?php foreach ($data['rows'] ?? [] as $r): ?>
          <tr>
            <td><?= esc($r['entry_on']) ?></td>
            <td><?= esc($r['voucher_no'] ?? '') ?></td>
            <td><?= esc($r['voucher_type']) ?></td>
            <td><?= esc($r['ledger_name'] ?? '') ?></td>
            <td><?= $r['side'] === 'dr' ? number_format((float) $r['amount'], 2) : '' ?></td>
            <td><?= $r['side'] === 'cr' ? number_format((float) $r['amount'], 2) : '' ?></td>
            <td><?= esc($r['narration'] ?? '') ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table></div>
    <?php elseif ($report === 'ledger'): ?>
      <p class="muted">Opening: ₹ <?= number_format((float) ($data['opening'] ?? 0), 2) ?> · Closing: ₹ <?= number_format((float) ($data['closing'] ?? 0), 2) ?></p>
      <div class="table-wrap"><table class="data list-cardable">
        <thead><tr><th>Date</th><th>No.</th><th>Narration</th><th>Dr</th><th>Cr</th><th>Balance</th></tr></thead>
        <tbody>
        <?php foreach ($data['rows'] ?? [] as $r): ?>
          <tr>
            <td><?= esc($r['date']) ?></td>
            <td><?= esc($r['voucher_no']) ?></td>
            <td><?= esc($r['narration']) ?></td>
            <td><?= $r['debit'] ? number_format($r['debit'], 2) : '' ?></td>
            <td><?= $r['credit'] ? number_format($r['credit'], 2) : '' ?></td>
            <td><?= number_format($r['balance'], 2) ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table></div>
    <?php elseif ($report === 'profitLoss'): ?>
      <div class="form-grid" style="grid-template-columns:1fr 1fr;gap:1.5rem">
        <div>
          <h4>Income</h4>
          <ul><?php foreach ($data['income'] ?? [] as $r): ?><li><?= esc($r['name']) ?> — ₹ <?= number_format($r['amount'], 2) ?></li><?php endforeach; ?></ul>
        </div>
        <div>
          <h4>Expense</h4>
          <ul><?php foreach ($data['expense'] ?? [] as $r): ?><li><?= esc($r['name']) ?> — ₹ <?= number_format($r['amount'], 2) ?></li><?php endforeach; ?></ul>
        </div>
      </div>
      <p><strong>Net: ₹ <?= number_format((float) ($data['net'] ?? 0), 2) ?></strong></p>
    <?php elseif ($report === 'balanceSheet'): ?>
      <div class="form-grid" style="grid-template-columns:1fr 1fr;gap:1.5rem">
        <div>
          <h4>Assets (<?= number_format((float) ($data['total_assets'] ?? 0), 2) ?>)</h4>
          <ul><?php foreach ($data['assets'] ?? [] as $r): ?><li><?= esc($r['name']) ?> — ₹ <?= number_format($r['amount'], 2) ?></li><?php endforeach; ?></ul>
        </div>
        <div>
          <h4>Liabilities & equity (<?= number_format((float) ($data['total_le'] ?? 0), 2) ?>)</h4>
          <ul>
            <?php foreach ($data['liabilities'] ?? [] as $r): ?><li><?= esc($r['name']) ?> — ₹ <?= number_format($r['amount'], 2) ?></li><?php endforeach; ?>
            <?php foreach ($data['equity'] ?? [] as $r): ?><li><?= esc($r['name']) ?> — ₹ <?= number_format($r['amount'], 2) ?></li><?php endforeach; ?>
          </ul>
        </div>
      </div>
    <?php elseif ($report === 'trialBalance'): ?>
      <div class="table-wrap"><table class="data list-cardable">
        <thead><tr><th>Code</th><th>Ledger</th><th>Debit</th><th>Credit</th></tr></thead>
        <tbody>
        <?php foreach ($data['rows'] ?? [] as $r): ?>
          <tr>
            <td><?= esc($r['code']) ?></td>
            <td><?= esc($r['name']) ?></td>
            <td><?= $r['debit'] ? number_format($r['debit'], 2) : '' ?></td>
            <td><?= $r['credit'] ? number_format($r['credit'], 2) : '' ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
        <tfoot><tr><td colspan="2"><strong>Total</strong></td><td><strong><?= number_format((float) ($data['debit'] ?? 0), 2) ?></strong></td><td><strong><?= number_format((float) ($data['credit'] ?? 0), 2) ?></strong></td></tr></tfoot>
      </table></div>
    <?php endif; ?>
  </div>
</div>
<?= $this->endSection() ?>
