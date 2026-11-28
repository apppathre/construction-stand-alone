<?php

namespace App\Services;

use Config\Books;

/** Surplus material sold to a customer. Stock out + virtual money (Dr Party / Cr Sales) when POSTED. */
class MaterialSaleService extends VoucherService
{
    protected string $label        = 'Material sale';
    protected string $docType      = 'MS';
    protected string $headerTable  = 'material_sales';
    protected string $lineTable    = 'material_sale_items';
    protected string $lineFk       = 'sale_id';
    protected string $numberColumn = 'sale_no';
    protected string $dateColumn   = 'sale_date';
    protected string $qtyField     = 'qty_sold';

    protected array $headerFields = [
        'customer_id'    => ['label' => 'Customer', 'type' => 'int', 'required' => true],
        'location_id'    => ['label' => 'Sell from location', 'type' => 'int', 'required' => true],
        'sale_date'      => ['label' => 'Sale date', 'type' => 'date', 'required' => true],
        'payment_status' => ['label' => 'Payment', 'type' => 'enum', 'options' => ['UNPAID', 'PARTIAL', 'PAID'], 'default' => 'UNPAID'],
    ];

    protected array $lineFields = [
        'item_id'   => ['label' => 'Item', 'type' => 'int', 'required' => true],
        'unit_code' => ['label' => 'Unit', 'type' => 'string', 'max' => 20],
        'qty_sold'  => ['label' => 'Quantity', 'type' => 'decimal', 'required' => true],
        'sale_rate' => ['label' => 'Rate', 'type' => 'decimal', 'scale' => 2],
    ];

    protected function listSelect(): string
    {
        return 'cu.name AS customer_name, l.name AS location_name';
    }

    protected function listJoins(): array
    {
        return [['customers cu', 'cu.id = t.customer_id'], ['locations l', 'l.id = t.location_id']];
    }

    protected function validate(array $header, array $lines, ?array $current, int $userId): ?string
    {
        if (! $this->db->table('customers')->where('id', $header['customer_id'])->countAllResults()) {
            return 'Customer not found.';
        }
        if (! $this->db->table('locations')->where('id', $header['location_id'])->countAllResults()) {
            return 'Location not found.';
        }

        return null;
    }

    protected function prepareLines(array $header, array $lines): array
    {
        $total = 0.0;
        foreach ($lines as &$line) {
            $line['line_total'] = round((float) $line['qty_sold'] * (float) $line['sale_rate'], 2);
            $total += $line['line_total'];
        }
        unset($line);
        $header['total_amount'] = round($total, 2);

        return [$header, $lines];
    }

    protected function onPost(int $id, array $header, array $lines, int $userId): void
    {
        foreach ($lines as $line) {
            $cost = $this->stock->averageCost((int) $header['location_id'], (int) $line['item_id'], (string) $line['unit_code']);
            $this->stock->recordMove(
                (int) $header['location_id'],
                (int) $line['item_id'],
                (string) $line['unit_code'],
                -(float) $line['qty_sold'],
                StockMovementService::SALE_OUT,
                'MS',
                $id,
                $cost,
                $userId ?: null
            );
        }

        $this->postSaleMoney($id, $header, $userId);
    }

    private function postSaleMoney(int $id, array $header, int $userId): void
    {
        if (! $this->db->tableExists(Books::LEDGER_TABLE) || ! $this->db->tableExists(Books::MONEY_TABLE)) {
            return;
        }
        $amount = (float) ($header['total_amount'] ?? 0);
        if ($amount <= 0) {
            return;
        }
        $books   = new BooksPostingService($this->db);
        $partyId = $this->ensurePartyLedger((int) $header['customer_id']);
        $salesId = $this->systemLedgerId('SALES');
        if ($partyId <= 0 || $salesId <= 0) {
            return;
        }
        $now = date('Y-m-d H:i:s');
        $alloc = $this->numbers->allocate('MSM', (string) $header['sale_date']);
        $no    = $alloc['number'];
        $this->db->table(Books::VOUCHER_TABLE)->insert([
            'voucher_type'    => 'material_sale',
            'voucher_no'      => $no,
            'format_id'       => $alloc['format_id'],
            'tnx_inc'         => $alloc['inc'],
            'voucher_date'    => (string) $header['sale_date'],
            'party_ledger_id' => $partyId,
            'source_doc_type' => 'MS',
            'source_doc_id'   => $id,
            'total_amount'    => $amount,
            'status'          => 'posted',
            'narration'       => 'Material sale ' . ($header['sale_no'] ?? $id),
            'created_by'      => $userId ?: null,
            'created_at'      => $now,
            'updated_at'      => $now,
        ]);
        $accId = (int) $this->db->insertID();
        // Virtual: Dr Party, Cr Sales
        $books->postMoneyLines($accId, 'material_sale', (string) $header['sale_date'], [
            ['ledger_id' => $partyId, 'side' => Books::SIDE_DR, 'amount' => $amount, 'narration' => 'Sale'],
            ['ledger_id' => $salesId, 'side' => Books::SIDE_CR, 'amount' => $amount, 'narration' => 'Sale'],
        ], $userId, $id);
    }

    private function systemLedgerId(string $code): int
    {
        $row = $this->db->table(Books::LEDGER_TABLE)->where('code', $code)->get()->getRow();

        return $row ? (int) $row->id : 0;
    }

    private function ensurePartyLedger(int $customerId): int
    {
        $row = $this->db->table(Books::LEDGER_TABLE)
            ->where(['party_type' => 'customer', 'party_id' => $customerId])
            ->get()->getRow();
        if ($row) {
            return (int) $row->id;
        }
        $name = $this->db->table('customers')->select('name')->where('id', $customerId)->get()->getRow();
        if (! $name) {
            return 0;
        }
        $now = date('Y-m-d H:i:s');
        $this->db->table(Books::LEDGER_TABLE)->insert([
            'code'       => 'C' . $customerId,
            'name'       => (string) $name->name,
            'group_name' => 'Sundry Debtors',
            'nature'     => 'asset',
            'party_type' => 'customer',
            'party_id'   => $customerId,
            'is_active'  => 1,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return (int) $this->db->insertID();
    }
}
