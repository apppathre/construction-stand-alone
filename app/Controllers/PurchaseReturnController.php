<?php

namespace App\Controllers;

use App\Services\PurchaseReturnService;
use App\Services\VoucherService;

class PurchaseReturnController extends VoucherController
{
    protected function service(): VoucherService
    {
        return new PurchaseReturnService();
    }

    protected function uiConfig(): array
    {
        return [
            'singular'    => 'Purchase return',
            'subtitle'    => 'Goods sent back to a vendor. Stock goes out when posted.',
            'attachLabel' => 'Debit note / gate pass (optional)',
            'statuses'    => ['DRAFT', 'SUBMITTED', 'APPROVED', 'POSTED', 'CANCELLED'],
            'headerFields' => [
                ['name' => 'vendor_id', 'label' => 'Vendor', 'type' => 'select', 'required' => true, 'options' => $this->opts('vendors', 'name', ['is_active' => 1])],
                ['name' => 'location_id', 'label' => 'Return from', 'type' => 'select', 'required' => true, 'options' => $this->locationOptions()],
                ['name' => 'return_date', 'label' => 'Return date', 'type' => 'date', 'required' => true, 'default' => date('Y-m-d')],
                ['name' => 'reason', 'label' => 'Reason', 'type' => 'text'],
            ],
            'lineColumns' => [
                ['key' => 'item_id', 'type' => 'item', 'label' => 'Item'],
                ['key' => 'unit_code', 'type' => 'unit', 'label' => 'Unit'],
                ['key' => 'qty_returned', 'type' => 'number', 'label' => 'Qty', 'step' => '0.001'],
                ['key' => 'unit_rate', 'type' => 'number', 'label' => 'Rate', 'step' => '0.01'],
            ],
            'listColumns' => [
                ['key' => 'return_no', 'label' => 'Return no.'],
                ['key' => 'return_date', 'label' => 'Date'],
                ['key' => 'vendor_name', 'label' => 'Vendor'],
                ['key' => 'location_name', 'label' => 'From'],
                ['key' => 'reason', 'label' => 'Reason'],
                ['key' => 'status', 'label' => 'Status', 'type' => 'badge'],
            ],
            'actions'     => $this->workflowActions(true),
            'editable'    => ['DRAFT'],
            'onhandField' => 'location_id',
        ];
    }
}
