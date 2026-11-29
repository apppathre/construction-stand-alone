<?php

namespace App\Services;

use CodeIgniter\Database\BaseConnection;
use Config\Books;

/**
 * Purchase Entry (PE) — books vendor bill amounts after GRN stock receive.
 * Posts money only (Dr Purchase, Cr Vendor). No stock moves.
 */
class PurchaseEntryService
{
    private BaseConnection $db;
    private NumberSeriesService $numbers;
    private BooksPostingService $books;
    private OrgSpecService $specs;

    public function __construct(?BaseConnection $db = null)
    {
        $this->db      = $db ?? db_connect();
        $this->numbers = new NumberSeriesService($this->db);
        $this->books   = new BooksPostingService($this->db);
        $this->specs   = new OrgSpecService($this->db);
    }

    public function ready(): bool
    {
        return $this->db->tableExists('purchase_entries') && $this->db->tableExists('purchase_entry_items');
    }

    /** @return list<array<string,mixed>> */
    public function list(): array
    {
        if (! $this->ready()) {
            return [];
        }

        $select = 'pe.*, v.name AS vendor_name, g.grn_number';
        $b      = $this->db->table('purchase_entries pe')
            ->join('vendors v', 'v.id = pe.vendor_id', 'left')
            ->join('grns g', 'g.id = pe.grn_id', 'left');
        if ($this->db->tableExists('truck_receives')) {
            $select .= ', tr.tr_number, tr.vehicle_no';
            $b->join('truck_receives tr', 'tr.grn_id = pe.grn_id', 'left');
        }

        return $b->select($select, false)
            ->orderBy('pe.pe_date', 'DESC')
            ->orderBy('pe.id', 'DESC')
            ->get()->getResultArray();
    }

    public function get(int $id): ?array
    {
        if ($id <= 0 || ! $this->ready()) {
            return null;
        }
        $row = $this->db->table('purchase_entries')->where('id', $id)->get()->getRowArray();
        if (! $row) {
            return null;
        }
        $row['lines'] = $this->db->table('purchase_entry_items pei')
            ->select('pei.*, i.name AS item_name, i.sku')
            ->join('items i', 'i.id = pei.item_id', 'left')
            ->where('pei.pe_id', $id)
            ->orderBy('pei.id')
            ->get()->getResultArray();

        return $row;
    }

    /**
     * Posted GRNs for vendor with unbilled qty remaining.
     *
     * @return list<array<string,mixed>>
     */
    public function unbilledGrns(?int $vendorId = null): array
    {
        if (! $this->db->tableExists('grns') || ! $this->db->tableExists('grn_items')) {
            return [];
        }
        $select = 'g.id, g.grn_number, g.received_date AS grn_date, g.vendor_id, g.challan_no, v.name AS vendor_name';
        $b      = $this->db->table('grns g')
            ->join('vendors v', 'v.id = g.vendor_id', 'left');
        // Truck Receive → linked GRN: show vehicle / TR no on PE picker.
        if ($this->db->tableExists('truck_receives')) {
            $select .= ', tr.tr_number, tr.vehicle_no, tr.arrived_at AS truck_arrived_at';
            $b->join('truck_receives tr', 'tr.grn_id = g.id AND tr.status = \'POSTED\'', 'left');
        }
        $b->select($select, false)
            ->where('g.status', 'POSTED')
            ->orderBy('g.received_date', 'DESC')
            ->orderBy('g.id', 'DESC');
        if ($vendorId && $vendorId > 0) {
            $b->where('g.vendor_id', $vendorId);
        }
        $grns = $b->get()->getResultArray();
        $out  = [];
        foreach ($grns as $g) {
            $lines = $this->unbilledLinesForGrn((int) $g['id']);
            if ($lines === []) {
                continue;
            }
            $g['lines']      = $lines;
            $g['from_truck'] = ! empty($g['tr_number']) || ! empty($g['vehicle_no']);
            $out[]           = $g;
        }

        return $out;
    }

    /**
     * @return list<array<string,mixed>>
     */
    public function unbilledLinesForGrn(int $grnId): array
    {
        $items = $this->db->table('grn_items gi')
            ->select('gi.*, i.name AS item_name, i.sku')
            ->join('items i', 'i.id = gi.item_id', 'left')
            ->where('gi.grn_id', $grnId)
            ->get()->getResultArray();
        $out = [];
        foreach ($items as $it) {
            $received = (float) ($it['qty_received'] ?? 0);
            $billed   = $this->billedQtyForGrnItem((int) $it['id']);
            $open     = round($received - $billed, 3);
            if ($open <= 0) {
                continue;
            }
            $it['qty_unbilled'] = $open;
            $it['qty_billed']   = $billed;
            $out[]              = $it;
        }

        return $out;
    }

    private function billedQtyForGrnItem(int $grnItemId): float
    {
        if ($grnItemId <= 0 || ! $this->ready()) {
            return 0.0;
        }
        $row = $this->db->table('purchase_entry_items pei')
            ->selectSum('pei.qty', 'qty')
            ->join('purchase_entries pe', 'pe.id = pei.pe_id', 'inner')
            ->where('pei.grn_item_id', $grnItemId)
            ->whereIn('pe.status', ['DRAFT', 'POSTED'])
            ->get()->getRowArray();

        return (float) ($row['qty'] ?? 0);
    }

    /**
     * @param array<string,mixed> $header
     * @param list<array<string,mixed>> $lines
     * @return array{ok:bool,message:string,id?:int}
     */
    public function save(array $header, array $lines, ?int $id, int $userId, bool $post = false): array
    {
        if (! $this->ready()) {
            return ['ok' => false, 'message' => 'Purchase Entry tables not installed. Run erp:patch.'];
        }
        $vendorId = (int) ($header['vendor_id'] ?? 0);
        $grnId    = (int) ($header['grn_id'] ?? 0) ?: null;
        $date     = trim((string) ($header['pe_date'] ?? date('Y-m-d')));
        if ($vendorId <= 0) {
            return ['ok' => false, 'message' => 'Vendor is required.'];
        }
        if ($this->specs->bool('pe_requires_grn', true) && ! $grnId) {
            return ['ok' => false, 'message' => 'GRN is required for Purchase Entry (Org Setting).'];
        }
        if ($lines === []) {
            return ['ok' => false, 'message' => 'Add at least one line.'];
        }

        $clean = [];
        $total = 0.0;
        foreach ($lines as $ln) {
            $itemId = (int) ($ln['item_id'] ?? 0);
            $qty    = round((float) ($ln['qty'] ?? 0), 3);
            $rate   = round((float) ($ln['rate'] ?? 0), 2);
            $grnItemId = (int) ($ln['grn_item_id'] ?? 0) ?: null;
            if ($itemId <= 0 || $qty <= 0) {
                continue;
            }
            if ($grnItemId) {
                $open = $this->unbilledOpenForItem($grnItemId, $id);
                if ($qty > $open + 0.0005) {
                    return ['ok' => false, 'message' => 'Qty exceeds unbilled GRN qty for an item (open ' . $open . ').'];
                }
            }
            $amt = round($qty * $rate, 2);
            $total += $amt;
            $clean[] = [
                'grn_item_id' => $grnItemId,
                'item_id'     => $itemId,
                'unit_code'   => trim((string) ($ln['unit_code'] ?? 'Nos')) ?: 'Nos',
                'qty'         => $qty,
                'rate'        => $rate,
                'amount'      => $amt,
                'narration'   => trim((string) ($ln['narration'] ?? '')) ?: null,
            ];
        }
        if ($clean === []) {
            return ['ok' => false, 'message' => 'No valid lines.'];
        }

        $now = date('Y-m-d H:i:s');
        $this->db->transBegin();
        try {
            if ($id) {
                $cur = $this->db->table('purchase_entries')->where('id', $id)->get()->getRowArray();
                if (! $cur || ($cur['status'] ?? '') !== 'DRAFT') {
                    throw new \RuntimeException('Only draft Purchase Entries can be edited.');
                }
                $this->db->table('purchase_entries')->where('id', $id)->update([
                    'pe_date'          => $date,
                    'vendor_id'        => $vendorId,
                    'grn_id'           => $grnId,
                    'vendor_bill_no'   => trim((string) ($header['vendor_bill_no'] ?? '')) ?: null,
                    'vendor_bill_date' => trim((string) ($header['vendor_bill_date'] ?? '')) ?: null,
                    'total_amount'     => $total,
                    'narration'        => trim((string) ($header['narration'] ?? '')) ?: null,
                    'updated_at'       => $now,
                ]);
                $this->db->table('purchase_entry_items')->where('pe_id', $id)->delete();
            } else {
                $alloc = $this->numbers->allocate('PE', $date);
                $this->db->table('purchase_entries')->insert([
                    'pe_number'        => $alloc['number'],
                    'pe_date'          => $date,
                    'vendor_id'        => $vendorId,
                    'grn_id'           => $grnId,
                    'vendor_bill_no'   => trim((string) ($header['vendor_bill_no'] ?? '')) ?: null,
                    'vendor_bill_date' => trim((string) ($header['vendor_bill_date'] ?? '')) ?: null,
                    'status'           => 'DRAFT',
                    'total_amount'     => $total,
                    'narration'        => trim((string) ($header['narration'] ?? '')) ?: null,
                    'format_id'        => $alloc['format_id'],
                    'tnx_inc'          => $alloc['inc'],
                    'created_by'       => $userId ?: null,
                    'created_at'       => $now,
                    'updated_at'       => $now,
                ]);
                $id = (int) $this->db->insertID();
            }
            foreach ($clean as $ln) {
                $ln['pe_id'] = $id;
                $this->db->table('purchase_entry_items')->insert($ln);
            }

            if ($post) {
                $this->postMoney($id, $userId);
            }
            $this->db->transCommit();
        } catch (\Throwable $e) {
            $this->db->transRollback();

            return ['ok' => false, 'message' => $e->getMessage()];
        }

        return ['ok' => true, 'message' => $post ? 'Purchase Entry posted.' : 'Purchase Entry saved.', 'id' => $id];
    }

    private function unbilledOpenForItem(int $grnItemId, ?int $excludePeId): float
    {
        $gi = $this->db->table('grn_items')->where('id', $grnItemId)->get()->getRowArray();
        if (! $gi) {
            return 0.0;
        }
        $b = $this->db->table('purchase_entry_items pei')
            ->selectSum('pei.qty', 'qty')
            ->join('purchase_entries pe', 'pe.id = pei.pe_id', 'inner')
            ->where('pei.grn_item_id', $grnItemId)
            ->whereIn('pe.status', ['DRAFT', 'POSTED']);
        if ($excludePeId) {
            $b->where('pe.id !=', $excludePeId);
        }
        $row = $b->get()->getRowArray();

        return round((float) ($gi['qty_received'] ?? 0) - (float) ($row['qty'] ?? 0), 3);
    }

    private function postMoney(int $id, int $userId): void
    {
        $pe = $this->db->table('purchase_entries')->where('id', $id)->get()->getRowArray();
        if (! $pe || ($pe['status'] ?? '') === 'POSTED') {
            throw new \RuntimeException('Already posted or not found.');
        }
        $amount = (float) ($pe['total_amount'] ?? 0);
        if ($amount <= 0) {
            throw new \RuntimeException('Amount must be greater than zero to post.');
        }
        $partyId   = $this->ensureVendorLedger((int) $pe['vendor_id']);
        $purchId   = $this->systemLedgerId('PURCH');
        if ($partyId <= 0 || $purchId <= 0) {
            throw new \RuntimeException('Vendor ledger or Purchase ledger is missing.');
        }
        $now = date('Y-m-d H:i:s');
        // Money voucher reuses PE document number for traceability (no second series consume).
        $this->db->table(Books::VOUCHER_TABLE)->insert([
            'voucher_type'    => 'purchase_entry',
            'voucher_no'      => (string) $pe['pe_number'],
            'format_id'       => $pe['format_id'] ?? null,
            'tnx_inc'         => $pe['tnx_inc'] ?? null,
            'voucher_date'    => (string) $pe['pe_date'],
            'party_ledger_id' => $partyId,
            'source_doc_type' => 'PE',
            'source_doc_id'   => $id,
            'total_amount'    => $amount,
            'status'          => 'posted',
            'narration'       => 'Purchase Entry ' . ($pe['pe_number'] ?? $id),
            'created_by'      => $userId ?: null,
            'created_at'      => $now,
            'updated_at'      => $now,
        ]);
        $accId = (int) $this->db->insertID();
        $lines = [
            ['ledger_id' => $purchId, 'side' => Books::SIDE_DR, 'amount' => $amount, 'narration' => 'Purchase'],
            ['ledger_id' => $partyId, 'side' => Books::SIDE_CR, 'amount' => $amount, 'narration' => 'Vendor'],
        ];
        foreach ($lines as $i => $ln) {
            $this->db->table(Books::VOUCHER_LINE_TABLE)->insert([
                'voucher_id' => $accId,
                'ledger_id'  => $ln['ledger_id'],
                'side'       => $ln['side'],
                'amount'     => $ln['amount'],
                'narration'  => $ln['narration'],
                'sort_order' => $i,
            ]);
        }
        $this->books->postMoneyLines($accId, 'purchase_entry', (string) $pe['pe_date'], $lines, $userId, $id);
        $this->db->table('purchase_entries')->where('id', $id)->update([
            'status'         => 'POSTED',
            'acc_voucher_id' => $accId,
            'updated_at'     => $now,
        ]);
    }

    /**
     * Cancel a posted PE: cancel money log + mark PE CANCELLED (GRN stock unchanged).
     *
     * @return array{ok:bool,message:string}
     */
    public function cancel(int $id, int $userId): array
    {
        if (! $this->ready() || $id <= 0) {
            return ['ok' => false, 'message' => 'Purchase Entry not found.'];
        }
        $pe = $this->db->table('purchase_entries')->where('id', $id)->get()->getRowArray();
        if (! $pe) {
            return ['ok' => false, 'message' => 'Purchase Entry not found.'];
        }
        $status = (string) ($pe['status'] ?? '');
        if ($status === 'CANCELLED') {
            return ['ok' => false, 'message' => 'Already cancelled.'];
        }
        if ($status === 'DRAFT') {
            $this->db->table('purchase_entry_items')->where('pe_id', $id)->delete();
            $this->db->table('purchase_entries')->where('id', $id)->delete();

            return ['ok' => true, 'message' => 'Draft Purchase Entry deleted.'];
        }
        if ($status !== 'POSTED') {
            return ['ok' => false, 'message' => 'Only posted or draft entries can be cancelled.'];
        }

        $this->db->transBegin();
        try {
            $accId = (int) ($pe['acc_voucher_id'] ?? 0);
            if ($accId > 0) {
                $this->books->cancelMoneyForVoucher($accId);
                if ($this->db->tableExists(Books::VOUCHER_TABLE)) {
                    $this->db->table(Books::VOUCHER_TABLE)->where('id', $accId)->update([
                        'status'     => 'cancelled',
                        'updated_at' => date('Y-m-d H:i:s'),
                    ]);
                }
            }
            $this->db->table('purchase_entries')->where('id', $id)->update([
                'status'     => 'CANCELLED',
                'updated_at' => date('Y-m-d H:i:s'),
            ]);
            $this->db->transCommit();
        } catch (\Throwable $e) {
            $this->db->transRollback();

            return ['ok' => false, 'message' => $e->getMessage()];
        }

        return ['ok' => true, 'message' => 'Purchase Entry ' . ($pe['pe_number'] ?? $id) . ' cancelled.'];
    }

    /** Public for Payment outstanding hint / smoke. */
    public function vendorLedgerId(int $vendorId): int
    {
        return $this->ensureVendorLedger($vendorId);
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
