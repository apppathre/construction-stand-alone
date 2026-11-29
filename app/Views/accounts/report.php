<?= $this->extend('layouts/portal') ?>
<?= $this->section('content') ?>
<?php
$data = $data ?? [];
$ok = ! empty($data['ok']);
$rangeReports = ['dayBook', 'ledger', 'profitLoss', 'cashBankBook', 'paymentRegister', 'receiptRegister'];
$asOfReports  = ['balanceSheet', 'trialBalance', 'creditorsOutstanding', 'debtorsOutstanding'];
?>
<div class="page-panel">
  <div class="page-panel__body">
    <p class="muted" style="margin-top:0"><?= esc($org_name ?? '') ?><?php if (! empty($fy)): ?> · <span class="ui-kit-badge is-info">FY <?= esc($fy['name']) ?></span><?php endif; ?></p>
    <form method="get" class="toolbar" style="gap:.5rem;flex-wrap:wrap;margin-bottom:1rem">
      <?php if (in_array($report, $rangeReports, true)): ?>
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
      <?php if ($report === 'cashBankBook'): ?>
        <select name="ledger_id">
          <option value="0">All cash / bank</option>
          <?php foreach (($cash_bank ?? []) as $l): ?>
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
        <?php
        $groups = $data['vouchers'] ?? null;
        if (is_array($groups) && $groups !== []):
          foreach ($groups as $g):
        ?>
          <tr class="daybook-voucher-head">
            <td><strong><?= esc($g['entry_on'] ?? '') ?></strong></td>
            <td colspan="2"><strong><?= esc($g['voucher_no'] ?? '') ?></strong> · <?= esc($g['voucher_type'] ?? '') ?><?php if (! empty($g['source_label'])): ?> · <span class="ui-kit-badge is-info"><?= esc($g['source_label']) ?></span><?php endif; ?></td>
            <td class="muted" colspan="1"><?= esc($g['narration'] ?? '') ?></td>
            <td><strong><?= number_format((float) ($g['dr_total'] ?? 0), 2) ?></strong></td>
            <td><strong><?= number_format((float) ($g['cr_total'] ?? 0), 2) ?></strong></td>
            <td></td>
          </tr>
          <?php foreach ($g['lines'] ?? [] as $r): ?>
          <tr class="daybook-voucher-line">
            <td></td>
            <td></td>
            <td></td>
            <td><?= esc($r['ledger_name'] ?? '') ?></td>
            <td><?= ($r['side'] ?? '') === 'dr' ? number_format((float) $r['amount'], 2) : '' ?></td>
            <td><?= ($r['side'] ?? '') === 'cr' ? number_format((float) $r['amount'], 2) : '' ?></td>
            <td><?= esc($r['narration'] ?? '') ?></td>
          </tr>
          <?php endforeach; ?>
        <?php
          endforeach;
        else:
          foreach ($data['rows'] ?? [] as $r):
        ?>
          <tr>
            <td><?= esc($r['entry_on']) ?></td>
            <td><?= esc($r['voucher_no'] ?? '') ?></td>
            <td><?= esc($r['voucher_type']) ?><?php if (! empty($r['source_label'])): ?> · <?= esc($r['source_label']) ?><?php endif; ?></td>
            <td><?= esc($r['ledger_name'] ?? '') ?></td>
            <td><?= ($r['side'] ?? '') === 'dr' ? number_format((float) $r['amount'], 2) : '' ?></td>
            <td><?= ($r['side'] ?? '') === 'cr' ? number_format((float) $r['amount'], 2) : '' ?></td>
            <td><?= esc($r['narration'] ?? '') ?></td>
          </tr>
        <?php endforeach; endif; ?>
        </tbody>
      </table></div>
    <?php elseif ($report === 'ledger' || $report === 'cashBankBook'): ?>
      <p class="muted">Opening: ₹ <?= number_format((float) ($data['opening'] ?? 0), 2) ?> · Closing: ₹ <?= number_format((float) ($data['closing'] ?? 0), 2) ?></p>
      <div class="table-wrap"><table class="data list-cardable">
        <thead><tr><th>Date</th><th>No.</th><?php if ($report === 'cashBankBook'): ?><th>Cash/Bank</th><?php endif; ?><th>Narration</th><th>Dr</th><th>Cr</th><th>Balance</th></tr></thead>
        <tbody>
        <?php foreach ($data['rows'] ?? [] as $r): ?>
          <tr>
            <td><?= esc($r['date']) ?></td>
            <td><?= esc($r['voucher_no']) ?></td>
            <?php if ($report === 'cashBankBook'): ?><td><?= esc($r['ledger_name'] ?? '') ?></td><?php endif; ?>
            <td><?= esc($r['narration']) ?></td>
            <td><?= ! empty($r['debit']) ? number_format((float) $r['debit'], 2) : '' ?></td>
            <td><?= ! empty($r['credit']) ? number_format((float) $r['credit'], 2) : '' ?></td>
            <td><?= number_format((float) $r['balance'], 2) ?></td>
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
        <tfoot>
          <tr><td colspan="2"><strong>Total</strong></td><td><strong><?= number_format((float) ($data['debit'] ?? 0), 2) ?></strong></td><td><strong><?= number_format((float) ($data['credit'] ?? 0), 2) ?></strong></td></tr>
          <tr>
            <td colspan="2"><strong>Difference</strong> <span class="muted">(must be 0)</span></td>
            <td colspan="2" style="text-align:right"><strong><?= number_format((float) ($data['difference'] ?? ((float) ($data['debit'] ?? 0) - (float) ($data['credit'] ?? 0))), 2) ?></strong></td>
          </tr>
        </tfoot>
      </table></div>
    <?php elseif ($report === 'creditorsOutstanding' || $report === 'debtorsOutstanding'): ?>
      <p class="muted">Total outstanding: ₹ <?= number_format((float) ($data['total'] ?? 0), 2) ?> · as of <?= esc($data['as_of'] ?? $as_of) ?></p>
      <div class="table-wrap"><table class="data list-cardable">
        <thead><tr><th>Code</th><th>Party</th><th>Outstanding</th></tr></thead>
        <tbody>
        <?php foreach ($data['rows'] ?? [] as $r): ?>
          <tr>
            <td><?= esc($r['code']) ?></td>
            <td><?= esc($r['name']) ?></td>
            <td>₹ <?= number_format((float) $r['outstanding'], 2) ?></td>
          </tr>
        <?php endforeach; ?>
        <?php if (($data['rows'] ?? []) === []): ?>
          <tr><td colspan="3" class="muted cell-empty">No outstanding balances.</td></tr>
        <?php endif; ?>
        </tbody>
        <tfoot><tr><td colspan="2"><strong>Total</strong></td><td><strong>₹ <?= number_format((float) ($data['total'] ?? 0), 2) ?></strong></td></tr></tfoot>
      </table></div>
    <?php elseif ($report === 'paymentRegister' || $report === 'receiptRegister'): ?>
      <p class="muted">Total: ₹ <?= number_format((float) ($data['total'] ?? 0), 2) ?></p>
      <div class="table-wrap"><table class="data list-cardable">
        <thead><tr><th>Date</th><th>No.</th><th>Source</th><th>Party</th><th>Cash / Bank</th><th>Amount</th><th>Narration</th></tr></thead>
        <tbody>
        <?php foreach ($data['rows'] ?? [] as $r): ?>
          <tr>
            <td><?= esc($r['voucher_date'] ?? '') ?></td>
            <td><?= esc($r['voucher_no'] ?? '') ?></td>
            <td><?= ! empty($r['source_label']) ? esc($r['source_label']) : '—' ?></td>
            <td><?= esc($r['party_name'] ?? '') ?></td>
            <td><?= esc($r['cash_name'] ?? '') ?></td>
            <td>₹ <?= number_format((float) ($r['total_amount'] ?? 0), 2) ?></td>
            <td><?= esc($r['narration'] ?? '') ?></td>
          </tr>
        <?php endforeach; ?>
        <?php if (($data['rows'] ?? []) === []): ?>
          <tr><td colspan="7" class="muted cell-empty">No vouchers in range.</td></tr>
        <?php endif; ?>
        </tbody>
      </table></div>
    <?php endif; ?>
  </div>
</div>
<?= $this->endSection() ?>
