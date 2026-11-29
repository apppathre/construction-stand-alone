<?php

namespace App\Services;

use Config\Books;

/**
 * Goods returned to a vendor.
 * Stock out (PURCHASE_RETURN_OUT) + money reverse (Dr Vendor / Cr PURCH) when POSTED.
 */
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
        'grn_id'      => ['label' => 'GRN', 'type' => 'int', 'null' => true],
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
        $grnId = (int) ($header['grn_id'] ?? 0);
        if ($grnId > 0 && $this->db->tableExists('grns')) {
            $grn = $this->db->table('grns')->where('id', $grnId)->get()->getRowArray();
            if (! $grn) {
                return 'Linked GRN not found.';
            }
            if ((int) ($grn['vendor_id'] ?? 0) !== (int) $header['vendor_id']) {
                return 'GRN vendor must match Purchase Return vendor.';
            }
        }

        return null;
    }

    protected function prepareLines(array $header, array $lines): array
    {
        if (! $this->crud->hasColumn($this->headerTable, 'grn_id')) {
            unset($header['grn_id']);
        }

        return [$header, $lines];
    }

    public function transition(int $id, string $action, int $userId, array $opts = []): array
    {
        if ($action === 'cancel') {
            return $this->cancelPostedOrDraft($id, $userId);
        }

        return parent::transition($id, $action, $userId, $opts);
    }

    protected function onPost(int $id, array $header, array $lines, int $userId): void
    {
        foreach ($lines as $line) {
            $this->stock->recordMove(
                (int) $header['location_id'],
                (int) $line['item_id'],
                (string) ($line['unit_code'] ?? 'Nos'),
                -(float) $line['qty_returned'],
                StockMovementService::PURCHASE_RETURN_OUT,
                'PR',
                $id,
                (float) $line['unit_rate'],
                $userId ?: null
            );
        }

        $this->postReturnMoney($id, $header, $lines, $userId);
    }

    /**
     * @param list<array<string,mixed>> $lines
     */
    private function postReturnMoney(int $id, array $header, array $lines, int $userId): void
    {
        if (! $this->db->tableExists(Books::LEDGER_TABLE) || ! $this->db->tableExists(Books::MONEY_TABLE)) {
            return;
        }
        $amount = $this->resolveReturnAmount((int) $header['vendor_id'], (int) ($header['grn_id'] ?? 0), $lines);
        if ($amount <= 0) {
            throw new \RuntimeException('Return amount must be greater than zero (set rates or link a billed GRN/PE).');
        }
        $partyId = $this->ensureVendorLedger((int) $header['vendor_id']);
        $purchId = $this->systemLedgerId('PURCH');
        if ($partyId <= 0 || $purchId <= 0) {
            throw new \RuntimeException('Vendor ledger or Purchase ledger is missing.');
        }

        $now = date('Y-m-d H:i:s');
        $this->db->table(Books::VOUCHER_TABLE)->insert([
            'voucher_type'    => 'purchase_return',
            'voucher_no'      => (string) ($header['return_no'] ?? ('PR-' . $id)),
            'format_id'       => $header['format_id'] ?? null,
            'tnx_inc'         => $header['tnx_inc'] ?? null,
            'voucher_date'    => (string) $header['return_date'],
            'party_ledger_id' => $partyId,
            'source_doc_type' => 'PR',
            'source_doc_id'   => $id,
            'total_amount'    => $amount,
            'status'          => 'posted',
            'narration'       => 'Purchase Return ' . ($header['return_no'] ?? $id),
            'created_by'      => $userId ?: null,
            'created_at'      => $now,
            'updated_at'      => $now,
        ]);
        $accId = (int) $this->db->insertID();
        // Reverse of PE: Dr Vendor / Cr PURCH
        $moneyLines = [
            ['ledger_id' => $partyId, 'side' => Books::SIDE_DR, 'amount' => $amount, 'narration' => 'Vendor'],
            ['ledger_id' => $purchId, 'side' => Books::SIDE_CR, 'amount' => $amount, 'narration' => 'Purchase return'],
        ];
        foreach ($moneyLines as $i => $ln) {
            if ($this->db->tableExists(Books::VOUCHER_LINE_TABLE)) {
                $this->db->table(Books::VOUCHER_LINE_TABLE)->insert([
                    'voucher_id' => $accId,
                    'ledger_id'  => $ln['ledger_id'],
                    'side'       => $ln['side'],
                    'amount'     => $ln['amount'],
                    'narration'  => $ln['narration'],
                    'sort_order' => $i,
                ]);
            }
        }
        $books = new BooksPostingService($this->db);
        $books->postMoneyLines($accId, 'purchase_return', (string) $header['return_date'], $moneyLines, $userId, $id);

        $upd = ['updated_at' => $now];
        if ($this->crud->hasColumn($this->headerTable, 'acc_voucher_id')) {
            $upd['acc_voucher_id'] = $accId;
        }
        if ($this->crud->hasColumn($this->headerTable, 'total_amount')) {
            $upd['total_amount'] = $amount;
        }
        $this->db->table($this->headerTable)->where('id', $id)->update($upd);
    }

    /**
     * Sum qty × rate; prefer PE/GRN billed rates when line rate is empty.
     *
     * @param list<array<string,mixed>> $lines
     */
    private function resolveReturnAmount(int $vendorId, int $grnId, array $lines): float
    {
        $total = 0.0;
        foreach ($lines as $line) {
            $qty  = (float) ($line['qty_returned'] ?? 0);
            $rate = (float) ($line['unit_rate'] ?? 0);
            if ($rate <= 0) {
                $rate = $this->billedRate(
                    $vendorId,
                    $grnId,
                    (int) ($line['item_id'] ?? 0),
                    (string) ($line['unit_code'] ?? 'Nos')
                );
            }
            $total += round($qty * $rate, 2);
        }

        return round($total, 2);
    }

    private function billedRate(int $vendorId, int $grnId, int $itemId, string $unitCode): float
    {
        if ($itemId <= 0 || ! $this->db->tableExists('purchase_entry_items')) {
            return 0.0;
        }
        // Prefer PE lines linked to the same GRN item, else any posted PE for vendor+item+unit.
        if ($grnId > 0 && $this->db->fieldExists('grn_id', 'purchase_entries')) {
            $b = $this->db->table('purchase_entry_items pei')
                ->select('pei.rate')
                ->join('purchase_entries pe', 'pe.id = pei.pe_id', 'inner')
                ->where('pe.status', 'POSTED')
                ->where('pe.vendor_id', $vendorId)
                ->where('pe.grn_id', $grnId)
                ->where('pei.item_id', $itemId)
                ->orderBy('pe.id', 'DESC')
                ->limit(1);
            if ($this->db->fieldExists('unit_code', 'purchase_entry_items')) {
                $b->where('pei.unit_code', $unitCode);
            }
            $row = $b->get()->getRowArray();
            if ($row) {
                return (float) ($row['rate'] ?? 0);
            }
        }
        $b = $this->db->table('purchase_entry_items pei')
            ->select('pei.rate')
            ->join('purchase_entries pe', 'pe.id = pei.pe_id', 'inner')
            ->where('pe.status', 'POSTED')
            ->where('pe.vendor_id', $vendorId)
            ->where('pei.item_id', $itemId)
            ->orderBy('pe.id', 'DESC')
            ->limit(1);
        if ($this->db->fieldExists('unit_code', 'purchase_entry_items')) {
            $b->where('pei.unit_code', $unitCode);
        }
        $row = $b->get()->getRowArray();
        if ($row) {
            return (float) ($row['rate'] ?? 0);
        }
        if ($grnId > 0 && $this->db->tableExists('grn_items')) {
            $gi = $this->db->table('grn_items')
                ->where(['grn_id' => $grnId, 'item_id' => $itemId])
                ->get()->getRowArray();
            if ($gi) {
                return (float) ($gi['unit_rate'] ?? 0);
            }
        }

        return 0.0;
    }

    private function cancelPostedOrDraft(int $id, int $userId): array
    {
        $this->db->transBegin();
        try {
            $row = $this->lockHeader($id);
            if ($row === null) {
                throw new \RuntimeException('Purchase return not found.');
            }
            $status = (string) ($row['status'] ?? '');
            if ($status === 'CANCELLED') {
                throw new \RuntimeException('Already cancelled.');
            }
            if (in_array($status, ['DRAFT', 'SUBMITTED', 'APPROVED'], true)) {
                $this->setStatus($id, 'CANCELLED');
            } elseif ($status === 'POSTED') {
                $this->stock->cancelMovesForReference('PR', $id);
                $accId = (int) ($row['acc_voucher_id'] ?? 0);
                if ($accId <= 0 && $this->db->tableExists(Books::VOUCHER_TABLE)) {
                    $acc = $this->db->table(Books::VOUCHER_TABLE)
                        ->where(['source_doc_type' => 'PR', 'source_doc_id' => $id])
                        ->orderBy('id', 'DESC')
                        ->get()->getRowArray();
                    $accId = (int) ($acc['id'] ?? 0);
                }
                if ($accId > 0) {
                    $books = new BooksPostingService($this->db);
                    $books->cancelMoneyForVoucher($accId);
                    $this->db->table(Books::VOUCHER_TABLE)->where('id', $accId)->update([
                        'status'     => 'cancelled',
                        'updated_at' => date('Y-m-d H:i:s'),
                    ]);
                }
                $this->setStatus($id, 'CANCELLED');
            } else {
                throw new \RuntimeException('Cannot cancel from status ' . $status . '.');
            }
            $this->db->transCommit();
        } catch (\Throwable $e) {
            $this->db->transRollback();

            return $this->failFrom($e);
        }

        return ['ok' => true, 'message' => 'Purchase return ' . ($row[$this->numberColumn] ?? $id) . ' cancelled.', 'id' => $id];
    }

    private function systemLedgerId(string $code): int
    {
        $row = $this->db->table(Books::LEDGER_TABLE)->where('code', $code)->get()->getRow();

        return $row ? (int) $row->id : 0;
    }

    private function ensureVendorLedger(int $vendorId): int
    {
        $row = $this->db->table(Books::LEDGER_TABLE)
            ->where(['party_type' => 'vendor', 'party_id' => $vendorId])
            ->get()->getRow();
        if ($row) {
            return (int) $row->id;
        }
        $name = $this->db->table('vendors')->select('name')->where('id', $vendorId)->get()->getRow();
        if (! $name) {
            return 0;
        }
        $now = date('Y-m-d H:i:s');
        $this->db->table(Books::LEDGER_TABLE)->insert([
            'code'       => 'V' . $vendorId,
            'name'       => (string) $name->name,
            'group_name' => 'Sundry Creditors',
            'nature'     => 'liability',
            'party_type' => 'vendor',
            'party_id'   => $vendorId,
            'is_active'  => 1,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return (int) $this->db->insertID();
    }
}
