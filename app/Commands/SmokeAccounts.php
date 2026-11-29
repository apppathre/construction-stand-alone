<?php

namespace App\Commands;

use App\Services\AccountMoneyService;
use App\Services\AccountReportService;
use App\Services\BooksPostingService;
use App\Services\PurchaseEntryService;
use App\Services\PurchaseGrnService;
use App\Services\PurchaseOrderService;
use App\Services\PurchaseReturnService;
use App\Services\StockMovementService;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use Config\Books;

/** construction:smoke-accounts — GRN → PE → Payment → PurchaseReturn → TB/DayBook. */
class SmokeAccounts extends BaseCommand
{
    protected $group       = 'Construction';
    protected $name        = 'construction:smoke-accounts';
    protected $description = 'Smoke-test accounts chain GRN→PE→Payment→PurchaseReturn→TB/DayBook.';

    public function run(array $params)
    {
        $db   = db_connect();
        $fail = 0;
        $ok   = static function (string $label, bool $pass, string $detail = '') use (&$fail): void {
            CLI::write(($pass ? '[OK] ' : '[FAIL] ') . $label . ($detail !== '' ? ' — ' . $detail : ''), $pass ? 'green' : 'red');
            if (! $pass) {
                $fail++;
            }
        };

        foreach (['purchase_orders', 'grns', 'purchase_entries', 'purchase_returns', 'ledgers', 'acc_vouchers', 'ledger_entries', 'vendors', 'items', 'locations'] as $t) {
            $ok('table ' . $t, $db->tableExists($t));
        }
        foreach ([
            'purchaseEntry', 'accountPayment', 'accountDayBook', 'accountTrialBalance',
            'cashBankBook', 'creditorsOutstanding', 'debtorsOutstanding', 'paymentRegister', 'receiptRegister',
        ] as $m) {
            $ok('menu ' . $m, $db->table('menu_main')->where('menu_key', $m)->countAllResults() > 0);
        }
        $ok('purchase_return posts_money', \Config\TransactionTypes::postsMoney('purchase_return'));

        $admin = $db->table('users')->where(['role' => 'ADMIN', 'is_active' => 1])->get()->getRowArray();
        $uid   = (int) ($admin['id'] ?? 0);
        $ok('admin user', $uid > 0);
        if ($uid <= 0) {
            return EXIT_ERROR;
        }

        $tag   = 'SMOKE-ACC-' . date('ymdHis');
        $now   = date('Y-m-d H:i:s');
        $today = date('Y-m-d');

        foreach (['CASH', 'BANK', 'PURCH'] as $code) {
            $ok('ledger ' . $code, $db->table(Books::LEDGER_TABLE)->where('code', $code)->countAllResults() > 0);
        }
        $cash = $db->table(Books::LEDGER_TABLE)->where('code', 'CASH')->get()->getRowArray();
        $cashId = (int) ($cash['id'] ?? 0);

        $vendor = $db->table('vendors')->where('is_active', 1)->orderBy('id')->get()->getRowArray();
        if (! $vendor) {
            $db->table('vendors')->insert([
                'name' => $tag . ' Vendor', 'is_active' => 1, 'created_at' => $now, 'updated_at' => $now,
            ]);
            $vendor = $db->table('vendors')->where('id', (int) $db->insertID())->get()->getRowArray();
        }
        $ok('vendor', $vendor !== null);
        $vendorId = (int) $vendor['id'];

        $central = $db->table('locations')->where('is_central', 1)->orderBy('id')->get()->getRowArray()
            ?: $db->table('locations')->orderBy('id')->get()->getRowArray();
        if (! $central) {
            $db->table('locations')->insert([
                'code' => 'SMK-AC', 'name' => $tag . ' Central', 'is_central' => 1, 'is_active' => 1,
                'created_at' => $now, 'updated_at' => $now,
            ]);
            $central = $db->table('locations')->where('id', (int) $db->insertID())->get()->getRowArray();
        }
        $centId = (int) $central['id'];
        $ok('location', $centId > 0);

        $project = $db->table('projects')->orderBy('id')->get()->getRowArray();
        $pid     = (int) ($project['id'] ?? 0);

        $item = $db->table('items')->where('is_active', 1)->orderBy('id')->get()->getRowArray();
        if (! $item) {
            CLI::error('No active item — abort');

            return EXIT_ERROR;
        }
        $itemId = (int) $item['id'];
        $unit   = (string) ($item['default_unit'] ?? 'Nos');
        if ($unit === '' && $db->tableExists('item_units')) {
            $u = $db->table('item_units')->where('item_id', $itemId)->orderBy('id')->get()->getRow();
            $unit = $u ? (string) $u->unit_code : 'Nos';
        }
        if ($unit === '') {
            $unit = 'Nos';
        }

        $qty   = 10.0;
        $rate  = 50.0;
        $peAmt = round($qty * $rate, 2);
        $payAmt = 200.0;
        $prQty  = 2.0;
        $prAmt  = round($prQty * $rate, 2);

        $stock  = new StockMovementService($db);
        $books  = new BooksPostingService($db);
        $before = $stock->onHand($centId, $itemId, $unit);
        CLI::write("  tag={$tag} item={$itemId} unit={$unit} onHand={$before}");

        // —— PO + GRN (stock only) ——
        $poSvc = new PurchaseOrderService($db);
        $poRes = $poSvc->save([
            'project_id'         => $pid ?: null,
            'vendor_id'          => $vendorId,
            'target_location_id' => $centId,
            'po_date'            => $today,
            'narration'          => $tag,
        ], [[
            'item_id'     => $itemId,
            'unit_code'   => $unit,
            'ordered_qty' => $qty,
            'unit_rate'   => $rate,
            'tax_percent' => 0,
        ]], $uid, null);
        $ok('PO save', ! empty($poRes['ok']), (string) ($poRes['message'] ?? ''));
        $poId = (int) ($poRes['id'] ?? 0);
        if ($poId <= 0) {
            return EXIT_ERROR;
        }
        $sub = $poSvc->transition($poId, 'submit', $uid);
        if (empty($sub['ok'])) {
            CLI::write('  PO submit skipped: ' . ($sub['message'] ?? ''), 'yellow');
        }
        $ap = $poSvc->transition($poId, 'approve', $uid);
        $ok('PO approve', ! empty($ap['ok']), (string) ($ap['message'] ?? ''));

        $poLine = $db->table('po_items')->where('po_id', $poId)->orderBy('id')->get()->getRowArray();
        $grnSvc = new PurchaseGrnService($db);
        $grnRes = $grnSvc->save([
            'po_id'         => $poId,
            'location_id'   => $centId,
            'vendor_id'     => $vendorId,
            'received_date' => $today,
            'challan_no'    => $tag,
            'narration'     => $tag,
        ], [[
            'po_item_id'   => (int) ($poLine['id'] ?? 0) ?: null,
            'item_id'      => $itemId,
            'unit_code'    => $unit,
            'qty_received' => $qty,
            'unit_rate'    => $rate,
        ]], $uid, null);
        $ok('GRN save', ! empty($grnRes['ok']), (string) ($grnRes['message'] ?? ''));
        $grnId = (int) ($grnRes['id'] ?? 0);
        if ($grnId <= 0) {
            return EXIT_ERROR;
        }
        foreach (['submit', 'approve', 'post'] as $act) {
            $r = $grnSvc->transition($grnId, $act, $uid);
            if (empty($r['ok']) && $act === 'submit') {
                CLI::write('  GRN submit skipped: ' . ($r['message'] ?? ''), 'yellow');
                continue;
            }
            $ok('GRN ' . $act, ! empty($r['ok']), (string) ($r['message'] ?? ''));
            if ($act !== 'submit' && empty($r['ok'])) {
                return EXIT_ERROR;
            }
        }
        $afterGrn = $stock->onHand($centId, $itemId, $unit);
        $ok('GRN stock in', abs($afterGrn - ($before + $qty)) < 0.01, "got {$afterGrn}");
        $grnMoney = (int) $db->table(Books::MONEY_TABLE)
            ->where(['voucher_type' => 'purchase_grn', 'source_voucher_id' => $grnId, 'status' => Books::LOG_ACTIVE])
            ->countAllResults();
        $ok('GRN no money', $grnMoney === 0);

        // —— Purchase Entry (money) ——
        $grnItem = $db->table('grn_items')->where('grn_id', $grnId)->orderBy('id')->get()->getRowArray();
        $peSvc   = new PurchaseEntryService($db);
        $partyId = $peSvc->vendorLedgerId($vendorId);
        $ok('vendor ledger', $partyId > 0);
        $balBefore = $books->ledgerBalance($partyId, $today);
        $cashBefore = $books->ledgerBalance($cashId, $today);

        $peRes   = $peSvc->save([
            'vendor_id' => $vendorId,
            'grn_id'    => $grnId,
            'pe_date'   => $today,
            'narration' => $tag,
        ], [[
            'grn_item_id' => (int) ($grnItem['id'] ?? 0) ?: null,
            'item_id'     => $itemId,
            'unit_code'   => $unit,
            'qty'         => $qty,
            'rate'        => $rate,
        ]], null, $uid, true);
        $ok('PE save+post', ! empty($peRes['ok']), (string) ($peRes['message'] ?? ''));
        $peId = (int) ($peRes['id'] ?? 0);
        if ($peId <= 0) {
            return EXIT_ERROR;
        }
        $pe = $db->table('purchase_entries')->where('id', $peId)->get()->getRowArray();
        $ok('PE status POSTED', ($pe['status'] ?? '') === 'POSTED');
        $accId = (int) ($pe['acc_voucher_id'] ?? 0);
        $ok('PE acc_voucher', $accId > 0);
        $peLines = $db->table(Books::MONEY_TABLE)
            ->where(['voucher_id' => $accId, 'status' => Books::LOG_ACTIVE])
            ->get()->getResultArray();
        $dr = $cr = 0.0;
        foreach ($peLines as $ln) {
            if (($ln['side'] ?? '') === Books::SIDE_DR) {
                $dr += (float) $ln['amount'];
            } else {
                $cr += (float) $ln['amount'];
            }
        }
        $ok('PE money balanced', abs($dr - $cr) < 0.01 && abs($dr - $peAmt) < 0.01, "Dr {$dr} Cr {$cr}");

        $balAfterPe = $books->ledgerBalance($partyId, $today);
        // PE credits vendor → Dr−Cr falls by peAmt
        $ok('vendor owed delta after PE', abs(($balAfterPe - $balBefore) + $peAmt) < 0.01, "Δ=" . ($balAfterPe - $balBefore));

        // —— Payment ——
        $moneySvc = new AccountMoneyService($db);
        $payRes   = $moneySvc->save('payment', [
            'voucher_date'    => $today,
            'party_ledger_id' => $partyId,
            'cash_ledger_id'  => $cashId,
            'amount'          => $payAmt,
            'narration'       => $tag . ' payment',
        ], $uid);
        $ok('Payment save', ! empty($payRes['ok']), (string) ($payRes['message'] ?? ''));
        $balAfterPay = $books->ledgerBalance($partyId, $today);
        $ok('vendor delta after payment', abs(($balAfterPay - $balAfterPe) - $payAmt) < 0.01, "Δ=" . ($balAfterPay - $balAfterPe));
        $cashAfterPay = $books->ledgerBalance($cashId, $today);
        $ok('cash moved', abs(($cashAfterPay - $cashBefore) + $payAmt) < 0.01, "cashΔ=" . ($cashAfterPay - $cashBefore));

        // —— Purchase Return (stock + money reverse) ——
        $prSvc = new PurchaseReturnService($db);
        $prHeader = [
            'vendor_id'   => $vendorId,
            'location_id' => $centId,
            'return_date' => $today,
            'reason'      => $tag,
        ];
        if ($db->fieldExists('grn_id', 'purchase_returns')) {
            $prHeader['grn_id'] = $grnId;
        }
        $prRes = $prSvc->save($prHeader, [[
            'item_id'      => $itemId,
            'unit_code'    => $unit,
            'qty_returned' => $prQty,
            'unit_rate'    => $rate,
        ]], $uid, null);
        $ok('PR save', ! empty($prRes['ok']), (string) ($prRes['message'] ?? ''));
        $prId = (int) ($prRes['id'] ?? 0);
        if ($prId <= 0) {
            return EXIT_ERROR;
        }
        foreach (['submit', 'approve', 'post'] as $act) {
            $r = $prSvc->transition($prId, $act, $uid);
            if (empty($r['ok']) && $act === 'submit') {
                CLI::write('  PR submit skipped: ' . ($r['message'] ?? ''), 'yellow');
                continue;
            }
            $ok('PR ' . $act, ! empty($r['ok']), (string) ($r['message'] ?? ''));
            if ($act !== 'submit' && empty($r['ok'])) {
                return EXIT_ERROR;
            }
        }
        $afterPr = $stock->onHand($centId, $itemId, $unit);
        $ok('PR stock out', abs($afterPr - ($afterGrn - $prQty)) < 0.01, "got {$afterPr}");
        $prRow = $db->table('purchase_returns')->where('id', $prId)->get()->getRowArray();
        $prAcc = (int) ($prRow['acc_voucher_id'] ?? 0);
        if ($prAcc <= 0) {
            $acc = $db->table(Books::VOUCHER_TABLE)
                ->where(['source_doc_type' => 'PR', 'source_doc_id' => $prId])
                ->orderBy('id', 'DESC')->get()->getRowArray();
            $prAcc = (int) ($acc['id'] ?? 0);
        }
        $ok('PR money voucher', $prAcc > 0);
        $prMoney = $db->table(Books::MONEY_TABLE)
            ->where(['voucher_id' => $prAcc, 'status' => Books::LOG_ACTIVE])
            ->get()->getResultArray();
        $prDr = $prCr = 0.0;
        foreach ($prMoney as $ln) {
            if (($ln['side'] ?? '') === Books::SIDE_DR) {
                $prDr += (float) $ln['amount'];
            } else {
                $prCr += (float) $ln['amount'];
            }
        }
        $ok('PR money reverse balanced', abs($prDr - $prCr) < 0.01 && abs($prDr - $prAmt) < 0.01, "Dr {$prDr} Cr {$prCr}");
        $balAfterPr = $books->ledgerBalance($partyId, $today);
        // PR Dr vendor → balance rises by prAmt
        $ok('vendor delta after PR', abs(($balAfterPr - $balAfterPay) - $prAmt) < 0.01, "Δ=" . ($balAfterPr - $balAfterPay));
        $ok('vendor net delta smoke chain', abs(($balAfterPr - $balBefore) - (-$peAmt + $payAmt + $prAmt)) < 0.01, "netΔ=" . ($balAfterPr - $balBefore));

        // —— Reports ——
        $rpt = new AccountReportService($db);
        $tb  = $rpt->trialBalance($today);
        $ok('Trial Balance runs', ! empty($tb['ok']));
        $ok('Trial Balance difference 0', abs((float) ($tb['difference'] ?? 99)) < 0.01, 'diff=' . ($tb['difference'] ?? '?'));
        $dbook = $rpt->dayBook($today, $today);
        $ok('Day Book rows', ! empty($dbook['ok']) && count($dbook['rows'] ?? []) > 0, 'rows=' . count($dbook['rows'] ?? []));
        $ok('Day Book voucher groups', count($dbook['vouchers'] ?? []) > 0);
        $cred = $rpt->creditorsOutstanding($today);
        $ok('Creditors outstanding runs', ! empty($cred['ok']));
        $cb = $rpt->cashBankBook($today, $today, $cashId);
        $ok('Cash/Bank book runs', ! empty($cb['ok']));
        $preg = $rpt->paymentRegister($today, $today);
        $ok('Payment register has smoke', ! empty($preg['ok']) && count(array_filter($preg['rows'] ?? [], static fn ($r) => str_contains((string) ($r['narration'] ?? ''), 'SMOKE-ACC-'))) > 0);

        CLI::write($fail === 0 ? 'Accounts smoke PASSED' : "Accounts smoke FAILED ({$fail})", $fail === 0 ? 'green' : 'red');

        return $fail === 0 ? EXIT_SUCCESS : EXIT_ERROR;
    }
}
