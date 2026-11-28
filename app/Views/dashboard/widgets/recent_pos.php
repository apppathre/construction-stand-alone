<?php $rows = $payload ?? []; ?>
<?php
$compose = ! empty($widget['compose']);
$wide    = ! empty($widget['wide']);
$style   = $compose ? '' : 'grid-column:span ' . (int) ($widget['dash_width'] ?? 6);
?>
<div class="card-panel dash-widget<?= $wide ? ' is-wide' : '' ?>"<?= $style !== '' ? ' style="' . esc($style, 'attr') . '"' : '' ?> data-wide="<?= $wide ? '1' : '0' ?>">
    <div class="dash-panel__head">
        <span class="dash-panel__ico" aria-hidden="true"><i class="bi <?= esc($widget['icon'] ?? 'bi-cart') ?>"></i></span>
        <h3 class="dash-panel__title"><?= esc($widget['label'] ?? 'Purchase orders') ?></h3>
        <a class="btn btn-ghost dash-panel__action" href="<?= site_url('purchaseOrder') ?>"><i class="bi bi-cart-check"></i> View all</a>
    </div>
    <div class="dash-panel__body">
        <?php if ($rows === []): ?>
            <div class="dash-panel__empty"><i class="bi bi-cart-x"></i><span>No open purchase orders.</span></div>
        <?php else: ?>
            <div class="table-wrap"><table class="data">
                <thead><tr><th>PO</th><th>Vendor</th><th>Total</th><th>Status</th></tr></thead>
                <tbody>
                <?php foreach ($rows as $po): ?>
                    <tr>
                        <td><?= esc($po['po_number']) ?><br><small class="muted"><?= esc($po['po_date']) ?></small></td>
                        <td><?= esc($po['vendor_name']) ?></td>
                        <td>₹ <?= number_format((float) $po['total_amount'], 2) ?></td>
                        <td><span class="badge badge-<?= esc(strtolower($po['status']), 'attr') ?>"><?= esc($po['status']) ?></span></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table></div>
        <?php endif; ?>
    </div>
</div>
