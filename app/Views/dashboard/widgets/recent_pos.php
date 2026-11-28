<?php $rows = $payload ?? []; ?>
<div class="card-panel dash-widget" style="grid-column:span <?= (int) ($widget['dash_width'] ?? 6) ?>">
    <div class="toolbar"><strong><i class="bi <?= esc($widget['icon'] ?? 'bi-cart') ?>"></i> <?= esc($widget['label'] ?? 'Purchase orders') ?></strong>
        <span style="flex:1"></span><a class="btn btn-ghost" href="<?= site_url('purchaseOrder') ?>">View all</a></div>
    <div class="table-wrap"><table class="data">
        <thead><tr><th>PO</th><th>Vendor</th><th>Total</th><th>Status</th></tr></thead>
        <tbody>
        <?php if ($rows === []): ?><tr><td colspan="4" class="muted">No open purchase orders.</td></tr><?php endif; ?>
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
</div>
