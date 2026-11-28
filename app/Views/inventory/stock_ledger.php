<?= $this->extend('layouts/portal') ?>

<?= $this->section('content') ?>
<?php
$n = static fn ($v) => rtrim(rtrim(number_format((float) $v, 3, '.', ''), '0'), '.') ?: '0';
?>
<div class="toolbar">
    <a class="btn <?= $tab === 'matrix' ? 'btn-primary' : 'btn-ghost' ?>" href="<?= site_url('stockLedger?tab=matrix') ?>"><i class="bi bi-grid-3x3-gap"></i> On-hand</a>
    <a class="btn <?= $tab === 'history' ? 'btn-primary' : 'btn-ghost' ?>" href="<?= site_url('stockLedger?tab=history') ?>"><i class="bi bi-clock-history"></i> Movements</a>
</div>

<form method="get" class="card-panel" style="margin-bottom:1rem" action="<?= site_url('stockLedger') ?>">
    <input type="hidden" name="tab" value="<?= esc($tab) ?>">
    <div class="form-grid">
        <div class="field"><label>Site</label>
            <select name="location_id"><option value="">All sites</option>
                <?php foreach ($locations as $id => $label): ?><option value="<?= $id ?>" <?= (int) ($f['location_id'] ?? 0) === (int) $id ? 'selected' : '' ?>><?= esc($label) ?></option><?php endforeach; ?>
            </select></div>
        <div class="field"><label>Item</label>
            <select name="item_id"><option value="">All items</option>
                <?php foreach ($items as $id => $label): ?><option value="<?= $id ?>" <?= (int) ($f['item_id'] ?? 0) === (int) $id ? 'selected' : '' ?>><?= esc($label) ?></option><?php endforeach; ?>
            </select></div>
        <?php if ($tab === 'matrix'): ?>
            <div class="field"><label>Project (sites + central)</label>
                <select name="project_id"><option value="">Any</option>
                    <?php foreach ($projects as $id => $label): ?><option value="<?= $id ?>" <?= (int) ($f['project_id'] ?? 0) === (int) $id ? 'selected' : '' ?>><?= esc($label) ?></option><?php endforeach; ?>
                </select></div>
            <div class="field"><label>Category</label>
                <select name="category"><option value="">All</option>
                    <?php foreach ($categories as $c): ?><option <?= ($f['category'] ?? '') === $c ? 'selected' : '' ?>><?= esc($c) ?></option><?php endforeach; ?>
                </select></div>
            <div class="field"><label>Search</label><input name="search" value="<?= esc($f['search'] ?? '') ?>" placeholder="Name or SKU"></div>
            <div class="field"><label style="margin-top:1.5rem"><input type="checkbox" name="hide_zero" value="1" style="width:auto;min-height:0" <?= ! empty($f['hide_zero']) ? 'checked' : '' ?>> Hide zero stock</label></div>
        <?php else: ?>
            <div class="field"><label>Movement type</label>
                <select name="movement_type"><option value="">All</option>
                    <?php foreach ($types as $t): ?><option value="<?= esc($t) ?>" <?= ($f['movement_type'] ?? '') === $t ? 'selected' : '' ?>><?= esc(str_replace('_', ' ', $t)) ?></option><?php endforeach; ?>
                </select></div>
            <?php
            $fromVal = $f['from'] ?? date('Y-m-01');
            $toVal   = $f['to'] ?? date('Y-m-d');
            ?>
            <div class="field" style="grid-column: span 2"><label>Date range</label>
                <input type="text" class="dr-range-input" data-date-range data-from="#sl-from" data-to="#sl-to"
                       data-start="<?= esc($fromVal) ?>" data-end="<?= esc($toVal) ?>"
                       value="<?= esc(date('d-m-Y', strtotime($fromVal)) . ' — ' . date('d-m-Y', strtotime($toVal))) ?>"
                       readonly aria-label="Date range" title="Date range (dd-mm-yyyy)" placeholder="dd-mm-yyyy — dd-mm-yyyy">
                <input type="hidden" name="from" id="sl-from" value="<?= esc($fromVal) ?>">
                <input type="hidden" name="to" id="sl-to" value="<?= esc($toVal) ?>">
            </div>
            <div class="field"><label>Rows</label>
                <select name="limit"><?php foreach ([100, 200, 500, 1000] as $l): ?><option value="<?= $l ?>" <?= (int) ($f['limit'] ?? 200) === $l ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select></div>
        <?php endif; ?>
    </div>
    <div class="toolbar" style="margin:1rem 0 0">
        <button class="btn btn-primary" type="submit"><i class="bi bi-funnel"></i> Apply</button>
        <a class="btn btn-ghost" href="<?= site_url('stockLedger?tab=' . $tab) ?>">Reset</a>
    </div>
</form>

<?php if ($tab === 'matrix'): ?>
<div class="card-panel">
    <div class="table-wrap">
        <table class="data">
            <thead>
            <tr>
                <th>SKU</th><th>Item</th><th>Unit</th>
                <?php foreach ($matrix['locations'] as $loc): ?><th style="text-align:right"><?= esc($loc->name) ?><?= (int) $loc->is_central === 1 ? ' ★' : '' ?></th><?php endforeach; ?>
                <th style="text-align:right">Total</th>
            </tr>
            </thead>
            <tbody>
            <?php if ($matrix['rows'] === []): ?>
                <tr><td colspan="<?= count($matrix['locations']) + 4 ?>" class="muted">No stock recorded for these filters.</td></tr>
            <?php endif; ?>
            <?php foreach ($matrix['rows'] as $row):
                $low = $row['reorder_level'] > 0 && $row['total'] <= $row['reorder_level']; ?>
                <tr>
                    <td><?= esc($row['sku']) ?></td>
                    <td><?= esc($row['name']) ?><?= $low ? ' <span class="badge badge-submitted">low</span>' : '' ?></td>
                    <td><?= esc($row['unit_code']) ?></td>
                    <?php foreach ($matrix['locations'] as $loc): $v = $row['by_location'][(int) $loc->id] ?? 0; ?>
                        <td style="text-align:right;<?= $v < 0 ? 'color:var(--danger)' : ($v == 0 ? 'color:var(--muted)' : '') ?>"><?= $n($v) ?></td>
                    <?php endforeach; ?>
                    <td style="text-align:right"><strong><?= $n($row['total']) ?></strong></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php else: ?>
<div class="card-panel">
    <div class="toolbar"><strong><?= count($history) ?> movement(s)</strong></div>
    <div class="table-wrap">
        <table class="data">
            <thead><tr><th>When</th><th>Site</th><th>Item</th><th>Unit</th><th>Type</th><th>Reference</th><th style="text-align:right">Change</th><th style="text-align:right">Balance</th><th style="text-align:right">Cost</th><th>By</th></tr></thead>
            <tbody>
            <?php if ($history === []): ?><tr><td colspan="10" class="muted">No movements found.</td></tr><?php endif; ?>
            <?php foreach ($history as $m): $in = (float) $m->qty_change > 0; ?>
                <tr>
                    <td><?= esc($m->created_at) ?></td>
                    <td><?= esc($m->location_name) ?></td>
                    <td><?= esc(($m->sku ? $m->sku . ' — ' : '') . $m->item_name) ?></td>
                    <td><?= esc($m->unit_code) ?></td>
                    <td><?= esc(str_replace('_', ' ', $m->movement_type)) ?></td>
                    <td><?= esc(trim(($m->reference_type ?? '') . ' #' . ($m->reference_id ?? ''))) ?></td>
                    <td style="text-align:right;color:<?= $in ? 'var(--success)' : 'var(--danger)' ?>"><?= $in ? '+' : '' ?><?= $n($m->qty_change) ?></td>
                    <td style="text-align:right"><?= $n($m->balance_after) ?></td>
                    <td style="text-align:right">₹ <?= number_format((float) $m->unit_cost, 2) ?></td>
                    <td><?= esc($m->user_name) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php endif; ?>
<?= $this->endSection() ?>
