<?php

namespace App\Services;

use CodeIgniter\Database\BaseConnection;
use Config\Books;

/**
 * Receipt / Payment / Contra / Journal + bulk R/P → acc_vouchers + ledger_entries only.
 */
class AccountMoneyService
{
    public const KINDS = [
        'receipt' => ['label' => 'Receipt', 'format' => 'RV'],
        'payment' => ['label' => 'Payment', 'format' => 'PV'],
        'contra'  => ['label' => 'Contra', 'format' => 'CV'],
        'journal' => ['label' => 'Journal', 'format' => 'JV'],
    ];

    private BaseConnection $db;
    private BooksPostingService $books;
    private NumberSeriesService $numbers;

    public function __construct(?BaseConnection $db = null)
    {
        $this->db      = $db ?? db_connect();
        $this->books   = new BooksPostingService($this->db);
        $this->numbers = new NumberSeriesService($this->db);
    }

    /** @return list<array<string,mixed>> */
    public function list(string $kind, string $from, string $to): array
    {
        if (! $this->db->tableExists(Books::VOUCHER_TABLE)) {
            return [];
        }

        return $this->db->table(Books::VOUCHER_TABLE . ' v')
            ->select('v.*, pl.name AS party_name, cl.name AS cash_name')
            ->join(Books::LEDGER_TABLE . ' pl', 'pl.id = v.party_ledger_id', 'left')
            ->join(Books::LEDGER_TABLE . ' cl', 'cl.id = v.cash_ledger_id', 'left')
            ->where('v.voucher_type', $kind)
            ->where('v.voucher_date >=', $from)
            ->where('v.voucher_date <=', $to)
            ->orderBy('v.voucher_date', 'DESC')
            ->orderBy('v.id', 'DESC')
            ->get()->getResultArray();
    }

    public function get(int $id): array
    {
        $header = $this->db->table(Books::VOUCHER_TABLE)->where('id', $id)->get()->getRowArray();
        if (! $header) {
            return ['ok' => false, 'message' => 'Voucher not found.'];
        }
        $lines = $this->db->table(Books::VOUCHER_LINE_TABLE . ' ln')
            ->select('ln.*, l.name AS ledger_name, l.code AS ledger_code')
            ->join(Books::LEDGER_TABLE . ' l', 'l.id = ln.ledger_id', 'left')
            ->where('ln.voucher_id', $id)
            ->orderBy('ln.sort_order')
            ->get()->getResultArray();

        return ['ok' => true, 'header' => $header, 'lines' => $lines];
    }

    /**
     * @param array{voucher_date:string,narration?:string,party_ledger_id?:int,cash_ledger_id?:int,lines:list<array>} $input
     */
    public function save(string $kind, array $input, int $userId, ?int $id = null): array
    {
        if (! isset(self::KINDS[$kind])) {
            return ['ok' => false, 'message' => 'Unknown voucher kind.'];
        }
        $date = (string) ($input['voucher_date'] ?? '');
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            return ['ok' => false, 'message' => 'Valid date is required.'];
        }
        $lines = $this->normalizeLines($kind, $input);
        if (isset($lines['error'])) {
            return ['ok' => false, 'message' => $lines['error']];
        }
        /** @var list<array{ledger_id:int,side:string,amount:float,narration?:string}> $moneyLines */
        $moneyLines = $lines['money'];
        $total      = $lines['total'];

        $this->db->transBegin();
        try {
            $now = date('Y-m-d H:i:s');
            if ($id) {
                $cur = $this->db->table(Books::VOUCHER_TABLE)->where('id', $id)->get()->getRowArray();
                if (! $cur || ($cur['status'] ?? '') === 'cancelled') {
                    throw new \RuntimeException('Voucher not found or cancelled.');
                }
                $this->books->cancelMoneyForVoucher($id);
                $this->db->table(Books::VOUCHER_LINE_TABLE)->where('voucher_id', $id)->delete();
                $this->db->table(Books::VOUCHER_TABLE)->where('id', $id)->update([
                    'voucher_date'     => $date,
                    'party_ledger_id'  => $input['party_ledger_id'] ?? null,
                    'cash_ledger_id'   => $input['cash_ledger_id'] ?? null,
                    'narration'        => $input['narration'] ?? null,
                    'total_amount'     => $total,
                    'status'           => 'posted',
                    'updated_at'       => $now,
                ]);
            } else {
                $alloc = $this->numbers->allocate(self::KINDS[$kind]['format'], $date, isset($input['format_id']) ? (int) $input['format_id'] : null);
                $no    = $alloc['number'];
                $this->db->table(Books::VOUCHER_TABLE)->insert([
                    'voucher_type'    => $kind,
                    'voucher_no'      => $no,
                    'format_id'       => $alloc['format_id'],
                    'tnx_inc'         => $alloc['inc'],
                    'voucher_date'    => $date,
                    'party_ledger_id' => $input['party_ledger_id'] ?? null,
                    'cash_ledger_id'  => $input['cash_ledger_id'] ?? null,
                    'narration'       => $input['narration'] ?? null,
                    'total_amount'    => $total,
                    'status'          => 'posted',
                    'created_by'      => $userId ?: null,
                    'created_at'      => $now,
                    'updated_at'      => $now,
                ]);
                $id = (int) $this->db->insertID();
            }

            $sort = 0;
            foreach ($moneyLines as $ln) {
                $this->db->table(Books::VOUCHER_LINE_TABLE)->insert([
                    'voucher_id' => $id,
                    'ledger_id'  => $ln['ledger_id'],
                    'side'       => $ln['side'],
                    'amount'     => $ln['amount'],
                    'narration'  => $ln['narration'] ?? null,
                    'sort_order' => $sort++,
                ]);
            }
            $this->books->postMoneyLines($id, $kind, $date, $moneyLines, $userId ?: null);
            $this->db->transCommit();
        } catch (\Throwable $e) {
            $this->db->transRollback();

            return ['ok' => false, 'message' => $e->getMessage()];
        }

        return ['ok' => true, 'message' => self::KINDS[$kind]['label'] . ' saved.', 'id' => $id];
    }

    /**
     * Bulk: one voucher per party row against cash/bank.
     *
     * @param list<array{party_ledger_id:int,amount:float,narration?:string}> $rows
     */
    public function saveBulk(string $kind, string $date, int $cashLedgerId, array $rows, int $userId): array
    {
        if (! in_array($kind, ['receipt', 'payment'], true)) {
            return ['ok' => false, 'message' => 'Bulk only supports receipt or payment.'];
        }
        if ($cashLedgerId <= 0) {
            return ['ok' => false, 'message' => 'Choose cash / bank ledger.'];
        }
        $ok = 0;
        $errors = [];
        foreach ($rows as $i => $row) {
            $amt = round((float) ($row['amount'] ?? 0), 2);
            $party = (int) ($row['party_ledger_id'] ?? 0);
            if ($amt <= 0 || $party <= 0) {
                continue;
            }
            $input = [
                'voucher_date'    => $date,
                'party_ledger_id' => $party,
                'cash_ledger_id'  => $cashLedgerId,
                'narration'       => $row['narration'] ?? ('Bulk ' . $kind),
                'amount'          => $amt,
            ];
            $res = $this->save($kind, $input, $userId);
            if ($res['ok']) {
                $ok++;
            } else {
                $errors[] = 'Row ' . ($i + 1) . ': ' . ($res['message'] ?? 'failed');
            }
        }
        if ($ok === 0) {
            return ['ok' => false, 'message' => $errors[0] ?? 'No valid bulk rows.'];
        }

        return ['ok' => true, 'message' => "Posted {$ok} {$kind} voucher(s).", 'count' => $ok, 'errors' => $errors];
    }

    public function cancel(int $id, int $userId): array
    {
        $this->db->transBegin();
        try {
            $row = $this->db->table(Books::VOUCHER_TABLE)->where('id', $id)->get()->getRowArray();
            if (! $row) {
                throw new \RuntimeException('Voucher not found.');
            }
            $this->books->cancelMoneyForVoucher($id);
            $this->db->table(Books::VOUCHER_TABLE)->where('id', $id)->update([
                'status'     => 'cancelled',
                'updated_at' => date('Y-m-d H:i:s'),
            ]);
            $this->db->transCommit();
        } catch (\Throwable $e) {
            $this->db->transRollback();

            return ['ok' => false, 'message' => $e->getMessage()];
        }

        return ['ok' => true, 'message' => 'Voucher cancelled.'];
    }

    /** @return list<array<string,mixed>> */
    public function ledgerOptions(?bool $cashBankOnly = null): array
    {
        if (! $this->db->tableExists(Books::LEDGER_TABLE)) {
            return [];
        }
        $b = $this->db->table(Books::LEDGER_TABLE)->where('is_active', 1)->orderBy('name');
        if ($cashBankOnly === true) {
            $b->where('is_cash_bank', 1);
        } elseif ($cashBankOnly === false) {
            $b->where('is_cash_bank', 0);
        }

        return $b->get()->getResultArray();
    }

    /**
     * @return array{money:list<array>,total:float}|array{error:string}
     */
    private function normalizeLines(string $kind, array $input): array
    {
        if ($kind === 'journal') {
            $raw = $input['lines'] ?? [];
            if (is_string($raw)) {
                $raw = json_decode($raw, true) ?: [];
            }
            $money = [];
            $dr = $cr = 0.0;
            foreach ($raw as $ln) {
                $amt = round((float) ($ln['amount'] ?? 0), 2);
                $lid = (int) ($ln['ledger_id'] ?? 0);
                $side = strtolower((string) ($ln['side'] ?? ''));
                if ($amt <= 0 || $lid <= 0 || ! in_array($side, [Books::SIDE_DR, Books::SIDE_CR], true)) {
                    continue;
                }
                $money[] = ['ledger_id' => $lid, 'side' => $side, 'amount' => $amt, 'narration' => $ln['narration'] ?? null];
                if ($side === Books::SIDE_DR) {
                    $dr += $amt;
                } else {
                    $cr += $amt;
                }
            }
            if ($money === [] || abs($dr - $cr) > 0.009) {
                return ['error' => 'Journal needs balanced debit and credit lines.'];
            }

            return ['money' => $money, 'total' => round($dr, 2)];
        }

        if ($kind === 'contra') {
            $from = (int) ($input['cash_ledger_id'] ?? 0);
            $to   = (int) ($input['party_ledger_id'] ?? $input['to_ledger_id'] ?? 0);
            $amt  = round((float) ($input['amount'] ?? 0), 2);
            if ($from <= 0 || $to <= 0 || $from === $to || $amt <= 0) {
                return ['error' => 'Contra needs two different cash/bank ledgers and an amount.'];
            }

            return [
                'money' => [
                    ['ledger_id' => $to, 'side' => Books::SIDE_DR, 'amount' => $amt, 'narration' => $input['narration'] ?? 'Contra'],
                    ['ledger_id' => $from, 'side' => Books::SIDE_CR, 'amount' => $amt, 'narration' => $input['narration'] ?? 'Contra'],
                ],
                'total' => $amt,
            ];
        }

        // receipt / payment
        $party = (int) ($input['party_ledger_id'] ?? 0);
        $cash  = (int) ($input['cash_ledger_id'] ?? 0);
        $amt   = round((float) ($input['amount'] ?? 0), 2);
        if ($party <= 0 || $cash <= 0 || $amt <= 0) {
            return ['error' => 'Party, cash/bank and amount are required.'];
        }
        if ($kind === 'receipt') {
            // Dr Cash, Cr Party
            $money = [
                ['ledger_id' => $cash, 'side' => Books::SIDE_DR, 'amount' => $amt, 'narration' => $input['narration'] ?? 'Receipt'],
                ['ledger_id' => $party, 'side' => Books::SIDE_CR, 'amount' => $amt, 'narration' => $input['narration'] ?? 'Receipt'],
            ];
        } else {
            // Dr Party, Cr Cash
            $money = [
                ['ledger_id' => $party, 'side' => Books::SIDE_DR, 'amount' => $amt, 'narration' => $input['narration'] ?? 'Payment'],
                ['ledger_id' => $cash, 'side' => Books::SIDE_CR, 'amount' => $amt, 'narration' => $input['narration'] ?? 'Payment'],
            ];
        }

        return ['money' => $money, 'total' => $amt];
    }
}
