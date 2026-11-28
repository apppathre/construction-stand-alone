<?php

namespace App\Services;

/** Goods returned to a vendor. Stock goes out (PURCHASE_RETURN_OUT) when POSTED. */
class PurchaseReturnService extends VoucherService
{
    protected string $label        = 'Purchase return';
    protected string $docType      = 'PR';
    protected string $headerTable  = 'purchase_returns';
    protected string $lineTable    = 'purchase_return_items';
    protected string $lineFk       = 'purchase_return_id';
    protected string $numberColumn = 'return_no';
    protected string $dateColumn   = 'return_date';
    protected string $qtyField     = 'qty_returned';

    protected array $headerFields = [
        'vendor_id'   => ['label' => 'Vendor', 'type' => 'int', 'required' => true],
        'location_id' => ['label' => 'Return from location', 'type' => 'int', 'required' => true],
        'return_date' => ['label' => 'Return date', 'type' => 'date', 'required' => true],
        'reason'      => ['label' => 'Reason', 'type' => 'string', 'max' => 500, 'null' => true],
    ];

    protected array $lineFields = [
        'item_id'      => ['label' => 'Item', 'type' => 'int', 'required' => true],
        'unit_code'    => ['label' => 'Unit', 'type' => 'string', 'max' => 20],
        'qty_returned' => ['label' => 'Quantity', 'type' => 'decimal', 'required' => true],
        'unit_rate'    => ['label' => 'Rate', 'type' => 'decimal', 'scale' => 2],
    ];

    protected function listSelect(): string
    {
        return 'v.name AS vendor_name, l.name AS location_name';
    }

    protected function listJoins(): array
    {
        return [['vendors v', 'v.id = t.vendor_id'], ['locations l', 'l.id = t.location_id']];
    }

    protected function validate(array $header, array $lines, ?array $current, int $userId): ?string
    {
        if (! $this->db->table('vendors')->where('id', $header['vendor_id'])->countAllResults()) {
            return 'Vendor not found.';
        }
        if (! $this->db->table('locations')->where('id', $header['location_id'])->countAllResults()) {
            return 'Location not found.';
        }

        return null;
    }

    protected function onPost(int $id, array $header, array $lines, int $userId): void
    {
        foreach ($lines as $line) {
            $this->stock->recordMove(
                (int) $header['location_id'],
                (int) $line['item_id'],
                (string) $line['unit_code'],
                -(float) $line['qty_returned'],
                StockMovementService::PURCHASE_RETURN_OUT,
                'PR',
                $id,
                (float) $line['unit_rate'],
                $userId ?: null
            );
        }
    }
}
