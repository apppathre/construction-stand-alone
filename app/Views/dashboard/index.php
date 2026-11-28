<?= $this->extend('layouts/portal') ?>

<?= $this->section('head') ?>
<link rel="stylesheet" href="<?= base_url('assets/css/dash-board.css') ?>?v=<?= @filemtime(FCPATH . 'assets/css/dash-board.css') ?>">
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<?php
$widgets = $widgets ?? [];
if ($widgets === []):
?>
<div class="dash-empty">
    <div class="dash-empty__ico" aria-hidden="true"><i class="bi bi-grid-1x2"></i></div>
    <p class="muted">No dashboard widgets are enabled for your role.</p>
    <p><a href="<?= site_url('myDashboardLayout') ?>">Customize layout</a>
        · Ask an admin to assign widgets under <a href="<?= site_url('widgets') ?>">Dashboard widgets</a>.</p>
</div>
<?php else: ?>
<div class="dash-grid" id="dashGrid">
<?php foreach ($widgets as $widget):
    $view = (string) ($widget['view'] ?? '');
    if ($view === '' || ! is_file(APPPATH . 'Views/' . $view . '.php')) {
        continue;
    }
    echo view($view, [
        'widget'  => $widget,
        'payload' => $widget['payload'] ?? [],
    ]);
endforeach; ?>
</div>
<p class="muted dash-customize">
    <a href="<?= site_url('myDashboardLayout') ?>"><i class="bi bi-grid-1x2"></i> Customize my dashboard</a>
</p>
<?php endif; ?>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script src="<?= base_url('assets/js/dash-widgets.js') ?>?v=<?= @filemtime(FCPATH . 'assets/js/dash-widgets.js') ?>"></script>
<?= $this->endSection() ?>
