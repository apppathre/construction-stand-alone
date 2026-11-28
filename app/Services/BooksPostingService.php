<?php

namespace App\Services;

use CodeIgniter\Database\BaseConnection;
use Config\Books;
use Config\TransactionTypes;

/**
 * Dual-log poster: stock_movements (qty) + ledger_entries (actual + virtual money).
 * Call inside a caller transaction when posting stock + money together.
 */
class BooksPostingService
{
    private BaseConnection $db;
    private StockMovementService $stock;

    public function __construct(?BaseConnection $db = null)
    {
        $this->db    = $db ?? db_connect();
        $this->stock = new StockMovementService($this->db);
    }

    public function stock(): StockMovementService
    {
        return $this->stock;
    }

    public function postsStock(string $typeCode): bool
    {
        return TransactionTypes::postsStock($typeCode);
    }

    public function postsMoney(string $typeCode): bool
    {
        return TransactionTypes::postsMoney($typeCode);
    }

    /**
     * Cancel active money log rows for an account voucher.
     */
    public function cancelMoneyForVoucher(int $voucherId): int
    {
        if ($voucherId <= 0 || ! $this->db->tableExists(Books::MONEY_TABLE)) {
            return 0;
        }
        $this->db->table(Books::MONEY_TABLE)
            ->where(['voucher_id' => $voucherId, 'status' => Books::LOG_ACTIVE])
            ->update(['status' => Books::LOG_CANCELLED]);

        return $this->db->affectedRows();
    }

    public function cancelStockForReference(string $referenceType, int $referenceId): int
    {
        return $this->stock->cancelMovesForReference($referenceType, $referenceId);
    }

    /**
     * @param list<array{ledger_id:int,side:string,amount:float,narration?:string}> $lines
     */
    public function postMoneyLines(
        int $voucherId,
        string $voucherType,
        string $entryOn,
        array $lines,
        ?int $createdBy = null,
        ?int $sourceVoucherId = null
    ): void {
        if (! $this->db->tableExists(Books::MONEY_TABLE)) {
            throw new \RuntimeException('Money log table is missing. Run construction:upgrade-acl.');
        }
        $dr = 0.0;
        $cr = 0.0;
        foreach ($lines as $ln) {
            $amt = round((float) ($ln['amount'] ?? 0), 2);
            if ($amt <= 0) {
                continue;
            }
            $side = strtolower((string) ($ln['side'] ?? ''));
            if ($side === Books::SIDE_DR) {
                $dr += $amt;
            } elseif ($side === Books::SIDE_CR) {
                $cr += $amt;
            } else {
                throw new \InvalidArgumentException('Money line side must be dr or cr.');
            }
        }
        if (abs($dr - $cr) > 0.009) {
            throw new \RuntimeException(sprintf('Money entry is not balanced (Dr %s / Cr %s).', $dr, $cr));
        }

        $now = date('Y-m-d H:i:s');
        foreach ($lines as $ln) {
            $amt = round((float) ($ln['amount'] ?? 0), 2);
            if ($amt <= 0) {
                continue;
            }
            $ok = $this->db->table(Books::MONEY_TABLE)->insert([
                'voucher_id'        => $voucherId,
                'voucher_type'      => $voucherType,
                'source_voucher_id' => $sourceVoucherId,
                'ledger_id'         => (int) $ln['ledger_id'],
                'entry_on'          => $entryOn,
                'side'              => strtolower((string) $ln['side']),
                'amount'            => $amt,
                'narration'         => $ln['narration'] ?? null,
                'status'            => Books::LOG_ACTIVE,
                'created_by'        => $createdBy,
                'created_at'        => $now,
            ]);
            if ($ok === false) {
                throw new \RuntimeException('Could not write ledger entry.');
            }
        }
    }

    /**
     * Ledger balance from active money log (+ optional opening_balance column on ledgers).
     */
    public function ledgerBalance(int $ledgerId, ?string $asOf = null): float
    {
        if (! $this->db->tableExists(Books::MONEY_TABLE)) {
            return 0.0;
        }
        $opening = 0.0;
        if ($this->db->tableExists(Books::LEDGER_TABLE) && $this->db->fieldExists('opening_balance', Books::LEDGER_TABLE)) {
            $row = $this->db->table(Books::LEDGER_TABLE)->select('opening_balance')->where('id', $ledgerId)->get()->getRow();
            $opening = (float) ($row->opening_balance ?? 0);
        }
        $b = $this->db->table(Books::MONEY_TABLE)
            ->select("SUM(CASE WHEN side = 'dr' THEN amount ELSE 0 END) AS dr_sum, SUM(CASE WHEN side = 'cr' THEN amount ELSE 0 END) AS cr_sum", false)
            ->where(['ledger_id' => $ledgerId, 'status' => Books::LOG_ACTIVE]);
        if ($asOf) {
            $b->where('entry_on <=', $asOf);
        }
        $row = $b->get()->getRow();

        return round($opening + (float) ($row->dr_sum ?? 0) - (float) ($row->cr_sum ?? 0), 2);
    }
}
