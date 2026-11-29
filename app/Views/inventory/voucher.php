<?= $this->extend('layouts/portal') ?>

<?= $this->section('head') ?>
<link rel="stylesheet" href="<?= base_url('assets/css/voucher-workspace.css') ?>?v=<?= @filemtime(FCPATH . 'assets/css/voucher-workspace.css') ?>">
<?= $this->endSection() ?>

<?= $this->section('actions') ?>
<button type="button" class="btn-lite" id="v-new"><i class="bi bi-plus-lg"></i> New</button>
<button type="button" class="btn-gold" id="v-list-open"><i class="bi bi-card-list"></i> List</button>
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<?php
$jsonFlags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE;
$statuses  = $ui['statuses'] ?? [];
$fromDef   = $filters['from'] ?? date('Y-m-01');
$toDef     = $filters['to'] ?? date('Y-m-d');
?>

<div class="page-panel v-front">
    <div class="page-panel__body">
        <div class="v-form-head">
            <div>
                <h2 id="v-title" style="margin:0;font-size:1.05rem">New <?= esc(strtolower($ui['singular'])) ?></h2>
                <p class="muted" style="margin:.2rem 0 0;font-size:.82rem">Enter the voucher first. Open List for history (date range · AJAX).</p>
            </div>
            <span id="v-status"></span>
        </div>

        <div class="alert alert-warn" id="v-warn" hidden style="margin-bottom:.75rem"></div>

        <form id="v-form" class="v-form" autocomplete="off">
            <input type="hidden" name="id" value="">
            <div class="form-grid">
                <?php foreach ($ui['headerFields'] as $f): $name = $f['name']; ?>
                    <div class="field">
                        <label for="h-<?= esc($name) ?>"><?= esc($f['label']) ?><?= ! empty($f['required']) ? ' *' : '' ?></label>
                        <?php if (($f['type'] ?? '') === 'select'): ?>
                            <select id="h-<?= esc($name) ?>" name="<?= esc($name) ?>" data-default="<?= esc($f['default'] ?? '') ?>">
                                <option value=""><?= ! empty($f['required']) ? 'Select…' : '— none —' ?></option>
                                <?php foreach ($f['options'] as $val => $label): ?>
                                    <option value="<?= esc($val) ?>"><?= esc($label) ?></option>
                                <?php endforeach; ?>
                            </select>
                        <?php else: ?>
                            <input id="h-<?= esc($name) ?>" name="<?= esc($name) ?>" type="<?= ($f['type'] ?? 'text') === 'date' ? 'date' : 'text' ?>"
                                   data-default="<?= esc($f['default'] ?? '') ?>">
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>

            <h4 class="v-lines-title">Lines</h4>
            <?php if (! empty($ui['scanLoad'])): ?>
            <div class="toolbar" id="v-scan-bar" style="margin:0 0 .55rem;gap:.45rem;align-items:center">
                <label class="muted" for="v-scan" style="margin:0;white-space:nowrap"><i class="bi bi-upc-scan"></i> Scan SKU / barcode</label>
                <input type="text" id="v-scan" placeholder="Scan or type SKU / barcode and press Enter" style="flex:1;min-width:180px;min-height:var(--touch);padding:.45rem .7rem;border:1px solid var(--line);border-radius:10px;font:inherit" autocomplete="off">
                <button type="button" class="btn btn-ghost" id="v-scan-go"><i class="bi bi-plus-circle"></i> Add</button>
            </div>
            <?php endif; ?>
            <div class="table-wrap">
                <table class="data lines-table" id="v-lines">
                    <thead>
                    <tr>
                        <?php foreach ($ui['lineColumns'] as $c): if (($c['type'] ?? '') === 'hidden') { continue; } ?>
                            <th><?= esc($c['label'] ?? '') ?></th>
                        <?php endforeach; ?>
                        <th></th>
                    </tr>
                    </thead>
                    <tbody></tbody>
                    <tfoot><tr id="v-foot" hidden><td colspan="<?= max(1, count($ui['lineColumns'])) ?>" style="text-align:right"><strong>Total</strong></td><td colspan="2"><strong id="v-total">0.00</strong></td></tr></tfoot>
                </table>
            </div>
            <div class="toolbar" style="margin-top:.5rem">
                <button type="button" class="btn btn-ghost" id="v-add-line"><i class="bi bi-plus"></i> Add line</button>
            </div>

            <div style="margin-top:1rem" class="stack-gap">
                <div id="v-attachments"></div>
                <div id="v-attach-wrap"><?= view('partials/attach_box', ['label' => $ui['attachLabel'] ?? 'Attachment (optional)']) ?></div>
                <button type="button" class="btn btn-ghost" id="v-upload-only" hidden><i class="bi bi-upload"></i> Upload attachment to this document</button>
            </div>

            <div class="v-form-foot">
                <button type="button" class="btn-lite" id="v-clear">Clear</button>
                <button type="button" class="btn btn-primary" id="v-receive" hidden><i class="bi bi-box-arrow-in-down"></i> Receive with quantities above</button>
                <?php if ($canWrite): ?>
                    <button type="submit" class="btn-gold" id="v-save"><i class="bi bi-save"></i> Save</button>
                <?php else: ?>
                    <button type="submit" class="btn-gold" id="v-save" hidden><i class="bi bi-save"></i> Save</button>
                <?php endif; ?>
            </div>
        </form>
    </div>
</div>

<dialog id="v-list-dialog" class="v-list-dialog">
    <div class="v-list-card">
        <header class="v-list-head">
            <div>
                <strong><?= esc($ui['singular']) ?> list</strong>
                <p>Filter by date range, then Get. Open a row to load it into the form.</p>
            </div>
            <button type="button" class="btn-lite" id="v-list-close" aria-label="Close"><i class="bi bi-x-lg"></i></button>
        </header>
        <div class="v-list-toolbar">
            <?php if ($statuses !== []): ?>
                <select id="v-f-status" class="v-input" aria-label="Status">
                    <option value="">Status: All</option>
                    <?php foreach ($statuses as $s): ?>
                        <option value="<?= esc($s) ?>"><?= esc(str_replace('_', ' ', $s)) ?></option>
                    <?php endforeach; ?>
                </select>
            <?php endif; ?>
            <input type="text" class="v-input dr-range-input" data-date-range data-from="#v-f-from" data-to="#v-f-to"
                   data-start="<?= esc($fromDef) ?>" data-end="<?= esc($toDef) ?>"
                   value="<?= esc(date('d-m-Y', strtotime($fromDef)) . ' — ' . date('d-m-Y', strtotime($toDef))) ?>"
                   readonly aria-label="Date range" title="Date range (dd-mm-yyyy)" placeholder="dd-mm-yyyy — dd-mm-yyyy">
            <input type="hidden" id="v-f-from" value="<?= esc($fromDef) ?>">
            <input type="hidden" id="v-f-to" value="<?= esc($toDef) ?>">
            <?php
            $listFilterKeys = $listFilterKeys ?? [];
            if (in_array('project_id', $listFilterKeys, true)):
            ?>
                <select id="v-f-project" class="v-input" aria-label="Project">
                    <option value="">Project: All</option>
                    <?php foreach ($filterProjects ?? [] as $id => $label): ?>
                        <option value="<?= (int) $id ?>"><?= esc($label) ?></option>
                    <?php endforeach; ?>
                </select>
            <?php endif; ?>
            <?php if (in_array('vendor_id', $listFilterKeys, true)): ?>
                <select id="v-f-vendor" class="v-input" aria-label="Vendor">
                    <option value="">Vendor: All</option>
                    <?php foreach ($filterVendors ?? [] as $id => $label): ?>
                        <option value="<?= (int) $id ?>"><?= esc($label) ?></option>
                    <?php endforeach; ?>
                </select>
            <?php endif; ?>
            <?php if (in_array('location_id', $listFilterKeys, true)): ?>
                <select id="v-f-location" class="v-input" aria-label="Site">
                    <option value="">Site: All</option>
                    <?php foreach ($filterLocations ?? [] as $lid => $ln): ?>
                        <option value="<?= (int) $lid ?>"><?= esc($ln) ?></option>
                    <?php endforeach; ?>
                </select>
            <?php endif; ?>
            <input type="search" id="v-f-q" class="v-input" placeholder="Document no." aria-label="Search document no">
            <button type="button" class="btn-gold" id="v-f-get"><i class="bi bi-search"></i> Get</button>
        </div>
        <div class="v-list-body">
            <table class="data" id="v-list-table">
                <thead>
                <tr>
                    <?php foreach ($ui['listColumns'] as $col): ?><th><?= esc($col['label']) ?></th><?php endforeach; ?>
                    <th title="Attachments"><i class="bi bi-paperclip"></i></th>
                    <th style="min-width:200px">Actions</th>
                </tr>
                </thead>
                <tbody id="v-list-body">
                    <tr><td colspan="<?= count($ui['listColumns']) + 2 ?>" class="muted">Choose a date range and press Get.</td></tr>
                </tbody>
            </table>
        </div>
        <footer class="v-list-foot">
            <span class="muted" id="v-list-count">0 document(s)</span>
            <button type="button" class="btn-lite" id="v-list-close-2">Close</button>
        </footer>
    </div>
</dialog>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script>
window.VOUCHER = <?= json_encode($js + [
    'items'       => $items,
    'listColumns' => $ui['listColumns'] ?? [],
    'actions'     => $ui['actions'] ?? [],
    'statuses'    => $statuses,
    'aclLevel'    => (int) ($aclLevel ?? 0),
    'canApprove'  => ! empty($canApprove),
    'warnNoAttachment' => ! empty($ui['warnNoAttachment']),
    'defaultFrom' => $fromDef,
    'defaultTo'   => $toDef,
], $jsonFlags) ?>;
</script>
<script src="<?= base_url('assets/js/attach.js') ?>?v=3"></script>
<script src="<?= base_url('assets/js/voucher.js') ?>?v=7"></script>
<?= $this->endSection() ?>
