<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Wage payment <?= esc($header['pay_no'] ?? '') ?></title>
    <style>
        body{font-family:Georgia,serif;margin:2rem;color:#111}
        h1{font-size:1.4rem;margin:0 0 .25rem}
        .muted{color:#555;font-size:.9rem}
        table{width:100%;border-collapse:collapse;margin-top:1.25rem}
        th,td{border:1px solid #ccc;padding:.45rem .6rem;text-align:left}
        th{background:#f5f5f5}
        .right{text-align:right}
        .sig{margin-top:3rem;display:flex;justify-content:space-between}
        .sig div{width:40%;border-top:1px solid #333;padding-top:.35rem;text-align:center;font-size:.85rem}
        @media print{.no-print{display:none}}
    </style>
</head>
<body>
<button class="no-print" onclick="window.print()" style="margin-bottom:1rem">Print</button>
<h1><?= esc($org['name'] ?? 'Organisation') ?></h1>
<?php if (! empty($org['address'])): ?><p class="muted"><?= esc($org['address']) ?></p><?php endif; ?>
<p><strong>Labour wage payment voucher</strong> — <?= esc($header['pay_no'] ?? '') ?></p>
<p class="muted">
    Pay date: <?= esc($header['pay_date'] ?? '') ?>
    · Period: <?= esc(($header['period_from'] ?? '') . ' to ' . ($header['period_to'] ?? '')) ?>
    · Status: <?= esc($header['status'] ?? '') ?>
</p>
<?php if (! empty($header['narration'])): ?><p><?= esc($header['narration']) ?></p><?php endif; ?>

<table>
    <thead><tr><th>#</th><th>Labourer</th><th class="right">Days</th><th class="right">Rate</th><th class="right">Amount</th></tr></thead>
    <tbody>
    <?php foreach ($lines as $i => $ln): ?>
        <tr>
            <td><?= $i + 1 ?></td>
            <td><?= esc($ln['labourer_name'] ?? '') ?></td>
            <td class="right"><?= number_format((float) $ln['days'], 2) ?></td>
            <td class="right">₹ <?= number_format((float) $ln['day_rate'], 2) ?></td>
            <td class="right">₹ <?= number_format((float) $ln['amount'], 2) ?></td>
        </tr>
    <?php endforeach; ?>
    <tr>
        <td colspan="4" class="right"><strong>Total</strong></td>
        <td class="right"><strong>₹ <?= number_format((float) ($header['total_amount'] ?? 0), 2) ?></strong></td>
    </tr>
    </tbody>
</table>

<div class="sig">
    <div>Prepared by</div>
    <div>Received / Paid by</div>
</div>
</body>
</html>
