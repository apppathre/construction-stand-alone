<?php

namespace App\Commands;

use App\Services\MaterialIssueService;
use App\Services\MaterialReturnService;
use App\Services\PurchaseGrnService;
use App\Services\PurchaseOrderService;
use App\Services\StockJournalService;
use App\Services\StockMovementService;
use App\Services\StockTransferService;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;

/** construction:smoke-inventory — PO → GRN → Issue → Return → Transfer → Physical → ledger. */
class SmokeInventory extends BaseCommand
{
    protected $group       = 'Construction';
    protected $name        = 'construction:smoke-inventory';
    protected $description = 'Smoke-test inventory flow PO→GRN→Issue→Return→Transfer→Physical→ledger.';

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

        foreach (['purchase_orders', 'grns', 'material_issues', 'material_returns', 'stock_transfers', 'stock_journals', 'stock_movements', 'items', 'locations', 'vendors'] as $t) {
            $ok('table ' . $t, $db->tableExists($t));
        }
        foreach ([
            'purchaseOrder', 'purchaseGrn', 'materialIssue', 'materialReturn', 'stockTransfer', 'stockJournal', 'stockLedger',
            'grp_inv_reports', 'stockValuation', 'itemConsumption', 'purchaseRegister', 'issueRegister', 'stockInTransit',
        ] as $m) {
            $ok('menu ' . $m, $db->table('menu_main')->where('menu_key', $m)->countAllResults() > 0);
        }

        $admin = $db->table('users')->where(['role' => 'ADMIN', 'is_active' => 1])->get()->getRowArray();
        $uid   = (int) ($admin['id'] ?? 0);
        $ok('admin user', $uid > 0);
        if ($uid <= 0) {
            return EXIT_ERROR;
        }

        $tag  = 'SMOKE-INV-' . date('ymdHis');
        $now  = date('Y-m-d H:i:s');
        $today = date('Y-m-d');

        // —— masters ——
        $vendor = $db->table('vendors')->where('is_active', 1)->orderBy('id')->get()->getRowArray();
        if (! $vendor) {
            $db->table('vendors')->insert([
                'name' => $tag . ' Vendor', 'is_active' => 1, 'created_at' => $now, 'updated_at' => $now,
            ]);
            $vendor = $db->table('vendors')->where('id', (int) $db->insertID())->get()->getRowArray();
        }
        $ok('vendor', $vendor !== null);

        $central = $db->table('locations')->where('is_central', 1)->orderBy('id')->get()->getRowArray()
            ?: $db->table('locations')->orderBy('id')->get()->getRowArray();
        if (! $central) {
            $db->table('locations')->insert([
                'code' => 'SMK-C', 'name' => $tag . ' Central', 'is_central' => 1, 'is_active' => 1,
                'created_at' => $now, 'updated_at' => $now,
            ]);
            $central = $db->table('locations')->where('id', (int) $db->insertID())->get()->getRowArray();
        }
        $site = $db->table('locations')->where('is_central', 0)->where('id !=', (int) $central['id'])->orderBy('id')->get()->getRowArray();
        if (! $site) {
            $db->table('locations')->insert([
                'code' => 'SMK-S', 'name' => $tag . ' Site', 'is_central' => 0, 'is_active' => 1,
                'created_at' => $now, 'updated_at' => $now,
            ]);
            $site = $db->table('locations')->where('id', (int) $db->insertID())->get()->getRowArray();
        }
        $ok('locations', $central !== null && $site !== null && (int) $central['id'] !== (int) $site['id']);

        $project = $db->table('projects')->orderBy('id')->get()->getRowArray();
        $pid     = (int) ($project['id'] ?? 0);
        $ok('project', $pid > 0);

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
        // Raise reorder so low-stock path is exercisable later if qty dips
        if ($db->fieldExists('reorder_level', 'items')) {
            $db->table('items')->where('id', $itemId)->update(['reorder_level' => 1000]);
        }

        $stock   = new StockMovementService($db);
        $centId  = (int) $central['id'];
        $siteId  = (int) $site['id'];
        $beforeC = $stock->onHand($centId, $itemId, $unit);
        CLI::write("  item={$itemId} unit={$unit} centralOnHand={$beforeC}");

        $qtyPo = 20.0;

        // —— PO (no stock) ——
        $poSvc = new PurchaseOrderService($db);
        $poRes = $poSvc->save([
            'project_id'         => $pid ?: null,
            'vendor_id'          => (int) $vendor['id'],
            'target_location_id' => $centId,
            'po_date'            => $today,
            'narration'          => $tag,
        ], [[
            'item_id'     => $itemId,
            'unit_code'   => $unit,
            'ordered_qty' => $qtyPo,
            'unit_rate'   => 10,
            'tax_percent' => 0,
        ]], $uid, null);
        $ok('PO save', ! empty($poRes['ok']), (string) ($poRes['message'] ?? ''));
        $poId = (int) ($poRes['id'] ?? 0);
        if ($poId <= 0) {
            return EXIT_ERROR;
        }
        $sub = $poSvc->transition($poId, 'submit', $uid);
        if (empty($sub['ok'])) {
            // org may allow approve from DRAFT
            CLI::write('  submit skipped: ' . ($sub['message'] ?? ''), 'yellow');
        } else {
            $ok('PO submit', true);
        }
        $ap = $poSvc->transition($poId, 'approve', $uid);
        $ok('PO approve', ! empty($ap['ok']), (string) ($ap['message'] ?? ''));
        $movesAfterPo = (int) $db->table('stock_movements')->where(['reference_type' => 'PO', 'reference_id' => $poId])->countAllResults();
        $ok('PO no stock moves', $movesAfterPo === 0);

        // —— GRN ——
        $poLine = $db->table('po_items')->where('po_id', $poId)->orderBy('id')->get()->getRowArray();
        $grnSvc = new PurchaseGrnService($db);
        $grnRes = $grnSvc->save([
            'po_id'         => $poId,
            'location_id'   => $centId,
            'vendor_id'     => (int) $vendor['id'],
            'received_date' => $today,
            'challan_no'    => $tag,
            'narration'     => $tag,
        ], [[
            'po_item_id'   => (int) ($poLine['id'] ?? 0) ?: null,
            'item_id'      => $itemId,
            'unit_code'    => $unit,
            'qty_received' => $qtyPo,
            'unit_rate'    => 10,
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
        $grnMoves = (int) $db->table('stock_movements')
            ->where(['reference_type' => 'GRN', 'reference_id' => $grnId, 'movement_type' => StockMovementService::GRN_IN])
            ->countAllResults();
        $afterGrn = $stock->onHand($centId, $itemId, $unit);
        $ok('GRN_IN posted', $grnMoves > 0);
        $ok('on-hand after GRN', abs($afterGrn - ($beforeC + $qtyPo)) < 0.01, "got {$afterGrn}");

        // —— Material Issue ——
        $issQty = 5.0;
        $miSvc  = new MaterialIssueService($db);
        $miRes  = $miSvc->save([
            'project_id'     => $pid ?: null,
            'location_id'    => $centId,
            'issued_to_name' => $tag,
            'issue_date'     => $today,
            'narration'      => $tag,
        ], [[
            'item_id'    => $itemId,
            'unit_code'  => $unit,
            'qty_issued' => $issQty,
            'unit_cost'  => 10,
        ]], $uid, null);
        $ok('Issue save', ! empty($miRes['ok']), (string) ($miRes['message'] ?? ''));
        $miId = (int) ($miRes['id'] ?? 0);
        if ($miId <= 0) {
            return EXIT_ERROR;
        }
        foreach (['submit', 'approve', 'post'] as $act) {
            $r = $miSvc->transition($miId, $act, $uid);
            if (empty($r['ok']) && $act === 'submit') {
                CLI::write('  Issue submit skipped: ' . ($r['message'] ?? ''), 'yellow');
                continue;
            }
            $ok('Issue ' . $act, ! empty($r['ok']), (string) ($r['message'] ?? ''));
        }
        $afterIssue = $stock->onHand($centId, $itemId, $unit);
        $ok('on-hand after ISSUE_OUT', abs($afterIssue - ($afterGrn - $issQty)) < 0.01, "got {$afterIssue}");
        $recv = $miSvc->transition($miId, 'receive', $uid, []);
        $ok('Issue receive', ! empty($recv['ok']), (string) ($recv['message'] ?? ''));

        // —— Material Return (unused back to store) ——
        $retQty = 2.0;
        $mrSvc  = new MaterialReturnService($db);
        $mrRes  = $mrSvc->save([
            'return_type'  => 'SITE_TO_STORE',
            'location_id'  => $centId,
            'reference_id' => $miId,
            'return_date'  => $today,
            'reason'       => $tag,
            'narration'    => $tag,
        ], [[
            'item_id'      => $itemId,
            'unit_code'    => $unit,
            'qty_returned' => $retQty,
            'unit_rate'    => 10,
        ]], $uid, null);
        $ok('Return save/post', ! empty($mrRes['ok']), (string) ($mrRes['message'] ?? ''));
        $mrId = (int) ($mrRes['id'] ?? 0);
        if ($mrId > 0) {
            $mrSvc->transition($mrId, 'receive', $uid);
        }
        $afterRet = $stock->onHand($centId, $itemId, $unit);
        $ok('on-hand after return', abs($afterRet - ($afterIssue + $retQty)) < 0.01, "got {$afterRet}");

        // —— Stock Transfer ——
        $xferQty = 3.0;
        $stSvc   = new StockTransferService($db);
        $stRes   = $stSvc->save([
            'from_location_id' => $centId,
            'to_location_id'   => $siteId,
            'transfer_date'    => $today,
            'narration'        => $tag,
        ], [[
            'item_id'   => $itemId,
            'unit_code' => $unit,
            'qty_sent'  => $xferQty,
        ]], $uid, null);
        $ok('Transfer dispatch', ! empty($stRes['ok']), (string) ($stRes['message'] ?? ''));
        $stId = (int) ($stRes['id'] ?? 0);
        $afterXferOut = $stock->onHand($centId, $itemId, $unit);
        $ok('central after TRANSFER_OUT', abs($afterXferOut - ($afterRet - $xferQty)) < 0.01, "got {$afterXferOut}");
        if ($stId > 0) {
            $rcv = $stSvc->transition($stId, 'receive', $uid);
            $ok('Transfer receive', ! empty($rcv['ok']), (string) ($rcv['message'] ?? ''));
            $siteOh = $stock->onHand($siteId, $itemId, $unit);
            $ok('site after TRANSFER_IN', $siteOh >= $xferQty - 0.01, "got {$siteOh}");
        }

        // —— Physical journal (count +1 vs book) ——
        $book   = $stock->onHand($centId, $itemId, $unit);
        $sjSvc  = new StockJournalService($db);
        $sjRes  = $sjSvc->save([
            'journal_mode' => 'PHYSICAL',
            'location_id'  => $centId,
            'journal_date' => $today,
            'narration'    => $tag,
        ], [[
            'item_id'     => $itemId,
            'unit_code'   => $unit,
            'counted_qty' => $book + 1,
            'qty'         => 1,
            'direction'   => 'in',
            'unit_cost'   => 10,
        ]], $uid, null);
        $ok('Physical save', ! empty($sjRes['ok']), (string) ($sjRes['message'] ?? ''));
        $sjId = (int) ($sjRes['id'] ?? 0);
        if ($sjId > 0) {
            $sjStatus = static function () use ($db, $sjId): string {
                $row = $db->table('stock_journals')->select('status')->where('id', $sjId)->get()->getRow();

                return strtoupper((string) ($row->status ?? ''));
            };
            $st = $sjStatus();
            if ($st === 'DRAFT') {
                $sub = $sjSvc->transition($sjId, 'submit', $uid);
                if (! empty($sub['ok'])) {
                    $st = $sjStatus();
                }
            }
            if (in_array($st, ['DRAFT', 'SUBMITTED'], true)) {
                $ap = $sjSvc->transition($sjId, 'approve', $uid);
                $ok('Physical approve', ! empty($ap['ok']), (string) ($ap['message'] ?? '') . ' status=' . $sjStatus());
                $st = $sjStatus();
            } else {
                $ok('Physical already ' . $st, true);
            }
            if ($st === 'APPROVED') {
                $post = $sjSvc->transition($sjId, 'post', $uid);
                $ok('Physical post', ! empty($post['ok']), (string) ($post['message'] ?? ''));
            } else {
                $ok('Physical ready to post', false, 'status=' . $st);
            }
            $physMoves = (int) $db->table('stock_movements')
                ->groupStart()
                    ->where('reference_type', 'PS')
                    ->orWhere('reference_type', 'SJ')
                ->groupEnd()
                ->where('reference_id', $sjId)
                ->whereIn('movement_type', [StockMovementService::PHYSICAL_IN, StockMovementService::PHYSICAL_OUT])
                ->countAllResults();
            $ok('PHYSICAL move logged', $physMoves > 0);
        }

        // —— Ledger matrix / history ——
        $matrix = $stock->matrix([
            'location_id' => $centId,
            'item_id'     => $itemId,
            'hide_zero'   => false,
        ]);
        $found = false;
        foreach ($matrix['rows'] ?? [] as $row) {
            if ((int) ($row['item_id'] ?? 0) === $itemId && (string) ($row['unit_code'] ?? '') === $unit) {
                $found = true;
                break;
            }
        }
        $ok('ledger matrix has item', $found);
        $hist = $stock->history([
            'location_id' => $centId,
            'item_id'     => $itemId,
            'from'        => date('Y-m-01'),
            'to'          => $today . ' 23:59:59',
            'limit'       => 50,
        ]);
        $ok('ledger history rows', count($hist) > 0, (string) count($hist));

        CLI::write($fail === 0 ? 'smoke:inventory OK' : "smoke:inventory FAILED ({$fail})", $fail === 0 ? 'green' : 'red');

        return $fail === 0 ? EXIT_SUCCESS : EXIT_ERROR;
    }
}
