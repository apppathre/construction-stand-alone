<?php
$rows = $payload ?? [];
$n = static fn ($v) => rtrim(rtrim(number_format((float) $v, 3, '.', ''), '0'), '.') ?: '0';
?>
<?php
$compose = ! empty($widget['compose']);
$wide    = ! empty($widget['wide']);
$style   = $compose ? '' : 'grid-column:span ' . (int) ($widget['dash_width'] ?? 12);
?>
<div class="card-panel dash-widget<?= $wide ? ' is-wide' : '' ?>"<?= $style !== '' ? ' style="' . esc($style, 'attr') . '"' : '' ?> data-wide="<?= $wide ? '1' : '0' ?>">
    <div class="dash-panel__head">
        <span class="dash-panel__ico" aria-hidden="true"><i class="bi <?= esc($widget['icon'] ?? 'bi-clock-history') ?>"></i></span>
        <h3 class="dash-panel__title"><?= esc($widget['label'] ?? 'Stock movements') ?></h3>
        <a class="btn btn-ghost dash-panel__action" href="<?= site_url('stockLedger?tab=history') ?>"><i class="bi bi-journal-text"></i> Full ledger</a>
    </div>
    <div class="dash-panel__body">
        <?php if ($rows === []): ?>
            <div class="dash-panel__empty"><i class="bi bi-clock-history"></i><span>No stock movements yet.</span></div>
        <?php else: ?>
            <div class="table-wrap"><table class="data">
                <thead><tr><th>When</th><th>Site</th><th>Item</th><th>Type</th><th style="text-align:right">Change</th></tr></thead>
                <tbody>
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
        <?php endif; ?>
    </div>
</div>
