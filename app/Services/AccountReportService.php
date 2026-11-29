<?php

namespace App\Services;

use CodeIgniter\Database\BaseConnection;
use Config\Books;

/**
 * Day book, ledger, P&L, balance sheet — money log only (ledger_entries).
 */
class AccountReportService
{
    private BaseConnection $db;

    public function __construct(?BaseConnection $db = null)
    {
        $this->db = $db ?? db_connect();
    }

    public function ready(): bool
    {
        return $this->db->tableExists(Books::MONEY_TABLE) && $this->db->tableExists(Books::LEDGER_TABLE);
    }

    /** Human label for labour/contractor source on payment vouchers. */
    public static function sourceLabel(?string $sourceDocType): string
    {
        return match (strtoupper(trim((string) $sourceDocType))) {
            'CP' => 'Contractor bill',
            'LW' => 'Labour wage',
            'TL' => 'Temporary labour',
            default => '',
        };
    }

    public function dayBook(string $from, string $to): array
    {
        if (! $this->ready()) {
            return ['ok' => false, 'message' => 'Books not installed.'];
        }
        $rows = $this->db->table(Books::MONEY_TABLE . ' e')
            ->select('e.*, l.name AS ledger_name, l.code AS ledger_code, v.voucher_no, v.narration AS voucher_narration, v.source_doc_type, v.source_doc_id')
            ->join(Books::LEDGER_TABLE . ' l', 'l.id = e.ledger_id', 'left')
            ->join(Books::VOUCHER_TABLE . ' v', 'v.id = e.voucher_id', 'left')
            ->where('e.status', Books::LOG_ACTIVE)
            ->where('e.entry_on >=', $from)
            ->where('e.entry_on <=', $to)
            ->orderBy('e.entry_on')
            ->orderBy('e.voucher_id')
            ->orderBy('e.id')
            ->get()->getResultArray();

        foreach ($rows as &$r) {
            $r['source_label'] = self::sourceLabel($r['source_doc_type'] ?? null);
        }
        unset($r);

        // Tally-style: group lines under each voucher.
        $vouchers = [];
        foreach ($rows as $r) {
            $vid = (int) ($r['voucher_id'] ?? 0);
            $key = $vid > 0 ? (string) $vid : ('row-' . ($r['id'] ?? uniqid('', true)));
            if (! isset($vouchers[$key])) {
                $srcType = (string) ($r['source_doc_type'] ?? '');
                $vouchers[$key] = [
                    'voucher_id'      => $vid,
                    'entry_on'        => (string) ($r['entry_on'] ?? ''),
                    'voucher_no'      => (string) ($r['voucher_no'] ?? ''),
                    'voucher_type'    => (string) ($r['voucher_type'] ?? ''),
                    'source_doc_type' => $srcType,
                    'source_doc_id'   => (int) ($r['source_doc_id'] ?? 0),
                    'source_label'    => self::sourceLabel($srcType),
                    'narration'       => (string) ($r['voucher_narration'] ?? $r['narration'] ?? ''),
                    'lines'           => [],
                    'dr_total'        => 0.0,
                    'cr_total'        => 0.0,
                ];
            }
            $amt = (float) ($r['amount'] ?? 0);
            $side = (string) ($r['side'] ?? '');
            if ($side === Books::SIDE_DR) {
                $vouchers[$key]['dr_total'] = round($vouchers[$key]['dr_total'] + $amt, 2);
            } else {
                $vouchers[$key]['cr_total'] = round($vouchers[$key]['cr_total'] + $amt, 2);
            }
            $vouchers[$key]['lines'][] = $r;
        }

        return [
            'ok'       => true,
            'from'     => $from,
            'to'       => $to,
            'rows'     => $rows,
            'vouchers' => array_values($vouchers),
        ];
    }

    public function ledgerStatement(int $ledgerId, string $from, string $to): array
    {
        if (! $this->ready()) {
            return ['ok' => false, 'message' => 'Books not installed.'];
        }
        $ledger = $this->db->table(Books::LEDGER_TABLE)->where('id', $ledgerId)->get()->getRowArray();
        if (! $ledger) {
            return ['ok' => false, 'message' => 'Ledger not found.'];
        }
        $opening = (new BooksPostingService($this->db))->ledgerBalance($ledgerId, date('Y-m-d', strtotime($from . ' -1 day')));
        // opening_balance already in ledgerBalance; for as-of before from, subtract period — simpler: compute opening without period entries
        $opening = $this->balanceBefore($ledgerId, $from);

        $rows = $this->db->table(Books::MONEY_TABLE . ' e')
            ->select('e.*, v.voucher_no')
            ->join(Books::VOUCHER_TABLE . ' v', 'v.id = e.voucher_id', 'left')
            ->where(['e.ledger_id' => $ledgerId, 'e.status' => Books::LOG_ACTIVE])
            ->where('e.entry_on >=', $from)
            ->where('e.entry_on <=', $to)
            ->orderBy('e.entry_on')
            ->orderBy('e.id')
            ->get()->getResultArray();

        $running = $opening;
        $out     = [];
        foreach ($rows as $r) {
            $amt = (float) $r['amount'];
            $dr  = $r['side'] === Books::SIDE_DR ? $amt : 0.0;
            $cr  = $r['side'] === Books::SIDE_CR ? $amt : 0.0;
            $running = round($running + $dr - $cr, 2);
            $out[] = [
                'date'       => $r['entry_on'],
                'voucher_no' => $r['voucher_no'] ?? '',
                'voucher_type' => $r['voucher_type'],
                'narration'  => $r['narration'] ?? '',
                'debit'      => $dr,
                'credit'     => $cr,
                'balance'    => $running,
            ];
        }

        return [
            'ok'      => true,
            'ledger'  => $ledger,
            'from'    => $from,
            'to'      => $to,
            'opening' => $opening,
            'closing' => $running,
            'rows'    => $out,
        ];
    }

    public function profitAndLoss(string $from, string $to): array
    {
        if (! $this->ready()) {
            return ['ok' => false, 'message' => 'Books not installed.'];
        }
        $income  = $this->natureTotals(['income'], $from, $to, true);
        $expense = $this->natureTotals(['expense'], $from, $to, false);
        $incSum  = array_sum(array_column($income, 'amount'));
        $expSum  = array_sum(array_column($expense, 'amount'));

        return [
            'ok'       => true,
            'from'     => $from,
            'to'       => $to,
            'income'   => $income,
            'expense'  => $expense,
            'net'      => round($incSum - $expSum, 2),
        ];
    }

    public function balanceSheet(string $asOf): array
    {
        if (! $this->ready()) {
            return ['ok' => false, 'message' => 'Books not installed.'];
        }
        $assets      = $this->natureBalances(['asset'], $asOf);
        $liabilities = $this->natureBalances(['liability'], $asOf);
        $equity      = $this->natureBalances(['equity'], $asOf);
        // fold P&L to date into equity as "Current year surplus"
        $pl = $this->profitAndLoss('2000-01-01', $asOf);
        $net = (float) ($pl['net'] ?? 0);
        if (abs($net) > 0.009) {
            $equity[] = ['id' => 0, 'name' => 'Current year surplus / (deficit)', 'code' => '', 'amount' => $net];
        }
        $aSum = array_sum(array_column($assets, 'amount'));
        $lSum = array_sum(array_column($liabilities, 'amount'));
        $eSum = array_sum(array_column($equity, 'amount'));

        return [
            'ok'          => true,
            'as_of'       => $asOf,
            'assets'      => $assets,
            'liabilities' => $liabilities,
            'equity'      => $equity,
            'total_assets'=> round($aSum, 2),
            'total_le'    => round($lSum + $eSum, 2),
        ];
    }

    public function trialBalance(string $asOf): array
    {
        if (! $this->ready()) {
            return ['ok' => false, 'message' => 'Books not installed.'];
        }
        $rows = [];
        $dr = $cr = 0.0;
        foreach ($this->db->table(Books::LEDGER_TABLE)->where('is_active', 1)->orderBy('name')->get()->getResultArray() as $l) {
            $bal = $this->balanceAsOf((int) $l['id'], $asOf);
            if (abs($bal) < 0.009) {
                continue;
            }
            $debit  = $bal > 0 ? $bal : 0.0;
            $credit = $bal < 0 ? abs($bal) : 0.0;
            $dr += $debit;
            $cr += $credit;
            $rows[] = [
                'id'     => (int) $l['id'],
                'code'   => $l['code'],
                'name'   => $l['name'],
                'debit'  => $debit,
                'credit' => $credit,
            ];
        }

        $drTot = round($dr, 2);
        $crTot = round($cr, 2);

        return [
            'ok'         => true,
            'as_of'      => $asOf,
            'rows'       => $rows,
            'debit'      => $drTot,
            'credit'     => $crTot,
            'difference' => round($drTot - $crTot, 2),
        ];
    }

    /** Cash / bank day book with running balance for one (or all) cash/bank ledger(s). */
    public function cashBankBook(string $from, string $to, int $ledgerId = 0): array
    {
        if (! $this->ready()) {
            return ['ok' => false, 'message' => 'Books not installed.'];
        }
        $ledgers = $this->db->table(Books::LEDGER_TABLE)
            ->where('is_active', 1)
            ->where('is_cash_bank', 1)
            ->orderBy('name')
            ->get()->getResultArray();
        if ($ledgerId > 0) {
            $ledgers = array_values(array_filter($ledgers, static fn ($l) => (int) $l['id'] === $ledgerId));
        }
        if ($ledgers === []) {
            return ['ok' => true, 'from' => $from, 'to' => $to, 'ledger_id' => $ledgerId, 'rows' => [], 'opening' => 0, 'closing' => 0];
        }

        $allRows = [];
        $opening = 0.0;
        $closing = 0.0;
        foreach ($ledgers as $l) {
            $lid = (int) $l['id'];
            $open = $this->balanceBefore($lid, $from);
            $opening += $open;
            $stmt = $this->ledgerStatement($lid, $from, $to);
            foreach ($stmt['rows'] ?? [] as $r) {
                $allRows[] = array_merge($r, [
                    'ledger_id'   => $lid,
                    'ledger_name' => (string) ($l['name'] ?? ''),
                    'ledger_code' => (string) ($l['code'] ?? ''),
                ]);
            }
            $closing += (float) ($stmt['closing'] ?? $open);
        }
        usort($allRows, static function ($a, $b) {
            $c = strcmp((string) ($a['date'] ?? ''), (string) ($b['date'] ?? ''));
            if ($c !== 0) {
                return $c;
            }

            return strcmp((string) ($a['voucher_no'] ?? ''), (string) ($b['voucher_no'] ?? ''));
        });
        // Recompute running across sorted rows when multiple cash/bank ledgers selected.
        if (count($ledgers) === 1) {
            // balances already per-ledger from statement
        } else {
            $run = $opening;
            foreach ($allRows as &$r) {
                $run = round($run + (float) ($r['debit'] ?? 0) - (float) ($r['credit'] ?? 0), 2);
                $r['balance'] = $run;
            }
            unset($r);
            $closing = $run;
        }

        return [
            'ok'        => true,
            'from'      => $from,
            'to'        => $to,
            'ledger_id' => $ledgerId,
            'opening'   => round($opening, 2),
            'closing'   => round($closing, 2),
            'rows'      => $allRows,
            'ledgers'   => $ledgers,
        ];
    }

    /** Vendor ledgers with credit outstanding (we owe) as of date. */
    public function creditorsOutstanding(string $asOf): array
    {
        return $this->partyOutstanding($asOf, 'vendor', true);
    }

    /** Customer ledgers with debit outstanding (they owe) as of date. */
    public function debtorsOutstanding(string $asOf): array
    {
        return $this->partyOutstanding($asOf, 'customer', false);
    }

    /**
     * @param 'vendor'|'customer' $partyType
     * @param bool                $creditMeansOwed when true, outstanding = credit balance (creditors)
     */
    private function partyOutstanding(string $asOf, string $partyType, bool $creditMeansOwed): array
    {
        if (! $this->ready()) {
            return ['ok' => false, 'message' => 'Books not installed.'];
        }
        $rows = [];
        $total = 0.0;
        $q = $this->db->table(Books::LEDGER_TABLE)->where('is_active', 1);
        if ($this->db->fieldExists('party_type', Books::LEDGER_TABLE)) {
            $q->where('party_type', $partyType);
        } else {
            $q->where('group_name', $partyType === 'vendor' ? 'Sundry Creditors' : 'Sundry Debtors');
        }
        foreach ($q->orderBy('name')->get()->getResultArray() as $l) {
            $bal = $this->balanceAsOf((int) $l['id'], $asOf);
            // Dr−Cr: creditor PE credits → negative bal; debtor sale debits → positive bal
            $out = $creditMeansOwed ? ($bal < 0 ? abs($bal) : 0.0) : ($bal > 0 ? $bal : 0.0);
            if ($out < 0.009) {
                continue;
            }
            $total += $out;
            $rows[] = [
                'id'          => (int) $l['id'],
                'code'        => $l['code'],
                'name'        => $l['name'],
                'party_id'    => (int) ($l['party_id'] ?? 0),
                'outstanding' => round($out, 2),
                'balance'     => round($bal, 2),
            ];
        }

        return [
            'ok'    => true,
            'as_of' => $asOf,
            'rows'  => $rows,
            'total' => round($total, 2),
        ];
    }

    public function paymentRegister(string $from, string $to): array
    {
        return $this->moneyRegister('payment', $from, $to);
    }

    public function receiptRegister(string $from, string $to): array
    {
        return $this->moneyRegister('receipt', $from, $to);
    }

    private function moneyRegister(string $kind, string $from, string $to): array
    {
        if (! $this->ready() || ! $this->db->tableExists(Books::VOUCHER_TABLE)) {
            return ['ok' => false, 'message' => 'Books not installed.'];
        }
        $rows = $this->db->table(Books::VOUCHER_TABLE . ' v')
            ->select('v.*, pl.name AS party_name, cl.name AS cash_name')
            ->join(Books::LEDGER_TABLE . ' pl', 'pl.id = v.party_ledger_id', 'left')
            ->join(Books::LEDGER_TABLE . ' cl', 'cl.id = v.cash_ledger_id', 'left')
            ->where('v.voucher_type', $kind)
            ->where('v.status !=', 'cancelled')
            ->where('v.voucher_date >=', $from)
            ->where('v.voucher_date <=', $to)
            ->orderBy('v.voucher_date')
            ->orderBy('v.id')
            ->get()->getResultArray();
        $total = 0.0;
        foreach ($rows as &$r) {
            $total += (float) ($r['total_amount'] ?? 0);
            $r['source_label'] = self::sourceLabel($r['source_doc_type'] ?? null);
        }
        unset($r);

        return [
            'ok'    => true,
            'from'  => $from,
            'to'    => $to,
            'kind'  => $kind,
            'rows'  => $rows,
            'total' => round($total, 2),
        ];
    }

    private function balanceBefore(int $ledgerId, string $from): float
    {
        $opening = 0.0;
        $row = $this->db->table(Books::LEDGER_TABLE)->select('opening_balance')->where('id', $ledgerId)->get()->getRow();
        $opening = (float) ($row->opening_balance ?? 0);
        $b = $this->db->table(Books::MONEY_TABLE)
            ->select("SUM(CASE WHEN side = 'dr' THEN amount ELSE 0 END) AS dr_sum, SUM(CASE WHEN side = 'cr' THEN amount ELSE 0 END) AS cr_sum", false)
            ->where(['ledger_id' => $ledgerId, 'status' => Books::LOG_ACTIVE])
            ->where('entry_on <', $from)
            ->get()->getRow();

        return round($opening + (float) ($b->dr_sum ?? 0) - (float) ($b->cr_sum ?? 0), 2);
    }

    private function balanceAsOf(int $ledgerId, string $asOf): float
    {
        return $this->balanceBefore($ledgerId, date('Y-m-d', strtotime($asOf . ' +1 day')));
    }

    /** @param list<string> $natures */
    private function natureTotals(array $natures, string $from, string $to, bool $creditIsPositive): array
    {
        $out = [];
        foreach ($this->db->table(Books::LEDGER_TABLE)->whereIn('nature', $natures)->where('is_active', 1)->get()->getResultArray() as $l) {
            $b = $this->db->table(Books::MONEY_TABLE)
                ->select("SUM(CASE WHEN side = 'dr' THEN amount ELSE 0 END) AS dr_sum, SUM(CASE WHEN side = 'cr' THEN amount ELSE 0 END) AS cr_sum", false)
                ->where(['ledger_id' => (int) $l['id'], 'status' => Books::LOG_ACTIVE])
                ->where('entry_on >=', $from)
                ->where('entry_on <=', $to)
                ->get()->getRow();
            $dr = (float) ($b->dr_sum ?? 0);
            $cr = (float) ($b->cr_sum ?? 0);
            $amt = $creditIsPositive ? round($cr - $dr, 2) : round($dr - $cr, 2);
            if (abs($amt) < 0.009) {
                continue;
            }
            $out[] = ['id' => (int) $l['id'], 'code' => $l['code'], 'name' => $l['name'], 'amount' => $amt];
        }

        return $out;
    }

    /** @param list<string> $natures */
    private function natureBalances(array $natures, string $asOf): array
    {
        $out = [];
        foreach ($this->db->table(Books::LEDGER_TABLE)->whereIn('nature', $natures)->where('is_active', 1)->orderBy('name')->get()->getResultArray() as $l) {
            $bal = $this->balanceAsOf((int) $l['id'], $asOf);
            // assets: positive Dr; liabilities/equity: show as positive credit (negate)
            if (in_array($l['nature'], ['liability', 'equity'], true)) {
                $bal = -$bal;
            }
            if (abs($bal) < 0.009) {
                continue;
            }
            $out[] = ['id' => (int) $l['id'], 'code' => $l['code'], 'name' => $l['name'], 'amount' => round($bal, 2)];
        }

        return $out;
    }
}
