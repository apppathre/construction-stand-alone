<?php

namespace App\Services;

use Config\Books;

/** Customer sale return. Stock in (SALE_RETURN_IN); virtual money Cr Party / Dr Sales when ledgers exist. */
class MaterialSaleReturnService extends VoucherService
{
    protected string $label        = 'Sale return';
    protected string $docType      = 'MSR';
    protected string $headerTable  = 'material_sale_returns';
    protected string $lineTable    = 'material_sale_return_items';
    protected string $lineFk       = 'return_id';
    protected string $numberColumn = 'return_no';
    protected string $dateColumn   = 'return_date';
    protected string $qtyField     = 'qty_returned';

    protected array $headerFields = [
        'sale_id'     => ['label' => 'Against sale', 'type' => 'int', 'null' => true],
        'customer_id' => ['label' => 'Customer', 'type' => 'int', 'required' => true],
        'location_id' => ['label' => 'Return to location', 'type' => 'int', 'required' => true],
        'return_date' => ['label' => 'Return date', 'type' => 'date', 'required' => true],
    ];

    protected array $lineFields = [
        'sale_item_id' => ['label' => 'Sale line', 'type' => 'int', 'null' => true],
        'item_id'      => ['label' => 'Item', 'type' => 'int', 'required' => true],
        'unit_code'    => ['label' => 'Unit', 'type' => 'string', 'max' => 20],
        'qty_returned' => ['label' => 'Quantity', 'type' => 'decimal', 'required' => true],
        'sale_rate'    => ['label' => 'Rate', 'type' => 'decimal', 'scale' => 2],
    ];

    protected function listSelect(): string
    {
        return 'cu.name AS customer_name, l.name AS location_name, ms.sale_no';
    }

    protected function listJoins(): array
    {
        return [
            ['customers cu', 'cu.id = t.customer_id'],
            ['locations l', 'l.id = t.location_id'],
            ['material_sales ms', 'ms.id = t.sale_id'],
        ];
    }

    protected function validate(array $header, array $lines, ?array $current, int $userId): ?string
    {
        if (! $this->db->table('customers')->where('id', $header['customer_id'])->countAllResults()) {
            return 'Customer not found.';
        }
        if (! $this->db->table('locations')->where('id', $header['location_id'])->countAllResults()) {
            return 'Location not found.';
        }
        if (! empty($header['sale_id'])) {
            $sale = $this->db->table('material_sales')->where('id', $header['sale_id'])->get()->getRow();
            if ($sale === null || $sale->status !== 'POSTED') {
                return 'Select a posted material sale to return against.';
            }
            if ((int) $sale->customer_id !== (int) $header['customer_id']) {
                return 'Customer must match the linked sale.';
            }
        }

        return null;
    }

    protected function prepareLines(array $header, array $lines): array
    {
        $total = 0.0;
        foreach ($lines as &$line) {
            $line['line_total'] = round((float) $line['qty_returned'] * (float) $line['sale_rate'], 2);
            $total += $line['line_total'];
        }
        unset($line);
        $header['total_amount'] = round($total, 2);

        return [$header, $lines];
    }

    protected function onPost(int $id, array $header, array $lines, int $userId): void
    {
        $books = new BooksPostingService($this->db);
        foreach ($lines as $line) {
            $cost = $this->stock->averageCost((int) $header['location_id'], (int) $line['item_id'], (string) $line['unit_code']);
            $this->stock->recordMove(
                (int) $header['location_id'],
                (int) $line['item_id'],
                (string) $line['unit_code'],
                (float) $line['qty_returned'],
                StockMovementService::SALE_RETURN_IN,
                'MSR',
                $id,
                $cost,
                $userId ?: null
            );
        }

        if (! $books->postsMoney('sale_return') || ! $this->db->tableExists(Books::LEDGER_TABLE)) {
            return;
        }
        $partyId = $this->ensurePartyLedger('customer', (int) $header['customer_id']);
        $salesId = $this->systemLedgerId('SALES');
        if ($partyId <= 0 || $salesId <= 0) {
            return;
        }
        $amount = (float) ($header['total_amount'] ?? 0);
        if ($amount <= 0) {
            return;
        }
        // Virtual: reverse sale — Dr Sales, Cr Party
        $accId = $this->ensureMoneyVoucher('sale_return', (string) $header['return_date'], $amount, $userId, 'MSR', $id);
        $books->postMoneyLines($accId, 'sale_return', (string) $header['return_date'], [
            ['ledger_id' => $salesId, 'side' => Books::SIDE_DR, 'amount' => $amount, 'narration' => 'Sale return'],
            ['ledger_id' => $partyId, 'side' => Books::SIDE_CR, 'amount' => $amount, 'narration' => 'Sale return'],
        ], $userId, $id);
    }

    /** @return list<array<string,mixed>> */
    public function saleLines(int $saleId): array
    {
        return $this->db->table('material_sale_items')->where('sale_id', $saleId)->orderBy('id')->get()->getResultArray();
    }

    private function systemLedgerId(string $code): int
    {
        $row = $this->db->table(Books::LEDGER_TABLE)->where('code', $code)->get()->getRow();

        return $row ? (int) $row->id : 0;
    }

    private function ensurePartyLedger(string $partyType, int $partyId): int
    {
        $row = $this->db->table(Books::LEDGER_TABLE)
            ->where(['party_type' => $partyType, 'party_id' => $partyId])
            ->get()->getRow();
        if ($row) {
            return (int) $row->id;
        }
        $name = $this->db->table($partyType === 'customer' ? 'customers' : 'vendors')
            ->select('name')->where('id', $partyId)->get()->getRow();
        if (! $name) {
            return 0;
        }
        $now = date('Y-m-d H:i:s');
        $this->db->table(Books::LEDGER_TABLE)->insert([
            'code'       => strtoupper(substr($partyType, 0, 1)) . $partyId,
            'name'       => (string) $name->name,
            'group_name' => $partyType === 'customer' ? 'Sundry Debtors' : 'Sundry Creditors',
            'nature'     => $partyType === 'customer' ? 'asset' : 'liability',
            'party_type' => $partyType,
            'party_id'   => $partyId,
            'is_active'  => 1,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return (int) $this->db->insertID();
    }

    private function ensureMoneyVoucher(string $type, string $date, float $amount, int $userId, string $srcType, int $srcId): int
    {
        $now = date('Y-m-d H:i:s');
        $alloc = (new NumberSeriesService($this->db))->allocate('MSRM', $date);
        $no    = $alloc['number'];
        $this->db->table(Books::VOUCHER_TABLE)->insert([
            'voucher_type'    => $type,
            'voucher_no'      => $no,
            'format_id'       => $alloc['format_id'],
            'tnx_inc'         => $alloc['inc'],
            'voucher_date'    => $date,
            'source_doc_type' => $srcType,
            'source_doc_id'   => $srcId,
            'total_amount'    => $amount,
            'status'          => 'posted',
            'narration'       => 'Auto from ' . $srcType . ' #' . $srcId,
            'created_by'      => $userId ?: null,
            'created_at'      => $now,
            'updated_at'      => $now,
        ]);

        return (int) $this->db->insertID();
    }
}
