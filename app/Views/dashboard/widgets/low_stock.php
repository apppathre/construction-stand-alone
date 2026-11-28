<?php
$rows = $payload ?? [];
$n    = static fn ($v) => rtrim(rtrim(number_format((float) $v, 3, '.', ''), '0'), '.') ?: '0';
?>
<?php
$compose = ! empty($widget['compose']);
$wide    = ! empty($widget['wide']);
$style   = $compose ? '' : 'grid-column:span ' . (int) ($widget['dash_width'] ?? 4);
?>
<div class="card-panel dash-widget dash-low<?= $wide ? ' is-wide' : '' ?>"<?= $style !== '' ? ' style="' . esc($style, 'attr') . '"' : '' ?> data-wide="<?= $wide ? '1' : '0' ?>">
    <div class="dash-panel__head">
        <span class="dash-panel__ico" aria-hidden="true"><i class="bi <?= esc($widget['icon'] ?? 'bi-box-seam') ?>"></i></span>
        <h3 class="dash-panel__title"><?= esc($widget['label'] ?? 'Low stock') ?></h3>
        <a class="btn btn-ghost dash-panel__action" href="<?= site_url('stockLedger') ?>"><i class="bi bi-box-seam"></i> Ledger</a>
    </div>
    <div class="dash-panel__body">
        <?php if ($rows === []): ?>
            <div class="dash-panel__empty"><i class="bi bi-check2-circle"></i><span>No items below reorder level.</span></div>
        <?php else: ?>
            <div class="table-wrap"><table class="data">
                <thead><tr><th>Item</th><th>Unit</th><th style="text-align:right">On hand</th><th style="text-align:right">Reorder</th></tr></thead>
                <tbody>
                <?php foreach ($rows as $r): ?>
                    <tr>
                        <td>
                            <strong><?= esc($r['name'] ?? '') ?></strong>
                            <?php if (! empty($r['sku'])): ?><div class="muted" style="font-size:.75rem"><?= esc($r['sku']) ?></div><?php endif; ?>
                        </td>
                        <td><?= esc($r['unit_code'] ?? '') ?></td>
                        <td class="qty-low" style="text-align:right"><?= $n($r['on_hand'] ?? 0) ?></td>
                        <td style="text-align:right"><?= $n($r['reorder_level'] ?? 0) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table></div>
        <?php endif; ?>
    </div>
</div>
