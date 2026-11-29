<?php

namespace App\Services;

use CodeIgniter\Database\BaseConnection;

/**
 * Project-wise expense: Purchase (PE) + Material issues + Labor (wage/TL/contractor paid).
 * Dates filter on each source's natural movement/pay/bill date.
 */
class ProjectExpenseReportService
{
    private BaseConnection $db;

    public function __construct(?BaseConnection $db = null)
    {
        $this->db = $db ?? db_connect();
    }

    /**
     * @return array{ok:bool,message?:string,project?:array,from?:string,to?:string,summary?:array,details?:array}
     */
    public function report(int $projectId, string $from, string $to, string $view = 'summary'): array
    {
        if ($projectId <= 0) {
            return ['ok' => false, 'message' => 'Select a project.'];
        }
        if (! $this->db->tableExists('projects')) {
            return ['ok' => false, 'message' => 'Projects table missing.'];
        }
        $project = $this->db->table('projects')->where('id', $projectId)->get()->getRowArray();
        if (! $project) {
            return ['ok' => false, 'message' => 'Project not found.'];
        }
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $from)) {
            $from = (string) ($project['start_date'] ?? '') ?: date('Y-m-01');
        }
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $to)) {
            $to = date('Y-m-d');
        }
        if ($from > $to) {
            [$from, $to] = [$to, $from];
        }

        $purchase = $this->purchaseExpense($projectId, $from, $to);
        $material = $this->materialExpense($projectId, $from, $to);
        $labor    = $this->laborExpense($projectId, $from, $to);

        $estSvc          = new ProjectEstimateService($this->db);
        $materialBudget  = $estSvc->materialBudget($projectId);
        $contractTarget  = round((float) ($project['estimated_value'] ?? 0), 2);
        $actualTotal     = round((float) $purchase['total'] + (float) $material['total'] + (float) $labor['total'], 2);
        // Compare contract target when set; else material estimate budget vs material+purchase actuals.
        $budgetTotal = $contractTarget > 0.009 ? $contractTarget : $materialBudget;
        $variance    = round($budgetTotal - $actualTotal, 2);
        $variancePct = $budgetTotal > 0.009 ? round(($variance / $budgetTotal) * 100, 1) : null;

        $summary = [
            'purchase' => round((float) $purchase['total'], 2),
            'material' => round((float) $material['total'], 2),
            'labor'    => round((float) $labor['total'], 2),
            'total'    => $actualTotal,
            'budget'   => [
                'material_estimate' => $materialBudget,
                'contract_estimate' => $contractTarget,
                'budget_total'      => $budgetTotal,
                'budget_basis'      => $contractTarget > 0.009 ? 'contract' : 'material_estimate',
            ],
            'variance'     => $variance,
            'variance_pct' => $variancePct,
            'buckets'      => [
                ['key' => 'purchase', 'label' => 'Purchase (billed PE)', 'amount' => round((float) $purchase['total'], 2)],
                ['key' => 'material', 'label' => 'Material consumption (issues)', 'amount' => round((float) $material['total'], 2)],
                ['key' => 'labor', 'label' => 'Labor (wages + temp + contractor paid)', 'amount' => round((float) $labor['total'], 2)],
            ],
        ];

        $out = [
            'ok'      => true,
            'project' => $project,
            'from'    => $from,
            'to'      => $to,
            'view'    => $view === 'detail' ? 'detail' : 'summary',
            'summary' => $summary,
        ];

        if ($view === 'detail') {
            $out['details'] = [
                'purchase'  => $purchase['rows'],
                'material'  => $material['rows'],
                'labor'     => $labor['rows'],
                'estimates' => $estSvc->detailLines($projectId),
            ];
        }

        return $out;
    }

    /** Default from = project start_date (or created_at / month start), to = today. */
    public function defaultRange(int $projectId): array
    {
        $to = date('Y-m-d');
        $from = date('Y-m-01');
        if ($projectId > 0 && $this->db->tableExists('projects')) {
            $p = $this->db->table('projects')->where('id', $projectId)->get()->getRowArray();
            if ($p) {
                if (! empty($p['start_date'])) {
                    $from = (string) $p['start_date'];
                } elseif (! empty($p['created_at'])) {
                    $from = substr((string) $p['created_at'], 0, 10);
                }
            }
        }

        return ['from' => $from, 'to' => $to];
    }

    /**
     * POSTED purchase entries attributed via GRN → PO.project_id or location.project_id.
     *
     * @return array{total:float,rows:list<array>}
     */
    private function purchaseExpense(int $projectId, string $from, string $to): array
    {
        if (! $this->db->tableExists('purchase_entries')) {
            return ['total' => 0.0, 'rows' => []];
        }
        $b = $this->db->table('purchase_entries pe')
            ->select('pe.id, pe.pe_number, pe.pe_date, pe.total_amount, pe.vendor_id, v.name AS vendor_name, g.grn_number')
            ->join('vendors v', 'v.id = pe.vendor_id', 'left')
            ->join('grns g', 'g.id = pe.grn_id', 'left')
            ->join('purchase_orders po', 'po.id = g.po_id', 'left')
            ->join('locations loc', 'loc.id = g.location_id', 'left')
            ->where('pe.status', 'POSTED')
            ->where('pe.pe_date >=', $from)
            ->where('pe.pe_date <=', $to)
            ->groupStart()
                ->where('po.project_id', $projectId)
                ->orWhere('loc.project_id', $projectId)
            ->groupEnd()
            ->orderBy('pe.pe_date')
            ->orderBy('pe.id');

        $rows = $b->get()->getResultArray();
        $total = 0.0;
        $out = [];
        foreach ($rows as $r) {
            $amt = round((float) ($r['total_amount'] ?? 0), 2);
            $total += $amt;
            $out[] = [
                'date'    => (string) ($r['pe_date'] ?? ''),
                'ref'     => (string) ($r['pe_number'] ?? ''),
                'party'   => (string) ($r['vendor_name'] ?? ''),
                'note'    => (string) ($r['grn_number'] ?? ''),
                'amount'  => $amt,
                'bucket'  => 'purchase',
            ];
        }

        return ['total' => round($total, 2), 'rows' => $out];
    }

    /**
     * Posted material issues: SUM(qty_issued × unit_cost).
     *
     * @return array{total:float,rows:list<array>}
     */
    private function materialExpense(int $projectId, string $from, string $to): array
    {
        if (! $this->db->tableExists('material_issues') || ! $this->db->tableExists('material_issue_items')) {
            return ['total' => 0.0, 'rows' => []];
        }
        $rows = $this->db->table('material_issue_items mi')
            ->select('m.issue_no, m.issue_date, mi.qty_issued, mi.unit_cost, mi.unit_code, i.name AS item_name, i.sku')
            ->join('material_issues m', 'm.id = mi.issue_id', 'inner')
            ->join('items i', 'i.id = mi.item_id', 'left')
            ->where('m.project_id', $projectId)
            ->whereIn('m.status', ['POSTED', 'IN_TRANSIT', 'RECEIVED'])
            ->where('m.issue_date >=', $from)
            ->where('m.issue_date <=', $to)
            ->orderBy('m.issue_date')
            ->orderBy('m.id')
            ->get()->getResultArray();

        $total = 0.0;
        $out = [];
        foreach ($rows as $r) {
            $amt = round((float) ($r['qty_issued'] ?? 0) * (float) ($r['unit_cost'] ?? 0), 2);
            $total += $amt;
            $out[] = [
                'date'   => (string) ($r['issue_date'] ?? ''),
                'ref'    => (string) ($r['issue_no'] ?? ''),
                'party'  => (string) ($r['item_name'] ?? $r['sku'] ?? ''),
                'note'   => trim((string) ($r['qty_issued'] ?? '') . ' ' . ($r['unit_code'] ?? '')),
                'amount' => $amt,
                'bucket' => 'material',
            ];
        }

        return ['total' => round($total, 2), 'rows' => $out];
    }

    /**
     * Labor cash/posted: wage runs + temporary pays + contractor paid_amount.
     *
     * @return array{total:float,rows:list<array>}
     */
    private function laborExpense(int $projectId, string $from, string $to): array
    {
        $out = [];
        $total = 0.0;

        if ($this->db->tableExists('labour_wage_payments')) {
            $wages = $this->db->table('labour_wage_payments')
                ->where('project_id', $projectId)
                ->where('status', 'POSTED')
                ->where('pay_date >=', $from)
                ->where('pay_date <=', $to)
                ->orderBy('pay_date')
                ->get()->getResultArray();
            foreach ($wages as $r) {
                $amt = round((float) ($r['total_amount'] ?? 0), 2);
                $total += $amt;
                $out[] = [
                    'date'   => (string) ($r['pay_date'] ?? ''),
                    'ref'    => (string) ($r['pay_no'] ?? ''),
                    'party'  => 'Muster wages',
                    'note'   => trim(($r['period_from'] ?? '') . ' → ' . ($r['period_to'] ?? '')),
                    'amount' => $amt,
                    'bucket' => 'labor',
                ];
            }
        }

        if ($this->db->tableExists('temporary_labour_pays')) {
            $temps = $this->db->table('temporary_labour_pays')
                ->where('project_id', $projectId)
                ->where('status', 'POSTED')
                ->where('pay_date >=', $from)
                ->where('pay_date <=', $to)
                ->orderBy('pay_date')
                ->get()->getResultArray();
            foreach ($temps as $r) {
                $amt = round((float) ($r['amount'] ?? 0), 2);
                $total += $amt;
                $out[] = [
                    'date'   => (string) ($r['pay_date'] ?? ''),
                    'ref'    => (string) ($r['pay_no'] ?? ''),
                    'party'  => (string) ($r['person_name'] ?? 'Temporary'),
                    'note'   => (string) ($r['work_note'] ?? 'Temp labour'),
                    'amount' => $amt,
                    'bucket' => 'labor',
                ];
            }
        }

        if ($this->db->tableExists('contractor_payments')) {
            $bills = $this->db->table('contractor_payments cp')
                ->select('cp.*, c.name AS contractor_name')
                ->join('contractors c', 'c.id = cp.contractor_id', 'left')
                ->where('cp.project_id', $projectId)
                ->where('cp.bill_date >=', $from)
                ->where('cp.bill_date <=', $to)
                ->orderBy('cp.bill_date')
                ->get()->getResultArray();
            foreach ($bills as $r) {
                $amt = round((float) ($r['paid_amount'] ?? 0), 2);
                if ($amt < 0.009) {
                    continue;
                }
                $total += $amt;
                $out[] = [
                    'date'   => (string) ($r['bill_date'] ?? ''),
                    'ref'    => (string) ($r['bill_no'] ?? ''),
                    'party'  => (string) ($r['contractor_name'] ?? 'Contractor'),
                    'note'   => 'Contractor paid',
                    'amount' => $amt,
                    'bucket' => 'labor',
                ];
            }
        }

        usort($out, static fn ($a, $b) => strcmp($a['date'] . $a['ref'], $b['date'] . $b['ref']));

        return ['total' => round($total, 2), 'rows' => $out];
    }
}
