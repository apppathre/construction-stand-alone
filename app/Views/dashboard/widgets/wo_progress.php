<?php $rows = $payload ?? []; ?>
<?php
$compose = ! empty($widget['compose']);
$wide    = ! empty($widget['wide']);
$style   = $compose ? '' : 'grid-column:span ' . (int) ($widget['dash_width'] ?? 6);
?>
<div class="card-panel dash-widget<?= $wide ? ' is-wide' : '' ?>"<?= $style !== '' ? ' style="' . esc($style, 'attr') . '"' : '' ?> data-wide="<?= $wide ? '1' : '0' ?>">
    <div class="dash-panel__head">
        <span class="dash-panel__ico" aria-hidden="true"><i class="bi <?= esc($widget['icon'] ?? 'bi-bar-chart-steps') ?>"></i></span>
        <h3 class="dash-panel__title"><?= esc($widget['label'] ?? 'Work orders') ?></h3>
        <a class="btn btn-ghost dash-panel__action" href="<?= site_url('workProgress') ?>"><i class="bi bi-clipboard-data"></i> Log</a>
    </div>
    <div class="dash-panel__body">
        <?php if ($rows === []): ?>
            <div class="dash-panel__empty"><i class="bi bi-hammer"></i><span>No open work orders.</span></div>
        <?php endif; ?>
        <?php foreach ($rows as $w):
            $pct = max(0, min(100, (float) ($w['progress'] ?? 0)));
            ?>
            <div class="dash-proj-row">
                <div class="dash-proj-row__top">
                    <span>
                        <strong><?= esc($w['wo_number']) ?></strong>
                        · <?= esc($w['contractor_name']) ?>
                        <span class="muted">(<?= esc($w['project_name']) ?>)</span>
                    </span>
                    <span><?= round((float) $w['progress'], 1) ?>%</span>
                </div>
                <div class="progress"><span style="width:<?= $pct ?>%"></span></div>
            </div>
        <?php endforeach; ?>
    </div>
</div>
