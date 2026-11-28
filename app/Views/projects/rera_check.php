<?= $this->extend('layouts/portal') ?>

<?= $this->section('head') ?>
<link rel="stylesheet" href="<?= base_url('assets/css/project-check.css') ?>?v=2">
<?= $this->endSection() ?>

<?= $this->section('actions') ?>
<?php if (! empty($projectId)): ?>
    <a class="btn btn-lite" href="<?= esc(site_url('projectUnits?project_id=' . (int) $projectId)) ?>">
        <i class="bi bi-journal-bookmark"></i> Unit book
    </a>
<?php endif; ?>
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<?php
$projectId = (int) ($projectId ?? 0);
$progress  = $progress ?? ['required' => 0, 'collected' => 0, 'submitted' => 0, 'accepted' => 0, 'pending' => 0];
$canWrite  = ! empty($canWrite);
$rows      = $rows ?? [];
$jsonFlags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_UNICODE;

$byCat = [];
foreach ($rows as $r) {
    $cat = (string) ($r['category'] ?? 'Other');
    $byCat[$cat][] = $r;
}

$pendingRows = array_values(array_filter($rows, static function ($r) {
    return (int) ($r['is_required'] ?? 0) === 1
        && ! in_array((string) ($r['status'] ?? ''), ['ACCEPTED', 'NA'], true);
}));

$badgeClass = static function (string $st): string {
    return match ($st) {
        'ACCEPTED'  => 'badge-accepted',
        'SUBMITTED' => 'badge-submitted',
        'COLLECTED' => 'badge-collected',
        'REJECTED'  => 'badge-rejected',
        'NA'        => 'badge-na',
        default     => 'badge-missing',
    };
};

$renderDocTable = static function (array $list, bool $canWrite, callable $badgeClass, string $empty): void {
    $cols = $canWrite ? 5 : 4;
    echo '<div class="pc-table-wrap"><table class="pc-table"><thead><tr>';
    echo '<th>Document</th><th>Status</th><th class="pc-hide-sm">Ref / dates</th><th>Files</th>';
    if ($canWrite) {
        echo '<th></th>';
    }
    echo '</tr></thead><tbody>';
    if ($list === []) {
        echo '<tr><td colspan="' . $cols . '" class="cell-empty">' . esc($empty) . '</td></tr>';
    }
    foreach ($list as $r) {
        $st  = (string) $r['status'];
        $hay = strtolower(trim(implode(' ', [
            $r['type_label'] ?? '', $r['type_code'] ?? '', $r['category'] ?? '',
            $r['doc_ref_no'] ?? '', $r['status_label'] ?? $st,
        ])));
        echo '<tr data-pc-row data-status="' . esc($st, 'attr') . '" data-ml-search="' . esc($hay, 'attr') . '">';
        echo '<td><div class="pc-stack"><strong>' . esc($r['type_label'] ?? '') . '</strong>';
        echo '<span class="muted">' . ((int) ($r['is_required'] ?? 0) === 1 ? 'Required' : 'Optional') . ' · ' . esc($r['type_code'] ?? '') . '</span></div></td>';
        echo '<td><span class="badge ' . esc($badgeClass($st)) . '">' . esc($r['status_label'] ?? $st) . '</span></td>';
        echo '<td class="pc-meta pc-hide-sm">';
        $bits = [];
        if (! empty($r['doc_ref_no'])) {
            $bits[] = 'Ref: ' . esc($r['doc_ref_no']);
        }
        if (! empty($r['doc_date'])) {
            $bits[] = 'Doc: ' . esc($r['doc_date']);
        }
        if (! empty($r['submitted_on'])) {
            $bits[] = 'Sub: ' . esc($r['submitted_on']);
        }
        echo $bits !== [] ? implode('<br>', $bits) : '—';
        echo '</td><td>';
        if ((int) ($r['attach_count'] ?? 0) > 0) {
            echo '<div class="pc-actions">';
            foreach ($r['attachments'] as $a) {
                echo '<a class="ui-kit-icon-btn btn-icon" href="' . esc($a['url'] ?? '#') . '" target="_blank" rel="noopener" title="' . esc($a['original_name'] ?? 'File') . '"><i class="bi bi-paperclip"></i></a>';
            }
            echo '</div>';
        } else {
            echo '<span class="muted">—</span>';
        }
        echo '</td>';
        if ($canWrite) {
            echo '<td class="pc-actions"><button type="button" class="btn btn-gold" data-edit-rera data-id="' . (int) $r['id'] . '"><i class="bi bi-pencil"></i> Update</button></td>';
        }
        echo '</tr>';
    }
    echo '</tbody></table></div>';
};
?>

<div class="pc-shell">
    <form method="get" class="pc-bar" action="<?= esc($base) ?>">
        <select name="project_id" class="ui-kit-input ui-kit-input--grow" onchange="this.form.submit()" aria-label="Project">
            <option value="">Select project…</option>
            <?php foreach ($projects as $id => $label): ?>
                <option value="<?= (int) $id ?>" <?= $projectId === (int) $id ? 'selected' : '' ?>><?= esc($label) ?></option>
            <?php endforeach; ?>
        </select>
        <?php if ($projectId && ! empty($project['rera_no'])): ?>
            <span class="muted">RERA <strong><?= esc($project['rera_no']) ?></strong></span>
        <?php endif; ?>
    </form>

    <?php if ($projectId <= 0): ?>
        <div class="pc-pane">
            <div class="pc-empty">
                <i class="bi bi-clipboard-check" aria-hidden="true"></i>
                <strong>Choose a project</strong>
                <span>Collect RERA papers by category — one tab at a time, clean and ready for authority follow-up.</span>
            </div>
        </div>
    <?php else: ?>
        <div class="pc-strip" aria-label="Progress">
            <span class="pc-strip__item">Required <b><?= (int) $progress['required'] ?></b></span>
            <span class="pc-strip__item">Collected+ <b><?= (int) $progress['collected'] ?></b></span>
            <span class="pc-strip__item">Submitted+ <b><?= (int) $progress['submitted'] ?></b></span>
            <span class="pc-strip__item is-ok">Accepted <b><?= (int) $progress['accepted'] ?></b></span>
            <span class="pc-strip__item is-warn">Pending <b><?= (int) $progress['pending'] ?></b></span>
        </div>

        <div class="pc-tabs" role="tablist" aria-label="Document groups">
            <button type="button" class="pc-tab is-on" role="tab" aria-selected="true" data-pc-tab="pending">
                Follow-up <span class="pc-tab__n"><?= count($pendingRows) ?></span>
            </button>
            <?php foreach ($byCat as $cat => $catRows): ?>
                <button type="button" class="pc-tab" role="tab" aria-selected="false" data-pc-tab="<?= esc(md5($cat), 'attr') ?>">
                    <?= esc($cat) ?> <span class="pc-tab__n"><?= count($catRows) ?></span>
                </button>
            <?php endforeach; ?>
        </div>

        <section class="pc-pane" data-pc-pane="pending" role="tabpanel">
            <div class="pc-pane__head">
                <div>
                    <h2>Follow-up</h2>
                    <p>Required documents still short of Accepted — clear these for RERA submission.</p>
                </div>
                <div class="pc-pane__tools">
                    <input type="search" class="ui-kit-input ui-kit-input--md" data-pc-search placeholder="Search…" aria-label="Search">
                </div>
            </div>
            <?php $renderDocTable($pendingRows, $canWrite, $badgeClass, 'All required documents are clear (Accepted or N/A).'); ?>
        </section>

        <?php foreach ($byCat as $cat => $catRows):
            $tabId = md5($cat);
            $reqN  = count(array_filter($catRows, static fn ($r) => (int) ($r['is_required'] ?? 0) === 1));
            ?>
            <section class="pc-pane" data-pc-pane="<?= esc($tabId) ?>" role="tabpanel" hidden>
                <div class="pc-pane__head">
                    <div>
                        <h2><?= esc($cat) ?></h2>
                        <p><?= count($catRows) ?> document(s) · <?= $reqN ?> required · optional kept for future reference.</p>
                    </div>
                    <div class="pc-pane__tools">
                        <input type="search" class="ui-kit-input ui-kit-input--md" data-pc-search placeholder="Search…" aria-label="Search">
                    </div>
                </div>
                <?php $renderDocTable($catRows, $canWrite, $badgeClass, 'No documents in this group.'); ?>
            </section>
        <?php endforeach; ?>
    <?php endif; ?>
</div>

<?php if ($canWrite): ?>
<div class="master-drawer-backdrop" id="rera-drawer" data-form-panel="drawer" hidden>
    <div class="master-drawer master-drawer--lg">
        <form id="rera-form" class="master-drawer__form" autocomplete="off" enctype="multipart/form-data">
            <div class="master-drawer__head">
                <div>
                    <h2>Update document</h2>
                    <p class="muted" id="rera-drawer-sub" style="margin:.2rem 0 0"></p>
                </div>
                <button type="button" class="btn btn-ghost" data-close-rera aria-label="Close">&times;</button>
            </div>
            <div class="master-drawer__body">
                <div class="form-grid">
                    <input type="hidden" name="id" id="rera-id">
                    <div class="field">
                        <label for="rera-status">Status</label>
                        <select name="status" id="rera-status">
                            <?php foreach ($statuses as $k => $lab): ?>
                                <option value="<?= esc($k) ?>"><?= esc($lab) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="field">
                        <label for="rera-ref">Document ref no.</label>
                        <input type="text" name="doc_ref_no" id="rera-ref" maxlength="120">
                    </div>
                    <div class="field">
                        <label for="rera-doc-date">Document date</label>
                        <input type="date" name="doc_date" id="rera-doc-date">
                    </div>
                    <div class="field">
                        <label for="rera-submitted">Submitted on</label>
                        <input type="date" name="submitted_on" id="rera-submitted">
                    </div>
                    <div class="field form-span">
                        <label for="rera-auth">Authority remark</label>
                        <input type="text" name="authority_remark" id="rera-auth" maxlength="500">
                    </div>
                    <div class="field form-span">
                        <label for="rera-note">Internal note</label>
                        <input type="text" name="internal_note" id="rera-note" maxlength="500">
                    </div>
                    <div class="form-span" id="rera-existing-files"></div>
                    <div class="form-span"><?= view('partials/attach_box', ['label' => 'Add PDF / image (optional)', 'allowPdf' => true]) ?></div>
                </div>
            </div>
            <div class="master-drawer__foot">
                <button type="button" class="btn btn-lite" data-close-rera>Cancel</button>
                <button type="submit" class="btn btn-gold" id="rera-save">Save</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script src="<?= base_url('assets/js/attach.js') ?>?v=3"></script>
<script>
(function(){
  var ROWS = <?= json_encode(array_column($rows, null, 'id') ?: new stdClass(), $jsonFlags) ?>;

  var tabs = document.querySelectorAll('[data-pc-tab]');
  var panes = document.querySelectorAll('[data-pc-pane]');
  tabs.forEach(function(tab){
    tab.addEventListener('click', function(){
      var id = tab.getAttribute('data-pc-tab');
      tabs.forEach(function(t){
        var on = t === tab;
        t.classList.toggle('is-on', on);
        t.setAttribute('aria-selected', on ? 'true' : 'false');
      });
      panes.forEach(function(p){
        p.hidden = p.getAttribute('data-pc-pane') !== id;
      });
    });
  });

  document.querySelectorAll('[data-pc-search]').forEach(function(input){
    input.addEventListener('input', function(){
      var pane = input.closest('[data-pc-pane]');
      if (!pane) return;
      var q = (input.value || '').trim().toLowerCase();
      pane.querySelectorAll('[data-pc-row]').forEach(function(tr){
        var hay = tr.getAttribute('data-ml-search') || '';
        tr.hidden = !!(q && hay.indexOf(q) === -1);
      });
    });
  });

  var drawer = document.getElementById('rera-drawer');
  if (!drawer) return;
  var form = document.getElementById('rera-form');
  var saveUrl = <?= json_encode(site_url('reraProjectCheck/save')) ?>;
  var removeUrl = <?= json_encode(site_url('reraProjectCheck/removeAttachment')) ?>;

  function openDrawer(open) {
    drawer.hidden = !open;
    drawer.classList.toggle('is-open', open);
    if (open) requestAnimationFrame(function(){ drawer.classList.add('is-visible'); });
    else {
      drawer.classList.remove('is-visible');
      setTimeout(function(){ if (!drawer.classList.contains('is-open')) drawer.hidden = true; }, 200);
    }
    document.body.classList.toggle('master-drawer-open', open);
  }
  function resetAttach() {
    var box = drawer.querySelector('[data-attach]');
    if (!box) return;
    var input = box.querySelector('[data-attach-input]');
    var preview = box.querySelector('[data-attach-preview]');
    var clear = box.querySelector('[data-attach-clear]');
    if (input) input.value = '';
    if (preview) preview.innerHTML = '';
    if (clear) clear.hidden = true;
  }

  document.querySelectorAll('[data-close-rera]').forEach(function(b){
    b.addEventListener('click', function(){ openDrawer(false); });
  });
  drawer.addEventListener('click', function(e){ if (e.target === drawer) openDrawer(false); });
  document.addEventListener('keydown', function(e){
    if (e.key === 'Escape' && drawer.classList.contains('is-open')) openDrawer(false);
  });

  document.querySelectorAll('[data-edit-rera]').forEach(function(btn){
    btn.addEventListener('click', function(){
      var row = ROWS[btn.getAttribute('data-id')] || {};
      document.getElementById('rera-id').value = row.id || '';
      document.getElementById('rera-drawer-sub').textContent = row.type_label || '';
      document.getElementById('rera-status').value = row.status || 'MISSING';
      document.getElementById('rera-ref').value = row.doc_ref_no || '';
      document.getElementById('rera-doc-date').value = row.doc_date || '';
      document.getElementById('rera-submitted').value = row.submitted_on || '';
      document.getElementById('rera-auth').value = row.authority_remark || '';
      document.getElementById('rera-note').value = row.internal_note || '';
      resetAttach();
      var box = document.getElementById('rera-existing-files');
      box.innerHTML = '';
      (row.attachments || []).forEach(function(a){
        var p = document.createElement('div');
        p.className = 'toolbar';
        p.style.marginBottom = '.35rem';
        p.innerHTML = '<a href="'+esc(a.url||'#')+'" target="_blank" rel="noopener"><i class="bi bi-paperclip"></i> '+esc(a.original_name||'file')+'</a>'
          + ' <button type="button" class="btn btn-ghost" data-rm-att data-aid="'+esc(String(a.id))+'" data-did="'+esc(String(row.id))+'"><i class="bi bi-trash"></i></button>';
        box.appendChild(p);
      });
      openDrawer(true);
    });
  });

  var filesBox = document.getElementById('rera-existing-files');
  if (filesBox) filesBox.addEventListener('click', async function(e){
    var b = e.target.closest('[data-rm-att]');
    if (!b) return;
    var res = await apiPost(removeUrl, { attachment_id: b.getAttribute('data-aid'), doc_id: b.getAttribute('data-did') });
    if (!res.ok) { toast(res.message || 'Remove failed', false); return; }
    toast(res.message || 'Removed', true);
    location.reload();
  });

  form.addEventListener('submit', async function(e){
    e.preventDefault();
    var btn = document.getElementById('rera-save');
    var box = drawer.querySelector('[data-attach]');
    if (btn) btn.disabled = true;
    var fd = new FormData(form);
    var hasFile = window.AttachBox && AttachBox.formHasFile(fd);
    var res = hasFile
      ? await apiUpload(saveUrl, fd, {
          onProgress: function (pct, loaded, total) {
            if (box) AttachBox.bindUploadProgress(box, pct, loaded, total);
          }
        })
      : await apiPost(saveUrl, fd);
    if (btn) btn.disabled = false;
    if (hasFile && box && window.AttachBox) AttachBox.setProgress(box, { hide: true });
    if (!res.ok) { toast(res.message || 'Save failed', false); return; }
    toast(res.message || 'Saved', true);
    setTimeout(function(){ location.reload(); }, 350);
  });
})();
</script>
<?= $this->endSection() ?>
