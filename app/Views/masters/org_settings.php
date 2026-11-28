<?= $this->extend('layouts/portal') ?>

<?= $this->section('head') ?>
<link rel="stylesheet" href="<?= base_url('assets/css/org-settings.css') ?>?v=<?= @filemtime(FCPATH . 'assets/css/org-settings.css') ?>">
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<?php
$clubs    = $catalog['clubs'] ?? [];
$sections = $catalog['sections'] ?? [];
$enums    = $catalog['enums'] ?? [];
$canWrite = ! empty($canWrite);
?>
<div class="os-shell">
    <div class="os-hero">
        <div>
            <strong>Organisation settings</strong>
            <p>Company identity and construction business rules. Each section saves on its own — same pattern as TMS store settings.</p>
        </div>
        <div class="os-hero-meta">
            <span class="os-chip"><i class="bi bi-building"></i> Org</span>
            <span class="os-chip"><i class="bi bi-sliders"></i> <?= count($sections) ?> sections</span>
            <?php if (! $canWrite): ?>
                <span class="os-chip"><i class="bi bi-eye"></i> View only</span>
            <?php endif; ?>
        </div>
    </div>

    <label class="os-search">
        <i class="bi bi-search" aria-hidden="true"></i>
        <input type="search" id="os-q" placeholder="Search settings… stock, GRN, retention, tax, delete" autocomplete="off" aria-label="Search settings">
    </label>

    <nav class="os-clubs" aria-label="Setting groups">
        <?php foreach ($clubs as $id => $club): ?>
            <button type="button"
                    class="os-club<?= $openClub === $id ? ' is-on' : '' ?>"
                    data-os-club="<?= esc($id) ?>"
                    title="<?= esc($club['hint'] ?? '') ?>">
                <i class="bi <?= esc($club['icon'] ?? 'bi-gear') ?>" aria-hidden="true"></i>
                <?= esc($club['label'] ?? $id) ?>
            </button>
        <?php endforeach; ?>
    </nav>

    <?php foreach ($clubs as $id => $club): ?>
        <p class="os-club-hint" data-os-club-hint="<?= esc($id) ?>" <?= $openClub !== $id ? 'hidden' : '' ?>><?= esc($club['hint'] ?? '') ?></p>
    <?php endforeach; ?>

    <p class="os-empty" id="os-empty" hidden>No setting found. Try stock, GRN, retention, tax, or delete.</p>

    <div class="os-panes">
        <?php foreach ($sections as $sid => $section):
            $clubId = (string) ($section['club'] ?? '');
            $keys   = $section['keys'] ?? [];
            $types  = $section['types'] ?? [];
            $labels = $section['labels'] ?? [];
            $helps  = $section['helps'] ?? [];
            $search = strtolower(($section['label'] ?? '') . ' ' . ($section['hint'] ?? '') . ' ' . implode(' ', $labels));
            ?>
            <form class="os-pane card-panel"
                  data-os-pane="<?= esc($sid) ?>"
                  data-os-club="<?= esc($clubId) ?>"
                  data-os-search="<?= esc($search) ?>"
                  <?= $clubId !== $openClub ? 'hidden' : '' ?>
                  autocomplete="off">
                <input type="hidden" name="section" value="<?= esc($sid) ?>">
                <div class="os-pane__head">
                    <span class="os-pane__ico"><i class="bi <?= esc($section['icon'] ?? 'bi-gear') ?>"></i></span>
                    <div>
                        <strong><?= esc($section['label'] ?? $sid) ?></strong>
                        <p><?= esc($section['hint'] ?? '') ?></p>
                    </div>
                </div>

                <?php if ($sid === 'identity'): ?>
                <div class="os-logo-row">
                    <?php if (! empty($logoUrl)): ?>
                        <img id="logo-preview" src="<?= esc($logoUrl) ?>" alt="Logo" class="os-logo-preview">
                    <?php else: ?>
                        <img id="logo-preview" alt="" class="os-logo-preview" style="display:none">
                    <?php endif; ?>
                    <div class="field" style="flex:1">
                        <label>Logo (resized to max 320 px)</label>
                        <input type="file" id="logo-input" accept="image/*" <?= $canWrite ? '' : 'disabled' ?>>
                        <div class="muted" style="font-size:.78rem;margin-top:.25rem">Saves as soon as you choose a file.</div>
                    </div>
                </div>
                <?php endif; ?>

                <div class="form-grid">
                    <?php foreach ($keys as $key):
                        $type  = (string) ($types[$key] ?? 'text');
                        $label = (string) ($labels[$key] ?? $key);
                        $val   = (string) ($settings[$key] ?? '');
                        $help  = (string) ($helps[$key] ?? '');
                        $span  = in_array($type, ['textarea', 'bool'], true) || str_starts_with($type, 'enum:') ? ' style="grid-column:1/-1"' : '';
                        ?>
                        <?php if ($type === 'bool'): ?>
                            <div class="field"<?= $span ?>>
                                <label class="os-check">
                                    <input type="checkbox" name="<?= esc($key) ?>" value="1" <?= $val === '1' ? 'checked' : '' ?> <?= $canWrite ? '' : 'disabled' ?>>
                                    <?= esc($label) ?>
                                </label>
                                <?php if ($help !== ''): ?><div class="muted os-help"><?= esc($help) ?></div><?php endif; ?>
                            </div>
                        <?php elseif ($type === 'textarea'): ?>
                            <div class="field"<?= $span ?>>
                                <label><?= esc($label) ?></label>
                                <textarea name="<?= esc($key) ?>" rows="2" <?= $canWrite ? '' : 'readonly' ?>><?= esc($val) ?></textarea>
                            </div>
                        <?php elseif ($type === 'state'): ?>
                            <div class="field">
                                <label><?= esc($label) ?></label>
                                <select name="<?= esc($key) ?>" id="os-state" <?= $canWrite ? '' : 'disabled' ?>>
                                    <option value="">— Select —</option>
                                    <?php foreach ($states as $id => $name): ?>
                                        <option value="<?= (int) $id ?>" <?= $val === (string) $id ? 'selected' : '' ?>><?= esc($name) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        <?php elseif ($type === 'district'): ?>
                            <div class="field">
                                <label><?= esc($label) ?></label>
                                <select name="<?= esc($key) ?>" id="os-district" data-selected="<?= esc($val) ?>" <?= $canWrite ? '' : 'disabled' ?>>
                                    <option value="">— Select state first —</option>
                                </select>
                            </div>
                        <?php elseif (str_starts_with($type, 'enum:')):
                            $enumKey = substr($type, 5);
                            $opts    = $enums[$enumKey] ?? [];
                            ?>
                            <div class="field"<?= $span ?>>
                                <label><?= esc($label) ?></label>
                                <select name="<?= esc($key) ?>" <?= $canWrite ? '' : 'disabled' ?>>
                                    <?php foreach ($opts as $ov => $ol): ?>
                                        <option value="<?= esc($ov) ?>" <?= $val === (string) $ov ? 'selected' : '' ?>><?= esc($ol) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        <?php elseif ($type === 'percent'): ?>
                            <div class="field">
                                <label><?= esc($label) ?></label>
                                <input type="number" name="<?= esc($key) ?>" value="<?= esc($val) ?>" min="0" max="100" step="0.01" <?= $canWrite ? '' : 'readonly' ?>>
                            </div>
                        <?php else: ?>
                            <div class="field"<?= $span ?>>
                                <label><?= esc($label) ?><?= $key === 'org_name' ? ' *' : '' ?></label>
                                <input type="text" name="<?= esc($key) ?>" value="<?= esc($val) ?>" maxlength="150" <?= $key === 'org_name' ? 'required' : '' ?> <?= $canWrite ? '' : 'readonly' ?>>
                            </div>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </div>

                <?php if ($canWrite): ?>
                <div class="os-pane-foot">
                    <button class="btn-gold" type="submit"><i class="bi bi-check2"></i> Save <?= esc($section['label'] ?? 'section') ?></button>
                </div>
                <?php endif; ?>
            </form>
        <?php endforeach; ?>
    </div>
</div>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script src="<?= base_url('assets/js/org-settings.js') ?>?v=<?= @filemtime(FCPATH . 'assets/js/org-settings.js') ?>"></script>
<script>
window.OrgSettingsBoot = {
  saveUrl: <?= json_encode(site_url('orgSettings/saveSection')) ?>,
  logoUrl: <?= json_encode(site_url('orgSettings/saveLogo')) ?>,
  districtsUrl: <?= json_encode(site_url('geography/districts')) ?>,
  canWrite: <?= $canWrite ? 'true' : 'false' ?>
};
</script>
<?= $this->endSection() ?>
