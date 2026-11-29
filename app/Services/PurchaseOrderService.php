<?php

namespace App\Services;

/**
 * Purchase orders. Workflow: DRAFT -> SUBMITTED -> APPROVED. Receiving (GRN posting) moves it to PARTIAL / RECEIVED.
 * Estimate variance is only ever a warning.
 */
class PurchaseOrderService extends VoucherService
{
    protected string $label        = 'Purchase order';
    protected string $docType      = 'PO';
    protected string $headerTable  = 'purchase_orders';
    protected string $lineTable    = 'po_items';
    protected string $lineFk       = 'po_id';
    protected string $numberColumn = 'po_number';
    protected string $dateColumn   = 'po_date';
    protected string $qtyField     = 'ordered_qty';

    protected array $allowedActions = ['submit', 'reopen', 'approve', 'cancel'];

    protected array $headerFields = [
        'project_id'         => ['label' => 'Project', 'type' => 'int', 'null' => true],
        'vendor_id'          => ['label' => 'Vendor', 'type' => 'int', 'required' => true],
        'target_location_id' => ['label' => 'Deliver to', 'type' => 'int', 'required' => true],
        'po_date'            => ['label' => 'PO date', 'type' => 'date', 'required' => true],
    ];

    protected array $lineFields = [
        'item_id'     => ['label' => 'Item', 'type' => 'int', 'required' => true],
        'unit_code'   => ['label' => 'Unit', 'type' => 'string', 'max' => 20],
        'ordered_qty' => ['label' => 'Quantity', 'type' => 'decimal', 'required' => true],
        'unit_rate'   => ['label' => 'Rate', 'type' => 'decimal', 'scale' => 2],
        'tax_percent' => ['label' => 'Tax %', 'type' => 'decimal', 'scale' => 2],
    ];

    protected function listSelect(): string
    {
        return 'v.name AS vendor_name, p.name AS project_name, l.name AS location_name';
    }

    protected function listJoins(): array
    {
        return [
            ['vendors v', 'v.id = t.vendor_id'],
            ['projects p', 'p.id = t.project_id'],
            ['locations l', 'l.id = t.target_location_id'],
        ];
    }

    protected function applyFilters($builder, array $filters): void
    {
        if (! empty($filters['project_id'])) {
            $builder->where('t.project_id', (int) $filters['project_id']);
        }
        if (! empty($filters['vendor_id'])) {
            $builder->where('t.vendor_id', (int) $filters['vendor_id']);
        }
    }

    protected function validate(array $header, array $lines, ?array $current, int $userId): ?string
    {
        if (! $this->db->table('vendors')->where('id', $header['vendor_id'])->countAllResults()) {
            return 'Vendor not found.';
        }
        if (! $this->db->table('locations')->where('id', $header['target_location_id'])->countAllResults()) {
            return 'Delivery location not found.';
        }
        if (! empty($header['project_id']) && ! $this->db->table('projects')->where('id', $header['project_id'])->countAllResults()) {
            return 'Project not found.';
        }

        return null;
    }

    /** @return list<string> */
    protected function approveFromStatuses(): array
    {
        if ((new OrgSpecService($this->db))->bool('po_requires_submit', true)) {
            return ['SUBMITTED'];
        }

        return ['DRAFT', 'SUBMITTED'];
    }

    protected function prepareLines(array $header, array $lines): array
    {
        // Soft-fill project from deliver-to location when blank.
        if (empty($header['project_id'])) {
            $locPid = (new ProjectEstimateService($this->db))->projectIdForLocation((int) ($header['target_location_id'] ?? 0));
            if ($locPid > 0) {
                $header['project_id'] = $locPid;
            }
        }
        $total = 0.0;
        foreach ($lines as &$line) {
            $net            = (float) $line['ordered_qty'] * (float) $line['unit_rate'];
            $line['line_total'] = round($net * (1 + (float) $line['tax_percent'] / 100), 2);
            $line['received_qty'] = 0;
            $total += $line['line_total'];
        }
        unset($line);
        $header['total_amount'] = round($total, 2);

        return [$header, $lines];
    }

    protected function afterSave(int $id, array $header, array $lines, bool $isNew): array
    {
        return $this->estimateHints((int) ($header['project_id'] ?? 0), $lines, $id);
    }

    /**
     * Compare this PO's quantities against project_estimates (+ other open POs). Never blocks.
     *
     * @param list<array<string,mixed>> $lines
     * @return list<string>
     */
    public function estimateHints(int $projectId, array $lines, ?int $excludePoId = null): array
    {
        return (new ProjectEstimateService($this->db))->orderHints($projectId, $lines, $excludePoId);
    }

    protected function onCancel(int $id, array $header, int $userId): void
    {
        $received = $this->db->table('po_items')->where('po_id', $id)->where('received_qty >', 0)->countAllResults();
        if ($received > 0) {
            throw new \RuntimeException('Goods were already received against this PO, so it cannot be cancelled.');
        }
    }

    /** Recalculate PARTIAL / RECEIVED from po_items (called by GRN posting). */
    public function refreshReceiptStatus(int $poId): void
    {
        $row = $this->db->table('po_items')
            ->select('COUNT(*) AS n, SUM(received_qty >= ordered_qty) AS done, SUM(received_qty) AS got')
            ->where('po_id', $poId)->get()->getRow();
        if ($row === null || (int) $row->n === 0) {
            return;
        }
        $status = null;
        if ((int) $row->done === (int) $row->n) {
            $status = 'RECEIVED';
        } elseif ((float) $row->got > 0) {
            $status = 'PARTIAL';
        }
        if ($status !== null) {
            $this->db->table('purchase_orders')->where('id', $poId)
                ->whereIn('status', ['APPROVED', 'PARTIAL', 'RECEIVED'])
                ->update(['status' => $status, 'updated_at' => date('Y-m-d H:i:s')]);
        }
    }

    /**
     * POs that can still receive goods, for the GRN picker.
     *
     * @return list<array<string,mixed>>
     */
    public function receivable(): array
    {
        return $this->db->table('purchase_orders po')
            ->select('po.id, po.po_number, po.vendor_id, po.target_location_id, po.project_id, v.name AS vendor_name')
            ->join('vendors v', 'v.id = po.vendor_id', 'left')
            ->whereIn('po.status', ['APPROVED', 'PARTIAL'])
            ->orderBy('po.id', 'desc')->get()->getResultArray();
    }

}
