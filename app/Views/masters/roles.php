<?= $this->extend('layouts/portal') ?>

<?= $this->section('head') ?>
<link rel="stylesheet" href="<?= base_url('assets/css/roles-matrix.css') ?>?v=<?= @filemtime(FCPATH . 'assets/css/roles-matrix.css') ?>">
<?= $this->endSection() ?>

<?= $this->section('actions') ?>
<?php if (! empty($canWrite)): ?>
<button type="submit" form="roles-form" class="btn-gold" id="roles-save-top"><i class="bi bi-check2"></i> Save access</button>
<?php endif; ?>
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<?php
$labels  = [0 => 'No access', 1 => 'View', 2 => 'Create / edit', 3 => 'Approve / delete', 4 => 'Full'];
$canWrite = ! empty($canWrite);
$isAdmin  = ! empty($isAdmin);
?>
<div class="rm-shell">
    <div class="rm-banner">
        <div>
            <strong>Role menu access</strong>
            <p>Same idea as CSO Role Menu Groups — pick a role, set levels on the menu tree. Folder rows control the group; leaves control the screens. Saved maps are ready for future sync via <code>roles/list</code>.</p>
        </div>
        <?php if ($isAdmin): ?>
            <span class="rm-pill rm-pill--warn"><i class="bi bi-lock"></i> Admin is always Full</span>
        <?php endif; ?>
    </div>

    <nav class="rm-roles" aria-label="Roles">
        <?php foreach ($roles as $code => $name): ?>
            <a class="rm-role<?= $code === $role ? ' is-on' : '' ?>" href="<?= site_url('roles?role=' . rawurlencode($code)) ?>">
                <i class="bi <?= $code === 'ADMIN' ? 'bi-shield-fill-check' : 'bi-person-badge' ?>"></i>
                <?= esc($name) ?>
            </a>
        <?php endforeach; ?>
    </nav>

    <form id="roles-form" class="rm-panel card-panel" autocomplete="off">
        <input type="hidden" name="role_code" value="<?= esc($role) ?>">
        <div class="rm-toolbar">
            <label class="rm-search">
                <i class="bi bi-search"></i>
                <input type="search" id="rm-q" placeholder="Filter menu…" autocomplete="off">
            </label>
            <?php if ($canWrite): ?>
                <div class="rm-bulk">
                    <span class="muted">Set visible to</span>
                    <select id="rm-bulk-level" class="rm-input" aria-label="Bulk level">
                        <?php foreach ($labels as $val => $label): ?>
                            <option value="<?= (int) $val ?>"><?= esc($label) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <button type="button" class="btn-lite" id="rm-bulk-apply">Apply</button>
                </div>
            <?php endif; ?>
            <span class="rm-count muted" id="rm-count"></span>
        </div>

        <div class="rm-table-wrap">
            <table class="data rm-table">
                <thead>
                <tr>
                    <th>Menu</th>
                    <th>Module</th>
                    <th style="width:220px">Access</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($menus as $m):
                    $depth  = (int) ($m->_depth ?? 0);
                    $isGrp = ! empty($m->_isGroup);
                    $search = strtolower(($m->label ?? '') . ' ' . ($m->module_name ?? '') . ' ' . ($m->controller ?? '') . ' ' . ($m->menu_key ?? ''));
                    $level  = (int) ($levels[(int) $m->id] ?? ($isAdmin ? 4 : 0));
                    ?>
                    <tr data-rm-row data-search="<?= esc($search) ?>" class="<?= $isGrp ? 'is-group' : '' ?>">
                        <td>
                            <div class="rm-menu" style="padding-left:<?= $depth * 1.1 ?>rem">
                                <?php if ($isGrp): ?>
                                    <span class="rm-badge"><i class="bi bi-folder2"></i> Group</span>
                                <?php else: ?>
                                    <i class="bi <?= esc($m->icon ?? 'bi-circle') ?>"></i>
                                <?php endif; ?>
                                <span><?= esc($m->label) ?></span>
                                <code class="rm-route"><?= esc($m->controller) ?></code>
                            </div>
                        </td>
                        <td class="muted"><?= esc($m->module_name ?? '—') ?></td>
                        <td>
                            <select class="rm-level" name="levels[<?= (int) $m->id ?>]" <?= $canWrite ? '' : 'disabled' ?>>
                                <?php foreach ($labels as $val => $label): ?>
                                    <option value="<?= (int) $val ?>" <?= $level === (int) $val ? 'selected' : '' ?>><?= esc($label) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <?php if ($canWrite): ?>
            <div class="rm-foot">
                <span class="muted">Changes apply after Save. Sidebar updates on next navigation.</span>
                <button class="btn-gold" type="submit" id="roles-save"><i class="bi bi-check2"></i> Save access</button>
            </div>
        <?php endif; ?>
    </form>
</div>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script>
(function () {
  var form = document.getElementById('roles-form');
  var q = document.getElementById('rm-q');
  var count = document.getElementById('rm-count');
  function refreshCount() {
    if (!count) return;
    var rows = document.querySelectorAll('[data-rm-row]');
    var shown = 0;
    rows.forEach(function (tr) { if (!tr.hidden) shown++; });
    count.textContent = shown + ' / ' + rows.length + ' menus';
  }
  if (q) {
    q.addEventListener('input', function () {
      var term = (q.value || '').trim().toLowerCase();
      document.querySelectorAll('[data-rm-row]').forEach(function (tr) {
        var hay = tr.getAttribute('data-search') || '';
        tr.hidden = term !== '' && hay.indexOf(term) === -1;
      });
      refreshCount();
    });
  }
  refreshCount();

  document.getElementById('rm-bulk-apply')?.addEventListener('click', function () {
    var level = document.getElementById('rm-bulk-level').value;
    document.querySelectorAll('[data-rm-row]:not([hidden]) .rm-level').forEach(function (sel) {
      if (!sel.disabled) sel.value = level;
    });
  });

  form.addEventListener('submit', async function (e) {
    e.preventDefault();
    var btn = document.getElementById('roles-save') || document.getElementById('roles-save-top');
    if (btn) btn.disabled = true;
    var res = await apiPost(<?= json_encode(site_url('roles/save')) ?>, new FormData(form));
    if (btn) btn.disabled = false;
    toast(res.message || (res.ok ? 'Saved' : 'Failed'), !!res.ok);
  });
})();
</script>
<?= $this->endSection() ?>
