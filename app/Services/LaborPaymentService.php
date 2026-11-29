<?php

namespace App\Services;

use CodeIgniter\Database\BaseConnection;
use Config\Books;

/**
 * Payment history for contractor bills (CP), labour wages (LW), and temporary labour (TL)
 * → acc_vouchers + ledger_entries.
 */
class LaborPaymentService
{
    /** @var list<string> */
    public const SOURCE_TYPES = ['CP', 'LW', 'TL'];

    private BaseConnection $db;
    private BooksPostingService $books;
    private NumberSeriesService $numbers;

    public function __construct(?BaseConnection $db = null)
    {
        $this->db      = $db ?? db_connect();
        $this->books   = new BooksPostingService($this->db);
        $this->numbers = new NumberSeriesService($this->db);
    }

    /**
     * Record a labour/contractor payment and post money (Dr party/expense, Cr cash).
     *
     * @param array{
     *   pay_date:string,amount:float,mode?:string,cash_ledger_id:int,party_ledger_id:int,
     *   source_type:string,source_id:int,narration?:string
     * } $in
     * @return array{ok:bool,message?:string,id?:int,acc_voucher_id?:int}
     */
    public function recordPayment(array $in, int $userId, bool $ownTransaction = true): array
    {
        $amount = round((float) ($in['amount'] ?? 0), 2);
        $cashId = (int) ($in['cash_ledger_id'] ?? 0);
        $party  = (int) ($in['party_ledger_id'] ?? 0);
        $date   = (string) ($in['pay_date'] ?? date('Y-m-d'));
        $src    = strtoupper((string) ($in['source_type'] ?? ''));
        $srcId  = (int) ($in['source_id'] ?? 0);
        if ($amount <= 0 || $cashId <= 0 || $party <= 0 || $srcId <= 0 || ! in_array($src, self::SOURCE_TYPES, true)) {
            return ['ok' => false, 'message' => 'Payment needs amount, cash ledger, party ledger and source.'];
        }
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            $date = date('Y-m-d');
        }
        $narration = trim((string) ($in['narration'] ?? '')) ?: ('Labour payment ' . $src . '-' . $srcId);
        $mode      = strtolower((string) ($in['mode'] ?? 'cash')) ?: 'cash';

        if ($ownTransaction) {
            $this->db->transBegin();
        }
        try {
            $now = date('Y-m-d H:i:s');
            $no  = $this->numbers->nextNumber('PV');
            $this->db->table(Books::VOUCHER_TABLE)->insert([
                'voucher_type'    => 'payment',
                'voucher_no'      => $no,
                'voucher_date'    => $date,
                'party_ledger_id' => $party,
                'cash_ledger_id'  => $cashId,
                'source_doc_type' => $src,
                'source_doc_id'   => $srcId,
                'total_amount'    => $amount,
                'status'          => 'posted',
                'narration'       => $narration,
                'created_by'      => $userId ?: null,
                'created_at'      => $now,
                'updated_at'      => $now,
            ]);
            $accId = (int) $this->db->insertID();
            $money = [
                ['ledger_id' => $party, 'side' => Books::SIDE_DR, 'amount' => $amount, 'narration' => $narration],
                ['ledger_id' => $cashId, 'side' => Books::SIDE_CR, 'amount' => $amount, 'narration' => $narration],
            ];
            $sort = 0;
            foreach ($money as $ln) {
                $this->db->table(Books::VOUCHER_LINE_TABLE)->insert([
                    'voucher_id' => $accId,
                    'ledger_id'  => $ln['ledger_id'],
                    'side'       => $ln['side'],
                    'amount'     => $ln['amount'],
                    'narration'  => $ln['narration'],
                    'sort_order' => $sort++,
                ]);
            }
            $this->books->postMoneyLines($accId, 'payment', $date, $money, $userId ?: null, $srcId);

            $this->db->table('labour_payment_entries')->insert([
                'pay_date'        => $date,
                'amount'          => $amount,
                'mode'            => $mode,
                'cash_ledger_id'  => $cashId,
                'party_ledger_id' => $party,
                'source_type'     => $src,
                'source_id'       => $srcId,
                'acc_voucher_id'  => $accId,
                'narration'       => $narration,
                'created_by'      => $userId ?: null,
                'created_at'      => $now,
            ]);
            $entryId = (int) $this->db->insertID();
            if ($ownTransaction) {
                $this->db->transCommit();
            }
        } catch (\Throwable $e) {
            if ($ownTransaction) {
                $this->db->transRollback();
            }
            throw $e;
        }

        return ['ok' => true, 'id' => $entryId, 'acc_voucher_id' => $accId, 'message' => 'Payment posted (' . $no . ').'];
    }

    public function ensureContractorLedger(int $contractorId): int
    {
        if ($contractorId <= 0 || ! $this->db->tableExists(Books::LEDGER_TABLE)) {
            return 0;
        }
        $row = $this->db->table(Books::LEDGER_TABLE)
            ->where(['party_type' => 'contractor', 'party_id' => $contractorId])
            ->get()->getRow();
        if ($row) {
            return (int) $row->id;
        }
        $c = $this->db->table('contractors')->where('id', $contractorId)->get()->getRow();
        if (! $c) {
            return 0;
        }
        $now = date('Y-m-d H:i:s');
        $this->db->table(Books::LEDGER_TABLE)->insert([
            'code'       => 'CT' . $contractorId,
            'name'       => (string) $c->name,
            'group_name' => 'Sundry Creditors',
            'nature'     => 'liability',
            'party_type' => 'contractor',
            'party_id'   => $contractorId,
            'is_active'  => 1,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return (int) $this->db->insertID();
    }

    public function ensureLabourerLedger(int $labourerId): int
    {
        if ($labourerId <= 0 || ! $this->db->tableExists(Books::LEDGER_TABLE)) {
            return 0;
        }
        $lab = $this->db->table('labourers')->where('id', $labourerId)->get()->getRow();
        if (! $lab) {
            return 0;
        }
        if (! empty($lab->ledger_id)) {
            return (int) $lab->ledger_id;
        }
        $row = $this->db->table(Books::LEDGER_TABLE)
            ->where(['party_type' => 'labourer', 'party_id' => $labourerId])
            ->get()->getRow();
        if ($row) {
            $this->db->table('labourers')->where('id', $labourerId)->update(['ledger_id' => (int) $row->id]);

            return (int) $row->id;
        }
        $now = date('Y-m-d H:i:s');
        $this->db->table(Books::LEDGER_TABLE)->insert([
            'code'       => 'LB' . $labourerId,
            'name'       => (string) $lab->name,
            'group_name' => 'Sundry Creditors',
            'nature'     => 'liability',
            'party_type' => 'labourer',
            'party_id'   => $labourerId,
            'is_active'  => 1,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $id = (int) $this->db->insertID();
        $this->db->table('labourers')->where('id', $labourerId)->update(['ledger_id' => $id]);

        return $id;
    }

    public function defaultCashLedgerId(): int
    {
        $specs = new OrgSpecService();
        $id    = (int) $specs->get('default_cash_ledger_id', '0');
        if ($id > 0) {
            return $id;
        }
        $id = (int) $specs->get('default_bank_ledger_id', '0');
        if ($id > 0) {
            return $id;
        }
        $row = $this->db->table(Books::LEDGER_TABLE)->where('code', 'CASH')->get()->getRow();

        return $row ? (int) $row->id : 0;
    }

    /** @return list<array<string,mixed>> */
    public function entriesFor(string $sourceType, int $sourceId): array
    {
        return $this->db->table('labour_payment_entries')
            ->where(['source_type' => $sourceType, 'source_id' => $sourceId])
            ->orderBy('pay_date', 'DESC')->orderBy('id', 'DESC')
            ->get()->getResultArray();
    }
}
