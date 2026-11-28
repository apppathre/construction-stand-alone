<?php

namespace Config;

/**
 * Construction transaction types and stock/money posting flags.
 * Codes match transaction_formats.type_code / stock_movements.reference_type where applicable.
 */
class TransactionTypes
{
    /**
     * @return array<string, array{label:string, posts_stock:bool, posts_money:bool, format?:string}>
     */
    public static function all(): array
    {
        return [
            'purchase_order'   => ['label' => 'Purchase order', 'posts_stock' => false, 'posts_money' => false, 'format' => 'PO'],
            'truck_receive'    => ['label' => 'Truck Receive', 'posts_stock' => true, 'posts_money' => false, 'format' => 'TR'],
            'purchase_grn'     => ['label' => 'Purchase GRN', 'posts_stock' => true, 'posts_money' => false, 'format' => 'GRN'],
            'purchase_entry'   => ['label' => 'Purchase Entry', 'posts_stock' => false, 'posts_money' => true, 'format' => 'PE'],
            'purchase_return'  => ['label' => 'Purchase return', 'posts_stock' => true, 'posts_money' => false, 'format' => 'PR'],
            'stock_transfer'   => ['label' => 'Stock transfer', 'posts_stock' => true, 'posts_money' => false, 'format' => 'ST'],
            'material_issue'   => ['label' => 'Material issue', 'posts_stock' => true, 'posts_money' => false, 'format' => 'MI'],
            'material_return'  => ['label' => 'Material return', 'posts_stock' => true, 'posts_money' => false, 'format' => 'MR'],
            'material_sale'    => ['label' => 'Material sale', 'posts_stock' => true, 'posts_money' => true, 'format' => 'MS'],
            'sale_return'      => ['label' => 'Sale return', 'posts_stock' => true, 'posts_money' => true, 'format' => 'MSR'],
            'stock_journal'    => ['label' => 'Stock journal', 'posts_stock' => true, 'posts_money' => false, 'format' => 'SJ'],
            'physical_stock'   => ['label' => 'Physical stock', 'posts_stock' => true, 'posts_money' => false, 'format' => 'PS'],
            'receipt'          => ['label' => 'Receipt', 'posts_stock' => false, 'posts_money' => true, 'format' => 'RV'],
            'payment'          => ['label' => 'Payment', 'posts_stock' => false, 'posts_money' => true, 'format' => 'PV'],
            'contra'           => ['label' => 'Contra', 'posts_stock' => false, 'posts_money' => true, 'format' => 'CV'],
            'journal'          => ['label' => 'Journal', 'posts_stock' => false, 'posts_money' => true, 'format' => 'JV'],
            'bulk_receipt'     => ['label' => 'Bulk receipt', 'posts_stock' => false, 'posts_money' => true, 'format' => 'RV'],
            'bulk_payment'     => ['label' => 'Bulk payment', 'posts_stock' => false, 'posts_money' => true, 'format' => 'PV'],
        ];
    }

    public static function get(string $code): ?array
    {
        return self::all()[$code] ?? null;
    }

    public static function postsStock(string $code): bool
    {
        $row = self::get($code);

        return (bool) ($row['posts_stock'] ?? false);
    }

    public static function postsMoney(string $code): bool
    {
        $row = self::get($code);

        return (bool) ($row['posts_money'] ?? false);
    }
}
