<?php

namespace App\Services;

/**
 * Transfers between locations.
 *  create  -> IN_TRANSIT, stock leaves the source (TRANSFER_OUT)
 *  receive -> RECEIVED,  stock arrives at the destination (TRANSFER_IN); any shortfall returns to the source
 *  cancel  -> CANCELLED while in transit, everything returns to the source
 */
class StockTransferService extends VoucherService
{
    protected string $label        = 'Stock transfer';
    protected string $docType      = 'ST';
    protected string $headerTable  = 'stock_transfers';
    protected string $lineTable    = 'stock_transfer_items';
    protected string $lineFk       = 'transfer_id';
    protected string $numberColumn = 'transfer_no';
    protected string $dateColumn   = 'transfer_date';
    protected string $qtyField     = 'qty_sent';

    protected ?string $initialStatus  = 'IN_TRANSIT';
    protected array $editableStatuses = [];
    protected bool $postOnCreate      = true;
    protected array $allowedActions   = ['receive', 'cancel'];

    protected array $headerFields = [
        'from_location_id' => ['label' => 'From location', 'type' => 'int', 'required' => true],
        'to_location_id'   => ['label' => 'To location', 'type' => 'int', 'required' => true],
        'transfer_date'    => ['label' => 'Transfer date', 'type' => 'date', 'required' => true],
    ];

    protected array $lineFields = [
        'item_id'   => ['label' => 'Item', 'type' => 'int', 'required' => true],
        'unit_code' => ['label' => 'Unit', 'type' => 'string', 'max' => 20],
        'qty_sent'  => ['label' => 'Quantity', 'type' => 'decimal', 'required' => true],
    ];

    protected function creatorColumns(): array
    {
        return ['dispatched_by'];
    }

    protected function listSelect(): string
    {
        return 'fl.name AS from_name, tl.name AS to_name';
    }

    protected function listJoins(): array
    {
        return [['locations fl', 'fl.id = t.from_location_id'], ['locations tl', 'tl.id = t.to_location_id']];
    }

    protected function applyFilters($builder, array $filters): void
    {
        if (! empty($filters['location_id'])) {
            $loc = (int) $filters['location_id'];
            $builder->groupStart()->where('t.from_location_id', $loc)->orWhere('t.to_location_id', $loc)->groupEnd();
        }
    }

    protected function validate(array $header, array $lines, ?array $current, int $userId): ?string
    {
        if ((int) $header['from_location_id'] === (int) $header['to_location_id']) {
            return 'Source and destination must be different locations.';
        }
        $found = $this->db->table('locations')->whereIn('id', [$header['from_location_id'], $header['to_location_id']])->countAllResults();
        if ($found !== 2) {
            return 'Source or destination location not found.';
        }

        return null;
    }

    /** Dispatch: deduct from source. */
    protected function onPost(int $id, array $header, array $lines, int $userId): void
    {
        foreach ($lines as $line) {
            $cost = $this->stock->averageCost((int) $header['from_location_id'], (int) $line['item_id'], (string) $line['unit_code']);
            $this->stock->recordMove(
                (int) $header['from_location_id'],
                (int) $line['item_id'],
                (string) $line['unit_code'],
                -(float) $line['qty_sent'],
                StockMovementService::TRANSFER_OUT,
                'ST',
                $id,
                $cost,
                $userId ?: null
            );
        }
    }

    protected function decorateLines(array $header, array $lines): array
    {
        return $lines;
    }

    public function transition(int $id, string $action, int $userId, array $opts = []): array
    {
        if (! in_array($action, $this->allowedActions, true)) {
            return $this->fail('Action "' . $action . '" is not available for transfers.');
        }

        $this->db->transBegin();
        try {
            $row = $this->lockHeader($id);
            if ($row === null) {
                throw new \RuntimeException('Transfer not found.');
            }
            $this->requireStatus((string) $row['status'], ['IN_TRANSIT'], $action === 'receive' ? 'received' : 'cancelled');
            $lines = $this->db->table($this->lineTable)->where($this->lineFk, $id)->orderBy('id')->get()->getResultArray();

            if ($action === 'receive') {
                $this->receive($id, $row, $lines, $userId, (array) ($opts['received'] ?? []));
                $this->setStatus($id, 'RECEIVED', ['received_by' => $userId ?: null]);
                $message = 'received';
            } else {
                foreach ($lines as $line) {
                    $this->returnToSource($id, $row, $line, (float) $line['qty_sent'], $userId);
                }
                $this->setStatus($id, 'CANCELLED');
                $message = 'cancelled and stock returned to source';
            }
            $this->db->transCommit();
        } catch (\Throwable $e) {
            $this->db->transRollback();

            return $this->failFrom($e);
        }

        return ['ok' => true, 'message' => 'Transfer ' . $row['transfer_no'] . ' ' . $message . '.', 'id' => $id];
    }

    /** @param array<int|string,mixed> $received line id => qty */
    private function receive(int $id, array $header, array $lines, int $userId, array $received): void
    {
        foreach ($lines as $line) {
            $sent = (float) $line['qty_sent'];
            $qty  = $sent;
            if (array_key_exists((string) $line['id'], $received) && $received[(string) $line['id']] !== '') {
                $qty = round((float) $received[(string) $line['id']], 3);
            }
            if ($qty < 0 || $qty > $sent + 0.0004) {
                throw new \RuntimeException('Received quantity must be between 0 and the quantity sent.');
            }

            if ($qty > 0) {
                $this->stock->recordMove(
                    (int) $header['to_location_id'],
                    (int) $line['item_id'],
                    (string) $line['unit_code'],
                    $qty,
                    StockMovementService::TRANSFER_IN,
                    'ST',
                    $id,
                    $this->dispatchCost($id, (int) $line['item_id'], (string) $line['unit_code']),
                    $userId ?: null
                );
            }
            if ($sent - $qty > 0.0004) {
                $this->returnToSource($id, $header, $line, $sent - $qty, $userId);
            }
            $this->db->table($this->lineTable)->where('id', $line['id'])->update(['qty_received' => $qty]);
        }
    }

    private function returnToSource(int $id, array $header, array $line, float $qty, int $userId): void
    {
        $this->stock->recordMove(
            (int) $header['from_location_id'],
            (int) $line['item_id'],
            (string) $line['unit_code'],
            $qty,
            StockMovementService::TRANSFER_CANCEL,
            'ST',
            $id,
            $this->dispatchCost($id, (int) $line['item_id'], (string) $line['unit_code']),
            $userId ?: null
        );
    }

    private function dispatchCost(int $id, int $itemId, string $unit): float
    {
        $row = $this->db->table('stock_movements')
            ->select('unit_cost')
            ->where(['reference_type' => 'ST', 'reference_id' => $id, 'item_id' => $itemId, 'unit_code' => $unit, 'movement_type' => StockMovementService::TRANSFER_OUT])
            ->orderBy('id', 'asc')->get()->getRow();

        return $row ? (float) $row->unit_cost : 0.0;
    }
}
