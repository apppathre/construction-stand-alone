<?php
/**
 * Attachment picker. Behaviour: assets/js/attach.js
 *
 * @var string|null $label
 * @var string|null $field   file input name (default "attachment")
 * @var bool|null   $allowPdf  true only for RERA (default false = images only)
 */
$field    = $field ?? 'attachment';
$allowPdf = ! empty($allowPdf);
$opts     = $attachOpts ?? null;
if (! is_array($opts)) {
    try {
        $opts = (new \App\Services\OrgSpecService())->attachOpts();
    } catch (\Throwable $e) {
        $opts = [
            'maxPdfMb' => 60, 'maxImageMb' => 10, 'imageTargetKb' => 200,
            'autoCompressImage' => true, 'autoReducePdf' => false,
        ];
    }
}
$maxPdf   = (int) ($opts['maxPdfMb'] ?? 60);
$maxImg   = (int) ($opts['maxImageMb'] ?? 10);
$targetKb = (int) ($opts['imageTargetKb'] ?? 200);
$compress = ! empty($opts['autoCompressImage']);
$reduce   = ! empty($opts['autoReducePdf']);
if ($allowPdf) {
    $hint = "PDF up to {$maxPdf} MB (RERA)" . ($reduce ? ', large PDFs reduced when over trigger' : ', kept as-is')
        . ($compress ? ", or photo compressed toward {$targetKb} KB" : ", or photo up to {$maxImg} MB");
    $chooseLabel = 'Choose PDF / image';
    $accept      = 'application/pdf,image/*';
} else {
    $hint = $compress
        ? "Photo only — compressed toward {$targetKb} KB (max {$maxImg} MB)."
        : "Photo only — max {$maxImg} MB.";
    $chooseLabel = 'Choose image';
    $accept      = 'image/*';
}
?>
<div class="attach-box" data-attach<?= $allowPdf ? ' data-allow-pdf="1"' : '' ?>>
    <div class="muted" style="margin-bottom:.4rem"><i class="bi bi-paperclip"></i> <?= esc($label ?? 'Attachment (optional)') ?></div>
    <div class="toolbar" style="margin-bottom:.4rem">
        <button type="button" class="btn btn-ghost" data-attach-choose><i class="bi bi-file-earmark-arrow-up"></i> <?= esc($chooseLabel) ?></button>
        <button type="button" class="btn btn-ghost" data-attach-camera><i class="bi bi-camera"></i> Use camera</button>
        <button type="button" class="btn btn-ghost" data-attach-clear hidden><i class="bi bi-x-lg"></i> Remove</button>
    </div>
    <input type="file" name="<?= esc($field) ?>" accept="<?= esc($accept) ?>" hidden data-attach-input>
    <input type="file" accept="image/*" capture="environment" hidden data-attach-capture>
    <div data-attach-preview class="attach-preview"></div>
    <div class="attach-progress" data-attach-progress hidden>
        <div class="attach-progress__label" data-attach-progress-label>Preparing…</div>
        <div class="attach-progress__track"><span class="attach-progress__bar" data-attach-progress-bar style="width:0%"></span></div>
        <div class="attach-progress__meta" data-attach-progress-meta></div>
    </div>
    <small class="muted" data-attach-hint><?= esc($hint) ?></small>
</div>
