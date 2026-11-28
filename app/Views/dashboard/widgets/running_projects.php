<?php
$rows   = $payload ?? [];
$labels = ['ACTIVE' => 'Active', 'ON_HOLD' => 'On hold', 'PLANNING' => 'Planning', 'COMPLETED' => 'Completed'];
?>
<?php
$compose = ! empty($widget['compose']);
$wide    = ! empty($widget['wide']);
$style   = $compose ? '' : 'grid-column:span ' . (int) ($widget['dash_width'] ?? 8);
?>
<div class="card-panel dash-widget<?= $wide ? ' is-wide' : '' ?>"<?= $style !== '' ? ' style="' . esc($style, 'attr') . '"' : '' ?> data-wide="<?= $wide ? '1' : '0' ?>">
    <div class="dash-panel__head">
        <span class="dash-panel__ico" aria-hidden="true"><i class="bi <?= esc($widget['icon'] ?? 'bi-building-gear') ?>"></i></span>
        <h3 class="dash-panel__title"><?= esc($widget['label'] ?? 'Running projects') ?></h3>
        <a class="btn btn-ghost dash-panel__action" href="<?= site_url('projects') ?>"><i class="bi bi-building"></i> Projects</a>
    </div>
    <div class="dash-panel__body">
        <?php if ($rows === []): ?>
            <div class="dash-panel__empty"><i class="bi bi-building-slash"></i><span>No active or on-hold projects.</span></div>
        <?php else: ?>
            <?php foreach ($rows as $p):
                $status = (string) ($p['status'] ?? '');
                $pct    = max(0, min(100, (float) ($p['progress'] ?? 0)));
                $badge  = $status === 'ON_HOLD' ? 'badge badge--hold' : 'badge';
                ?>
                <div class="dash-proj-row">
                    <div class="dash-proj-row__top">
                        <div>
                            <a href="<?= site_url('projects') ?>"><strong><?= esc($p['name'] ?? '') ?></strong></a>
                            <?php if (! empty($p['code'])): ?><span class="muted"> · <?= esc($p['code']) ?></span><?php endif; ?>
                            <span class="<?= esc($badge, 'attr') ?>"><?= esc($labels[$status] ?? $status) ?></span>
                        </div>
                        <div class="muted" style="font-size:.82rem;white-space:nowrap">
                            <i class="bi bi-hammer"></i> <?= (int) ($p['open_wos'] ?? 0) ?> WO
                            · <?= round($pct, 1) ?>%
                        </div>
                    </div>
                    <div class="progress"><span style="width:<?= $pct ?>%"></span></div>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</div>
