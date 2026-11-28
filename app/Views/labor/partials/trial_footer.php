<?php
/**
 * Shared page-trial strip for labour screens.
 * Expected keys in $trial (any subset): qty, amount, paid, balance, headcount, estimated, workers
 */
$trial = $trial ?? [];
$items = [];
if (array_key_exists('qty', $trial)) {
    $items[] = ['label' => 'Σ Qty', 'value' => rtrim(rtrim(number_format((float) $trial['qty'], 3, '.', ''), '0'), '.') ?: '0'];
}
if (array_key_exists('amount', $trial)) {
    $items[] = ['label' => 'Σ Amount', 'value' => '₹ ' . number_format((float) $trial['amount'], 2)];
}
if (array_key_exists('headcount', $trial)) {
    $items[] = ['label' => 'Present', 'value' => (string) (int) $trial['headcount']];
}
if (array_key_exists('workers', $trial)) {
    $items[] = ['label' => 'Workers', 'value' => (string) (int) $trial['workers']];
}
if (array_key_exists('estimated', $trial)) {
    $items[] = ['label' => 'Est. wage', 'value' => '₹ ' . number_format((float) $trial['estimated'], 2)];
}
if (array_key_exists('paid', $trial)) {
    $items[] = ['label' => 'Paid', 'value' => '₹ ' . number_format((float) $trial['paid'], 2)];
}
if (array_key_exists('balance', $trial)) {
    $items[] = ['label' => 'Balance', 'value' => '₹ ' . number_format((float) $trial['balance'], 2)];
}
if ($items === []) {
    return;
}
?>
<div class="labor-trial" style="margin-top:1rem;padding:.75rem 1rem;border-top:1px solid var(--border, #ddd);display:flex;flex-wrap:wrap;gap:1.25rem;align-items:baseline">
    <strong class="muted" style="text-transform:uppercase;font-size:.75rem;letter-spacing:.04em">Trial</strong>
    <?php foreach ($items as $it): ?>
        <div>
            <span class="muted" style="font-size:.8rem"><?= esc($it['label']) ?></span>
            <strong style="margin-left:.35rem"><?= esc($it['value']) ?></strong>
        </div>
    <?php endforeach; ?>
</div>
