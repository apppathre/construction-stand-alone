<?php

namespace App\Services;

use CodeIgniter\Database\BaseConnection;

/**
 * Shared project material estimate helpers: ordered/issued qty, soft PO/Issue hints, budget total.
 */
class ProjectEstimateService
{
    private BaseConnection $db;

    public function __construct(?BaseConnection $db = null)
    {
        $this->db = $db ?? db_connect();
    }

    public function ready(): bool
    {
        return $this->db->tableExists('project_estimates');
    }

    /** Map item_id => estimated_qty for a project. */
    public function estimateQtyByItem(int $projectId): array
    {
        if ($projectId <= 0 || ! $this->ready()) {
            return [];
        }
        $est = [];
        foreach ($this->db->table('project_estimates')->where('project_id', $projectId)->get()->getResult() as $e) {
            $est[(int) $e->item_id] = ($est[(int) $e->item_id] ?? 0) + (float) $e->estimated_qty;
        }

        return $est;
    }

    /** Material budget = SUM(qty × rate) for project (date-agnostic). */
    public function materialBudget(int $projectId): float
    {
        if ($projectId <= 0 || ! $this->ready()) {
            return 0.0;
        }
        $row = $this->db->table('project_estimates')
            ->select('SUM(estimated_qty * estimated_rate) AS t', false)
            ->where('project_id', $projectId)
            ->get()->getRowArray();

        return round((float) ($row['t'] ?? 0), 2);
    }

    /**
     * Ordered qty by item for project (non-cancelled POs).
     *
     * @return array<int,float> item_id => qty
     */
    public function orderedQtyByItem(int $projectId, ?int $excludePoId = null): array
    {
        if ($projectId <= 0 || ! $this->db->tableExists('po_items')) {
            return [];
        }
        $b = $this->db->table('po_items pi')
            ->select('pi.item_id, SUM(pi.ordered_qty) AS q')
            ->join('purchase_orders po', 'po.id = pi.po_id')
            ->where('po.project_id', $projectId)
            ->where('po.status !=', 'CANCELLED')
            ->groupBy('pi.item_id');
        if ($excludePoId) {
            $b->where('po.id !=', $excludePoId);
        }
        $out = [];
        foreach ($b->get()->getResult() as $r) {
            $out[(int) $r->item_id] = (float) $r->q;
        }

        return $out;
    }

    /**
     * Issued qty by item for project (POSTED / IN_TRANSIT / RECEIVED).
     *
     * @return array<int,float> item_id => qty
     */
    public function issuedQtyByItem(int $projectId, ?int $excludeIssueId = null): array
    {
        if ($projectId <= 0 || ! $this->db->tableExists('material_issue_items')) {
            return [];
        }
        $b = $this->db->table('material_issue_items mi')
            ->select('mi.item_id, SUM(mi.qty_issued) AS q')
            ->join('material_issues m', 'm.id = mi.issue_id')
            ->where('m.project_id', $projectId)
            ->whereIn('m.status', ['POSTED', 'IN_TRANSIT', 'RECEIVED'])
            ->groupBy('mi.item_id');
        if ($excludeIssueId) {
            $b->where('m.id !=', $excludeIssueId);
        }
        $out = [];
        foreach ($b->get()->getResult() as $r) {
            $out[(int) $r->item_id] = (float) $r->q;
        }

        return $out;
    }

    /**
     * Enrich estimate list rows with ordered/issued/remaining.
     *
     * @param list<array<string,mixed>> $rows
     * @return list<array<string,mixed>>
     */
    public function enrichEstimateRows(array $rows): array
    {
        if ($rows === []) {
            return [];
        }
        $byProject = [];
        foreach ($rows as $row) {
            $pid = (int) ($row['project_id'] ?? 0);
            if ($pid > 0) {
                $byProject[$pid] = true;
            }
        }
        $orderedAll = [];
        $issuedAll  = [];
        foreach (array_keys($byProject) as $pid) {
            foreach ($this->orderedQtyByItem($pid) as $iid => $q) {
                $orderedAll[$pid . '|' . $iid] = $q;
            }
            foreach ($this->issuedQtyByItem($pid) as $iid => $q) {
                $issuedAll[$pid . '|' . $iid] = $q;
            }
        }
        foreach ($rows as &$row) {
            $key = ((int) $row['project_id']) . '|' . ((int) $row['item_id']);
            $est = (float) ($row['estimated_qty'] ?? 0);
            $o   = (float) ($orderedAll[$key] ?? 0);
            $i   = (float) ($issuedAll[$key] ?? 0);
            $row['ordered_qty']          = $o;
            $row['issued_qty']           = $i;
            $row['variance_qty']         = round($est - $o, 3); // remaining vs order (legacy column)
            $row['remaining_order_qty']  = round($est - $o, 3);
            $row['remaining_issue_qty']  = round($est - $i, 3);
            $row['amount']               = round($est * (float) ($row['estimated_rate'] ?? 0), 2);
        }
        unset($row);

        return $rows;
    }

    /**
     * Soft warnings for PO lines vs estimate.
     *
     * @param list<array<string,mixed>> $lines
     * @return list<string>
     */
    public function orderHints(int $projectId, array $lines, ?int $excludePoId = null): array
    {
        return $this->qtyHints($projectId, $lines, 'ordered_qty', $this->orderedQtyByItem($projectId, $excludePoId), 'ordered');
    }

    /**
     * Soft warnings for Issue lines vs estimate.
     *
     * @param list<array<string,mixed>> $lines
     * @return list<string>
     */
    public function issueHints(int $projectId, array $lines, ?int $excludeIssueId = null): array
    {
        return $this->qtyHints($projectId, $lines, 'qty_issued', $this->issuedQtyByItem($projectId, $excludeIssueId), 'issued');
    }

    /**
     * Detail estimate lines for Project Expense.
     *
     * @return list<array<string,mixed>>
     */
    public function detailLines(int $projectId): array
    {
        if ($projectId <= 0 || ! $this->ready()) {
            return [];
        }
        $rows = $this->db->table('project_estimates t')
            ->select('t.*, i.name AS item_name, i.sku, i.default_unit AS unit')
            ->join('items i', 'i.id = t.item_id', 'left')
            ->where('t.project_id', $projectId)
            ->orderBy('i.name')
            ->get()->getResultArray();

        return $this->enrichEstimateRows($rows);
    }

    /** locations.project_id for a location, or 0. */
    public function projectIdForLocation(int $locationId): int
    {
        if ($locationId <= 0 || ! $this->db->tableExists('locations')) {
            return 0;
        }
        if (! $this->db->fieldExists('project_id', 'locations')) {
            return 0;
        }
        $row = $this->db->table('locations')->select('project_id')->where('id', $locationId)->get()->getRow();

        return $row ? (int) ($row->project_id ?? 0) : 0;
    }

    /**
     * @param list<array<string,mixed>> $lines
     * @param array<int,float>          $otherByItem
     * @return list<string>
     */
    private function qtyHints(int $projectId, array $lines, string $qtyField, array $otherByItem, string $verb): array
    {
        if ($projectId <= 0) {
            return [];
        }
        $est = $this->estimateQtyByItem($projectId);
        if ($est === []) {
            return [];
        }
        $thisQty = [];
        foreach ($lines as $line) {
            $iid           = (int) ($line['item_id'] ?? 0);
            if ($iid <= 0) {
                continue;
            }
            $thisQty[$iid] = ($thisQty[$iid] ?? 0) + (float) ($line[$qtyField] ?? 0);
        }
        if ($thisQty === []) {
            return [];
        }
        $names = [];
        foreach ($this->db->table('items')->select('id, name')->whereIn('id', array_keys($thisQty))->get()->getResult() as $i) {
            $names[(int) $i->id] = (string) $i->name;
        }
        $warnings = [];
        foreach ($thisQty as $iid => $qty) {
            $name = $names[$iid] ?? ('Item #' . $iid);
            if (! isset($est[$iid])) {
                $warnings[] = $name . ' is not in the project estimate.';
                continue;
            }
            $total = $qty + (float) ($otherByItem[$iid] ?? 0);
            if ($total > $est[$iid] + 0.0004) {
                $warnings[] = sprintf(
                    '%s: %s %s exceeds estimate %s by %s.',
                    $name,
                    $verb,
                    $this->n($total),
                    $this->n($est[$iid]),
                    $this->n($total - $est[$iid])
                );
            }
        }

        return $warnings;
    }

    private function n(float $n): string
    {
        return rtrim(rtrim(number_format($n, 3, '.', ''), '0'), '.') ?: '0';
    }
}
