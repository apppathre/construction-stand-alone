<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Contractor payment <?= esc($bill['bill_no'] ?? '') ?></title>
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
<p><strong>Contractor payment voucher</strong> — <?= esc($bill['bill_no'] ?? '') ?></p>
<p class="muted">
    Bill date: <?= esc($bill['bill_date'] ?? '') ?>
    · Project: <?= esc($bill['project_name'] ?? '') ?>
    · WO: <?= esc($bill['wo_number'] ?? '') ?>
</p>
<p>Party: <strong><?= esc($bill['contractor_name'] ?? '') ?></strong></p>

<table>
    <thead><tr><th>Particulars</th><th class="right">Amount</th></tr></thead>
    <tbody>
    <tr><td>Gross</td><td class="right">₹ <?= number_format((float) ($bill['gross_amount'] ?? 0), 2) ?></td></tr>
    <tr><td>Advance deducted</td><td class="right">₹ <?= number_format((float) ($bill['advance_deducted'] ?? 0), 2) ?></td></tr>
    <tr><td>Retention held</td><td class="right">₹ <?= number_format((float) ($bill['retention_held'] ?? 0), 2) ?></td></tr>
    <tr><td><strong>Net payable</strong></td><td class="right"><strong>₹ <?= number_format((float) ($bill['net_payable'] ?? 0), 2) ?></strong></td></tr>
    <tr><td>Paid to date</td><td class="right">₹ <?= number_format((float) ($bill['paid_amount'] ?? 0), 2) ?></td></tr>
    <tr><td>Balance due</td><td class="right">₹ <?= number_format((float) (($bill['net_payable'] ?? 0) - ($bill['paid_amount'] ?? 0)), 2) ?></td></tr>
    </tbody>
</table>

<?php if (! empty($payments)): ?>
<h3 style="margin-top:1.5rem;font-size:1.05rem">Payment history</h3>
<table>
    <thead><tr><th>Date</th><th>Mode</th><th>Narration</th><th class="right">Amount</th></tr></thead>
    <tbody>
    <?php foreach ($payments as $p): ?>
        <tr>
            <td><?= esc($p['pay_date']) ?></td>
            <td><?= esc($p['mode']) ?></td>
            <td><?= esc($p['narration'] ?? '') ?></td>
            <td class="right">₹ <?= number_format((float) $p['amount'], 2) ?></td>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table>
<?php endif; ?>

<div class="sig">
    <div>Authorised</div>
    <div>Received by</div>
</div>
</body>
</html>
