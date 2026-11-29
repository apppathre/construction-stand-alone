<?php

namespace Config;

/**
 * Construction Transaction Master catalog — number series per financial year.
 * Single-org (no plant/company). Type codes match document / format codes.
 */
class TransactionMaster
{
    public const RENEWAL_YEARLY = 1;

    /**
     * @return array<string, string> type_code => label
     */
    public static function types(): array
    {
        return [
            'PO'    => 'Purchase Order',
            'TR'    => 'Truck Receive',
            'GRN'   => 'Goods Receipt (GRN)',
            'PE'    => 'Purchase Entry',
            'PR'    => 'Purchase Return',
            'ST'    => 'Stock Transfer',
            'MI'    => 'Material Issue',
            'MR'    => 'Material Return',
            'MS'    => 'Material Sale',
            'MSR'   => 'Sale Return',
            'MSM'   => 'Material Sale (Accounts)',
            'MSRM'  => 'Sale Return (Accounts)',
            'SJ'    => 'Stock Journal',
            'PS'    => 'Physical Stock',
            'RV'    => 'Receipt',
            'PV'    => 'Payment',
            'CV'    => 'Contra',
            'JV'    => 'Journal',
            'WO'    => 'Work Order',
            'CP'    => 'Contractor Bill',
            'LW'    => 'Labour Wage',
            'TL'    => 'Temporary Labour',
        ];
    }

    /**
     * @return array<string, string> type_code => prefix
     */
    public static function defaultPrefixes(): array
    {
        $out = [];
        foreach (array_keys(self::types()) as $code) {
            $out[$code] = $code . '-';
        }

        return $out;
    }

    public static function defaultTemplate(): string
    {
        return '{PREFIX}{NUM}/{FYLABEL}';
    }

    /**
     * @return array<int, string>
     */
    public static function renewals(): array
    {
        return [
            self::RENEWAL_YEARLY => 'Yearly (financial year)',
        ];
    }
}
