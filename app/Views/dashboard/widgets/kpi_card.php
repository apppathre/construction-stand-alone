<?php
$code  = (string) ($widget['code'] ?? '');
$label = (string) ($widget['label'] ?? '');
$icon  = (string) ($widget['icon'] ?? 'bi-bar-chart');
$value = (string) ($widget['value'] ?? '');
$hint  = (string) ($widget['hint'] ?? '');
$url   = (string) ($widget['url'] ?? '#');
$lazy  = ! empty($widget['lazy']);
$compose = ! empty($widget['compose']);
$width   = (int) ($widget['dash_width'] ?? 3);
$tone    = match (true) {
    str_contains($code, 'low_stock') || str_contains($code, 'pending') => 'kpi--warn',
    str_contains($code, 'labor') || str_contains($code, 'today')       => 'kpi--labor',
    str_contains($code, 'project') || str_contains($code, 'active')     => 'kpi--project',
    str_contains($code, 'stock') || str_contains($code, 'transit') || str_contains($code, 'pos') => 'kpi--ok',
    default => '',
};
$spanStyle = $compose ? '' : 'grid-column:span ' . max(3, $width);
?>
<a class="kpi dash-widget <?= esc($tone, 'attr') ?><?= $lazy ? ' is-lazy' : '' ?>"
   href="<?= esc($url) ?>"
   data-widget-code="<?= esc($code, 'attr') ?>"
   data-endpoint="<?= esc((string) ($widget['data_endpoint'] ?? ''), 'attr') ?>"
   <?= $spanStyle !== '' ? 'style="' . esc($spanStyle, 'attr') . '"' : '' ?>>
    <div class="kpi__head">
        <p class="kpi__label"><?= esc($label) ?></p>
        <span class="kpi__ico" aria-hidden="true"><i class="bi <?= esc($icon) ?>"></i></span>
    </div>
    <div class="kpi__value" data-kpi-value><?= $lazy ? '…' : esc($value) ?></div>
    <div class="kpi__hint" data-kpi-hint><?= esc($hint) ?></div>
</a>
