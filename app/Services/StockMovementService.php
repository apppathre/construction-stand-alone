<?php

namespace App\Services;

use CodeIgniter\Database\BaseConnection;

/**
 * Single writer for stock_movements. On-hand = SUM(qty_change) per location + item + unit.
 * Same item in different units is a different bucket (no conversion).
 */
class StockMovementService
{
    public const GRN_IN              = 'GRN_IN';
    public const PURCHASE_RETURN_OUT = 'PURCHASE_RETURN_OUT';
    public const TRANSFER_OUT        = 'TRANSFER_OUT';
    public const TRANSFER_IN         = 'TRANSFER_IN';
    public const TRANSFER_CANCEL     = 'TRANSFER_CANCEL';
    public const ISSUE_OUT           = 'ISSUE_OUT';
    public const RETURN_IN           = 'RETURN_IN';
    public const RETURN_OUT          = 'RETURN_OUT';
    public const SALE_OUT            = 'SALE_OUT';
    public const SALE_RETURN_IN      = 'SALE_RETURN_IN';
    public const JOURNAL_OUT         = 'JOURNAL_OUT';
    public const JOURNAL_IN          = 'JOURNAL_IN';
    public const PHYSICAL_OUT        = 'PHYSICAL_OUT';
    public const PHYSICAL_IN         = 'PHYSICAL_IN';

    private BaseConnection $db;
    private ?bool $hasStatus = null;

    public function __construct(?BaseConnection $db = null)
    {
        $this->db = $db ?? db_connect();
    }

    /**
     * Writes one ledger row. Throws RuntimeException when an outgoing move would make the bucket negative.
     * Safe to call inside a caller transaction (nested transBegin only counts depth).
     *
     * @return float balance after this move
     */
    public function recordMove(
        int $locationId,
        int $itemId,
        string $unitCode,
        float $qtyChange,
        string $movementType,
        ?string $referenceType = null,
        ?int $referenceId = null,
        float $unitCost = 0.0,
        ?int $createdBy = null
    ): float {
        $unitCode  = trim($unitCode) !== '' ? trim($unitCode) : 'Nos';
        $qtyChange = round($qtyChange, 3);
        if ($locationId <= 0 || $itemId <= 0) {
            throw new \InvalidArgumentException('Location and item are required for a stock movement.');
        }
        if ($qtyChange == 0.0) {
            return $this->onHand($locationId, $itemId, $unitCode);
        }

        $this->db->transBegin();
        try {
            $current = $this->lockedOnHand($locationId, $itemId, $unitCode);
            $after   = round($current + $qtyChange, 3);
            if ($qtyChange < 0 && $after < -0.0004 && ! $this->allowNegativeStock()) {
                throw new \RuntimeException(sprintf(
                    'Insufficient stock for %s (%s) at %s: on hand %s, requested %s.',
                    $this->itemLabel($itemId),
                    $unitCode,
                    $this->locationLabel($locationId),
                    $this->fmt($current),
                    $this->fmt(abs($qtyChange))
                ));
            }

            $row = [
                'location_id'    => $locationId,
                'item_id'        => $itemId,
                'movement_type'  => $movementType,
                'reference_type' => $referenceType,
                'reference_id'   => $referenceId,
                'unit_code'      => $unitCode,
                'qty_change'     => $qtyChange,
                'balance_after'  => $after,
                'unit_cost'      => round($unitCost, 2),
                'created_by'     => $createdBy,
                'created_at'     => date('Y-m-d H:i:s'),
            ];
            if ($this->hasStatusColumn()) {
                $row['status'] = \Config\Books::LOG_ACTIVE;
            }
            $ok = $this->db->table('stock_movements')->insert($row);
            if ($ok === false) {
                throw new \RuntimeException('Could not write stock movement.');
            }
            $this->db->transCommit();
        } catch (\Throwable $e) {
            $this->db->transRollback();

            throw $e;
        }

        return $after;
    }

    /** Cancel active stock log rows for a document (posted edit / reverse). */
    public function cancelMovesForReference(string $referenceType, int $referenceId): int
    {
        if ($referenceId <= 0 || ! $this->hasStatusColumn()) {
            return 0;
        }
        $this->db->table('stock_movements')
            ->where(['reference_type' => $referenceType, 'reference_id' => $referenceId, 'status' => \Config\Books::LOG_ACTIVE])
            ->update(['status' => \Config\Books::LOG_CANCELLED]);

        return $this->db->affectedRows();
    }

    public function onHand(int $locationId, int $itemId, string $unitCode): float
    {
        $b = $this->db->table('stock_movements')
            ->selectSum('qty_change', 'q')
            ->where(['location_id' => $locationId, 'item_id' => $itemId, 'unit_code' => $unitCode]);
        $this->applyActiveFilter($b);
        $row = $b->get()->getRow();

        return round((float) ($row->q ?? 0), 3);
    }

    /**
     * All unit buckets for an item at a location.
     *
     * @return list<array{unit_code:string,qty:float}>
     */
    public function onHandBuckets(int $locationId, int $itemId): array
    {
        $b = $this->db->table('stock_movements')
            ->select('unit_code, SUM(qty_change) AS q')
            ->where(['location_id' => $locationId, 'item_id' => $itemId]);
        $this->applyActiveFilter($b);
        $rows = $b->groupBy('unit_code')->get()->getResult();
        $out = [];
        foreach ($rows as $r) {
            $out[] = ['unit_code' => (string) $r->unit_code, 'qty' => round((float) $r->q, 3)];
        }

        return $out;
    }

    /** Weighted average cost of positive movements (fallback for issue / sale cost). */
    public function averageCost(int $locationId, int $itemId, string $unitCode): float
    {
        $b = $this->db->table('stock_movements')
            ->select('SUM(qty_change * unit_cost) AS v, SUM(qty_change) AS q')
            ->where(['location_id' => $locationId, 'item_id' => $itemId, 'unit_code' => $unitCode])
            ->where('qty_change >', 0)
            ->where('unit_cost >', 0);
        $this->applyActiveFilter($b);
        $row = $b->get()->getRow();
        if ($row === null || (float) $row->q <= 0) {
            return 0.0;
        }

        return round((float) $row->v / (float) $row->q, 2);
    }

    /**
     * On-hand matrix: one row per item + unit, quantity per location.
     *
     * @param array{location_id?:int,item_id?:int,category?:string,search?:string,project_id?:int,hide_zero?:bool} $filters
     * @return array{locations:list<object>,rows:list<array<string,mixed>>}
     */
    public function matrix(array $filters = []): array
    {
        $locBuilder = $this->db->table('locations l')->select('l.id, l.name, l.is_central, l.project_id');
        if (! empty($filters['location_id'])) {
            $locBuilder->where('l.id', (int) $filters['location_id']);
        } elseif (! empty($filters['allowed_location_ids']) && is_array($filters['allowed_location_ids'])) {
            $ids = array_values(array_filter(array_map('intval', $filters['allowed_location_ids']), static fn ($id) => $id > 0));
            if ($ids === []) {
                return ['locations' => [], 'rows' => []];
            }
            $locBuilder->whereIn('l.id', $ids);
        }
        if (! empty($filters['project_id'])) {
            $locBuilder->groupStart()
                ->where('l.project_id', (int) $filters['project_id'])
                ->orWhere('l.is_central', 1)
                ->groupEnd();
        }
        $locations = $locBuilder->orderBy('l.is_central', 'desc')->orderBy('l.name', 'asc')->get()->getResult();
        $locIds    = array_map(static fn ($l) => (int) $l->id, $locations);
        if ($locIds === []) {
            return ['locations' => [], 'rows' => []];
        }

        $b = $this->db->table('stock_movements sm')
            ->select('sm.item_id, sm.unit_code, sm.location_id, SUM(sm.qty_change) AS qty, i.sku, i.name, i.category, i.reorder_level')
            ->join('items i', 'i.id = sm.item_id', 'inner')
            ->whereIn('sm.location_id', $locIds);
        if ($this->hasStatusColumn()) {
            $b->groupStart()
                ->where('sm.status', \Config\Books::LOG_ACTIVE)
                ->orWhere('sm.status', null)
                ->orWhere('sm.status', '')
                ->groupEnd();
        }
        $b->groupBy('sm.item_id, sm.unit_code, sm.location_id, i.sku, i.name, i.category, i.reorder_level');
        if (! empty($filters['item_id'])) {
            $b->where('sm.item_id', (int) $filters['item_id']);
        }
        if (! empty($filters['category'])) {
            $b->where('i.category', (string) $filters['category']);
        }
        if (! empty($filters['search'])) {
            $b->groupStart()->like('i.name', (string) $filters['search'])->orLike('i.sku', (string) $filters['search'])->groupEnd();
        }

        $rows = [];
        foreach ($b->get()->getResult() as $r) {
            $key = $r->item_id . '|' . $r->unit_code;
            if (! isset($rows[$key])) {
                $rows[$key] = [
                    'item_id'       => (int) $r->item_id,
                    'sku'           => (string) $r->sku,
                    'name'          => (string) $r->name,
                    'category'      => (string) $r->category,
                    'unit_code'     => (string) $r->unit_code,
                    'reorder_level' => (float) $r->reorder_level,
                    'by_location'   => [],
                    'total'         => 0.0,
                ];
            }
            $rows[$key]['by_location'][(int) $r->location_id] = round((float) $r->qty, 3);
            $rows[$key]['total']                              = round($rows[$key]['total'] + (float) $r->qty, 3);
        }
        if (! empty($filters['hide_zero'])) {
            $rows = array_filter($rows, static fn ($row) => abs($row['total']) > 0.0004);
        }
        usort($rows, static fn ($a, $b) => [$a['name'], $a['unit_code']] <=> [$b['name'], $b['unit_code']]);

        return ['locations' => $locations, 'rows' => array_values($rows)];
    }

    /**
     * Movement history with filters (most recent first).
     *
     * @param array{location_id?:int,item_id?:int,movement_type?:string,from?:string,to?:string,limit?:int} $filters
     * @return list<object>
     */
    public function history(array $filters = []): array
    {
        $b = $this->db->table('stock_movements sm')
            ->select('sm.*, i.sku, i.name AS item_name, l.name AS location_name, u.name AS user_name')
            ->join('items i', 'i.id = sm.item_id', 'left')
            ->join('locations l', 'l.id = sm.location_id', 'left')
            ->join('users u', 'u.id = sm.created_by', 'left');
        if (! empty($filters['location_id'])) {
            $b->where('sm.location_id', (int) $filters['location_id']);
        } elseif (! empty($filters['allowed_location_ids']) && is_array($filters['allowed_location_ids'])) {
            $ids = array_values(array_filter(array_map('intval', $filters['allowed_location_ids']), static fn ($id) => $id > 0));
            if ($ids === []) {
                return [];
            }
            $b->whereIn('sm.location_id', $ids);
        }
        if (! empty($filters['item_id'])) {
            $b->where('sm.item_id', (int) $filters['item_id']);
        }
        if (! empty($filters['movement_type'])) {
            $b->where('sm.movement_type', (string) $filters['movement_type']);
        }
        if ($this->hasStatusColumn()) {
            $b->groupStart()
                ->where('sm.status', \Config\Books::LOG_ACTIVE)
                ->orWhere('sm.status', null)
                ->orWhere('sm.status', '')
                ->groupEnd();
        }
        if (! empty($filters['from'])) {
            $b->where('sm.created_at >=', $filters['from'] . ' 00:00:00');
        }
        if (! empty($filters['to'])) {
            $b->where('sm.created_at <=', $filters['to'] . ' 23:59:59');
        }
        $limit = max(10, min(1000, (int) ($filters['limit'] ?? 200)));

        return $b->orderBy('sm.id', 'desc')->limit($limit)->get()->getResult();
    }

    private function allowNegativeStock(): bool
    {
        return (new OrgSpecService($this->db))->bool('allow_negative_stock', false);
    }

    private function hasStatusColumn(): bool
    {
        if ($this->hasStatus === null) {
            $this->hasStatus = $this->db->fieldExists('status', 'stock_movements');
        }

        return $this->hasStatus;
    }

    private function applyActiveFilter($builder): void
    {
        if (! $this->hasStatusColumn()) {
            return;
        }
        $builder->groupStart()
            ->where('status', \Config\Books::LOG_ACTIVE)
            ->orWhere('status', null)
            ->orWhere('status', '')
            ->groupEnd();
    }

    private function lockedOnHand(int $locationId, int $itemId, string $unitCode): float
    {
        $sql = 'SELECT COALESCE(SUM(qty_change), 0) AS q FROM stock_movements WHERE location_id = ? AND item_id = ? AND unit_code = ?';
        $params = [$locationId, $itemId, $unitCode];
        if ($this->hasStatusColumn()) {
            $sql .= " AND (status = 'active' OR status IS NULL OR status = '')";
        }
        $sql .= ' FOR UPDATE';
        $row = $this->db->query($sql, $params)->getRow();

        return round((float) ($row->q ?? 0), 3);
    }

    private function itemLabel(int $itemId): string
    {
        $row = $this->db->table('items')->select('name')->where('id', $itemId)->get()->getRow();

        return $row ? (string) $row->name : ('Item #' . $itemId);
    }

    private function locationLabel(int $locationId): string
    {
        $row = $this->db->table('locations')->select('name')->where('id', $locationId)->get()->getRow();

        return $row ? (string) $row->name : ('Location #' . $locationId);
    }

    private function fmt(float $n): string
    {
        return rtrim(rtrim(number_format($n, 3, '.', ''), '0'), '.') ?: '0';
    }
}
