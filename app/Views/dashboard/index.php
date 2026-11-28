<?= $this->extend('layouts/portal') ?>

<?= $this->section('head') ?>
<style>
.dash-grid{display:grid;grid-template-columns:repeat(12,minmax(0,1fr));gap:.85rem;align-items:start}
@media(max-width:900px){.dash-grid{grid-template-columns:1fr}.dash-grid .dash-widget,.dash-grid .kpi{grid-column:1 / -1 !important}}
.dash-empty{padding:1.5rem;border:1px dashed var(--line,#e7ebf3);border-radius:.7rem;text-align:center}
</style>
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<?php
$widgets = $widgets ?? [];
if ($widgets === []):
?>
<div class="dash-empty">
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
<p class="muted" style="margin-top:.85rem;font-size:.85rem">
    <a href="<?= site_url('myDashboardLayout') ?>"><i class="bi bi-grid-1x2"></i> Customize my dashboard</a>
</p>
<?php endif; ?>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script src="<?= base_url('assets/js/dash-widgets.js') ?>?v=<?= @filemtime(FCPATH . 'assets/js/dash-widgets.js') ?>"></script>
<?= $this->endSection() ?>
