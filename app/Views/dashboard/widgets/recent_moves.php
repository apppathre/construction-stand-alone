<?php
$rows = $payload ?? [];
$n = static fn ($v) => rtrim(rtrim(number_format((float) $v, 3, '.', ''), '0'), '.') ?: '0';
?>
<div class="card-panel dash-widget" style="grid-column:span <?= (int) ($widget['dash_width'] ?? 12) ?>">
    <div class="toolbar"><strong><i class="bi <?= esc($widget['icon'] ?? 'bi-clock-history') ?>"></i> <?= esc($widget['label'] ?? 'Stock movements') ?></strong>
        <span style="flex:1"></span><a class="btn btn-ghost" href="<?= site_url('stockLedger?tab=history') ?>">Full ledger</a></div>
    <div class="table-wrap"><table class="data">
        <thead><tr><th>When</th><th>Site</th><th>Item</th><th>Type</th><th style="text-align:right">Change</th></tr></thead>
        <tbody>
        <?php if ($rows === []): ?><tr><td colspan="5" class="muted">No stock movements yet.</td></tr><?php endif; ?>
        <?php foreach ($rows as $m): $in = (float) $m['qty_change'] > 0; ?>
            <tr>
                <td><?= esc($m['created_at']) ?></td>
                <td><?= esc($m['location_name']) ?></td>
                <td><?= esc($m['item_name']) ?></td>
                <td><?= esc(str_replace('_', ' ', $m['movement_type'])) ?></td>
                <td style="text-align:right;color:<?= $in ? 'var(--success)' : 'var(--danger)' ?>"><?= $in ? '+' : '' ?><?= $n($m['qty_change']) ?> <?= esc($m['unit_code']) ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
</div>
