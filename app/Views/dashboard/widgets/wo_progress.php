<?php $rows = $payload ?? []; ?>
<div class="card-panel dash-widget" style="grid-column:span <?= (int) ($widget['dash_width'] ?? 6) ?>">
    <div class="toolbar"><strong><i class="bi <?= esc($widget['icon'] ?? 'bi-bar-chart-steps') ?>"></i> <?= esc($widget['label'] ?? 'Work orders') ?></strong>
        <span style="flex:1"></span><a class="btn btn-ghost" href="<?= site_url('workProgress') ?>">Log progress</a></div>
    <?php if ($rows === []): ?><p class="muted">No open work orders.</p><?php endif; ?>
    <?php foreach ($rows as $w): ?>
        <div style="margin:.6rem 0">
            <div style="display:flex;justify-content:space-between;gap:.5rem">
                <span><strong><?= esc($w['wo_number']) ?></strong> · <?= esc($w['contractor_name']) ?>
                    <span class="muted">(<?= esc($w['project_name']) ?>)</span></span>
                <span><?= round((float) $w['progress'], 1) ?>%</span>
            </div>
            <div class="progress"><span style="width:<?= max(0, min(100, (float) $w['progress'])) ?>%"></span></div>
        </div>
    <?php endforeach; ?>
</div>
