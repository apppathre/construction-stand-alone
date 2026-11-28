<?php

namespace App\Controllers;

use App\Services\MaterialSaleService;
use App\Services\VoucherService;

class MaterialSaleController extends VoucherController
{
    protected function service(): VoucherService
    {
        return new MaterialSaleService();
    }

    protected function uiConfig(): array
    {
        return [
            'singular'    => 'Material sale',
            'subtitle'    => 'Surplus material sold to customers. Stock goes out when posted.',
            'attachLabel' => 'Invoice / gate pass (optional)',
            'statuses'    => ['DRAFT', 'SUBMITTED', 'APPROVED', 'POSTED', 'CANCELLED'],
            'headerFields' => [
                ['name' => 'customer_id', 'label' => 'Customer', 'type' => 'select', 'required' => true, 'options' => $this->opts('customers', 'name', ['is_active' => 1])],
                ['name' => 'location_id', 'label' => 'Sell from', 'type' => 'select', 'required' => true, 'options' => $this->locationOptions()],
                ['name' => 'sale_date', 'label' => 'Sale date', 'type' => 'date', 'required' => true, 'default' => date('Y-m-d')],
                ['name' => 'payment_status', 'label' => 'Payment', 'type' => 'select', 'required' => true, 'default' => 'UNPAID', 'options' => ['UNPAID' => 'Unpaid', 'PARTIAL' => 'Partial', 'PAID' => 'Paid']],
            ],
            'lineColumns' => [
                ['key' => 'item_id', 'type' => 'item', 'label' => 'Item'],
                ['key' => 'unit_code', 'type' => 'unit', 'label' => 'Unit'],
                ['key' => 'qty_sold', 'type' => 'number', 'label' => 'Qty', 'step' => '0.001'],
                ['key' => 'sale_rate', 'type' => 'number', 'label' => 'Rate', 'step' => '0.01'],
                ['key' => 'line_total', 'type' => 'calc', 'label' => 'Amount', 'calc' => ['qty' => 'qty_sold', 'rate' => 'sale_rate']],
            ],
            'listColumns' => [
                ['key' => 'sale_no', 'label' => 'Sale no.'],
                ['key' => 'sale_date', 'label' => 'Date'],
                ['key' => 'customer_name', 'label' => 'Customer'],
                ['key' => 'location_name', 'label' => 'From'],
                ['key' => 'total_amount', 'label' => 'Total', 'type' => 'money'],
                ['key' => 'payment_status', 'label' => 'Payment', 'type' => 'badge'],
                ['key' => 'status', 'label' => 'Status', 'type' => 'badge'],
            ],
            'actions'     => $this->workflowActions(true),
            'editable'    => ['DRAFT'],
            'onhandField' => 'location_id',
        ];
    }
}
