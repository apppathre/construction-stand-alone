<?php
$code  = (string) ($widget['code'] ?? '');
$label = (string) ($widget['label'] ?? '');
$icon  = (string) ($widget['icon'] ?? 'bi-bar-chart');
$value = (string) ($widget['value'] ?? '');
$hint  = (string) ($widget['hint'] ?? '');
$url   = (string) ($widget['url'] ?? '#');
$lazy  = ! empty($widget['lazy']);
?>
<a class="kpi dash-widget<?= $lazy ? ' is-lazy' : '' ?>"
   href="<?= esc($url) ?>"
   data-widget-code="<?= esc($code, 'attr') ?>"
   data-endpoint="<?= esc((string) ($widget['data_endpoint'] ?? ''), 'attr') ?>"
   style="text-decoration:none;color:inherit;display:block;grid-column:span <?= (int) ($widget['dash_width'] ?? 3) ?>">
    <div class="kpi__label"><i class="bi <?= esc($icon) ?>"></i> <?= esc($label) ?></div>
    <div class="kpi__value" data-kpi-value><?= $lazy ? '…' : esc($value) ?></div>
    <div class="muted" style="font-size:.78rem;margin-top:.15rem" data-kpi-hint><?= esc($hint) ?></div>
</a>
