<?php

namespace App\Controllers;

use App\Services\MaterialSaleReturnService;
use App\Services\VoucherService;

class MaterialSaleReturnController extends VoucherController
{
    protected function service(): VoucherService
    {
        return new MaterialSaleReturnService();
    }

    public function saleLines($saleId = 0)
    {
        if ($deny = $this->guard(self::ACL_VIEW, true)) {
            return $deny;
        }
        $svc  = new MaterialSaleReturnService();
        $sale = db_connect()->table('material_sales')->where('id', (int) $saleId)->get()->getRowArray();
        if (! $sale) {
            return $this->jsonFail('Sale not found.', 404);
        }
        $lines = $svc->saleLines((int) $saleId);
        foreach ($lines as &$l) {
            $l['qty_returned'] = $l['qty_sold'] ?? 0;
        }

        return $this->jsonOk(['sale' => $sale, 'lines' => $lines]);
    }

    protected function uiConfig(): array
    {
        $sales = [];
        foreach (db_connect()->table('material_sales')->where('status', 'POSTED')->orderBy('id', 'desc')->limit(200)->get()->getResult() as $s) {
            $sales[(int) $s->id] = $s->sale_no . ' — ' . $s->sale_date;
        }

        return [
            'singular'    => 'Sale return',
            'subtitle'    => 'Customer returns. Stock comes back in when posted; party ledger is credited.',
            'attachLabel' => 'Credit note / gate pass (optional)',
            'statuses'    => ['DRAFT', 'SUBMITTED', 'APPROVED', 'POSTED', 'CANCELLED'],
            'headerFields' => [
                ['name' => 'sale_id', 'label' => 'Against sale', 'type' => 'select', 'options' => $sales],
                ['name' => 'customer_id', 'label' => 'Customer', 'type' => 'select', 'required' => true, 'options' => $this->opts('customers', 'name', ['is_active' => 1])],
                ['name' => 'location_id', 'label' => 'Return to', 'type' => 'select', 'required' => true, 'options' => $this->locationOptions()],
                ['name' => 'return_date', 'label' => 'Return date', 'type' => 'date', 'required' => true, 'default' => date('Y-m-d')],
            ],
            'lineColumns' => [
                ['key' => 'sale_item_id', 'type' => 'hidden'],
                ['key' => 'item_id', 'type' => 'item', 'label' => 'Item'],
                ['key' => 'unit_code', 'type' => 'unit', 'label' => 'Unit'],
                ['key' => 'qty_returned', 'type' => 'number', 'label' => 'Qty', 'step' => '0.001'],
                ['key' => 'sale_rate', 'type' => 'number', 'label' => 'Rate', 'step' => '0.01'],
                ['key' => 'line_total', 'type' => 'calc', 'label' => 'Amount', 'calc' => ['qty' => 'qty_returned', 'rate' => 'sale_rate']],
            ],
            'listColumns' => [
                ['key' => 'return_no', 'label' => 'Return no.'],
                ['key' => 'return_date', 'label' => 'Date'],
                ['key' => 'sale_no', 'label' => 'Sale'],
                ['key' => 'customer_name', 'label' => 'Customer'],
                ['key' => 'location_name', 'label' => 'To'],
                ['key' => 'total_amount', 'label' => 'Total', 'type' => 'money'],
                ['key' => 'status', 'label' => 'Status', 'type' => 'badge'],
            ],
            'actions'  => $this->workflowActions(true),
            'editable' => ['DRAFT'],
            'linked'   => [
                'field'     => 'sale_id',
                'url'       => 'saleLines',
                'headerKey' => 'sale',
                'headerMap' => ['customer_id' => 'customer_id', 'location_id' => 'location_id'],
                'lineMap'   => ['qty_returned' => 'qty_sold', 'sale_rate' => 'sale_rate', 'sale_item_id' => 'id'],
            ],
            'onhandField' => 'location_id',
        ];
    }
}
