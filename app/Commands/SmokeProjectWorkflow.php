<?php

namespace App\Commands;

use App\Services\MaterialIssueService;
use App\Services\ProjectEstimateService;
use App\Services\ProjectExpenseReportService;
use App\Services\PurchaseEntryService;
use App\Services\PurchaseGrnService;
use App\Services\PurchaseOrderService;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;

/** construction:smoke-project-workflow — estimate → PO → GRN → PE → Issue → expense budget/actual. */
class SmokeProjectWorkflow extends BaseCommand
{
    protected $group       = 'Construction';
    protected $name        = 'construction:smoke-project-workflow';
    protected $description = 'Smoke project estimate→PO→GRN→PE→Issue→expense budget vs actual.';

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

        $admin = $db->table('users')->where(['role' => 'ADMIN', 'is_active' => 1])->get()->getRowArray();
        $uid   = (int) ($admin['id'] ?? 0);
        $ok('admin', $uid > 0);
        if ($uid <= 0) {
            return EXIT_ERROR;
        }

        $tag   = 'SMOKE-PWF-' . date('ymdHis');
        $now   = date('Y-m-d H:i:s');
        $today = date('Y-m-d');

        $proj = $db->table('projects')->orderBy('id')->get()->getRowArray();
        $ok('project', $proj !== null);
        if (! $proj) {
            return EXIT_ERROR;
        }
        $pid = (int) $proj['id'];

        $vendor = $db->table('vendors')->where('is_active', 1)->orderBy('id')->get()->getRowArray();
        if (! $vendor) {
            $db->table('vendors')->insert(['name' => $tag . ' V', 'is_active' => 1, 'created_at' => $now, 'updated_at' => $now]);
            $vendor = $db->table('vendors')->where('id', (int) $db->insertID())->get()->getRowArray();
        }
        $central = $db->table('locations')->where('is_central', 1)->orderBy('id')->get()->getRowArray()
            ?: $db->table('locations')->orderBy('id')->get()->getRowArray();
        if (! $central) {
            CLI::error('No location');
            return EXIT_ERROR;
        }
        // Tie location to project for soft-fill tests
        if ($db->fieldExists('project_id', 'locations')) {
            $db->table('locations')->where('id', (int) $central['id'])->update(['project_id' => $pid]);
        }
        $item = $db->table('items')->where('is_active', 1)->orderBy('id')->get()->getRowArray();
        if (! $item) {
            CLI::error('No item');
            return EXIT_ERROR;
        }
        $itemId = (int) $item['id'];
        $unit   = (string) ($item['default_unit'] ?? 'Nos') ?: 'Nos';
        $centId = (int) $central['id'];
        $estQty = 100.0;
        $estRate = 10.0;
        $buyQty = 20.0;
        $issQty = 5.0;

        // Estimate upsert
        $estSvc = new ProjectEstimateService($db);
        $exist  = $db->table('project_estimates')->where(['project_id' => $pid, 'item_id' => $itemId])->get()->getRowArray();
        if ($exist) {
            $db->table('project_estimates')->where('id', (int) $exist['id'])->update([
                'estimated_qty'  => $estQty,
                'estimated_rate' => $estRate,
                'updated_at'     => $now,
            ]);
        } else {
            $db->table('project_estimates')->insert([
                'project_id'     => $pid,
                'item_id'        => $itemId,
                'estimated_qty'  => $estQty,
                'estimated_rate' => $estRate,
                'notes'          => $tag,
                'created_at'     => $now,
                'updated_at'     => $now,
            ]);
        }
        $budget = $estSvc->materialBudget($pid);
        $ok('material budget >= est line', $budget >= ($estQty * $estRate) - 0.01, (string) $budget);

        // PO (project blank — should soft-fill from location)
        $poSvc = new PurchaseOrderService($db);
        $poRes = $poSvc->save([
            'project_id'         => null,
            'vendor_id'          => (int) $vendor['id'],
            'target_location_id' => $centId,
            'po_date'            => $today,
            'narration'          => $tag,
        ], [[
            'item_id'     => $itemId,
            'unit_code'   => $unit,
            'ordered_qty' => $buyQty,
            'unit_rate'   => $estRate,
            'tax_percent' => 0,
        ]], $uid, null);
        $ok('PO save', ! empty($poRes['ok']), (string) ($poRes['message'] ?? ''));
        $poId = (int) ($poRes['id'] ?? 0);
        $po   = $db->table('purchase_orders')->where('id', $poId)->get()->getRowArray();
        $ok('PO project soft-filled', (int) ($po['project_id'] ?? 0) === $pid, 'project_id=' . ($po['project_id'] ?? ''));

        $poSvc->transition($poId, 'submit', $uid);
        $ap = $poSvc->transition($poId, 'approve', $uid);
        $ok('PO approve', ! empty($ap['ok']), (string) ($ap['message'] ?? ''));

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
            'qty_received' => $buyQty,
            'unit_rate'    => $estRate,
        ]], $uid, null);
        $ok('GRN save', ! empty($grnRes['ok']), (string) ($grnRes['message'] ?? ''));
        $grnId = (int) ($grnRes['id'] ?? 0);
        foreach (['submit', 'approve', 'post'] as $act) {
            $r = $grnSvc->transition($grnId, $act, $uid);
            if (empty($r['ok']) && $act === 'submit') {
                continue;
            }
            $ok('GRN ' . $act, ! empty($r['ok']), (string) ($r['message'] ?? ''));
            if ($act !== 'submit' && empty($r['ok'])) {
                return EXIT_ERROR;
            }
        }

        $grnItem = $db->table('grn_items')->where('grn_id', $grnId)->orderBy('id')->get()->getRowArray();
        $peSvc   = new PurchaseEntryService($db);
        $peRes   = $peSvc->save([
            'vendor_id' => (int) $vendor['id'],
            'grn_id'    => $grnId,
            'pe_date'   => $today,
            'narration' => $tag,
        ], [[
            'grn_item_id' => (int) ($grnItem['id'] ?? 0) ?: null,
            'item_id'     => $itemId,
            'unit_code'   => $unit,
            'qty'         => $buyQty,
            'rate'        => $estRate,
        ]], null, $uid, true);
        $ok('PE post', ! empty($peRes['ok']), (string) ($peRes['message'] ?? ''));

        // Issue with blank project — soft-fill from location
        $miSvc = new MaterialIssueService($db);
        $miRes = $miSvc->save([
            'project_id'     => null,
            'location_id'    => $centId,
            'issued_to_name' => $tag,
            'issue_date'     => $today,
            'narration'      => $tag,
        ], [[
            'item_id'    => $itemId,
            'unit_code'  => $unit,
            'qty_issued' => $issQty,
            'unit_cost'  => $estRate,
        ]], $uid, null);
        $ok('Issue save', ! empty($miRes['ok']), (string) ($miRes['message'] ?? ''));
        $miId = (int) ($miRes['id'] ?? 0);
        $mi   = $db->table('material_issues')->where('id', $miId)->get()->getRowArray();
        $ok('Issue project soft-filled', (int) ($mi['project_id'] ?? 0) === $pid);

        foreach (['submit', 'approve', 'post'] as $act) {
            $r = $miSvc->transition($miId, $act, $uid);
            if (empty($r['ok']) && $act === 'submit') {
                continue;
            }
            $ok('Issue ' . $act, ! empty($r['ok']), (string) ($r['message'] ?? ''));
        }

        $issued = $estSvc->issuedQtyByItem($pid);
        $ok('estimate issued qty', abs(($issued[$itemId] ?? 0) - $issQty) < 0.01 || ($issued[$itemId] ?? 0) >= $issQty - 0.01, (string) ($issued[$itemId] ?? 0));

        $exp = new ProjectExpenseReportService($db);
        $range = $exp->defaultRange($pid);
        $rep = $exp->report($pid, $range['from'], $range['to'], 'detail');
        $ok('expense report ok', ! empty($rep['ok']));
        $ok('expense has budget', isset($rep['summary']['budget']['material_estimate'], $rep['summary']['variance']));
        $ok('expense purchase > 0', (float) ($rep['summary']['purchase'] ?? 0) > 0, (string) ($rep['summary']['purchase'] ?? 0));
        $ok('expense material > 0', (float) ($rep['summary']['material'] ?? 0) > 0, (string) ($rep['summary']['material'] ?? 0));
        $ok('detail estimates', count($rep['details']['estimates'] ?? []) > 0);

        // Over-estimate soft warning path (non-blocking)
        $hints = $estSvc->issueHints($pid, [['item_id' => $itemId, 'qty_issued' => 9999]], null);
        $ok('issue over-estimate warns', $hints !== []);

        CLI::write($fail === 0 ? 'Project workflow smoke PASSED' : "Project workflow smoke FAILED ({$fail})", $fail === 0 ? 'green' : 'red');

        return $fail === 0 ? EXIT_SUCCESS : EXIT_ERROR;
    }
}
