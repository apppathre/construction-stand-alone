<?php

namespace App\Services;

use CodeIgniter\Database\BaseConnection;
use Config\Books;

/**
 * Cash pays to temporary/casual labour not on the labourers master.
 * Posts Dr WAGE / Cr cash via LaborPaymentService (source TL).
 */
class TemporaryLabourPayService
{
    private BaseConnection $db;
    private NumberSeriesService $numbers;
    private BooksPostingService $books;

    public function __construct(?BaseConnection $db = null)
    {
        $this->db      = $db ?? db_connect();
        $this->numbers = new NumberSeriesService($this->db);
        $this->books   = new BooksPostingService($this->db);
    }

    public function ready(): bool
    {
        return $this->db->tableExists('temporary_labour_pays');
    }

    /**
     * @return list<array<string,mixed>>
     */
    public function list(?int $projectId = null, ?string $from = null, ?string $to = null): array
    {
        if (! $this->ready()) {
            return [];
        }
        $b = $this->db->table('temporary_labour_pays t')
            ->select('t.*, p.name AS project_name, p.code AS project_code')
            ->join('projects p', 'p.id = t.project_id', 'left')
            ->orderBy('t.pay_date', 'DESC')
            ->orderBy('t.id', 'DESC')
            ->limit(200);
        if ($projectId && $projectId > 0) {
            $b->where('t.project_id', $projectId);
        }
        if ($from) {
            $b->where('t.pay_date >=', $from);
        }
        if ($to) {
            $b->where('t.pay_date <=', $to);
        }

        return $b->get()->getResultArray();
    }

    /**
     * @param array<string,mixed> $in
     * @return array{ok:bool,message:string,id?:int,acc_voucher_id?:int}
     */
    public function saveAndPost(array $in, int $userId): array
    {
        if (! $this->ready()) {
            return ['ok' => false, 'message' => 'Temporary labour tables missing. Run erp:patch.'];
        }
        $date   = trim((string) ($in['pay_date'] ?? date('Y-m-d')));
        $name   = trim((string) ($in['person_name'] ?? ''));
        $amount = round((float) ($in['amount'] ?? 0), 2);
        $cashId = (int) ($in['cash_ledger_id'] ?? 0);
        $note   = trim((string) ($in['work_note'] ?? ''));
        $pid    = (int) ($in['project_id'] ?? 0) ?: null;

        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            return ['ok' => false, 'message' => 'Valid pay date is required.'];
        }
        if ($name === '') {
            return ['ok' => false, 'message' => 'Person name is required.'];
        }
        if ($amount <= 0) {
            return ['ok' => false, 'message' => 'Amount must be greater than zero.'];
        }
        if ($cashId <= 0) {
            $cashId = (new LaborPaymentService($this->db))->defaultCashLedgerId();
        }
        if ($cashId <= 0) {
            return ['ok' => false, 'message' => 'Choose cash / bank ledger.'];
        }
        if ($pid) {
            if (! $this->db->table('projects')->where('id', $pid)->countAllResults()) {
                return ['ok' => false, 'message' => 'Project not found.'];
            }
        }
        $wageLedger = $this->systemLedgerId('WAGE');
        if ($wageLedger <= 0) {
            return ['ok' => false, 'message' => 'Wage expense ledger missing. Run erp:patch.'];
        }

        $narration = 'Temp labour: ' . $name;
        if ($note !== '') {
            $narration .= ' · ' . $note;
        }

        $this->db->transBegin();
        try {
            $now  = date('Y-m-d H:i:s');
            $alloc = $this->numbers->allocate('TL', $date);
            $payNo = $alloc['number'];
            $this->db->table('temporary_labour_pays')->insert([
                'pay_no'         => $payNo,
                'pay_date'       => $date,
                'project_id'     => $pid,
                'person_name'    => $name,
                'work_note'      => $note !== '' ? $note : null,
                'amount'         => $amount,
                'cash_ledger_id' => $cashId,
                'status'         => 'POSTED',
                'created_by'     => $userId ?: null,
                'created_at'     => $now,
                'updated_at'     => $now,
            ]);
            $id = (int) $this->db->insertID();

            $pay = new LaborPaymentService($this->db);
            $entry = $pay->recordPayment([
                'pay_date'        => $date,
                'amount'          => $amount,
                'mode'            => 'cash',
                'cash_ledger_id'  => $cashId,
                'party_ledger_id' => $wageLedger,
                'source_type'     => 'TL',
                'source_id'       => $id,
                'narration'       => $narration,
            ], $userId, false);

            $this->db->table('temporary_labour_pays')->where('id', $id)->update([
                'acc_voucher_id' => $entry['acc_voucher_id'] ?? null,
                'updated_at'     => $now,
            ]);

            $this->db->transCommit();
        } catch (\Throwable $e) {
            $this->db->transRollback();

            return ['ok' => false, 'message' => $e->getMessage()];
        }

        return [
            'ok'             => true,
            'id'             => $id,
            'acc_voucher_id' => $entry['acc_voucher_id'] ?? null,
            'message'        => 'Temporary labour pay ' . $payNo . ' posted.',
        ];
    }

    /**
     * @return array{ok:bool,message:string}
     */
    public function cancel(int $id, int $userId): array
    {
        if (! $this->ready() || $id <= 0) {
            return ['ok' => false, 'message' => 'Payment not found.'];
        }
        $row = $this->db->table('temporary_labour_pays')->where('id', $id)->get()->getRowArray();
        if (! $row) {
            return ['ok' => false, 'message' => 'Payment not found.'];
        }
        if (($row['status'] ?? '') === 'CANCELLED') {
            return ['ok' => false, 'message' => 'Already cancelled.'];
        }

        $this->db->transBegin();
        try {
            $accId = (int) ($row['acc_voucher_id'] ?? 0);
            if ($accId <= 0 && $this->db->tableExists(Books::VOUCHER_TABLE)) {
                $acc = $this->db->table(Books::VOUCHER_TABLE)
                    ->where(['source_doc_type' => 'TL', 'source_doc_id' => $id])
                    ->orderBy('id', 'DESC')
                    ->get()->getRowArray();
                $accId = (int) ($acc['id'] ?? 0);
            }
            if ($accId > 0) {
                $this->books->cancelMoneyForVoucher($accId);
                $this->db->table(Books::VOUCHER_TABLE)->where('id', $accId)->update([
                    'status'     => 'cancelled',
                    'updated_at' => date('Y-m-d H:i:s'),
                ]);
            }
            $this->db->table('temporary_labour_pays')->where('id', $id)->update([
                'status'     => 'CANCELLED',
                'updated_at' => date('Y-m-d H:i:s'),
            ]);
            $this->db->transCommit();
        } catch (\Throwable $e) {
            $this->db->transRollback();

            return ['ok' => false, 'message' => $e->getMessage()];
        }

        return ['ok' => true, 'message' => 'Temporary labour pay ' . ($row['pay_no'] ?? $id) . ' cancelled.'];
    }

    private function systemLedgerId(string $code): int
    {
        $row = $this->db->table(Books::LEDGER_TABLE)->where('code', $code)->get()->getRow();

        return $row ? (int) $row->id : 0;
    }
}
