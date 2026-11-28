<?php

namespace App\Services;

/**
 * Goods received notes. Stock comes in (GRN_IN) when the GRN is POSTED; linked po_items.received_qty follows.
 */
class PurchaseGrnService extends VoucherService
{
    protected string $label        = 'GRN';
    protected string $docType      = 'GRN';
    protected string $headerTable  = 'grns';
    protected string $lineTable    = 'grn_items';
    protected string $lineFk       = 'grn_id';
    protected string $numberColumn = 'grn_number';
    protected string $dateColumn   = 'received_date';
    protected string $qtyField     = 'qty_received';

    protected array $headerFields = [
        'po_id'         => ['label' => 'Purchase order', 'type' => 'int', 'null' => true],
        'location_id'   => ['label' => 'Receiving location', 'type' => 'int', 'required' => true],
        'vendor_id'     => ['label' => 'Vendor', 'type' => 'int', 'required' => true],
        'received_date' => ['label' => 'Received date', 'type' => 'date', 'required' => true],
        'challan_no'    => ['label' => 'Challan no.', 'type' => 'string', 'max' => 60, 'null' => true],
    ];

    protected array $lineFields = [
        'po_item_id'   => ['label' => 'PO line', 'type' => 'int', 'null' => true],
        'item_id'      => ['label' => 'Item', 'type' => 'int', 'required' => true],
        'unit_code'    => ['label' => 'Unit', 'type' => 'string', 'max' => 20],
        'qty_received' => ['label' => 'Quantity', 'type' => 'decimal', 'required' => true],
        'unit_rate'    => ['label' => 'Rate', 'type' => 'decimal', 'scale' => 2],
    ];

    protected function listSelect(): string
    {
        return 'v.name AS vendor_name, l.name AS location_name, po.po_number';
    }

    protected function listJoins(): array
    {
        return [
            ['vendors v', 'v.id = t.vendor_id'],
            ['locations l', 'l.id = t.location_id'],
            ['purchase_orders po', 'po.id = t.po_id'],
        ];
    }

    protected function applyFilters($builder, array $filters): void
    {
        if (! empty($filters['location_id'])) {
            $builder->where('t.location_id', (int) $filters['location_id']);
        }
    }

    protected function creatorColumns(): array
    {
        return ['created_by', 'received_by'];
    }

    protected function validate(array $header, array $lines, ?array $current, int $userId): ?string
    {
        if (! $this->db->table('locations')->where('id', $header['location_id'])->countAllResults()) {
            return 'Receiving location not found.';
        }
        if (! $this->db->table('vendors')->where('id', $header['vendor_id'])->countAllResults()) {
            return 'Vendor not found.';
        }

        $specs = new OrgSpecService($this->db);
        if ($specs->bool('grn_requires_po', false) && empty($header['po_id'])) {
            return 'Organisation settings require a purchase order on every GRN.';
        }

        if (! empty($header['po_id'])) {
            $po = $this->db->table('purchase_orders')->where('id', $header['po_id'])->get()->getRow();
            if ($po === null) {
                return 'Purchase order not found.';
            }
            $sameAsBefore = $current !== null && (int) $current['po_id'] === (int) $header['po_id'];
            if (! $sameAsBefore && ! in_array($po->status, ['APPROVED', 'PARTIAL'], true)) {
                return 'Purchase order ' . $po->po_number . ' is ' . $po->status . '; only approved POs can be received.';
            }
            if ((int) $po->vendor_id !== (int) $header['vendor_id']) {
                return 'Vendor must match the purchase order.';
            }
            $poLines = [];
            foreach ($this->db->table('po_items')->where('po_id', $po->id)->get()->getResult() as $pl) {
                $poLines[(int) $pl->id] = $pl;
            }
            foreach ($lines as $idx => $line) {
                if (empty($line['po_item_id'])) {
                    continue;
                }
                $pl = $poLines[(int) $line['po_item_id']] ?? null;
                if ($pl === null) {
                    return 'Line ' . ($idx + 1) . ' does not belong to purchase order ' . $po->po_number . '.';
                }
                if ((int) $pl->item_id !== (int) $line['item_id']) {
                    return 'Line ' . ($idx + 1) . ' item does not match the PO line.';
                }
            }
        } else {
            foreach ($lines as $line) {
                if (! empty($line['po_item_id'])) {
                    return 'PO lines can only be used when a purchase order is selected.';
                }
            }
        }

        return null;
    }

    protected function afterSave(int $id, array $header, array $lines, bool $isNew): array
    {
        $warnings = [];
        $stored   = $this->db->table('grn_items')->where('grn_id', $id)->get()->getResult();
        foreach ($stored as $line) {
            if (! $line->po_item_id) {
                continue;
            }
            $pl = $this->db->table('po_items')->where('id', $line->po_item_id)->get()->getRow();
            if ($pl && (float) $line->qty_received > (float) $pl->ordered_qty - (float) $pl->received_qty + 0.0004) {
                $item       = $this->db->table('items')->select('name')->where('id', $line->item_id)->get()->getRow();
                $warnings[] = ($item->name ?? 'Item') . ': receiving more than pending on the PO (pending '
                    . rtrim(rtrim(number_format((float) $pl->ordered_qty - (float) $pl->received_qty, 3, '.', ''), '0'), '.') . ').';
            }
        }
        if ((new OrgSpecService($this->db))->bool('warn_no_challan', true)
            && $this->attach->count($this->docType, $id) === 0) {
            $warnings[] = 'No delivery challan attached yet.';
        }

        return $warnings;
    }

    protected function onPost(int $id, array $header, array $lines, int $userId): void
    {
        $poIds = [];
        foreach ($lines as $line) {
            $this->stock->recordMove(
                (int) $header['location_id'],
                (int) $line['item_id'],
                (string) $line['unit_code'],
                (float) $line['qty_received'],
                StockMovementService::GRN_IN,
                'GRN',
                $id,
                (float) $line['unit_rate'],
                $userId ?: null
            );
            if (! empty($line['po_item_id'])) {
                $this->db->query(
                    'UPDATE po_items SET received_qty = received_qty + ? WHERE id = ?',
                    [(float) $line['qty_received'], (int) $line['po_item_id']]
                );
                $poIds[(int) $header['po_id']] = true;
            }
        }
        $po = new PurchaseOrderService($this->db);
        foreach (array_keys($poIds) as $poId) {
            $po->refreshReceiptStatus($poId);
        }
    }

    /**
     * Open PO lines with pending quantity, used to prefill a GRN.
     *
     * @return array{po:array<string,mixed>,lines:list<array<string,mixed>>}|null
     */
    public function poLines(int $poId): ?array
    {
        $po = $this->db->table('purchase_orders')->where('id', $poId)->get()->getRowArray();
        if (! $po) {
            return null;
        }
        $lines = $this->db->table('po_items pi')
            ->select('pi.id AS po_item_id, pi.item_id, pi.unit_code, pi.unit_rate, pi.ordered_qty, pi.received_qty, i.name AS item_name, i.sku AS item_sku')
            ->join('items i', 'i.id = pi.item_id', 'left')
            ->where('pi.po_id', $poId)->orderBy('pi.id')->get()->getResultArray();
        foreach ($lines as &$line) {
            $line['pending_qty'] = max(0, round((float) $line['ordered_qty'] - (float) $line['received_qty'], 3));
        }
        unset($line);

        return ['po' => $po, 'lines' => $lines];
    }

    protected function decorateLines(array $header, array $lines): array
    {
        foreach ($lines as &$line) {
            $line['ordered_qty'] = null;
            $line['pending_qty'] = null;
            if (! empty($line['po_item_id'])) {
                $pl = $this->db->table('po_items')->where('id', $line['po_item_id'])->get()->getRow();
                if ($pl) {
                    $line['ordered_qty'] = (float) $pl->ordered_qty;
                    $line['pending_qty'] = max(0, round((float) $pl->ordered_qty - (float) $pl->received_qty, 3));
                }
            }
        }
        unset($line);

        return $lines;
    }
}
