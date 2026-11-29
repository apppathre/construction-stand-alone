<?= $this->extend('layouts/portal') ?>

<?= $this->section('content') ?>
<?php
$report = $report ?? '';
$data   = $data ?? [];
$ok     = ! empty($data['ok']);
$f      = $f ?? [];
$n      = static fn ($v, int $d = 3) => rtrim(rtrim(number_format((float) $v, $d, '.', ''), '0'), '.') ?: '0';
$money  = static fn ($v) => number_format((float) $v, 2);
?>
<div class="card-panel">
    <form method="get" class="toolbar" style="gap:.5rem;flex-wrap:wrap;margin-bottom:1rem">
        <input type="text" class="dr-range-input" data-date-range data-from="#inv-rpt-from" data-to="#inv-rpt-to"
               data-start="<?= esc($from) ?>" data-end="<?= esc($to) ?>"
               value="<?= esc(date('d-m-Y', strtotime($from)) . ' — ' . date('d-m-Y', strtotime($to))) ?>"
               readonly aria-label="Date range" title="Date range (dd-mm-yyyy)" placeholder="dd-mm-yyyy — dd-mm-yyyy">
        <input type="hidden" name="from" id="inv-rpt-from" value="<?= esc($from) ?>">
        <input type="hidden" name="to" id="inv-rpt-to" value="<?= esc($to) ?>">

        <select name="location_id" aria-label="Site">
            <option value="">All sites</option>
            <?php foreach ($locations ?? [] as $id => $label): ?>
                <option value="<?= (int) $id ?>" <?= (int) ($f['location_id'] ?? 0) === (int) $id ? 'selected' : '' ?>><?= esc($label) ?></option>
            <?php endforeach; ?>
        </select>

        <?php if (in_array($report, ['valuation', 'consumption', 'purchaseRegister', 'issueRegister'], true)): ?>
            <select name="project_id" aria-label="Project">
                <option value="">All projects</option>
                <?php foreach ($projects ?? [] as $id => $label): ?>
                    <option value="<?= (int) $id ?>" <?= (int) ($f['project_id'] ?? 0) === (int) $id ? 'selected' : '' ?>><?= esc($label) ?></option>
                <?php endforeach; ?>
            </select>
        <?php endif; ?>

        <?php if (in_array($report, ['valuation', 'consumption'], true)): ?>
            <select name="item_id" aria-label="Item">
                <option value="">All items</option>
                <?php foreach ($items ?? [] as $id => $label): ?>
                    <option value="<?= (int) $id ?>" <?= (int) ($f['item_id'] ?? 0) === (int) $id ? 'selected' : '' ?>><?= esc($label) ?></option>
                <?php endforeach; ?>
            </select>
        <?php endif; ?>

        <?php if ($report === 'valuation' && ($categories ?? []) !== []): ?>
            <select name="category" aria-label="Category">
                <option value="">All categories</option>
                <?php foreach ($categories as $cat): ?>
                    <option value="<?= esc($cat) ?>" <?= ($f['category'] ?? '') === $cat ? 'selected' : '' ?>><?= esc($cat) ?></option>
                <?php endforeach; ?>
            </select>
        <?php endif; ?>

        <?php if ($report === 'purchaseRegister'): ?>
            <select name="vendor_id" aria-label="Vendor">
                <option value="">All vendors</option>
                <?php foreach ($vendors ?? [] as $id => $label): ?>
                    <option value="<?= (int) $id ?>" <?= (int) ($f['vendor_id'] ?? 0) === (int) $id ? 'selected' : '' ?>><?= esc($label) ?></option>
                <?php endforeach; ?>
            </select>
        <?php endif; ?>

        <?php if ($report === 'issueRegister' && ($contractors ?? []) !== []): ?>
            <select name="contractor_id" aria-label="Contractor">
                <option value="">All contractors</option>
                <?php foreach ($contractors as $id => $label): ?>
                    <option value="<?= (int) $id ?>" <?= (int) ($f['contractor_id'] ?? 0) === (int) $id ? 'selected' : '' ?>><?= esc($label) ?></option>
                <?php endforeach; ?>
            </select>
        <?php endif; ?>

        <?php if ($report === 'consumption'): ?>
            <label class="muted" style="display:inline-flex;align-items:center;gap:.35rem">
                <input type="checkbox" name="include_sales" value="1" <?= ! empty($f['include_sales']) ? 'checked' : '' ?>> Include sales out
            </label>
        <?php endif; ?>

        <button type="submit" class="btn btn-primary"><i class="bi bi-search"></i> Run</button>
        <?php if ($report === 'valuation'): ?>
            <span class="muted" style="font-size:.82rem">As-of date uses the range end (To).</span>
        <?php endif; ?>
    </form>

    <?php if (! $ok): ?>
        <div class="alert alert-warn"><?= esc($data['message'] ?? 'Could not run report.') ?></div>
    <?php elseif ($report === 'valuation'): ?>
        <p class="muted">Total qty <?= $n($data['totals']['qty'] ?? 0) ?> · Value ₹ <?= $money($data['totals']['value'] ?? 0) ?></p>
        <div class="table-wrap"><table class="data list-cardable">
            <thead><tr><th>Site</th><th>SKU</th><th>Item</th><th>Unit</th><th style="text-align:right">Qty</th><th style="text-align:right">Avg cost</th><th style="text-align:right">Value</th></tr></thead>
            <tbody>
            <?php if (($data['rows'] ?? []) === []): ?><tr><td colspan="7" class="muted">No stock for these filters.</td></tr><?php endif; ?>
            <?php foreach ($data['rows'] ?? [] as $r): ?>
                <tr>
                    <td><?= esc($r['location']) ?></td>
                    <td><?= esc($r['sku']) ?></td>
                    <td><?= esc($r['item']) ?></td>
                    <td><?= esc($r['unit_code']) ?></td>
                    <td style="text-align:right"><?= $n($r['qty']) ?></td>
                    <td style="text-align:right"><?= $money($r['avg_cost']) ?></td>
                    <td style="text-align:right"><?= $money($r['value']) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>

    <?php elseif ($report === 'consumption'): ?>
        <p class="muted">Total issued qty <?= $n($data['totals']['qty'] ?? 0) ?></p>
        <div class="table-wrap"><table class="data list-cardable">
            <thead><tr><th>Site</th><th>SKU</th><th>Item</th><th>Unit</th><th>Type</th><th style="text-align:right">Qty</th></tr></thead>
            <tbody>
            <?php if (($data['rows'] ?? []) === []): ?><tr><td colspan="6" class="muted">No consumption in this range.</td></tr><?php endif; ?>
            <?php foreach ($data['rows'] ?? [] as $r): ?>
                <tr>
                    <td><?= esc($r['location']) ?></td>
                    <td><?= esc($r['sku']) ?></td>
                    <td><?= esc($r['item']) ?></td>
                    <td><?= esc($r['unit_code']) ?></td>
                    <td><?= esc(str_replace('_', ' ', $r['type'])) ?></td>
                    <td style="text-align:right"><?= $n($r['qty']) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>

    <?php elseif ($report === 'purchaseRegister'): ?>
        <div class="table-wrap"><table class="data list-cardable">
            <thead><tr><th>Date</th><th>GRN</th><th>PO</th><th>Vendor</th><th>Site</th><th>Challan</th><th>Status</th><th style="text-align:right">Qty</th></tr></thead>
            <tbody>
            <?php if (($data['rows'] ?? []) === []): ?><tr><td colspan="8" class="muted">No posted GRNs in this range.</td></tr><?php endif; ?>
            <?php foreach ($data['rows'] ?? [] as $r): ?>
                <tr>
                    <td><?= esc($r['date']) ?></td>
                    <td><?= esc($r['grn_number']) ?></td>
                    <td><?= esc($r['po_number']) ?></td>
                    <td><?= esc($r['vendor']) ?></td>
                    <td><?= esc($r['location']) ?></td>
                    <td><?= esc($r['challan_no']) ?></td>
                    <td><span class="badge badge-<?= esc(strtolower($r['status']), 'attr') ?>"><?= esc($r['status']) ?></span></td>
                    <td style="text-align:right"><?= $n($r['qty']) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>

    <?php elseif ($report === 'issueRegister'): ?>
        <div class="table-wrap"><table class="data list-cardable">
            <thead><tr><th>Date</th><th>Issue</th><th>Project</th><th>From site</th><th>Issued to</th><th>Status</th><th style="text-align:right">Qty</th></tr></thead>
            <tbody>
            <?php if (($data['rows'] ?? []) === []): ?><tr><td colspan="7" class="muted">No issues in this range.</td></tr><?php endif; ?>
            <?php foreach ($data['rows'] ?? [] as $r): ?>
                <tr>
                    <td><?= esc($r['date']) ?></td>
                    <td><?= esc($r['issue_no']) ?></td>
                    <td><?= esc($r['project']) ?></td>
                    <td><?= esc($r['location']) ?></td>
                    <td><?= esc($r['issued_to']) ?></td>
                    <td><span class="badge badge-<?= esc(strtolower($r['status']), 'attr') ?>"><?= esc($r['status']) ?></span></td>
                    <td style="text-align:right"><?= $n($r['qty']) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>

    <?php elseif ($report === 'inTransit'): ?>
        <div class="table-wrap"><table class="data list-cardable">
            <thead><tr><th>Kind</th><th>Document</th><th>Date</th><th>From</th><th>To</th><th>Status</th><th style="text-align:right">Age (days)</th></tr></thead>
            <tbody>
            <?php if (($data['rows'] ?? []) === []): ?><tr><td colspan="7" class="muted">Nothing in transit for these filters.</td></tr><?php endif; ?>
            <?php foreach ($data['rows'] ?? [] as $r): ?>
                <tr>
                    <td><?= esc($r['kind']) ?></td>
                    <td><a href="<?= esc($r['url']) ?>"><?= esc($r['doc_no']) ?></a></td>
                    <td><?= esc($r['doc_date']) ?></td>
                    <td><?= esc($r['from']) ?></td>
                    <td><?= esc($r['to']) ?></td>
                    <td><span class="badge badge-transit"><?= esc($r['status']) ?></span></td>
                    <td style="text-align:right"><?= (int) $r['age_days'] ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
    <?php endif; ?>
</div>
<?= $this->endSection() ?>
