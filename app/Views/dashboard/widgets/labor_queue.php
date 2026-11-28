<?php $rows = $payload ?? []; ?>
<?php
$compose = ! empty($widget['compose']);
$wide    = ! empty($widget['wide']);
$style   = $compose ? '' : 'grid-column:span ' . (int) ($widget['dash_width'] ?? 4);
?>
<div class="card-panel dash-widget<?= $wide ? ' is-wide' : '' ?>"<?= $style !== '' ? ' style="' . esc($style, 'attr') . '"' : '' ?> data-wide="<?= $wide ? '1' : '0' ?>">
    <div class="dash-panel__head">
        <span class="dash-panel__ico" aria-hidden="true"><i class="bi <?= esc($widget['icon'] ?? 'bi-clipboard-check') ?>"></i></span>
        <h3 class="dash-panel__title"><?= esc($widget['label'] ?? 'Labor approval') ?></h3>
        <a class="btn btn-ghost dash-panel__action" href="<?= site_url('laborKhata') ?>"><i class="bi bi-journal-check"></i> Khata</a>
    </div>
    <div class="dash-panel__body">
        <?php if ($rows === []): ?>
            <div class="dash-panel__empty"><i class="bi bi-emoji-smile"></i><span>Nothing awaiting approval.</span></div>
        <?php else: ?>
            <ul class="dash-feed">
                <?php foreach ($rows as $r):
                    $kind = (string) ($r['kind'] ?? '');
                    $badgeClass = strcasecmp($kind, 'Muster') === 0 ? 'badge badge--muster' : 'badge';
                    ?>
                    <li>
                        <div class="dash-feed__main">
                            <span class="<?= esc($badgeClass, 'attr') ?>"><?= esc($kind) ?></span>
                            <strong><?= esc($r['who'] ?? '') ?></strong>
                            <span class="muted">· <?= esc($r['project'] ?? '') ?></span>
                        </div>
                        <div class="dash-feed__meta">
                            <span><i class="bi bi-calendar3"></i> <?= esc($r['period'] ?? '') ?></span>
                            <a href="<?= esc($r['url'] ?? '#') ?>">Review <i class="bi bi-arrow-right-short"></i></a>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </div>
</div>
