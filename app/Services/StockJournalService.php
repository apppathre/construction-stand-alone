<?php

namespace App\Services;

/**
 * Stock journal: FABRICATION (consume out + produce in) or PHYSICAL (post difference only).
 * posts_money false — qty only via stock_movements.
 */
class StockJournalService extends VoucherService
{
    protected string $label        = 'Stock journal';
    protected string $docType      = 'SJ';
    protected string $headerTable  = 'stock_journals';
    protected string $lineTable    = 'stock_journal_items';
    protected string $lineFk       = 'journal_id';
    protected string $numberColumn = 'journal_no';
    protected string $dateColumn   = 'journal_date';
    protected string $qtyField     = 'qty';

    protected array $headerFields = [
        'journal_mode' => ['label' => 'Mode', 'type' => 'enum', 'options' => ['FABRICATION', 'PHYSICAL'], 'default' => 'FABRICATION', 'required' => true],
        'location_id'  => ['label' => 'Location', 'type' => 'int', 'required' => true],
        'journal_date' => ['label' => 'Date', 'type' => 'date', 'required' => true],
        'narration'    => ['label' => 'Narration', 'type' => 'string', 'max' => 500, 'null' => true],
    ];

    protected array $lineFields = [
        'direction'   => ['label' => 'Direction', 'type' => 'enum', 'options' => ['in', 'out'], 'default' => 'out'],
        'item_id'     => ['label' => 'Item', 'type' => 'int', 'required' => true],
        'unit_code'   => ['label' => 'Unit', 'type' => 'string', 'max' => 20],
        'qty'         => ['label' => 'Qty', 'type' => 'decimal', 'required' => true],
        'counted_qty' => ['label' => 'Counted', 'type' => 'decimal', 'null' => true],
        'book_qty'    => ['label' => 'Book', 'type' => 'decimal', 'null' => true],
        'unit_cost'   => ['label' => 'Cost', 'type' => 'decimal', 'scale' => 2],
    ];

    protected function listSelect(): string
    {
        return 'l.name AS location_name';
    }

    protected function listJoins(): array
    {
        return [['locations l', 'l.id = t.location_id']];
    }

    protected function validate(array $header, array $lines, ?array $current, int $userId): ?string
    {
        if (! $this->db->table('locations')->where('id', $header['location_id'])->countAllResults()) {
            return 'Location not found.';
        }
        $mode = (string) ($header['journal_mode'] ?? 'FABRICATION');
        if ($mode === 'FABRICATION') {
            $hasOut = false;
            $hasIn  = false;
            foreach ($lines as $line) {
                $dir = strtolower((string) ($line['direction'] ?? 'out'));
                if ($dir === 'out') {
                    $hasOut = true;
                }
                if ($dir === 'in') {
                    $hasIn = true;
                }
            }
            if (! $hasOut || ! $hasIn) {
                return 'Fabrication journal needs at least one consume (out) and one produce (in) line.';
            }
        }
        if ($mode === 'PHYSICAL' && $lines === []) {
            return 'Add at least one physical count line.';
        }

        return null;
    }

    protected function prepareLines(array $header, array $lines): array
    {
        $mode = (string) ($header['journal_mode'] ?? 'FABRICATION');
        $loc  = (int) $header['location_id'];
        foreach ($lines as &$line) {
            if ($mode === 'PHYSICAL') {
                $book = $this->stock->onHand($loc, (int) $line['item_id'], (string) ($line['unit_code'] ?: 'Nos'));
                $line['book_qty']    = $book;
                $counted             = isset($line['counted_qty']) && $line['counted_qty'] !== ''
                    ? (float) $line['counted_qty']
                    : (float) $line['qty'];
                $line['counted_qty'] = $counted;
                $diff                = round($counted - $book, 3);
                $line['qty']         = abs($diff);
                $line['direction']   = $diff >= 0 ? 'in' : 'out';
            } else {
                $line['direction'] = strtolower((string) ($line['direction'] ?? 'out')) === 'in' ? 'in' : 'out';
            }
        }
        unset($line);

        return [$header, $lines];
    }

    protected function onPost(int $id, array $header, array $lines, int $userId): void
    {
        $mode = (string) ($header['journal_mode'] ?? 'FABRICATION');
        $loc  = (int) $header['location_id'];
        $fmt  = $mode === 'PHYSICAL' ? 'PS' : 'SJ';

        foreach ($lines as $line) {
            $qty = (float) $line['qty'];
            if ($qty <= 0) {
                continue; // physical zero-diff skipped
            }
            $dir  = strtolower((string) ($line['direction'] ?? 'out'));
            $sign = $dir === 'in' ? 1.0 : -1.0;
            $type = $mode === 'PHYSICAL'
                ? ($sign > 0 ? StockMovementService::PHYSICAL_IN : StockMovementService::PHYSICAL_OUT)
                : ($sign > 0 ? StockMovementService::JOURNAL_IN : StockMovementService::JOURNAL_OUT);
            $cost = (float) ($line['unit_cost'] ?? 0);
            if ($cost <= 0) {
                $cost = $this->stock->averageCost($loc, (int) $line['item_id'], (string) $line['unit_code']);
            }
            $this->stock->recordMove(
                $loc,
                (int) $line['item_id'],
                (string) $line['unit_code'],
                $sign * $qty,
                $type,
                $fmt,
                $id,
                $cost,
                $userId ?: null
            );
        }
    }
}
