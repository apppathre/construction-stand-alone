<?php

namespace Config;

/**
 * Construction books directory (TMS-style, single-company).
 * Qty truth = stock_movements. Money truth = ledger_entries.
 */
class Books
{
    public const STOCK_TABLE  = 'stock_movements';
    public const MONEY_TABLE  = 'ledger_entries';
    public const LEDGER_TABLE = 'ledgers';
    public const VOUCHER_TABLE = 'acc_vouchers';
    public const VOUCHER_LINE_TABLE = 'acc_voucher_lines';

    public const SIDE_DR = 'dr';
    public const SIDE_CR = 'cr';

    public const LOG_ACTIVE    = 'active';
    public const LOG_CANCELLED = 'cancelled';

    /**
     * @return list<string>
     */
    public static function rules(): array
    {
        return [
            'On-hand = SUM(qty_change) for active stock_movements by location + item + unit_code. No unit conversion.',
            'Ledger balance = opening row + SUM(dr) − SUM(cr) on active ledger_entries.',
            'posts_stock / posts_money on TransactionTypes is the contract.',
            'Posted edit: cancel log rows then insert. Draft replaces lines only.',
            'Stock + money for the same voucher post in one DB transaction when both flags are true.',
        ];
    }
}
