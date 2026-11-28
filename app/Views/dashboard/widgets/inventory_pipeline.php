<?php
$rows = $payload ?? [];
$max  = 1;
foreach ($rows as $r) {
    $max = max($max, (int) ($r['count'] ?? 0));
}
$icons = [
    'Open POs'              => 'bi-cart-plus',
    'In-transit transfers'  => 'bi-truck',
    'Issues this week'      => 'bi-box-arrow-up',
    'Returns this week'     => 'bi-arrow-return-left',
];
?>
<?php
$compose = ! empty($widget['compose']);
$wide    = ! empty($widget['wide']);
$style   = $compose ? '' : 'grid-column:span ' . (int) ($widget['dash_width'] ?? 4);
?>
<div class="card-panel dash-widget<?= $wide ? ' is-wide' : '' ?>"<?= $style !== '' ? ' style="' . esc($style, 'attr') . '"' : '' ?> data-wide="<?= $wide ? '1' : '0' ?>">
    <div class="dash-panel__head">
        <span class="dash-panel__ico" aria-hidden="true"><i class="bi <?= esc($widget['icon'] ?? 'bi-diagram-3') ?>"></i></span>
        <h3 class="dash-panel__title"><?= esc($widget['label'] ?? 'Inventory pipeline') ?></h3>
        <a class="btn btn-ghost dash-panel__action" href="<?= site_url('stockLedger') ?>"><i class="bi bi-journal-text"></i> Stock</a>
    </div>
    <div class="dash-panel__body">
        <?php if ($rows === []): ?>
            <div class="dash-panel__empty"><i class="bi bi-inbox"></i><span>No inventory activity yet.</span></div>
        <?php endif; ?>
        <?php foreach ($rows as $r):
            $n    = (int) ($r['count'] ?? 0);
            $pct  = $max > 0 ? round(($n / $max) * 100) : 0;
            $lab  = (string) ($r['label'] ?? '');
            $ico  = $icons[$lab] ?? 'bi-circle';
            ?>
            <div class="dash-pipe-row">
                <div class="dash-pipe-row__top">
                    <a href="<?= esc($r['url'] ?? '#') ?>"><i class="bi <?= esc($ico) ?>"></i> <?= esc($lab) ?></a>
                    <strong><?= $n ?></strong>
                </div>
                <div class="progress"><span style="width:<?= $pct ?>%"></span></div>
            </div>
        <?php endforeach; ?>
    </div>
</div>
