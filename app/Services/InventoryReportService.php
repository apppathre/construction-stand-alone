<?php

namespace App\Services;

use CodeIgniter\Database\BaseConnection;
use Config\Books;

/**
 * Inventory analytic reports (qty-focused) with shared date/site/item/project filters.
 */
class InventoryReportService
{
    private BaseConnection $db;

    public function __construct(?BaseConnection $db = null)
    {
        $this->db = $db ?? db_connect();
    }

    /**
     * On-hand × avg inbound cost as of $to (inclusive).
     *
     * @param array{location_id?:int,allowed_location_ids?:list<int>,item_id?:int,category?:string,project_id?:int,to?:string} $f
     * @return array{ok:bool,rows:list<array<string,mixed>>,totals:array{qty:float,value:float}}
     */
    public function valuation(array $f): array
    {
        if (! $this->db->tableExists('stock_movements') || ! $this->db->tableExists('items')) {
            return ['ok' => false, 'rows' => [], 'totals' => ['qty' => 0.0, 'value' => 0.0], 'message' => 'Stock tables missing.'];
        }
        $to = (string) ($f['to'] ?? date('Y-m-d'));
        $b  = $this->db->table('stock_movements sm')
            ->select('sm.item_id, sm.unit_code, sm.location_id, SUM(sm.qty_change) AS qty, i.sku, i.name, i.category, l.name AS location_name')
            ->join('items i', 'i.id = sm.item_id', 'inner')
            ->join('locations l', 'l.id = sm.location_id', 'left')
            ->where('sm.created_at <=', $to . ' 23:59:59');
        $this->applyActive($b, 'sm');
        $this->applySiteItem($b, $f, 'sm');
        if (! empty($f['category'])) {
            $b->where('i.category', (string) $f['category']);
        }
        if (! empty($f['project_id'])) {
            $b->groupStart()
                ->where('l.project_id', (int) $f['project_id'])
                ->orWhere('l.is_central', 1)
                ->groupEnd();
        }
        $rows   = [];
        $totQty = 0.0;
        $totVal = 0.0;
        $stock  = new StockMovementService($this->db);
        foreach ($b->groupBy('sm.item_id, sm.unit_code, sm.location_id, i.sku, i.name, i.category, l.name')->get()->getResultArray() as $r) {
            $qty = round((float) ($r['qty'] ?? 0), 3);
            if (abs($qty) < 0.0004) {
                continue;
            }
            $cost  = $stock->averageCost((int) $r['location_id'], (int) $r['item_id'], (string) $r['unit_code']);
            $value = round($qty * $cost, 2);
            $totQty += $qty;
            $totVal += $value;
            $rows[] = [
                'location'  => (string) ($r['location_name'] ?? ''),
                'sku'       => (string) ($r['sku'] ?? ''),
                'item'      => (string) ($r['name'] ?? ''),
                'category'  => (string) ($r['category'] ?? ''),
                'unit_code' => (string) $r['unit_code'],
                'qty'       => $qty,
                'avg_cost'  => $cost,
                'value'     => $value,
            ];
        }
        usort($rows, static fn ($a, $b) => [$a['location'], $a['item'], $a['unit_code']] <=> [$b['location'], $b['item'], $b['unit_code']]);

        return ['ok' => true, 'rows' => $rows, 'totals' => ['qty' => round($totQty, 3), 'value' => round($totVal, 2)]];
    }

    /**
     * ISSUE_OUT (+ optional SALE_OUT) consumption by item/project over date range.
     *
     * @param array{from?:string,to?:string,location_id?:int,allowed_location_ids?:list<int>,item_id?:int,project_id?:int,include_sales?:bool} $f
     * @return array{ok:bool,rows:list<array<string,mixed>>,totals:array{qty:float}}
     */
    public function consumption(array $f): array
    {
        if (! $this->db->tableExists('stock_movements')) {
            return ['ok' => false, 'rows' => [], 'totals' => ['qty' => 0.0], 'message' => 'Stock tables missing.'];
        }
        $types = [StockMovementService::ISSUE_OUT];
        if (! empty($f['include_sales'])) {
            $types[] = StockMovementService::SALE_OUT;
        }
        $from = (string) ($f['from'] ?? date('Y-m-01'));
        $to   = (string) ($f['to'] ?? date('Y-m-d'));
        $b    = $this->db->table('stock_movements sm')
            ->select('sm.item_id, sm.unit_code, sm.movement_type, SUM(ABS(sm.qty_change)) AS qty, i.sku, i.name, l.name AS location_name')
            ->join('items i', 'i.id = sm.item_id', 'left')
            ->join('locations l', 'l.id = sm.location_id', 'left')
            ->whereIn('sm.movement_type', $types)
            ->where('sm.created_at >=', $from . ' 00:00:00')
            ->where('sm.created_at <=', $to . ' 23:59:59');
        $this->applyActive($b, 'sm');
        $this->applySiteItem($b, $f, 'sm');
        if (! empty($f['project_id']) && $this->db->tableExists('material_issues')) {
            $issueIds = array_map(
                static fn ($r) => (int) $r['id'],
                $this->db->table('material_issues')->select('id')->where('project_id', (int) $f['project_id'])->get()->getResultArray()
            );
            if ($issueIds === []) {
                return ['ok' => true, 'rows' => [], 'totals' => ['qty' => 0.0]];
            }
            $b->where('sm.reference_type', 'MI')->whereIn('sm.reference_id', $issueIds);
        }
        $rows  = [];
        $total = 0.0;
        foreach ($b->groupBy('sm.item_id, sm.unit_code, sm.movement_type, i.sku, i.name, l.name')->get()->getResultArray() as $r) {
            $qty = round((float) ($r['qty'] ?? 0), 3);
            $total += $qty;
            $rows[] = [
                'location'  => (string) ($r['location_name'] ?? ''),
                'sku'       => (string) ($r['sku'] ?? ''),
                'item'      => (string) ($r['name'] ?? ''),
                'unit_code' => (string) $r['unit_code'],
                'type'      => (string) $r['movement_type'],
                'qty'       => $qty,
            ];
        }

        return ['ok' => true, 'rows' => $rows, 'totals' => ['qty' => round($total, 3)]];
    }

    /**
     * Posted GRNs (+ truck-originated GRNs) in date range.
     *
     * @param array{from?:string,to?:string,location_id?:int,allowed_location_ids?:list<int>,vendor_id?:int,project_id?:int} $f
     * @return array{ok:bool,rows:list<array<string,mixed>>}
     */
    public function purchaseRegister(array $f): array
    {
        if (! $this->db->tableExists('grns')) {
            return ['ok' => false, 'rows' => [], 'message' => 'GRN table missing.'];
        }
        $from = (string) ($f['from'] ?? date('Y-m-01'));
        $to   = (string) ($f['to'] ?? date('Y-m-d'));
        $b    = $this->db->table('grns g')
            ->select('g.id, g.grn_number, g.received_date, g.status, g.challan_no, v.name AS vendor_name, l.name AS location_name, po.po_number, po.project_id')
            ->join('vendors v', 'v.id = g.vendor_id', 'left')
            ->join('locations l', 'l.id = g.location_id', 'left')
            ->join('purchase_orders po', 'po.id = g.po_id', 'left')
            ->whereIn('g.status', ['POSTED', 'RECEIVED'])
            ->where('g.received_date >=', $from)
            ->where('g.received_date <=', $to)
            ->orderBy('g.received_date', 'desc')
            ->orderBy('g.id', 'desc');
        if (! empty($f['location_id'])) {
            $b->where('g.location_id', (int) $f['location_id']);
        } elseif (! empty($f['allowed_location_ids']) && is_array($f['allowed_location_ids'])) {
            $ids = array_values(array_filter(array_map('intval', $f['allowed_location_ids'])));
            if ($ids === []) {
                return ['ok' => true, 'rows' => []];
            }
            $b->whereIn('g.location_id', $ids);
        }
        if (! empty($f['vendor_id'])) {
            $b->where('g.vendor_id', (int) $f['vendor_id']);
        }
        if (! empty($f['project_id'])) {
            $b->where('po.project_id', (int) $f['project_id']);
        }
        $rows = [];
        foreach ($b->limit(500)->get()->getResultArray() as $r) {
            $lines = $this->db->tableExists('grn_items')
                ? (int) $this->db->table('grn_items')->where('grn_id', (int) $r['id'])->countAllResults()
                : 0;
            $qty = 0.0;
            if ($this->db->tableExists('grn_items')) {
                $sum = $this->db->table('grn_items')->selectSum('qty_received', 'q')->where('grn_id', (int) $r['id'])->get()->getRow();
                $qty = round((float) ($sum->q ?? 0), 3);
            }
            $rows[] = [
                'date'       => (string) $r['received_date'],
                'grn_number' => (string) $r['grn_number'],
                'po_number'  => (string) ($r['po_number'] ?? ''),
                'vendor'     => (string) ($r['vendor_name'] ?? ''),
                'location'   => (string) ($r['location_name'] ?? ''),
                'challan_no' => (string) ($r['challan_no'] ?? ''),
                'status'     => (string) $r['status'],
                'lines'      => $lines,
                'qty'        => $qty,
            ];
        }

        return ['ok' => true, 'rows' => $rows];
    }

    /**
     * Posted / in-transit / received material issues in date range.
     *
     * @param array{from?:string,to?:string,location_id?:int,allowed_location_ids?:list<int>,project_id?:int,contractor_id?:int} $f
     * @return array{ok:bool,rows:list<array<string,mixed>>}
     */
    public function issueRegister(array $f): array
    {
        if (! $this->db->tableExists('material_issues')) {
            return ['ok' => false, 'rows' => [], 'message' => 'Issue table missing.'];
        }
        $from = (string) ($f['from'] ?? date('Y-m-01'));
        $to   = (string) ($f['to'] ?? date('Y-m-d'));
        $b    = $this->db->table('material_issues mi')
            ->select('mi.id, mi.issue_no, mi.issue_date, mi.status, mi.issued_to_name, p.name AS project_name, l.name AS location_name, c.name AS contractor_name')
            ->join('projects p', 'p.id = mi.project_id', 'left')
            ->join('locations l', 'l.id = mi.location_id', 'left')
            ->join('contractors c', 'c.id = mi.issued_to_contractor_id', 'left')
            ->whereIn('mi.status', ['POSTED', 'IN_TRANSIT', 'RECEIVED'])
            ->where('mi.issue_date >=', $from)
            ->where('mi.issue_date <=', $to)
            ->orderBy('mi.issue_date', 'desc')
            ->orderBy('mi.id', 'desc');
        if (! empty($f['location_id'])) {
            $b->where('mi.location_id', (int) $f['location_id']);
        } elseif (! empty($f['allowed_location_ids']) && is_array($f['allowed_location_ids'])) {
            $ids = array_values(array_filter(array_map('intval', $f['allowed_location_ids'])));
            if ($ids === []) {
                return ['ok' => true, 'rows' => []];
            }
            $b->whereIn('mi.location_id', $ids);
        }
        if (! empty($f['project_id'])) {
            $b->where('mi.project_id', (int) $f['project_id']);
        }
        if (! empty($f['contractor_id'])) {
            $b->where('mi.issued_to_contractor_id', (int) $f['contractor_id']);
        }
        $rows = [];
        foreach ($b->limit(500)->get()->getResultArray() as $r) {
            $qty = 0.0;
            if ($this->db->tableExists('material_issue_items')) {
                $sum = $this->db->table('material_issue_items')->selectSum('qty_issued', 'q')->where('issue_id', (int) $r['id'])->get()->getRow();
                $qty = round((float) ($sum->q ?? 0), 3);
            }
            $who = trim((string) ($r['contractor_name'] ?: $r['issued_to_name'] ?: ''));
            $rows[] = [
                'date'     => (string) $r['issue_date'],
                'issue_no' => (string) $r['issue_no'],
                'project'  => (string) ($r['project_name'] ?? ''),
                'location' => (string) ($r['location_name'] ?? ''),
                'issued_to'=> $who,
                'status'   => (string) $r['status'],
                'qty'      => $qty,
            ];
        }

        return ['ok' => true, 'rows' => $rows];
    }

    /**
     * Open IN_TRANSIT stock transfers and material issues.
     *
     * @param array{location_id?:int,allowed_location_ids?:list<int>,from?:string,to?:string} $f
     * @return array{ok:bool,rows:list<array<string,mixed>>}
     */
    public function inTransit(array $f): array
    {
        $rows = [];
        $from = (string) ($f['from'] ?? date('Y-m-01'));
        $to   = (string) ($f['to'] ?? date('Y-m-d'));
        $today = date('Y-m-d');

        if ($this->db->tableExists('stock_transfers')) {
            $b = $this->db->table('stock_transfers t')
                ->select('t.id, t.transfer_no AS doc_no, t.transfer_date AS doc_date, t.status, fl.name AS from_name, tl.name AS to_name')
                ->join('locations fl', 'fl.id = t.from_location_id', 'left')
                ->join('locations tl', 'tl.id = t.to_location_id', 'left')
                ->where('t.status', 'IN_TRANSIT')
                ->where('t.transfer_date >=', $from)
                ->where('t.transfer_date <=', $to);
            if (! empty($f['location_id'])) {
                $loc = (int) $f['location_id'];
                $b->groupStart()->where('t.from_location_id', $loc)->orWhere('t.to_location_id', $loc)->groupEnd();
            } elseif (! empty($f['allowed_location_ids']) && is_array($f['allowed_location_ids'])) {
                $ids = array_values(array_filter(array_map('intval', $f['allowed_location_ids'])));
                if ($ids !== []) {
                    $b->groupStart()->whereIn('t.from_location_id', $ids)->orWhereIn('t.to_location_id', $ids)->groupEnd();
                }
            }
            foreach ($b->orderBy('t.transfer_date')->get()->getResultArray() as $r) {
                $age = max(0, (int) ((strtotime($today) - strtotime((string) $r['doc_date'])) / 86400));
                $rows[] = [
                    'kind'     => 'Transfer',
                    'doc_no'   => (string) $r['doc_no'],
                    'doc_date' => (string) $r['doc_date'],
                    'from'     => (string) ($r['from_name'] ?? ''),
                    'to'       => (string) ($r['to_name'] ?? ''),
                    'status'   => (string) $r['status'],
                    'age_days' => $age,
                    'url'      => site_url('stockTransfer'),
                ];
            }
        }

        if ($this->db->tableExists('material_issues')) {
            $b = $this->db->table('material_issues mi')
                ->select('mi.id, mi.issue_no AS doc_no, mi.issue_date AS doc_date, mi.status, l.name AS from_name, mi.issued_to_name, c.name AS contractor_name')
                ->join('locations l', 'l.id = mi.location_id', 'left')
                ->join('contractors c', 'c.id = mi.issued_to_contractor_id', 'left')
                ->where('mi.status', 'IN_TRANSIT')
                ->where('mi.issue_date >=', $from)
                ->where('mi.issue_date <=', $to);
            if (! empty($f['location_id'])) {
                $b->where('mi.location_id', (int) $f['location_id']);
            } elseif (! empty($f['allowed_location_ids']) && is_array($f['allowed_location_ids'])) {
                $ids = array_values(array_filter(array_map('intval', $f['allowed_location_ids'])));
                if ($ids !== []) {
                    $b->whereIn('mi.location_id', $ids);
                }
            }
            foreach ($b->orderBy('mi.issue_date')->get()->getResultArray() as $r) {
                $age = max(0, (int) ((strtotime($today) - strtotime((string) $r['doc_date'])) / 86400));
                $toLabel = trim((string) ($r['contractor_name'] ?: $r['issued_to_name'] ?: 'Site work'));
                $rows[] = [
                    'kind'     => 'Issue',
                    'doc_no'   => (string) $r['doc_no'],
                    'doc_date' => (string) $r['doc_date'],
                    'from'     => (string) ($r['from_name'] ?? ''),
                    'to'       => $toLabel,
                    'status'   => (string) $r['status'],
                    'age_days' => $age,
                    'url'      => site_url('materialIssue'),
                ];
            }
        }

        usort($rows, static fn ($a, $b) => [$b['age_days'], $a['doc_date']] <=> [$a['age_days'], $b['doc_date']]);

        return ['ok' => true, 'rows' => $rows];
    }

    private function applyActive($builder, string $alias): void
    {
        if (! $this->db->fieldExists('status', 'stock_movements')) {
            return;
        }
        $col = $alias . '.status';
        $builder->groupStart()
            ->where($col, Books::LOG_ACTIVE)
            ->orWhere($col, null)
            ->orWhere($col, '')
            ->groupEnd();
    }

    /** @param array<string,mixed> $f */
    private function applySiteItem($builder, array $f, string $alias): void
    {
        $locCol  = $alias . '.location_id';
        $itemCol = $alias . '.item_id';
        if (! empty($f['location_id'])) {
            $builder->where($locCol, (int) $f['location_id']);
        } elseif (! empty($f['allowed_location_ids']) && is_array($f['allowed_location_ids'])) {
            $ids = array_values(array_filter(array_map('intval', $f['allowed_location_ids'])));
            if ($ids === []) {
                $builder->where($locCol, -1);
            } else {
                $builder->whereIn($locCol, $ids);
            }
        }
        if (! empty($f['item_id'])) {
            $builder->where($itemCol, (int) $f['item_id']);
        }
    }
}
