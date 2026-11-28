<?php foreach (($items ?? []) as $node): ?>
    <?php
    $ico = trim((string) ($node['icon'] ?? 'bi-circle'));
    $ico = preg_replace('/^bi\s+bi-/', 'bi-', $ico) ?: $ico;
    $ico = preg_replace('/^bi\s+/', 'bi-', $ico) ?: $ico;
    if ($ico !== '' && strpos($ico, 'bi-') !== 0) {
        $ico = 'bi-' . ltrim($ico, '-');
    }
    if ($ico === '') {
        $ico = 'bi-circle';
    }
    ?>
    <?php if (! empty($node['children'])): ?>
        <div class="side-group <?= (! empty($node['open']) || ! empty($node['active'])) ? 'is-open' : '' ?>">
            <button type="button" class="side-group-toggle <?= ! empty($node['active']) ? 'is-active' : '' ?>" data-side-toggle>
                <span class="side-ico"><i class="bi <?= esc($ico) ?>"></i></span>
                <span class="side-label"><?= esc($node['label'] ?? '') ?></span>
                <i class="bi bi-chevron-down side-caret"></i>
            </button>
            <div class="side-sub">
                <?= view('partials/side_nav_tree', ['items' => $node['children']]) ?>
            </div>
        </div>
    <?php else: ?>
        <a href="<?= esc($node['url'] ?? '#') ?>" class="side-link <?= ! empty($node['active']) ? 'is-active' : '' ?>">
            <span class="side-ico"><i class="bi <?= esc($ico) ?>"></i></span>
            <span class="side-label"><?= esc($node['label'] ?? '') ?></span>
        </a>
    <?php endif; ?>
<?php endforeach; ?>
