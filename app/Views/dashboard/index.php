<?= $this->extend('layouts/portal') ?>

<?= $this->section('head') ?>
<link rel="stylesheet" href="<?= base_url('assets/css/dash-board.css') ?>?v=<?= @filemtime(FCPATH . 'assets/css/dash-board.css') ?>">
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<?php
$widgets = $widgets ?? [];
$userName = trim((string) ($userName ?? session('user_name') ?? 'there'));
$hour = (int) date('G');
$greet = $hour < 12 ? 'Good morning' : ($hour < 17 ? 'Good afternoon' : 'Good evening');

$sections = [
    'inventory' => [
        'title' => 'Inventory',
        'icon'  => 'bi-box-seam',
        'kpis'  => ['kpi_pending_pos', 'kpi_in_transit', 'kpi_low_stock', 'kpi_stock_movements'],
        'lists' => ['list_inventory_pipeline', 'list_low_stock', 'list_recent_pos', 'list_recent_moves'],
    ],
    'labor' => [
        'title' => 'Labor',
        'icon'  => 'bi-people',
        'kpis'  => ['kpi_open_wos', 'kpi_labor_due', 'kpi_labor_pending', 'kpi_labor_today'],
        'lists' => ['list_labor_queue'],
    ],
    'projects' => [
        'title' => 'Running projects',
        'icon'  => 'bi-building',
        'kpis'  => ['kpi_active_projects'],
        'lists' => ['list_project_pipeline', 'list_wo_progress', 'list_running_projects'],
    ],
];

$byCode = [];
foreach ($widgets as $w) {
    $byCode[(string) ($w['code'] ?? '')] = $w;
}

$wideCodes = ['list_recent_moves', 'list_running_projects'];

$alertCodes = ['kpi_low_stock', 'kpi_labor_pending', 'kpi_in_transit', 'kpi_open_wos'];
$alerts = [];
foreach ($alertCodes as $code) {
    if (! isset($byCode[$code])) {
        continue;
    }
    $w = $byCode[$code];
    $alerts[] = [
        'label' => (string) ($w['label'] ?? ''),
        'value' => (string) ($w['value'] ?? '0'),
        'icon'  => (string) ($w['icon'] ?? 'bi-bell'),
        'url'   => (string) ($w['url'] ?? '#'),
        'code'  => $code,
    ];
}

$renderWidget = static function (array $widget, bool $compose = true) use ($wideCodes): void {
    $view = (string) ($widget['view'] ?? '');
    if ($view === '' || ! is_file(APPPATH . 'Views/' . $view . '.php')) {
        return;
    }
    $code = (string) ($widget['code'] ?? '');
    if ($compose) {
        $widget['dash_width'] = 12; // ignored by section CSS; keeps markup valid
        $widget['compose']    = true;
        $widget['wide']       = in_array($code, $wideCodes, true);
    }
    echo view($view, [
        'widget'  => $widget,
        'payload' => $widget['payload'] ?? [],
    ]);
};

if ($widgets === []):
?>
<div class="dash-empty">
    <div class="dash-empty__ico" aria-hidden="true"><i class="bi bi-grid-1x2"></i></div>
    <p class="muted">No dashboard widgets are enabled for your role.</p>
    <p><a href="<?= site_url('myDashboardLayout') ?>">Customize layout</a>
        · Ask an admin to assign widgets under <a href="<?= site_url('widgets') ?>">Dashboard widgets</a>.</p>
</div>
<?php else: ?>
<div class="dash-board" id="dashGrid">
    <section class="dash-hero dash-widget">
        <div class="dash-hero__greet">
            <div class="dash-hero__ico" aria-hidden="true"><i class="bi bi-buildings"></i></div>
            <div>
                <p class="dash-hero__eyebrow">Overview</p>
                <h2 class="dash-hero__title"><?= esc($greet) ?>, <?= esc($userName) ?></h2>
                <p class="dash-hero__sub">Inventory, labor, and project status at a glance.</p>
            </div>
        </div>
        <?php if ($alerts !== []): ?>
        <div class="dash-hero__pills" aria-label="Quick alerts">
            <?php foreach ($alerts as $a): ?>
                <a class="dash-pill<?= str_contains($a['code'], 'low') || str_contains($a['code'], 'pending') ? ' is-warn' : '' ?>" href="<?= esc($a['url']) ?>">
                    <span class="dash-pill__ico"><i class="bi <?= esc($a['icon']) ?>"></i></span>
                    <span class="dash-pill__text">
                        <strong><?= esc($a['label']) ?></strong>
                        <em><?= esc($a['value']) ?></em>
                    </span>
                </a>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </section>

    <?php foreach ($sections as $sec):
        $kpis = [];
        foreach ($sec['kpis'] as $code) {
            if (isset($byCode[$code])) {
                $kpis[] = $byCode[$code];
            }
        }
        $lists = [];
        foreach ($sec['lists'] as $code) {
            if (isset($byCode[$code])) {
                $lists[] = $byCode[$code];
            }
        }
        if ($kpis === [] && $lists === []) {
            continue;
        }
        $panelCount = count($lists);
        ?>
    <section class="dash-sec">
        <header class="dash-sec__head">
            <span class="dash-sec__ico" aria-hidden="true"><i class="bi <?= esc($sec['icon']) ?>"></i></span>
            <h3 class="dash-sec__title"><?= esc($sec['title']) ?></h3>
        </header>
        <?php if ($kpis !== []): ?>
        <div class="dash-kpi-row" data-count="<?= count($kpis) ?>">
            <?php foreach ($kpis as $w) {
                $renderWidget($w);
            } ?>
        </div>
        <?php endif; ?>
        <?php if ($lists !== []): ?>
        <div class="dash-panel-row" data-count="<?= $panelCount ?>">
            <?php foreach ($lists as $w) {
                $renderWidget($w);
            } ?>
        </div>
        <?php endif; ?>
    </section>
    <?php endforeach; ?>

    <?php
    // Any widgets not in the section maps (custom) — fall back flat row.
    $mapped = [];
    foreach ($sections as $sec) {
        foreach (array_merge($sec['kpis'], $sec['lists']) as $c) {
            $mapped[$c] = true;
        }
    }
    $extra = [];
    foreach ($widgets as $w) {
        $c = (string) ($w['code'] ?? '');
        if ($c !== '' && ! isset($mapped[$c])) {
            $extra[] = $w;
        }
    }
    if ($extra !== []):
    ?>
    <section class="dash-sec">
        <header class="dash-sec__head">
            <span class="dash-sec__ico" aria-hidden="true"><i class="bi bi-grid"></i></span>
            <h3 class="dash-sec__title">More</h3>
        </header>
        <div class="dash-panel-row" data-count="<?= count($extra) ?>">
            <?php foreach ($extra as $w) {
                $renderWidget($w);
            } ?>
        </div>
    </section>
    <?php endif; ?>
</div>
<p class="muted dash-customize">
    <a href="<?= site_url('myDashboardLayout') ?>"><i class="bi bi-grid-1x2"></i> Customize my dashboard</a>
</p>
<?php endif; ?>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script src="<?= base_url('assets/js/dash-widgets.js') ?>?v=<?= @filemtime(FCPATH . 'assets/js/dash-widgets.js') ?>"></script>
<?= $this->endSection() ?>
